<?php

namespace App\Domain\Messaging\Jobs;

use App\Domain\Chatbot\Models\ChatbotConversation;
use App\Domain\Messaging\Telegram\TelegramBot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * A customer asked for a human ("মানুষের সাথে কথা বলব") — tell the staff
 * who can handle it, on the shop's existing Telegram alert path.
 *
 * Recipients: Telegram cannot message individual employees — the shop has
 * ONE configured group chat (Settings → Telegram → Chat ID), and that group
 * is where the staff who handle chats sit. So the alert goes to that group,
 * and the thread is also pinned at the top of the inbox as "needs human"
 * for every employee whose role grants ManageCustomers. Either way, the
 * people who can answer are the ones who see it.
 *
 * The alert carries the customer's NAME and PHONE NUMBER exactly as given
 * in the chat (from the website widget's pre-chat form, or from the order
 * flow on social channels) — full number, not masked, because the whole
 * point is calling the customer back. If no phone was given, it says so
 * plainly instead of guessing one. The admin UI still masks the phone for
 * staff without the ViewCustomerPhone permission; only this Telegram alert
 * to on-duty staff carries the full number.
 */
class SendHandoverAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $conversationId) {}

    public function handle(TelegramBot $bot): void
    {
        if (! $bot->enabled('human_handover')) {
            return;
        }
        $conversation = ChatbotConversation::query()->find($this->conversationId);
        if (! $conversation || ! $conversation->needs_human) {
            return; // handover was already resolved before this job ran
        }
        $bot->send(self::message($conversation));
    }

    public static function message(ChatbotConversation $conversation): string
    {
        $name = $conversation->customer_name ?: 'নাম দেয়নি';
        $phone = $conversation->customer_phone ?: 'ফোন নম্বর দেয়নি';
        $channel = match ($conversation->channel) {
            'facebook' => 'Facebook কমেন্ট',
            'messenger' => 'Messenger',
            'whatsapp' => 'WhatsApp',
            'voice' => 'ওয়েবসাইট ভয়েস কল',
            default => 'ওয়েবসাইট চ্যাট',
        };
        $link = url(admin_path('chatbot-conversations?thread='.$conversation->id));

        return implode("\n", [
            '<b>🙋 মানুষের সাথে কথা বলতে চায়</b>',
            '👤 '.e($name),
            '📞 '.e($phone),
            '💬 '.e($channel),
            '🔗 <a href="'.e($link).'">চ্যাটটি খুলুন</a>',
        ]);
    }
}
