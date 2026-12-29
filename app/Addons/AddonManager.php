<?php

namespace App\Addons;

use Composer\Autoload\ClassLoader;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;

/**
 * Finds add-ons and starts them. The core never asks whether an add-on (free or Pro) is installed:
 * an add-on that is present registers itself through Hooks; one that is absent simply isn't there.
 *
 * Folders searched (config fbecomsolutionit.addons.paths): addons/ in the project (shipped add-ons) and
 * storage/app/addons/ (add-ons installed later, kept across updates). Each sub-folder with an
 * addon.json is one add-on. FBECOMSOLUTIONIT_ADDONS_DISABLED=slug,slug switches add-ons off.
 *
 * TRUST BOUNDARY (M-22): an add-on is arbitrary PHP code — loading it is executing it.
 * Only install add-ons from a source you trust, and never point an upload feature at
 * storage/app/addons (any file written there becomes code on the next request; the
 * asset route is allow-listed, but discovery is not). An add-on that ships an
 * integrity.json ({"sha256": "<hash of the folder, recorded when it was packaged>"})
 * is verified before it is loaded: a mismatch refuses the add-on and logs a warning.
 * An add-on without an integrity record is still loaded (shipped add-ons are covered
 * by the release checksum; installed add-ons predate this check) — recording the hash
 * at install time and requiring it for storage/app/addons is the remaining step.
 * To record a hash for an add-on folder:
 *   php -r 'require "vendor/autoload.php"; $a = \App\Addons\Addon::fromFolder("addons/<slug>");
 *     echo json_encode(["sha256" => $a->integrityHash()], JSON_PRETTY_PRINT), PHP_EOL;'
 *   > addons/<slug>/integrity.json
 * (Run it AFTER the folder is final — any later file change invalidates the hash.)
 */
final class AddonManager
{
    /** @var array<string, Addon> */
    private array $addons = [];

    private bool $discovered = false;

    public function __construct(private Application $app) {}

    /** @return array<string, Addon> */
    public function all(): array
    {
        if (! $this->discovered) {
            $this->discover();
        }

        return $this->addons;
    }

    public function has(string $slug): bool
    {
        return isset($this->all()[$slug]);
    }

    public function get(string $slug): ?Addon
    {
        return $this->all()[$slug] ?? null;
    }

    /** Autoload each add-on's classes and register its service provider. */
    public function boot(): void
    {
        $loader = $this->classLoader();
        foreach ($this->all() as $addon) {
            $loader?->addPsr4($addon->namespace, $addon->path('src'));
            if (class_exists($addon->provider)) {
                $this->app->register($addon->provider);
            }
        }
    }

    private function discover(): void
    {
        $this->discovered = true;
        $disabled = (array) config('fbecomsolutionit.addons.disabled', []);
        foreach ((array) config('fbecomsolutionit.addons.paths', []) as $root) {
            $rootReal = realpath((string) $root);
            $installedDir = realpath(storage_path('app/addons'));
            $installedLater = $rootReal !== false && $installedDir !== false
                && str_starts_with($rootReal, $installedDir);
            foreach (glob(rtrim((string) $root, '/\\').'/*', GLOB_ONLYDIR) ?: [] as $folder) {
                $addon = Addon::fromFolder($folder);
                if (! $addon || isset($this->addons[$addon->slug]) || in_array($addon->slug, $disabled, true)) {
                    continue;
                }
                // M-22: verify a recorded integrity hash before the add-on is loaded.
                $verified = $addon->verifyIntegrity();
                if ($verified === false) {
                    Log::warning("Add-on '{$addon->slug}' refused: its files do not match integrity.json.", ['path' => $folder]);

                    continue;
                }
                if ($verified === null && $installedLater) {
                    Log::warning("Add-on '{$addon->slug}' has no integrity.json; it was loaded without verification.", ['path' => $folder]);
                }
                $this->addons[$addon->slug] = $addon;
            }
        }
        ksort($this->addons);
    }

    private function classLoader(): ?ClassLoader
    {
        foreach (spl_autoload_functions() as $fn) {
            if (is_array($fn) && $fn[0] instanceof ClassLoader) {
                return $fn[0];
            }
        }

        return null;
    }
}
