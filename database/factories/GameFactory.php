<?php

namespace Database\Factories;

use App\Models\Game;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(),
            'name' => fake()->company(),
            'main_currency_name' => 'Hạt cà phê',
            'sub_currency_name' => 'Phân bón',
            'building_name' => 'Vườn cà phê',
            'main_per_vnd' => 11000,
            'main_per_sub' => 125,
            'ad_reward_amount' => 300000,
            'ad_cooldown_minutes' => 20,
            'ad_daily_limit' => 10,
            'ad_reduce_minutes' => 30,
            'min_withdraw_vnd' => 5000,
            'theme_config' => [],
            'required_channels' => [],
            'is_active' => true,
        ];
    }
}
