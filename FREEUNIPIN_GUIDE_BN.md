# Free Unipin (২য় API Provider) যোগ করার গাইড

## কী যোগ হয়েছে
- Free Unipin এখন আলাদা provider। এর গেম ও প্যাকেজ provider থেকে সম্পূর্ণ আলাদা থাকে।
- কোনো গেমের `provider_name` = `freeunipin` হলে তার অর্ডার নিজে থেকেই Free Unipin-এ যায়। provider-র অর্ডারে কোনো পরিবর্তন নেই।
- অর্ডারের টাকা Free Unipin-এর **wallet** থেকে কাটে (তাই ওখানে ব্যালেন্স রাখতে হবে)।
- ডেলিভারি হলে Free Unipin আপনার সাইটে callback পাঠায়। callback না এলে cron আর অ্যাডমিনের "Recheck" বাটন স্ট্যাটাস মিলিয়ে নেয়।
- ব্যর্থ হলে কাস্টমারের টাকা আগের মতোই wallet-এ ফেরত যায়।
- ভাউচার (PUBG UC, Unipin Voucher, Roblox) এ Player ID লাগে না। ডেলিভারি হলে কোডটি কাস্টমারের Order History-তে দেখা যায়।

## চালু করার ধাপ
1. হোস্টিং-এ `config.secrets.php` খুলে `PASTE_YOUR_FREEUNIPIN_RSK_KEY_HERE` এর জায়গায় আপনার Free Unipin API key (`rsk_...`) বসান।
2. অ্যাডমিন প্যানেল → **Free Unipin** মেনু। "Check Free Unipin wallet" চেপে দেখুন key কাজ করছে কিনা।
3. **Import Free Unipin products** চাপুন। এতে "Free Unipin" নামে নতুন ক্যাটাগরিতে গেম ও প্যাকেজ তৈরি হবে।
4. **Games** পেজ থেকে প্রতিটি গেমের লোগো দিন (নতুন গেমের ছবি নেই)।
5. **Products** পেজে দাম দেখে নিন। Import-এর দাম Free Unipin-এর base catalog price ($) থেকে আপনার default markup দিয়ে বানানো। আপনার আসল reseller cost কম হতে পারে।
6. একটি ছোট প্যাকেজ নিজে কিনে পুরো প্রবাহ (অর্ডার → ডেলিভারি → স্ট্যাটাস) পরীক্ষা করুন।

## গুরুত্বপূর্ণ সতর্কতা: tag_line মিলে যাওয়া
Free Unipin প্যাকেজ খোঁজে শুধু `tag_line` দিয়ে, পুরো স্টোরে। কিন্তু তাদের ডকুমেন্টেই কিছু tag_line একাধিক গ্রুপে আছে:
- `5`, `10`, `20` → Bigo Live আর FF Likes
- `100`, `200`, `500`, `1000`, `5000`, `10000` → Bigo Live আর IMO
- `2000` → Bigo Live আর Unipin Voucher

এগুলো ভুল প্যাকেজ ডেলিভারি দিতে পারে। তাই Import-এ এই প্যাকেজগুলো **বন্ধ (disabled)** অবস্থায় আসে। Free Unipin-কে জিজ্ঞেস করে সঠিক unique tag_line নিশ্চিত করার পরেই Products পেজ থেকে চালু করুন।

## আপনার কোডে পাওয়া একটি পুরোনো বাগ (ঠিক করা হয়েছে)
`provider_submit_order()` অর্ডার জমা দেওয়ার সময় profit হিসাব করত প্যাকেজের `price` ছাড়া, ফলে প্রতিটি provider অর্ডারের gross profit ভুল (ঋণাত্মক) হয়ে যেত। এখন অর্ডারের আসল `amount` দিয়ে হিসাব হয়।

