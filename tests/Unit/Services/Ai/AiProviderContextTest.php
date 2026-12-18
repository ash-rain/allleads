<?php

use App\Models\AiSetting;
use App\Services\Ai\AiProviderContext;

it('uses the stored provider key only while running the callback', function (): void {
    config()->set('ai.providers.openrouter.key', 'environment-key');

    $setting = AiSetting::factory()->create([
        'provider' => 'openrouter',
        'openrouter_api_key' => 'business-key',
    ]);

    $result = AiProviderContext::using(
        $setting,
        fn () => config('ai.providers.openrouter.key')
    );

    expect($result)->toBe('business-key')
        ->and(config('ai.providers.openrouter.key'))->toBe('environment-key');
});

it('restores provider configuration after a callback fails', function (): void {
    config()->set('ai.providers.openrouter.key', 'environment-key');

    $setting = AiSetting::factory()->create([
        'provider' => 'openrouter',
        'openrouter_api_key' => 'business-key',
    ]);

    try {
        AiProviderContext::using($setting, function (): never {
            throw new RuntimeException('AI request failed.');
        });
    } catch (RuntimeException) {
    }

    expect(config('ai.providers.openrouter.key'))->toBe('environment-key');
});

it('reports missing credentials when an AI operation fails', function (): void {
    config()->set('ai.providers.openrouter.key');

    $setting = AiSetting::factory()->create([
        'provider' => 'openrouter',
        'openrouter_api_key' => null,
    ]);

    expect(fn () => AiProviderContext::using(
        $setting,
        fn () => throw new RuntimeException('Provider rejected the request.')
    ))
        ->toThrow(
            RuntimeException::class,
            'No API key is configured for the AI provider [openrouter].'
        );
});

it('allows faked AI operations without credentials', function (): void {
    config()->set('ai.providers.openrouter.key');

    $setting = AiSetting::factory()->create([
        'provider' => 'openrouter',
        'openrouter_api_key' => null,
    ]);

    expect(AiProviderContext::using($setting, fn () => 'faked response'))
        ->toBe('faked response');
});
