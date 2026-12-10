<?php

namespace App\Actions\Miners;

use App\Models\Miner;
use App\Models\PoolChangeLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChangeMinerPool
{
    /**
     * Change the pool URL and write the audit entry in the same transaction,
     * so there can never be a pool change without its audit record (or vice versa).
     *
     * @return bool false when the URL was already set (nothing changed, nothing logged)
     */
    public function __invoke(User $actor, Miner $miner, string $newPoolUrl, string $ip, ?string $userAgent): bool
    {
        return DB::transaction(function () use ($actor, $miner, $newPoolUrl, $ip, $userAgent) {
            // Re-read under a row lock so two concurrent changes log the correct "old" value.
            $locked = Miner::query()->whereKey($miner->getKey())->lockForUpdate()->firstOrFail();

            $old = $locked->pool_url;

            if ($old === $newPoolUrl) {
                return false;
            }

            $locked->update(['pool_url' => $newPoolUrl]);

            PoolChangeLog::create([
                'miner_id' => $locked->getKey(),
                'user_id' => $actor->getKey(),
                'old_pool_url' => $old,
                'new_pool_url' => $newPoolUrl,
                'ip_address' => $ip,
                'user_agent' => $userAgent !== null ? Str::limit($userAgent, 250, '') : null,
            ]);

            $miner->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }
}
