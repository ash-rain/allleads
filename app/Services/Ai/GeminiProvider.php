<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Gemini uses a different API format (not OpenAI-compatible).
 * generateContent endpoint: POST /v1beta/models/{model}:generateContent
 */
class GeminiProvider implements AiProviderInterface
{
    private string $endpoint;

    private string $apiKey;

    private string $defaultModel;

    public function __construct(?string $apiKey = null)
    {
        $this->endpoint = config('ai.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta');
        $this->apiKey = $apiKey ?: (string) config('ai.providers.gemini.key', '');
        $this->defaultModel = config('ai.meta.gemini.default_model', 'gemini-2.0-flash-lite');
    }

    public function complete(string $systemPrompt, string $userPrompt, array $options = []): string
    {
        $requestedModel = $options['model'] ?? $this->defaultModel;
        $temperature = $options['temperature'] ?? 0.7;
        $maxTokens = $options['max_tokens'] ?? 1024;
        $timeout = $options['timeout'] ?? 60;
        $connectTimeout = $options['connect_timeout'] ?? 10;
        $allowModelFallbacks = (bool) ($options['model_fallbacks'] ?? true);

        // Build an ordered list: requested model first, then any fallback models not yet tried.
        $allModels = config('ai.meta.gemini.models', []);
        $fallbacks = $allowModelFallbacks
            ? array_values(array_filter($allModels, fn (string $m) => $m !== $requestedModel))
            : [];
        $modelsToTry = [$requestedModel, ...$fallbacks];

        foreach ($modelsToTry as $model) {
            $url = "{$this->endpoint}/models/{$model}:generateContent?key={$this->apiKey}";

            $response = Http::connectTimeout($connectTimeout)->timeout($timeout)->post($url, [
                'system_instruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
                ],
                'generationConfig' => [
                    'temperature' => $temperature,
                    'maxOutputTokens' => $maxTokens,
                ],
            ]);

            if ($response->status() === 429) {
                Log::warning(sprintf('[GeminiProvider] Model %s is rate-limited, trying next.', $model));

                continue;
            }

            if (! $response->successful()) {
                throw new AiProviderException(
                    sprintf('[GeminiProvider] API error %d: %s', $response->status(), $response->body())
                );
            }

            $text = $response->json('candidates.0.content.parts.0.text');

            if (! is_string($text)) {
                throw new AiProviderException('[GeminiProvider] Unexpected response format.');
            }

            return trim($text);
        }

        throw new RateLimitException('[GeminiProvider] All models are rate-limited.');
    }

    public function availableModels(bool $refresh = false): array
    {
        $cacheKey = 'ai_models_'.static::class;

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember(
            $cacheKey,
            (int) config('ai.models_cache_ttl', 3600),
            function (): array {
                try {
                    $response = Http::timeout(10)->get("{$this->endpoint}/models", [
                        'key' => $this->apiKey,
                    ]);

                    if (! $response->successful()) {
                        throw new AiProviderException('Could not fetch model list.');
                    }

                    return array_values(array_filter(array_map(
                        function (array $model): ?string {
                            $methods = $model['supportedGenerationMethods'] ?? [];

                            if (! in_array('generateContent', $methods, true)) {
                                return null;
                            }

                            $name = $model['name'] ?? '';

                            return str_starts_with($name, 'models/')
                                ? mb_substr($name, 7)
                                : $name;
                        },
                        $response->json('models', [])
                    )));
                } catch (\Throwable) {
                    return config('ai.meta.gemini.models', []);
                }
            }
        );
    }
}
