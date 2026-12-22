<?php

namespace Database\Seeders;

use App\Domain\Access\Role;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\PublicDemo;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample data for trying HelloSquare. Refuses to run in production.
 * Demo staff accounts use the reserved "@demo.hellosquare.test" domain and
 * are blocked from signing in when APP_MODE=production.
 */
class DemoSeeder extends Seeder
{
    public const DEMO_EMAIL_DOMAIN = 'demo.hellosquare.test';

    public const DEMO_PASSWORD = 'demo-password';

    public function run(): void
    {
        AppMode::assertDemo('Demo data');

        // Sample shop details. Real shops enter their own in Admin → Settings.
        foreach ((Demo\DemoShop::current()?->settings() ?? []) + [
            'business.name' => 'HelloSquare Demo',
            'business.site_name' => 'HelloSquare Demo',
            'business.tagline' => 'Fresh, trusted products delivered across Bangladesh',
            'business.phone' => '01700000000',
            'business.whatsapp' => '01700000000',
            'business.address' => 'Dhaka, Bangladesh',
            'storefront.hero_title' => 'Pure food, honestly sourced',
            'storefront.hero_subtitle' => 'Oils, honey, ghee, rice and spices from trusted farms — delivered to your door.',
        ] as $key => $value) {
            if (blank(settings()->get($key))) {
                settings()->set($key, $value);
            }
        }

        foreach (Role::cases() as $role) {
            $user = User::query()->firstOrNew(['email' => $role->value.'@'.self::DEMO_EMAIL_DOMAIN]);
            $user->fill(['name' => 'Demo '.$role->label(), 'password' => self::DEMO_PASSWORD]);
            $user->is_active = true;
            $user->email_verified_at = now();
            $user->save();
            $user->syncRoles([$role->value]);
        }

        // Public demo: one easy shared login (admin / admin) shown on the sign-in page.
        if (PublicDemo::enabled()) {
            $user = User::query()->firstOrNew(['email' => PublicDemo::LOGIN]);
            $user->fill(['name' => 'Demo Admin', 'password' => PublicDemo::PASSWORD]);
            $user->is_active = true;
            $user->email_verified_at = now();
            $user->save();
            $user->syncRoles([Role::SuperAdmin->value]);
        }

        $this->call(Demo\DemoCatalogSeeder::class);
        $this->call(Demo\DemoOrderSeeder::class);
        $this->call(Demo\DemoShipmentSeeder::class);
        $this->call(Demo\DemoMarketingSeeder::class);
        $this->call(Demo\DemoReviewSeeder::class);
        $this->call(Demo\DemoBannerSeeder::class);
        // Orders, reviews, landing pages… are added by later phases.
    }
}
