<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailCampaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'status',
        'provider',
        'model',
        'style_settings',
        'lead_count',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'style_settings' => 'array',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function drafts(): HasMany
    {
        return $this->hasMany(EmailDraft::class, 'campaign_id');
    }

    public function threads(): HasMany
    {
        return $this->hasMany(EmailThread::class);
    }
}
