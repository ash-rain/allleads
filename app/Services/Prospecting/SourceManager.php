<?php

namespace App\Services\Prospecting;

use App\Contracts\ProspectingSource;
use App\DataTransferObjects\NormalisedBusiness;
use App\DataTransferObjects\ProspectingSearchCriteria;
use App\Models\Business;
use App\Models\IntegrationSetting;
use App\Models\Lead;
use App\Support\ContactValues;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class SourceManager
{
    /** @var array<ProspectingSource> */
    private array $sources = [];

    public function __construct()
    {
        // Register default free sources
        $this->register(new FoursquareSource);
        $this->register(new OpenStreetMapSource);
    }

    public function register(ProspectingSource $source): void
    {
        $this->sources[$source->identifier()] = $source;
    }

    /**
     * Get sources enabled for the given business.
     *
     * @return array<ProspectingSource>
     */
    public function enabledSources(Business $business): array
    {
        $settings = $business->integrationSetting;

        return collect($this->sources)
            ->filter(function (ProspectingSource $source) use ($settings) {
                if ($settings && ! $settings->isEnabled($source->identifier())) {
                    return false;
                }

                if ($source->requiresApiKey()) {
                    $key = $settings?->apiKeyFor($source->identifier());

                    return filled($key) || filled(config("services.{$source->identifier()}.api_key"));
                }

                return true;
            })
            ->map(fn (ProspectingSource $source) => $this->configuredSource($source, $settings))
            ->values()
            ->all();
    }

    private function configuredSource(ProspectingSource $source, ?IntegrationSetting $settings): ProspectingSource
    {
        if ($source instanceof FoursquareSource) {
            $apiKey = $settings?->apiKeyFor('foursquare');

            return new FoursquareSource(filled($apiKey) ? $apiKey : null);
        }

        if ($source instanceof OpenStreetMapSource) {
            return new OpenStreetMapSource($settings?->apiKeyFor('osm'));
        }

        return $source;
    }

    /**
     * Search across all enabled sources and return merged, deduplicated results.
     *
     * @return array{businesses: array<NormalisedBusiness>, sources_used: array<string>}
     */
    public function search(Business $business, ProspectingSearchCriteria $criteria): array
    {
        $allBusinesses = collect();
        $sourcesUsed = [];

        foreach ($this->enabledSources($business) as $source) {
            foreach ($criteria->queries() as $query) {
                try {
                    $queryCriteria = clone $criteria;
                    $queryCriteria->query = $query;

                    $result = $source->search($queryCriteria);
                    $allBusinesses = $allBusinesses->merge($result->businesses);

                    if (! in_array($source->identifier(), $sourcesUsed, true)) {
                        $sourcesUsed[] = $source->identifier();
                    }

                    Log::info("Prospecting: {$source->name()} returned {$result->totalFound} results for \"{$query}\"");
                } catch (\Throwable $e) {
                    Log::error("Prospecting source {$source->identifier()} failed", [
                        'query' => $query,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $deduplicated = $this->deduplicateBusinesses($allBusinesses);

        return [
            'businesses' => $deduplicated->values()->all(),
            'sources_used' => $sourcesUsed,
        ];
    }

    /**
     * Deduplicate businesses across sources.
     *
     * Matching criteria: exact phone match OR (title similarity > 85% AND coordinates within 100m).
     *
     * @param  Collection<int, NormalisedBusiness>  $businesses
     * @return Collection<int, NormalisedBusiness>
     */
    private function deduplicateBusinesses(Collection $businesses): Collection
    {
        $unique = collect();

        foreach ($businesses as $business) {
            $isDuplicate = false;

            foreach ($unique as $index => $existing) {
                if ($this->isDuplicate($existing, $business)) {
                    // Keep the record with more populated fields
                    if ($this->fieldCount($business) > $this->fieldCount($existing)) {
                        $unique[$index] = $business;
                    }
                    $isDuplicate = true;

                    break;
                }
            }

            if (! $isDuplicate) {
                $unique->push($business);
            }
        }

        return $unique;
    }

    private function isDuplicate(NormalisedBusiness $a, NormalisedBusiness $b): bool
    {
        // 1. Any exact phone match (after normalisation)
        if (array_intersect($this->normalisedPhones($a), $this->normalisedPhones($b)) !== []) {
            return true;
        }

        // 2. Title similarity + coordinate proximity
        if ($a->latitude && $b->latitude && $a->longitude && $b->longitude) {
            $titleSimilarity = 0;
            similar_text(
                strtolower($a->title),
                strtolower($b->title),
                $titleSimilarity
            );

            if ($titleSimilarity > 85) {
                $distance = $this->haversineDistance(
                    $a->latitude,
                    $a->longitude,
                    $b->latitude,
                    $b->longitude,
                );

                if ($distance < 100) { // metres
                    return true;
                }
            }
        }

        return false;
    }

    /** Count populated fields on a NormalisedBusiness for richness comparison. */
    private function fieldCount(NormalisedBusiness $business): int
    {
        $count = 0;
        foreach (['category', 'address', 'website', 'reviewRating', 'reviewCount'] as $field) {
            if ($business->$field !== null) {
                $count++;
            }
        }
        $count += count(ContactValues::merge($business->phone, $business->phoneNumbers));
        $count += count(ContactValues::merge($business->email, $business->emailAddresses));

        return $count;
    }

    /** Haversine distance between two coordinates, in metres. */
    private function haversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000; // metres

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    /**
     * Compute quick-assessment signals for a discovered business.
     *
     * @return array<string>
     */
    public function computeSignals(NormalisedBusiness $business, int $businessId): array
    {
        $signals = [];

        if (empty($business->website)) {
            $signals[] = 'no_website';
        } elseif (str_starts_with($business->website, 'http://')) {
            $signals[] = 'no_https';
        }

        if ($business->reviewCount !== null && $business->reviewCount < 20) {
            $signals[] = 'low_reviews';
        }

        if ($business->reviewRating !== null && $business->reviewRating < 3.5) {
            $signals[] = 'low_rating';
        }

        // Check if this business is already in the leads table
        $isExistingLead = $this->isExistingLead($business, $businessId);
        if ($isExistingLead) {
            $signals[] = 'already_a_lead';
        }

        return $signals;
    }

    /** Check if a discovered business matches an existing lead. */
    private function isExistingLead(NormalisedBusiness $business, int $businessId): bool
    {
        $query = Lead::where('business_id', $businessId);

        $incomingPhones = $this->normalisedPhones($business);
        if ($incomingPhones !== [] && (clone $query)->get()->contains(
            fn (Lead $lead): bool => array_intersect($incomingPhones, $this->normalisedLeadPhones($lead)) !== [],
        )) {
            return true;
        }

        // Title + address match
        if ($business->title && $business->address) {
            return (clone $query)
                ->where('title', $business->title)
                ->where('address', $business->address)
                ->exists();
        }

        return false;
    }

    /** @return array<int, string> */
    private function normalisedPhones(NormalisedBusiness $business): array
    {
        return collect(ContactValues::merge($business->phone, $business->phoneNumbers))
            ->map(fn (string $phone): string => (string) preg_replace('/[^0-9+]/', '', $phone))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    private function normalisedLeadPhones(Lead $lead): array
    {
        return collect($lead->allPhoneNumbers())
            ->map(fn (string $phone): string => (string) preg_replace('/[^0-9+]/', '', $phone))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
