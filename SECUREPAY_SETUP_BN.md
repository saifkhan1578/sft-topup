# SecurePay BD পেমেন্ট সিস্টেম — সেটআপ গাইড

## কী কী যোগ হয়েছে
- নতুন গেটওয়ে **SecurePay BD** (`/api/create` + `/api/verify` + webhook) — Add Money, সরাসরি অর্ডার পেমেন্ট এবং "বন্ধু পে করে দিক" লিংক — তিন জায়গাতেই।
- পুরনো **ZinuPay** আগের মতোই আছে। Admin → Settings → **Payment Gateway** থেকে যেকোনো একটা বেছে নেওয়া যায়, চাইলে **Auto** (SecurePay-র key থাকলে SecurePay, না থাকলে ZinuPay)।
- সুইচ করার সময় আগে শুরু হওয়া পেমেন্ট হারাবে না: verify প্রথমে চালু গেটওয়েকে, না মিললে অন্যটাকে জিজ্ঞেস করে।

## চালু করার ধাপ
1. SecurePay BD ড্যাশবোর্ড → **Websites / Brands** → একটা Website বানিয়ে **API Key** কপি করুন।
2. `config.secrets.php` খুলে এই লাইনে key বসান:
   `define('SECUREPAY_API_KEY', 'এখানে_আপনার_key');`
3. ফাইলগুলো হোস্টিংয়ে আপলোড করুন (প্রজেক্ট ফোল্ডারে replace)।
4. Admin → Settings → **Payment Gateway** → `SecurePay BD` বা `Auto` → Save।
5. **৳10 দিয়ে টেস্ট** করুন (SecurePay ডক নিজেও ছোট অঙ্ক দিয়ে টেস্ট করতে বলে):
   Add Money ৳10 → পেমেন্ট → ওয়ালেটে টাকা এসেছে কিনা দেখুন।

Webhook URL আলাদা করে ড্যাশবোর্ডে বসাতে হবে না — প্রতিটি পেমেন্টের সাথে নিজে থেকেই পাঠানো হয়।

## কোন ফাইল বদলেছে
| ফাইল | কী বদলেছে |
|---|---|
| `config.php` | SecurePay কনফিগ, `securepay_request()`, `payment_gateway()`, `gateway_create_payment()`, `gateway_verify_payment()`, order-ref মিলানোর চেক |
| `config.secrets.php` | `SECUREPAY_API_KEY` যোগ |
| `add-money.php`, `process-order.php`, `includes/social.php` | পেমেন্ট তৈরি এখন `gateway_create_payment()` দিয়ে |
| `success.php` | verify এখন `gateway_verify_payment()` + অর্ডার/ডিপোজিট রেফারেন্স মিলিয়ে দেখে |
| `webhook.php` | SecurePay webhook-এ order id থাকে না, তাই URL-এর `?order_id=` অথবা verify-এর metadata থেকে নেয় |
| `sft_bhai_admin/settings.php` | Payment Gateway সিলেক্ট বক্স + key স্ট্যাটাস |

## নিরাপত্তা (আগের মতোই কড়া)
- ব্রাউজারের রিডাইরেক্ট বা webhook body বিশ্বাস করা হয় না — সবসময় SecurePay Verify API-তে `COMPLETED` দেখে তবেই টাকা/অর্ডার।
- পরিমাণ (BDT) মিলতে হবে, একই transaction_id দুইবার ব্যবহার করা যাবে না।
- নতুন: Verify-এর metadata-র `order_id` অন্য অর্ডারের হলে পেমেন্ট প্রত্যাখ্যান।

## লাইভ করার আগে খেয়াল রাখুন
- আমি এখানে PHP চালিয়ে বা আসল SecurePay-র সাথে টেস্ট করতে পারিনি, তাই ৳10 টেস্ট জরুরি।
- SecurePay ডকে Verify-এর `amount` fee-সহ না fee-ছাড়া তা স্পষ্ট নেই। টেস্টে পেমেন্ট সফল হয়েও যদি "verification pending" আটকে থাকে, `webhook_log.php`-তে verify response দেখে amount মিলিয়ে নিন।
- SecurePay ব্যর্থ webhook আর পাঠায় না (retry নেই)। তাই success পেজের verify ব্যাকআপ হিসেবে থাকছে।

---
## আপডেট (V38): key বসানোর পরও কাজ না করলে
- **এখন key সরাসরি Admin Panel থেকে বসানো যায়:** Admin → Settings → Payment Gateway → *SecurePay BD API Key* ঘরে paste করে Save করুন। `config.secrets.php` এডিট করার দরকার নেই।
- **"Test SecurePay connection" বাটন যোগ হয়েছে:** চাপলেই SecurePay-র আসল উত্তর (HTTP কোড + মেসেজ) দেখা যায়। ফেল করলে ওই লেখাটাই বলে দেবে সমস্যা কোথায় (key ভুল / সার্ভার ব্লক / ইত্যাদি)।
- রিকোয়েস্টে `User-Agent` যোগ করা হয়েছে (Cloudflare-ধরনের প্রোটেকশন ফাঁকা User-Agent আটকে দেয়) এবং key `API-KEY` হেডারের পাশাপাশি `api_key` ফিল্ডেও যায়।
- ব্যর্থ হলে `webhook_log.php`-তে এখন HTTP কোড ও সার্ভারের উত্তর লেখা থাকে।
