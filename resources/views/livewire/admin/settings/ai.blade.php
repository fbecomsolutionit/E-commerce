<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">AI assistant</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Assistant">
                    <x-admin.settings-switch label="Show the assistant on the shop" help="Answers from your products and policies only" wire:model="showOnShop" />
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Provider" for="ai-provider" error="provider">
                            <select id="ai-provider" class="input" wire:model.live="provider">
                                @foreach ($providers as $key => $label)<option value="{{ $key }}" wire:key="aip-{{ $key }}">{{ $label }}</option>@endforeach
                            </select>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Tone" for="ai-tone" error="tone">
                            <select id="ai-tone" class="input" wire:model="tone">
                                @foreach ($tones as $key => $label)<option value="{{ $key }}" wire:key="ait-{{ $key }}">{{ $label }}</option>@endforeach
                            </select>
                        </x-admin.settings-field>
                    </div>
                    @if (in_array($provider, ['anthropic', 'openai_compatible'], true))
                        <x-admin.settings-field label="API key" for="ai-key" error="apiKey">
                            <input id="ai-key" class="input" type="password" wire:model="apiKey" autocomplete="off" placeholder="{{ $keySaved ? '•••••••• saved — type to replace' : '' }}">
                        </x-admin.settings-field>
                        @if ($keySaved)<div><button type="button" wire:click="removeKey" wire:confirm="Remove the saved key? The assistant will turn off." class="btn btn-danger btn-sm">Remove saved key</button></div>@endif
                    @endif
                    <x-admin.settings-field label="Extra instructions" for="ai-notes" error="instructions">
                        <textarea id="ai-notes" class="input" rows="3" wire:model="instructions" maxlength="500" placeholder="e.g. Suggest our gift boxes for presents."></textarea>
                    </x-admin.settings-field>
                    {{-- Extras: model and API address for the chosen provider, and what it costs. --}}
                    @if (in_array($provider, ['anthropic', 'openai_compatible'], true))
                        <x-admin.settings-field label="Model" for="ai-model" error="model" :help="$provider === 'anthropic' ? 'Leave empty for '.$defaultModel.'. You can enter another Claude model id to lower cost.' : null">
                            <input id="ai-model" class="input" type="text" wire:model="model" placeholder="{{ $provider === 'anthropic' ? $defaultModel : 'model name from your provider' }}">
                        </x-admin.settings-field>
                    @endif
                    @if ($provider === 'openai_compatible')
                        <x-admin.settings-field label="API address" for="ai-base" error="baseUrl">
                            <input id="ai-base" class="input" type="url" wire:model="baseUrl" placeholder="https://api.example.com/v1">
                        </x-admin.settings-field>
                    @endif
                    <p class="help">Your products are found in your own database first; the AI only chooses among them and explains why. Prices, stock and delivery always come from your shop. Each answer costs a little with your AI provider; answers are reused for 6 hours.</p>
                </x-admin.settings-card>

                {{-- Extra: try a question once a provider is set up. --}}
                @if ($ready)
                    <x-admin.settings-card title="Try it">
                        <div style="display:flex;gap:12px;flex-wrap:wrap">
                            <input type="text" wire:model="testQuestion" class="input" style="flex:1 1 220px;min-width:0" aria-label="Test question" wire:keydown.enter.prevent="test">
                            <button type="button" wire:click="test" class="btn btn-outline" wire:loading.attr="disabled" wire:target="test">Ask</button>
                        </div>
                        @error('testQuestion')<p class="err">{{ $message }}</p>@enderror
                        @if ($testResult)<div class="banner-note" role="status">{{ $testResult }}</div>@endif
                    </x-admin.settings-card>
                @endif

                {{-- Storefront chatbot: text chat + voice call widget. --}}
                <x-admin.settings-card title="Chatbot (storefront chat + voice call)">
                    <x-admin.settings-switch label="Widget on / off" help="Master toggle. Off hides the chat and call buttons everywhere and disables the chat/voice endpoints." wire:model="chatbotEnabled" />
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-switch label="Text chat" wire:model="chatbotTextEnabled" />
                        <x-admin.settings-switch label="Voice call" wire:model="chatbotVoiceEnabled" />
                    </div>
                    <x-admin.settings-field label="Agent name" for="cb-name" error="chatbotName" :help="'Empty = '.$defaultChatbotName.'. The agent introduces itself by this name.'">
                        <input id="cb-name" class="input" type="text" wire:model="chatbotName" maxlength="60" placeholder="{{ $defaultChatbotName }}">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Greeting" for="cb-greeting" error="chatbotGreeting" help="First message in the chat. Empty = built-in greeting.">
                        <textarea id="cb-greeting" class="input" rows="2" wire:model="chatbotGreeting" maxlength="300"></textarea>
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Tone" for="cb-tone" error="chatbotTone">
                        <select id="cb-tone" class="input" wire:model="chatbotTone">
                            <option value="warm">Warm — friendly, like a helpful shopkeeper</option>
                            <option value="formal">Formal</option>
                            <option value="playful">Playful</option>
                        </select>
                    </x-admin.settings-field>
                    <x-admin.settings-field label="API key (free Groq)" for="cb-key" error="chatbotApiKey" help="Sign up free at console.groq.com (no card) and paste the key here.">
                        <input id="cb-key" class="input" type="password" wire:model="chatbotApiKey" autocomplete="off" placeholder="{{ $chatbotKeySaved ? '•••••••• saved — type to replace' : '' }}">
                    </x-admin.settings-field>
                    @if ($chatbotKeySaved)<div><button type="button" wire:click="removeChatbotKey('api')" wire:confirm="Remove the saved chatbot key? The bot will fall back to keyword answers." class="btn btn-danger btn-sm">Remove saved key</button></div>@endif
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Model" for="cb-model" error="chatbotModel" help="Free: openai/gpt-oss-20b. Stronger free option: openai/gpt-oss-120b.">
                            <input id="cb-model" class="input" type="text" wire:model="chatbotModel">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="API address" for="cb-base" error="chatbotBaseUrl" help="OpenAI-compatible endpoint. Change it to use another provider.">
                            <input id="cb-base" class="input" type="url" wire:model="chatbotBaseUrl">
                        </x-admin.settings-field>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Chat messages per customer per day" for="cb-daily" error="chatbotDailyLimit">
                            <input id="cb-daily" class="input" type="text" inputmode="numeric" wire:model="chatbotDailyLimit">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Maximum AI answers per month" for="cb-limit" error="chatbotMonthlyLimit" :help="'0 = no limit. Used this month: '.$chatbotCalls.' of '.$chatbotMonthlyLimit.'. Groq’s free cap (100/day) binds first.'">
                            <input id="cb-limit" class="input" type="number" min="0" wire:model="chatbotMonthlyLimit">
                        </x-admin.settings-field>
                    </div>
                    <p class="help">Without a key the bot still works: it answers from your catalogue and settings with keyword replies and can take cash-on-delivery orders. With a key it answers in natural Bangla and can also sell by voice. The widget always shows an “AI সহকারী” label — customers are never tricked into thinking it is a real person. Read the chats in <a href="{{ route('admin.chatbot.conversations') }}">Chatbot chats</a> and teach it new answers in <a href="{{ route('admin.chatbot.knowledge') }}">Chatbot knowledge</a>.</p>
                </x-admin.settings-card>

                <x-admin.settings-card title="Voice call">
                    <p class="help">Browser voice: the customer taps the phone button, speaks, and the browser listens and answers out loud. No telephone line — a microphone is needed. Listening and speaking use the browser itself (free, no key); the Groq key below is only the fallback for browsers without speech recognition.</p>
                    <x-admin.settings-field label="Speech-to-text address" for="cb-stt-url" error="chatbotSttUrl" help="Empty = same as the chat API address.">
                        <input id="cb-stt-url" class="input" type="url" wire:model="chatbotSttUrl" placeholder="https://api.groq.com/openai/v1">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Speech-to-text key" for="cb-stt-key" error="chatbotSttApiKey" help="Empty = same as the chat API key.">
                        <input id="cb-stt-key" class="input" type="password" wire:model="chatbotSttApiKey" autocomplete="off" placeholder="{{ $chatbotSttKeySaved ? '•••••••• saved — type to replace' : '' }}">
                    </x-admin.settings-field>
                    @if ($chatbotSttKeySaved)<div><button type="button" wire:click="removeChatbotKey('stt')" wire:confirm="Remove the saved speech-to-text key?" class="btn btn-danger btn-sm">Remove saved key</button></div>@endif
                    <x-admin.settings-field label="Speech-to-text model" for="cb-stt-model" error="chatbotSttModel">
                        <input id="cb-stt-model" class="input" type="text" wire:model="chatbotSttModel">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Voice answers" for="cb-tts-provider" error="chatbotTtsProvider">
                        <select id="cb-tts-provider" class="input" wire:model="chatbotTtsProvider">
                            <option value="browser">Browser voice (free, no key)</option>
                            <option value="server">Server text-to-speech endpoint</option>
                        </select>
                    </x-admin.settings-field>
                    @if ($chatbotTtsProvider === 'server')
                        <x-admin.settings-field label="Text-to-speech address" for="cb-tts-url" error="chatbotTtsUrl">
                            <input id="cb-tts-url" class="input" type="url" wire:model="chatbotTtsUrl">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Text-to-speech key" for="cb-tts-key" error="chatbotTtsApiKey" help="Empty = same as the chat API key.">
                            <input id="cb-tts-key" class="input" type="password" wire:model="chatbotTtsApiKey" autocomplete="off" placeholder="{{ $chatbotTtsKeySaved ? '•••••••• saved — type to replace' : '' }}">
                        </x-admin.settings-field>
                        @if ($chatbotTtsKeySaved)<div><button type="button" wire:click="removeChatbotKey('tts')" wire:confirm="Remove the saved text-to-speech key?" class="btn btn-danger btn-sm">Remove saved key</button></div>@endif
                        <x-admin.settings-field label="Text-to-speech model" for="cb-tts-model" error="chatbotTtsModel" help="Groq: canopylabs/orpheus-v1-english. OpenAI: tts-1.">
                            <input id="cb-tts-model" class="input" type="text" wire:model="chatbotTtsModel">
                        </x-admin.settings-field>
                    @endif
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Voice" for="cb-tts-voice" error="chatbotTtsVoice" help="Browser voice name (partial match) or server voice id. Empty = browser default.">
                            <input id="cb-tts-voice" class="input" type="text" wire:model="chatbotTtsVoice">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Speaking rate" for="cb-tts-rate" error="chatbotTtsRate" help="0.5–2. 1 = normal.">
                            <input id="cb-tts-rate" class="input" type="text" inputmode="decimal" wire:model="chatbotTtsRate">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Pitch" for="cb-tts-pitch" error="chatbotTtsPitch" help="0–2. 1 = normal.">
                            <input id="cb-tts-pitch" class="input" type="text" inputmode="decimal" wire:model="chatbotTtsPitch">
                        </x-admin.settings-field>
                    </div>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Limits">
                    <x-admin.settings-field label="Messages per customer per day" for="ai-daily" error="dailyLimit">
                        <input id="ai-daily" class="input" type="text" inputmode="numeric" wire:model="dailyLimit">
                    </x-admin.settings-field>
                    <x-admin.settings-switch label="Hand over to WhatsApp for orders" :help="$whatsappSet ? null : 'Add a WhatsApp number in Business settings first.'" wire:model="whatsappHandover" />
                    <div class="banner-note"><svg class="i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path></svg><span>The assistant never places orders or shares customer data.</span></div>
                    {{-- Extra: monthly cost cap. --}}
                    <x-admin.settings-field label="Maximum AI answers per month" for="ai-limit" error="monthlyLimit" help="0 = no limit. Used this month: {{ $used }}. After the limit, shoppers get plain search matches.">
                        <input id="ai-limit" class="input" type="number" min="0" wire:model="monthlyLimit">
                    </x-admin.settings-field>
                    <p class="help">Daily messages are counted per internet connection; 0 = no daily limit. “You may also like” on product pages works without AI.</p>
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
