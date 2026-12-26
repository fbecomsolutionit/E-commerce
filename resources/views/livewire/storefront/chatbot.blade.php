<div>
    @if ($show)
        <div x-data="chatbotWidget(@js([
            'sessionId' => $sessionId,
            'voiceUrl' => route('chatbot.voice.message'),
            'agentName' => $agentName,
            'ttsProvider' => $tts['provider'],
            'ttsVoice' => $tts['voice'],
            'ttsRate' => $tts['rate'],
            'ttsPitch' => $tts['pitch'],
            'serverStt' => $serverStt,
            'inStockLabel' => __('In stock'),
            'outStockLabel' => __('Out of stock'),
        ]))" x-init="init()">
            {{-- Floating buttons: stacked above the WhatsApp button and the mobile bottom nav. --}}
            <div class="fixed right-4 bottom-36 z-40 flex flex-col gap-3 lg:bottom-24">
                @if ($textEnabled)
                    <button type="button" @click="openChat = !openChat; openCall = false" :aria-expanded="openChat" aria-label="{{ __('Chat with us') }}"
                        class="flex size-12 items-center justify-center rounded-full bg-brand-600 text-white shadow-lg ring-4 ring-white/70 hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600">
                        <x-icon name="chat" class="size-6" />
                    </button>
                @endif
                @if ($voiceEnabled)
                    <button type="button" @click="openCall = !openCall; openChat = false" :aria-expanded="openCall" aria-label="{{ __('Call the AI assistant') }}"
                        class="flex size-12 items-center justify-center rounded-full bg-emerald-600 text-white shadow-lg ring-4 ring-white/70 hover:bg-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
                        <x-icon name="phone" class="size-6" />
                    </button>
                @endif
            </div>

            {{-- Text chat panel --}}
            @if ($textEnabled)
                <div x-show="openChat" x-cloak
                    class="glass-card fixed right-4 bottom-52 z-40 flex h-[min(480px,70vh,calc(100dvh-220px))] w-[calc(100vw-2rem)] max-w-sm flex-col overflow-hidden lg:bottom-40 lg:h-[min(480px,70vh,calc(100dvh-172px))]">
                    <div class="flex items-center justify-between gap-2 bg-brand-600 px-4 py-3 text-white">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold">{{ $agentName }}</p>
                            <p class="text-xs text-white/80">{{ __('AI assistant') }} · {{ __('Online') }}</p>
                        </div>
                        <span class="shrink-0 rounded-full bg-white/20 px-2 py-0.5 text-[11px] font-semibold">AI সহকারী</span>
                        <button type="button" @click="openChat = false" class="shrink-0 rounded-full p-1 hover:bg-white/20" aria-label="{{ __('Close') }}">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        </button>
                    </div>

                    @if ($introDone)
                    <div class="flex-1 space-y-3 overflow-y-auto px-4 py-3" x-ref="chatScroll">
                        @foreach ($messages as $msg)
                            <div wire:key="chat-{{ $loop->index }}" class="flex {{ $msg['role'] === 'user' ? 'justify-end' : 'justify-start' }}">
                                <div class="max-w-[85%] rounded-2xl px-3 py-2 text-sm leading-relaxed whitespace-pre-line {{ $msg['role'] === 'user' ? 'bg-brand-600 text-white' : 'bg-stone-100 text-stone-800' }}">{{ $msg['content'] }}</div>
                            </div>
                            @if (! empty($msg['products']))
                                <div class="space-y-2">
                                    @foreach ($msg['products'] as $p)
                                        <a href="{{ $p['url'] }}" class="flex items-center gap-3 rounded-xl border border-stone-200 bg-white p-2 shadow-sm transition hover:border-brand-300 hover:shadow">
                                            @if (! empty($p['image']))
                                                <img src="{{ $p['image'] }}" alt="{{ $p['name'] }}" class="size-14 shrink-0 rounded-lg object-cover">
                                            @endif
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-sm font-semibold text-stone-800">{{ $p['name'] }}</span>
                                                <span class="block text-sm font-bold text-brand-700">{{ $p['price'] }}</span>
                                                <span class="block text-xs {{ ($p['in_stock'] ?? true) ? 'text-emerald-600' : 'text-red-600' }}">{{ ($p['in_stock'] ?? true) ? __('In stock') : __('Out of stock') }}</span>
                                            </span>
                                            <svg class="size-4 shrink-0 text-stone-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6" /></svg>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        @endforeach
                        <div wire:loading wire:target="send,quickReply" class="flex justify-start">
                            <div class="rounded-2xl bg-stone-100 px-3 py-2 text-sm text-stone-500">{{ __('Typing…') }}</div>
                        </div>
                    </div>

                    <div class="border-t border-stone-100 px-3 pt-2">
                        <div class="flex gap-2 overflow-x-auto pb-2">
                            <button type="button" wire:click="quickReply('ডেলিভারি চার্জ কত?')" class="glass-chip shrink-0 px-3 py-1 text-xs text-stone-700 hover:bg-white/90">ডেলিভারি চার্জ কত?</button>
                            <button type="button" wire:click="quickReply('অর্ডার করতে চাই')" class="glass-chip shrink-0 px-3 py-1 text-xs text-stone-700 hover:bg-white/90">অর্ডার করতে চাই</button>
                        </div>
                        <form wire:submit="send" class="flex gap-2 pb-3">
                            <label for="chatbot-input" class="sr-only">{{ __('Write your message') }}</label>
                            <input id="chatbot-input" type="text" wire:model="input" maxlength="500" autocomplete="off"
                                class="hs-input min-w-0 flex-1" placeholder="{{ __('Write your message…') }}">
                            <button type="submit" class="hs-btn-primary shrink-0 px-4" wire:loading.attr="disabled" wire:target="send">{{ __('Send') }}</button>
                        </form>
                        <p class="pb-2 text-center text-[11px] text-stone-400">{{ __('This is an AI assistant, not a real person.') }}</p>
                    </div>
                    @else
                        @include('livewire.storefront.chatbot-intro', ['submitLabel' => 'চ্যাট শুরু করুন'])
                    @endif
                </div>
            @endif

            {{-- Voice call panel (browser voice, not a telephone call) --}}
            @if ($voiceEnabled)
                <div x-show="openCall" x-cloak
                    class="glass-card fixed right-4 bottom-52 z-40 flex h-[min(480px,70vh,calc(100dvh-220px))] w-[calc(100vw-2rem)] max-w-sm flex-col overflow-hidden lg:bottom-40 lg:h-[min(480px,70vh,calc(100dvh-172px))]">
                    <div class="flex items-center justify-between gap-2 bg-emerald-600 px-4 py-3 text-white">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold">{{ $agentName }} · {{ __('Voice call') }}</p>
                            <p class="text-xs text-white/80">{{ __('Internet voice call — not a telephone call') }}</p>
                        </div>
                        <span class="shrink-0 rounded-full bg-white/20 px-2 py-0.5 text-[11px] font-semibold">AI সহকারী</span>
                        <button type="button" @click="endCall()" class="shrink-0 rounded-full p-1 hover:bg-white/20" aria-label="{{ __('End call') }}">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        </button>
                    </div>

                    @if ($introDone)
                    <div class="flex-1 space-y-3 overflow-y-auto px-4 py-3" x-ref="callScroll">
                        <template x-for="(line, i) in lines" :key="i">
                            <div>
                                <div class="flex" :class="line.who === 'you' ? 'justify-end' : 'justify-start'">
                                    <div class="max-w-[85%] rounded-2xl px-3 py-2 text-sm leading-relaxed whitespace-pre-line"
                                        :class="line.who === 'you' ? 'bg-emerald-600 text-white' : 'bg-stone-100 text-stone-800'"
                                        x-text="line.text"></div>
                                </div>
                                <template x-if="line.products && line.products.length">
                                    <div class="mt-2 space-y-2">
                                        <template x-for="p in line.products" :key="p.slug">
                                            <a :href="p.url" class="flex items-center gap-3 rounded-xl border border-stone-200 bg-white p-2 shadow-sm transition hover:border-emerald-300 hover:shadow">
                                                <template x-if="p.image"><img :src="p.image" :alt="p.name" class="size-14 shrink-0 rounded-lg object-cover"></template>
                                                <span class="min-w-0 flex-1">
                                                    <span class="block truncate text-sm font-semibold text-stone-800" x-text="p.name"></span>
                                                    <span class="block text-sm font-bold text-emerald-700" x-text="p.price"></span>
                                                    <span class="block text-xs" :class="p.in_stock === false ? 'text-red-600' : 'text-emerald-600'" x-text="p.in_stock === false ? cfg.outStockLabel : cfg.inStockLabel"></span>
                                                </span>
                                                <svg class="size-4 shrink-0 text-stone-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6" /></svg>
                                            </a>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <p x-show="lines.length === 0" class="text-sm text-stone-500">{{ __('Tap the mic and speak — ask about a product or say "I want to order".') }}</p>
                        <p x-show="status" class="text-center text-xs font-medium text-stone-500" x-text="status"></p>
                    </div>

                    <div class="border-t border-stone-100 px-4 py-3">
                        <div class="flex items-center justify-center gap-4">
                            <button type="button" @click="toggleMute()" :aria-label="muted ? '{{ __('Unmute') }}' : '{{ __('Mute') }}'"
                                class="flex size-11 items-center justify-center rounded-full border border-stone-200 text-stone-600 hover:bg-stone-100"
                                :class="muted && 'bg-stone-200'">
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75 19.5 12m0 0 2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6 4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.59-.79-1.59-1.77V9.24c0-.99.71-1.78 1.59-1.78h5.52Z" /></svg>
                            </button>
                            <button type="button" @click="toggleMic()" :aria-label="listening ? '{{ __('Stop listening') }}' : '{{ __('Tap to talk') }}'"
                                class="flex size-16 items-center justify-center rounded-full text-white shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600"
                                :class="listening ? 'bg-red-600' : 'bg-emerald-600 hover:bg-emerald-700'">
                                <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 0 0 6-6v-1.5m-6 7.5a6 6 0 0 1-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 0 0 3-3V4.5a3 3 0 1 0-6 0v8.25a3 3 0 0 0 3 3Z" /></svg>
                            </button>
                            <button type="button" @click="endCall()" class="flex size-11 items-center justify-center rounded-full bg-red-600 text-white hover:bg-red-700" :aria-label="__('End call')">
                                <x-icon name="phone" class="size-5 rotate-[135deg]" />
                            </button>
                        </div>
                        <p class="pt-3 text-center text-[11px] text-stone-400">{{ __('This is an AI assistant, not a real person.') }} {{ __('A microphone is needed.') }}</p>
                    </div>
                    @else
                        @include('livewire.storefront.chatbot-intro', ['submitLabel' => 'কল শুরু করুন'])
                    @endif
                </div>
            @endif
        </div>

        <script>
        function chatbotWidget(cfg) {
            const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
            return {
                openChat: false,
                openCall: false,
                listening: false,
                muted: false,
                status: '',
                lines: [],
                recognition: null,
                recorder: null,
                stream: null,
                audio: null,
                init() {
                    // Speech synthesis voices load late in some browsers; warm them up.
                    if ('speechSynthesis' in window) window.speechSynthesis.getVoices();
                },
                addLine(who, text, products = []) {
                    this.lines.push({ who, text, products });
                    this.$nextTick(() => { const el = this.$refs.callScroll; if (el) el.scrollTop = el.scrollHeight; });
                },
                async toggleMic() {
                    if (this.listening) { this.stopListening(); return; }
                    if (SR) { this.listenBrowser(); return; }
                    if (cfg.serverStt) { await this.recordServer(); return; }
                    this.status = '{{ __('Voice is not available in this browser. Please type in the chat instead.') }}';
                },
                listenBrowser() {
                    const rec = new SR();
                    this.recognition = rec;
                    rec.lang = 'bn-BD';
                    rec.interimResults = false;
                    rec.maxAlternatives = 1;
                    this.listening = true;
                    this.status = '{{ __('Listening…') }}';
                    rec.onresult = (e) => {
                        const text = e.results[0][0].transcript || '';
                        this.stopListening();
                        if (text.trim() !== '') this.handleHeard(text.trim());
                    };
                    rec.onerror = (e) => {
                        this.stopListening();
                        this.status = e.error === 'not-allowed'
                            ? '{{ __('Please allow the microphone, then try again.') }}'
                            : '{{ __('Could not hear you — please try again.') }}';
                    };
                    rec.onend = () => { this.listening = false; if (this.status === '{{ __('Listening…') }}') this.status = ''; };
                    try { rec.start(); } catch (e) { this.listening = false; this.status = '{{ __('Could not start the microphone.') }}'; }
                },
                stopListening() {
                    this.listening = false;
                    if (this.recognition) { try { this.recognition.stop(); } catch (e) {} this.recognition = null; }
                    if (this.recorder && this.recorder.state !== 'inactive') { try { this.recorder.stop(); } catch (e) {} }
                    if (this.stream) { this.stream.getTracks().forEach(t => t.stop()); this.stream = null; }
                },
                async recordServer() {
                    try {
                        this.stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    } catch (e) {
                        this.status = '{{ __('Please allow the microphone, then try again.') }}';
                        return;
                    }
                    const chunks = [];
                    this.recorder = new MediaRecorder(this.stream);
                    this.recorder.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
                    this.recorder.onstop = async () => {
                        this.stopListening();
                        const blob = new Blob(chunks, { type: this.recorder.mimeType || 'audio/webm' });
                        const fd = new FormData();
                        fd.append('audio', blob, 'voice.webm');
                        this.status = '{{ __('Thinking…') }}';
                        try {
                            const res = await fetch(cfg.voiceUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'X-Requested-With': 'XMLHttpRequest' }, body: fd, credentials: 'same-origin' });
                            const data = await res.json();
                            this.status = '';
                            if (data.transcript) this.addLine('you', data.transcript);
                            if (data.reply) { this.addLine('ai', data.reply, data.products || []); this.speakOrPlay(data); }
                            if (data.error === 'not_heard') this.status = '{{ __('Could not hear you — please try again.') }}';
                        } catch (e) { this.status = '{{ __('Something went wrong — please try again.') }}'; }
                        Livewire.dispatch('chatbot-refresh');
                    };
                    this.listening = true;
                    this.status = '{{ __('Listening… tap again to stop') }}';
                    this.recorder.start();
                },
                async handleHeard(text) {
                    this.addLine('you', text);
                    this.status = '{{ __('Thinking…') }}';
                    try {
                        // Through the voice endpoint (not the text one): the
                        // turn is recorded as a voice turn, and the reply
                        // carries server TTS audio when one is configured.
                        const res = await fetch(cfg.voiceUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ transcript: text }), credentials: 'same-origin' });
                        const data = await res.json();
                        this.status = '';
                        if (data.reply) { this.addLine('ai', data.reply, data.products || []); this.speakOrPlay(data); }
                    } catch (e) { this.status = '{{ __('Something went wrong — please try again.') }}'; }
                    Livewire.dispatch('chatbot-refresh');
                },
                speakOrPlay(data) {
                    if (this.muted) return;
                    if (data.audio) {
                        if (this.audio) this.audio.pause();
                        this.audio = new Audio('data:' + (data.audio_mime || 'audio/mpeg') + ';base64,' + data.audio);
                        this.audio.play().catch(() => {});
                        return;
                    }
                    // No server audio (server TTS off, or it failed): the
                    // browser speaks instead of staying silent.
                    if ('speechSynthesis' in window) this.speakBrowser(data.reply || '');
                },
                speakBrowser(text) {
                    window.speechSynthesis.cancel();
                    const u = new SpeechSynthesisUtterance(text);
                    u.lang = 'bn-BD';
                    u.rate = parseFloat(cfg.ttsRate) || 1;
                    u.pitch = parseFloat(cfg.ttsPitch) || 1;
                    const voices = window.speechSynthesis.getVoices();
                    const wanted = (cfg.ttsVoice || '').toLowerCase();
                    const voice = voices.find(v => wanted && v.name.toLowerCase().includes(wanted))
                        || voices.find(v => (v.lang || '').toLowerCase().startsWith('bn'))
                        || voices.find(v => (v.lang || '').toLowerCase().startsWith('en'));
                    if (voice) u.voice = voice;
                    window.speechSynthesis.speak(u);
                },
                toggleMute() {
                    this.muted = !this.muted;
                    if (this.muted) {
                        if ('speechSynthesis' in window) window.speechSynthesis.cancel();
                        if (this.audio) this.audio.pause();
                    }
                },
                endCall() {
                    this.stopListening();
                    this.muted = false;
                    if ('speechSynthesis' in window) window.speechSynthesis.cancel();
                    if (this.audio) this.audio.pause();
                    this.openCall = false;
                    this.status = '';
                    Livewire.dispatch('chatbot-refresh');
                },
            };
        }
        </script>
    @endif
</div>
