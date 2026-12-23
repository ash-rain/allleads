<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property array<string, mixed>|null $filters */
class Playbook extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'icon',
        'filters',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    // ─── Relationships ──────────────────────────────────────────────────────

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function scopeAvailableTo(Builder $query, int $businessId): Builder
    {
        return $query->where(function (Builder $query) use ($businessId): void {
            $query->whereNull('business_id')
                ->orWhere('business_id', $businessId);
        });
    }

    public function scopeSelectableBy(Builder $query, int $businessId): Builder
    {
        return $query->where(function (Builder $query) use ($businessId): void {
            $query->whereNull('business_id')
                ->orWhere(function (Builder $query) use ($businessId): void {
                    $query->where('business_id', $businessId)
                        ->where('is_active', true);
                });
        });
    }

    // ─── Query Modification ─────────────────────────────────────────────────

    public function applyToQuery(Builder $query): Builder
    {
        $filters = $this->filters ?? [];

        if (! empty($filters['no_website'])) {
            $query->whereNull('website');
        }

        if (isset($filters['has_email']) && $filters['has_email'] === true) {
            $query->where(fn (Builder $query) => $query
                ->whereNotNull('email')
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotNull('email_addresses')
                    ->whereJsonLength('email_addresses', '>', 0)));
        }

        if (isset($filters['has_phone']) && $filters['has_phone'] === true) {
            $query->where(fn (Builder $query) => $query
                ->whereNotNull('phone')
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotNull('phone_numbers')
                    ->whereJsonLength('phone_numbers', '>', 0)));
        }

        if (isset($filters['rating_min']) && is_numeric($filters['rating_min'])) {
            $query->where('review_rating', '>=', (float) $filters['rating_min']);
        }

        if (isset($filters['rating_max']) && is_numeric($filters['rating_max'])) {
            $query->where('review_rating', '<=', (float) $filters['rating_max']);
        }

        if (! empty($filters['categories']) && is_array($filters['categories'])) {
            $query->whereIn('category', $filters['categories']);
        }

        if (! empty($filters['tags']) && is_array($filters['tags'])) {
            $query->whereHas('tags', fn ($q) => $q->whereIn('tags.id', $filters['tags']));
        }

        return $query;
    }

    public function applyToProspectingQuery(Builder $query): Builder
    {
        $filters = $this->filters ?? [];

        if (! empty($filters['no_website'])) {
            $query->whereNull('website');
        }

        if (($filters['has_email'] ?? null) === true) {
            $query->where(fn (Builder $query) => $query
                ->whereNotNull('email')
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotNull('email_addresses')
                    ->whereJsonLength('email_addresses', '>', 0)));
        }

        if (($filters['has_phone'] ?? null) === true) {
            $query->where(fn (Builder $query) => $query
                ->whereNotNull('phone')
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotNull('phone_numbers')
                    ->whereJsonLength('phone_numbers', '>', 0)));
        }

        if (isset($filters['rating_min']) && is_numeric($filters['rating_min'])) {
            $query->where('review_rating', '>=', (float) $filters['rating_min']);
        }

        if (isset($filters['rating_max']) && is_numeric($filters['rating_max'])) {
            $query->where('review_rating', '<=', (float) $filters['rating_max']);
        }

        if (! empty($filters['categories']) && is_array($filters['categories'])) {
            $query->whereIn('category', $filters['categories']);
        }

        return $query;
    }

    // ─── Helpers ────────────────────────────────────────────────────────────

    public function isGlobal(): bool
    {
        return $this->business_id === null;
    }

    public function filterSummary(): string
    {
        $filters = $this->filters ?? [];
        $parts = [];

        if (! empty($filters['no_website'])) {
            $parts[] = __('playbooks.filter_no_website');
        }

        if (isset($filters['has_email']) && $filters['has_email'] === true) {
            $parts[] = __('playbooks.filter_has_email');
        }

        if (isset($filters['has_phone']) && $filters['has_phone'] === true) {
            $parts[] = __('playbooks.filter_has_phone');
        }

        if (isset($filters['rating_min']) && is_numeric($filters['rating_min'])) {
            $parts[] = __('playbooks.filter_rating_min_summary', ['min' => $filters['rating_min']]);
        }

        if (isset($filters['rating_max']) && is_numeric($filters['rating_max'])) {
            $parts[] = __('playbooks.filter_rating_max_summary', ['max' => $filters['rating_max']]);
        }

        if (! empty($filters['categories']) && is_array($filters['categories'])) {
            $parts[] = implode(', ', $filters['categories']);
        }

        return implode(' · ', $parts) ?: '—';
    }
}
