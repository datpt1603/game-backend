<?php

namespace Database\Seeders;

use App\Models\Game;
use Illuminate\Database\Seeder;

class UpdateCoffeeHarvestAdConfigSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $updated = DB::table('games')
            ->where('slug', 'coffee')
            ->update([
                'adsgram_harvest_block_id' => '67314',
                'require_ad_on_harvest' => true,
                'updated_at' => now(),
            ]);
    }
}
