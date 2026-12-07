<?php

use App\Livewire\StyleGuide;
use Illuminate\Support\Facades\Route;

/*
 | New TallStackUI application (migration plan: docs/09). Served under /app while Filament keeps /admin;
 | Filament is removed at Milestone 9. Every route here requires an active, signed-in user.
 */
Route::middleware(['auth', 'active'])->prefix('app')->name('sms.')->group(function () {
    // Admin-only design reference (Milestone 0).
    Route::get('/style-guide', StyleGuide::class)->middleware('can:admin-only')->name('style-guide');
});