## যা পরীক্ষা করা যায়নি
এই পরিবেশে PHP নেই, তাই কোড চালিয়ে দেখা হয়নি, শুধু কাঠামো যাচাই ও পড়ে নিশ্চিত করা। লাইভে প্রথমে একটি ছোট অর্ডার দিয়ে দেখুন।
Free Unipin-এর ডকুমেন্টে ভাউচার আর টপ-আপ আলাদা করে বলা নেই। PUBG UC, Unipin Voucher আর Roblox-কে আমি ভাউচার ধরেছি। অন্য কিছু ভাউচার হলে Games/Products থেকে "Player ID লাগবে না" করে দিন।

---

## V34 আপডেট: সব প্যাকেজ + অটো লোগো

**কেন আগে সব আসত না:** Free Unipin-এর Reseller API-তে প্রোডাক্ট লিস্ট বা ছবির কোনো endpoint নেই (শুধু order, status, balance, checkuid)। তাই "প্রোডাক্ট নিজে থেকে sync" করার উপায় নেই; তাদের ডকুমেন্টের টেবিলই একমাত্র সূত্র। আগের ক্যাটালগে শুধু ১৩০টি *visible* প্যাকেজ ছিল।

**এখন যা হয়েছে**
- `includes/freeunipin_catalog.php` ডকুমেন্টের সব ১৬টি গ্রুপ থেকে পুনরায় বানানো: মোট ১৬৬ প্যাকেজ (১৩০ visible + ৩৬ hidden)। নতুন গ্রুপ: `UID Top Up - TW Server`, `Unipin Account Top Up`।
- Hidden প্যাকেজ **বন্ধ (disabled)** অবস্থায় আসে, লেবেল "Hidden - verify price"। ডকুমেন্টে এদের দাম অনেক জায়গায় BDT-র মতো (যেমন Weekly = 100), USD নয়। দাম ও বিক্রির অনুমতি Free Unipin-এর কাছ থেকে নিশ্চিত করে তারপর চালু করুন।
- সব প্যাকেজ hidden এমন গেম দোকানে দেখানো হয় না (খালি পেজ এড়াতে)।
- `less2`...`less100` ধরনের ৪৭টি placeholder ($300–$5000) ইচ্ছা করে বাদ।
- লোগো: `assets/fu-logos/` এ ১৬টি গেমের জন্য লোগো আছে। ছবি না থাকলে সাইট নিজে থেকেই এটি দেখায়। অ্যাডমিন → Free Unipin → "Add missing logos automatically" চাপলে ডাটাবেসেও বসে যায়। নিজের আপলোড করা লোগো কখনো বদলায় না।

**চালু করার ধাপ:** ফাইল আপলোড → অ্যাডমিন → Free Unipin → "Import Free Unipin products" (নতুন প্যাকেজ আসবে, পুরোনোগুলো অপরিবর্তিত) → "Add missing logos automatically"।

**নতুন প্যাকেজ যোগ হলে:** Free Unipin ডকুমেন্টে নতুন কিছু যোগ করলে অ্যাডমিনের "Add package" ফর্মে tag_line দিয়ে যোগ করুন।

---

## V34.1: Bulk add (সাইটে আছে কিন্তু ডকুমেন্টে নেই এমন প্যাকেজ)

Free Unipin-এর পাবলিক সাইটে ১৭টি গেম/ক্যাটাগরি আছে। তার মধ্যে কিছু ডকুমেন্টের টেবিলে নেই: `UID TOPUP (MY)`, `UID TOPUP (SG)`, `UID TOPUP (ID)`, `UniPin UC KH`, `Smile One (Brazil)`, `GARENA SHELL ALL SERVER`। এদের প্যাকেজ ও tag_line সাইটে JavaScript দিয়ে লোড হয়, তাই আমি পড়তে পারিনি, আর tag_line আন্দাজ করা বিপজ্জনক (ভুল প্যাকেজ ডেলিভারি হতে পারে)।

**সমাধান:** অ্যাডমিন → Free Unipin → নিচে "Bulk add packages"। প্রতি লাইনে একটি প্যাকেজ:

    100 Diamonds | 12345 | 0.95
    310 Diamonds | 12346 | 2.85

