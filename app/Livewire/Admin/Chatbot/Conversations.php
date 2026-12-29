<?php

namespace App\Livewire\Admin\Chatbot;

use App\Domain\Access\Permission as P;
use App\Domain\Chatbot\Models\ChatbotConversation;
use App\Domain\Social\SocialSender;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The inbox: every chat — website, voice, Facebook comments, Messenger,
 * WhatsApp — latest first, with threads that need a human pinned at the top.
 *
 * Access: ManageCustomers (customers.manage) — SuperAdmin and any employee
 * whose role grants it (Manager, Sales, Support by default). The phone
 * number is shown only to staff who also hold ViewCustomerPhone
 * (customers.view-phone); everyone else sees it masked (017••••••678).
 * Staff can reply by hand to a Facebook/WhatsApp thread — the reply goes
 * out through the same sender the AI uses, and pauses the AI for that
 * thread until staff resumes it.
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

    /** How many of the selected thread's messages are shown (newest first). */
    public int $messageLimit = 50;

    public bool $canSeePhone = false;

    public string $replyText = '';

    private const CHANNELS = [
        'text' => 'Text',
        'voice' => 'Voice',
        'facebook' => 'Facebook',
        'messenger' => 'Messenger',
        'whatsapp' => 'WhatsApp',
    ];

    public function mount(): void
    {
        $this->authorize(P::ManageCustomers->value);
        $this->canSeePhone = auth()->user()->can(P::ViewCustomerPhone->value);
        // Direct link from a handover alert: ?thread=123 opens that thread.
        $thread = (int) request()->query('thread', 0);
        if ($thread > 0) {
            $this->select($thread);
        }
    }

    public function select(int $id): void
    {
        // mount() runs only on the first render — Livewire update requests
        // do not run the page route's can: middleware, so authorize here too.
        $this->authorize(P::ManageCustomers->value);
        $this->selectedId = $id;
        $this->messageLimit = 50;
        $this->replyText = '';
    }

    /** Show 50 more messages of the selected thread (oldest of the newly shown first). */
    public function loadMoreMessages(): void
    {
        $this->authorize(P::ManageCustomers->value);
        $this->messageLimit += 50;
    }

    public function updatedChannel(): void
    {
        $this->resetPage();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    /** A staff member's own reply to a Facebook/WhatsApp thread. Pauses the AI for that thread. */
    public function reply(SocialSender $sender): void
    {
        $this->authorize(P::ManageCustomers->value);
        $selected = $this->selectedId ? ChatbotConversation::query()->find($this->selectedId) : null;
        if (! $selected) {
            return;
        }
        $this->validate(['replyText' => ['required', 'string', 'max:2000']]);
        $target = (string) $selected->external_id;
        if ($target === '' || ! in_array($selected->channel, ['facebook', 'messenger', 'whatsapp'], true)) {
            $this->dispatch('hs-toast', type: 'error', message: 'এই চ্যাটে হাতে উত্তর দেওয়া যাবে না — শুধু Facebook/WhatsApp চ্যাটে।');

            return;
        }
        $sent = match ($selected->channel) {
            'facebook' => $sender->sendCommentReply($target, $this->replyText),
            'messenger' => $sender->sendMessenger($target, $this->replyText),
            'whatsapp' => $sender->sendWhatsApp($target, $this->replyText),
        };
        if (! $sent) {
            $this->dispatch('hs-toast', type: 'error', message: 'পাঠানো যায়নি — সংযোগ ঠিক আছে কি না দেখুন (Settings → Social media)।');

            return;
        }
        $selected->messages()->create([
            'role' => 'assistant',
            'content' => $this->replyText,
            'source' => 'manual',
        ]);
        $selected->update(['ai_paused' => true, 'needs_human' => false]);
        $this->replyText = '';
        $this->dispatch('hs-toast', type: 'success', message: 'উত্তর পাঠানো হয়েছে। এই চ্যাটে AI এখন বন্ধ আছে — আবার চালু করতে নিচের বোতাম চাপুন।');
    }

    /** Turn the AI back on for the selected thread. */
    public function resumeAi(): void
    {
        $this->authorize(P::ManageCustomers->value);
        $selected = $this->selectedId ? ChatbotConversation::query()->find($this->selectedId) : null;
        if (! $selected) {
            return;
        }
        $selected->update(['ai_paused' => false, 'needs_human' => false]);
        $this->dispatch('hs-toast', type: 'success', message: 'এই চ্যাটে AI আবার চালু হয়েছে।');
    }

    /** Name for a row — the phone only when this staff member may see it. */
    public function displayName(ChatbotConversation $conversation): string
    {
        return $conversation->displayName($this->canSeePhone);
    }

    /** Phone for a row — full or masked, by permission. */
    public function displayPhone(ChatbotConversation $conversation): string
    {
        if (! $conversation->customer_phone) {
            return '';
        }

        return $this->canSeePhone ? $conversation->customer_phone : $conversation->maskedPhone();
    }

    public function channelLabel(string $channel): string
    {
        return self::CHANNELS[$channel] ?? $channel;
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
            ->orderByDesc('needs_human')
            ->latest()
            ->paginate(20);

        $selected = $this->selectedId
            ? ChatbotConversation::query()->with('order')->find($this->selectedId)
            : null;
        if ($selected) {
            // Only the newest messages load: a long-running thread's whole
            // history never lands in memory. Newest first, then back to
            // reading order, so the view is unchanged.
            $selected->setRelation('messages', $selected->messages()->latest('id')->limit($this->messageLimit)->get()->reverse()->values());
        }

        return view('livewire.admin.chatbot.conversations', [
            'conversations' => $conversations,
            'selected' => $selected,
            'messageTotal' => $selected ? $selected->messages()->count() : 0,
            'channels' => self::CHANNELS,
        ]);
    }
}
