<?php

namespace App\Domain\Chatbot\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Owner-written Q&A pairs and shop facts the chatbot answers from. These are
 * read live at answer time — nothing is trained on them and they never leave
 * the shop except inside the LLM call itself, like any other shop fact.
 */
class ChatbotKnowledge extends Model
{
    protected $fillable = ['question', 'answer', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
