# নোটিফিকেশন + পেমেন্ট লোগো + Add Money আপগ্রেড

## নতুন/বদলানো ফাইল
- includes/webpush.php (নতুন) – সাইট বন্ধ থাকলেও Web Push (VAPID key নিজে থেকে তৈরি হয়, Composer লাগে না)
- push-subscribe.php (নতুন), sw.js, notifications.php, includes/header.php, includes/growth.php, logout.php, config.php
- includes/pay-logos.php (নতুন) – bKash/Nagad/Rocket/Visa/Mastercard/USDT/BNB লোগো, ভাঙবে না
- add-money.php (নতুন ডিজাইন), pay.php (লোগো)

## ডিপ্লয় করার নিয়ম
1. ZIP-এর সব ফাইল আপলোড করো (পুরনো ফাইল replace)।
2. কোনো SQL import লাগবে না: push_subscriptions টেবিল ও VAPID key প্রথমবার নিজে তৈরি হয়।
3. সার্ভারে PHP `openssl` ও `curl` extension চালু থাকতে হবে (বেশিরভাগ হোস্টে থাকে)।
4. ব্রাউজারে একবার Ctrl+F5 / PWA হলে অ্যাপ বন্ধ করে আবার খোলো (sw.js নতুন version v11)।
5. সাইটে লগইন করে "Enable Notifications" চাপো → "Notifications are on" নোটিফিকেশন আসবে।

## আসল লোগো বসাতে চাইলে
`assets/pay-logos/` ফোল্ডারে bkash.svg, nagad.svg, rocket.svg, visa.svg, mastercard.svg, usdt.svg, bnb.svg (বা .png) রাখো। নিজে থেকে ওপরে বসবে; না থাকলে বিল্ট-ইন লোগো দেখাবে।

## মনে রাখার বিষয়
- iPhone-এ নোটিফিকেশন শুধু "Add to Home Screen" করা অ্যাপে চলে।
- Free hosting-এ outbound curl বন্ধ থাকলে background push যাবে না; তখন সাইট খোলা থাকলে আগের মতো alert আসবে।
