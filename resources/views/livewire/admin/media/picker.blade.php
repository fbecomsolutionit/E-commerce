<div>
    @if ($allowed)
        <button type="button" wire:click="show" class="btn btn-outline btn-sm"><x-admin.lucide name="image" class="i i-sm" width="16" height="16" /> Choose from library</button>
    @endif
    @if ($open)
        <div class="modal-bg" x-data x-on:keydown.escape.window.stop="$wire.set('open', false)" role="dialog" aria-modal="true" aria-label="Choose from library" style="z-index:70">
            <div class="modal modal-lg">
                <div class="card-h">Choose from library
                    <button type="button" wire:click="$set('open', false)" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button>
                </div>
                <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
                    <div class="search"><input class="input" type="search" placeholder="Search photos" aria-label="Search photos" wire:model.live.debounce.300ms="search" x-on:keydown.enter.prevent><x-admin.lucide name="search" /></div>
                    @if ($photos->isEmpty())
                        <div class="empty"><x-admin.lucide name="image" class="i i-lg" /><p>{{ $search !== '' ? 'No photo matches.' : 'No photos yet. Upload some in Media library.' }}</p></div>
                    @else
                        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:12px">
                            @foreach ($photos as $m)
                                @php $on = in_array($m->id, array_map('intval', $chosen), true); @endphp
                                <button type="button" wire:key="pick-{{ $m->id }}" wire:click="toggle({{ $m->id }})" aria-pressed="{{ $on ? 'true' : 'false' }}" title="{{ $m->name }}"
                                    style="position:relative;padding:0;border-radius:8px;overflow:hidden;aspect-ratio:1;background:var(--surface-2);border:2px solid {{ $on ? 'var(--brand)' : 'var(--line)' }}">
                                    <img src="{{ $m->thumbUrl() }}" alt="{{ $m->name }}" loading="lazy" style="width:100%;height:100%;object-fit:cover">
                                    @if ($on)<span class="tile t-brand" style="position:absolute;top:4px;right:4px;width:24px;height:24px;border-radius:50%"><x-admin.lucide name="check" class="i i-sm" width="14" height="14" /></span>@endif
                                </button>
                            @endforeach
                        </div>
                        <x-admin.list-pager :paginator="$photos" noun="photos" one="photo" />
                    @endif
                </div>
                @if ($max > 1)
                    <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px">
                        <button type="button" wire:click="$set('open', false)" class="btn btn-ghost">Cancel</button>
                        <button type="button" wire:click="choose" class="btn btn-primary" @disabled(! $chosen) wire:loading.attr="disabled">Add {{ count($chosen) ?: '' }} {{ count($chosen) === 1 ? 'photo' : 'photos' }}</button>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
