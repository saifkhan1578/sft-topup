# SFT TOPUP — সহজ লাভ/দাম সিস্টেম

## Admin থেকে ব্যবহার

1. `Admin Panel → Profit Manager` খুলুন।
2. `1 USD = ৳` ঘরে provider-এর cost হিসাবের dollar rate দিন।
3. Pricing method বাছুন:
   - **Cost + percentage (%)** — total cost-এর উপর শতাংশ লাভ
   - **Cost + fixed profit (৳)** — total cost-এর সঙ্গে নির্দিষ্ট টাকা যোগ
   - **Fixed selling price (৳)** — সরাসরি customer price
4. Gateway fee এবং Other cost দিলে প্রতিটি package-এর total cost-এ যোগ হবে।
5. **Save Rules** চাপুন।
6. নতুন rate/markup পুরনো provider products-এ বসাতে **Recalculate all provider products** চাপুন।
7. Manual locked price সাধারণত বদলাবে না। বদলাতে চাইলে **Include manually locked prices** টিক দিন।

### Formula

```text
Total cost (৳) = provider cost (USD) × dollar rate + gateway fee + other cost
Selling price = Total cost + selected markup/profit rule
Gross profit = customer selling price − total cost
```

প্রতিটি order-এর cost, dollar rate ও gross profit snapshot হিসেবে save হয়। পরে rate বদলালেও পুরনো report বদলাবে না।

## provider sync

- `Admin Panel → Catalog Sync` থেকে নতুন game/package sync করুন।
- Default pricing rules নতুন sync-এ কাজ করবে।
- পুরনো package-এর দাম update করতে Profit Manager থেকে recalculate করুন।
- provider-এর provider price যদি USD না হয়, provider currency সঠিকভাবে set না করে sell করবেন না।

## Continue with Google

নতুন client script mobile-এ redirect-first এবং desktop-এ popup-first ব্যবহার করে। Server ID token যাচাই না করে session তৈরি করে না।

Google login চালু করতে Firebase Console-এ নিশ্চিত করুন:

1. **Authentication → Sign-in method → Google → Enable**
2. **Authentication → Settings → Authorized domains**-এ `sft.kesug.com` যোগ করা আছে
3. Firebase project ID client script-এর project-এর সঙ্গে মিলে
4. Hosting-এ `firebase-login.php`, `config.php`, এবং `includes/google-auth-client.php` একই project-এর root structure-এ আছে

যদি Google provider বা Authorized domain Firebase Console-এ চালু না থাকে, শুধু coding দিয়ে login সফল হবে না—সেটা external Firebase setting।

## Deployment

- ZIP extract করার সময় সব file একই root folder-এ রাখুন।
- `config.secrets.php` existing private file হিসেবে রাখুন; public link বা অন্য কাউকে পাঠাবেন না।
- Upload শেষে browser cache/PWA cache clear করে login test করুন।
- আগে test user, ছোট provider package, সফল order এবং failed/refund order দিয়ে যাচাই করুন।
