<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;

class ResetUserPassword extends Command
{
    protected $signature = 'sms:reset-password {email : Login email of an existing user} {--admin : Also make the account an active Admin}';

    protected $description = 'Set a new password for an existing user (recovery while mail is not configured). The password is prompted, never passed as an argument.';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $password = password('New password (min 12 characters)', required: true);
        $validator = Validator::make(['password' => $password], ['password' => ['required', Password::min(12)->letters()->numbers()]]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $before = ['role' => $user->role?->value, 'is_active' => $user->is_active];
        $user->password = Hash::make($password);
        $user->forceFill(['remember_token' => null]);
        if ($this->option('admin')) {
            $user->forceFill(['role' => Role::Admin, 'is_active' => true]);
        }
        $user->save();
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();

        AuditLogger::record('user.password_reset_cli', $user, before: $before, after: ['role' => $user->role?->value, 'is_active' => $user->is_active, 'via' => 'sms:reset-password'], actor: $user);

        $this->info("Password updated for {$user->email} (role: {$user->role?->label()}).");

        return self::SUCCESS;
    }
}
