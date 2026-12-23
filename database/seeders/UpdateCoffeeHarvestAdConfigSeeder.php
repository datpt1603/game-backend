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
        $game = Game::query()
            ->whereKey(67314)
            ->where('slug', 'coffee')
            ->firstOrFail();

        $requireAdOnHarvest = filter_var(
            config('services.telegram.games.coffee.require_ad_on_harvest', true),
            FILTER_VALIDATE_BOOLEAN,
            FILTER_NULL_ON_FAILURE,
        );
        $game->require_ad_on_harvest = $requireAdOnHarvest ?? true;

        $harvestBlockId = config('services.telegram.games.coffee.adsgram_harvest_block_id');
        if (filled($harvestBlockId)) {
            $game->adsgram_harvest_block_id = $harvestBlockId;
        }

        $game->save();
    }
}