- tag_line পাবেন freeunipin.com-এ লগইন করে প্যাকেজ কার্ডের ছোট ব্যাজে।
- নতুন গেম হলে নাম লিখুন, পুরোনো গেম হলে তালিকা থেকে বাছুন।
- "Enable" টিক না দিলে প্যাকেজ বন্ধ অবস্থায় আসে, দাম দেখে পরে চালু করবেন।
- একই tag_line অন্য গেমে থাকলে নিজে থেকেই বন্ধ থাকে। আগের প্যাকেজ কখনো ওভাররাইট হয় না।

---

## V34.2: UID TOPUP (BD)

সাইটের "UID TOPUP (BD)" পেজ (৯টি প্যাকেজ, Player ID লাগে) ক্যাটালগে `fu_uid_bd` নামে যোগ হয়েছে। পেজে tag_line দেখা যায় না, কিন্তু দাম API ডকুমেন্টের "Unipin Voucher (BD)" গ্রুপের সাথে হুবহু মেলে (25→0.15, 50→0.26 ... Weekly 1.14, Monthly 5.63)। তাই tag_line একই ধরা হয়েছে, আর প্যাকেজগুলো **বন্ধ** অবস্থায় আসে। একটি ছোট অর্ডার (25 Diamond, $0.15) নিজে দিয়ে Player ID-তে ডাইমন্ড গেলে চালু করুন।
ফ্ল্যাশ সেলের দাম (240 → 1.12 ইত্যাদি) সাময়িক, তাই ধরা হয়নি।

---

## V34.3: আসল লোগো (Free Unipin-এর নিজের ছবি)

সেভ করা পেজগুলোর ভেতর থেকে Free Unipin-এর নিজেদের গেম-ছবির ঠিকানা (`admin.freeunipin.com/uploads/...`) পাওয়া গেছে। এগুলো `includes/freeunipin_logos.php` এ আছে।
- Import করলে নতুন গেমে এই ছবি বসে। আগে থেকে ইমপোর্ট করা গেমে অ্যাডমিন → Free Unipin → "Add missing logos automatically" চাপলে বসে (আমার বানানো সাধারণ ব্যাজও বদলে যায়)।
- আপনার নিজের আপলোড/পেস্ট করা লোগো কখনো বদলায় না।
- ছবি আপনার সাইটের `image-proxy.php` দিয়ে ক্যাশ হয়ে দেখায়। Free Unipin ছবি সরালে বা বদলালে আগের ব্যাজ দেখাবে।
- Sri Lanka ও Unipin Account গেমের ছবি তাদের সাইটে পাইনি, তাই ওগুলোতে ব্যাজ থাকবে।
- Bulk add-এ নতুন গেমের নাম "My Shell", "Smile One (Brazil)", "UniPin UC KH" ইত্যাদি লিখলে ছবি নিজে থেকে বসে।

## এখনো ক্যাটালগে নেই (tag_line পাওয়া যায়নি)
- MY SHELL: 65/1.15, 130/2.30, 260/4.50, 390/6.80, 650/11.30, 1300/23.20 USDT (সব STOCK OUT, রুলসে "test proudct")
- Smile One (Brazil): 30 BRL/5.80, 100 BRL/19, 500 BRL/95.50, 1000 BRL/191, 5000 BRL/950 (সব STOCK OUT, "test proudct")
- UniPin UC KH: UniPin UC 100 USD (Cambodia) 84.50 (STOCK OUT)
- LAVEL UP PASS (BD): পেজে প্যাকেজ দেখায় না ("Please log in with your Player ID")
tag_line পেলে অ্যাডমিনের "Bulk add" দিয়ে যোগ করুন।

---

## V34.4: UID TOPUP (BD) দোকানে দেখানো

