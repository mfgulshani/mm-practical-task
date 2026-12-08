<?php

use App\Http\Controllers\MinerController;
use App\Http\Controllers\MinerPoolController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Auth routes (login, register, 2FA challenge, 2FA management) are registered by Laravel Fortify.

Route::redirect('/', '/miners');

Route::middleware('auth')->group(function () {
    Route::get('/miners', [MinerController::class, 'index'])->name('miners.index');
    Route::get('/miners/create', [MinerController::class, 'create'])->name('miners.create');
    Route::post('/miners', [MinerController::class, 'store'])
        ->middleware('throttle:miner-writes')
        ->name('miners.store');
    Route::get('/miners/{miner}', [MinerController::class, 'show'])->name('miners.show');

    // Owner-only (MinerPolicy::updatePool), rate limited, audited.
    Route::patch('/miners/{miner}/pool', [MinerPoolController::class, 'update'])
        ->middleware('throttle:pool-updates')
        ->name('miners.pool.update');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])
        ->middleware('throttle:avatar-uploads')
        ->name('profile.avatar.update');
    Route::get('/profile/avatar', [ProfileController::class, 'showAvatar'])->name('profile.avatar.show');

    // 2FA management page. Fortify's enable/confirm/disable endpoints also require a
    // recent password confirmation; putting it on this GET page makes the redirect flow clean.
    Route::get('/profile/two-factor', [ProfileController::class, 'twoFactor'])
        ->middleware('password.confirm')
        ->name('profile.two-factor');
});
