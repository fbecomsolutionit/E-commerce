<?php

namespace App\Livewire\Admin\Chatbot;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Chatbot\Models\ChatbotKnowledge;
use App\Domain\Chatbot\Models\ChatbotUnanswered;
use Illuminate\Support\Str;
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

    /** Unanswered question this form is answering (save() marks it resolved). */
    public ?int $answeringId = null;

    public function mount(): void
    {
        $this->authorize(P::ManageSettings->value);
    }

    public function save(AuditLogger $audit): void
    {
        // mount() runs only on the first render — Livewire update requests
        // do not run the page route's can: middleware, so authorize every
        // mutating action (same pattern as AuditLogs / Categories).
        $this->authorize(P::ManageSettings->value);
        $this->validate([
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string', 'max:2000'],
        ]);
        if ($this->editingId) {
            $row = ChatbotKnowledge::query()->findOrFail($this->editingId);
            $old = $row->only(['question', 'answer']);
            $row->update(['question' => trim($this->question), 'answer' => trim($this->answer)]);
            $audit->log('chatbot.knowledge_updated', $row, $old, ['question' => self::summary($this->question)]);
        } else {
            $row = ChatbotKnowledge::query()->create(['question' => trim($this->question), 'answer' => trim($this->answer), 'is_active' => true]);
            $audit->log('chatbot.knowledge_created', $row, [], ['question' => self::summary($this->question)]);
        }
        if ($this->answeringId) {
            // The owner just saved the answer for this question: it is resolved now.
            ChatbotUnanswered::query()->whereKey($this->answeringId)->update(['resolved' => true]);
            $audit->log('chatbot.unanswered_resolved', null, [], ['unanswered_id' => $this->answeringId, 'question' => self::summary($this->question)]);
        }
        $this->reset(['question', 'answer', 'editingId', 'answeringId']);
        $this->dispatch('hs-toast', ['message' => __('Saved.'), 'type' => 'success']);
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageSettings->value);
        $row = ChatbotKnowledge::query()->findOrFail($id);
        $this->editingId = $row->id;
        $this->answeringId = null;
        $this->question = $row->question;
        $this->answer = $row->answer;
    }

    public function cancelEdit(): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->reset(['question', 'answer', 'editingId', 'answeringId']);
    }

    public function toggle(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $row = ChatbotKnowledge::query()->findOrFail($id);
        $row->update(['is_active' => ! $row->is_active]);
        $audit->log('chatbot.knowledge_toggled', $row, [], ['question' => self::summary($row->question), 'is_active' => $row->is_active]);
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $row = ChatbotKnowledge::query()->findOrFail($id);
        $audit->log('chatbot.knowledge_deleted', $row, ['question' => self::summary($row->question)]);
        $row->delete();
    }

    public function answerUnanswered(int $id): void
    {
        $this->authorize(P::ManageSettings->value);
        $row = ChatbotUnanswered::query()->findOrFail($id);
        $this->question = $row->question;
        $this->answer = '';
        $this->editingId = null;
        // Remember which question this answer is for: save() marks it resolved.
        $this->answeringId = $row->id;
    }

    public function resolve(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $row = ChatbotUnanswered::query()->findOrFail($id);
        $row->update(['resolved' => true]);
        $audit->log('chatbot.unanswered_resolved', $row, [], ['question' => self::summary($row->question)]);
    }

    /** A short question summary for the audit log (answers are not logged). */
    private static function summary(string $question): string
    {
        return Str::limit(trim($question), 120);
    }

    public function render()
    {
        return view('livewire.admin.chatbot.knowledge', [
            'entries' => ChatbotKnowledge::query()->latest()->paginate(15, ['*'], 'knowledgePage'),
            'unanswered' => ChatbotUnanswered::query()->where('resolved', false)->orderByDesc('times_asked')->orderByDesc('last_asked_at')->paginate(15, ['*'], 'unansweredPage'),
        ]);
    }
}