আগে UID TOPUP (BD) বন্ধ অবস্থায় ইমপোর্ট হতো, আর সব প্যাকেজ বন্ধ থাকলে গেমও দোকানে দেখা যেত না। এখন এটি চালু অবস্থায় ইমপোর্ট হয়।
আগের ZIP দিয়ে ইমপোর্ট করে ফেললে: অ্যাডমিন → Free Unipin → "Show a game in the shop" → UID TOPUP (BD) বেছে "Show in shop"। এতে গেম ও তার সব স্বাভাবিক প্যাকেজ চালু হয় ("Hidden - verify price" বাদে)।
**বিক্রির আগে** 25 Diamond ($0.15) একটা আসল Player ID দিয়ে টেস্ট অর্ডার দিন।


---

## V34.5: Live catalog + stock sync

অ্যাডমিন → **Free Unipin** → **Sync all live games, packages & stock** চাপলে Free Unipin-এর public catalog page এবং linked top-up pages থেকে একবারে game/package name, live USDT price, provider logo/image এবং exact stock count নেওয়া হয়।

- নতুন package-ও যোগ হয়; পুরোনো locked selling price overwrite হয় না।
- storefront package card-এ `pcs available`, `k/M pcs available` বা `Out of stock` দেখা যায়।
- public page-এ reseller `tag_line` না থাকলে package দেখা যাবে, কিন্তু `API mapping needed` হিসেবে checkout বন্ধ থাকবে—ভুল package delivery এড়াতে। সঠিক tag_line জানলে Admin → Free Unipin → Add package/Products থেকে mapping দিন।
- provider image একই-origin `image-proxy.php` দিয়ে cache করে দেখানো হয়, তাই hotlink/referrer block হলেও logo দেখা যাবে।
- sync চলাকালীন database-এ `provider_stock_count` এবং `provider_source_id` column নিজে তৈরি হয়; আলাদা SQL migration দরকার নেই।


## V34.6: Notify Me, package label, auto-refund ও account controls

- Stock 0 হলে storefront package card-এ **Notify Me** button দেখা যায়। Login করা user subscribe করলে stock আবার এলে in-site notification যায় এবং subscription একবারের জন্য বন্ধ হয়।
- Package card এখন provider code/tag নয়, সরাসরি provider-এর package name দেখায়—যেমন `25 Diamond`, `610 Diamond`, `Weekly`।
- Admin → Products-এ **Quick Price Editor** shortcut আছে; একই page-এ inline price field দিয়েও দাম save করা যায়। Save করলে price lock হয়, তাই পরের catalog sync custom price overwrite করে না।
- Provider definite failure/rejection রিপোর্ট করলে wallet-paid order-এর টাকা duplicate-safe ভাবে customer wallet-এ automatic refund হয়। Gateway-paid order-এ system `manual gateway refund required` note রাখে; আপনি support message দেখে Admin → Orders থেকে একবার manual refund করবেন—তাই double refund হবে না।
- Admin → Users থেকে user **Ban/Unban** এবং password reset করা যায়। Blank password দিলে random temporary password তৈরি হয় এবং reset success message-এ একবার দেখানো হয়। Banned user login করতে পারে না; পুরোনো session-ও পরের request-এ বন্ধ হয়ে যায়।
- Database-এ `stock_notifications`, `users.account_status`, `users.ban_reason`, `users.banned_at`, `users.password_reset_at` প্রয়োজন হলে bootstrap নিজে তৈরি করে।

---

## V34.4: Tag line নেই এমন প্যাকেজ -> Unipin tag_line

Free Unipin জানিয়েছে, যে প্যাকেজের ওয়েবসাইটে tag_line দেখা যায় না, সেগুলো Unipin (BD) tag_line দিয়ে অর্ডার করলে চলে যাবে।
`freeunipin_sync_live_catalog()` এখন tag_line না পেলে সর্বশেষ ধাপে দাম মিলিয়ে Unipin (BD) tag_line বসায় (0.15->25, 0.26->50, 0.57->115, 1.13->240, 2.86->610, 5.70->1240, 11.44->2530, 1.14->161, 5.63->800)।
- অ্যাডমিন -> Free Unipin -> Live sync চাপলে আগের "Unavailable - API mapping needed" প্যাকেজগুলো ঠিক হয়ে অর্ডারযোগ্য হবে।
- দাম না মিললে (যেমন ফ্ল্যাশ সেলের সাময়িক দাম) প্যাকেজ আগের মতোই বন্ধ থাকবে, ভুল প্যাকেজ যাবে না।
- লাইভে প্রথমে একটি ছোট অর্ডার (25 Diamond, $0.15) দিয়ে নিশ্চিত হয়ে নিন।

