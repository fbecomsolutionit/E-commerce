<?php

namespace App\Domain\Media;

use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Content\Models\Banner;
use App\Domain\Customers\AvatarService;
use App\Domain\Media\Models\MediaFile;
use App\Domain\Reviews\ReviewService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\ImageManager;
use League\Flysystem\FileAttributes;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/**
 * Admin → Media library: every photo and video the shop stores, whoever uploaded it and wherever.
 *
 * The files stay the truth: sync() reads the storage folder and keeps one media_files row per
 * upload, so photos added from a product, a banner or a review show up without those screens
 * knowing about the library.
 */
class MediaLibrary
{
    /** Own uploads of the library: a big one to copy from, a small one for the grid. */
    public const SIZES = ['large' => 1600, 'card' => 480];

    /** Folder => name shown to staff. Folders that are not listed show under "Other". */
    public const FOLDERS = [
        'library' => 'Library uploads', 'products' => 'Products', 'product-pages' => 'Product page designs', 'categories' => 'Categories',
        'banners' => 'Banners', 'landing' => 'Landing pages', 'storefront' => 'Home page', 'branding' => 'Logo & icon',
        'reviews' => 'Reviews', 'avatars' => 'Profile pictures',
    ];

    /** Unused files younger than this are kept by the clean-up: someone may still be filling in a form. */
    private const KEEP_HOURS = 24;

    public function __construct(private ImageProcessor $images, private MediaUsage $usage) {}

    /** Bring the list in line with the files on disk. At most once in $everySeconds (0 = now). */
    public function sync(int $everySeconds = 0): void
    {
        if ($everySeconds > 0 && ! Cache::add('media.synced', 1, $everySeconds)) {
            return;
        }
        $found = [];
        foreach (array_unique([(string) config('fbecomsolutionit.media_disk'), 'public']) as $disk) {
            $found += $this->scan($disk);
        }
        $known = MediaFile::query()->get(['id', 'code', 'bytes', 'used_count', 'files'])->keyBy('code');
        $used = $this->usage->counts();

        foreach ($found as $code => $file) {
            $count = $used[$code] ?? 0;
            $row = $known->get($code);
            if (! $row) {
                $this->add($code, $file, $count);
            } elseif ($row->bytes !== $file['bytes'] || $row->used_count !== $count || count($row->files) !== count($file['files'])) {
                $row->forceFill(['bytes' => $file['bytes'], 'used_count' => $count, 'files' => $file['files']])->save();
            }
        }
        $gone = $known->keys()->map(fn ($c) => (string) $c)->diff(array_map('strval', array_keys($found)));
        $gone->chunk(500)->each(fn ($codes) => MediaFile::query()->whereIn('code', $codes->all())->delete());
    }

    /**
     * @return array<string, array{disk: string, folder: string, files: array<string, string>, bytes: int, time: int}>
     */
    private function scan(string $disk): array
    {
        $found = [];
        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($disk);
        foreach ($storage->getDriver()->listContents('', true) as $item) {
            if (! $item instanceof FileAttributes
                || ! preg_match('~^(?:(.+)/)?([0-9a-f]{20})(?:-([a-z0-9_]+))?\.(webp|png|mp4|webm)$~', $item->path(), $m)) {
                continue;
            }
            $code = $m[2];
            $found[$code] ??= ['disk' => $disk, 'folder' => Str::before($m[1], '/') ?: 'other', 'files' => [], 'bytes' => 0, 'time' => (int) $item->lastModified(), 'sizes' => []];
            $found[$code]['files'][$m[3] ?: 'file'] = $item->path();
            $found[$code]['sizes'][$m[3] ?: 'file'] = (int) $item->fileSize();
            $found[$code]['bytes'] += (int) $item->fileSize();
        }
        foreach ($found as $code => $file) {
            arsort($file['sizes']); // biggest file first: that one is the photo itself
            $found[$code]['files'] = array_replace(array_flip(array_keys($file['sizes'])), $file['files']);
            unset($found[$code]['sizes']);
        }

        return $found;
    }

