<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('board_committee_members', function (Blueprint $table) {
            $table->index(['committee_id', 'member_id']);
        });

        Schema::table('board_committee_members', function (Blueprint $table) {
            $table->dropUnique('board_committee_members_committee_id_member_id_unique');
        });

        Schema::table('board_committee_members', function (Blueprint $table) {
            $table->timestamp('joined_at')->nullable()->after('role');
            $table->timestamp('left_at')->nullable()->after('joined_at');
            $table->index(['committee_id', 'member_id', 'left_at']);
        });

        DB::table('board_committee_members')->whereNull('joined_at')->update([
            'joined_at' => DB::raw('created_at'),
        ]);
    }

    public function down(): void
    {
        Schema::table('board_committee_members', function (Blueprint $table) {
            $table->dropIndex(['committee_id', 'member_id', 'left_at']);
            $table->dropColumn(['joined_at', 'left_at']);
        });

        Schema::table('board_committee_members', function (Blueprint $table) {
            $table->unique(['committee_id', 'member_id']);
        });

        Schema::table('board_committee_members', function (Blueprint $table) {
            $table->dropIndex(['committee_id', 'member_id']);
        });
    }
};
