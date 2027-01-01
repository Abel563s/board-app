<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guideline_documents', function (Blueprint $table): void {
            $table->id();
            $table->uuid('family_id')->index();
            $table->unsignedInteger('version');
            $table->boolean('is_current')->default(true);
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category', 120);
            $table->string('file_path');
            $table->string('original_filename');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->date('publication_date')->nullable();
            $table->string('status', 20)->default('Draft');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_current', 'status', 'publication_date']);
            $table->unique(['family_id', 'version']);
        });

        $now = now();
        $viewPermission = DB::table('permissions')->insertGetId([
            'key' => 'guidelines.view',
            'name' => 'View published guidelines',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $managePermission = DB::table('permissions')->insertGetId([
            'key' => 'guidelines.manage',
            'name' => 'Manage guidelines',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $roles = DB::table('roles')->whereIn('key', [
            'board_secretary',
            'board_chairperson',
            'board_member',
            'executive_management',
            'action_responsible',
            'committee_secretary',
            'committee_member',
        ])->pluck('id');

        foreach ($roles as $roleId) {
            DB::table('permission_role')->insert([
                'permission_id' => $viewPermission,
                'role_id' => $roleId,
            ]);
        }

        $adminRoleId = DB::table('roles')->where('key', 'system_administrator')->value('id');
        DB::table('permission_role')->insert([
            ['permission_id' => $viewPermission, 'role_id' => $adminRoleId],
            ['permission_id' => $managePermission, 'role_id' => $adminRoleId],
        ]);
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('key', ['guidelines.view', 'guidelines.manage'])
            ->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        Schema::dropIfExists('guideline_documents');
    }
};
