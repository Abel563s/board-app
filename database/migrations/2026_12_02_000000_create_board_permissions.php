<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });

        $now = now();
        $roleDefinitions = [
            'system_administrator' => 'System Administrator',
            'board_secretary' => 'Board Secretary',
            'board_chairperson' => 'Board Chairperson',
            'board_member' => 'Board Member',
            'executive_management' => 'Executive Management',
            'action_responsible' => 'Action Responsible Officer',
            'committee_secretary' => 'Committee Secretary',
            'committee_member' => 'Committee Member',
        ];

        foreach ($roleDefinitions as $key => $name) {
            DB::table('roles')->insert([
                'key' => $key,
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $permissionDefinitions = [
            'dashboard.view' => 'View board dashboard',
            'meetings.view' => 'View board meetings',
            'meetings.manage' => 'Manage board meetings',
            'members.view' => 'View board members',
            'members.manage' => 'Manage board members',
            'committees.view' => 'View committees',
            'committees.manage' => 'Manage committees',
            'agendas.manage' => 'Manage meeting agendas',
            'documents.view' => 'View board documents',
            'documents.manage' => 'Manage board documents',
            'documents.confidential' => 'View confidential board documents',
            'attendance.manage' => 'Manage meeting attendance',
        ];

        foreach ($permissionDefinitions as $key => $name) {
            DB::table('permissions')->insert([
                'key' => $key,
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $roleIds = DB::table('roles')->pluck('id', 'key');
        $permissionIds = DB::table('permissions')->pluck('id', 'key');
        $assignments = [
            'system_administrator' => array_keys($permissionDefinitions),
            'board_secretary' => [
                'dashboard.view', 'meetings.view', 'meetings.manage', 'members.view', 'members.manage',
                'committees.view', 'committees.manage', 'agendas.manage', 'documents.view',
                'documents.manage', 'documents.confidential', 'attendance.manage',
            ],
            'board_chairperson' => [
                'dashboard.view', 'meetings.view', 'members.view', 'committees.view', 'documents.view',
                'documents.confidential',
            ],
            'board_member' => ['dashboard.view', 'meetings.view', 'members.view', 'committees.view', 'documents.view'],
            'executive_management' => ['dashboard.view', 'meetings.view'],
            'action_responsible' => ['dashboard.view', 'meetings.view'],
            'committee_secretary' => [
                'dashboard.view', 'meetings.view', 'committees.view', 'committees.manage',
                'agendas.manage', 'documents.view', 'documents.manage', 'attendance.manage',
            ],
            'committee_member' => ['dashboard.view', 'meetings.view', 'committees.view', 'documents.view'],
        ];

        foreach ($assignments as $role => $permissions) {
            foreach ($permissions as $permission) {
                DB::table('permission_role')->insert([
                    'role_id' => $roleIds[$role],
                    'permission_id' => $permissionIds[$permission],
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
