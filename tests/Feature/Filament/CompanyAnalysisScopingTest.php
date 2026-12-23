<?php

use App\Filament\Pages\BusinessGeoAnalysis;
use App\Filament\Pages\BusinessIntelligence;
use App\Models\Business;
use App\Models\GeoAnalysis;
use App\Models\TrendAnalysis;
use App\Models\User;
use Filament\Facades\Filament;

it('scopes company trend analyses to the active business', function (): void {
    $user = User::factory()->create();
    $business = Business::factory()->create();
    $otherBusiness = Business::factory()->create();
    $business->users()->attach($user, ['role' => 'owner']);
    $otherBusiness->users()->attach($user, ['role' => 'owner']);

    TrendAnalysis::factory()->create([
        'user_id' => $user->id,
        'business_id' => $business->id,
        'topic' => 'Visible business topic',
    ]);
    TrendAnalysis::factory()->create([
        'user_id' => $user->id,
        'business_id' => $otherBusiness->id,
        'topic' => 'Hidden business topic',
    ]);

    Filament::shouldReceive('getTenant')->andReturn($business);

    $topics = app(BusinessIntelligence::class)
        ->getViewData()['analyses']
        ->pluck('topic');

    expect($topics)->toContain('Visible business topic')
        ->not->toContain('Hidden business topic');
});

it('scopes company geo analyses to the active business', function (): void {
    $user = User::factory()->create();
    $business = Business::factory()->create();
    $otherBusiness = Business::factory()->create();
    $business->users()->attach($user, ['role' => 'owner']);
    $otherBusiness->users()->attach($user, ['role' => 'owner']);

    GeoAnalysis::factory()->pending()->create([
        'user_id' => $user->id,
        'business_id' => $business->id,
        'url' => 'https://visible.example.com',
    ]);
    GeoAnalysis::factory()->pending()->create([
        'user_id' => $user->id,
        'business_id' => $otherBusiness->id,
        'url' => 'https://hidden.example.com',
    ]);

    Filament::shouldReceive('getTenant')->andReturn($business);

    $urls = app(BusinessGeoAnalysis::class)
        ->getViewData()['analyses']
        ->pluck('url');

    expect($urls)->toContain('https://visible.example.com')
        ->not->toContain('https://hidden.example.com');
});
