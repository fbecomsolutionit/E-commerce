# Social media: Facebook + WhatsApp AI replies

Facebook Page-এর কমেন্ট, Messenger মেসেজ আর WhatsApp মেসেজে দোকানের AI
সহকারী নিজে উত্তর দেয় — দোকানের পণ্য, দাম, স্টক আর অর্ডারের তথ্য দিয়ে।
উত্তর দেওয়ার সময় AI নিজেকে সবসময় AI সহকারী বলে পরিচয় দেয়, কখনো
মানুষ বলে না। অর্ডার নিলে সেটা ওয়েবসাইটের চ্যাটবটের মতোই ক্যাশ অন
ডেলিভারি অর্ডার হয়।

> **Plain truth first:** এই ফিচার শুধু Facebook আর WhatsApp-এ কাজ করে —
> Instagram, TikTok বা YouTube নয়। আর ব্যক্তিগত WhatsApp নম্বর যুক্ত করা
> যায় না — **WhatsApp Business নম্বর** লাগবে (Meta-র WhatsApp Cloud API
> দিয়ে চলে)। মেসেজ পড়া আর উত্তর দেওয়ার জন্য একটি Meta অ্যাপ লাগবে —
> নিচের ধাপগুলো অনুসরণ করুন।

## Set up (10–15 মিনিট)

