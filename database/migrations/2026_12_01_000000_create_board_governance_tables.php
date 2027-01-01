<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('board_member')->after('password');
            $table->string('department')->nullable()->after('role');
        });

        Schema::create('board_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('member_id')->unique();
            $table->string('full_name');
            $table->string('position')->nullable();
            $table->string('organization')->default('Ethiopian Engineering Corporation');
            $table->string('department')->nullable();
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('membership_type');
            $table->date('appointment_date');
            $table->date('membership_end_date')->nullable();
            $table->string('status')->default('Active');
            $table->text('biography')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('board_committees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('responsibilities')->nullable();
            $table->foreignId('chairperson_id')->nullable()->constrained('board_members')->nullOnDelete();
            $table->string('status')->default('Active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('board_committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('committee_id')->constrained('board_committees')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('board_members')->cascadeOnDelete();
            $table->string('role')->default('Committee Member');
            $table->timestamps();
            $table->unique(['committee_id', 'member_id']);
        });

        Schema::create('board_meetings', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number')->unique();
            $table->string('title');
            $table->string('meeting_type');
            $table->string('category')->nullable();
            $table->text('description')->nullable();
            $table->date('meeting_date');
            $table->time('start_time');
            $table->time('end_time')->nullable();
            $table->string('venue')->nullable();
            $table->string('location')->nullable();
            $table->string('format')->default('Physical');
            $table->string('meeting_link')->nullable();
            $table->foreignId('chairperson_id')->nullable()->constrained('board_members')->nullOnDelete();
            $table->foreignId('secretary_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('committee_id')->nullable()->constrained('board_committees')->nullOnDelete();
            $table->string('priority')->default('Normal');
            $table->string('status')->default('Draft');
            $table->text('special_instructions')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['meeting_date', 'status']);
        });

        Schema::create('meeting_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('board_meetings')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('board_members')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('role')->default('Invited Participant');
            $table->string('invitation_status')->default('Pending');
            $table->text('decline_reason')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->unique(['meeting_id', 'member_id']);
        });

        Schema::create('meeting_agendas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('board_meetings')->cascadeOnDelete();
            $table->string('reference_number')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedInteger('sequence');
            $table->string('category')->nullable();
            $table->string('presenting_department')->nullable();
            $table->foreignId('presenter_id')->nullable()->constrained('board_members')->nullOnDelete();
            $table->unsignedInteger('estimated_duration')->nullable();
            $table->string('status')->default('Pending');
            $table->text('discussion_summary')->nullable();
            $table->boolean('requires_decision')->default(false);
            $table->timestamps();
            $table->index(['meeting_id', 'sequence']);
        });

        Schema::create('board_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->nullable()->constrained('board_meetings')->cascadeOnDelete();
            $table->foreignId('agenda_id')->nullable()->constrained('meeting_agendas')->cascadeOnDelete();
            $table->string('reference_number')->unique();
            $table->string('title');
            $table->string('category');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('department')->nullable();
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('file_size');
            $table->unsignedInteger('version')->default(1);
            $table->string('status')->default('Submitted');
            $table->string('confidentiality')->default('Internal');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('meeting_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('board_meetings')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('board_members')->cascadeOnDelete();
            $table->string('status');
            $table->time('arrival_time')->nullable();
            $table->time('departure_time')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->unique(['meeting_id', 'member_id']);
        });

        Schema::create('meeting_minutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('board_meetings')->cascadeOnDelete();
            $table->string('reference_number')->unique();
            $table->longText('content')->nullable();
            $table->text('closing_remarks')->nullable();
            $table->string('status')->default('Draft');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique('meeting_id');
        });

        Schema::create('board_resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('board_meetings')->cascadeOnDelete();
            $table->foreignId('agenda_id')->nullable()->constrained('meeting_agendas')->nullOnDelete();
            $table->string('reference_number')->unique();
            $table->string('title');
            $table->text('description');
            $table->date('decision_date');
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('responsible_department')->nullable();
            $table->string('priority')->default('Normal');
            $table->date('target_completion_date')->nullable();
            $table->string('status')->default('Draft');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'target_completion_date']);
        });

        Schema::create('action_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('board_meetings')->cascadeOnDelete();
            $table->foreignId('agenda_id')->nullable()->constrained('meeting_agendas')->nullOnDelete();
            $table->foreignId('resolution_id')->nullable()->constrained('board_resolutions')->nullOnDelete();
            $table->string('reference_number')->unique();
            $table->text('description');
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('responsible_department')->nullable();
            $table->string('priority')->default('Normal');
            $table->date('assigned_date');
            $table->date('start_date')->nullable();
            $table->date('target_completion_date');
            $table->date('completion_date')->nullable();
            $table->unsignedTinyInteger('progress_percentage')->default(0);
            $table->string('status')->default('Not Started');
            $table->text('progress_remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'target_completion_date']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('activity');
            $table->nullableMorphs('subject');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['activity', 'created_at']);
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'system_settings', 'activity_logs', 'notifications', 'action_items',
            'board_resolutions', 'meeting_minutes', 'meeting_attendance',
            'board_documents', 'meeting_agendas', 'meeting_participants',
            'board_meetings', 'board_committee_members', 'board_committees',
            'board_members',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'department']);
        });
    }
};
