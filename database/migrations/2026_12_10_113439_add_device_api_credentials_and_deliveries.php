<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->timestamp('activated_at')->nullable()->after('credential_hash');
            $table->timestamp('activation_expires_at')->nullable()->after('activated_at');
        });

        Schema::table('reminder_logs', function (Blueprint $table) {
            $table->uuid('idempotency_key')->nullable()->after('device_id');
            $table->unique(['device_id', 'idempotency_key'], 'reminder_logs_device_idempotency_unique');
        });

        Schema::create('device_reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reminder_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('available');
            $table->unsignedTinyInteger('attempt_count')->default(1);
            $table->timestamp('available_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('played_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['device_id', 'reminder_id']);
            $table->index(['device_id', 'status', 'next_attempt_at'], 'device_deliveries_retry_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_reminder_deliveries');

        Schema::table('reminder_logs', function (Blueprint $table) {
            $table->dropUnique('reminder_logs_device_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn(['activated_at', 'activation_expires_at']);
        });
    }
};