1. **Meta অ্যাপ বানান** — [developers.facebook.com](https://developers.facebook.com)-এ
   গিয়ে একটি অ্যাপ বানান (বিনামূল্যে)। অ্যাপে **Messenger** আর **WhatsApp**
   প্রোডাক্ট যোগ করুন।
2. **App ID আর App Secret বসান** — দোকানে **Admin → Settings → Social media**
   পেজে গিয়ে উপরের “Meta অ্যাপ” অংশে App ID আর App Secret লিখে Save চাপুন।
3. **Webhook বসান** — একই পেজে দেখানো Facebook webhook ঠিকানা আর Verify token
   অ্যাপের Webhooks অংশে বসান (WhatsApp-এর Webhook অংশেও একই ঠিকানা)।
   আর Facebook লগইনের জন্য দেখানো “ফিরতি ঠিকানা” অ্যাপের **Valid OAuth
   Redirect URIs**-এ বসান।
4. **Facebook Connect করুন** — Facebook কার্ডের **Connect করুন** চাপুন,
   Facebook-এ লগইন করুন। একাধিক Page থাকলে কোন Page যুক্ত করবেন তা বেছে নিন।
   টোকেন কপি-পেস্ট করতে হবে না — সব সার্ভারে হয়।
5. **WhatsApp যুক্ত করুন** — Meta অ্যাপের WhatsApp অংশ থেকে **Phone number ID**
   আর **Access token** নিয়ে WhatsApp কার্ডে বসিয়ে **যাচাই করে যুক্ত করুন**
   চাপুন। নম্বরটি ঠিক থাকলে সঙ্গে সঙ্গে যুক্ত হয়ে যাবে।
6. **পরীক্ষা করুন** — নিজের Facebook Page-এ একটি কমেন্ট লিখুন, Messenger-এ
   একটি মেসেজ পাঠান, আর WhatsApp নম্বরে একটি মেসেজ পাঠান। প্রতিটিতে AI
   উত্তর দেওয়ার কথা। তারপর **Admin → Chatbot chats**-এ গিয়ে দেখুন
   চ্যাটগুলো এসেছে কি না।

## What each part does

- **Facebook কার্ড** — Page পোস্টের কমেন্ট আর Messenger মেসেজে AI উত্তর দেয়।
  দুটি আলাদা সুইচ আছে: “Page কমেন্টে AI উত্তর” আর “Messenger-এ AI উত্তর” —
  বন্ধ করলেই সঙ্গে সঙ্গে বন্ধ হয়।
- **WhatsApp কার্ড** — WhatsApp মেসেজে AI উত্তর দেয়। সুইচ একটাই:
  “WhatsApp-এ AI উত্তর”।
- **শুভেচ্ছা বার্তা** — নতুন চ্যাটে AI প্রথমে এই বার্তাটি পাঠায়। খালি রাখলে
  দোকানের সাধারণ শুভেচ্ছা (“আসসালামু আলাইকুম, আমি … AI সহকারী…”) ব্যবহার হয়।
- **স্প্যাম কমেন্ট** — লিংক থাকা কমেন্ট সবসময় Page থেকে লুকিয়ে ফেলা হয়,
  আর AI উত্তর দেয় না। নিচের শব্দের তালিকায় থাকা শব্দ মিললেও একই কাজ হয় —
  তালিকাটি আপনি বদলাতে পারবেন। লুকানো কমেন্ট একই পেজে দেখা যায়, ভুল হলে
  “আবার দেখান” চাপুন।
- **আজকের হিসাব** — আজ কত মেসেজ এসেছে, AI কতগুলোর উত্তর দিয়েছে, আর চ্যাট
  থেকে কত অর্ডার হয়েছে।
- **ইনবক্স (Admin → Chatbot chats)** — Facebook আর WhatsApp-এর সব চ্যাট
  এক জায়গায়, নতুনটা উপরে। “মানুষ চাইছে” লেখা চ্যাট সবার উপরে থাকে। চ্যাট
  খুলে পুরো কথোপকথন পড়া যায়, আর কর্মী নিজে উত্তর লিখে পাঠাতে পারে —
  উত্তরটি Facebook/WhatsApp-এই যায়। কর্মী উত্তর দিলে ওই চ্যাটে AI বন্ধ
  হয়ে যায়; “AI আবার চালু করুন” চাপলে আবার চালু হয়।
- **মানুষের সাথে কথা বলা** — কাস্টমার “মানুষের সাথে কথা বলব” (বা কাছাকাছি
  কথা) লিখলে AI সঙ্গে সঙ্গে থেমে যায়, চ্যাটটি “মানুষ চাইছে” হয়, আর
  কর্মীদের Telegram গ্রুপে একটি বার্তা যায় — কাস্টমারের **নাম, ফোন নম্বর,
  কোন চ্যানেল (Facebook/WhatsApp/ওয়েবসাইট)**, আর চ্যাটটি খোলার লিংক-সহ —
  যাতে কর্মী সরাসরি ফোন করে ফিরতে পারে। ফোন নম্বর না দেওয়া থাকলে বার্তায়
  “ফোন নম্বর দেয়নি” লেখা থাকে। (Telegram চালু থাকতে হবে: Settings →
  Telegram-এ “Customer asked for a human” টিক দেওয়া থাকলে বার্তা যাবে।
  Telegram-এ একটিই গ্রুপ চ্যাট থাকে, তাই বার্তা ওই গ্রুপেই যায় —
  আলাদা আলাদা কর্মীকে পাঠানো যায় না।)
- **অর্ডারের অবস্থা** — কাস্টমার অর্ডার নম্বর (যেমন HS-7K3M9Q2X) পাঠালে AI
  অর্ডারের অবস্থা আর কুরিয়ার/ট্র্যাকিং জানিয়ে দেয়। শুধু নম্বর দিলেই হয় না —
  অর্ডার করার সময়ের ফোন নম্বর মিলতে হবে; না মিললে AI নম্বরটি চেয়ে নেয়।
- **দ্রুত উত্তর (quick replies)** — Messenger আর WhatsApp-এ AI উত্তরের
  নিচে তিনটি বোতাম দেখা যায়: “দাম কত?”, “ডেলিভারি চার্জ?”, “অর্ডার করব”।
  চাপলেই সেই প্রশ্নের উত্তর আসে।
- **ওয়েবসাইট চ্যাটে নাম + ফোন** — ওয়েবসাইটে চ্যাট বা ভয়েস কল খুললে প্রথমে
  নাম আর মোবাইল নম্বর চাওয়া হয় (“চ্যাট শুরু করুন”)। একবার দিলে ওই সেশনে
  আর চাওয়া হয় না, আর AI নাম ধরে ডাকে। না দিতে চাইলে “নাম ছাড়াই চ্যাট
  করুন” চাপা যায় — তখন অর্ডারের সময় ফোন নম্বর চাওয়া হয়, আগের মতোই।

## Who can see what

- **SuperAdmin** সব দেখে — সেটিংস, ইনবক্স, নাম, ফোন নম্বর।
- **কর্মী** ইনবক্স আর চ্যাট দেখতে পারে শুধু যদি তার রোলে
  **ManageCustomers** (customers.manage) অনুমতি থাকে — SuperAdmin
  **Roles & permissions** পেজ থেকে এটা দিতে পারে। Manager, Sales আর
  Support রোলে এটা আগে থেকেই আছে।
- **ফোন নম্বর** ইনবক্সে শুধু তারাই পুরোটা দেখে যাদের রোলে
  **ViewCustomerPhone** (customers.view-phone) আছে; বাকিরা দেখে
  লুকানো নম্বর (যেমন 017••••••678)।
- **Social media সেটিংস পেজ** (Connect/Disconnect, App ID/Secret) শুধু
  **ManageSettings** অনুমতিধারীদের জন্য — সাধারণত SuperAdmin।

## What is NOT possible

- ব্যক্তিগত WhatsApp নম্বর যুক্ত করা যায় না — WhatsApp Business নম্বর লাগবে।
- Instagram, TikTok বা YouTube মেসেজে AI উত্তর দেয় না — শুধু Facebook আর WhatsApp।
- ছবি, ভয়েস নোট বা ফাইল দেখে AI উত্তর দিতে পারে না — লিখে জানাতে বলে।
- AI কখনো মানুষ সেজে কথা বলে না; কাস্টমার মানুষ চাইলে AI থেমে যায়।
- Facebook-এর টোকেনের মেয়াদ শেষ হলে (যেমন পাসওয়ার্ড বদলালে) আবার Connect
  করতে হবে — পেজে “Token-এর মেয়াদ শেষ হয়েছে” লেখা দেখা যাবে।
- Webhook ঠিকানা বদলালে (ডোমেইন বদলালে) Meta অ্যাপেও নতুন ঠিকানা বসাতে হবে।

## Technical notes (for the developer)

- Webhooks: `GET/POST /webhooks/facebook` and `GET/POST /webhooks/whatsapp`
  (routes/webhooks.php). GET is Meta's verification handshake; POST is
  verified with `X-Hub-Signature-256` against the Meta app secret, deduped
  by delivery/message id (cache, 1 day), and dispatched to the queued
  `SendSocialReply` job — the webhook never waits for the AI.
- Reply flow: `SendSocialReply` → `ChatbotService::reply(..., serverSide: true)`
  with channel `facebook` / `messenger` / `whatsapp` → out through
  `SocialSender` (Graph API `POST /me/messages`, `POST /{comment-id}/comments`,
  WhatsApp Cloud API `POST /{phone-number-id}/messages`). Product suggestions
  are sent as text + product links (no website-widget cards on social).
- Handover: `ChatbotService::handover()` sets `needs_human` + `ai_paused`
  and dispatches `SendHandoverAlert` (Telegram, event `human_handover`) once
  per thread. The Telegram alert carries the full name + phone from
  `chatbot_conversations` so staff can call back; the admin UI still masks
  the phone for staff without `ViewCustomerPhone`.
- Order status: `OrderStatusLookup::tryAnswer()` — order number + matching
  phone required, same privacy rule as the track-order page.
- Tables: migration `2026_12_26_000400_social_chatbot` widens
  `chatbot_conversations.channel` to 16 chars, adds `needs_human`,
  `ai_paused`, `external_id`, adds `chatbot_messages.source` (ai/manual),
  widens `chatbot_unanswered_questions.channel`, and creates
  `social_hidden_comments`. Run `php artisan migrate` on the server.
- Settings live in the `social.*` group (App ID/Secret may also come from
  `META_APP_ID` / `META_APP_SECRET` in .env). Tokens are stored encrypted.
