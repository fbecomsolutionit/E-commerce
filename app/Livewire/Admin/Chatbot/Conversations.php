<?php

namespace App\Livewire\Admin\Chatbot;

use App\Domain\Access\Permission as P;
use App\Domain\Chatbot\Models\ChatbotConversation;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Read chatbot transcripts (text + voice) and see which chats produced an
 * order. Filter by channel, search by phone or name. Chats are stored
 * per browser session — there is no customer account to link them to.
 */
#[Layout('layouts::admin')]
#[Title('Chatbot chats')]
class Conversations extends Component
{
    use WithPagination;

    #[Url]
    public string $channel = 'all';

    #[Url]
    public string $q = '';

    public ?int $selectedId = null;

    public function mount(): void
    {
        $this->authorize(P::ManageCustomers->value);
    }

    public function select(int $id): void
    {
        // mount() runs only on the first render — Livewire update requests
        // do not run the page route's can: middleware, so authorize here too.
        $this->authorize(P::ManageCustomers->value);
        $this->selectedId = $id;
    }

    public function updatedChannel(): void
    {
        $this->resetPage();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $conversations = ChatbotConversation::query()
            ->withCount('messages')
            ->when($this->channel !== 'all', fn (Builder $q) => $q->where('channel', $this->channel))
            ->when(trim($this->q) !== '', function (Builder $q) {
                $term = '%'.addcslashes(trim($this->q), '%_\\').'%';
                $q->where(fn (Builder $s) => $s->where('customer_phone', 'like', $term)->orWhere('customer_name', 'like', $term));
            })
            ->latest()
            ->paginate(20);

        $selected = $this->selectedId
            ? ChatbotConversation::query()->with('messages', 'order')->find($this->selectedId)
            : null;

        return view('livewire.admin.chatbot.conversations', [
            'conversations' => $conversations,
            'selected' => $selected,
        ]);
    }
}
