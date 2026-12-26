<?php

namespace App\Livewire\Admin\Media;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Media\MediaLibrary;
use App\Domain\Media\MediaUsage;
use App\Domain\Media\Models\MediaFile;
use App\Domain\Media\UploadRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Media library: every photo and video of the shop in one place. Upload, rename, describe,
 * replace everywhere at once, rotate, crop, download and delete.
 */
#[Layout('layouts::admin')]
#[Title('Media library')]
class Index extends Component
{
    use WithFileUploads;
    use WithPagination;

    public const STATES = ['' => 'All files', 'used' => 'In use', 'unused' => 'Not used', 'video' => 'Videos only'];

    public const SORTS = ['newest' => 'Newest', 'oldest' => 'Oldest', 'largest' => 'Largest files', 'name' => 'Name A–Z'];

    public const PER_PAGE = 24;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $folder = '';

    #[Url(except: '')]
    public string $state = '';

    #[Url(except: 'newest')]
    public string $sort = 'newest';

    /** @var list<int|string> */
    public array $selected = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $uploads = [];

    /** Set by the browser after a video upload finished (the file itself is checked by the upload controller). */
    public string $videoPath = '';

    /** The file whose details are open. */
    #[Locked]
    public ?int $openId = null;

    public string $name = '';

    public string $alt = '';

    /** @var TemporaryUploadedFile|null */
    public $replacement = null;

    /** Question on screen before something is deleted: '' | one | selected | cleanup */
    public string $asking = '';

