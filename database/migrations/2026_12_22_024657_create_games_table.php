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
        if (Schema::hasTable('games')) {
            return;
        }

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
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
