# Gift Occasion Feature

Gift button চাপলে এখন একটি সুন্দর chooser modal আসে:

- **Gf কে Gift** — preset romantic message
- **বন্ধুকে Gift** — preset friendship message
- **জন্মদিনের Gift** — preset birthday message
- Message textarea-তে user preset বদলে নিজের message লিখতে পারে

## Backend safety

- `gift_type` (`girlfriend`, `friend`, `birthday`, `custom`) `gift_links`-এ সংরক্ষিত হয়।
- পুরনো live database হলে `pro_schema_ready()` নিজে `gift_type` column যোগ করবে; আলাদা manual ALTER দরকার নেই।
- Server-side allowlist invalid type reject করে `custom`-এ নামিয়ে আনে।
- Message সর্বোচ্চ ২০০ character রাখা হয়েছে।
- আগের wallet hold, one-time claim, ৭ দিনের expiry এবং automatic refund flow অপরিবর্তিত আছে।
- Sent Gifts page-এ occasion label দেখা যায়।

## Test result

- PHP syntax lint: **121/121 passed**
- Gift static consistency checks: **passed**
