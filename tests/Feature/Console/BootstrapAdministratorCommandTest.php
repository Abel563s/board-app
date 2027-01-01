<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BootstrapAdministratorCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_administrator_can_be_created_in_an_empty_local_database(): void
    {
        $this->app['env'] = 'local';

        $this->artisan('app:bootstrap-admin')
            ->expectsQuestion('Administrator name', 'Admin')
            ->expectsQuestion('Administrator email', 'board@admin.com')
            ->expectsQuestion('Password', 'StrongLocalPassword123!')
            ->expectsQuestion('Confirm password', 'StrongLocalPassword123!')
            ->assertExitCode(0);

        $user = User::where('email', 'board@admin.com')->firstOrFail();

        $this->assertSame('Admin', $user->name);
        $this->assertSame('system_administrator', $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('StrongLocalPassword123!', $user->password));
    }

    public function test_first_administrator_setup_is_rejected_outside_local_environment(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('app:bootstrap-admin')
            ->expectsOutput('This command is only available in the local environment.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_first_administrator_setup_is_rejected_when_an_account_exists(): void
    {
        $this->app['env'] = 'local';
        User::factory()->create();

        $this->artisan('app:bootstrap-admin')
            ->expectsOutput('Administrator setup is only allowed when no user accounts exist.')
            ->assertExitCode(1);
    }
}
