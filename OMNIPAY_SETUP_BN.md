# OmniPay Gateway — সেটআপ গাইড (SFT TOPUP)

তোমার **নিজের** OmniPay gateway এখন SFT TOPUP-এর payment option হিসেবে যোগ হয়েছে! 🎉

## কী যোগ হয়েছে

- নতুন গেটওয়ে **OmniPay** — Add Money, সরাসরি অর্ডার পেমেন্ট এবং "pay-for-me" লিংক — তিন জায়গাতেই কাজ করবে
- পুরনো **SecurePay BD** ও **ZinuPay** আগের মতোই আছে
- Admin → Settings → **Payment Gateway** থেকে যেকোনো একটা বেছে নেওয়া যায়, চাইলে **Auto** (OmniPay-র key থাকলে OmniPay, না থাকলে SecurePay, না থাকলে ZinuPay)

## চালু করার ধাপ

### 1. OmniPay-তে Store বানাও
1. https://sftpay.onrender.com খোলো → login করো
2. **Stores** → নতুন Store বানাও (তোমার top-up site-এর নামে)
3. Store-এর **API Key** কপি করো (X-API-KEY)

### 2. Key বসাও (দুটো উপায়, যেকোনো একটা)
**উপায় ক:** `config.secrets.php` খুলে এই লাইনে key বসাও:
```php
define('OMNIPAY_API_KEY', 'এখানে_তোমার_key');
```

**উপায় খ (সহজ):** Admin Panel → Settings → Payment Gateway → *OmniPay API Key* ঘরে paste করে Save করো

### 3. Gateway সিলেক্ট করো
Admin → Settings → **Payment Gateway** → `OmniPay` বা `Auto` → Save

### 4. Test করো
- **"Test OmniPay connection"** বাটন চাপো — ৳10-এর test invoice বানিয়ে দেখবে (টাকা কাটবে না)
- তারপর **৳10 দিয়ে আসল test** করো: Add Money ৳10 → পেমেন্ট → ওয়ালেটে টাকা এসেছে কিনা দেখো

## কিভাবে কাজ করে

1. Customer top-up site-এ পেমেন্ট করতে চায়
2. SFT TOPUP OmniPay-তে invoice বানায় → customer-কে OmniPay-এর checkout page-এ পাঠায়
3. Customer bKash/Nagad-এ টাকা পাঠায় (তোমার store-এর number-এ)
4. তোমার Android app SMS detect করে → SFT PAY auto-verify করে
5. কাস্টমার success পেজে ফেরে → SFT TOPUP গেটওয়েকে server-to-server জিজ্ঞেস করে নিশ্চিত হয়ে ওয়ালেট/অর্ডার confirm করে ✅ (webhook ব্যাকআপ হিসেবে আছে)

## গুরুত্বপূর্ণ নোট

- **Callback URL** প্রতিটি পেমেন্টের সাথে automatically পাঠানো হয় — OmniPay dashboard-এ আলাদা করে বসাতে হবে না
- Webhook verify করার সময় SFT TOPUP সবসময় OmniPay-কে server-to-server জিজ্ঞেস করে — webhook body বিশ্বাস করা হয় না (নিরাপদ)
- একই invoice_id দুইবার ব্যবহার করা যাবে না (ডাবল-পেমেন্ট protection)
- OmniPay-এর gateway URL বদলালে `config.secrets.php`-এ `OMNIPAY_BASE_URL` বদলে দাও

## সমস্যা হলে

- **"OmniPay API key is not set"** → key বসানো হয়নি (উপরের ধাপ ২ দেখো)
- **"Invalid or inactive API key"** → key ভুল, অথবা OmniPay-তে store inactive
- **Test FAILED** → "Test OmniPay connection" বাটনের message-এ HTTP code দেখো:
  - HTTP 401 = key ভুল
  - HTTP 0 / cURL error = network সমস্যা (hosting থেকে sftpay.onrender.com reachable কিনা দেখো)
- পেমেন্ট সফল হয়েও "pending" আটকে থাকলে → OmniPay dashboard-এ invoice-এর status দেখো

## ফাইল পরিবর্তন (রেফারেন্স)

| ফাইল | কী বদলেছে |
|---|---|
| `config.php` | OmniPay constants, `omnipay_api_key()`, `omnipay_request()`, `payment_gateway()`-এ omnipay option, `gateway_create_payment()` ও `gateway_verify_payment()`-এ OmniPay branch |
| `config.secrets.php` | `OMNIPAY_API_KEY` + `OMNIPAY_BASE_URL` যোগ |
| `sft_bhai_admin/settings.php` | Gateway dropdown-এ OmniPay, API key field, Test বাটন |
| `webhook.php` | OmniPay-এর `invoice_id` field handle করে |
