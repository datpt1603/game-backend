<?php

namespace Database\Seeders;

use App\Models\FarmLevel;
use App\Models\Game;
use Illuminate\Database\Seeder;

class GameSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $games = [
            [
                'slug' => 'coffee',
                'name' => 'Vườn Cà Phê',
                'main_currency_name' => 'Hạt cà phê',
                'sub_currency_name' => 'Phân bón',
                'building_name' => 'Vườn cà phê',
                'theme_config' => ['primary' => '#6F4E37', 'accent' => '#C8A96A', 'icon' => 'coffee'],
            ],
            [
                'slug' => 'chicken',
                'name' => 'Trại Gà Vàng',
                'main_currency_name' => 'Trứng gà',
                'sub_currency_name' => 'Thóc',
                'building_name' => 'Chuồng gà',
                'theme_config' => ['primary' => '#E8A317', 'accent' => '#FFF1B8', 'icon' => 'chicken'],
            ],
        ];

        $levels = [
            [100000, 500],
            [200000, 1000],
            [350000, 2500],
            [500000, 5000],
            [650000, 10000],
            [800000, 20000],
            [950000, 35000],
            [1050000, 50000],
            [1150000, 75000],
            [1250000, 0],
        ];

        foreach ($games as $attributes) {
            $slug = $attributes['slug'];
            $secrets = config("services.telegram.games.{$slug}", []);
            $game = Game::query()->firstOrNew(['slug' => $slug]);
            $isNew = ! $game->exists;
            $game->fill($attributes);

            foreach ([
                'bot_token',
                'bot_username',
                'adsgram_secret',
                'adsgram_reward_block_id',
                'adsgram_speedup_block_id',
                'community_chat_id',
                'payout_channel_id',
            ] as $configuredAttribute) {
                if (filled($secrets[$configuredAttribute] ?? null)) {
                    $game->{$configuredAttribute} = $secrets[$configuredAttribute];
                }
            }

            if ($isNew) {
                $game->is_active = true;
            }

            $game->save();

            foreach ($levels as $index => [$yield, $upgradeCost]) {
                FarmLevel::query()->updateOrCreate(
                    ['game_id' => $game->id, 'level' => $index + 1],
                    [
                        'yield_per_shift' => $yield,
                        'shift_minutes' => 240,
                        'upgrade_sub_cost' => $upgradeCost,
                    ],
                );
            }
        }
    }
}
