<?php

namespace App\Console\Commands;

use App\Models\AdminAccount;
use Illuminate\Console\Command;

class SetAdminMasterAccess extends Command
{
    protected $signature = 'admin:master {email} {--revoke : Remove system-wide access.}';

    protected $description = 'Grant or revoke system-wide access for an admin account.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $admin = AdminAccount::query()->where('email', $email)->first();
        if ($admin === null) {
            $this->error('Admin account not found. Create it first with admin:create.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            if (! $admin->is_master) {
                $this->error('This account does not have master access.');

                return self::FAILURE;
            }

            $admin->forceFill(['is_master' => false])->save();
            $this->info("Master access revoked for {$email}.");

            return self::SUCCESS;
        }

        if ($admin->is_master) {
            $this->info("{$email} already has master access.");

            return self::SUCCESS;
        }

        if (! $this->confirm("Grant access to every current and future game for {$email}?")) {
            $this->info('No changes made.');

            return self::SUCCESS;
        }

        $admin->forceFill(['is_master' => true])->save();
        $this->info("Master access granted to {$email}.");

        return self::SUCCESS;
    }
}
