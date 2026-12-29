<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Chatbot\Models\ChatbotConversation;
use App\Domain\Chatbot\Models\ChatbotMessage;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Social\SocialConnect;
use App\Domain\Social\SocialSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Admin → Settings → Social media. ONLY Facebook and WhatsApp — the owner
 * said no other platform.
 *
 * Each card is one platform, one action: Connect → log in on Facebook →
 * connected. The owner never copies a token: Facebook's token exchange
 * happens server-side in the OAuth callback; WhatsApp is a guided manual
 * connect (see below) with a "Verify & connect" API check.
 *
 * Why WhatsApp is manual, not Meta Embedded Signup: Embedded Signup needs
 * the Meta JavaScript SDK and a Facebook app review flow for
 * whatsapp_business_management — it cannot be verified from this codebase
 * and would fail silently for the owner. The guided connect (phone-number
 * ID + token from the same Meta app, checked live against the API) is the
 * honest path that works today; the owner still never has to understand
 * the token — he pastes two fields and presses one button.
 */
class Social extends Component
{
    public string $metaAppId = '';
    public string $metaAppSecret = '';
    public bool $appSecretSaved = false;

    public string $verifyToken = '';

    public ?string $facebookPageName = null;
    public bool $facebookConnected = false;
    public ?string $facebookError = null;
    public bool $facebookCommentsAi = true;
    public bool $facebookMessengerAi = true;

    public string $whatsappPhoneNumberId = '';
    public string $whatsappToken = '';
    public bool $whatsappTokenSaved = false;
    public ?string $whatsappDisplayNumber = null;
    public bool $whatsappConnected = false;
    public ?string $whatsappError = null;

    public bool $whatsappAi = true;
    public string $greeting = '';
    public string $spamWords = '';

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->metaAppId = (string) $s->get('social.meta_app_id', '');
        $this->appSecretSaved = filled($s->get('social.meta_app_secret'));
        $this->verifyToken = (string) $s->get('social.webhook_verify_token', '');
        // A read must not write: the token is created on the first save below,
        // not by merely opening this page.
        $this->facebookPageName = $s->get('social.facebook_page_name');
        $this->facebookConnected = filled($s->get('social.facebook_page_id')) && filled($s->get('social.facebook_page_token'));
        $this->facebookError = $s->get('social.facebook_error');
        $this->facebookCommentsAi = (bool) $s->get('social.facebook_comments_ai', true);
        $this->facebookMessengerAi = (bool) $s->get('social.facebook_messenger_ai', true);
        $this->whatsappPhoneNumberId = (string) $s->get('social.whatsapp_phone_number_id', '');
        $this->whatsappTokenSaved = filled($s->get('social.whatsapp_token'));
        $this->whatsappDisplayNumber = $s->get('social.whatsapp_display_number');
        $this->whatsappConnected = filled($s->get('social.whatsapp_phone_number_id')) && filled($s->get('social.whatsapp_token'));
        $this->whatsappError = $s->get('social.whatsapp_error');
        $this->whatsappAi = (bool) $s->get('social.whatsapp_ai', true);
        $this->greeting = (string) $s->get('social.greeting', '');
        $this->spamWords = (string) $s->get('social.spam_words', '');

