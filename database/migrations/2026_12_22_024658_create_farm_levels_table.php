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
        Schema::create('farm_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('level');
            $table->unsignedBigInteger('yield_per_shift');
            $table->unsignedInteger('shift_minutes')->default(240);
            $table->unsignedBigInteger('upgrade_sub_cost')->default(0);
            $table->timestamps();
            $table->unique(['game_id', 'level']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('farm_levels');
    }
};
