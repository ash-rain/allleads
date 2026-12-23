<?php

namespace App\Policies;

use App\Models\Playbook;
use App\Models\User;

class PlaybookPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Playbook $playbook): bool
    {
        return $playbook->isGlobal() || $this->ownsBusiness($user, $playbook);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Playbook $playbook): bool
    {
        return $this->ownsBusiness($user, $playbook);
    }

    public function delete(User $user, Playbook $playbook): bool
    {
        return $this->ownsBusiness($user, $playbook);
    }

    public function deleteAny(User $user): bool
    {
        return true;
    }

    private function ownsBusiness(User $user, Playbook $playbook): bool
    {
        return $playbook->business_id !== null
            && $user->businesses()->whereKey($playbook->business_id)->exists();
    }
}
