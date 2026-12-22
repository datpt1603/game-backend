<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $missingGameColumns = array_values(array_filter(
            ['community_chat_id', 'payout_channel_id'],
            fn (string $column): bool => ! Schema::hasColumn('games', $column),
        ));

        if ($missingGameColumns !== []) {
            Schema::table('games', function (Blueprint $table) use ($missingGameColumns): void {
                foreach ($missingGameColumns as $column) {
                    $table->string($column)->nullable();
                }
            });
        }

        if (! Schema::hasColumn('channel_task_completions', 'task_key')) {
            Schema::table('channel_task_completions', function (Blueprint $table) {
                $table->string('task_key', 191)->nullable();
            });
        }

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

        if (! Schema::hasIndex('channel_task_completions', ['game_id', 'user_id', 'task_key'], 'unique')) {
            Schema::table('channel_task_completions', function (Blueprint $table) {
                $table->unique(['game_id', 'user_id', 'task_key']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('channel_task_completions', 'task_key')) {
            if (Schema::hasIndex('channel_task_completions', ['game_id', 'user_id', 'task_key'], 'unique')) {
                Schema::table('channel_task_completions', function (Blueprint $table): void {
                    $table->dropUnique(['game_id', 'user_id', 'task_key']);
                });
            }

            Schema::table('channel_task_completions', function (Blueprint $table): void {
                $table->dropColumn('task_key');
            });
        }

        $existingGameColumns = array_values(array_filter(
            ['community_chat_id', 'payout_channel_id'],
            fn (string $column): bool => Schema::hasColumn('games', $column),
        ));

        if ($existingGameColumns !== []) {
            Schema::table('games', function (Blueprint $table) use ($existingGameColumns): void {
                $table->dropColumn($existingGameColumns);
            });
        }
    }
};
