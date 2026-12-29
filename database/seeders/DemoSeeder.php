<?php

namespace Database\Seeders;

use App\Domain\Access\Role;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\PublicDemo;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sample data for trying FB Ecom Solution IT. Refuses to run in production.
 * Demo staff accounts use the reserved "@demo.fbecomsolutionit.test" domain and
 * are blocked from signing in when APP_MODE=production.
 *
 * M-17: the demo staff accounts share ONE password that is random per install
 * (written to storage/app/demo-password.txt, 0600, and printed once by the
 * seeder) — the old well-known 'demo-password' no longer exists. The public
 * demo login (admin / admin, shown on the sign-in page) is a separate
 * published credential in App\Domain\Settings\PublicDemo and is unchanged.
 */
class DemoSeeder extends Seeder
{
    public const DEMO_EMAIL_DOMAIN = 'demo.fbecomsolutionit.test';

    public function run(): void
    {
        AppMode::assertDemo('Demo data');

        // M-17: one random password for all demo staff accounts, per install.
        // (The old shared 'demo-password' is gone; see the class docblock.)
        $demoPassword = Str::random(16);

        // Sample shop details. Real shops enter their own in Admin → Settings.
        foreach ([
            'business.name' => 'FB Ecom Solution IT Demo',
            'business.site_name' => 'FB Ecom Solution IT Demo',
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
            $user->fill(['name' => 'Demo '.$role->label(), 'password' => $demoPassword]);
            $user->is_active = true;
            $user->email_verified_at = now();
            $user->save();
            $user->syncRoles([$role->value]);
        }

        // Tell the operator the password once (and keep a root/admin-only copy):
        // without it the demo staff accounts cannot be signed into at all.
        $note = "Demo staff accounts (one per role, <role>@".self::DEMO_EMAIL_DOMAIN.") share this password:\n"
            .$demoPassword."\nDelete this file once the demo accounts are no longer needed.\n";
        @file_put_contents(storage_path('app/demo-password.txt'), $note);
        @chmod(storage_path('app/demo-password.txt'), 0600);
        $this->command->info('Demo staff password (also in storage/app/demo-password.txt): '.$demoPassword);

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
