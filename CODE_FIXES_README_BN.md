# SFT TOPUP V30 — Applied Fixes

এই কপিতে source code পরিবর্তন করা হয়েছে। Original ZIP আলাদা রাখা হয়েছে।

## মূল পরিবর্তন

- provider sync-এর সময় প্রতিটি game-এর logo server-side download বন্ধ করা হয়েছে। Logo এখন HTTPS URL হিসেবে save হয় এবং website-এর same-origin cached image proxy দিয়ে serve হয়।
- provider sync-এর সময় প্রতি game-এ আলাদা `server-options` API call defaultভাবে বন্ধ করা হয়েছে। Checkout-এর সময় live server options fetch থাকবে। দরকার হলে `settings` table-এ `sync_server_options=1` দিয়ে opt-in করা যাবে।
- একটি game-এর সব package-এর জন্য একবারে existing products preload করা হয়েছে; আগে প্রতিটি package-এ আলাদা SELECT চলত।
- Quick Price Editor-এর Add Game flow remote image download-এর জন্য অপেক্ষা করে না। Local upload হলে সঙ্গে সঙ্গে upload হয়; pasted HTTPS link lazy proxy cache-এর মাধ্যমে serve হয়।
- External game logo same-origin `image-proxy.php` দিয়ে cache করা হয়েছে, যাতে hotlink/referrer block-এর কারণে blank logo কমে।
- Admin game list এবং provider picker-এ broken logo হলে blank না থেকে game icon fallback দেখাবে।
- Notification polling hidden tab-এ বন্ধ/slow করা হয়েছে এবং UI-তে পরিষ্কার করা হয়েছে যে বর্তমান alert system site খোলা থাকলে কাজ করে।
- provider API connect timeout 5 seconds এবং request timeout 20 seconds করা হয়েছে, যাতে provider আটকে গেলে Admin page দীর্ঘ সময় freeze না করে।
- Admin provider page পাঁচ মিনিটের session cache ব্যবহার করে অপ্রয়োজনীয় `/games` request কমায়।
- Manual Sync All এখন 20-second cursor-based batch হিসেবে চলে; পরের click/cron run বাকি game থেকে continue করবে।

## গুরুত্বপূর্ণ deployment note

এই full ZIP-এ তোমার existing `config.secrets.php` রাখা হয়েছে যাতে shared hosting-এ সরাসরি কাজ করে। এতে database, payment এবং provider credential আছে—ZIPটি কাউকে share বা public link-এ দিও না। Credential leak হয়েছে মনে হলে hosting panel থেকে DB/API/Webhook credential rotate করো।

Real push notification (site বন্ধ থাকলেও notification) এখনো Web Push/VAPID বা Firebase credential ছাড়া সম্ভব নয়; বর্তমান code foreground polling + browser notification উন্নত করেছে।
