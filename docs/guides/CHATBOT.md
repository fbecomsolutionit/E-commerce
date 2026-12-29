# Chatbot: AI chat + voice call on the shop

A floating chat button and a phone button sit at the bottom-right of every
storefront page. Customers can type to the shop's AI assistant or tap the
phone button and talk to it by voice. The assistant answers questions from
the shop's own products, prices and stock, suggests products, and takes
cash-on-delivery orders — name, phone, address and district — right in the
chat. Orders go through the normal checkout order flow, with the same fraud
check as the website.

> **Plain truth first:** Muse (the AI that built this feature) does **not**
> run live inside the shop. The chatbot's brain is the API key the owner
> pastes in below — by default the **free Groq Cloud** key. Without a key
> the widget still works: it answers from the catalogue with keyword
> replies and can still take COD orders.

## Set up (5 minutes, free)

1. Make a free account at [console.groq.com](https://console.groq.com) and
   create an API key. **No card is needed** for the Free plan.
2. In FB Ecom Solution IT go to **Admin → Settings → AI assistant → Chatbot**,
   paste the key into **API key (free Groq)**, and press **Save**.
3. Turn **Widget on / off** on. The chat and call buttons appear on the
   shop immediately (the widget checks the toggles on every page load).
4. Optional: change the **agent name** (empty = shop name + " সহকারী"),
   the **greeting**, and the **tone**. The agent introduces itself by that
   name in chat and voice.

The key is stored encrypted in the database, never shown back in full, and
never sent to the browser. If the API address changes, the saved key is
cleared automatically so a key is never sent to a different service.

### Free limits (Groq, checked December 2026)

The free Groq plan allows, per model: **10 requests a minute, 100 requests
a day, 8,000 tokens a minute, 200,000 tokens a day**. The default model is
`openai/gpt-oss-20b` (fast); the stronger free option is
`openai/gpt-oss-120b` — just change the **Model** field. When the allowance
runs out the API answers HTTP 429 and the bot tells the customer, in Bangla,
"এখন অনেকেই কথা বলছে, একটু পরে আবার চেষ্টা করুন" ("many people are
talking right now, please try again in a bit") and answers the question
with the keyword fallback instead. Groq's limits change from time to time —
the exact numbers for your account are on the Limits page in the Groq
console. A paid Groq plan, or any other OpenAI-compatible provider, works
by changing the **API address** and **Model** fields (Gemini's API is not
OpenAI-compatible, so it is not a setting here).

## Voice call — how it works

The call button is **browser voice, not a telephone call**. The customer
needs a microphone and internet; nobody's phone rings and no phone line is
used. The call panel shows a live transcript of what the customer said and
what the AI replied, a mic button (tap to talk), speaker/mute, and an
end-call button.

- **Listening and speaking are free by default:** the customer's browser
  listens (SpeechRecognition) and speaks the reply (speechSynthesis).
  No key is needed for this path, and it works in Chrome and Edge.
- **Fallback:** browsers without speech recognition record a short clip
  and send it to the server, which transcribes it with Whisper
  (`whisper-large-v3-turbo`) through the same Groq key. So a Groq key is
  only needed for voice on browsers that cannot listen by themselves.
- **Voice choice, rate and pitch** in the Voice card control the browser
  voice (a partial voice-name match, e.g. a Bangla voice) and how fast and
  high it speaks. Choose **Server text-to-speech endpoint** instead only if
  you have a TTS service — then its address, key and voice are needed.
- If voice is switched off, or the browser has no microphone permission,
  the panel says so plainly and offers the text chat instead. Voice never
  pretends to work when it cannot.

## The agent: human-like, but never a human

- The agent's **name**, **tone** (warm / formal / playful — warm means
  natural spoken Bangla, short sentences, like a helpful shopkeeper),
  **speaking rate** and **pitch** are all set in Settings → Chatbot.
  The agent introduces itself by name in chat and voice, and the widget
  header shows the name.
- **Honesty rule:** the widget always carries a small visible
  **"AI সহকারী"** label, and says under the chat box "এটি একজন AI
  সহকারী, আসল মানুষ নয়।" ("This is an AI assistant, not a real
  person."). Human-like tone, but customers are never tricked into
  thinking it is a real person.

## Orders: cash on delivery, through the normal flow

- The bot only sells **cash on delivery**. It collects the product and
  quantity, name, phone, address and district, reads the total back, and
  only places the order after the customer confirms.
- The order is created by the same order service the checkout page uses
  (`AgentShop::order` → `PlaceOrder`): prices and stock are re-read from
  the database, the phone is validated the same way as checkout, and the
  order source is saved as **chatbot** (shown in Admin → Orders as
  "AI agent · {agent name} (shop chatbot)"). **Agent orders must be
  enabled** (Settings → Agents → "Take orders") — the chatbot uses the
  same switch, so turning that off stops bot orders too.
- **Fraud check / OTP:** if the fraud check asks for a verification code,
  the bot tells the customer an SMS code was sent and waits for the
  6-digit code in the chat. When the code is given, the same order is
  finished — it is not placed twice.
- A wrong phone number, unknown district or out-of-stock product is
  caught by the same checks as checkout, and the bot asks again instead
  of guessing.

## How the bot learns (no model training)

Nothing is trained. The bot reads **live shop data at answer time**:

- **Products, prices, stock, categories, pages, delivery and payment
  settings** are read through the same tools the chat uses, so a new
  product or a price change is known automatically. An hourly scheduled
  job (`fbecomsolutionit:chatbot-sync`, in `routes/console.php`) rebuilds the
  cached shop-knowledge snapshot; the snapshot is cached for one hour,
  and the next chat after it expires rebuilds it.
- **Knowledge (Admin → Chatbot knowledge):** the owner can add Q&A pairs
  and shop facts ("Do you deliver to Khulna? — Yes, 2–3 days"). In the
  keyword path the bot checks these first, before anything else; when the
  AI answers, they are part of its instructions, so it answers from them too.
- **Learning list ("শেখার তালিকা"):** questions the bot could not answer
  are logged there with how many times they were asked. The owner adds
  the missing answer from the list, and the question is marked resolved.
  The bot never invents a price, stock level or policy it does not know.

## Super-admin on / off

- **Settings → Chatbot → Widget on / off** is the master toggle. When it
  is **off**: no chat button and no call button appear anywhere on the
  storefront, and the chat/voice endpoints answer "disabled". Under it are
  separate toggles for **Text chat** and **Voice call**.
- Only users with the manage-settings permission (super admin) can change
  these settings. The toggle takes effect immediately — the widget checks
  the flags on every storefront page load, and the settings cache is
  flushed on save.
- **Limits:** 20 messages per customer per day by default, and a monthly
  cap on AI answers (default 1,000). After a cap the bot falls back to
  keyword answers. Set a limit to 0 to remove it.

## Reading the chats

- **Admin → Chatbot chats** lists every text and voice chat (newest
  first), with the customer name/phone when given, and which chats
  produced an order (linked to the order). Click a chat to read it.
- Chats are stored per browser session in `chatbot_conversations` and
  `chatbot_messages`; knowledge in `chatbot_knowledge`; unanswered
  questions in `chatbot_unanswered_questions`.

## What it does not do

- It is not a telephone call, not a Messenger/WhatsApp reply bot, and it
  cannot touch the owner's computer. Those need separate integrations.
- It does not know anything the shop does not: no invented prices, stock,
  delivery charges or policies. If it does not know, it says so and offers
  the shop phone number.
- It cannot place an order without the customer confirming the total, and
  it never takes payment — COD only.
