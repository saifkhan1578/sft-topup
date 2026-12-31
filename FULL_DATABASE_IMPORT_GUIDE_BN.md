# পুরো Website Database SQL — ব্যবহারবিধি

## গুরুত্বপূর্ণ পার্থক্য

এই project-এর জন্য দুই ধরনের SQL দরকার:

1. **নতুন/খালি database:** `FULL_WEBSITE_SCHEMA_ONLY.sql`
2. **আগে থেকেই live database আছে:** `USDT_COMPLETE_MIGRATION_COMPATIBLE.sql` এবং application-এর automatic migrations

## নতুন database হলে

1. phpMyAdmin-এ নতুন database তৈরি করুন।
2. ওই database select করুন।
3. `FULL_WEBSITE_SCHEMA_ONLY.sql` Import করুন।
4. Import সফল হলে project-এর `config.secrets.php`-এ নতুন database credentials বসান।
5. Admin account, services, products, settings ও content আলাদা করে তৈরি/seed করতে হবে।

`FULL_WEBSITE_SCHEMA_ONLY.sql`-এ uploaded dump-এর 42টি table-এর structure আছে, কিন্তু customer rows, password hashes, email tokens, wallet balances, orders ও payment history ইচ্ছাকৃতভাবে বাদ দেওয়া হয়েছে। এতে পুরোনো live customer data অন্য database-এ ছড়িয়ে যাবে না।

## Live database হলে

`FULL_WEBSITE_SCHEMA_ONLY.sql` live database-এ চালাবেন না। এতে existing table-এর সঙ্গে conflict হতে পারে।

Live database-এর ক্ষেত্রে:

1. আগে phpMyAdmin → Export → Full backup নিন।
2. Uploaded structure dump-টি আপনার বর্তমান database-এর সঙ্গে মিলিয়ে নিন।
3. শুধু `USDT_COMPLETE_MIGRATION_COMPATIBLE.sql` চালান।
4. Code ZIP-এর current files replace করুন।
5. Admin → USDT Test চালিয়ে simulation/connection test করুন।

## কেন uploaded dump সরাসরি ব্যবহার করা হয়নি

Uploaded dump-এ বাস্তব user, admin, email, login token, wallet balance, orders ও payment history ছিল। সরাসরি অন্য database-এ import করলে পুরোনো data overwrite/duplicate বা sensitive-data exposure হতে পারে। তাই schema-only file তৈরি করা হয়েছে।

## Import-এর পরে প্রয়োজনীয় কাজ

Schema import website-এর table তৈরি করে; এটি নিজে থেকে catalog/content তৈরি করে না। তাই Admin panel থেকে:

- Admin login account
- Site settings
- Services/categories
- Products/prices
- Provider settings
- USDT receiving address
- USDT network ও RPC
- Banners/tutorials

সেট করতে হবে।

## USDT-এর জন্য অবশ্যই

- `USDT_COMPLETE_MIGRATION_COMPATIBLE.sql`-এর USDT অংশ চালানো থাকতে হবে।
- Receiving address সঠিক BSC/BEP20 address হতে হবে।
- Admin → USDT Test-এর সব check সফল হতে হবে।
- নিজের wallet দিয়ে ছোট real transaction test করতে হবে।

## Destructive SQL

Live database-এ কখনো `RESET_TEST_DATA.sql`, `DROP TABLE`, `TRUNCATE TABLE` বা পুরোনো full dump import করবেন না। এগুলো data loss করতে পারে।
