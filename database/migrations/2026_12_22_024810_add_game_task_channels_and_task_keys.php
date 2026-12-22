<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('community_chat_id')->nullable();
            $table->string('payout_channel_id')->nullable();
        });

        if (! Schema::hasColumn('channel_task_completions', 'task_key')) {
            Schema::table('channel_task_completions', function (Blueprint $table) {
                $table->string('task_key', 191)->nullable();
            });

            DB::table('channel_task_completions')
                ->whereNull('task_key')
                ->orderBy('id')
                ->chunkById(100, function ($completions): void {
                    foreach ($completions as $completion) {
                        DB::table('channel_task_completions')
                            ->where('id', $completion->id)
                            ->update(['task_key' => 'legacy:' . $completion->channel_id]);
                    }
                });

            Schema::table('channel_task_completions', function (Blueprint $table) {
                $table->dropUnique(['game_id', 'user_id', 'channel_id']);
                $table->unique(['game_id', 'user_id', 'task_key']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('channel_task_completions', 'task_key')) {
            Schema::table('channel_task_completions', function (Blueprint $table) {
                $table->dropUnique(['game_id', 'user_id', 'task_key']);
                $table->unique(['game_id', 'user_id', 'channel_id']);
                $table->dropColumn('task_key');
            });
        }

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['community_chat_id', 'payout_channel_id']);
        });
    }
};
