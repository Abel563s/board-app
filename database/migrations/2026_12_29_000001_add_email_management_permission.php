<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $permissionId = DB::table('permissions')->insertGetId([
            'key' => 'email.manage',
            'name' => 'Manage email configuration and delivery',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $adminRoleId = DB::table('roles')->where('key', 'system_administrator')->value('id');

        DB::table('permission_role')->insert([
            'permission_id' => $permissionId,
            'role_id' => $adminRoleId,
        ]);
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('key', 'email.manage')->value('id');

        if ($permissionId) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
