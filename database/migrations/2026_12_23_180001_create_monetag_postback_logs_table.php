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
        Schema::create('monetag_postback_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ymid', 191)->unique();
            $table->unsignedBigInteger('telegram_id');
            $table->string('event_type', 50);
            $table->string('reward_event_type', 20);
            $table->string('zone_id', 100);
            $table->string('sub_zone_id', 100)->nullable();
            $table->string('request_var', 255)->nullable();
            $table->string('estimated_price', 50)->nullable();
            $table->string('callback_type', 20)->nullable();
            $table->string('status', 20);
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->index(['game_id', 'status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monetag_postback_logs');
    }
};
