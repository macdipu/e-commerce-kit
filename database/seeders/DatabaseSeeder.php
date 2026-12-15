<?php

namespace Database\Seeders;

use App\Domain\Access\AccessManager;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Database\Seeder;

/**
 * `php artisan db:seed` — always creates roles/permissions.
 * Demo content is only added in demo mode (APP_MODE=demo).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Settings are read at startup; after migrate:fresh those remembered values are stale.
        app(SettingsRepository::class)->flush();
        app(AccessManager::class)->syncCatalogue();
        $this->call(LocationSeeder::class);
        $this->call(ContentSeeder::class);

        if (AppMode::isDemo()) {
            $this->call(DemoSeeder::class);
        }
    }
}
