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
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('bot_token')->nullable();
            $table->string('bot_username')->nullable();
            $table->text('adsgram_secret')->nullable();
            $table->string('adsgram_reward_block_id')->nullable();
            $table->string('adsgram_speedup_block_id')->nullable();
            $table->string('main_currency_name');
            $table->string('sub_currency_name');
            $table->string('building_name');
            $table->unsignedBigInteger('main_per_vnd')->default(11000);
            $table->unsignedBigInteger('main_per_sub')->default(125);
            $table->unsignedBigInteger('ad_reward_amount')->default(300000);
            $table->unsignedInteger('ad_cooldown_minutes')->default(20);
            $table->unsignedInteger('ad_daily_limit')->default(10);
            $table->unsignedInteger('ad_reduce_minutes')->default(30);
            $table->unsignedBigInteger('min_withdraw_vnd')->default(5000);
            $table->json('theme_config')->nullable();
            $table->json('required_channels')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('telegram_id');
            $table->string('username')->nullable();
            $table->string('first_name');
            $table->foreignId('referred_by')->nullable()->constrained('users')->nullOnDelete();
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
            $table->timestamps();
            $table->unique(['game_id', 'telegram_id']);
            $table->index(['game_id', 'referred_by']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('games');
        Schema::dropIfExists('password_reset_tokens');
    }
};
