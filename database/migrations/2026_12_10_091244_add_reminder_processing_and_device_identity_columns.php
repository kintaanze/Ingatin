<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->boolean('enabled')->default(true)->after('status');
            $table->timestamp('processed_at')->nullable()->after('sent_at');
            $table->index(['status', 'enabled', 'scheduled_at'], 'reminders_due_processing_index');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->uuid('device_identifier')->nullable()->after('name');
        });

        foreach (DB::table('devices')->whereNull('device_identifier')->pluck('id') as $deviceId) {
            DB::table('devices')
                ->where('id', $deviceId)
                ->update(['device_identifier' => (string) Str::uuid()]);
        }

        Schema::table('devices', function (Blueprint $table) {
            $table->uuid('device_identifier')->nullable(false)->change();
            $table->unique('device_identifier');
        });

        Schema::table('user_reminder_settings', function (Blueprint $table) {
            $table->string('timezone', 64)->default('UTC')->after('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_reminder_settings', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropUnique('devices_device_identifier_unique');
            $table->dropColumn('device_identifier');
        });

        Schema::table('reminders', function (Blueprint $table) {
            $table->dropIndex('reminders_due_processing_index');
            $table->dropColumn(['enabled', 'processed_at']);
        });
    }
};
