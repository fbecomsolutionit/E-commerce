<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Suppliers</h1>
            <p class="help" style="margin:0">Who the shop buys products from. Purchase orders are made per supplier — see “Purchase orders”.</p>
        </div>
        <button type="button" wire:click="create" class="btn btn-primary"><x-admin.lucide name="plus" /> Add supplier</button>
    </div>

    @if (session('status'))<div class="card" style="padding:12px 16px">{{ session('status') }}</div>@endif
    @if ($error)<div class="card" style="padding:12px 16px;color:var(--bad-ink)">{{ $error }}</div>@endif

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <label class="field" style="flex:1 1 260px"><span>Search</span><input class="input" type="text" wire:model.live.debounce.300ms="search" placeholder="Name, contact person or phone"></label>
        <x-admin.select-menu label="Status:" model="active" :value="$active" :options="['' => 'All', '1' => 'Active', '0' => 'Inactive']" />
    </div>

    <section class="card" style="overflow:hidden"><div class="scroll-x">
        <table class="tbl" style="min-width:720px">
            <thead><tr><th scope="col" style="width:22%">Supplier</th><th scope="col" style="width:18%">Contact</th><th scope="col" style="width:16%">Phone</th><th scope="col">Address</th><th scope="col" style="width:10%">Orders</th><th scope="col" style="width:9%">Status</th><th scope="col" style="width:11%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($suppliers as $s)
                    <tr wire:key="s-{{ $s->id }}">
                        <td><b>{{ $s->name }}</b>@if ($s->notes)<div class="help">{{ $s->notes }}</div>@endif</td>
                        <td>{{ $s->contact_person ?: '—' }}@if ($s->email)<div class="help">{{ $s->email }}</div>@endif</td>
                        <td style="white-space:nowrap">{{ $s->phone ?: '—' }}</td>
                        <td>{{ $s->address ?: '—' }}</td>
                        <td class="v">{{ $s->purchase_orders_count }}</td>
                        <td>{{ $s->is_active ? 'Active' : 'Inactive' }}</td>
                        <td style="white-space:nowrap">
                            <button type="button" wire:click="edit({{ $s->id }})" class="icon-btn icon-btn-sm" aria-label="Change"><x-icon name="pencil" class="i i-sm" /></button>
                            <button type="button" wire:click="askDelete({{ $s->id }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Delete"><x-icon name="trash" class="i i-sm" /></button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty"><x-admin.lucide name="store" class="i i-lg" width="22" height="22" /><p>No suppliers yet. Add the people you buy products from.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>
    <x-admin.list-pager :paginator="$suppliers" noun="suppliers" one="supplier" />

    @if ($editing)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="s-title">
            <form wire:submit="save" class="modal">
                <div class="card-h"><span id="s-title">{{ $supplierId ? 'Change supplier' : 'Add supplier' }}</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                    <label class="field"><span>Supplier name</span><input class="input" type="text" wire:model="name" maxlength="120" placeholder="e.g. Dhaka Electronics" autofocus>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Contact person <span class="help">(optional)</span></span><input class="input" type="text" wire:model="contactPerson" maxlength="120">@error('contactPerson')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Phone <span class="help">(optional)</span></span><input class="input" type="tel" wire:model="phone" maxlength="20" placeholder="01XXXXXXXXX">@error('phone')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Email <span class="help">(optional)</span></span><input class="input" type="email" wire:model="email" maxlength="120">@error('email')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field" style="grid-column:1/-1"><span>Address <span class="help">(optional)</span></span><input class="input" type="text" wire:model="address" maxlength="500">@error('address')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field" style="grid-column:1/-1"><span>Notes <span class="help">(optional)</span></span><input class="input" type="text" wire:model="notes" maxlength="1000" placeholder="Payment terms, delivery days…">@error('notes')<span class="err">{{ $message }}</span>@enderror</label>
                    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" wire:model="isActive"> Active — can take new purchase orders</label>
                </div>
                <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save supplier</button></div>
            </form>
        </div>
    @elseif ($deleting)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true">
            <div class="modal"><div class="card-h"><span>Delete supplier?</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
            <div style="padding:20px"><p>Delete this supplier? Suppliers with purchase orders cannot be deleted.</p></div>
            <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="button" wire:click="delete" class="btn btn-primary" style="background:var(--bad-ink)">Delete</button></div></div>
        </div>
    @endif
</div>
