<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('prefix');
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('value')->default(0);
            $table->timestamps();
            $table->unique(['prefix', 'year']);
        });

        DB::table('permissions')->insert([
            'key' => 'roles.manage',
            'name' => 'Manage roles and permissions',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = DB::table('roles')->where('key', 'system_administrator')->value('id');
        $permissionId = DB::table('permissions')->where('key', 'roles.manage')->value('id');

        DB::table('permission_role')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('key', 'roles.manage')->value('id');

        if ($permissionId) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        Schema::dropIfExists('reference_sequences');
    }
};
