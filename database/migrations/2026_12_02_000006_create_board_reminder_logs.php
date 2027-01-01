<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('board_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('reminder_date');
            $table->timestamps();
            $table->unique(['type', 'subject_id', 'user_id', 'reminder_date'], 'board_reminder_logs_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('board_reminder_logs');
    }
};
