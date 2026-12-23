<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\ItemPhotoController;
use App\Http\Controllers\ThemePreferenceController;
use App\Livewire\Admin\AuditTrail;
use App\Livewire\Admin\RecycleBinPage;
use App\Livewire\Admin\Roles;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Users;
use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Home;
use App\Livewire\Masters\Categories;
use App\Livewire\Masters\Departments;
use App\Livewire\Masters\Items;
use App\Livewire\Masters\Machines;
use App\Livewire\Masters\Suppliers;
use App\Livewire\Masters\SupplierShow;
use App\Livewire\Masters\Uoms;
use App\Livewire\Reports\ConsumptionAnalysis;
use App\Livewire\Reports\FinancialYearComparison;
use App\Livewire\Reports\InwardAnalysis;
use App\Livewire\Reports\StockAnalysis;
use App\Livewire\Stock\InwardForm;
use App\Livewire\Stock\InwardIndex;
use App\Livewire\Stock\InwardShow;
use App\Livewire\Stock\ItemDetails;
use App\Livewire\Stock\OpeningStockForm;
use App\Livewire\Stock\OpeningStockImport;
use App\Livewire\Stock\OpeningStockIndex;
use App\Livewire\Stock\OpeningStockShow;
use App\Livewire\Stock\OutwardForm;
use App\Livewire\Stock\OutwardIndex;
use App\Livewire\Stock\OutwardShow;
use App\Livewire\Stock\StockLedger;
use App\Livewire\StyleGuide;
use Illuminate\Support\Facades\Route;

/*
 | The application (TallStackUI + Livewire). Everything lives under /app; the old /admin addresses redirect here (routes/web.php).
 */
Route::prefix('app')->name('sms.')->group(function () {
    Route::get('/login', Login::class)->middleware('guest')->name('login');
    Route::get('/forgot-password', ForgotPassword::class)->middleware('guest')->name('forgot-password');
    Route::get('/reset-password/{token}', ResetPassword::class)->middleware('guest')->name('reset-password');

    // Signed in and active. A pending temporary password confines the user to /app/password and sign-out.
    Route::middleware(['auth', 'active'])->group(function () {
        Route::post('/logout', LogoutController::class)->name('logout');
        Route::post('/theme', ThemePreferenceController::class)->name('theme');
        Route::get('/password', ChangePassword::class)->name('password');
        Route::get('/search', GlobalSearchController::class)->middleware('throttle:60,1')->name('search');

        Route::get('/', Home::class)->name('home');
        Route::get('/stock/item-details', ItemDetails::class)->name('stock.item-details');
        Route::get('/masters/suppliers/{id}', SupplierShow::class)->whereNumber('id')->name('masters.suppliers.show');
        Route::get('/item-photos/{item}', ItemPhotoController::class)->whereNumber('item')->name('item-photo');

        // Stock Management. Detail and edit routes take a numeric id; each screen authorises through the voucher policy.
        Route::prefix('stock')->name('stock.')->group(function () {
            Route::get('/ledger', StockLedger::class)->name('ledger');

            Route::get('/opening', OpeningStockIndex::class)->name('opening');
            Route::get('/opening/create', OpeningStockForm::class)->name('opening.create');
            Route::get('/opening/import', OpeningStockImport::class)->name('opening.import');
            Route::get('/opening/{id}', OpeningStockShow::class)->whereNumber('id')->name('opening.show');
            Route::get('/opening/{id}/edit', OpeningStockForm::class)->whereNumber('id')->name('opening.edit');

            Route::get('/inward', InwardIndex::class)->name('inward');
            Route::get('/inward/create', InwardForm::class)->name('inward.create');
            Route::get('/inward/{id}', InwardShow::class)->whereNumber('id')->name('inward.show');
            Route::get('/inward/{id}/edit', InwardForm::class)->whereNumber('id')->name('inward.edit');

            Route::get('/outward', OutwardIndex::class)->name('outward');
            Route::get('/outward/create', OutwardForm::class)->name('outward.create');
            Route::get('/outward/{id}', OutwardShow::class)->whereNumber('id')->name('outward.show');
            Route::get('/outward/{id}/edit', OutwardForm::class)->whereNumber('id')->name('outward.edit');
        });

        // Master Management (each screen authorises through its policy: Admin-only masters return 403 to Operators).
        Route::prefix('masters')->name('masters.')->group(function () {
            Route::get('/uoms', Uoms::class)->name('uoms');
            Route::get('/categories', Categories::class)->name('categories');
            Route::get('/departments', Departments::class)->name('departments');
            Route::get('/machines', Machines::class)->name('machines');
            Route::get('/suppliers', Suppliers::class)->name('suppliers');
            Route::get('/items', Items::class)->name('items');
        });

        // The old Cost Centre Consumption page was merged into Consumption Analysis (Admin gets the value view and the grouping selector there).
        Route::redirect('/cost-centre/consumption', '/app/reports/consumption');

        // Reports: four analytical pages for both roles. Money is produced for Admin only (the services never select it for others).
        Route::prefix('reports')->name('reports.')->middleware('can:reports.view')->group(function () {
            Route::get('/stock', StockAnalysis::class)->name('stock');
            Route::get('/inward', InwardAnalysis::class)->name('inward');
            Route::get('/consumption', ConsumptionAnalysis::class)->name('consumption');
            Route::get('/financial-year', FinancialYearComparison::class)->name('financial-year');
        });

        // Administration & Control (Admin only; each screen also authorises through its policy).
        Route::prefix('admin')->name('admin.')->middleware('can:admin-only')->group(function () {
            Route::get('/users', Users::class)->name('users');
            Route::get('/roles', Roles::class)->name('roles');
            Route::get('/audit-trail', AuditTrail::class)->name('audit');
            Route::get('/recycle-bin', RecycleBinPage::class)->name('recycle');
            Route::get('/settings', Settings::class)->name('settings');
        });

        // Admin-only design reference (Milestone 0).
        Route::get('/style-guide', StyleGuide::class)->middleware('can:admin-only')->name('style-guide');
    });
});
