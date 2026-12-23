<?php

namespace App\Console\Commands;

use App\Models\AdminAccount;
use App\Models\Game;
use Illuminate\Console\Command;

class CreateAdminAccount extends Command
{
    protected $signature = 'admin:create {email} {games*}';

    protected $description = 'Create an admin account and grant access to one or more games.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        if (AdminAccount::query()->where('email', $email)->exists()) {
            $this->error('An admin account with that email already exists.');

            return self::FAILURE;
        }

        $slugs = array_values(array_unique(array_map(
            static fn (string $slug): string => trim($slug),
            $this->argument('games'),
        )));
        $games = Game::query()->whereIn('slug', $slugs)->get();
        if ($games->count() !== count($slugs)) {
            $this->error('One or more game slugs do not exist.');

            return self::FAILURE;
        }

        $password = $this->secret('Password (minimum 12 characters)');
        if (! is_string($password) || strlen($password) < 12) {
            $this->error('The password must contain at least 12 characters.');

            return self::FAILURE;
        }

        if ($password !== $this->secret('Confirm password')) {
            $this->error('Passwords do not match.');

            return self::FAILURE;
        }

        $admin = AdminAccount::query()->create([
            'name' => $email,
            'email' => $email,
            'password' => $password,
        ]);
        $admin->games()->sync($games->modelKeys());

        $this->info("Admin account {$email} created with access to: ".$games->pluck('slug')->implode(', '));

        return self::SUCCESS;
    }
}
