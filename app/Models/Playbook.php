<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;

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

        $hasWebsite = $this->booleanFilter($filters, 'has_website');
        if (! empty($filters['no_website']) || $hasWebsite === false) {
            $query->whereNull('website');
        } elseif ($hasWebsite === true) {
            $query->whereNotNull('website');
        }

        $hasEmail = $this->booleanFilter($filters, 'has_email');
        if ($hasEmail === true) {
            $query->where(fn (Builder $query) => $query
                ->whereNotNull('email')
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotNull('email_addresses')
                    ->whereJsonLength('email_addresses', '>', 0)));
        } elseif ($hasEmail === false) {
            $query->whereNull('email')
                ->where(fn (Builder $query) => $query
                    ->whereNull('email_addresses')
                    ->orWhereJsonLength('email_addresses', 0));
        }

        $hasPhone = $this->booleanFilter($filters, 'has_phone');
        if ($hasPhone === true) {
            $query->where(fn (Builder $query) => $query
                ->whereNotNull('phone')
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotNull('phone_numbers')
                    ->whereJsonLength('phone_numbers', '>', 0)));
        } elseif ($hasPhone === false) {
            $query->whereNull('phone')
                ->where(fn (Builder $query) => $query
                    ->whereNull('phone_numbers')
                    ->orWhereJsonLength('phone_numbers', 0));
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

    public function applyToProspectingQuery(Builder|Relation $query): Builder|Relation
    {
        $filters = $this->filters ?? [];

        $hasWebsite = $this->booleanFilter($filters, 'has_website');
        if (! empty($filters['no_website']) || $hasWebsite === false) {
            $query->whereNull('website');
        } elseif ($hasWebsite === true) {
            $query->whereNotNull('website');
        }

        $hasEmail = $this->booleanFilter($filters, 'has_email');
        if ($hasEmail === true) {
            $query->where(fn (Builder $query) => $query
                ->whereNotNull('email')
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotNull('email_addresses')
                    ->whereJsonLength('email_addresses', '>', 0)));
        } elseif ($hasEmail === false) {
            $query->whereNull('email')
                ->where(fn (Builder $query) => $query
                    ->whereNull('email_addresses')
                    ->orWhereJsonLength('email_addresses', 0));
        }

        $hasPhone = $this->booleanFilter($filters, 'has_phone');
        if ($hasPhone === true) {
            $query->where(fn (Builder $query) => $query
                ->whereNotNull('phone')
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotNull('phone_numbers')
                    ->whereJsonLength('phone_numbers', '>', 0)));
        } elseif ($hasPhone === false) {
            $query->whereNull('phone')
                ->where(fn (Builder $query) => $query
                    ->whereNull('phone_numbers')
                    ->orWhereJsonLength('phone_numbers', 0));
        }

        if (isset($filters['rating_min']) && is_numeric($filters['rating_min'])) {
            $query->where('review_rating', '>=', (float) $filters['rating_min']);
        }

        if (isset($filters['rating_max']) && is_numeric($filters['rating_max'])) {
            $query->where('review_rating', '<=', (float) $filters['rating_max']);
        }

        if (isset($filters['review_count_min']) && is_numeric($filters['review_count_min'])) {
            $query->where('review_count', '>=', (int) $filters['review_count_min']);
        }

        if (isset($filters['review_count_max']) && is_numeric($filters['review_count_max'])) {
            $query->where('review_count', '<=', (int) $filters['review_count_max']);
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

        $hasWebsite = $this->booleanFilter($filters, 'has_website');
        if (! empty($filters['no_website']) || $hasWebsite === false) {
            $parts[] = __('playbooks.filter_no_website');
        } elseif ($hasWebsite === true) {
            $parts[] = __('playbooks.filter_has_website');
        }

        $hasEmail = $this->booleanFilter($filters, 'has_email');
        if ($hasEmail === true) {
            $parts[] = __('playbooks.filter_has_email');
        } elseif ($hasEmail === false) {
            $parts[] = __('playbooks.filter_no_email');
        }

        $hasPhone = $this->booleanFilter($filters, 'has_phone');
        if ($hasPhone === true) {
            $parts[] = __('playbooks.filter_has_phone');
        } elseif ($hasPhone === false) {
            $parts[] = __('playbooks.filter_no_phone');
        }

        if (isset($filters['rating_min']) && is_numeric($filters['rating_min'])) {
            $parts[] = __('playbooks.filter_rating_min_summary', ['min' => $filters['rating_min']]);
        }

        if (isset($filters['rating_max']) && is_numeric($filters['rating_max'])) {
            $parts[] = __('playbooks.filter_rating_max_summary', ['max' => $filters['rating_max']]);
        }

        if (isset($filters['review_count_min']) && is_numeric($filters['review_count_min'])) {
            $parts[] = __('playbooks.filter_review_count_min_summary', ['min' => $filters['review_count_min']]);
        }

        if (isset($filters['review_count_max']) && is_numeric($filters['review_count_max'])) {
            $parts[] = __('playbooks.filter_review_count_max_summary', ['max' => $filters['review_count_max']]);
        }

        if (! empty($filters['categories']) && is_array($filters['categories'])) {
            $parts[] = implode(', ', $filters['categories']);
        }

        return implode(' · ', $parts) ?: '—';
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function booleanFilter(array $filters, string $key): ?bool
    {
        if (! array_key_exists($key, $filters) || $filters[$key] === null || $filters[$key] === '') {
            return null;
        }

        return filter_var($filters[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
