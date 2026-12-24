<?php

namespace App\Services\Prospecting;

use App\Contracts\ProspectingSource;
use App\DataTransferObjects\NormalisedBusiness;
use App\DataTransferObjects\ProspectingSearchCriteria;
use App\DataTransferObjects\ProspectingSearchResult;
use App\Support\ContactValues;
use App\Support\OpenStreetMapCategories;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenStreetMapSource implements ProspectingSource
{
    private const OVERPASS_QUERY_TIMEOUT = 20;

    private const REQUEST_TIMEOUT = 25;

    public function __construct(private readonly ?string $apiKey = null) {}

    public function identifier(): string
    {
        return 'osm';
    }

    public function name(): string
    {
        return 'OpenStreetMap';
    }

    public function requiresApiKey(): bool
    {
        return false;
    }

    public function search(ProspectingSearchCriteria $criteria): ProspectingSearchResult
    {
        $tag = $this->resolveTag($criteria->query);

        if (! $tag) {
            // Fall back to a name-based search across common amenity types
            return $this->searchByName($criteria);
        }

        $query = $this->buildOverpassQuery($tag, $criteria);

        return $this->executeQuery($query);
    }

    /**
     * @return array<string, string>|null
     */
    private function resolveTag(string $searchQuery): ?array
    {
        return OpenStreetMapCategories::tagsFor($searchQuery);
    }

    /**
     * @param  array<string, string>  $tag
     */
    private function buildOverpassQuery(array $tag, ProspectingSearchCriteria $criteria): string
    {
        $conditions = collect($tag)
            ->map(fn (string $value, string $key): string => sprintf(
                '["%s"="%s"]',
                $this->escapeOverpassLiteral($key),
                $this->escapeOverpassLiteral($value),
            ))
            ->implode('');
        $radius = min($criteria->radiusMetres(), 50_000); // Overpass safe cap: 50km
        $timeout = self::OVERPASS_QUERY_TIMEOUT;

        return <<<OVERPASS
        [out:json][timeout:{$timeout}];
        (
            node{$conditions}(around:{$radius},{$criteria->latitude},{$criteria->longitude});
            way{$conditions}(around:{$radius},{$criteria->latitude},{$criteria->longitude});
            relation{$conditions}(around:{$radius},{$criteria->latitude},{$criteria->longitude});
        );
        out center body 200;
        OVERPASS;
    }

    private function searchByName(ProspectingSearchCriteria $criteria): ProspectingSearchResult
    {
        $escapedName = json_encode(
            preg_quote(trim($criteria->query), '/'),
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
        $radius = min($criteria->radiusMetres(), 50_000); // Overpass safe cap: 50km
        $timeout = self::OVERPASS_QUERY_TIMEOUT;

        $query = <<<OVERPASS
        [out:json][timeout:{$timeout}];
        (
            node["name"~{$escapedName},i]["amenity"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            node["name"~{$escapedName},i]["shop"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            node["name"~{$escapedName},i]["office"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            node["name"~{$escapedName},i]["craft"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            node["name"~{$escapedName},i]["healthcare"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            node["name"~{$escapedName},i]["tourism"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            way["name"~{$escapedName},i]["amenity"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            way["name"~{$escapedName},i]["shop"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            way["name"~{$escapedName},i]["office"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            way["name"~{$escapedName},i]["craft"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            way["name"~{$escapedName},i]["healthcare"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            way["name"~{$escapedName},i]["tourism"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            relation["name"~{$escapedName},i]["amenity"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            relation["name"~{$escapedName},i]["shop"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            relation["name"~{$escapedName},i]["office"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            relation["name"~{$escapedName},i]["craft"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            relation["name"~{$escapedName},i]["healthcare"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
            relation["name"~{$escapedName},i]["tourism"](around:{$radius},{$criteria->latitude},{$criteria->longitude});
        );
        out center body 200;
        OVERPASS;

        return $this->executeQuery($query);
    }

    private function executeQuery(string $query): ProspectingSearchResult
    {
        $lastFailure = null;

        foreach ($this->endpoints() as $endpoint) {
            $request = Http::timeout(self::REQUEST_TIMEOUT)
                ->connectTimeout(5)
                ->withHeaders([
                    'User-Agent' => 'AllLeads/1.0 (prospecting)',
                ]);

            if (filled($this->apiKey)) {
                $request = $request->withToken($this->apiKey);
            }

            try {
                $response = $request->asForm()->post($endpoint, ['data' => $query]);
            } catch (ConnectionException $exception) {
                $lastFailure = $exception;

                Log::warning('Overpass endpoint connection failed', [
                    'endpoint' => $endpoint,
                    'error' => $exception->getMessage(),
                ]);

                continue;
            }

            if ($response->failed()) {
                $lastFailure = new \RuntimeException(
                    "Overpass endpoint {$endpoint} returned HTTP {$response->status()}",
                );

                Log::warning('Overpass endpoint request failed', [
                    'endpoint' => $endpoint,
                    'status' => $response->status(),
                    'body' => mb_substr($response->body(), 0, 500),
                ]);

                continue;
            }

            $payload = $response->json();

            if (! is_array($payload)
                || ! array_key_exists('elements', $payload)
                || ! is_array($payload['elements'])
                || filled($payload['remark'] ?? null)) {
                $lastFailure = new \RuntimeException(
                    "Overpass endpoint {$endpoint} returned an invalid response",
                );

                Log::warning('Overpass endpoint returned an invalid response', [
                    'endpoint' => $endpoint,
                    'status' => $response->status(),
                    'content_type' => $response->header('Content-Type'),
                    'body' => mb_substr($response->body(), 0, 500),
                ]);

                continue;
            }

            return $this->resultFromResponse($payload['elements']);
        }

        throw $lastFailure ?? new \RuntimeException('No Overpass endpoints are configured');
    }

    /**
     * @return array<string>
     */
    private function endpoints(): array
    {
        return array_values(array_filter(
            array_map('strval', config('services.osm.endpoints', [])),
        ));
    }

    /**
     * @param  array<array<string, mixed>>  $elements
     */
    private function resultFromResponse(array $elements): ProspectingSearchResult
    {
        $businesses = [];

        foreach ($elements as $element) {
            $tags = $element['tags'] ?? [];

            // Skip elements without a name
            if (empty($tags['name'])) {
                continue;
            }

            $businesses[] = $this->normalise($element);
        }

        return new ProspectingSearchResult(
            businesses: $businesses,
            totalFound: count($businesses),
            source: $this->identifier(),
        );
    }

    private function normalise(array $element): NormalisedBusiness
    {
        $tags = $element['tags'] ?? [];
        $phoneNumbers = ContactValues::parse($tags['phone'] ?? $tags['contact:phone'] ?? null);
        $emailAddresses = ContactValues::parse($tags['email'] ?? $tags['contact:email'] ?? null);

        // For ways, coordinates are in 'center'; for nodes, directly on the element
        $lat = $element['center']['lat'] ?? $element['lat'] ?? null;
        $lon = $element['center']['lon'] ?? $element['lon'] ?? null;

        $address = collect([
            $tags['addr:street'] ?? null,
            $tags['addr:housenumber'] ?? null,
            $tags['addr:city'] ?? null,
            $tags['addr:postcode'] ?? null,
        ])->filter()->implode(', ');

        // Determine category from OSM tags
        $category = $tags['amenity']
            ?? $tags['shop']
            ?? $tags['office']
            ?? $tags['craft']
            ?? $tags['leisure']
            ?? $tags['tourism']
            ?? $tags['industrial']
            ?? $tags['man_made']
            ?? null;
        $category = OpenStreetMapCategories::labelForTags($tags) ?? $category;

        return new NormalisedBusiness(
            title: $tags['name'],
            source: 'osm',
            sourceId: $element['type'].'/'.$element['id'],
            category: $category,
            address: $address ?: null,
            latitude: $lat ? (float) $lat : null,
            longitude: $lon ? (float) $lon : null,
            phone: $phoneNumbers[0] ?? null,
            website: ContactValues::parse($tags['website'] ?? $tags['contact:website'] ?? null)[0] ?? null,
            email: $emailAddresses[0] ?? null,
            reviewRating: null, // OSM doesn't have ratings
            reviewCount: null,
            rawData: $element,
            phoneNumbers: $phoneNumbers,
            emailAddresses: $emailAddresses,
        );
    }

    private function escapeOverpassLiteral(string $value): string
    {
        return str_replace(
            ['\\', '"'],
            ['\\\\', '\\"'],
            $value,
        );
    }
}
