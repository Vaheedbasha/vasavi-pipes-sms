<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\Role;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createUser')
                ->label('Create user')
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => Gate::allows('create', User::class))
                ->modalHeading('Create user')
                ->modalDescription('A temporary password is generated and shown once. The user must set their own password at first sign-in.')
                ->modalSubmitActionLabel('Create user')
                ->schema([
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('email')->label('Login email')->email()->required()->maxLength(255)->unique(User::class, 'email'),
                    Select::make('role')->label('Access (role)')->options(Role::options())->required()
                        ->helperText('Admin: everything, including approvals, costs and users. Stores Operator: day-to-day stock entries, quantity views only.'),
                ])
                ->action(function (array $data): void {
                    Gate::authorize('create', User::class);

                    [$user, $password] = User::provision($data['name'], $data['email'], Role::from($data['role']));

                    UserResource::announceTemporaryPassword($user, $password, 'User created');
                }),
        ];
    }
}
