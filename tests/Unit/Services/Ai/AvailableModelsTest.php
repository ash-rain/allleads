<?php

use App\Services\Ai\GeminiProvider;
use App\Services\Ai\GroqProvider;
use App\Services\Ai\OpenRouterProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Cache::flush();
});

it('refreshes an already cached provider model list', function (): void {
    Http::fakeSequence('openrouter.ai/*')
        ->push(['data' => [['id' => 'old/model:free']]])
        ->push(['data' => [['id' => 'new/model:free']]]);

    $provider = new OpenRouterProvider('test-key');

    expect($provider->availableModels())->toBe(['old/model:free'])
        ->and($provider->availableModels(refresh: true))->toBe(['new/model:free']);
});

it('fetches Gemini models that support text generation', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'models' => [
                [
                    'name' => 'models/gemini-live',
                    'supportedGenerationMethods' => ['generateContent'],
                ],
                [
                    'name' => 'models/embedding-001',
                    'supportedGenerationMethods' => ['embedContent'],
                ],
            ],
        ]),
    ]);

    $provider = new GeminiProvider('test-key');

    expect($provider->availableModels(refresh: true))->toBe(['gemini-live']);
});

it('falls back to configured models when refreshing fails', function (): void {
    config()->set('ai.meta.groq.models', ['configured-model']);
    Http::fake(['api.groq.com/*' => Http::response([], 500)]);

    $provider = new GroqProvider('test-key');

    expect($provider->availableModels(refresh: true))->toBe(['configured-model']);
});
