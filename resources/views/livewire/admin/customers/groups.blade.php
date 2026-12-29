<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Customer groups</h1></div>
        <button type="button" wire:click="create" class="btn btn-primary"><x-admin.lucide name="plus" /> New group</button>
    </div>

    <p class="help" style="max-width:720px">Sort customers your own way — VIP, Wholesale, Dhaka regulars — and send a group a promo SMS. The old filters (repeat buyers, high return rate…) still work as before. An auto-rule only <strong>adds</strong> matching customers; taking someone out by hand is always respected until the rule runs again.</p>

    <section class="card" style="overflow:hidden"><div class="scroll-x">
        <table class="tbl" style="min-width:760px">
            <thead><tr><th scope="col" style="width:26%">Group</th><th scope="col">Auto-rule</th><th scope="col" style="width:12%">Members</th><th scope="col" style="width:10%">Status</th><th scope="col" style="width:22%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($groups as $g)
                    <tr wire:key="g-{{ $g->id }}">
                        <td><span class="chip" style="border-color:{{ $g->color }};color:{{ $g->color }}">{{ $g->name }}</span>@if ($g->description)<div class="k" style="margin-top:4px">{{ $g->description }}</div>@endif</td>
                        <td>{{ $g->ruleLabel() }}@if ($g->hasAutoRule() && in_array($g->rule_type, ['delivered_min', 'spent_min'], true)) ({{ $g->rule_type === 'spent_min' ? '৳'.number_format($g->rule_value) : $g->rule_value.'+' }})@endif</td>
                        <td>{{ $g->members_count }}</td>
                        <td>{{ $g->is_active ? 'Active' : 'Off' }}</td>
                        <td style="white-space:nowrap">
                            <a href="{{ route('admin.customers.index', ['group' => $g->id]) }}" wire:navigate class="btn btn-ghost btn-sm">View members</a>
                            @if ($g->hasAutoRule())<button type="button" wire:click="refreshMembers({{ $g->id }})" class="btn btn-ghost btn-sm">Refresh</button>@endif
                            <button type="button" wire:click="edit({{ $g->id }})" class="icon-btn icon-btn-sm" aria-label="Change"><x-icon name="pencil" class="i i-sm" /></button>
                            <button type="button" wire:click="askDelete({{ $g->id }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Delete"><x-icon name="trash" class="i i-sm" /></button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-admin.lucide name="users" class="i i-lg" width="22" height="22" /><p>No groups yet. Make one — for example VIP for customers with 2+ delivered orders — then send them a promo SMS from Marketing → SMS campaigns.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>

    @if ($editing)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="g-title">
            <form wire:submit="save" class="modal">
                <div class="card-h"><span id="g-title">{{ $groupId ? 'Change group' : 'New group' }}</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                    <label class="field"><span>Name</span><input class="input" type="text" wire:model="name" maxlength="80" placeholder="VIP" autofocus>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Colour</span><span style="display:flex;gap:8px;flex-wrap:wrap">@foreach ($colors as $c)<label style="cursor:pointer"><input type="radio" class="cb" wire:model="color" value="{{ $c }}" style="display:none"><span class="chip" style="border-color:{{ $c }};color:{{ $c }};{{ $color === $c ? 'background:'.$c.'22' : '' }}">●</span></label>@endforeach</span>@error('color')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field" style="grid-column:1/-1"><span>Description <span class="help">(optional)</span></span><input class="input" type="text" wire:model="description" maxlength="255" placeholder="Our best customers"></label>
                    <label class="field"><span>Auto-rule</span><select class="input" wire:model="ruleType">@foreach ($rules as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('ruleType')<span class="err">{{ $message }}</span>@enderror</label>
                    @if (in_array($ruleType, ['delivered_min', 'spent_min'], true))
                        <label class="field"><span>{{ $ruleType === 'spent_min' ? 'Spent at least (৳)' : 'Delivered orders (at least)' }}</span><input class="input" type="number" min="1" wire:model="ruleValue" placeholder="{{ $ruleType === 'spent_min' ? '5000' : '2' }}">@error('ruleValue')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" class="cb" wire:model="isActive"> Active</label>
                </div>
                <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save group</button></div>
            </form>
        </div>
    @elseif ($asked)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="g-del">
            <div class="modal"><div class="card-h" id="g-del">Delete this group?</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px"><p>“{{ $asked->name }}” ({{ $asked->members_count }} member(s)). Customers stay — only the group goes. Past SMS campaigns keep the group name.</p>
                    <div style="display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="button" wire:click="delete" class="btn btn-danger-solid">Delete</button></div></div></div>
        </div>
    @endif
</div>
