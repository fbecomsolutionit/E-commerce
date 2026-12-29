@php use App\Domain\Media\Models\MediaFile; use App\Http\Controllers\Admin\LandingVideoController as Video; use App\Livewire\Admin\Media\Index as Media; $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)'; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Media library</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($leftovers['count'])
                <button type="button" wire:click="$set('asking', 'cleanup')" class="btn btn-outline"><x-icon name="trash" class="i" /> Delete {{ number_format($leftovers['count']) }} left-over {{ $leftovers['count'] === 1 ? 'file' : 'files' }}</button>
            @endif
        </div>
    </div>

    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px" aria-label="Media numbers">
        <div class="card" style="padding:16px 20px"><p class="sub">Files</p><p class="num">{{ number_format($stats->files) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Space used</p><p class="num">{{ $stats->bytes ? MediaFile::size((int) $stats->bytes) : '0' }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Videos</p><p class="num">{{ number_format($stats->videos) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Not used anywhere</p><p class="num">{{ number_format($stats->unused) }}</p></div>
    </section>

    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px" aria-label="Upload">
        <div>
            <label class="drop" style="position:relative;cursor:pointer;height:100%" x-data="{ over: false }" x-bind:class="over && 'over'" x-on:dragover="over = true" x-on:dragleave="over = false" x-on:drop="over = false">
                <span class="tile t-soft"><x-admin.lucide name="image" /></span>
                <span>Drop photos here or <span class="link">browse</span></span>
                <span class="help" wire:loading.remove wire:target="uploads">JPG, PNG or WebP, up to 20 at a time. Large photos are made smaller for you.</span>
                <span class="help" wire:loading wire:target="uploads">Uploading…</span>
                <input type="file" multiple accept="image/png,image/jpeg,image/webp" wire:model="uploads" style="position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%" aria-label="Add photos">
            </label>
            @foreach ($errors->get('uploads*') as $messages)@foreach ((array) $messages as $message)<p class="err" style="margin-top:6px">{{ str_contains($message, 'must be a file of type') ? __('Please choose a photo (JPG, PNG or WebP).') : $message }}</p>@endforeach @endforeach
        </div>
        <div class="drop" style="position:relative" x-data="hsVideoUpload('videoPath', @js(route('admin.media.video')), @js(csrf_token()), {{ Video::chunkBytes() }}, {{ Video::maxBytes() }})" x-on:dragover.prevent x-on:drop.prevent="send($event.dataTransfer.files[0])">
            <span class="tile t-soft"><x-icon name="video" class="i" /></span>
            <span>Drop a video here or <span class="link">browse</span></span>
            <span class="help" x-show="pct === null && ! err">MP4 or WebM, up to {{ (int) config('fbecomsolutionit.landing_video_max_mb', 50) }} MB.</span>
            <span class="help" x-show="pct !== null" x-cloak x-text="'Uploading… ' + pct + '%'"></span>
            <span class="err" x-show="err" x-cloak x-text="err"></span>
            <input type="file" accept="video/mp4,video/webm" x-on:change="send($event.target.files[0]); $event.target.value = ''" style="position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%" aria-label="Add a video">
        </div>
    </section>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 280px;max-width:420px"><label for="m-s" style="{{ $sr }}">Search files</label><input id="m-s" class="input" type="search" placeholder="Search by name or description" wire:model.live.debounce.300ms="search"><x-admin.lucide name="search" /></div>
        <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
            <x-admin.select-menu label="From:" model="folder" :value="$folder" :options="$folders" />
            <x-admin.select-menu label="Show:" model="state" :value="$state" :options="Media::STATES" />
            <x-admin.select-menu label="Sort by:" model="sort" :value="$sort" :options="Media::SORTS" />
        </span>
    </div>

    @if ($selected)
        <div class="bar-sel">
            <strong>{{ count($selected) }} selected</strong>
            <button type="button" wire:click="$set('asking', 'selected')" class="btn btn-danger btn-sm"><x-icon name="trash" class="i" /> Delete</button>
            <button type="button" wire:click="$set('selected', [])" class="btn btn-ghost btn-sm">Clear</button>
        </div>
    @endif

    @if ($files->total() === 0)
        <section class="card"><div class="empty"><x-admin.lucide name="image" class="i i-lg" width="22" height="22" /><p>{{ $search !== '' || $folder !== '' || $state !== '' ? 'Nothing matches. Try another search or filter.' : 'No photos yet. Drop the first one above.' }}</p></div></section>
    @else
        <div>
            <label style="display:inline-flex;gap:8px;align-items:center;margin-bottom:12px;cursor:pointer" class="sub"><input type="checkbox" class="cb" @checked($files->count() && count($selected) === $files->count()) x-on:change="$wire.set('selected', $event.target.checked ? @js($files->pluck('id')->all()) : [])"> Select this page</label>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:16px">
                @foreach ($files as $m)
                    <div class="card" wire:key="m-{{ $m->id }}-{{ $m->code }}" style="overflow:hidden;position:relative">
                        <button type="button" wire:click="open({{ $m->id }})" style="display:block;width:100%;text-align:left;padding:0" aria-label="Open {{ $m->name }}">
                            <span style="display:grid;place-items:center;aspect-ratio:1;background:var(--surface-2);overflow:hidden">
                                @if ($m->isVideo())
                                    <video src="{{ $m->url() }}#t=0.5" preload="metadata" muted style="width:100%;height:100%;object-fit:cover;background:#000"></video>
                                @else
                                    <img src="{{ $m->thumbUrl() }}" alt="{{ $m->alt ?: $m->name }}" loading="lazy" style="width:100%;height:100%;object-fit:contain">
                                @endif
                            </span>
                            <span style="display:block;padding:10px 12px">
                                <span class="v" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="{{ $m->name }}">{{ $m->name }}</span>
                                <span class="k">{{ $m->isVideo() ? 'Video' : ($m->width ? $m->width.' × '.$m->height : 'Photo') }} · {{ MediaFile::size($m->bytes) }}</span>
                            </span>
                        </button>
                        <label style="position:absolute;top:0;left:0;padding:10px;cursor:pointer"><input type="checkbox" class="cb" value="{{ $m->id }}" wire:model.live="selected" aria-label="Select {{ $m->name }}"></label>
                        @if (! $m->used_count)<span class="chip c-draft no-dot" style="position:absolute;top:8px;right:8px">Not used</span>@endif
                    </div>
                @endforeach
            </div>
        </div>
        <x-admin.list-pager :paginator="$files" noun="files" one="file" />
    @endif

    {{-- Details of one file --}}
    @if ($open)
        @php $blocked = collect($places)->firstWhere('removable', false); @endphp
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.close()" role="dialog" aria-modal="true" aria-labelledby="m-title" wire:key="m-open-{{ $open->id }}">
            <div class="modal" style="max-width:900px">
                <div class="card-h"><span id="m-title" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $open->name }}</span>
                    <button type="button" wire:click="close" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:flex;flex-wrap:wrap;gap:20px">
                    <div style="flex:1 1 320px;min-width:0;display:flex;flex-direction:column;gap:12px">
                        <div style="display:grid;place-items:center;border-radius:8px;background:var(--surface-2);border:1px solid var(--line);overflow:hidden;min-height:200px">
                            @if ($open->isVideo())
                                <video src="{{ $open->url() }}" controls preload="metadata" style="max-width:100%;max-height:420px"></video>
                            @else
                                <img src="{{ $open->url() }}" alt="{{ $open->alt ?: $open->name }}" style="max-width:100%;max-height:420px;object-fit:contain">
                            @endif
                        </div>
                        @error('media')<p class="err" role="alert">{{ $message }}</p>@enderror
                        @error('replacement')<p class="err" role="alert">{{ $message }}</p>@enderror
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            @unless ($open->isVideo())
                                <label class="btn btn-outline btn-sm" style="position:relative;cursor:pointer;overflow:hidden"><x-icon name="arrow-path" class="i" /> <span wire:loading.remove wire:target="replacement">Replace</span><span wire:loading wire:target="replacement">Replacing…</span>
                                    <input type="file" accept="image/png,image/jpeg,image/webp" wire:model="replacement" style="position:absolute;inset:0;opacity:0;cursor:pointer" aria-label="Replace this photo"></label>
                                <button type="button" wire:click="rotate" wire:loading.attr="disabled" class="btn btn-ghost btn-sm">Turn right</button>
                                @if (! isset($open->files['file']) && $open->width !== $open->height)<button type="button" wire:click="square" wire:loading.attr="disabled" class="btn btn-ghost btn-sm">Cut to square</button>@endif
                            @endunless
                            <button type="button" wire:click="download" class="btn btn-ghost btn-sm"><x-admin.lucide name="download" /> Download</button>
                        </div>
                        @unless ($open->isVideo())<p class="help">Replace changes the photo everywhere it is used.</p>@endunless
                    </div>
                    <div style="flex:1 1 300px;min-width:0;display:flex;flex-direction:column;gap:16px">
                        <form wire:submit="save" style="display:flex;flex-direction:column;gap:12px">
                            <label class="field"><span>Name</span><input class="input" type="text" wire:model="name" maxlength="200">@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                            @unless ($open->isVideo())<label class="field"><span>Description (alt text)</span><input class="input" type="text" wire:model="alt" maxlength="200" placeholder="What the photo shows"><span class="help">Google and screen readers read this.</span>@error('alt')<span class="err">{{ $message }}</span>@enderror</label>@endunless
                            <div><button type="submit" class="btn btn-primary btn-sm">Save</button></div>
                        </form>
                        <div class="field"><span>Link</span>
                            <div style="display:flex;gap:8px"><input class="input" type="text" readonly value="{{ $open->url() }}" aria-label="Link to the file" x-on:focus="$el.select()"><button type="button" class="btn btn-outline" x-on:click="hsCopy(@js($open->url()), $el)">Copy</button></div></div>
                        <div><p class="v" style="margin-bottom:6px">Used in</p>
                            @forelse (array_slice($places, 0, 12) as $place)
                                <p class="sub" style="padding:3px 0">@if ($place['url'])<a href="{{ $place['url'] }}" wire:navigate class="link">{{ $place['label'] }}</a>@else{{ $place['label'] }}@endif</p>
                            @empty
                                <p class="sub">Nowhere yet.</p>
                            @endforelse
                            @if (count($places) > 12)<p class="sub">and {{ count($places) - 12 }} more</p>@endif
                        </div>
                        <p class="k">{{ $open->width ? $open->width.' × '.$open->height.' px · ' : '' }}{{ MediaFile::size($open->bytes) }} in {{ count($open->files) }} {{ count($open->files) === 1 ? 'file' : 'sizes' }} · added {{ $open->created_at?->format('j M Y') }}{{ $open->uploader ? ' by '.$open->uploader->name : '' }}</p>
                        <div style="border-top:1px solid var(--line);padding-top:16px">
                            @if ($blocked)
                                <p class="help">To delete it, first choose another photo in “{{ $blocked['label'] }}”.</p>
                            @elseif ($asking === 'one')
                                <p class="v" style="margin-bottom:10px">{{ $places ? 'Delete it and take it out of '.count($places).' '.(count($places) === 1 ? 'place' : 'places').'?' : 'Delete this file?' }} This cannot be undone.</p>
                                <div style="display:flex;gap:8px"><button type="button" wire:click="delete" wire:loading.attr="disabled" class="btn btn-danger-solid btn-sm">Yes, delete</button><button type="button" wire:click="$set('asking', '')" class="btn btn-ghost btn-sm">Keep it</button></div>
                            @else
                                <button type="button" wire:click="$set('asking', 'one')" class="btn btn-danger btn-sm"><x-icon name="trash" class="i" /> Delete</button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @elseif (in_array($asking, ['selected', 'cleanup'], true))
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.set('asking', '')" role="dialog" aria-modal="true" aria-labelledby="m-ask">
            <div class="modal">
                <div class="card-h" id="m-ask">{{ $asking === 'cleanup' ? 'Delete left-over files?' : 'Delete '.count($selected).' '.(count($selected) === 1 ? 'file' : 'files').'?' }}</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <p>@if ($asking === 'cleanup'){{ number_format($leftovers['count']) }} {{ $leftovers['count'] === 1 ? 'file' : 'files' }} ({{ MediaFile::size($leftovers['bytes']) }}) that nothing in the shop uses any more. Your library uploads are kept. @else Files the shop still uses are kept. @endif This cannot be undone.</p>
                    <div style="display:flex;justify-content:flex-end;gap:12px">
                        <button type="button" wire:click="$set('asking', '')" class="btn btn-ghost">Cancel</button>
                        <button type="button" wire:click="{{ $asking === 'cleanup' ? 'cleanUp' : 'deleteSelected' }}" wire:loading.attr="disabled" class="btn btn-danger-solid">Delete</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
