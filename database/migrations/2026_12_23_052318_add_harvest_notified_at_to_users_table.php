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
        if (! Schema::hasColumn('users', 'harvest_notified_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dateTime('harvest_notified_at')->nullable();
            });
        }

        if (! Schema::hasIndex('users', ['game_id', 'harvest_notified_at', 'harvest_ready_at'])) {
            Schema::table('users', function (Blueprint $table): void {
                $table->index(
                    ['game_id', 'harvest_notified_at', 'harvest_ready_at'],
                    'users_harvest_notification_scan_index',
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasIndex('users', 'users_harvest_notification_scan_index')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex('users_harvest_notification_scan_index');
            });
        }

        if (Schema::hasColumn('users', 'harvest_notified_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('harvest_notified_at');
            });
        }
    }
};
