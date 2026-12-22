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
        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('main_amount');
            $table->unsignedBigInteger('vnd_amount');
            $table->string('bank_code', 30);
            $table->string('account_number', 100)->index();
            $table->string('account_name', 150);
            $table->enum('status', ['pending', 'paid', 'rejected'])->default('pending');
            $table->text('admin_note')->nullable();
            $table->string('request_ip', 45)->index();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
            $table->index(['game_id', 'status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('withdrawals');
    }
};
