<?php

namespace App\Domain\Chatbot\Models;

use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One chatbot chat: a browser session, text or voice, and the order it produced. */
class ChatbotConversation extends Model
{
    protected $fillable = ['session_id', 'channel', 'external_id', 'customer_name', 'customer_phone', 'state', 'state_data', 'order_id', 'needs_human', 'ai_paused'];

    protected function casts(): array
    {
        return ['state_data' => 'array', 'needs_human' => 'boolean', 'ai_paused' => 'boolean'];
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

    public function displayName(bool $showPhone = true): string
    {
        if ($this->customer_name) {
            return $this->customer_name;
        }
        if ($showPhone && $this->customer_phone) {
            return $this->customer_phone;
        }

        return 'অজানা ক্রেতা';
    }

    /** Phone with the middle hidden (017••••••678) — for staff without the view-phone permission. */
    public function maskedPhone(): string
    {
        return \App\Domain\Support\Phone::mask($this->customer_phone);
    }
}