        $notice = session('social_notice');
        if (is_array($notice) && isset($notice['text'])) {
            $this->dispatch('hs-toast', type: $notice['type'] ?? 'success', message: $notice['text']);
        }
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->validate([
            'metaAppId' => ['nullable', 'string', 'max:64'],
            'metaAppSecret' => ['nullable', 'string', 'max:64'],
            'greeting' => ['nullable', 'string', 'max:500'],
            'spamWords' => ['nullable', 'string', 'max:1000'],
        ]);
        $appIdChanged = trim($this->metaAppId) !== (string) $s->get('social.meta_app_id', '');
        if ($this->verifyToken === '') {
            // The token Meta sends back with the webhook: generated once, then fixed.
            $this->verifyToken = Str::random(32);
        }
        $s->setMany('social', [
            'meta_app_id' => trim($this->metaAppId) ?: null,
            'webhook_verify_token' => $this->verifyToken,
            'facebook_comments_ai' => $this->facebookCommentsAi,
            'facebook_messenger_ai' => $this->facebookMessengerAi,
            'whatsapp_ai' => $this->whatsappAi,
            'greeting' => trim($this->greeting) ?: null,
            'spam_words' => trim($this->spamWords) ?: null,
        ]);
        if (filled($this->metaAppSecret)) {
            // A typed secret replaces the saved one; the input is cleared after saving.
            $s->set('social.meta_app_secret', trim($this->metaAppSecret), true);
            $this->metaAppSecret = '';
            $this->appSecretSaved = true;
        } elseif ($appIdChanged) {
            // A secret belongs to its app — a new App ID makes the old one useless.
            $s->forget('social.meta_app_secret');
            $this->appSecretSaved = false;
        }
        $audit->log('settings.social_updated', null, [], ['facebook_ai' => $this->facebookCommentsAi && $this->facebookMessengerAi, 'whatsapp_ai' => $this->whatsappAi]);
        $this->dispatch('hs-toast', type: 'success', message: 'সোশ্যাল মিডিয়া সেটিংস সংরক্ষিত হয়েছে।');
    }

    public function connectFacebook(): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->authorize(P::ManageSettings->value);

        return redirect()->route('admin.social.facebook.redirect');
    }

    public function disconnectFacebook(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $s->forget('social.facebook_page_id');
        $s->forget('social.facebook_page_name');
        $s->forget('social.facebook_page_token');
        $s->forget('social.facebook_connected_at');
        $s->forget('social.facebook_error');
        $this->facebookPageName = null;
        $this->facebookConnected = false;
        $this->facebookError = null;
        $audit->log('settings.social_facebook_disconnected');
        $this->dispatch('hs-toast', type: 'success', message: 'Facebook সংযোগ বিচ্ছিন্ন করা হয়েছে।');
    }

    public function verifyWhatsApp(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->validate([
            'whatsappPhoneNumberId' => ['required', 'string', 'max:32'],
            'whatsappToken' => [$this->whatsappTokenSaved ? 'nullable' : 'required', 'string', 'max:255'],
        ], [], [
            'whatsappPhoneNumberId' => 'Phone number ID',
            'whatsappToken' => 'Access token',
        ]);
        $token = filled($this->whatsappToken) ? trim($this->whatsappToken) : (string) $s->get('social.whatsapp_token', '');
        $info = SocialConnect::verifyWhatsAppNumber(trim($this->whatsappPhoneNumberId), $token);
        if ($info === null) {
            $this->addError('whatsappToken', 'যাচাই হয়নি — Phone number ID বা Access token ভুল। Meta অ্যাপ থেকে আবার কপি করে দিন।');

            return;
        }
        $s->setMany('social', [
            'whatsapp_phone_number_id' => trim($this->whatsappPhoneNumberId),
            'whatsapp_display_number' => (string) ($info['display_phone_number'] ?? ''),
            'whatsapp_connected_at' => now()->toDateTimeString(),
        ]);
        if (filled($this->whatsappToken)) {
            $s->set('social.whatsapp_token', $token, true);
            $this->whatsappToken = '';
            $this->whatsappTokenSaved = true;
        }
        $s->forget('social.whatsapp_error');
        $this->whatsappDisplayNumber = (string) ($info['display_phone_number'] ?? '');
        $this->whatsappConnected = true;
        $this->whatsappError = null;
        $audit->log('settings.social_whatsapp_connected', null, [], ['number' => $this->whatsappDisplayNumber]);
        $this->dispatch('hs-toast', type: 'success', message: 'WhatsApp যুক্ত হয়েছে — '.($this->whatsappDisplayNumber ?? ''));
    }

    public function disconnectWhatsApp(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $s->forget('social.whatsapp_phone_number_id');
        $s->forget('social.whatsapp_display_number');
        $s->forget('social.whatsapp_token');
        $s->forget('social.whatsapp_connected_at');
        $s->forget('social.whatsapp_error');
        $this->whatsappDisplayNumber = null;
        $this->whatsappConnected = false;
        $this->whatsappError = null;
        $audit->log('settings.social_whatsapp_disconnected');
        $this->dispatch('hs-toast', type: 'success', message: 'WhatsApp সংযোগ বিচ্ছিন্ন করা হয়েছে।');
    }

    public function unhideComment(int $id): void
    {
        $this->authorize(P::ManageSettings->value);
        $row = DB::table('social_hidden_comments')->where('id', $id)->first();
        if (! $row) {
            return;
        }
        if ((new SocialSender)->hideComment($row->comment_id, false)) {
            DB::table('social_hidden_comments')->where('id', $id)->delete();
            $this->dispatch('hs-toast', type: 'success', message: 'কমেন্টটি আবার দেখা যাবে।');
        } else {
            $this->dispatch('hs-toast', type: 'error', message: 'আবার দেখানো যায়নি — Facebook সংযোগ ঠিক আছে কি না দেখুন।');
        }
    }

    public function render(): \Illuminate\View\View
    {
        $socialChannels = ['facebook', 'messenger', 'whatsapp'];
        $today = today();
        $stats = [
            'messages' => ChatbotMessage::query()
                ->whereHas('conversation', fn ($q) => $q->whereIn('channel', $socialChannels))
                ->whereDate('created_at', $today)->count(),
            'ai_answered' => ChatbotMessage::query()
                ->where('role', 'assistant')->where('source', 'ai')
                ->whereHas('conversation', fn ($q) => $q->whereIn('channel', $socialChannels))
                ->whereDate('created_at', $today)->count(),
            'orders' => ChatbotConversation::query()
                ->whereIn('channel', $socialChannels)->whereNotNull('order_id')
                ->whereDate('created_at', $today)->count(),
        ];
        $hidden = DB::table('social_hidden_comments')->orderByDesc('created_at')->limit(20)->get();

        return view('livewire.admin.settings.social', [
            'stats' => $stats,
            'hidden' => $hidden,
            'facebookWebhookUrl' => route('webhooks.facebook'),
            'whatsappWebhookUrl' => route('webhooks.whatsapp'),
            'facebookCallbackUrl' => route('admin.social.facebook.callback'),
        ]);
    }
}
