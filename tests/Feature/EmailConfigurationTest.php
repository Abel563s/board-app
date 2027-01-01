<?php

namespace Tests\Feature;

use App\Jobs\SendBoardMeetingCreatedEmail;
use App\Exceptions\EmailProviderException;
use App\Models\BoardMeeting;
use App\Models\BoardMeetingEmailNotification;
use App\Models\EmailProviderConnection;
use App\Services\EmailDeliveryService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_administration_is_restricted_to_authorized_administrators(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'board_secretary']))
            ->get(route('admin.email.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'system_administrator']))
            ->get(route('admin.email.index'))
            ->assertOk();
    }

    public function test_provider_secrets_are_encrypted_and_never_returned_to_the_browser(): void
    {
        $admin = User::factory()->create(['role' => 'system_administrator']);

        $this->actingAs($admin)->post(route('admin.email.connections.store'), $this->graphPayload())
            ->assertRedirect();

        $connection = EmailProviderConnection::firstOrFail();
        $storedConfiguration = (string) \DB::table('email_provider_connections')
            ->where('id', $connection->id)
            ->value('configuration');

        $this->assertStringNotContainsString('graph-client-secret-value', $storedConfiguration);

        $this->actingAs($admin)->get(route('admin.email.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/email-configuration')
                ->has('connections', 1)
                ->where('connections.0.configuration_presence.client_secret', true)
                ->missing('connections.0.configuration.client_secret')
                ->missing('connections.0.configuration.client_id')
                ->missing('connections.0.configuration.tenant_id'));
    }

    public function test_switching_primary_connection_preserves_its_saved_secret(): void
    {
        $admin = User::factory()->create(['role' => 'system_administrator']);
        $first = $this->createGraphConnection('First connection');

        $secondPayload = $this->graphPayload([
            'name' => 'Second connection',
            'is_primary' => false,
            'client_id' => 'second-client-id',
            'client_secret' => 'second-client-secret',
        ]);
        $this->actingAs($admin)->post(route('admin.email.connections.store'), $secondPayload)->assertRedirect();
        $second = EmailProviderConnection::where('name', 'Second connection')->firstOrFail();

        $updatePayload = $secondPayload;
        unset($updatePayload['client_secret']);
        $updatePayload['is_primary'] = true;
        $this->actingAs($admin)
            ->put(route('admin.email.connections.update', $second), $updatePayload)
            ->assertRedirect();

        $this->assertFalse($first->fresh()->is_primary);
        $this->assertTrue($second->fresh()->is_primary);
        $this->assertSame('second-client-secret', $second->fresh()->configuration['client_secret']);
    }

    public function test_administrator_can_test_graph_connection_and_send_one_requested_test_email(): void
    {
        Cache::flush();
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'fake-token', 'expires_in' => 3600]),
            'graph.microsoft.com/*/sendMail' => Http::response([], 202),
        ]);
        $admin = User::factory()->create(['role' => 'system_administrator']);
        $connection = $this->createGraphConnection();

        $this->actingAs($admin)
            ->post(route('admin.email.connections.test', $connection))
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.email.connections.test-email', $connection), [
                'recipient_email' => 'test-recipient@outlook.test',
            ])
            ->assertRedirect();

        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/sendMail')
            && ($request->data()['message']['toRecipients'][0]['emailAddress']['address'] ?? null) === 'test-recipient@outlook.test');
    }

    public function test_gmail_api_uses_oauth_and_sends_encoded_mime_to_a_valid_recipient(): void
    {
        Cache::flush();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-google-token', 'expires_in' => 3600]),
            'gmail.googleapis.com/*/messages/send' => Http::response(['id' => 'fake-message-id'], 200),
        ]);
        $connection = EmailProviderConnection::create([
            'name' => 'EEC Gmail Sender',
            'provider' => 'gmail_api',
            'sender_email' => 'board@gmail.test',
            'sender_name' => 'EEC Board System',
            'configuration' => [
                'client_id' => 'google-client-id',
                'client_secret' => 'google-client-secret',
                'refresh_token' => 'google-refresh-token',
            ],
            'enabled' => true,
            'is_primary' => true,
        ]);

        app(EmailDeliveryService::class)->send(
            $connection,
            'recipient@outlook.test',
            'Provider-independent test',
            '<p>Provider-neutral message</p>',
        );

        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'oauth2.googleapis.com/token')
            && ($request->data()['grant_type'] ?? null) === 'refresh_token');
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'gmail.googleapis.com')
            && str_contains(
                (string) base64_decode(strtr((string) ($request->data()['raw'] ?? ''), '-_', '+/')),
                'To: recipient@outlook.test',
            ));
    }

    public function test_provider_rate_limit_retry_after_is_preserved(): void
    {
        Cache::flush();
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'fake-token', 'expires_in' => 3600]),
            'graph.microsoft.com/*/sendMail' => Http::response([], 429, ['Retry-After' => '120']),
        ]);
        $connection = $this->createGraphConnection();

        try {
            app(EmailDeliveryService::class)->send(
                $connection,
                'member@gmail.test',
                'Rate limit test',
                '<p>Safe fake request</p>',
            );
            $this->fail('A provider rate limit should raise a retryable exception.');
        } catch (EmailProviderException $exception) {
            $this->assertSame(429, $exception->httpStatus);
            $this->assertSame(120, $exception->retryAfter);
            $this->assertFalse($exception->permanent);
        }
    }

    public function test_administrator_can_retry_only_a_failed_notification(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'system_administrator']);
        $meeting = $this->createMeeting($admin);
        $member = User::factory()->create(['role' => 'board_member']);
        $notification = BoardMeetingEmailNotification::create([
            'meeting_id' => $meeting->id,
            'user_id' => $member->id,
            'recipient_email' => $member->email,
            'idempotency_key' => hash('sha256', 'retry:'.$meeting->id.':'.$member->id),
            'status' => 'failed',
            'attempts' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.email.notifications.retry', $notification))
            ->assertRedirect();

        $this->assertSame('pending', $notification->fresh()->status);
        Queue::assertPushed(SendBoardMeetingCreatedEmail::class, fn (SendBoardMeetingCreatedEmail $job) => $job->notificationId === $notification->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function graphPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'EEC Microsoft Graph',
            'provider' => 'microsoft_graph',
            'sender_email' => 'board@example.test',
            'sender_name' => 'EEC Board System',
            'tenant_id' => 'tenant-test',
            'client_id' => 'graph-client-id',
            'client_secret' => 'graph-client-secret-value',
            'enabled' => true,
            'is_primary' => true,
        ], $overrides);
    }

    private function createGraphConnection(string $name = 'EEC Microsoft Graph'): EmailProviderConnection
    {
        return EmailProviderConnection::create([
            'name' => $name,
            'provider' => 'microsoft_graph',
            'sender_email' => 'board@example.test',
            'sender_name' => 'EEC Board System',
            'configuration' => [
                'tenant_id' => 'tenant-test',
                'client_id' => 'graph-client-id',
                'client_secret' => 'graph-client-secret',
            ],
            'enabled' => true,
            'is_primary' => true,
        ]);
    }

    private function createMeeting(User $secretary): BoardMeeting
    {
        return BoardMeeting::create([
            'reference_number' => 'BM-'.now()->year.'-'.str_pad((string) random_int(1, 8999), 4, '0', STR_PAD_LEFT),
            'title' => 'Quarterly governance meeting',
            'meeting_type' => 'Ordinary Board Meeting',
            'meeting_date' => now()->addWeek()->toDateString(),
            'start_time' => '09:00',
            'format' => 'Physical',
            'priority' => 'Normal',
            'status' => 'Scheduled',
            'secretary_id' => $secretary->id,
        ]);
    }
}
