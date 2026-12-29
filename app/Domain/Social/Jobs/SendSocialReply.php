<?php

namespace App\Domain\Social\Jobs;

use App\Domain\Chatbot\ChatbotService;
use App\Domain\Social\SocialSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One incoming social message, answered by the same AI brain as the website
 * widget — queued, so the webhook answers Meta in milliseconds and the reply
 * happens here.
 *
 * Flow: check the per-channel AI toggle → find/create the conversation
 * (one per channel + sender) → first message gets the greeting → AI reply
 * via ChatbotService::reply() (server-side: no widget toggles, no per-IP
 * limits) → send back through the same platform, product suggestions as
 * text + product links (no website-widget cards on social).
 *
 * Safety: the brain's system prompt already says it is the shop's AI
 * assistant and never a human; unanswered questions land in the existing
 * ChatbotUnanswered list; spam never reaches this job (the Facebook
 * webhook hides it first).
 */
class SendSocialReply implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public string $platform, // messenger | facebook | whatsapp
        public string $senderId, // PSID / WhatsApp id / comment id (the reply target)
        public string $text,
        public ?string $senderName = null,
        public bool $isAttachment = false, // photo/voice/file the AI cannot read
    ) {}

    public function handle(ChatbotService $chatbot, SocialSender $sender): void
    {
        $channel = $this->platform;
        if (! $this->aiEnabled($channel)) {
            return; // that channel's AI replies are switched off in Settings → Social media
        }

        $sessionId = match ($channel) {
            'facebook' => 'facebook:comment:'.$this->senderId,
            'messenger' => 'messenger:'.$this->senderId,
            default => 'whatsapp:'.$this->senderId,
        };
        $conversation = $chatbot->conversation($sessionId, $channel);
        $updates = ['external_id' => $this->senderId];
        if (filled($this->senderName) && empty($conversation->customer_name)) {
            $updates['customer_name'] = mb_substr($this->senderName, 0, 120);
        }
        $conversation->update($updates);

        // AI paused for this thread (staff took over): keep the message for
        // the inbox and send nothing — the customer already got the human's
        // reply or the handover note.
        if ($conversation->ai_paused) {
            $conversation->messages()->create(['role' => 'user', 'content' => ChatbotService::maskOtpCodes($this->text)]);

            return;
        }

        // First message of a new thread: the greeting goes first, as its
        // own message, so the customer meets the assistant by name.
        $isNew = $conversation->messages()->count() === 0;
        if ($isNew) {
            $greeting = trim((string) settings('social.greeting', '')) !== ''
                ? (string) settings('social.greeting')
                : $chatbot->greeting();
            $conversation->messages()->create(['role' => 'assistant', 'content' => $greeting]);
            $this->send($sender, $greeting, []);
        }

        // Photo / voice note / file: the AI cannot read it — say so plainly.
        if ($this->isAttachment) {
            $fixed = 'দুঃখিত, ছবি বা ফাইল দেখতে পাচ্ছি না। লিখে জানান — পণ্যের নাম বা অর্ডার নম্বর।';
            $conversation->messages()->create(['role' => 'user', 'content' => '[ছবি/ফাইল পাঠিয়েছে]']);
            $conversation->messages()->create(['role' => 'assistant', 'content' => $fixed]);
            $this->send($sender, $fixed, []);

            return;
        }

        $result = $chatbot->reply($sessionId, $this->text, Request::create('/'), $channel, true);

        $text = $result['reply'];
        foreach (array_slice($result['products'] ?? [], 0, 3) as $p) {
            $text .= "\n• ".$p['name'].' — '.$p['price'].': '.$p['url'];
        }
        $this->send($sender, $text, SocialSender::QUICK_REPLIES);
    }

    private function aiEnabled(string $channel): bool
    {
        return match ($channel) {
            'facebook' => (bool) settings('social.facebook_comments_ai', true),
            'messenger' => (bool) settings('social.facebook_messenger_ai', true),
            default => (bool) settings('social.whatsapp_ai', true),
        };
    }

    private function send(SocialSender $sender, string $text, array $quickReplies): void
    {
        match ($this->platform) {
            'facebook' => $sender->sendCommentReply($this->senderId, $text),
            'messenger' => $sender->sendMessenger($this->senderId, $text, $quickReplies),
            default => $sender->sendWhatsApp($this->senderId, $text, $quickReplies),
        };
    }
}
