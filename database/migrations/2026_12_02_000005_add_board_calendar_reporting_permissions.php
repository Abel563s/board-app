<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'calendar.view' => 'View board calendar',
            'reports.view' => 'View governance reports',
            'notifications.view' => 'View personal notifications',
        ];

        foreach ($permissions as $key => $name) {
            DB::table('permissions')->insert([
                'key' => $key,
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $roleIds = DB::table('roles')->pluck('id', 'key');
        $permissionIds = DB::table('permissions')->whereIn('key', array_keys($permissions))->pluck('id', 'key');
        $assignments = [
            'system_administrator' => array_keys($permissions),
            'board_secretary' => array_keys($permissions),
            'board_chairperson' => array_keys($permissions),
            'board_member' => ['calendar.view', 'notifications.view'],
            'executive_management' => ['calendar.view', 'notifications.view'],
            'action_responsible' => ['calendar.view', 'notifications.view'],
            'committee_secretary' => array_keys($permissions),
            'committee_member' => ['calendar.view', 'notifications.view'],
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
        $ids = DB::table('permissions')
            ->whereIn('key', ['calendar.view', 'reports.view', 'notifications.view'])
            ->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