    /** @param array{disk: string, folder: string, files: array<string, string>, bytes: int, time: int} $file */
    private function add(string $code, array $file, int $used, ?string $name = null, ?int $userId = null): MediaFile
    {
        $path = (string) reset($file['files']);
        $video = (bool) preg_match('/\.(mp4|webm)$/', $path);
        $size = ! $video && config('filesystems.disks.'.$file['disk'].'.driver') === 'local' ? @getimagesize(Storage::disk($file['disk'])->path($path)) : false;
        $row = new MediaFile;
        $row->timestamps = false;
        $row->forceFill([
            'code' => $code, 'disk' => $file['disk'], 'folder' => Str::limit($file['folder'], 40, ''), 'kind' => $video ? 'video' : 'image',
            'name' => Str::limit($name ?? $this->nameFor($code, $file['folder'], $file['time']), 200, ''),
            'alt' => $file['folder'] === 'products' ? ProductImage::query()->where('path', 'like', '%'.$code.'%')->value('alt') : null,
            'path' => $path, 'files' => $file['files'], 'width' => $size[0] ?? null, 'height' => $size[1] ?? null,
            'bytes' => $file['bytes'], 'used_count' => $used, 'uploaded_by' => $userId,
            'created_at' => date('Y-m-d H:i:s', $file['time']), 'updated_at' => now(),
        ])->save();

        return $row;
    }

    /** A readable name for a photo that was uploaded somewhere else in the admin. */
    private function nameFor(string $code, string $folder, int $time): string
    {
        $name = match ($folder) {
            'products' => DB::table('product_images')->join('products', 'products.id', '=', 'product_images.product_id')->where('path', 'like', '%'.$code.'%')->value('products.name'),
            'categories' => DB::table('categories')->where('image_path', 'like', '%'.$code.'%')->value('name'),
            'banners' => DB::table('banners')->where('image_path', 'like', '%'.$code.'%')->value('title'),
            default => null,
        };

        return $name ?: (self::FOLDERS[$folder] ?? 'File').' '.date('j M Y', $time);
    }

    public function upload(UploadedFile $file, ?int $userId = null): MediaFile
    {
        $stored = $this->images->store($file, 'library', self::SIZES, 85);
        $name = trim(str_replace(['-', '_'], ' ', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))) ?: 'Photo';

