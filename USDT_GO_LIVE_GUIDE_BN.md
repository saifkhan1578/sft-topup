# USDT Payment — সম্পূর্ণ Go-Live Guide

## ১. আগে backup

লাইভ database-এর phpMyAdmin থেকে **Export → Quick → SQL → Go** করে backup রাখুন। ZIP upload করার আগে পুরোনো project folder-এর backup-ও রাখুন।

## ২. SQL চালানোর নিয়ম

1. phpMyAdmin-এ সঠিক application database select করুন।
2. নতুন `USDT_COMPLETE_MIGRATION_COMPATIBLE.sql` খুলে সম্পূর্ণ contents SQL tab-এ paste করুন।
3. Run করুন।
4. এই নতুন file column/index আগে আছে কি না নিজে পরীক্ষা করে; তাই একই migration আবার চালালেও duplicate column/index error হওয়ার কথা নয়। বর্তমান PHP-এর automatic schema check-ও একই columns নিশ্চিত করে।
5. `settings` table-এ `usdt_enabled`, `usdt_chain`, `usdt_min_crypto`, `usdt_schema_v` আছে কি না দেখুন।

**কখনো live database-এ `RESET_TEST_DATA.sql` চালাবেন না।**

## ৩. Files replace

ZIP থেকে files extract করে পুরোনো project-এর উপর replace করুন। `config.secrets.php`-এ থাকা real secret values overwrite করবেন না; আগে backup নিয়ে প্রয়োজন হলে শুধু code files replace করুন।

## ৪. Admin settings

Admin → Settings → USDT:

- USDT enabled: ON
- Network: BNB Smart Chain (BEP20), যদি BEP20 ব্যবহার করেন
- Receiving address: নিজের সঠিক USDT BEP20 address paste করুন
- Minimum USDT: প্রয়োজন অনুযায়ী রাখুন
- Save করুন

Receiving address save করার পর Admin → USDT Test-এ:

1. Address/checksum test
2. Chain ID ও token decimals test
3. RPC `eth_getLogs` test
4. Simulation test
5. Pending scan test

সবগুলো successful না হওয়া পর্যন্ত real user payment চালু করবেন না।

## ৫. User payment rule

Payment page-এ user-এর জন্য সবচেয়ে গুরুত্বপূর্ণ বিষয়:

> **Fee কাটার পর Receive amount অবশ্যই page-এ দেখানো amount-এর সমান হতে হবে।**

User-কে Send amount নয়, exchange/wallet-এর final **Receive amount** দেখতে হবে। Binance, Bybit, Trust Wallet ইত্যাদির fee আলাদা হতে পারে। Fee সাইটের balance-এ যোগ হবে না।

## ৬. Owner-loss protection

বর্তমান নিরাপদ policy:

- Exact token amount না এলে automatic credit হয় না।
- কম amount এলে site বেশি টাকা credit করে না।
- বেশি amount এলে exact match না হওয়ায় automatic credit হয় না।
- একই blockchain TxID দ্বিতীয়বার credit হতে পারে না।
- Browser, redirect বা user-এর বলা amount বিশ্বাস করা হয় না; server blockchain log দেখে।
- Confirmation কম থাকলে credit হয় না।
- Wrong token contract/network-এর transfer match হয় না।

এই policy-এর কারণে site ভুল করে extra balance দেওয়ার ঝুঁকি কমে। তবে user ভুল network-এ পাঠালে blockchain transaction সাধারণত ফিরিয়ে আনা যায় না—তাই send করার আগে checklist দেখা বাধ্যতামূলক করুন।

## ৭. Test checklist

### Static tests

- সম্পূর্ণ PHP project-এ `php -l` চালাতে হবে।
- `usdt_units()`-এ BSC 18 decimals এবং Polygon 6 decimals পরীক্ষা করতে হবে।

### Admin simulation

Admin → USDT Test → Simulation-এ নিশ্চিত করুন:

- Wrong amount ignored
- কম confirmation-এ credit নয়
- Exact amount + required confirmation-এ একবার credit
- একই TxID replay করলে দ্বিতীয়বার credit নয়
- Balance শেষে simulation-এর আগের অবস্থায় ফিরে আসে

### Small real-money test

প্রথমে নিজের wallet দিয়ে minimum-এর কাছাকাছি ছোট real payment করুন:

1. Payment page-এর amount copy করুন।
2. সঠিক network select করুন।
3. Exchange confirmation screen-এ Receive amount exact কিনা দেখুন।
4. Transaction explorer-এ token contract, recipient address ও amount মিলান।
5. Required confirmation পর্যন্ত অপেক্ষা করুন।
6. User wallet ও deposit history দুটোতেই একবার credit হয়েছে কিনা দেখুন।

## ৮. User ভুল করলে

- কম amount: automatic verify হবে না; TxID ও screenshot নিয়ে admin review করবে।
- বেশি amount: automatic exact match না হলে admin review করবে; owner নিজে যাচাই না করে balance edit করবেন না।
- ভুল network: blockchain explorer-এ transaction সত্যিই correct receiving address/contract-এ গেছে কিনা দেখুন; wrong network হলে support promise করবেন না।
- Binance Pay/internal transfer: on-chain Transfer event না থাকলে system detect নাও করতে পারে।

## ৯. Cron

`cron-sync.php` নিয়মিত চালু রাখুন, যাতে user payment page বন্ধ করলেও pending deposit scan হয়। Hosting cron-এর secret/protection ঠিক রেখে সাধারণত প্রতি ১–৫ মিনিটে চালানো যায়।

## ১০. গুরুত্বপূর্ণ সীমা

সব gateway-এর fee সাইট আগে থেকে exact জানাতে পারে না। Fee exchange-এর final confirmation screen-এই নির্ভুল দেখা যায়। Fee tolerance দিয়ে কম amount-এ full credit করা হয়নি—এটি owner-loss এবং deposit mix-up-এর ঝুঁকি তৈরি করে।
