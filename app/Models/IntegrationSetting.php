<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'brevo_enabled',
        'brevo_smtp_key',
        'brevo_login_email',
        'brevo_sender_name',
        'brevo_sender_email',
        'foursquare_enabled',
        'foursquare_api_key',
        'openstreetmap_enabled',
        'openstreetmap_api_key',
    ];

    protected $attributes = [
        'brevo_enabled' => true,
        'foursquare_enabled' => true,
        'openstreetmap_enabled' => true,
    ];

    protected function casts(): array
    {
        return [
            'brevo_enabled' => 'boolean',
            'foursquare_enabled' => 'boolean',
            'openstreetmap_enabled' => 'boolean',
            'brevo_smtp_key' => 'encrypted',
            'brevo_login_email' => 'encrypted',
            'foursquare_api_key' => 'encrypted',
            'openstreetmap_api_key' => 'encrypted',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isEnabled(string $source): bool
    {
        return (bool) match ($source) {
            'brevo' => $this->brevo_enabled,
            'foursquare' => $this->foursquare_enabled,
            'osm', 'openstreetmap' => $this->openstreetmap_enabled,
            default => true,
        };
    }

    public function isEmailConfigured(): bool
    {
        return $this->isEnabled('brevo')
            && (
                (filled($this->brevo_login_email) && filled($this->apiKeyFor('brevo')))
                || (filled(config('services.brevo.login_email')) && filled(config('services.brevo.smtp_key')))
            );
    }

    public function brevoSenderName(): string
    {
        return filled($this->brevo_sender_name)
            ? $this->brevo_sender_name
            : (string) config('mail.from.name', 'AllLeads');
    }

    public function brevoSenderEmail(): string
    {
        return filled($this->brevo_sender_email)
            ? $this->brevo_sender_email
            : (string) config('mail.from.address', 'hello@example.com');
    }

    public function apiKeyFor(string $source): string
    {
        return (string) match ($source) {
            'brevo' => $this->brevo_smtp_key,
            'foursquare' => $this->foursquare_api_key,
            'osm', 'openstreetmap' => $this->openstreetmap_api_key,
            default => '',
        };
    }
}
