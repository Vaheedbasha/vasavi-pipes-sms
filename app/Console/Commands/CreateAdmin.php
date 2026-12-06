<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    protected $signature = 'sms:create-admin {--name= : Full name} {--email= : Login email}';

    protected $description = 'Create an Admin account (controlled first-admin setup). The password is prompted, never passed as an argument.';

    public function handle(): int
    {
        $name = $this->option('name') ?: text('Full name', required: true);
        $email = $this->option('email') ?: text('Email', required: true);
        $password = password('Password (min 12 characters)', required: true);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', Password::min(12)->letters()->numbers()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->forceFill(['role' => Role::Admin, 'is_active' => true, 'email_verified_at' => now()])->save();

        AuditLogger::record('user.created', $user, after: ['role' => Role::Admin->value, 'via' => 'sms:create-admin'], actor: $user);

        $this->info("Admin account created for {$email}.");

        return self::SUCCESS;
    }
}
