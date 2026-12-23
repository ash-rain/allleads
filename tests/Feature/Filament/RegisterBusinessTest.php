<?php

use App\Filament\Pages\Auth\RegisterBusiness;
use App\Filament\Pages\Prospecting;
use App\Models\Business;
use App\Models\Territory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('renders the register page with the AI settings step first', function (): void {
    actingAsAdmin();

    Livewire::test(RegisterBusiness::class)
        ->assertSuccessful()
        ->assertSeeInOrder([
            __('business.register_step_ai'),
            __('business.register_step_business'),
            __('business.register_step_territory'),
        ])
        ->assertSet(
            'data.ai.model',
            config('ai.meta.'.config('ai.default', 'openrouter').'.default_model')
        );
});

it('saves AI settings on the new business when registering', function (): void {
    $admin = actingAsAdmin();

    $component = Livewire::test(RegisterBusiness::class)
        ->fillForm([
            'ai' => [
                'provider' => 'groq',
                'model' => 'llama-3.3-70b-versatile',
                'groq_api_key' => 'gsk_test-key',
                'language' => 'German',
            ],
            'name' => 'Acme Ltd',
            'territory' => [
                'name' => 'Manchester',
                'radius_km' => 15,
                'latitude' => 53.4807593,
                'longitude' => -2.2426305,
            ],
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $business = Business::where('name', 'Acme Ltd')->firstOrFail();

    expect($business->aiSetting)
        ->provider->toBe('groq')
        ->model->toBe('llama-3.3-70b-versatile')
        ->language->toBe('German')
        ->groq_api_key->toBe('gsk_test-key');

    $territory = Territory::where('business_id', $business->id)->sole();

    expect($territory)
        ->name->toBe('Manchester')
        ->radius_km->toBe('15.0')
        ->latitude->toBe('53.4807593')
        ->longitude->toBe('-2.2426305')
        ->created_by->toBe($admin->id);

    $component->assertRedirect(Prospecting::getUrl(tenant: $business));
});

it('tests the selected AI model before advancing to the business step', function (): void {
    actingAsAdmin();

    Http::fake(function (Request $request) {
        if ($request->method() === 'GET') {
            return Http::response([
                'object' => 'list',
                'data' => [['id' => 'llama-3.3-70b-versatile']],
            ]);
        }

        return Http::response([
            'choices' => [['message' => ['content' => 'OK']]],
        ]);
    });

    Livewire::test(RegisterBusiness::class)
        ->fillForm([
            'ai' => [
                'provider' => 'groq',
                'model' => 'llama-3.3-70b-versatile',
                'groq_api_key' => 'gsk_test-key',
                'language' => 'English',
            ],
        ])
        ->goToNextWizardStep()
        ->assertDispatched('next-wizard-step')
        ->assertNotified(__('ai.test_model_success'));

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->data()['model'] === 'llama-3.3-70b-versatile'
        && $request->data()['max_tokens'] === 256);
});

it('does not advance from AI settings when the selected model fails', function (): void {
    actingAsAdmin();

    Http::fake(function (Request $request) {
        if ($request->method() === 'GET') {
            return Http::response([
                'object' => 'list',
                'data' => [['id' => 'llama-3.3-70b-versatile']],
            ]);
        }

        return Http::response(['error' => 'Unauthorized'], 401);
    });

    Livewire::test(RegisterBusiness::class)
        ->fillForm([
            'ai' => [
                'provider' => 'groq',
                'model' => 'llama-3.3-70b-versatile',
                'groq_api_key' => 'gsk_invalid-key',
                'language' => 'English',
            ],
        ])
        ->goToNextWizardStep()
        ->assertNotDispatched('next-wizard-step')
        ->assertNotified(__('ai.test_model_failed'));

    expect(Http::recorded(
        fn (Request $request): bool => $request->method() === 'POST'
    ))->toHaveCount(1);
});
