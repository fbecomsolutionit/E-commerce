@php use App\Livewire\Admin\Catalog\Brands as BrandsIndex; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Brands</h1><p class="help">Brands shoppers can filter by in the shop. Products keep their old free-text brand when no brand is picked.</p></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($canExport)
                <button type="button" wire:click="export" class="btn btn-outline"><x-icon name="download" class="i i-sm" /> Export list</button>
            @endif
            <button type="button" wire:click="create" class="btn btn-primary"><x-icon name="plus" class="i i-sm" /> Add brand</button>
        </div>
    </div>

    @if (! $editing)
        @error('general')<div class="banner-note bad" role="alert">{{ $message }}</div>@enderror
    @endif

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 280px;max-width:420px"><label for="b-s" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Search brands</label><input id="b-s" class="input" type="search" placeholder="Search brands" wire:model.live.debounce.300ms="search"><x-icon name="search" class="i i-sm" /></div>
        <span style="margin-left:auto;display:flex;gap:12px"><x-admin.select-menu label="Sort by:" model="sort" :value="$sort" :options="BrandsIndex::SORTS" /></span>
    </div>

    @if ($brands->isEmpty())
        <div class="card empty">
            <x-icon name="tag" class="i-lg" />
            <p class="v">{{ $search !== '' ? 'No brand matches your search.' : 'No brands yet.' }}</p>
            @if ($search === '')<button type="button" wire:click="create" class="btn btn-primary btn-sm" style="margin-top:8px"><x-icon name="plus" class="i i-sm" /> Add your first brand</button>@endif
        </div>
    @else
        <div class="scroll-x" style="border:1px solid var(--line);border-radius:8px">
            <table class="tbl">
                <thead><tr><th>Brand</th><th>Link</th><th>Products</th><th>Visible</th><th>Sort order</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($brands as $b)
                        <tr wire:key="brand-{{ $b->id }}">
                            <td class="v">{{ $b->name }}</td>
                            <td class="k">/shop?brand[]={{ $b->slug }}</td>
                            <td>{{ $b->products_count }}</td>
                            <td>@if ($b->is_active)<span class="chip c-active">Yes</span>@else<span class="chip c-draft">Hidden</span>@endif</td>
                            <td>{{ $b->position }}</td>
                            <td style="white-space:nowrap">
                                <button type="button" wire:click="edit({{ $b->id }})" class="btn btn-outline btn-sm">Edit</button>
                                <button type="button" wire:click="delete({{ $b->id }})" wire:confirm="Delete “{{ $b->name }}”?" class="btn btn-outline btn-sm" style="color:var(--bad-ink)">Delete</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-admin.list-pager :paginator="$brands" noun="brands" one="brand" />
    @endif

    @if ($editing)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="brand-modal-title" wire:keydown.escape="cancel">
            <form wire:submit="save" class="card" style="width:100%;max-width:480px;box-shadow:0 24px 60px rgba(0,0,0,.4)">
                <div class="card-h" style="font-size:18px"><span id="brand-modal-title">{{ $brandId ? 'Edit brand' : 'Add brand' }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel"><x-icon name="x" class="i i-sm" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    @error('general')<div class="banner-note bad" role="alert">{{ $message }}</div>@enderror
                    <label class="field"><span>Brand name</span><input type="text" wire:model="name" class="input" placeholder="e.g. Aarong" maxlength="120" @error('name') aria-invalid="true" @enderror>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Link (optional — filled in from the name)</span><input type="text" wire:model="slug" class="input" placeholder="e.g. aarong" maxlength="140" @error('slug') aria-invalid="true" @enderror>@error('slug')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Description</span><textarea wire:model="description" class="input" rows="3" maxlength="500"></textarea>@error('description')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Sort order</span><input type="number" min="0" wire:model="position" class="input" style="width:120px">@error('position')<span class="err">{{ $message }}</span>@enderror</label>
                    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" wire:model="isActive" class="cb"> Show in the shop</label>
                    <div style="display:flex;gap:12px;justify-content:flex-end">
                        <button type="button" wire:click="cancel" class="btn btn-outline">Cancel</button>
                        <button type="submit" class="btn btn-primary">{{ $brandId ? 'Save changes' : 'Add brand' }}</button>
                    </div>
                </div>
            </form>
        </div>
    @endif
</div>