        return $this->register($stored['sizes'], $name, $userId);
    }

    /** @param array<string, string> $files */
    private function register(array $files, string $name, ?int $userId): MediaFile
    {
        $disk = (string) config('fbecomsolutionit.media_disk');
        $path = (string) reset($files);
        $bytes = array_sum(array_map(fn ($f) => Storage::disk($disk)->size($f), $files));

        return $this->add($this->usage->codes($path)[0], ['disk' => $disk, 'folder' => Str::before($path, '/'), 'files' => $files, 'bytes' => $bytes, 'time' => time()], 0, $name, $userId);
    }

    /**
     * Put another photo in the place of this one, everywhere it is used. The new files get a new
     * name, because browsers keep the old ones for a year.
     */
    public function replace(MediaFile $media, UploadedFile|string $source): void
    {
        if ($media->isVideo()) {
            throw new RuntimeException('A video cannot be replaced. Upload the new one and choose it where the old one is used.');
        }
        $old = $media->files;
        $code = bin2hex(random_bytes(10));
        $base = Str::beforeLast($media->path, $media->code).$code;
        [$sizes, $quality] = $this->profile($media);

        if (isset($old['file'])) { // a PNG without sizes: the browser icon
            $path = $this->images->storePng($source, '', 512, $media->disk, $base);
            $stored = ['path' => $path, 'sizes' => ['file' => $path], 'width' => null, 'height' => null];
        } else {
            $stored = $this->images->store($source, '', $sizes, $quality, $media->disk, $base);
        }

        DB::transaction(function () use ($media, $code, $stored) {
            $this->usage->rewrite($media->code, $code);
            foreach (['product_images' => 'path', 'banners' => 'image_path'] as $table => $column) {
                if ($stored['width']) {
                    DB::table($table)->where($column, 'like', '%'.$code.'%')->update(['width' => $stored['width'], 'height' => $stored['height']]);
                }
            }
            $disk = Storage::disk($media->disk);
            $media->forceFill([
                'code' => $code, 'path' => $stored['path'], 'files' => $stored['sizes'], 'width' => $stored['width'], 'height' => $stored['height'],
                'bytes' => array_sum(array_map(fn ($f) => $disk->size($f), $stored['sizes'])),
            ])->save();
        });
        Storage::disk($media->disk)->delete(array_values($old));
        $this->forgetCaches();
    }

    /** Turn the photo a quarter to the right, or cut it to a square from the middle. */
    public function transform(MediaFile $media, string $how): void
    {
        if ($media->isVideo()) {
            throw new RuntimeException('Only photos can be edited here.');
        }
        $image = ImageManager::usingDriver(Driver::class)->decodeBinary((string) Storage::disk($media->disk)->get($media->path));
        $side = min($image->width(), $image->height());
        $image = match ($how) {
            'rotate' => $image->rotate(90),
            'square' => $image->cover($side, $side),
            default => throw new RuntimeException('Unknown change.'),
        };
        $tmp = (string) tempnam(sys_get_temp_dir(), 'hs-media');
        try {
            file_put_contents($tmp, $image->encode(new PngEncoder)->toString());
            $this->replace($media, $tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /** New name and description; product photos get the same description (alt text) in the shop. */
    public function describe(MediaFile $media, string $name, ?string $alt): void
    {
        $media->forceFill(['name' => $name, 'alt' => $alt])->save();
        ProductImage::query()->where('path', 'like', '%'.$media->code.'%')->update(['alt' => $alt]);
    }

    /** Delete the files. Refused while a place that cannot do without the photo still uses it. */
    public function delete(MediaFile $media): void
    {
        $blocked = array_filter($this->usage->places($media->code), fn ($p) => ! $p['removable']);
        if ($blocked !== []) {
            throw new RuntimeException('Still used in “'.reset($blocked)['label'].'”. Change the photo there first, or use Replace.');
        }
        DB::transaction(function () use ($media) {
            $this->usage->detach($media->code);
            $media->delete();
        });
        Storage::disk($media->disk)->delete(array_values($media->files));
        $this->forgetCaches();
    }

    /**
     * Files nothing uses, at least a day old. Uploads made in the library itself are never "left over".
     *
     * @return Builder<MediaFile>
     */
    public function leftovers(): Builder
    {
        return MediaFile::query()->where('used_count', 0)->where('folder', '!=', 'library')->where('created_at', '<', now()->subHours(self::KEEP_HOURS));
    }

    /** @return array{count: int, bytes: int} */
    public function cleanUp(): array
    {
        $this->sync();
        $used = $this->usage->counts(); // asked again right before deleting
        $count = $bytes = 0;
        foreach ($this->leftovers()->get() as $media) {
            if (isset($used[$media->code])) {
                continue;
            }
            Storage::disk($media->disk)->delete(array_values($media->files));
            $media->delete();
            $count++;
            $bytes += $media->bytes;
        }

        return ['count' => $count, 'bytes' => $bytes];
    }

    /**
     * Hand a library photo to a form as if it had just been uploaded there. The form makes its own
     * copy in the sizes it needs, so deleting one never breaks the other.
     */
    public function asUpload(MediaFile $media): TemporaryUploadedFile
    {
        if ($media->isVideo()) {
            throw new RuntimeException('Choose a photo.');
        }
        $tmp = (string) tempnam(sys_get_temp_dir(), 'hs-media');
        try {
            // L-27: read the file once, not twice.
            $contents = (string) Storage::disk($media->disk)->get($media->path);
            file_put_contents($tmp, $contents);
            $file = new UploadedFile($tmp, Str::slug($media->name).'.'.pathinfo($media->path, PATHINFO_EXTENSION), null, null, true);
            $name = TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded($file);
            FileUploadConfiguration::storage()->put(FileUploadConfiguration::path($name), $contents);
        } finally {
            @unlink($tmp);
        }

        return TemporaryUploadedFile::createFromLivewire($name);
    }

    /**
     * The sizes a photo is stored in, by where it belongs.
     *
     * @return array{0: array<string, int>, 1: int} [sizes, quality]
     */
    private function profile(MediaFile $media): array
    {
        $profiles = [
            'products' => [ProductImage::SIZES, 80], 'categories' => [['card' => 480], 80], 'banners' => [Banner::SIZES, 82],
            'landing' => [['large' => 1600, 'card' => 800], 80], 'product-pages' => [['large' => 1600], 80], 'storefront' => [['large' => 1200], 82],
            'branding' => [['logo' => 800], 85], 'avatars' => [['avatar' => AvatarService::SIZE], 80], 'library' => [self::SIZES, 85],
            'reviews' => [ReviewService::IMAGE_SIZES, 75], 'reviews/screenshots' => [ReviewService::SCREENSHOT_SIZES, 80], 'reviews/avatars' => [ReviewService::AVATAR_SIZES, 80],
        ];
        $folder = preg_match('~^reviews/(screenshots|avatars)/~', $media->path, $m) ? 'reviews/'.$m[1] : $media->folder;
        [$sizes, $quality] = $profiles[$folder] ?? [[], 80];
        // Exactly the sizes this photo has: other code looks them up by name.
        $wanted = [];
        foreach (array_keys($media->files) as $name) {
            $wanted[$name] = $sizes[$name] ?? ($media->width ?: 1200);
        }

        return [$wanted, $quality];
    }

    private function forgetCaches(): void
    {
        foreach (['seo.sitemap', 'seo.product-feed', 'seo.llms'] as $key) {
            Cache::forget($key);
        }
    }
}
