<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Game::factory(),
            'telegram_id' => fake()->unique()->numberBetween(100000, 9000000000000),
            'username' => fake()->userName(),
            'first_name' => fake()->firstName(),
            'farm_level' => 1,
            'main_balance' => 0,
            'sub_balance' => 0,
            'ad_views_today' => 0,
            'is_banned' => false,
            'is_admin' => false,
        ];
    }
}
