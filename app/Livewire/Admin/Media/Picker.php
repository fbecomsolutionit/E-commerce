<?php

namespace App\Livewire\Admin\Media;

use App\Domain\Access\Permission as P;
use App\Domain\Media\MediaLibrary;
use App\Domain\Media\Models\MediaFile;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Choose from library" button with its pop-up. Put it in a form whose component uses
 * App\Livewire\Concerns\PicksFromLibrary. $field tells that form which photo box was meant.
 */
class Picker extends Component
{
    use WithPagination;

    #[Locked]
    public string $field = '';

    /** How many photos may be chosen. */
    #[Locked]
    public int $max = 1;

    public bool $open = false;

    public string $search = '';

    /** @var list<int|string> */
    public array $chosen = [];

    public function show(MediaLibrary $library): void
    {
        $this->authorize(P::ManageMedia->value);
        $library->sync(everySeconds: 60);
        $this->reset('search', 'chosen');
        $this->resetPage('mediaPage');
        $this->open = true;
    }

    public function updatedSearch(): void
    {
        $this->resetPage('mediaPage');
    }

    public function toggle(int $id): void
    {
        if ($this->max === 1) {
            $this->chosen = [$id];
            $this->choose();

            return;
        }
        $ids = array_map('intval', $this->chosen);
        $this->chosen = in_array($id, $ids, true) ? array_values(array_diff($ids, [$id])) : array_slice([...$ids, $id], 0, $this->max);
    }

    public function choose(): void
    {
        $this->authorize(P::ManageMedia->value);
        if ($this->chosen !== []) {
            $this->dispatch('media-picked', field: $this->field, ids: array_map('intval', $this->chosen));
        }
        $this->open = false;
    }

    public function render(): View
    {
        return view('livewire.admin.media.picker', [
            'allowed' => auth()->user()->can(P::ManageMedia->value),
            'photos' => $this->open ? MediaFile::query()->visibleTo(auth()->user())->where('kind', 'image')
                ->when(trim($this->search) !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))
                ->latest()->latest('id')->paginate(18, pageName: 'mediaPage') : null,
        ]);
    }
}
