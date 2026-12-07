<?php

namespace App\Providers;

use App\Listeners\RecordAuthEvents;
use App\Models\LegacySource;
use App\Models\User;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Keep row actions at the start of each row so they stay reachable on phones/tablets.
        Table::configureUsing(fn (Table $table) => $table->recordActionsPosition(RecordActionsPosition::BeforeCells));

        // Ledger rows posted by the removed returns/verification modules still name their old source classes.
        Relation::morphMap([
            'App\Models\DepartmentReturn' => LegacySource::class,
            'App\Models\SupplierReturn' => LegacySource::class,
            'App\Models\StockVerification' => LegacySource::class,
        ], merge: true);

        Gate::define('admin-only', fn (User $user): bool => $user->isAdmin());

        Event::listen(Login::class, [RecordAuthEvents::class, 'handleLogin']);
        Event::listen(Logout::class, [RecordAuthEvents::class, 'handleLogout']);
        Event::listen(Failed::class, [RecordAuthEvents::class, 'handleFailed']);
    }
}
