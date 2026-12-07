<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;
use SensitiveParameter;

/** My profile: name and password. The email is the login identity and is changed by an Admin only. */
class EditProfile extends BaseEditProfile
{
    public function getSubheading(): ?string
    {
        return auth()->user()?->must_change_password
            ? 'You are signed in with a temporary password. Set your own password to continue.'
            : null;
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->disabled()->dehydrated(false)->helperText('Your login email. Ask an Admin if it needs to change.');
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->rule(Password::min(12)->letters()->numbers())
            ->helperText('At least 12 characters with letters and numbers.');
    }

    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        $changedPassword = filled($data['password'] ?? null);

        $record = parent::handleRecordUpdate($record, $data);

        if ($changedPassword && $record->must_change_password) {
            $record->forceFill(['must_change_password' => false])->save();
        }

        return $record;
    }

    protected function getRedirectUrl(): ?string
    {
        return filament()->getUrl();
    }
}
