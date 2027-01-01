<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;

class AssignBoardRoleCommand extends Command
{
    protected $signature = 'board:assign-role {email} {role} {--force : Skip confirmation when assigning system administrator}';

    protected $description = 'Assign an existing user to a configured board governance role';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user exists with that email address.');

            return self::FAILURE;
        }

        $role = Role::where('key', $this->argument('role'))->first();

        if (! $role) {
            $this->error('The requested role is not configured.');

            return self::FAILURE;
        }

        if ($role->key === 'system_administrator'
            && ! $this->option('force')
            && ! $this->confirm("Grant {$user->email} full system administrator access?")) {
            $this->warn('Role assignment cancelled.');

            return self::FAILURE;
        }

        $user->update(['role' => $role->key]);
        $this->info("Assigned {$role->name} to {$user->email}.");

        return self::SUCCESS;
    }
}
