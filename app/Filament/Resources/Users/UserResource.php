<?php

namespace App\Filament\Resources\Users;

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/**
 * Admin-only user administration foundation: view accounts, change role, enable/disable.
 * Account creation is via `sms:create-admin` now and secure invitations later (needs mail).
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration & Control';

    protected static ?string $modelLabel = 'user';

    protected static ?int $navigationSort = 10;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn (Role $state): string => $state->label())
                    ->color(fn (Role $state): string => $state === Role::Admin ? 'primary' : 'gray'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('created_at')->dateTime('d M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->recordActions([ActionGroup::make([
                Action::make('changeRole')
                    ->label('Change role')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->schema([
                        Select::make('role')->options(Role::options())->required(),
                    ])
                    ->fillForm(fn (User $record): array => ['role' => $record->role->value])
                    ->action(function (User $record, array $data): void {
                        $role = Role::from($data['role']);

                        if ($role === $record->role) {
                            return;
                        }

                        if ($reason = static::blockReason($record)) {
                            Notification::make()->title($reason)->danger()->send();

                            return;
                        }

                        $record->changeRole($role);
                        Notification::make()->title('Role updated')->success()->send();
                    }),
                Action::make('resetPassword')
                    ->label('Reset password')
                    ->icon(Heroicon::OutlinedKey)
                    ->requiresConfirmation()
                    ->modalDescription('A new temporary password is generated and shown once. The user is signed out everywhere and must set their own password at next sign-in.')
                    ->action(function (User $record): void {
                        if ($record->is(Auth::user())) {
                            Notification::make()->title('Change your own password from My profile.')->danger()->send();

                            return;
                        }

                        static::announceTemporaryPassword($record, $record->issueTemporaryPassword(), 'Password reset');
                    }),
                Action::make('disable')
                    ->label('Disable')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('The user will be signed out immediately and cannot sign in again until re-enabled.')
                    ->visible(fn (User $record): bool => $record->is_active)
                    ->action(function (User $record): void {
                        if ($reason = static::blockReason($record)) {
                            Notification::make()->title($reason)->danger()->send();

                            return;
                        }

                        $record->disable();
                        Notification::make()->title('User disabled and sessions revoked')->success()->send();
                    }),
                Action::make('enable')
                    ->label('Enable')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => ! $record->is_active)
                    ->action(function (User $record): void {
                        $record->enable();
                        Notification::make()->title('User enabled')->success()->send();
                    }),
            ])]);
    }

    /** Shown once to the acting Admin only (a browser toast; never written to the database or audit log). */
    public static function announceTemporaryPassword(User $user, string $password, string $title): void
    {
        Notification::make()
            ->title("{$title}: {$user->email}")
            ->body("Temporary password: {$password}  —  shown once, copy it now and give it to the user privately. They must change it at first sign-in.")
            ->success()
            ->persistent()
            ->send();
    }

    /** Server-side guard: an Admin cannot lock themselves out or remove the last active Admin. */
    public static function blockReason(User $record): ?string
    {
        if ($record->is(Auth::user())) {
            return 'You cannot change your own role or status.';
        }

        if ($record->isLastActiveAdmin()) {
            return 'The last active Admin cannot be demoted or disabled.';
        }

        return null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
