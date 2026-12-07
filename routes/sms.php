<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\Login;
use App\Livewire\Home;
use App\Livewire\StyleGuide;
use Illuminate\Support\Facades\Route;

/*
 | New TallStackUI application (migration plan: docs/09). Served under /app while Filament keeps /admin;
 | Filament is removed at Milestone 9.
 */
Route::prefix('app')->name('sms.')->group(function () {
    Route::get('/login', Login::class)->middleware('guest')->name('login');

    // Signed in and active. A pending temporary password confines the user to /app/password and sign-out.
    Route::middleware(['auth', 'active'])->group(function () {
        Route::post('/logout', LogoutController::class)->name('logout');
        Route::get('/password', ChangePassword::class)->name('password');

        Route::get('/', Home::class)->name('home');

        // Admin-only design reference (Milestone 0).
        Route::get('/style-guide', StyleGuide::class)->middleware('can:admin-only')->name('style-guide');
    });
});
