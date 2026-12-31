# SFT TOPUP — V31 পরিবর্তন

1. **হেডারে "SFT TOPUP" কাটা যেত** → ছোট ফোনে ব্র্যান্ড নাম এখন পুরো দেখায়। Currency / ভাষা / dark / install বাটন নিচে ছোট দ্বিতীয় সারিতে যায়। (includes/header.php)
2. **Google লগইন** → ৯০ সেকেন্ডের টাইমআউট (বাটন আর "Connecting…"-এ আটকে থাকবে না), PWA-তে popup না হলে redirect, নেটওয়ার্ক ফেইল করলে নিজে একবার retry, sessionStorage persistence, Google key ক্যাশ দুই জায়গায় + বিকল্প URL। (includes/google-auth-client.php, firebase-login.php)
3. **PWA সাদা স্ক্রিন** → পেজ বদলের সময় খালি/ভাঙা রেসপন্স এলে বা session শেষ হয়ে login-এ redirect হলে নিজে আসল পেজ লোড করে; অ্যাপ resume করলে শেল খালি থাকলে একবার auto-reload (লুপ হয় না)। (includes/footer.php)
4. **Developer পেজে নোটিফিকেশন** → ওই পেজে notification permission sheet, toast, browser notification, notice — কিছুই আসে না। (includes/header.php)
5. **Admin যা পাঠায় তা Home-এর উপরে** → notice / নতুন coupon / bonus Home-এর একদম উপরে কার্ড হয়ে আসে, পাশে ✕ বাটন। ✕ দিলে ওই ইউজারের জন্য চিরতরে সরে যায় (বেল লিস্টে থাকে)। ৭ দিন পর্যন্ত দেখায়। (index.php, notifications.php, includes/growth.php)
6. **Spin coupon হারিয়ে যেত** → এখন spin.php-তে "My Coupons" আছে: কোড, কত % / ৳ ছাড়, মেয়াদ, Copy বাটন, আর Active / Used / Expired অবস্থা। Spin History-তেও কুপন কোড থাকে। (spin.php, includes/growth.php)
7. **একবার ব্যবহার করলে আর না** → coupon এখন DB-তে lock করে একবারই use হয় (একসাথে দুইবার চাপলেও না); একই coupon দিয়ে দুইটা unpaid পেমেন্ট খুলে রাখা যায় না (১৫ মিনিট); deposit bonus আগে coupon use হয়, তারপর টাকা যোগ হয়। Spin, Gift link, Admin banner আগে থেকেই / এখন একবারের।

নতুন DB column (spin_history.coupon_code / reward_type, notifications.banner_dismissed) নিজে নিজে তৈরি হয় — phpMyAdmin-এ কিছু চালাতে হবে না।

## V31.1 — আরও পরিবর্তন
8. **নিচের "নিজের ওয়েবসাইট বানাতে চান? ডেভলপার SAIF KHAN" পপআপ পুরো বাদ।** (ফুটারের ছোট Developed by বাটন আর developer.php পেজ আগের মতোই আছে।)
9. **Home-এর নোটিফিকেশন নতুন সিস্টেম:** আর ব্যানারকে নিচে ঠেলে না। উপরে ভেসে নামে (পেজ নড়ে না), ৮ সেকেন্ড পর নিজে চলে যায়, ইউজার চাইলে আগেই ✕ দিয়ে বন্ধ করতে পারে। একটার পর একটা আসে। একবার দেখানোর পর (বা বন্ধ করলে) আর আসে না, বেল লিস্টে থাকে। একই জিনিস বেলের toast-এও দ্বিতীয়বার আসে না।
10. **Privacy Policy** নতুন করে: মালিকানা, স্বাধীন সেবা, অ্যাডমিনের সিদ্ধান্ত চূড়ান্ত, ভুল UID-তে রিফান্ড নেই, রিফান্ডের নিয়ম, ভুল/টাকার সমস্যায় Support, অ্যাকাউন্ট নিরাপত্তা, কুপন/স্পিন একবারের, ডেলিভারি, নিষিদ্ধ কাজ, দায়ের সীমা। (বাংলা + ইংরেজি)
