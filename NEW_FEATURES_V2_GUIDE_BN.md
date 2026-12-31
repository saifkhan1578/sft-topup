# নতুন ফিচার গাইড — পর্ব ২ (SFT TOPUP)

কোনো SQL চালাতে হবে না — নতুন টেবিল/কলাম সাইট প্রথমবার লোড হলেই নিজে তৈরি হবে (includes/pro.php)।

## ৯. One-Tap Reorder + Saved IDs
- অর্ডার করার সাথে সাথে Player ID/Server/Character আপনার অ্যাকাউন্টে সেভ হয়ে যায়।
- checkout পেজে "Save this ID as" ঘরে নাম দিলে সেই নামে সেভ হবে (না দিলে ID-ই নাম হিসেবে দেখাবে)।
- একই গেমে আবার ঢুকলে সেভ করা ID-গুলো chip আকারে দেখাবে — ট্যাপ করলেই ফর্ম ভরে যাবে। ✕ চাপলে ডিলিট হবে।
- **History** পেজে প্রতিটা সফল অর্ডারের পাশে **"Reorder — same ID"** বাটন — চাপলেই সেই গেম/প্যাক/ID আগে থেকে ভরা checkout খুলবে। দাম সবসময় আজকের দামই দেখাবে/কাটবে।

## ৮. Fraud Risk Score
- প্রতিটা অর্ডার আর ডিপোজিটে স্বয়ংক্রিয়ভাবে ০-১০০ স্কোর হিসাব হয় — একই IP-তে অনেক অ্যাকাউন্ট, দ্রুত অনেক ব্যর্থ পেমেন্ট, নতুন অ্যাকাউন্ট থেকে বড় অর্ডার, রেফারেল ফার্মিং, দ্রুত অনেক স্পিন — এসব দেখে।
- **Admin → Settings → Fraud Risk Score** থেকে থ্রেশহোল্ড বদলানো যাবে, এবং **"Enforce"** চেকবক্স — **ডিফল্ট বন্ধ (observe-only)**, মানে এখন কিছুই আটকাবে না, শুধু লগ হবে আর Telegram-এ জানাবে। ১-২ সপ্তাহ পর ঠিকঠাক মনে হলে Enforce চালু করবেন।
- Enforce চালু থাকলে: High-risk **অর্ডার** ডেলিভারির আগে হোল্ড হয়ে যাবে, **Admin → Fraud Review**-এ Approve/Reject করবেন। High-risk **ডিপোজিট** পেমেন্ট গেটওয়েতে যাওয়ার আগেই আটকে যাবে (গ্রাহককে সাপোর্টে যোগাযোগ করতে বলবে)।
- **Admin → Settings → Telegram Alerts**-এ Bot Token আর Chat ID বসালে High-risk হলেই সাথে সাথে Telegram-এ মেসেজ পাবেন। বট বানাতে @BotFather, Chat ID পেতে @userinfobot ব্যবহার করুন।
- **সীমাবদ্ধতা**: শেয়ার্ড হোস্টিং-এ রিয়েল ডিভাইস ফিঙ্গারপ্রিন্টিং সম্ভব না, তাই "একই ডিভাইস" বোঝাতে শুধু IP address ব্যবহার হয়েছে — এটা একটা আনুমানিক সংকেত, ১০০% প্রমাণ না।

## ৭. Flash Sale Scheduler
- **Admin → Flash Sales**: প্যাক বেছে ছাড়ের %, শুরু ও শেষের সময় দিয়ে সেল শিডিউল করুন।
- আসল দাম Products টেবিলে বদলায় না — শুধু হিসাব করে দেখানো হয়, তাই সেল ডিলিট করলেও দাম "আটকে" যাবে না।
- হোমপেজে "⚡ Flash Sale" স্ট্রিপ এবং প্রোডাক্ট পেজে badge + countdown + কাটা দাম দেখাবে।
- Checkout-এও ছাড়ের দামই কাটবে (ডিসপ্লে-দামের সাথে মিলবে)। **"End Now"** বাটনে সাথে সাথে সেল বন্ধ করা যাবে।

## ৫. Gift Link
- checkout পেজে প্যাক বেছে **"Gift This Pack to a Friend"** বাটন চাপলে ওয়ালেট থেকে টাকা হোল্ড হয়ে একটা এলোমেলো লিংক তৈরি হবে — কপি করে বন্ধুকে পাঠাবেন।
- বন্ধু লিংক খুলে লগইন/রেজিস্টার করে নিজের Player ID বসিয়ে **Claim** করবে — অর্ডার সরাসরি তার হিস্ট্রিতে চলে যাবে।
- ৭ দিনে কেউ না নিলে টাকা নিজে থেকেই পাঠানোর ওয়ালেটে ফেরত চলে যাবে।
- **My Account → My Gifts** পেজে পাঠানো সব গিফট দেখা যাবে, pending থাকলে চাইলে নিজেই Cancel করে টাকা ফেরত নিতে পারবেন।
- লিংক একবারই ব্যবহারযোগ্য — আগের wallet idempotency সিস্টেম (double-spend protection) পুরোপুরি রি-ইউজ করা হয়েছে, তাই একসাথে দুইজন ক্লেইম করলেও একবারই কাজ করবে।

## ৬. Price Drop Alert
এটা আগে থেকেই কোডে ছিল (wishlist + push notification) — নতুন করে কিছু করতে হয়নি, শুধু নিশ্চিত করেছি ঠিকমতো কাজ করছে।

## 🔒 Security Fixes
- **logout.php GET সমস্যা ঠিক করা হয়েছে**: আগে যেকোনো লিংক/ছবির URL থেকে জোর করে লগআউট করানো যেত। এখন একটা confirm পেজ দেখাবে, শুধুমাত্র সাইটের নিজের লিংক (সঠিক টোকেনসহ) দিয়েই সরাসরি লগআউট হবে।

## নতুন ফাইল
`includes/pro.php`, `sft_bhai_admin/fraud.php`, `sft_bhai_admin/flash-sales.php`, `gift-create.php`, `gift-claim.php`, `gifts.php`, `delete-saved-id.php`

## পরিবর্তিত ফাইল
`config.php`, `process-order.php`, `success.php`, `webhook.php`, `add-money.php`, `register.php`, `firebase-login.php`, `history.php`, `topup.php`, `index.php`, `includes/header.php`, `logout.php`, `sft_bhai_admin/logout.php`, `sft_bhai_admin/settings.php`, `sft_bhai_admin/includes/admin_header.php`, `login.php`, `registration-success.php`, `account.php`

## আপলোডের সময়
সব ফাইল ওভাররাইট করুন। প্রথম পেজ লোডের সময় নতুন টেবিল/কলাম স্বয়ংক্রিয়ভাবে যোগ হবে।
