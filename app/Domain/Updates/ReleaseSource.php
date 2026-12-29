<?php

namespace App\Domain\Updates;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads releases of the official FB Ecom Solution IT repository (config fbecomsolutionit.updates.repo)
 * from the GitHub API. Each release carries fbecomsolutionit-X.Y.Z.zip and its .sha256 file.
 * FBECOMSOLUTIONIT_UPDATE_TOKEN is only needed while the repository is private.
 */
class ReleaseSource
{
    public function latest(): ?Release
    {
        $response = $this->api()->get($this->base().'/releases/latest');
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new RuntimeException('GitHub answered '.$response->status().' while checking for updates.');
        }

        return $this->toRelease((array) $response->json());
    }

    public function download(string $url, string $to): void
    {
        $request = Http::timeout(600)->connectTimeout(15)->withUserAgent('FB Ecom Solution IT-Updater')->sink($to);
        if ($token = config('fbecomsolutionit.updates.token')) {
            $request = $request->withToken($token)->accept('application/octet-stream');
        }
        $response = $request->get($url);
        if (! $response->successful()) {
            @unlink($to);
            throw new RuntimeException('Download failed (HTTP '.$response->status().').');
        }
    }

    public function text(string $url): string
    {
        $request = Http::timeout(30)->withUserAgent('FB Ecom Solution IT-Updater');
        if ($token = config('fbecomsolutionit.updates.token')) {
            $request = $request->withToken($token)->accept('application/octet-stream');
        }
        $response = $request->get($url);
        if (! $response->successful()) {
            throw new RuntimeException('Could not read '.$url.' (HTTP '.$response->status().').');
        }

        return $response->body();
    }

    /** @param array<string, mixed> $data */
    private function toRelease(array $data): ?Release
    {
        $version = Version::normalise((string) ($data['tag_name'] ?? ''));
        if (! $version || ($data['draft'] ?? false) || ($data['prerelease'] ?? false)) {
            return null;
        }
        $assets = collect((array) ($data['assets'] ?? []))->keyBy('name');
        // CR-1: new releases use fbecomsolutionit-X.Y.Z.zip; a release that still carries the
        // pre-rename hellosquare-X.Y.Z.zip is accepted too, so shops on an older updater
        // (which only looks for the old name) keep finding new releases.
        $zip = $assets->get(Release::zipName($version)) ?? $assets->get(Release::legacyZipName($version));
        $sum = $zip ? $assets->get($zip['name'].'.sha256') : null;
        if (! $zip || ! $sum) {
            return null; // a release without the ready-made package cannot be installed from the panel
        }
        // H-10: a detached OpenSSL signature (ZIP.sig), when the release carries one.
        $sig = $assets->get($zip['name'].'.sig');
        // With a token (private repository) assets must be fetched through the API URL.
        $url = fn (array $asset) => config('fbecomsolutionit.updates.token') ? $asset['url'] : $asset['browser_download_url'];

        return new Release($version, Str::limit((string) ($data['body'] ?? ''), 20000), $url($zip), $url($sum), $data['published_at'] ?? null, $sig ? $url($sig) : null);
    }

    private function api(): PendingRequest
    {
        $request = Http::timeout(20)->connectTimeout(10)->withUserAgent('FB Ecom Solution IT-Updater')->accept('application/vnd.github+json');

        return ($token = config('fbecomsolutionit.updates.token')) ? $request->withToken($token) : $request;
    }

    private function base(): string
    {
        return 'https://api.github.com/repos/'.trim((string) config('fbecomsolutionit.updates.repo'), '/');
    }
}
