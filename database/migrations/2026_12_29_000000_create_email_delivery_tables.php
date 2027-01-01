<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_provider_connections', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('provider', 32);
            $table->string('sender_email');
            $table->string('sender_name');
            $table->text('configuration');
            $table->boolean('enabled')->default(false);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->index(['enabled', 'is_primary']);
        });

        Schema::create('board_meeting_email_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('board_meetings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recipient_email', 254)->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->string('status', 20)->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->foreignId('provider_connection_id')->nullable()->constrained('email_provider_connections')->nullOnDelete();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['meeting_id', 'user_id']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('email_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_id')
                ->constrained('board_meeting_email_notifications')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->foreignId('provider_connection_id')->nullable()->constrained('email_provider_connections')->nullOnDelete();
            $table->string('status', 20)->index();
            $table->string('error_code')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['notification_id', 'attempt_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_delivery_attempts');
        Schema::dropIfExists('board_meeting_email_notifications');
        Schema::dropIfExists('email_provider_connections');
    }
};
