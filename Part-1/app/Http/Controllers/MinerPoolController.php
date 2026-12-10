<?php

namespace App\Http\Controllers;

use App\Actions\Miners\ChangeMinerPool;
use App\Http\Requests\UpdateMinerPoolRequest;
use App\Models\Miner;
use Illuminate\Http\RedirectResponse;

class MinerPoolController extends Controller
{
    /**
     * PATCH /miners/{miner}/pool
     *
     * Guarded by: auth, throttle:pool-updates (route), MinerPolicy::updatePool
     * (UpdateMinerPoolRequest::authorize) and StratumUrl validation.
     */
    public function update(UpdateMinerPoolRequest $request, Miner $miner, ChangeMinerPool $changePool): RedirectResponse
    {
        $changed = $changePool(
            actor: $request->user(),
            miner: $miner,
            newPoolUrl: $request->validated('pool_url'),
            ip: (string) $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('miners.show', $miner)
            ->with('status', $changed ? 'Pool URL updated.' : 'Pool URL unchanged.');
    }
}
