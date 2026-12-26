<?php

namespace App\Domain\Media\Models;

use App\Domain\Access\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * One uploaded photo or video with all its stored sizes (see App\Domain\Media\MediaLibrary).
 *
 * @property int $id
 * @property string $code
 * @property string $disk
 * @property string $folder
 * @property string $kind
 * @property string $name
 * @property string|null $alt
 * @property string $path
 * @property array<string, string> $files
 * @property int|null $width
 * @property int|null $height
 * @property int $bytes
 * @property int $used_count
 * @property int|null $uploaded_by
 * @property Carbon|null $created_at
 */
class MediaFile extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['files' => 'array', 'width' => 'integer', 'height' => 'integer', 'bytes' => 'integer', 'used_count' => 'integer'];
    }

    /** Customers' profile pictures only for staff who may see customers. @param Builder<self> $query */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $query->when(! $user?->can(Permission::ManageCustomers->value), fn ($q) => $q->where('folder', '!=', 'avatars'));
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isVideo(): bool
    {
        return $this->kind === 'video';
    }

    /** Public address of the largest file. */
    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    /** Small picture for grids. */
    public function thumbUrl(): string
    {
        return Storage::disk($this->disk)->url($this->files['card'] ?? $this->files['thumb'] ?? $this->path);
    }

    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1073741824 => number_format($bytes / 1073741824, 1).' GB',
            $bytes >= 1048576 => number_format($bytes / 1048576, 1).' MB',
            default => number_format(max(1, $bytes / 1024)).' KB',
        };
    }
}
