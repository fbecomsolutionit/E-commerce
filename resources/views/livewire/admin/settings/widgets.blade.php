<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Website widgets</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="On / off" sub="Every switch below is the same setting used on its own settings page — changing it here changes it there too. Off hides the widget from the shop right away.">
                    <x-admin.settings-switch label="AI chatbot (chat + voice call)" help="Master switch for the chat and call buttons on every shop page. Same setting as Settings → AI assistant. Off hides the buttons and disables the chat/voice endpoints." wire:model="chatbotEnabled" />
                    <x-admin.settings-switch label="WhatsApp floating button" help="The green WhatsApp button at the bottom-right. It only shows when a WhatsApp number is set in Business settings." wire:model="whatsappButton" />
                    <x-admin.settings-switch label="Back to top button" help="Shown at the bottom-right after scrolling down a long page." wire:model="backToTop" />
                    <x-admin.settings-switch label="Floating cart button" help="The cart total on the right edge of the screen." wire:model="floatingCart" />
                    <x-admin.settings-switch label="Announcement bar" help="The bar above the shop header. Same setting as Marketing → Banners." wire:model="announcementBar" />
                    <x-admin.settings-switch label="Recent-order popup" help="The “someone just ordered…” popup on the bottom-left. Real recent orders only. Same setting as Settings → Storefront." wire:model="orderPopup" />
                    <x-admin.settings-switch label="Cookie consent banner" help="Ask visitors before tracking. Off hides the banner and tracking runs without asking. Same setting as Settings → Tracking & pixels." wire:model="consentBanner" />
                    <x-admin.settings-switch label="Shopping assistant" help="The AI “help me choose” section on the home page. Same setting as Settings → AI assistant." wire:model="shoppingAssistant" />
                    <x-admin.settings-switch label="Search box" help="The search box in the header and the Search button in the mobile bottom bar." wire:model="searchBox" />
                    <x-admin.settings-switch label="Landing order bar" help="The sticky “Order now” bar at the bottom of landing pages on phones." wire:model="landingOrderBar" />
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
