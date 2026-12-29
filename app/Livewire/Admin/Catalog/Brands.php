<?php

namespace App\Livewire\Admin\Catalog;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Support\Slugger;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Brands (B2b): the managed brand list. Products link to a brand through
 * `brand_id` (admin product form); the old free-text `products.brand`
 * stays as a legacy fallback and is never touched here.
 */
#[Layout('layouts::admin')]
#[Title('Brands')]
class Brands extends Component
{
    use WithPagination;

    public const SORTS = ['default' => 'Default', 'name' => 'Name A–Z', 'products' => 'Most products', 'newest' => 'Newest'];

    /** Brands shown on one page. */
    public const PER_PAGE = 24;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'default')]
    public string $sort = 'default';

    public bool $editing = false;

    #[Locked]
    public ?int $brandId = null;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public int $position = 0;

    public bool $isActive = true;

    public function mount(): void
    {
        $this->authorize(P::ManageProducts->value);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize(P::ManageProducts->value);
        $this->resetForm();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageProducts->value);
        $b = Brand::query()->findOrFail($id);
        $this->resetForm();
        $this->brandId = $b->id;
        $this->name = $b->name;
        $this->slug = $b->slug;
        $this->description = (string) $b->description;
        $this->position = $b->position;
        $this->isActive = $b->is_active;
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageProducts->value);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'string', 'max:500'],
            'position' => ['integer', 'min:0', 'max:100000'],
            'isActive' => ['boolean'],
        ], ['slug.regex' => 'Use only lowercase English letters, numbers and dashes.']);

        $brand = $this->brandId ? Brand::query()->findOrFail($this->brandId) : new Brand;
        $old = $brand->exists ? $brand->only(['name', 'slug', 'is_active']) : [];

        $brand->fill([
            'name' => trim($data['name']),
            'slug' => Slugger::unique(Brand::class, $data['slug'] ?: $data['name'], $brand->id),
            'description' => $data['description'] ?: null,
            'position' => $data['position'],
            'is_active' => $data['isActive'],
        ]);
        $brand->save();
        $audit->log($old ? 'brand.updated' : 'brand.created', $brand, $old, $brand->only(['name', 'slug', 'is_active']));

        $this->resetForm();
        $this->dispatch('hs-toast', message: 'Brand saved.');
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageProducts->value);
        $brand = Brand::query()->withCount('products')->findOrFail($id);

        if ($brand->products_count > 0) {
            $this->addError('general', "“{$brand->name}” still has {$brand->products_count} product(s). Move them to another brand first, or hide the brand instead.");

            return;
        }

        $audit->log('brand.deleted', $brand, $brand->only(['name', 'slug']));
        $brand->delete();
        if ($this->brandId === $id) {
            $this->resetForm();
        }
        $this->dispatch('hs-toast', message: "“{$brand->name}” deleted.");
    }

    /** Download every brand with its product count as a CSV file. */
    public function export(AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ManageProducts->value);
        $this->authorize(P::ExportProducts->value);
        $audit->log('brands.exported');

        $query = Brand::query()->withCount('products');

        return CsvDownload::make('brands', ['Name', 'Link', 'Products', 'Visible', 'Sort order'],
            $query, fn (Brand $b) => [
                $b->name, '/shop?brand[]='.$b->slug, $b->products_count, $b->is_active, $b->position,
            ]);
    }

    private function resetForm(): void
    {
        $this->reset(['editing', 'brandId', 'name', 'slug', 'description', 'position', 'isActive']);
        $this->resetValidation();
    }

    public function render(): View
    {
        if (! array_key_exists($this->sort, self::SORTS)) {
            $this->sort = 'default';
        }
        $term = trim($this->search);
        $brands = Brand::query()->withCount('products')
            ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('slug', 'like', '%'.$term.'%'))
            ->when($this->sort === 'name', fn ($q) => $q->orderBy('name'))
            ->when($this->sort === 'products', fn ($q) => $q->orderByDesc('products_count'))
            ->when($this->sort === 'newest', fn ($q) => $q->latest('id'))
            ->when($this->sort === 'default', fn ($q) => $q->ordered())
            ->paginate(self::PER_PAGE);

        return view('livewire.admin.catalog.brands', [
            'brands' => $brands,
            'canExport' => auth()->user()->can(P::ExportProducts->value),
        ]);
    }
}
