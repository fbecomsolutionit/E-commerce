<?php

namespace App\Livewire\Admin\Chatbot;

use App\Domain\Access\Permission as P;
use App\Domain\Chatbot\Models\ChatbotKnowledge;
use App\Domain\Chatbot\Models\ChatbotUnanswered;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Chatbot knowledge ("শেখার তালিকা"): the owner-written Q&A pairs the bot
 * answers from, and the questions it could not answer. Adding an answer
 * here teaches the bot — no model is trained, the answer is simply read
 * live at answer time. "Add as answer" prefills a knowledge row from an
 * unanswered question and marks it resolved.
 */
#[Layout('layouts::admin')]
#[Title('Chatbot knowledge')]
class Knowledge extends Component
{
    use WithPagination;

    public string $question = '';

    public string $answer = '';

    public ?int $editingId = null;

    public function mount(): void
    {
        $this->authorize(P::ManageSettings->value);
    }

    public function save(): void
    {
        $this->validate([
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string', 'max:2000'],
        ]);
        if ($this->editingId) {
            ChatbotKnowledge::query()->findOrFail($this->editingId)
                ->update(['question' => trim($this->question), 'answer' => trim($this->answer)]);
        } else {
            ChatbotKnowledge::query()->create(['question' => trim($this->question), 'answer' => trim($this->answer), 'is_active' => true]);
        }
        $this->reset(['question', 'answer', 'editingId']);
        $this->dispatch('hs-toast', ['message' => __('Saved.'), 'type' => 'success']);
    }

    public function edit(int $id): void
    {
        $row = ChatbotKnowledge::query()->findOrFail($id);
        $this->editingId = $row->id;
        $this->question = $row->question;
        $this->answer = $row->answer;
    }

    public function cancelEdit(): void
    {
        $this->reset(['question', 'answer', 'editingId']);
    }

    public function toggle(int $id): void
    {
        $row = ChatbotKnowledge::query()->findOrFail($id);
        $row->update(['is_active' => ! $row->is_active]);
    }

    public function delete(int $id): void
    {
        ChatbotKnowledge::query()->findOrFail($id)->delete();
    }

    public function answerUnanswered(int $id): void
    {
        $row = ChatbotUnanswered::query()->findOrFail($id);
        $this->question = $row->question;
        $this->answer = '';
        $this->editingId = null;
    }

    public function resolve(int $id): void
    {
        ChatbotUnanswered::query()->findOrFail($id)->update(['resolved' => true]);
    }

    public function render()
    {
        return view('livewire.admin.chatbot.knowledge', [
            'entries' => ChatbotKnowledge::query()->latest()->paginate(15, ['*'], 'knowledgePage'),
            'unanswered' => ChatbotUnanswered::query()->where('resolved', false)->orderByDesc('times_asked')->orderByDesc('last_asked_at')->paginate(15, ['*'], 'unansweredPage'),
        ]);
    }
}
