<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class BootstrapAdministratorCommand extends Command
{
    protected $signature = 'app:bootstrap-admin';

    protected $description = 'Create the first administrator in an empty local database';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('This command is only available in the local environment.');

            return self::FAILURE;
        }

        if (User::query()->exists()) {
            $this->error('Administrator setup is only allowed when no user accounts exist.');

            return self::FAILURE;
        }

        $name = $this->ask('Administrator name');
        $email = Str::lower(trim((string) $this->ask('Administrator email')));
        $password = $this->secret('Password');
        $passwordConfirmation = $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password): void {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role' => 'system_administrator',
            ]);
            $user->markEmailAsVerified();
        });

        $this->info("Administrator account created for {$email}.");

        return self::SUCCESS;
    }
}
