<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">সোশ্যাল মিডিয়া</h1><p class="help" style="margin:0">Facebook আর WhatsApp যুক্ত করুন — কাস্টমার মেসেজ করলেই AI উত্তর দেবে, দোকানের নিজের তথ্য দিয়ে।</p></div></div>

    <x-admin.settings-card title="কীভাবে যুক্ত করবেন" sub="মাত্র ৪ ধাপ — টোকেন কপি-পেস্ট করতে হবে না, Facebook লগইনেই সব হয়ে যাবে।">
        <ol style="margin:0;padding-left:20px;display:flex;flex-direction:column;gap:8px;line-height:1.6">
            <li><a href="https://developers.facebook.com" target="_blank" rel="noopener">developers.facebook.com</a>-এ গিয়ে একটি অ্যাপ বানান (বিনামূল্যে)।</li>
            <li>অ্যাপের App ID আর App Secret নিচে বসিয়ে Save চাপুন।</li>
            <li>নিচের Webhook ঠিকানাটি অ্যাপে বসান (Verify token-সহ)।</li>
            <li>কার্ডের Connect চাপুন, Facebook-এ লগইন করুন — হয়ে গেল।</li>
        </ol>
    </x-admin.settings-card>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <x-admin.settings-card title="Meta অ্যাপ" sub="App ID আর App Secret আপনার অ্যাপের — এখানে কোথাও আগে থেকে বসানো নেই। Secret একবার সংরক্ষণ করলে আর দেখানো হয় না।">
            <div style="display:flex;flex-direction:column;gap:6px">
                <label for="meta-app-id" style="font-weight:600">App ID</label>
                <input id="meta-app-id" type="text" wire:model="metaAppId" class="hs-input" placeholder="যেমন: 123456789012345" autocomplete="off">
            </div>
            <div style="display:flex;flex-direction:column;gap:6px">
                <label for="meta-app-secret" style="font-weight:600">App Secret</label>
                <input id="meta-app-secret" type="password" wire:model="metaAppSecret" class="hs-input" placeholder="{{ $appSecretSaved ? '•••••••• (সংরক্ষিত আছে)' : 'App Secret লিখুন' }}" autocomplete="off">
                @error('metaAppSecret')<p style="color:#b91c1c;margin:0">{{ $message }}</p>@enderror
            </div>
            @if ($facebookError)<p style="color:#b91c1c;margin:0">{{ $facebookError }}</p>@endif
            @if ($whatsappError)<p style="color:#b91c1c;margin:0">{{ $whatsappError }}</p>@endif
        </x-admin.settings-card>

        <x-admin.settings-card title="Webhook ঠিকানা" sub="এই ঠিকানাগুলো Meta অ্যাপে বসান — Facebook-এর Webhooks অংশে, আর WhatsApp-এর Webhook অংশে। Verify token দুই জায়গায় একই।">
            <div style="display:flex;flex-direction:column;gap:6px">
                <label style="font-weight:600">Facebook webhook</label>
                <input type="text" readonly value="{{ $facebookWebhookUrl }}" class="hs-input" onclick="this.select()">
            </div>
            <div style="display:flex;flex-direction:column;gap:6px">
                <label style="font-weight:600">WhatsApp webhook</label>
                <input type="text" readonly value="{{ $whatsappWebhookUrl }}" class="hs-input" onclick="this.select()">
            </div>
            <div style="display:flex;flex-direction:column;gap:6px">
                <label style="font-weight:600">Verify token</label>
                <input type="text" readonly value="{{ $verifyToken }}" class="hs-input" onclick="this.select()">
            </div>
            <div style="display:flex;flex-direction:column;gap:6px">
                <label style="font-weight:600">Facebook লগইন ফিরতি ঠিকানা (Meta অ্যাপে বসাতে হবে)</label>
                <input type="text" readonly value="{{ $facebookCallbackUrl }}" class="hs-input" onclick="this.select()">
            </div>
        </x-admin.settings-card>

        <x-admin.settings-card title="আজকের হিসাব" sub="Facebook আর WhatsApp চ্যাট থেকে আজ কী হলো।">
            <div style="display:flex;flex-wrap:wrap;gap:16px">
                <div style="flex:1;min-width:140px"><p style="font-size:28px;font-weight:700;margin:0">{{ $stats['messages'] }}</p><p class="help" style="margin:0">আজ মেসেজ এসেছে</p></div>
                <div style="flex:1;min-width:140px"><p style="font-size:28px;font-weight:700;margin:0">{{ $stats['ai_answered'] }}</p><p class="help" style="margin:0">AI উত্তর দিয়েছে</p></div>
                <div style="flex:1;min-width:140px"><p style="font-size:28px;font-weight:700;margin:0">{{ $stats['orders'] }}</p><p class="help" style="margin:0">চ্যাট থেকে অর্ডার হয়েছে</p></div>
            </div>
        </x-admin.settings-card>

        <div style="display:grid;gap:20px;grid-template-columns:repeat(auto-fit,minmax(320px,1fr))">
            <x-admin.settings-card title="Facebook">
                <p style="margin:0">Page-এর কমেন্ট আর Messenger মেসেজে AI উত্তর দেবে — দোকানের পণ্য, দাম আর অর্ডারের তথ্য দিয়ে।</p>
                <p style="margin:0">
                    @if ($facebookConnected)
                        <span class="chip c-green">যুক্ত আছে</span>
                        <span style="font-weight:600">{{ $facebookPageName }}</span>
                    @else
                        <span class="chip">যুক্ত হয়নি</span>
                    @endif
                </p>
                <x-admin.settings-switch label="Page কমেন্টে AI উত্তর" help="Page পোস্টের কমেন্টে AI উত্তর দেবে।" wire:model="facebookCommentsAi" />
                <x-admin.settings-switch label="Messenger-এ AI উত্তর" help="Messenger মেসেজে AI উত্তর দেবে।" wire:model="facebookMessengerAi" />
                <div>
                    @if ($facebookConnected)
                        <button type="button" wire:click="disconnectFacebook" wire:confirm="Facebook সংযোগ বিচ্ছিন্ন করবেন? কমেন্ট আর Messenger-এ AI উত্তর বন্ধ হয়ে যাবে।" class="btn btn-danger btn-sm">Disconnect করুন</button>
                    @else
                        <button type="button" wire:click="connectFacebook" class="btn btn-primary">Connect করুন</button>
                    @endif
                </div>
            </x-admin.settings-card>

            <x-admin.settings-card title="WhatsApp">
                <p style="margin:0">WhatsApp মেসেজে AI উত্তর দেবে — একইভাবে, দোকানের তথ্য দিয়ে। ব্যক্তিগত WhatsApp নম্বর যুক্ত করা যায় না — WhatsApp Business নম্বর লাগবে।</p>
                <p style="margin:0">
                    @if ($whatsappConnected)
                        <span class="chip c-green">যুক্ত আছে</span>
                        <span style="font-weight:600">{{ $whatsappDisplayNumber }}</span>
                    @else
                        <span class="chip">যুক্ত হয়নি</span>
                    @endif
                </p>
                <div style="display:flex;flex-direction:column;gap:6px">
                    <label for="wa-phone-id" style="font-weight:600">Phone number ID</label>
                    <input id="wa-phone-id" type="text" wire:model="whatsappPhoneNumberId" class="hs-input" placeholder="Meta অ্যাপ → WhatsApp → Phone number ID" autocomplete="off">
                    @error('whatsappPhoneNumberId')<p style="color:#b91c1c;margin:0">{{ $message }}</p>@enderror
                </div>
                <div style="display:flex;flex-direction:column;gap:6px">
                    <label for="wa-token" style="font-weight:600">Access token</label>
                    <input id="wa-token" type="password" wire:model="whatsappToken" class="hs-input" placeholder="{{ $whatsappTokenSaved ? '•••••••• (সংরক্ষিত আছে)' : 'WhatsApp access token লিখুন' }}" autocomplete="off">
                    @error('whatsappToken')<p style="color:#b91c1c;margin:0">{{ $message }}</p>@enderror
                </div>
                <x-admin.settings-switch label="WhatsApp-এ AI উত্তর" help="WhatsApp মেসেজে AI উত্তর দেবে।" wire:model="whatsappAi" />
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    @if ($whatsappConnected)
                        <button type="button" wire:click="disconnectWhatsApp" wire:confirm="WhatsApp সংযোগ বিচ্ছিন্ন করবেন? WhatsApp-এ AI উত্তর বন্ধ হয়ে যাবে।" class="btn btn-danger btn-sm">Disconnect করুন</button>
                    @else
                        <button type="button" wire:click="verifyWhatsApp" wire:loading.attr="disabled" wire:target="verifyWhatsApp" class="btn btn-primary">যাচাই করে যুক্ত করুন</button>
                    @endif
                </div>
            </x-admin.settings-card>
        </div>

        <x-admin.settings-card title="শুভেচ্ছা বার্তা" sub="নতুন চ্যাটে AI প্রথমে এই বার্তাটি পাঠাবে। খালি রাখলে দোকানের সাধারণ শুভেচ্ছা ব্যবহার হবে।">
            <textarea wire:model="greeting" class="hs-input" rows="3" placeholder="আসসালামু আলাইকুম! আমি FB Ecom Solution IT-এর AI সহকারী বলছি…"></textarea>
        </x-admin.settings-card>

        <x-admin.settings-card title="স্প্যাম কমেন্ট" sub="এই শব্দগুলো থাকা কমেন্ট Page থেকে লুকিয়ে ফেলা হবে, আর AI উত্তর দেবে না। লিংক থাকা কমেন্ট সবসময় লুকানো হয়। শব্দগুলো কমা দিয়ে আলাদা করুন।">
            <input type="text" wire:model="spamWords" class="hs-input" placeholder="যেমন: ফ্রি টাকা, টাকা জিতুন, free money">
            @if ($hidden->isNotEmpty())
                <div style="display:flex;flex-direction:column;gap:8px">
                    <p style="font-weight:600;margin:0">লুকানো কমেন্ট (সর্বশেষ {{ $hidden->count() }}টি)</p>
                    @foreach ($hidden as $h)
                        <div style="display:flex;gap:10px;align-items:flex-start;justify-content:space-between;border:1px solid #e7e5e4;border-radius:8px;padding:10px 12px">
                            <div style="min-width:0">
                                <p style="margin:0;font-weight:600">{{ $h->author_name ?: 'অজানা' }}</p>
                                <p style="margin:0;overflow-wrap:anywhere">{{ $h->text }}</p>
                            </div>
                            <button type="button" wire:click="unhideComment({{ $h->id }})" class="btn btn-outline btn-sm" style="white-space:nowrap">আবার দেখান</button>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-admin.settings-card>

        <x-admin.settings-save-bar />
    </form>
</div>