---

## V34.5: ওয়েবসাইটের গেম-নাম দিয়ে tag_line মেলানো

স্ক্রিনশট দেখে যা মিলেছে:
- `UID TOPUP (MY)` পেজের ১৭টা প্যাকেজের দাম ডকুমেন্টের "Sri Lanka Server" গ্রুপের সাথে হুবহু মেলে (Weekly 1.53, 25 Diamond 0.23 ... Level Up 30 0.89)। তাই এই গ্রুপের নাম এখন "Free Fire - Malaysia Server (UID TOPUP MY)"। আগে ইমপোর্ট করা গেমের নাম Games পেজ থেকে নিজে বদলে নিন।
- `WEEKLY LITE (BD)` ও `LAVEL UP PASS (BD)` পেজের Weekly Lite ও Level Up 6-30 আগে থেকেই `Free Fire - BD Server`-এ আছে।
- ID SHELL, SG SHELL (50/1000), Bigo, Roblox, FF Like, PUBG UC, UID (ID), UID (SG/MY) - দাম সব ক্যাটালগের সাথে মিলেছে।

কোডে পরিবর্তন:
- ক্যাটালগের প্রতিটি গ্রুপে `aliases` (ওয়েবসাইটের গেম-নাম) যোগ হয়েছে। Live sync এখন পেজের নাম দেখে সঠিক গ্রুপ থেকে tag_line নেয়।
- একই গ্রুপে একই নামের একাধিক প্যাকেজ থাকলে দামও মিলিয়ে দেখে।
- দাম দিয়ে Unipin (BD) tag_line বসানো এখন শুধু `UID TOPUP (BD)` পেজে চলে (যেটা Free Unipin নিশ্চিত করেছে)। অন্য গেমে ভুল প্যাকেজ যাওয়া ঠেকাতে এটা সীমিত করা হয়েছে।

এখনো tag_line দরকার (Free Unipin-এর কাছ থেকে নিতে হবে, আন্দাজে বসানো হয়নি):
- Level Up Pass Full (1270 Diamond) $2.86
- UID TOPUP (SG/MY) Weekly Lite $0.33
- SG SHELL: 100 SHELL $1.87, 250 SHELL $4.70
- MY SHELL: 65 $1.15, 130 $2.30, 260 $4.30, 390 $6.80, 650 $11.30, 1300 $23.20
- UniPin UC KH: UniPin UC 100 USD (Cambodia) $84.50
- Smile One (Brazil): 30 BRL $5.80, 100 BRL $19, 500 BRL $95.30, 1000 BRL $191, 5000 BRL $950
tag_line পেলে অ্যাডমিন -> Free Unipin -> Bulk add-এ `নাম | tag_line | দাম` লিখে যোগ করুন।

---

## V34.6: সাপোর্টের নিশ্চিতকরণ - সব tag_line-বিহীন প্যাকেজ Unipin tag_line দিয়ে

Free Unipin সাপোর্ট জানিয়েছে, tag_line নেই এমন সব প্যাকেজ Unipin (BD) tag_line দিয়ে অর্ডার করলে যাবে। তাই দাম-মেলানো নিয়ম এখন সব গেমে চলে (আগে শুধু UID TOPUP (BD)-তে ছিল)।
- মিলে যাওয়া: Level Up Pass Full (1270 Diamond) $2.86 -> tag `610`।
- যেগুলোর দাম Unipin-এর ৯টা দামের (0.15, 0.26, 0.57, 1.13, 2.86, 5.70, 11.44, 1.14, 5.63) কোনোটার সাথে মেলে না (MY/SG SHELL, Smile One, UniPin UC KH, SG/MY Weekly Lite), সেগুলো আন্দাজে বসানো হয়নি, "Unavailable" থাকবে।
- Level Up Pass Full প্রথমে একটা ছোট অর্ডার দিয়ে পরীক্ষা করুন, ঠিক প্যাকেজ গেল কিনা।

