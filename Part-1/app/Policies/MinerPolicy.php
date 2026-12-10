<?php

namespace App\Policies;

use App\Models\Miner;
use App\Models\User;

/**
 * Ownership is the only thing that grants access to a miner.
 * Registered automatically by Laravel's policy auto-discovery (Miner -> MinerPolicy).
 */
class MinerPolicy
{
    public function view(User $user, Miner $miner): bool
    {
        return $this->owns($user, $miner);
    }

    public function updatePool(User $user, Miner $miner): bool
    {
        return $this->owns($user, $miner);
    }

    private function owns(User $user, Miner $miner): bool
    {
        // Strict comparison on integers: never compare against request input.
        return $user->getKey() === $miner->user_id;
    }
}
