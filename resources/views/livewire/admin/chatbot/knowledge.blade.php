<div class="page-wrap">
    <div class="page-head">
        <div>
            <h1>{{ __('Chatbot knowledge') }}</h1>
            <p class="page-sub">{{ __('Answers the chatbot gives from your own words. Add a Q&A here and the bot uses it right away — nothing is trained, the answer is simply read at answer time.') }}</p>
        </div>
        <a href="{{ route('admin.chatbot.conversations') }}" wire:navigate class="btn btn-ghost">{{ __('Chats') }}</a>
    </div>

    <div class="card p-4">
        <h2 class="font-semibold">{{ $editingId ? __('Edit answer') : __('Add an answer') }}</h2>
        <form wire:submit="save" class="mt-3 space-y-3">
            <div>
                <label for="kb-q" class="block text-sm font-medium">{{ __('Question (as customers ask it)') }}</label>
                <input id="kb-q" type="text" wire:model="question" maxlength="500" class="hs-input w-full" placeholder="{{ __('e.g. Do you deliver to Khulna?') }}">
                @error('question')<p class="hs-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="kb-a" class="block text-sm font-medium">{{ __('Answer') }}</label>
                <textarea id="kb-a" wire:model="answer" rows="3" maxlength="2000" class="hs-input w-full" placeholder="{{ __('e.g. Yes — delivery to Khulna takes 2–3 days.') }}"></textarea>
                @error('answer')<p class="hs-error">{{ $message }}</p>@enderror
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $editingId ? __('Save changes') : __('Add answer') }}</button>
                @if ($editingId)
                    <button type="button" wire:click="cancelEdit" class="btn btn-ghost">{{ __('Cancel') }}</button>
                @endif
            </div>
        </form>
    </div>

    <div class="grid gap-4 mt-4 lg:grid-cols-2">
        <div class="card">
            <h2 class="p-4 font-semibold border-b">{{ __('Your answers') }}</h2>
            <div class="divide-y">
                @forelse ($entries as $e)
                    <div wire:key="kb-{{ $e->id }}" class="p-4">
                        <p class="text-sm font-medium">{{ $e->question }}</p>
                        <p class="mt-1 text-sm text-stone-600 whitespace-pre-line">{{ $e->answer }}</p>
                        <div class="mt-2 flex gap-2 text-xs">
                            <button type="button" wire:click="edit({{ $e->id }})" class="text-brand-700 font-semibold">{{ __('Edit') }}</button>
                            <button type="button" wire:click="toggle({{ $e->id }})" class="text-stone-600">{{ $e->is_active ? __('Disable') : __('Enable') }}</button>
                            <button type="button" wire:click="delete({{ $e->id }})" wire:confirm="{{ __('Delete this answer?') }}" class="text-red-600">{{ __('Delete') }}</button>
                            @if (! $e->is_active)<span class="chip c-amber">{{ __('Disabled') }}</span>@endif
                        </div>
                    </div>
                @empty
                    <p class="p-4 text-sm text-stone-500">{{ __('No answers yet. Add the questions customers keep asking — the bot will answer them from here.') }}</p>
                @endforelse
            </div>
            <div class="p-3">{{ $entries->links() }}</div>
        </div>

        <div class="card">
            <h2 class="p-4 font-semibold border-b">{{ __('Learning list — questions the bot could not answer') }}</h2>
            <div class="divide-y">
                @forelse ($unanswered as $u)
                    <div wire:key="uq-{{ $u->id }}" class="p-4">
                        <p class="text-sm font-medium">{{ $u->question }}</p>
                        <p class="mt-1 text-xs text-stone-500">{{ __('Asked') }} {{ $u->times_asked }} {{ $u->times_asked > 1 ? __('times') : __('time') }} · {{ $u->channel === 'voice' ? __('Voice') : __('Text') }} · {{ $u->last_asked_at?->diffForHumans() }}</p>
                        <div class="mt-2 flex gap-2 text-xs">
                            <button type="button" wire:click="answerUnanswered({{ $u->id }})" class="text-brand-700 font-semibold">{{ __('Add as answer') }}</button>
                            <button type="button" wire:click="resolve({{ $u->id }})" class="text-stone-600">{{ __('Mark resolved') }}</button>
                        </div>
                    </div>
                @empty
                    <p class="p-4 text-sm text-stone-500">{{ __('Nothing here — the bot has answered everything so far.') }}</p>
                @endforelse
            </div>
            <div class="p-3">{{ $unanswered->links() }}</div>
        </div>
    </div>
</div>
