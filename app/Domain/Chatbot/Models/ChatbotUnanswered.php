<?php

namespace App\Domain\Chatbot\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Questions the chatbot could not answer ("শেখার তালিকা"). The owner reads
 * them in Admin → Chatbot knowledge and adds the missing answer there; the
 * question is then marked resolved. Same wording asked again only bumps the
 * counter instead of adding another row.
 */
class ChatbotUnanswered extends Model
{
    protected $table = 'chatbot_unanswered_questions';

    protected $fillable = ['question', 'channel', 'times_asked', 'resolved', 'last_asked_at'];

    protected function casts(): array
    {
        return ['resolved' => 'boolean', 'last_asked_at' => 'datetime'];
    }

    public static function log(string $question, string $channel): void
    {
        $question = trim(preg_replace('/\s+/u', ' ', $question) ?? '');
        if ($question === '' || mb_strlen($question) < 3) {
            return;
        }
        $row = self::query()->where('question', $question)->where('resolved', false)->first();
        if ($row) {
            $row->increment('times_asked');
            $row->update(['last_asked_at' => now()]);
        } else {
            self::query()->create([
                'question' => mb_substr($question, 0, 500),
                'channel' => $channel,
                'times_asked' => 1,
                'last_asked_at' => now(),
            ]);
        }
    }
}
