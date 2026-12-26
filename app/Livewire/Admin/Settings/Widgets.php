<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Website widgets: one on/off switch per site-wide widget, in one place.
 *
 * Every switch below is the SAME setting key used on its own settings page
 * (AI assistant, Storefront, Tracking & pixels) — changing it here changes
 * it there too, and there is no second copy of any key. Off hides the widget
 * from the shop right away: the storefront reads these settings fresh on
 * every page load, and the settings cache is flushed on save.
 */
#[Layout('layouts::admin')]
#[Title('Website widgets')]
class Widgets extends Component
{
    /** Master switch for the AI chatbot widget (same key as Settings → AI assistant). */
    public bool $chatbotEnabled = false;

    /** Green WhatsApp button at the bottom-right. */
    public bool $whatsappButton = true;

    /** Button that scrolls a long page back to the top. */
    public bool $backToTop = true;

    /** Cart total on the right edge of the screen. */
    public bool $floatingCart = true;

    /** Bar above the shop header. */
    public bool $announcementBar = true;

    /** "Someone in Dhaka just ordered…" popup on the bottom-left. */
    public bool $orderPopup = true;

    /** Ask visitors for tracking consent before any pixel runs. */
    public bool $consentBanner = false;

    /** AI shopping assistant section on the home page. */
    public bool $shoppingAssistant = true;

    /** Search box in the header and the Search button in the mobile bottom bar. */
    public bool $searchBox = true;

    /** Sticky "Order now" bar at the bottom of landing pages on phones. */
    public bool $landingOrderBar = true;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->chatbotEnabled = (bool) $s->get('chatbot.enabled', false);
        $this->whatsappButton = (bool) $s->get('storefront.show_whatsapp_button', true);
        $this->backToTop = (bool) $s->get('storefront.show_back_to_top', true);
        $this->floatingCart = (bool) $s->get('storefront.show_floating_cart', true);
        $this->announcementBar = (bool) $s->get('storefront.announcement_enabled', true);
        $this->orderPopup = (bool) $s->get('storefront.order_popup_enabled', true);
        $this->consentBanner = (bool) $s->get('tracking.consent_required', false);
        $this->shoppingAssistant = (bool) $s->get('ai.show_on_shop', true);
        $this->searchBox = (bool) $s->get('storefront.show_search', true);
        $this->landingOrderBar = (bool) $s->get('storefront.show_landing_order_bar', true);
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->validate([
            'chatbotEnabled' => ['boolean'],
            'whatsappButton' => ['boolean'],
            'backToTop' => ['boolean'],
            'floatingCart' => ['boolean'],
            'announcementBar' => ['boolean'],
            'orderPopup' => ['boolean'],
            'consentBanner' => ['boolean'],
            'shoppingAssistant' => ['boolean'],
            'searchBox' => ['boolean'],
            'landingOrderBar' => ['boolean'],
        ]);

        $s->set('chatbot.enabled', $this->chatbotEnabled);
        $s->set('storefront.show_whatsapp_button', $this->whatsappButton);
        $s->set('storefront.show_back_to_top', $this->backToTop);
        $s->set('storefront.show_floating_cart', $this->floatingCart);
        $s->set('storefront.announcement_enabled', $this->announcementBar);
        $s->set('storefront.order_popup_enabled', $this->orderPopup);
        $s->set('tracking.consent_required', $this->consentBanner);
        $s->set('ai.show_on_shop', $this->shoppingAssistant);
        $s->set('storefront.show_search', $this->searchBox);
        $s->set('storefront.show_landing_order_bar', $this->landingOrderBar);

        // The storefront reads these on every page load and the settings cache
        // is flushed on save, so the switches take effect immediately.
        $audit->log('settings.widgets_updated', null, [], [
            'chatbot_enabled' => $this->chatbotEnabled,
            'whatsapp_button' => $this->whatsappButton,
            'back_to_top' => $this->backToTop,
            'floating_cart' => $this->floatingCart,
            'announcement_bar' => $this->announcementBar,
            'order_popup' => $this->orderPopup,
            'consent_banner' => $this->consentBanner,
            'shopping_assistant' => $this->shoppingAssistant,
            'search_box' => $this->searchBox,
            'landing_order_bar' => $this->landingOrderBar,
        ]);
        $this->dispatch('hs-toast', message: 'Website widget settings saved.');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.widgets');
    }
}
