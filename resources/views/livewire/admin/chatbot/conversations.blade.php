<div class="page-wrap">
    <div class="page-head">
        <div>
            <h1>{{ __('Chatbot chats') }}</h1>
            <p class="page-sub">{{ __('Text and voice chats with customers — and the orders they produced. Threads that need a human sit at the top.') }}</p>
        </div>
        <a href="{{ route('admin.chatbot.knowledge') }}" wire:navigate class="btn btn-ghost">{{ __('Knowledge') }}</a>
    </div>

    <div class="card p-4 flex flex-wrap gap-3 items-center">
        <select wire:model.live="channel" class="hs-input w-auto" aria-label="{{ __('Channel') }}">
            <option value="all">{{ __('All channels') }}</option>
            @foreach ($channels as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
        <input type="search" wire:model.live.debounce.400ms="q" class="hs-input flex-1 min-w-52" placeholder="{{ __('Search by phone or name…') }}" aria-label="{{ __('Search') }}">
    </div>

    <div class="grid gap-4 mt-4 lg:grid-cols-2">
        <div class="card">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-stone-500 border-b">
                        <th class="py-2 px-3">{{ __('When') }}</th>
                        <th class="py-2 px-3">{{ __('Customer') }}</th>
                        <th class="py-2 px-3">{{ __('Channel') }}</th>
                        <th class="py-2 px-3">{{ __('Messages') }}</th>
                        <th class="py-2 px-3">{{ __('Order') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($conversations as $c)
                        <tr wire:key="chat-{{ $c->id }}" wire:click="select({{ $c->id }})" class="border-b last:border-0 cursor-pointer hover:bg-stone-50 {{ $selectedId === $c->id ? 'bg-brand-50' : '' }}">
                            <td class="py-2 px-3 whitespace-nowrap">{{ $c->created_at->format('d M, H:i') }}</td>
                            <td class="py-2 px-3">
                                {{ $this->displayName($c) }}
                                @if ($c->needs_human)
                                    <span class="chip c-red" style="margin-left:4px">মানুষ চাইছে</span>
                                @endif
                                @if ($this->displayPhone($c) !== '' && $this->displayName($c) !== $this->displayPhone($c))
                                    <br><span class="text-stone-500 text-xs">{{ $this->displayPhone($c) }}</span>
                                @endif
                            </td>
                            <td class="py-2 px-3"><span class="chip {{ $c->channel === 'voice' ? 'c-emerald' : 'c-blue' }}">{{ $this->channelLabel($c->channel) }}</span></td>
                            <td class="py-2 px-3">{{ $c->messages_count }}</td>
                            <td class="py-2 px-3">
                                @if ($c->order_id)
                                    <span class="chip c-green">{{ __('Order') }}</span>
                                @else
                                    <span class="text-stone-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 px-3 text-center text-stone-500">{{ __('No chats yet. When a customer talks to the chatbot, their chat shows up here.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-3">{{ $conversations->links() }}</div>
        </div>

        <div class="card p-4">
            @if ($selected)
                <div class="flex flex-wrap items-center gap-2 justify-between">
                    <h2 class="font-semibold">{{ $this->displayName($selected) }}</h2>
                    <span class="chip {{ $selected->channel === 'voice' ? 'c-emerald' : 'c-blue' }}">{{ $this->channelLabel($selected->channel) }} · {{ $selected->created_at->format('d M Y, H:i') }}</span>
                </div>
                @if ($this->displayPhone($selected) !== '')
                    <p class="mt-2 text-sm">{{ __('Phone') }}: <span class="font-semibold">{{ $this->displayPhone($selected) }}</span>@if (! $canSeePhone) <span class="text-stone-500">({{ __('Hidden — you do not have the view-phone permission.') }})</span>@endif</p>
                @endif
                @if ($selected->needs_human)
                    <p class="mt-2 text-sm rounded-lg px-3 py-2" style="background:#fef2f2;color:#991b1b">কাস্টমার মানুষের সাথে কথা বলতে চেয়েছে — AI এই চ্যাটে উত্তর দিচ্ছে না।</p>
                @elseif ($selected->ai_paused)
                    <p class="mt-2 text-sm rounded-lg px-3 py-2" style="background:#fefce8;color:#854d0e">এই চ্যাটে AI বন্ধ আছে (কর্মী উত্তর দিয়েছে)। আবার চালু করতে নিচের বোতাম চাপুন।</p>
                @endif
                @if ($selected->order)
                    <p class="mt-2 text-sm">{{ __('Order') }}: <a href="{{ route('admin.orders.show', $selected->order) }}" wire:navigate class="text-brand-700 font-semibold">#{{ $selected->order->order_number }}</a></p>
                @endif
                <div class="mt-4 space-y-3 max-h-[60vh] overflow-y-auto">
                    @forelse ($selected->messages as $m)
                        <div class="flex {{ $m->role === 'user' ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[90%] rounded-2xl px-3 py-2 text-sm leading-relaxed whitespace-pre-line {{ $m->role === 'user' ? 'bg-brand-600 text-white' : 'bg-stone-100 text-stone-800' }}">@if ($m->role === 'assistant' && ($m->source ?? 'ai') === 'manual')<span style="display:block;font-size:11px;opacity:.7">কর্মীর উত্তর</span>@endif{{ $m->content }}</div>
                        </div>
                        @if (! empty($m->products))
                            <div class="flex flex-wrap gap-2">
                                @foreach ($m->products as $p)
                                    <a href="{{ $p['url'] }}" target="_blank" rel="noopener" class="rounded-full border border-brand-200 bg-brand-50 px-3 py-1 text-xs font-medium text-brand-700">{{ $p['name'] }} · {{ $p['price'] }}</a>
                                @endforeach
                            </div>
                        @endif
                    @empty
                        <p class="text-sm text-stone-500">{{ __('No messages in this chat.') }}</p>
                    @endforelse
                </div>
                @if ($messageTotal > $selected->messages->count())
                    <button type="button" wire:click="loadMoreMessages" class="btn btn-ghost mt-3">{{ __('Load older messages') }} ({{ $selected->messages->count() }} / {{ $messageTotal }})</button>
                @endif
                @if (in_array($selected->channel, ['facebook', 'messenger', 'whatsapp'], true))
                    <form wire:submit="reply" class="mt-4 flex flex-col gap-2">
                        <textarea wire:model="replyText" rows="2" class="hs-input" placeholder="কাস্টমারকে নিজে উত্তর লিখুন… (পাঠালে এই চ্যাটে AI বন্ধ হয়ে যাবে)"></textarea>
                        @error('replyText')<p style="color:#b91c1c;margin:0">{{ $message }}</p>@enderror
                        <div class="flex gap-2 flex-wrap">
                            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="reply">পাঠান</button>
                            @if ($selected->ai_paused)
                                <button type="button" wire:click="resumeAi" class="btn btn-outline">AI আবার চালু করুন</button>
                            @endif
                        </div>
                    </form>
                @endif
            @else
                <p class="text-sm text-stone-500">{{ __('Select a chat on the left to read it.') }}</p>
            @endif
        </div>
    </div>
</div>
