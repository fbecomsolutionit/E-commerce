<?php

namespace App\Domain\Chatbot\Models;

use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One chatbot chat: a browser session, text or voice, and the order it produced. */
class ChatbotConversation extends Model
{
    protected $fillable = ['session_id', 'channel', 'customer_name', 'customer_phone', 'state', 'state_data', 'order_id'];

    protected function casts(): array
    {
        return ['state_data' => 'array'];
    }

    /** @return HasMany<ChatbotMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatbotMessage::class, 'conversation_id')->orderBy('created_at');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function displayName(): string
    {
        return $this->customer_name ?: ($this->customer_phone ?: 'অজানা ক্রেতা');
    }
}
