<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('action_progress_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('action_item_id')->constrained('action_items')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('progress_percentage');
            $table->string('status');
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['action_item_id', 'created_at']);
        });

        Schema::create('meeting_minute_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('minute_id')->constrained('meeting_minutes')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('content')->nullable();
            $table->text('closing_remarks')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['minute_id', 'version']);
        });

        Schema::create('meeting_minute_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('minute_id')->constrained('meeting_minutes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('decision');
            $table->text('comments')->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();
        });

        $now = now();
        $permissions = [
            'resolutions.view' => 'View board resolutions',
            'resolutions.manage' => 'Manage board resolutions',
            'actions.view' => 'View board action items',
            'actions.manage' => 'Assign and manage action items',
            'actions.update_assigned' => 'Update assigned action progress',
            'actions.review' => 'Review action completion',
            'minutes.view' => 'View approved meeting minutes',
            'minutes.manage' => 'Prepare meeting minutes',
            'minutes.review' => 'Review and approve meeting minutes',
        ];

        foreach ($permissions as $key => $name) {
            DB::table('permissions')->insert([
                'key' => $key,
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $roleIds = DB::table('roles')->pluck('id', 'key');
        $permissionIds = DB::table('permissions')->whereIn('key', array_keys($permissions))->pluck('id', 'key');
        $assignments = [
            'system_administrator' => array_keys($permissions),
            'board_secretary' => array_keys($permissions),
            'board_chairperson' => [
                'resolutions.view', 'actions.view', 'actions.review', 'minutes.view', 'minutes.review',
            ],
            'board_member' => ['resolutions.view', 'actions.view', 'minutes.view'],
            'executive_management' => [
                'resolutions.view', 'actions.view', 'actions.update_assigned',
            ],
            'action_responsible' => ['actions.view', 'actions.update_assigned'],
            'committee_secretary' => [
                'resolutions.view', 'resolutions.manage', 'actions.view', 'actions.manage',
                'actions.update_assigned', 'actions.review', 'minutes.view', 'minutes.manage',
                'minutes.review',
            ],
            'committee_member' => ['resolutions.view', 'actions.view', 'minutes.view'],
        ];

        foreach ($assignments as $role => $keys) {
            foreach ($keys as $key) {
                DB::table('permission_role')->insert([
                    'role_id' => $roleIds[$role],
                    'permission_id' => $permissionIds[$key],
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_minute_approvals');
        Schema::dropIfExists('meeting_minute_versions');
        Schema::dropIfExists('action_progress_updates');

        $permissionIds = DB::table('permissions')
            ->whereIn('key', [
                'resolutions.view', 'resolutions.manage', 'actions.view', 'actions.manage',
                'actions.update_assigned', 'actions.review', 'minutes.view', 'minutes.manage',
                'minutes.review',
            ])
            ->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
