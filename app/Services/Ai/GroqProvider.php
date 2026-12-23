<?php

namespace App\Services\Ai;

class GroqProvider extends AbstractOpenAiCompatibleProvider
{
    protected function endpoint(): string
    {
        return config('ai.providers.groq.url', 'https://api.groq.com/openai/v1');
    }

    protected function apiKey(): string
    {
        return $this->apiKeyOverride ?? (string) config('ai.providers.groq.key', '');
    }

    protected function defaultModel(): string
    {
        return config('ai.meta.groq.default_model', 'llama-3.3-70b-versatile');
    }

    protected function configFallbackModels(): array
    {
        return config('ai.meta.groq.models', []);
    }
}
