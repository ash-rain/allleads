<?php

namespace App\Services\Ai;

use App\Models\AiSetting;
use Closure;
use Laravel\Ai\Ai;
use RuntimeException;
use Throwable;

class AiProviderContext
{
    /**
     * Run an AI operation with the credentials configured for a business.
     */
    public static function using(AiSetting $setting, Closure $callback): mixed
    {
        $provider = $setting->provider;
        $configKey = "ai.providers.{$provider}.key";
        $originalKey = config($configKey);
        $apiKey = $setting->apiKeyFor($provider) ?: $originalKey;

        config()->set($configKey, $apiKey);
        Ai::forgetInstance($provider);

        try {
            return $callback();
        } catch (Throwable $exception) {
            if (blank($apiKey)) {
                throw new RuntimeException(
                    "No API key is configured for the AI provider [{$provider}]. Configure it in AI Settings or the application environment.",
                    previous: $exception,
                );
            }

            throw $exception;
        } finally {
            config()->set($configKey, $originalKey);
            Ai::forgetInstance($provider);
        }
    }
}
