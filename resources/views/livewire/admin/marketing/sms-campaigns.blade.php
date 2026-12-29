<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">SMS campaigns</h1></div>
        <button type="button" wire:click="create" class="btn btn-primary"><x-admin.lucide name="plus" /> New campaign</button>
    </div>

    <p class="help" style="max-width:720px">Send one promo text to a whole customer group. Sending respects the same limits as a hand-typed SMS — at most 3 messages a day to one number, 30 an hour per staff member — so a big group sends in batches instead of all at once. Blocked customers and numbers without a valid mobile never get a message. Needs SMS credit (Bulk SMS BD, Settings → SMS).</p>

    @if ($creating)
        <section class="card"><div class="card-h">New campaign</div>
            <form wire:submit="save" style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
                    <label class="field"><span>Campaign name</span><input class="input" type="text" wire:model="name" maxlength="120" placeholder="Eid offer — VIP" autofocus>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Customer group</span><select class="input" wire:model="groupId"><option value="">Choose a group…</option>@foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }} ({{ $g->members_count }} members)</option>@endforeach</select>@error('groupId')<span class="err">{{ $message }}</span>@enderror</label>
                </div>
                <label class="field"><span>Message (max {{ $maxLength }} characters)</span><textarea rows="3" wire:model.live="body" class="input" maxlength="{{ $maxLength }}" placeholder="Eid offer! 10% off for our VIP customers this week. Order now: …"></textarea><span class="help">{{ mb_strlen($body) }} / {{ $maxLength }} characters</span>@error('body')<span class="err">{{ $message }}</span>@enderror</label>
                <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" class="cb" wire:model.live="schedule"> Send later (schedule)</label>
                @if ($schedule)
                    <label class="field" style="max-width:280px"><span>Send at</span><input class="input" type="datetime-local" wire:model="sendAt" min="{{ now()->format('Y-m-d\TH:i') }}">@error('sendAt')<span class="err">{{ $message }}</span>@enderror</label>
                @endif
                <div style="display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $schedule ? 'Schedule campaign' : 'Send now' }}</button></div>
            </form>
        </section>
    @endif

    <section class="card" style="overflow:hidden"><div class="scroll-x">
        <table class="tbl" style="min-width:760px">
            <thead><tr><th scope="col" style="width:26%">Campaign</th><th scope="col">Group</th><th scope="col" style="width:12%">Status</th><th scope="col" style="width:22%">Sent / skipped / failed</th><th scope="col" style="width:14%">When</th><th scope="col" style="width:8%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($campaigns as $c)
                    <tr wire:key="sc-{{ $c->id }}">
                        <td><div class="v">{{ $c->name }}</div><div class="k" title="{{ $c->body }}">{{ \Illuminate\Support\Str::limit($c->body, 60) }}</div></td>
                        <td>{{ $c->group_name }}</td>
                        <td><span class="chip">{{ $c->statusLabel() }}</span>@if ($c->status === 'scheduled' && $c->scheduled_at)<div class="k" style="margin-top:4px">{{ $c->scheduled_at->format('j M, h:i A') }}</div>@endif</td>
                        <td>{{ $c->sent_count }} / {{ $c->skipped_count }} / {{ $c->failed_count }} <span class="k">of {{ $c->total_recipients }}</span></td>
                        <td style="white-space:nowrap">{{ $c->created_at->format('j M Y, h:i A') }}</td>
                        <td style="white-space:nowrap">
                            <button type="button" wire:click="view({{ $c->id }})" class="btn btn-ghost btn-sm">Details</button>
                            @if (in_array($c->status, ['scheduled', 'sending'], true))<button type="button" wire:click="cancelCampaign({{ $c->id }})" class="btn btn-ghost btn-sm" style="color:var(--bad-ink)">Cancel</button>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><x-admin.lucide name="megaphone" class="i i-lg" width="22" height="22" /><p>No campaigns yet. Pick a customer group and write one message — for example an Eid offer to your VIP group.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>
    <x-admin.list-pager :paginator="$campaigns" noun="campaigns" one="campaign" />

    @if ($viewed)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="sc-title">
            <div class="modal" style="max-width:720px">
                <div class="card-h"><span id="sc-title">{{ $viewed->name }} — {{ $viewed->statusLabel() }}</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <p class="k">To: {{ $viewed->group_name }} · {{ $viewed->sent_count }} sent, {{ $viewed->skipped_count }} skipped, {{ $viewed->failed_count }} failed of {{ $viewed->total_recipients }}.</p>
                    <p style="white-space:pre-wrap">{{ $viewed->body }}</p>
                    <div class="scroll-x" style="max-height:320px;overflow-y:auto"><table class="tbl" style="min-width:480px">
                        <thead><tr><th scope="col">Phone</th><th scope="col">Status</th><th scope="col">Note</th></tr></thead>
                        <tbody>
                            @forelse ($viewed->recipients as $r)
                                <tr><td>{{ $r->phone }}</td><td><span class="chip">{{ ucfirst($r->status) }}</span></td><td>{{ $r->skip_reason ?: '—' }}</td></tr>
                            @empty
                                <tr><td colspan="3"><p class="k">No recipients yet.</p></td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                    <p class="help">“Skipped — daily limit” means that number already got 3 messages today; it is tried again only in a new campaign tomorrow. “Sending” campaigns keep going in the background, 30 messages an hour at most.</p>
                </div>
            </div>
        </div>
    @endif
</div>
