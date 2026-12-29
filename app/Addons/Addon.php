<?php

namespace App\Addons;

/**
 * One add-on: a folder with an addon.json, found by AddonManager.
 *
 *   addons/<slug>/addon.json   {"slug", "name", "tier": "free"|"pro", "version", "namespace", "provider", "description"}
 *   addons/<slug>/integrity.json  optional {"sha256": "<folder hash>"} — verified by AddonManager before boot (M-22)
 *   addons/<slug>/src/          PHP classes (PSR-4 under "namespace")
 *   addons/<slug>/routes/       admin.php, webhooks.php, web.php (loaded by AddonServiceProvider helpers)
 *   addons/<slug>/resources/views, database/migrations, public/ (built JS/CSS), tests/
 *
 * Free and Pro add-ons work the same way; "tier" is only a label. Moving a feature between the free
 * core and Pro is moving its folder between the public and the private repository.
 */
final class Addon
{
    /** @param  array<string, mixed>  $meta */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $tier,
        public readonly string $version,
        public readonly string $path,
        public readonly string $namespace,
        public readonly string $provider,
        public readonly string $description = '',
        public readonly array $meta = [],
    ) {}

    public static function fromFolder(string $path): ?self
    {
        $file = $path.DIRECTORY_SEPARATOR.'addon.json';
        if (! is_file($file)) {
            return null;
        }
        $meta = json_decode((string) file_get_contents($file), true);
        if (! is_array($meta) || ! preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', (string) ($meta['slug'] ?? ''))
            || empty($meta['namespace']) || empty($meta['provider'])) {
            return null;
        }

        return new self(
            slug: $meta['slug'],
            name: (string) ($meta['name'] ?? $meta['slug']),
            tier: ($meta['tier'] ?? 'free') === 'pro' ? 'pro' : 'free',
            version: (string) ($meta['version'] ?? '0.0.0'),
            path: $path,
            namespace: rtrim((string) $meta['namespace'], '\\').'\\',
            provider: (string) $meta['provider'],
            description: (string) ($meta['description'] ?? ''),
            meta: $meta,
        );
    }

    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->path : $this->path.DIRECTORY_SEPARATOR.ltrim($relative, '/\\');
    }

    /**
     * SHA-256 over the add-on folder: one "hash  relative-path" line per file,
     * sorted by path, hashed again. integrity.json itself is excluded (it holds
     * the hash). Record it when the add-on is packaged; see AddonManager.
     */
    public function integrityHash(): string
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->path, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($this->path) + 1);
            if ($relative === 'integrity.json') {
                continue;
            }
            $files[$relative] = hash_file('sha256', $file->getPathname());
        }
        ksort($files);
        $lines = '';
        foreach ($files as $relative => $hash) {
            $lines .= $hash.'  '.$relative."\n";
        }

        return hash('sha256', $lines);
    }

    /**
     * Verify the add-on against its recorded integrity hash.
     * Returns null when there is no integrity.json (nothing to check),
     * true when the folder matches the record, false on any mismatch
     * (changed, added or removed file, or an unreadable record).
     */
    public function verifyIntegrity(): ?bool
    {
        $file = $this->path('integrity.json');
        if (! is_file($file)) {
            return null;
        }
        $record = json_decode((string) file_get_contents($file), true);
        $expected = is_array($record) ? strtolower((string) ($record['sha256'] ?? '')) : '';
        if (strlen($expected) !== 64 || ! ctype_xdigit($expected)) {
            return false;
        }

        return hash_equals($expected, $this->integrityHash());
    }
}
