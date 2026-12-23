<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('admin_game', function (Blueprint $table) {
            $table->foreignId('admin_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->primary(['admin_account_id', 'game_id']);
        });

        Schema::create('adsgram_callback_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('telegram_id');
            $table->string('callback_type', 20);
            $table->string('event_id', 191)->nullable();
            $table->string('status', 20);
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->index(['game_id', 'callback_type', 'created_at']);
            $table->index(['game_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adsgram_callback_logs');
        Schema::dropIfExists('admin_game');
        Schema::dropIfExists('admin_accounts');
    }
};
