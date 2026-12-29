<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Builds Laravel's config, route, event and view caches when they are missing or older than .env or the
 * code, so every page skips that work. Runs from the scheduler: owners on shared hosting have no terminal,
 * and an edited .env takes effect within a minute.
 */
class Warm extends Command
{
    protected $signature = 'fbecomsolutionit:warm {--force : Rebuild even when the caches are fresh}';

    protected $description = 'Keep the speed caches (config, routes, views) fresh';

    public function handle(): int
    {
        // While setting up, or on a developer's computer, cached settings would only get in the way.
        if (config('fbecomsolutionit.setup') || ! app()->isProduction() || app()->isDownForMaintenance()) {
            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->stale()) {
            return self::SUCCESS;
        }

        $this->callSilently('optimize:clear', ['--except' => 'cache']);
        $this->callSilently('optimize');
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $this->info('Speed caches rebuilt.');

        return self::SUCCESS;
    }

    private function stale(): bool
    {
        $built = [app()->getCachedConfigPath(), app()->getCachedRoutesPath()];
        foreach ($built as $file) {
            if (! is_file($file)) {
                return true;
            }
        }
        $sources = [base_path('.env'), base_path('VERSION'), ...glob(config_path('*.php')), ...glob(base_path('routes/*.php'))];

        return max(array_map(fn (string $f) => (int) @filemtime($f), $sources)) > min(array_map('filemtime', $built));
    }
}
