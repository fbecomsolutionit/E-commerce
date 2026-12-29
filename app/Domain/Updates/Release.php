<?php

namespace App\Domain\Updates;

/** One published FB Ecom Solution IT version (a GitHub release with a ready-to-run ZIP). */
final readonly class Release
{
    public function __construct(
        public string $version,
        public string $notes,
        public string $zipUrl,
        public string $checksumUrl,
        public ?string $publishedAt = null,
        public ?string $signatureUrl = null,
    ) {}

    /** @return array<string, string|null> */
    public function toArray(): array
    {
        return ['version' => $this->version, 'notes' => $this->notes, 'zip_url' => $this->zipUrl, 'checksum_url' => $this->checksumUrl, 'published_at' => $this->publishedAt, 'signature_url' => $this->signatureUrl];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self((string) $data['version'], (string) ($data['notes'] ?? ''), (string) $data['zip_url'], (string) $data['checksum_url'], $data['published_at'] ?? null, isset($data['signature_url']) ? (string) $data['signature_url'] : null);
    }

    public static function zipName(string $version): string
    {
        return 'fbecomsolutionit-'.$version.'.zip';
    }

    /** Name the pre-rename releases used (CR-1 legacy fallback: old shops still find new releases). */
    public static function legacyZipName(string $version): string
    {
        return 'hellosquare-'.$version.'.zip';
    }
}