---

## V35: Provider Prices - provider আর Free Unipin-এর দাম আলাদা, এক পেজে

নতুন অ্যাডমিন পেজ: **Provider Prices** (`sft_bhai_admin/provider-prices.php`)। মেনুতে "Quick Prices"-এর ওপরে।

- ট্যাব: **provider | Free Unipin | Manual** (Manual = যে প্যাকেজ কোনো API থেকে আসেনি)। প্রতিটা ট্যাবে শুধু ওই provider-এর গেম ও প্যাকেজ।
- প্রতি provider-এর **আলাদা profit rule**: ডলার রেট, Markup % / Fixed profit / Fixed price, gateway fee, other cost। এক provider-এর rule অন্যটাকে ছোঁয় না।
  - "Save rule": শুধু rule সেভ হয়, নতুন sync হওয়া প্যাকেজ এই rule নেবে।
  - "Save & apply to all": ওই provider-এর সব প্যাকেজের দাম নতুন rule দিয়ে আবার হিসাব হয়। Manual (locked) দাম অক্ষত থাকে, শুধু "Manual দামও বদলাও" টিক দিলে বদলায়।
- প্রতিটা প্যাকেজের সারি: নাম, tag_line, Cost $, Cost ৳, **Selling ৳ (এডিট করা যায়)**, লাইভ Profit (৳ ও %), Lock, On/Off।
- দাম বদলালে সারি হলুদ হয়, গণনা ওপরে "Save all (N)" বাটনে দেখায়। **একটা বাটনে সব একসাথে সেভ।**
- দ্রুত করার উপায়: প্রতিটা গেমের হেডারে `%` ঘর, "দামে ±%" (বর্তমান দামে বাড়ানো/কমানো) আর "Cost + %" (cost-এর ওপর markup)। ওপরের বারে একই জিনিস সব দৃশ্যমান প্যাকেজের জন্য। এগুলো শুধু ঘরের সংখ্যা বদলায়, "Save all" চাপলে তবেই সেভ হয়।
- সার্চ (গেম/প্যাকেজ/tag_line) ও ফিল্টার (বন্ধ, cost নেই, Manual দাম, বদলানো)।
- Lock টিক থাকলে Sync/Import ওই দাম আর বদলাবে না। দাম এডিট করলে Lock নিজে থেকে টিক হয়; "Auto" চাইলে টিক তুলে দিন।

অন্য পরিবর্তন:
- provider sync, Free Unipin import/live sync/bulk add/add package এখন নিজ নিজ provider rule ব্যবহার করে (rule সেট না থাকলে আগের default_* সেটিংই কাজ করে, তাই কিছু ভাঙে না)।
- Profit Manager পেজে সতর্কতা: ওটার Recalculate দুই provider-এর দামই একসাথে বদলায়।
- শুরুতে একবার Provider Prices-এ গিয়ে দুই provider-এর rule সেট করে "Save rule" দিন।

---

## V35.1: সব কিছু provider অনুযায়ী আলাদা + সব এডিট করা যায়

- **Games ও Products পেজেও** এখন ট্যাব: All | provider | Free Unipin | Manual (সাথে সংখ্যা)। provider API-র গেম/প্যাকেজ একদিকে, Free Unipin (বা অন্য ওয়েবসাইট)-এর আরেকদিকে।
- **Provider Prices পেজে এখন সব এডিট করা যায়:**
  - প্যাকেজের **নাম** (সারিতে সরাসরি লিখুন)
  - **tag_line** (শুধু Free Unipin ট্যাবে; tag দিলে "tag_line নেই" দাগ উঠে যায় ও প্যাকেজ অর্ডারযোগ্য হয়)
  - **দাম**, **Lock**, **On/Off**
  - প্যাকেজ **Delete** (ডাস্টবিন বাটন, কনফার্ম চায়)
  - গেমের **নাম ও On/Off** (গেমের নামের পাশে পেন্সিল আইকন)
  - সব বদল এক "Save all" বাটনে সেভ হয় (Delete ও গেম-এডিট আলাদা সেভ হয়)।
