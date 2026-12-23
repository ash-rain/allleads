<?php

namespace App\Traits;

use App\Models\Playbook;
use Illuminate\Database\Eloquent\Builder;

trait HasPlaybooks
{
    public ?int $selectedPlaybookId = null;

    /**
     * @return array<int|string, string>
     */
    public function getPlaybookOptions(): array
    {
        return Playbook::selectableBy((int) filament()->getTenant()->getKey())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    /**
     * @param  array<int|string>  $values
     * @return array<int|string, string>
     */
    public function getPlaybookOptionLabels(array $values): array
    {
        return Playbook::selectableBy((int) filament()->getTenant()->getKey())
            ->whereKey($values)
            ->pluck('name', 'id')
            ->toArray();
    }

    /**
     * @return array<int|string, string>
     */
    public function getPlaybookSearchResults(string $search): array
    {
        return Playbook::selectableBy((int) filament()->getTenant()->getKey())
            ->where('name', 'like', '%'.$search.'%')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    public function applyPlaybook(?int $id): void
    {
        $this->selectedPlaybookId = $id;

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function getTableQuery(): Builder
    {
        $query = parent::getTableQuery();

        if ($this->selectedPlaybookId) {
            $playbook = Playbook::selectableBy((int) filament()->getTenant()->getKey())
                ->find($this->selectedPlaybookId);
            $playbook?->applyToQuery($query);
        }

        return $query;
    }
}
