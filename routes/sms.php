<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Livewire\Admin\AuditTrail;
use App\Livewire\Admin\RecycleBinPage;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Users;
use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\Login;
use App\Livewire\Home;
use App\Livewire\Masters\Categories;
use App\Livewire\Masters\Departments;
use App\Livewire\Masters\Items;
use App\Livewire\Masters\Machines;
use App\Livewire\Masters\Suppliers;
use App\Livewire\Masters\Uoms;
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

        // Master Management (each screen authorises through its policy: Admin-only masters return 403 to Operators).
        Route::prefix('masters')->name('masters.')->group(function () {
            Route::get('/uoms', Uoms::class)->name('uoms');
            Route::get('/categories', Categories::class)->name('categories');
            Route::get('/departments', Departments::class)->name('departments');
            Route::get('/machines', Machines::class)->name('machines');
            Route::get('/suppliers', Suppliers::class)->name('suppliers');
            Route::get('/items', Items::class)->name('items');
        });

        // Administration & Control (Admin only; each screen also authorises through its policy).
        Route::prefix('admin')->name('admin.')->middleware('can:admin-only')->group(function () {
            Route::get('/users', Users::class)->name('users');
            Route::get('/audit-trail', AuditTrail::class)->name('audit');
            Route::get('/recycle-bin', RecycleBinPage::class)->name('recycle');
            Route::get('/settings', Settings::class)->name('settings');
        });

        // Admin-only design reference (Milestone 0).
        Route::get('/style-guide', StyleGuide::class)->middleware('can:admin-only')->name('style-guide');
    });
});
