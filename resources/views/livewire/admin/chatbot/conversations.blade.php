<div class="page-wrap">
    <div class="page-head">
        <div>
            <h1>{{ __('Chatbot chats') }}</h1>
            <p class="page-sub">{{ __('Text and voice chats with customers — and the orders they produced.') }}</p>
        </div>
        <a href="{{ route('admin.chatbot.knowledge') }}" wire:navigate class="btn btn-ghost">{{ __('Knowledge') }}</a>
    </div>

    <div class="card p-4 flex flex-wrap gap-3 items-center">
        <select wire:model.live="channel" class="hs-input w-auto" aria-label="{{ __('Channel') }}">
            <option value="all">{{ __('All channels') }}</option>
            <option value="text">{{ __('Text') }}</option>
            <option value="voice">{{ __('Voice') }}</option>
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
                            <td class="py-2 px-3">{{ $c->displayName() }}</td>
                            <td class="py-2 px-3"><span class="chip {{ $c->channel === 'voice' ? 'c-emerald' : 'c-blue' }}">{{ $c->channel === 'voice' ? __('Voice') : __('Text') }}</span></td>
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
                    <h2 class="font-semibold">{{ $selected->displayName() }}</h2>
                    <span class="chip {{ $selected->channel === 'voice' ? 'c-emerald' : 'c-blue' }}">{{ $selected->channel === 'voice' ? __('Voice call') : __('Text chat') }} · {{ $selected->created_at->format('d M Y, H:i') }}</span>
                </div>
                @if ($selected->order)
                    <p class="mt-2 text-sm">{{ __('Order') }}: <a href="{{ route('admin.orders.show', $selected->order) }}" wire:navigate class="text-brand-700 font-semibold">#{{ $selected->order->order_number }}</a></p>
                @endif
                <div class="mt-4 space-y-3 max-h-[60vh] overflow-y-auto">
                    @forelse ($selected->messages as $m)
                        <div class="flex {{ $m->role === 'user' ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[90%] rounded-2xl px-3 py-2 text-sm leading-relaxed whitespace-pre-line {{ $m->role === 'user' ? 'bg-brand-600 text-white' : 'bg-stone-100 text-stone-800' }}">{{ $m->content }}</div>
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
            @else
                <p class="text-sm text-stone-500">{{ __('Select a chat on the left to read it.') }}</p>
            @endif
        </div>
    </div>
</div>
