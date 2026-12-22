<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'game_id')) {
            return;
        }

        $gameId = DB::table('games')->where('slug', 'coffee')->value('id');

        if ($gameId === null) {
            $gameId = DB::table('games')->insertGetId([
                'slug' => 'coffee',
                'name' => 'Vườn Cà Phê',
                'main_currency_name' => 'Hạt cà phê',
                'sub_currency_name' => 'Phân bón',
                'building_name' => 'Vườn cà phê',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('game_id')->nullable();
            $table->unsignedBigInteger('telegram_id')->nullable();
            $table->string('username')->nullable();
            $table->string('first_name')->nullable();
            $table->unsignedBigInteger('referred_by')->nullable();
            $table->unsignedInteger('farm_level')->default(1);
            $table->unsignedBigInteger('main_balance')->default(0);
            $table->unsignedBigInteger('sub_balance')->default(0);
            $table->dateTime('harvest_ready_at')->nullable();
            $table->unsignedInteger('ad_views_today')->default(0);
            $table->dateTime('last_ad_at')->nullable();
            $table->boolean('is_banned')->default(false);
            $table->boolean('is_admin')->default(false);
            $table->string('last_ip', 45)->nullable()->index();
            $table->string('last_platform', 30)->nullable();
        });

        DB::table('users')->whereNull('game_id')->update(['game_id' => $gameId]);
        DB::table('users')->whereNull('telegram_id')->update(['telegram_id' => DB::raw('id')]);
        DB::table('users')->whereNull('first_name')->update(['first_name' => DB::raw('name')]);

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('game_id')->nullable(false)->change();
            $table->unsignedBigInteger('telegram_id')->nullable(false)->change();
            $table->string('first_name')->nullable(false)->change();
            $table->dropUnique(['email']);
            $table->dropColumn(['name', 'email', 'email_verified_at', 'password', 'remember_token']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
            $table->foreign('referred_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['game_id', 'telegram_id']);
            $table->index(['game_id', 'referred_by']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('users', 'game_id')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['game_id']);
            $table->dropForeign(['referred_by']);
            $table->dropUnique(['game_id', 'telegram_id']);
            $table->dropIndex(['game_id', 'referred_by']);
            $table->dropIndex(['last_ip']);
            $table->dropColumn([
                'game_id',
                'telegram_id',
                'username',
                'first_name',
                'referred_by',
                'farm_level',
                'main_balance',
                'sub_balance',
                'harvest_ready_at',
                'ad_views_today',
                'last_ad_at',
                'is_banned',
                'is_admin',
                'last_ip',
                'last_platform',
            ]);
        });
    }
};
