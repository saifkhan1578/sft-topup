# Mailjet API pool — সর্বোচ্চ ৭টি slot

`config.secrets.php`-এ সর্বোচ্চ **৭টি Mailjet account**-এর slot রাখা আছে। যতগুলো slot-এ API key, secret এবং sender তথ্য দেবেন, কেবল পূরণ করা সঠিক slot-গুলোই pool-এ ব্যবহার হবে। `round_robin` মোডে provider-গুলো পালা করে ব্যবহৃত হয়; কোনো provider quota/rate-limit/error দিলে পরের usable provider-এ failover হয়।

## সেটআপ

1. প্রতিটি Mailjet account-এর **API Key**, **Secret Key** এবং যাচাই করা sender/from address নিন।
2. `config.secrets.php`-এর `MAIL_PROVIDERS` array-এ `mailjet-1` থেকে `mailjet-7` slot-এর তথ্য বসান। কোনো account ব্যবহার না করলে তার slot ফাঁকা/disabled রাখুন।
3. `MAIL_MODE`-কে `round_robin` রাখুন।
4. ফাইলটি public web root-এর বাইরে রাখা সম্ভব হলে সেটি করুন; কখনো API key/secret GitHub বা প্রকাশ্য chat-এ দেবেন না।
5. প্রতিটি sender/domain Mailjet-এ অনুমোদিত ও যাচাই করা থাকতে হবে।

## বর্তমান Auth আচরণ

এই redesign-এ login/signup OTP এবং Forgot/Reset Password email-code flow বন্ধ। Mailjet pool রাখা হয়েছে, তবে এই auth পেজগুলো বর্তমানে কোনো OTP email পাঠায় না। ভবিষ্যতে transactional email যুক্ত হলে একই provider pool ব্যবহার করা যাবে।