    public function mount(MediaLibrary $library): void
    {
        $this->authorize(P::ManageMedia->value);
        $library->sync();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'folder', 'state', 'sort'], true)) {
            $this->selected = [];
            $this->resetPage();
        }
    }

    public function updatedUploads(MediaLibrary $library, AuditLogger $audit): void
    {
        $this->authorize(P::ManageMedia->value);
        [$list, $each] = UploadRules::photos(20);
        try {
            $this->validate(['uploads' => $list, 'uploads.*' => $each], [...UploadRules::messages('uploads.*'), 'uploads.max' => 'You can add up to 20 photos at a time.']);
        } finally {
            $files = $this->uploads;
            $this->uploads = []; // also after an error, so the next try starts clean
        }
        foreach ($files as $file) {
            $audit->log('media.uploaded', $library->upload($file, auth()->id()));
        }
        $this->reset('search', 'folder', 'state', 'sort');
        $this->resetPage();
        $this->dispatch('hs-toast', message: count($files) === 1 ? 'Photo added.' : count($files).' photos added.');
    }

    public function updatedVideoPath(MediaLibrary $library): void
    {
        $this->authorize(P::ManageMedia->value);
        $this->videoPath = '';
        $library->sync();
        $this->resetPage();
        $this->dispatch('hs-toast', message: 'Video added.');
    }

    public function open(int $id): void
    {
        $this->authorize(P::ManageMedia->value);
        $media = $this->find($id);
        $this->openId = $media->id;
        $this->name = $media->name;
        $this->alt = (string) $media->alt;
        $this->asking = '';
        $this->reset('replacement');
        $this->resetErrorBag();
    }

    public function close(): void
    {
        $this->reset('openId', 'name', 'alt', 'replacement', 'asking');
        $this->resetErrorBag();
    }

    public function save(MediaLibrary $library, AuditLogger $audit): void
    {
        $this->authorize(P::ManageMedia->value);
        $this->name = trim($this->name);
        $this->alt = trim($this->alt);
        $this->validate(['name' => ['required', 'string', 'max:200'], 'alt' => ['nullable', 'string', 'max:200']]);
        $media = $this->find((int) $this->openId);
        $old = $media->only(['name', 'alt']);
        $library->describe($media, $this->name, $this->alt ?: null);
        $audit->log('media.updated', $media, $old, $media->only(['name', 'alt']));
        $this->dispatch('hs-toast', message: 'Saved.');
    }

    public function updatedReplacement(MediaLibrary $library, AuditLogger $audit): void
    {
        $this->authorize(P::ManageMedia->value);
        $this->validate(['replacement' => UploadRules::photo(required: true)], UploadRules::messages('replacement'));
        $file = $this->replacement;
        $this->change(fn (MediaFile $media) => $library->replace($media, $file), 'media.replaced', $audit, 'Photo replaced everywhere it is used.');
        $this->reset('replacement');
    }

    public function rotate(MediaLibrary $library, AuditLogger $audit): void
    {
        $this->change(fn (MediaFile $media) => $library->transform($media, 'rotate'), 'media.rotated', $audit, 'Photo turned.');
    }

    public function square(MediaLibrary $library, AuditLogger $audit): void
    {
        $this->change(fn (MediaFile $media) => $library->transform($media, 'square'), 'media.cropped', $audit, 'Photo cut to a square.');
    }

    private function change(callable $do, string $event, AuditLogger $audit, string $done): void
    {
        $this->authorize(P::ManageMedia->value);
        $media = $this->find((int) $this->openId);
        try {
            $do($media);
        } catch (RuntimeException $e) {
            $this->addError('media', $e->getMessage());

            return;
        }
        $audit->log($event, $media);
        $this->dispatch('hs-toast', message: $done);
    }

    public function download(): StreamedResponse
    {
        $this->authorize(P::ManageMedia->value);
        $media = $this->find((int) $this->openId);

        return Storage::disk($media->disk)->download($media->path, Str::slug($media->name ?: 'file').'.'.pathinfo($media->path, PATHINFO_EXTENSION));
    }

    public function delete(MediaLibrary $library, AuditLogger $audit): void
    {
        $this->authorize(P::ManageMedia->value);
        $media = $this->find((int) $this->openId);
        try {
            $library->delete($media);
        } catch (RuntimeException $e) {
            $this->asking = '';
            $this->addError('media', $e->getMessage());

            return;
        }
        $audit->log('media.deleted', $media, ['name' => $media->name, 'folder' => $media->folder]);
        $this->close();
        $this->dispatch('hs-toast', message: 'Deleted.');
    }

    /** Ticked files: only those nothing uses. One that is in use has to be opened first, so its places are seen. */
    public function deleteSelected(MediaLibrary $library, MediaUsage $usage, AuditLogger $audit): void
    {
        $this->authorize(P::ManageMedia->value);
        $used = $usage->counts();
        $deleted = $kept = 0;
        foreach ($this->visible()->whereKey(array_map('intval', $this->selected))->get() as $media) {
            if (isset($used[$media->code])) {
                $kept++;

                continue;
            }
            $library->delete($media);
            $audit->log('media.deleted', $media, ['name' => $media->name, 'folder' => $media->folder]);
            $deleted++;
        }
        $this->reset('selected', 'asking');
        $this->dispatch('hs-toast', message: $deleted.' deleted.'.($kept ? ' '.$kept.' kept, because the shop uses '.($kept === 1 ? 'it' : 'them').'. Open a file to see where.' : ''), error: $deleted === 0);
    }

    public function cleanUp(MediaLibrary $library, AuditLogger $audit): void
    {
        $this->authorize(P::ManageMedia->value);
        $done = $library->cleanUp();
        $audit->log('media.cleaned_up', null, [], $done);
        $this->reset('asking', 'selected');
        $this->resetPage();
        $this->dispatch('hs-toast', message: $done['count'].' unused files deleted, '.MediaFile::size($done['bytes']).' freed.');
    }

    private function find(int $id): MediaFile
    {
        return $this->visible()->findOrFail($id);
    }

    /** @return Builder<MediaFile> */
    private function visible(): Builder
    {
        return MediaFile::query()->visibleTo(auth()->user());
    }

    public function render(MediaLibrary $library, MediaUsage $usage): View
    {
        $search = trim($this->search);
        $query = $this->visible()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like = '%'.addcslashes($search, '%_\\').'%')->orWhere('alt', 'like', $like)))
            ->when($this->folder !== '', fn ($q) => $q->where('folder', $this->folder))
            ->when($this->state === 'used', fn ($q) => $q->where('used_count', '>', 0))
            ->when($this->state === 'unused', fn ($q) => $q->where('used_count', 0))
            ->when($this->state === 'video', fn ($q) => $q->where('kind', 'video'));
        match ($this->sort) {
            'oldest' => $query->oldest()->oldest('id'),
            'largest' => $query->orderByDesc('bytes'),
            'name' => $query->orderBy('name'),
            default => $query->latest()->latest('id'),
        };
        $folders = $this->visible()->toBase()->distinct()->pluck('folder')->mapWithKeys(fn ($f) => [$f => MediaLibrary::FOLDERS[$f] ?? ucfirst((string) $f)])->sort()->all();
        $open = $this->openId ? $this->visible()->with('uploader')->find($this->openId) : null;
        $leftovers = $library->leftovers()->visibleTo(auth()->user());

        return view('livewire.admin.media.index', [
            'files' => $query->paginate(self::PER_PAGE),
            'folders' => ['' => 'All'] + $folders,
            'stats' => $this->visible()->toBase()->selectRaw('COUNT(*) AS files, COALESCE(SUM(bytes), 0) AS bytes, COALESCE(SUM(kind = ?), 0) AS videos, COALESCE(SUM(used_count = 0), 0) AS unused', ['video'])->first(),
            'leftovers' => ['count' => (clone $leftovers)->count(), 'bytes' => (int) $leftovers->sum('bytes')],
            'open' => $open,
            'places' => $open ? $usage->places($open->code) : [],
        ]);
    }
}
