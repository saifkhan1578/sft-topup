# SFT TOPUP — Payment/Refund Bug Audit

## যে মূল bug ঠিক করা হয়েছে

আগে `sft_bhai_admin/orders.php`-এ Admin status dropdown থেকে শুধু `orders.status` সরাসরি update হতো। ফলে:

- `payment_status=unpaid` বা gateway payment এখনও verify না হলেও order `completed` করা যেত।
- আগে refund হওয়া order আবার `completed` করলে user-এর payment না থাকা সত্ত্বেও delivery/completion দেখাত।
- gateway/card/USDT payment-এর ক্ষেত্রে `Refund to Wallet` চাপলে external payment ফেরত দেওয়ার পাশাপাশি SFT wallet-এও টাকা যোগ হওয়ার ঝুঁকি ছিল—double refund।
- provider callback/recheck-ও payment/refund state না দেখে completed করতে পারত।
- success page refunded order-কে successful দেখাত।
- history ও public tracking-এ refunded status ভুল group/label পেত।

## বর্তমান নিরাপদ আচরণ

1. Admin `completed` করতে পারবে শুধু যখন:
   - `payment_status=paid`
   - `refunded_at` ফাঁকা
   - `fulfillment_status` refunded নয়
2. Completion transaction + row lock-এর মাধ্যমে হয় এবং `fulfillment_status=completed`, `completed_at` একসঙ্গে সেট হয়।
3. Manual dropdown দিয়ে `refunded` status আর সেট করা যায় না; refund action ব্যবহার করতে হবে।
4. Wallet/squad order-এর refund শুধু wallet/squad ledger-এ ফেরত দেয় এবং idempotency guard বজায় রাখে।
5. Gateway order-এর refund আলাদা `mark_gateway_order_refunded()` path-এ যায়; এতে wallet credit হয় না এবং `payment_status=refunded` সেট হয়। External gateway refund আগে সম্পন্ন করে তারপর Admin-এ এই action চাপতে হবে।
6. Provider success callback/recheck unpaid বা refunded order-কে completed করতে পারে না।
7. User-facing success/history/tracking refunded order-কে সফল delivery হিসেবে দেখায় না।

## Validation

- PHP 8.3 syntax lint: **121/121 PHP files passed**
- Static assertions: **passed**
- আসল production DB/payment gateway সংযুক্ত করে test করা হয়নি; deployment-এর পর sandbox/test gateway-এ একটি ছোট অঙ্কের test এবং একটি refund test করা উচিত।

## গুরুত্বপূর্ণ deployment note

এই ফোল্ডারে থাকা `config.secrets.php`-তে credentials থাকতে পারে। ZIP বা public link-এ প্রকাশ করবেন না। Live server-এ replace করার আগে backup নিন এবং credentials leak হয়ে থাকলে rotate করুন।
