# SFT TOPUP — Login / Registration RGB redesign ও OTP অপসারণ

## এই সংস্করণে

- আগের compact, centered single-card login/register layout ফিরিয়ে আনা হয়েছে; প্রত্যাখ্যাত dark two-column layout আর নেই। Card-এর পেছনে আরও উজ্জ্বল, ধীরে চলা red/green/blue/violet RGB aurora ও orbit আছে; reduced-motion preference সম্মান করা হয়।
- **Login email OTP**, **registration email OTP**, এবং **Forgot/Reset Password email-code flow** বন্ধ। পুরোনো verification/reset URL login-এ ফেরত পাঠায়।
- Registration এখন slider verification, password, CSRF, honeypot, form timing ও rate-limit checks পাস করলে সরাসরি account তৈরি করে; সফল হলে Registration Success page-এ যায়।
- Login password + server-checked slider দিয়ে হয়। Google sign-in flow অপরিবর্তিত; username field নেই।
- Admin Settings-এ login-OTP toggle নেই। পুরোনো `login_otp_enabled` database value থাকলেও আর প্রয়োগ করা হয় না।
- নতুন signup-এ `email_verified=0` থাকে—কারণ inbox verification হয় না। Login এই flag-এর জন্য আটকে থাকে না।
- পুরোনো `cleanup_unverified_users()` helper এখন no-op; কোনো পুরোনো PHP caller থাকলেও account delete করবে না। Signup route থেকেও cleanup call সরানো হয়েছে।
- Mailjet provider-pool config রাখা আছে, তবে login/signup/password recovery থেকে আর OTP email পাঠানো হয় না।

## গুরুত্বপূর্ণ সীমাবদ্ধতা

Forgot Password সরানো হয়েছে, তাই ব্যবহারকারী নিজে email code দিয়ে password reset করতে পারবে না। Password ভুলে গেলে site support/admin-এর সাহায্য লাগবে। Email ownership signup-এ যাচাই হয় না; slider, honeypot ও rate-limit checks abuse কমায়, কিন্তু inbox ownership-এর বিকল্প নয়।

## MySQL event/trigger যাচাই

Project-এ auto-delete SQL event বা trigger migration পাওয়া যায়নি। Hosting database-এ পুরোনো external event/trigger আছে কি না দেখতে `NO_AUTO_DELETE_UNVERIFIED_USERS.sql`-এর read-only SELECT চালান। Event পাওয়া গেলে definition দেখে তারপরই disable করুন। cPanel/hosting cron থাকলে সেটিও hosting panel-এ আলাদাভাবে পরীক্ষা করুন।

## Deployment

সম্পূর্ণ ZIP deploy করুন—শুধু কয়েকটি PHP/CSS ফাইল নয়। বিদ্যমান `config.secrets.php` ও database configuration সুরক্ষিত রাখুন। Live server-এ direct signup/login, Google sign-in, slider, এবং পুরোনো `/forgot-password.php`, `/reset-password.php`, `/verify-email.php` URL পরীক্ষা করুন।
