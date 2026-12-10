<?php

namespace App\Models;

use Database\Factories\MinerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * user_id is deliberately NOT fillable: ownership is only ever set through
 * $user->miners()->create(...), so a request can never assign a miner to someone else.
 */
#[Fillable(['name', 'ip_address', 'pool_url', 'worker_name'])]
class Miner extends Model
{
    /** @use HasFactory<MinerFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function poolChanges(): HasMany
    {
        return $this->hasMany(PoolChangeLog::class)->latest('created_at')->latest('id');
    }
}
