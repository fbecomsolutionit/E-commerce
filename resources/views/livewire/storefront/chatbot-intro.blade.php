{{-- Pre-chat form: name + phone before the first chat or call. Shown only
     when the visitor has not given them yet this session. The chat is never
     blocked — "নাম ছাড়াই চ্যাট করুন" skips it (the phone is then asked
     only when taking an order, as the order flow already does). --}}
<form wire:submit="saveIntro" class="flex-1 space-y-3 overflow-y-auto px-4 py-4">
    <p class="text-sm font-semibold text-stone-800">চ্যাট শুরু করার আগে</p>
    <p class="text-sm text-stone-500">আপনার নাম আর মোবাইল নম্বর দিন — তাহলে AI আপনাকে নাম ধরে ডাকবে, আর অর্ডারের সময় আবার চাইবে না।</p>
    <div>
        <label for="chatbot-visitor-name" class="text-sm font-medium text-stone-700">আপনার নাম</label>
        <input id="chatbot-visitor-name" type="text" wire:model="visitorName" maxlength="120" required
            class="hs-input mt-1 w-full" placeholder="যেমন: রহিম উদ্দিন" autocomplete="name">
        @error('visitorName')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="chatbot-visitor-phone" class="text-sm font-medium text-stone-700">মোবাইল নম্বর</label>
        <input id="chatbot-visitor-phone" type="tel" wire:model="visitorPhone" required
            pattern="(\+?88)?01[3-9][0-9]{8}" inputmode="tel"
            class="hs-input mt-1 w-full" placeholder="01712345678" autocomplete="tel">
        @error('visitorPhone')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
    </div>
    <button type="submit" class="hs-btn-primary w-full py-2.5" wire:loading.attr="disabled" wire:target="saveIntro">{{ $submitLabel ?? 'চ্যাট শুরু করুন' }}</button>
    <button type="button" wire:click="skipIntro" class="w-full text-center text-sm text-stone-500 underline">নাম ছাড়াই চ্যাট করুন</button>
</form>
