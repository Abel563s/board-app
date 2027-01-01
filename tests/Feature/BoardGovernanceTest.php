<?php

namespace Tests\Feature;

use App\Jobs\SendBoardMeetingCreatedEmail;
use App\Models\BoardDocument;
use App\Models\BoardMeeting;
use App\Models\BoardMeetingEmailNotification;
use App\Models\BoardMember;
use App\Models\EmailProviderConnection;
use App\Models\MeetingAttendance;
use App\Services\EmailDeliveryService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BoardGovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_manage_roles_and_users(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'board_member']))
            ->get(route('board.members.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'system_administrator']))
            ->get(route('board.members.index'))
            ->assertOk();
    }

    public function test_admin_can_create_board_member_account_and_profile(): void
    {
        $admin = User::factory()->create(['role' => 'system_administrator']);

        $this->actingAs($admin)->post(route('board.members.store'), [
            'name' => 'New Board Member',
            'email' => 'member@example.test',
            'role' => 'board_member',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
            'member_id' => 'EEC-NEW-01',
            'position' => 'Director',
            'department' => 'Engineering',
            'appointment_date' => now()->toDateString(),
        ])->assertRedirect();

        $user = User::where('email', 'member@example.test')->firstOrFail();
        $this->assertSame('board_member', $user->role);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check('a-strong-password', $user->password));
        $this->assertSame($user->id, $user->boardMember->user_id);
        $this->assertSame('EEC-NEW-01', $user->boardMember->member_id);
    }

    public function test_admin_can_create_another_admin_account(): void
    {
        $admin = User::factory()->create(['role' => 'system_administrator']);

        $this->actingAs($admin)->post(route('board.members.store'), [
            'name' => 'New Admin',
            'email' => 'admin@example.test',
            'role' => 'admin',
            'password' => 'another-strong-password',
            'password_confirmation' => 'another-strong-password',
        ])->assertRedirect();

        $newAdmin = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertSame('system_administrator', $newAdmin->role);
        $this->assertNull($newAdmin->boardMember);
    }

    public function test_board_members_can_read_but_cannot_manage_meetings(): void
    {
        $user = User::factory()->create(['role' => 'board_member']);

        $this->actingAs($user)
            ->get(route('board.meetings.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('board.meetings.create'))
            ->assertForbidden();
    }

    public function test_meeting_index_supplies_a_filtered_schedule_overview_from_visible_meetings(): void
    {
        $admin = User::factory()->create(['role' => 'system_administrator']);
        $today = now()->toDateString();
        $todayMeeting = $this->createMeeting($admin);
        $todayMeeting->update(['title' => 'Today board meeting', 'meeting_date' => $today]);
        $cancelledMeeting = $this->createMeeting($admin);
        $cancelledMeeting->update([
            'title' => 'Cancelled meeting',
            'meeting_date' => now()->addDay()->toDateString(),
            'status' => 'Cancelled',
        ]);
        $ongoingMeeting = $this->createMeeting($admin);
        $ongoingMeeting->update([
            'title' => 'Ongoing meeting',
            'meeting_date' => now()->subDay()->toDateString(),
            'status' => 'In Progress',
        ]);
        $completedMeeting = $this->createMeeting($admin);
        $completedMeeting->update([
            'title' => 'Completed meeting',
            'meeting_date' => now()->subDays(2)->toDateString(),
            'status' => 'Completed',
        ]);
        $upcomingMeeting = $this->createMeeting($admin);

        $this->actingAs($admin)
            ->get(route('board.meetings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('board/meetings/index')
                ->where('today', $today)
                ->has('overviewMeetings', 5)
                ->where('overviewMeetings.0.id', $todayMeeting->id)
                ->where('overviewMeetings.1.id', $cancelledMeeting->id)
                ->where('overviewMeetings.2.id', $upcomingMeeting->id)
                ->where('overviewMeetings.3.id', $ongoingMeeting->id)
                ->where('overviewMeetings.4.id', $completedMeeting->id),
            );

        $this->get(route('board.meetings.index', ['search' => 'Today board']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('meetings.data', 1)
                ->has('overviewMeetings', 1)
                ->where('overviewMeetings.0.id', $todayMeeting->id),
            );
    }

    public function test_meeting_index_shows_past_meetings_in_the_card_overview(): void
    {
        $admin = User::factory()->create(['role' => 'system_administrator']);
        $pastMeeting = $this->createMeeting($admin);
        $pastMeeting->update([
            'meeting_date' => now()->subWeek()->toDateString(),
            'status' => 'Scheduled',
        ]);

        $this->actingAs($admin)
            ->get(route('board.meetings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('meetings.data', 1)
                ->has('overviewMeetings', 1)
                ->where('overviewMeetings.0.id', $pastMeeting->id),
            );
    }

    public function test_meeting_creation_lists_only_users_with_the_board_member_role(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $eligibleUser = User::factory()->create(['role' => 'board_member', 'name' => 'Eligible Member']);
        $boardMember = $this->createBoardMember(
            $eligibleUser,
            'EEC-ELIGIBLE-01',
        );
        $unlinkedUser = User::factory()->create(['role' => 'board_member', 'name' => 'Member Without Profile']);
        User::factory()->create(['role' => 'system_administrator', 'name' => 'Admin User']);

        $this->actingAs($secretary)
            ->get(route('board.meetings.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('board/meetings/create')
                ->where('boardMembers.0.id', $eligibleUser->id)
                ->where('boardMembers.0.name', 'Eligible Member')
                ->where('boardMembers.0.board_member_id', $boardMember->id)
                ->where('boardMembers.1.id', $unlinkedUser->id)
                ->where('boardMembers.1.name', 'Member Without Profile')
                ->where('boardMembers.1.board_member_id', null)
                ->missing('boardMembers.2'),
            );
    }

    public function test_board_secretary_can_create_meeting_and_gets_a_reference(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $chairperson = $this->createBoardMember(
            User::factory()->create(['role' => 'board_member']),
            'EEC-CHAIR-01',
        );

        $this->actingAs($secretary)->post(route('board.meetings.store'), [
            'submission_token' => (string) Str::uuid(),
            'title' => 'Quarterly Board Meeting',
            'meeting_type' => 'Ordinary Board Meeting',
            'meeting_date' => now()->addWeek()->toDateString(),
            'start_time' => '09:00',
            'format' => 'Physical',
            'chairperson_id' => (string) $chairperson->id,
            'priority' => 'Normal',
            'status' => 'Draft',
        ])->assertRedirect();

        $meeting = BoardMeeting::firstOrFail();
        $this->assertMatchesRegularExpression('/^BM-\d{4}-\d{4}$/', $meeting->reference_number);
        $this->assertSame($secretary->id, $meeting->secretary_id);
        $this->assertSame($chairperson->id, $meeting->chairperson_id);
    }

    public function test_secretary_can_assign_multiple_chairpersons_without_member_profiles(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $linkedUser = User::factory()->create(['role' => 'board_member']);
        $this->createBoardMember($linkedUser, 'EEC-COCHAIR-01');
        $unlinkedUser = User::factory()->create(['role' => 'board_member']);

        $this->actingAs($secretary)->post(route('board.meetings.store'), [
            'submission_token' => (string) Str::uuid(),
            'title' => 'Co-chaired board meeting',
            'meeting_type' => 'Ordinary Board Meeting',
            'meeting_date' => now()->addWeek()->toDateString(),
            'start_time' => '09:00',
            'format' => 'Physical',
            'priority' => 'Normal',
            'status' => 'Scheduled',
            'chairperson_ids' => [$linkedUser->id, $unlinkedUser->id],
        ])->assertRedirect();

        $meeting = BoardMeeting::firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$linkedUser->id, $unlinkedUser->id],
            $meeting->chairpersons()->pluck('users.id')->all(),
        );
    }

    public function test_meeting_creation_queues_one_email_for_each_selected_board_member(): void
    {
        Queue::fake();
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $selectedUsers = User::factory()->count(5)->create(['role' => 'board_member']);
        User::factory()->create(['role' => 'board_member']);
        User::factory()->create(['role' => 'system_administrator']);

        $this->actingAs($secretary)->post(route('board.meetings.store'), $this->validMeetingPayload([
            'chairperson_ids' => $selectedUsers->modelKeys(),
        ]))->assertRedirect();

        $jobs = Queue::pushed(SendBoardMeetingCreatedEmail::class);

        $this->assertCount(5, $jobs);
        $queuedUsers = BoardMeetingEmailNotification::query()
            ->whereIn('id', $jobs->pluck('notificationId'))
            ->pluck('user_id')
            ->all();
        $this->assertEqualsCanonicalizing(
            $selectedUsers->modelKeys(),
            $queuedUsers,
        );
    }

    public function test_meeting_creation_emails_only_the_two_selected_accounts(): void
    {
        Queue::fake();
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $boardMembers = User::factory()->count(5)->create(['role' => 'board_member']);
        $selectedIds = $boardMembers->take(2)->modelKeys();

        $this->actingAs($secretary)->post(route('board.meetings.store'), $this->validMeetingPayload([
            'chairperson_ids' => $selectedIds,
        ]))->assertRedirect();

        $jobs = Queue::pushed(SendBoardMeetingCreatedEmail::class);

        $this->assertCount(2, $jobs);
        $queuedUsers = BoardMeetingEmailNotification::query()
            ->whereIn('id', $jobs->pluck('notificationId'))
            ->pluck('user_id')
            ->all();
        $this->assertEqualsCanonicalizing($selectedIds, $queuedUsers);
    }

    public function test_one_primary_provider_sends_to_recipients_across_different_email_domains(): void
    {
        Cache::flush();
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600]),
            'graph.microsoft.com/*/sendMail' => Http::response([], 202),
        ]);
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $meeting = $this->createMeeting($secretary);
        $connection = $this->createGraphConnection();
        $recipients = collect([
            User::factory()->create(['role' => 'board_member', 'email' => 'outlook-member@outlook.test']),
            User::factory()->create(['role' => 'board_member', 'email' => 'gmail-member@gmail.test']),
            User::factory()->create(['role' => 'board_member', 'email' => 'cpanel-member@eec.test']),
        ]);

        foreach ($recipients as $recipient) {
            $meeting->chairpersons()->attach($recipient);
            $notification = BoardMeetingEmailNotification::create([
                'meeting_id' => $meeting->id,
                'user_id' => $recipient->id,
                'recipient_email' => $recipient->email,
                'idempotency_key' => hash('sha256', 'test:'.$meeting->id.':'.$recipient->id),
                'status' => 'pending',
            ]);

            (new SendBoardMeetingCreatedEmail($notification->id))->handle(app(EmailDeliveryService::class));
        }

        $this->assertSame(
            ['sent', 'sent', 'sent'],
            BoardMeetingEmailNotification::query()->orderBy('user_id')->pluck('status')->all(),
        );
        $this->assertSame(
            [$connection->id],
            BoardMeetingEmailNotification::query()->distinct()->pluck('provider_connection_id')->all(),
        );

        foreach ($recipients as $recipient) {
            Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/sendMail')
                && ($request->data()['message']['toRecipients'][0]['emailAddress']['address'] ?? null) === $recipient->email);
        }
    }

    public function test_meeting_creation_without_selected_members_sends_no_emails(): void
    {
        Queue::fake();
        $secretary = User::factory()->create(['role' => 'board_secretary']);

        $this->actingAs($secretary)->post(
            route('board.meetings.store'),
            $this->validMeetingPayload(),
        )->assertRedirect();

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('board_meeting_email_notifications', 0);
    }

    public function test_meeting_creation_skips_missing_and_invalid_member_emails(): void
    {
        Queue::fake();
        Log::spy();
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $missingEmail = User::factory()->create(['role' => 'board_member', 'email' => '']);
        $invalidEmail = User::factory()->create(['role' => 'board_member', 'email' => 'not-an-email']);

        $this->actingAs($secretary)->post(route('board.meetings.store'), $this->validMeetingPayload([
            'chairperson_ids' => [$missingEmail->id, $invalidEmail->id],
        ]))->assertRedirect();

        Queue::assertNothingPushed();
        Log::shouldHaveReceived('warning')->twice();
        $this->assertDatabaseCount('board_meeting_email_notifications', 2);
        $this->assertDatabaseHas('board_meeting_email_notifications', ['user_id' => $missingEmail->id, 'status' => 'skipped']);
        $this->assertDatabaseHas('board_meeting_email_notifications', ['user_id' => $invalidEmail->id, 'status' => 'skipped']);
    }

    public function test_duplicate_recipient_email_is_recorded_but_dispatched_only_once(): void
    {
        Queue::fake();
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $firstMember = User::factory()->create([
            'role' => 'board_member',
            'email' => 'shared-board-address@example.test',
        ]);
        $duplicateMember = User::factory()->create([
            'role' => 'board_member',
            'email' => 'SHARED-BOARD-ADDRESS@example.test',
        ]);

        $this->actingAs($secretary)->post(route('board.meetings.store'), $this->validMeetingPayload([
            'chairperson_ids' => [$firstMember->id, $duplicateMember->id],
        ]))->assertRedirect();

        Queue::assertPushed(SendBoardMeetingCreatedEmail::class, 1);
        $this->assertDatabaseHas('board_meeting_email_notifications', [
            'user_id' => $firstMember->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('board_meeting_email_notifications', [
            'user_id' => $duplicateMember->id,
            'status' => 'skipped',
        ]);
    }

    public function test_meeting_creation_validation_failure_does_not_queue_email(): void
    {
        Queue::fake();
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $member = User::factory()->create(['role' => 'board_member']);

        $this->actingAs($secretary)->post(route('board.meetings.store'), $this->validMeetingPayload([
            'title' => '',
            'chairperson_ids' => [$member->id],
        ]))->assertSessionHasErrors('title');

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('board_meetings', 0);
    }

    public function test_retried_meeting_creation_request_does_not_duplicate_meeting_or_emails(): void
    {
        Queue::fake();
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $member = User::factory()->create(['role' => 'board_member']);
        $payload = $this->validMeetingPayload(['chairperson_ids' => [$member->id]]);

        $this->actingAs($secretary)->post(route('board.meetings.store'), $payload)->assertRedirect();
        $this->post(route('board.meetings.store'), $payload)->assertRedirect();

        $this->assertDatabaseCount('board_meetings', 1);
        $this->assertDatabaseCount('board_meeting_email_notifications', 1);
        Queue::assertPushed(SendBoardMeetingCreatedEmail::class, 1);
    }

    public function test_meeting_email_contains_personalized_details_and_meeting_link(): void
    {
        Cache::flush();
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600]),
            'graph.microsoft.com/*/sendMail' => Http::response([], 202),
        ]);
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $recipient = User::factory()->create(['role' => 'board_member', 'name' => 'Selected Member']);
        $meeting = $this->createMeeting($secretary);
        $meeting->update([
            'description' => 'Review the annual operating plan.',
            'venue' => 'EEC Board Room',
        ]);
        $meeting->chairpersons()->attach($recipient);
        $notification = BoardMeetingEmailNotification::create([
            'meeting_id' => $meeting->id,
            'user_id' => $recipient->id,
            'recipient_email' => $recipient->email,
            'idempotency_key' => hash('sha256', 'test:'.$meeting->id.':'.$recipient->id),
            'status' => 'pending',
        ]);
        $this->createGraphConnection();

        (new SendBoardMeetingCreatedEmail($notification->id))->handle(app(EmailDeliveryService::class));

        $this->assertDatabaseHas('board_meeting_email_notifications', [
            'id' => $notification->id,
            'status' => 'sent',
        ]);
        Http::assertSent(function (HttpRequest $request) use ($recipient, $meeting): bool {
            if (! str_contains($request->url(), '/sendMail')) {
                return false;
            }

            $message = $request->data()['message'] ?? [];
            $html = $message['body']['content'] ?? '';

            return ($message['subject'] ?? null) === 'New Board Meeting Scheduled – '.$meeting->title
                && ($message['toRecipients'][0]['emailAddress']['address'] ?? null) === $recipient->email
                && str_contains($html, 'Dear Selected Member')
                && str_contains($html, $meeting->reference_number)
                && str_contains($html, 'EEC Board Room')
                && str_contains($html, 'Review the annual operating plan.')
                && str_contains($html, route('board.meetings.show', $meeting));
        });
    }

    public function test_email_delivery_failure_does_not_remove_the_created_meeting(): void
    {
        Log::spy();
        Cache::flush();
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600]),
            'graph.microsoft.com/*/sendMail' => Http::response([], 503),
        ]);
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $recipient = User::factory()->create(['role' => 'board_member']);
        $meeting = $this->createMeeting($secretary);
        $notification = BoardMeetingEmailNotification::create([
            'meeting_id' => $meeting->id,
            'user_id' => $recipient->id,
            'recipient_email' => $recipient->email,
            'idempotency_key' => hash('sha256', 'test:'.$meeting->id.':'.$recipient->id),
            'status' => 'pending',
        ]);
        $this->createGraphConnection();

        try {
            (new SendBoardMeetingCreatedEmail($notification->id))->handle(app(EmailDeliveryService::class));
            $this->fail('The mail transport exception should be rethrown for queue retry.');
        } catch (\App\Exceptions\EmailProviderException $exception) {
            $this->assertSame(503, $exception->httpStatus);
        }

        $this->assertDatabaseHas('board_meetings', ['id' => $meeting->id]);
        $this->assertDatabaseHas('board_meeting_email_notifications', [
            'id' => $notification->id,
            'status' => 'pending',
        ]);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_admin_can_update_and_delete_meetings_from_the_meeting_management_routes(): void
    {
        $admin = User::factory()->create(['role' => 'system_administrator']);
        $meeting = $this->createMeeting($admin);

        $this->actingAs($admin)->patch(route('board.meetings.update', $meeting), [
            'title' => 'Updated Board Meeting',
            'meeting_type' => 'Ordinary Board Meeting',
            'meeting_date' => now()->addWeeks(2)->toDateString(),
            'start_time' => '10:00',
            'format' => 'Hybrid',
            'priority' => 'High',
            'status' => 'Scheduled',
        ])->assertRedirect();

        $this->assertSame('Updated Board Meeting', $meeting->fresh()->title);
        $this->assertSame('Hybrid', $meeting->fresh()->format);

        $this->delete(route('board.meetings.destroy', $meeting))
            ->assertRedirect(route('board.meetings.index'));

        $this->assertSoftDeleted($meeting);
    }

    public function test_board_member_cannot_update_or_delete_a_meeting(): void
    {
        $admin = User::factory()->create(['role' => 'system_administrator']);
        $meeting = $this->createMeeting($admin);
        $boardMember = User::factory()->create(['role' => 'board_member']);

        $this->actingAs($boardMember)->patch(route('board.meetings.update', $meeting), [
            'title' => 'Unauthorized update',
        ])->assertForbidden();

        $this->delete(route('board.meetings.destroy', $meeting))
            ->assertForbidden();

        $this->assertSame('Quarterly governance meeting', $meeting->fresh()->title);
        $this->assertNull($meeting->fresh()->deleted_at);
    }

    public function test_confidential_document_download_requires_confidential_permission(): void
    {
        Storage::fake('local');
        $meeting = BoardMeeting::create([
            'reference_number' => 'BM-'.now()->year.'-9001',
            'title' => 'Confidential Meeting',
            'meeting_type' => 'Ordinary Board Meeting',
            'meeting_date' => now()->toDateString(),
            'start_time' => '09:00',
            'format' => 'Physical',
            'priority' => 'Normal',
            'status' => 'Scheduled',
        ]);
        Storage::disk('local')->put('board-documents/test.pdf', 'confidential content');
        $document = BoardDocument::create([
            'meeting_id' => $meeting->id,
            'reference_number' => 'DOC-'.now()->year.'-9001',
            'title' => 'Confidential paper',
            'category' => 'Board Papers',
            'file_path' => 'board-documents/test.pdf',
            'original_name' => 'paper.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 21,
            'confidentiality' => 'Confidential',
        ]);

        $this->actingAs(User::factory()->create(['role' => 'board_member']))
            ->get(route('board.documents.download', $document))
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'board_secretary']))
            ->get(route('board.documents.download', $document))
            ->assertOk();
    }

    public function test_action_progress_at_one_hundred_percent_is_not_completed_without_review(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $meeting = $this->createMeeting($secretary);
        $action = $meeting->actionItems()->create([
            'reference_number' => 'ACT-'.now()->year.'-9002',
            'description' => 'Submit the implementation report',
            'responsible_user_id' => $secretary->id,
            'assigned_date' => now()->toDateString(),
            'target_completion_date' => now()->addWeek()->toDateString(),
            'status' => 'Assigned',
            'progress_percentage' => 0,
        ]);

        $this->actingAs($secretary)->patch(route('board.actions.progress', $action), [
            'progress_percentage' => 100,
            'progress_remarks' => 'Implementation complete',
        ])->assertRedirect();

        $this->assertSame('In Progress', $action->fresh()->status);
        $this->assertNull($action->fresh()->completion_date);

        $this->actingAs($secretary)->patch(route('board.actions.progress', $action), [
            'progress_percentage' => 100,
            'progress_remarks' => 'Ready for verification',
            'submit_for_review' => true,
        ])->assertRedirect();

        $this->assertSame('Pending Review', $action->fresh()->status);

        $this->actingAs($secretary)->post(route('board.actions.review', $action), [
            'decision' => 'Approved',
        ])->assertForbidden();

        $chairperson = User::factory()->create(['role' => 'board_chairperson']);
        $this->actingAs($chairperson)->post(route('board.actions.review', $action), [
            'decision' => 'Approved',
        ])->assertRedirect();

        $this->assertSame('Completed', $action->fresh()->status);
        $this->assertNotNull($action->fresh()->completion_date);
    }

    public function test_minutes_require_a_different_reviewer_and_lock_after_approval(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $meeting = $this->createMeeting($secretary);

        $this->actingAs($secretary)->post(route('board.meetings.minutes.save', $meeting), [
            'content' => 'The board reviewed the quarterly report.',
            'closing_remarks' => 'Meeting adjourned.',
        ])->assertRedirect();
        $this->post(route('board.meetings.minutes.submit', $meeting))->assertRedirect();
        $this->post(route('board.meetings.minutes.review', $meeting), [
            'decision' => 'Approved',
        ])->assertForbidden();

        $chairperson = User::factory()->create(['role' => 'board_chairperson']);
        $this->actingAs($chairperson)->post(route('board.meetings.minutes.review', $meeting), [
            'decision' => 'Approved',
        ])->assertRedirect();

        $this->assertSame('Approved', $meeting->minutes()->firstOrFail()->status);
        $this->actingAs($secretary)->post(route('board.meetings.minutes.save', $meeting), [
            'content' => 'Attempted change',
            'closing_remarks' => '',
        ])->assertStatus(409);
    }

    public function test_board_member_cannot_open_an_unassigned_meeting(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $member = User::factory()->create(['role' => 'board_member']);
        $meeting = $this->createMeeting($secretary);

        $this->actingAs($member)->get(route('board.meetings.show', $meeting))->assertForbidden();
    }

    public function test_meeting_attendance_uses_the_migrated_attendance_table(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $meeting = $this->createMeeting($secretary);
        $member = $this->createBoardMember(
            User::factory()->create(['role' => 'board_member']),
            'EEC-ATT-01',
        );

        $attendance = $meeting->attendance()->create([
            'member_id' => $member->id,
            'status' => 'Present',
        ]);

        $this->assertSame('meeting_attendance', $attendance->getTable());
        $this->assertSame($attendance->id, MeetingAttendance::query()->firstOrFail()->id);
        $this->assertCount(1, $meeting->fresh()->attendance);
    }

    public function test_meeting_invite_is_persisted_and_notifies_linked_board_member(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $memberUser = User::factory()->create(['role' => 'board_member']);
        $member = BoardMember::create([
            'user_id' => $memberUser->id,
            'member_id' => 'EEC-INV-01',
            'full_name' => $memberUser->name,
            'email' => $memberUser->email,
            'membership_type' => 'Board Member',
            'appointment_date' => now()->toDateString(),
            'status' => 'Active',
        ]);

        $this->actingAs($secretary)->post(route('board.meetings.store'), [
            'submission_token' => (string) Str::uuid(),
            'title' => 'Invited meeting',
            'meeting_type' => 'Ordinary Board Meeting',
            'meeting_date' => now()->addWeek()->toDateString(),
            'start_time' => '09:00',
            'format' => 'Physical',
            'priority' => 'Normal',
            'status' => 'Scheduled',
            'participant_ids' => [$member->id],
        ])->assertRedirect();

        $meeting = BoardMeeting::firstOrFail();
        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'member_id' => $member->id,
            'invitation_status' => 'Pending',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $memberUser->id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_invited_board_member_can_accept_and_only_respond_to_their_own_invitation(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $memberUser = User::factory()->create(['role' => 'board_member']);
        $otherUser = User::factory()->create(['role' => 'board_member']);
        $member = $this->createBoardMember($memberUser, 'EEC-RSVP-01');
        $this->createBoardMember($otherUser, 'EEC-RSVP-02');
        $meeting = $this->createMeeting($secretary);
        $participant = $meeting->participants()->create(['member_id' => $member->id]);

        $this->actingAs($memberUser)->patch(route('board.meetings.invitation.respond', $meeting), [
            'invitation_status' => 'Accepted',
        ])->assertRedirect();

        $this->assertDatabaseHas('meeting_participants', [
            'id' => $participant->id,
            'invitation_status' => 'Accepted',
            'decline_reason' => null,
        ]);
        $this->assertNotNull($participant->fresh()->responded_at);

        $this->actingAs($otherUser)->patch(route('board.meetings.invitation.respond', $meeting), [
            'invitation_status' => 'Declined',
            'decline_reason' => 'Unavailable',
        ])->assertNotFound();
    }

    public function test_declining_a_meeting_invitation_requires_a_reason(): void
    {
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $memberUser = User::factory()->create(['role' => 'board_member']);
        $member = $this->createBoardMember($memberUser, 'EEC-RSVP-03');
        $meeting = $this->createMeeting($secretary);
        $participant = $meeting->participants()->create(['member_id' => $member->id]);

        $this->actingAs($memberUser)->patch(route('board.meetings.invitation.respond', $meeting), [
            'invitation_status' => 'Declined',
        ])->assertSessionHasErrors('decline_reason');

        $this->assertSame('Pending', $participant->fresh()->invitation_status);
        $this->assertNull($participant->fresh()->responded_at);
    }

    private function createBoardMember(User $user, string $memberId): BoardMember
    {
        return BoardMember::create([
            'user_id' => $user->id,
            'member_id' => $memberId,
            'full_name' => $user->name,
            'email' => $user->email,
            'membership_type' => 'Board Member',
            'appointment_date' => now()->toDateString(),
            'status' => 'Active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validMeetingPayload(array $overrides = []): array
    {
        return array_replace([
            'submission_token' => (string) Str::uuid(),
            'title' => 'Quarterly board meeting',
            'meeting_type' => 'Ordinary Board Meeting',
            'meeting_date' => now()->addWeek()->toDateString(),
            'start_time' => '09:00',
            'format' => 'Physical',
            'priority' => 'Normal',
            'status' => 'Scheduled',
        ], $overrides);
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

    private function createGraphConnection(): EmailProviderConnection
    {
        return EmailProviderConnection::create([
            'name' => 'EEC Microsoft Graph',
            'provider' => 'microsoft_graph',
            'sender_email' => 'board@example.test',
            'sender_name' => 'EEC Board System',
            'configuration' => [
                'tenant_id' => 'tenant-test',
                'client_id' => 'client-test',
                'client_secret' => 'not-a-real-secret',
            ],
            'enabled' => true,
            'is_primary' => true,
        ]);
    }
}
