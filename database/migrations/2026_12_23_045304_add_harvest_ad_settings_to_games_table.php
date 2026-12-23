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
        Schema::table('games', function (Blueprint $table) {
            $table->string('adsgram_harvest_block_id')->nullable();
            $table->boolean('require_ad_on_harvest')->default(false);
        });

        DB::table('games')
            ->where('slug', 'coffee')
            ->update(['require_ad_on_harvest' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['adsgram_harvest_block_id', 'require_ad_on_harvest']);
        });
    }
};
