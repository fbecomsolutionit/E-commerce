<?php

namespace App\Livewire\Concerns;

use App\Domain\Access\Permission as P;
use App\Domain\Media\MediaLibrary;
use App\Domain\Media\Models\MediaFile;
use Livewire\Attributes\On;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * For forms with a "Choose from library" button (<livewire:admin.media.picker field="…" />): the
 * chosen photos arrive as if the person had uploaded them, so the form's own checks and saving apply.
 */
trait PicksFromLibrary
{
    /** @param list<int> $ids */
    #[On('media-picked')]
    public function mediaPicked(string $field, array $ids, MediaLibrary $library): void
    {
        $this->authorize(P::ManageMedia->value);
        $files = MediaFile::query()->visibleTo(auth()->user())->where('kind', 'image')->whereKey(array_map('intval', array_slice($ids, 0, 12)))->get();
        if ($files->isNotEmpty()) {
            $this->usePicked($field, $files->map(fn (MediaFile $m) => $library->asUpload($m))->values()->all());
        }
    }

    /** @param non-empty-list<TemporaryUploadedFile> $uploads */
    abstract protected function usePicked(string $field, array $uploads): void;
}
