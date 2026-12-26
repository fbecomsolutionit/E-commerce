<?php

namespace App\Domain\Chatbot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One turn of a chatbot chat. Products shown with a reply are kept with it. */
class ChatbotMessage extends Model
{
    protected $fillable = ['conversation_id', 'role', 'content', 'products', 'source'];

    protected function casts(): array
    {
        return ['products' => 'array'];
    }

    /** @return BelongsTo<ChatbotConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatbotConversation::class, 'conversation_id');
    }
}
