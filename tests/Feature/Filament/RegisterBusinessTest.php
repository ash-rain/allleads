<?php

use App\Filament\Pages\Auth\RegisterBusiness;
use App\Models\Business;
use Livewire\Livewire;

it('renders the register page with the AI settings step first', function (): void {
    actingAsAdmin();

    Livewire::test(RegisterBusiness::class)
        ->assertSuccessful()
        ->assertSeeInOrder([__('business.register_step_ai'), __('business.register_step_business')]);
});

it('saves AI settings on the new business when registering', function (): void {
    $admin = actingAsAdmin();

    Livewire::test(RegisterBusiness::class)
        ->fillForm([
            'ai' => [
                'provider' => 'groq',
                'model' => 'llama-3.3-70b-versatile',
                'groq_api_key' => 'gsk_test-key',
                'language' => 'German',
            ],
            'name' => 'Acme Ltd',
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $business = Business::where('name', 'Acme Ltd')->firstOrFail();

    expect($business->aiSetting)
        ->provider->toBe('groq')
        ->model->toBe('llama-3.3-70b-versatile')
        ->language->toBe('German')
        ->groq_api_key->toBe('gsk_test-key');
});