- নতুন Free Unipin প্যাকেজ যোগ করতে অ্যাডমিন -> Free Unipin পেজের "Add package"/"Bulk add" ব্যবহার করুন।

---

## V36: Bay2Game provider (provider-র জায়গায়)

Bay2Game এখন provider-র মতোই কাজ করে: গেম/প্যাকেজ সিঙ্ক, অর্ডার পাঠানো, স্ট্যাটাস চেক, রিফান্ড, ক্রন, আলাদা দাম-নিয়ম। provider-র কোড মোছা হয়নি (চালু না থাকলে কিছু করে না), তাই পরে চাইলে নিজে ফাইল সরাতে পারেন।

**সেটআপ**
1. `config.secrets.php`-এ `BAY2GAME_API_KEY` বসান (Telegram @Bay2GameBot -> `/profile` থেকে পাবেন)।
2. অ্যাডমিন -> **Bay2Game Sync**: ব্যালেন্স ও গেম-তালিকা দেখাবে। গেম বেছে "Add" বা "Sync All" দিন।
3. অ্যাডমিন -> **Provider Prices -> Bay2Game ট্যাব**: ডলার রেট ও লাভের নিয়ম সেট করে "Save & apply"।
4. ক্রন আগের `cron-sync.php?secret=...` লিংকেই চলবে। এখন provider ছাড়াও চলে এবং Bay2Game-র দাম ও processing অর্ডার চেক করে।

**কীভাবে মেলে**
- গেম = Bay2Game `categories`, প্যাকেজ = `products?game_code=`; দাম USD-তে আসে, আপনার rule অনুযায়ী টাকায় বিক্রির দাম হয়।
- সাইটে গেমের কোড `b2g_` দিয়ে শুরু (provider/Free Unipin-এর সাথে মিশবে না)।
- `game_fields`-এ `serverid` থাকলে Zone/Server ID ঘর দেখায় (হাতে লিখতে হয়, Bay2Game-র server-list API নেই)।
- Bay2Game শুধু active প্যাকেজ পাঠায়। যে প্যাকেজ তালিকা থেকে হারিয়ে যায় সেটা "stock out" হয়ে যায়, অর্ডার নেয় না।
- Lock করা দাম সিঙ্কে বদলায় না।
- স্ট্যাটাস: `check_order` দিয়ে যাচাই। ওয়েবহুক `bay2game-webhook.php?k=...` শুধু রেফারেন্স পড়ে, আসল স্ট্যাটাস সবসময় `check_order` থেকে নেয়।

**Create Order (ডক্স পেজ ৪ পাওয়ার পর ঠিক করা হয়েছে)**
- `GET/POST /create_order` : `product_code`, `game_user_id`, `reference` (আমাদের অর্ডার নম্বর, ইউনিক), `game_zone_id` (থাকলে)।
- উত্তর `SUCCESS` মানে সাথে সাথে ডেলিভারি হয়ে গেছে: অর্ডার completed হয়। `FAILED` মানে কিছু কাটেনি, কিছু যায়নি: গ্রাহকের টাকা ওয়ালেটে ফেরত যায়।
- নেটওয়ার্ক টাইমআউট বা "reference আগেই আছে" ধরনের এরর এলে আগে `check_order` দিয়ে দেখে, জানা না পর্যন্ত রিফান্ড করে না।
- ব্যালেন্স কম হলে অ্যাডমিনকে Telegram-এ জানায়।
- লাইভ করার আগে একটা ছোট অর্ডার দিয়ে পরীক্ষা করুন।
