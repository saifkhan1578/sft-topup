# USDT Fee Policy — মালিকের জন্য

## সিদ্ধান্ত

এই সিস্টেমে blockchain-এ **fee কাটার পর যে net/Receive amount পৌঁছায়**, সেটিই যাচাই করা হবে। Gateway বা exchange-এর fee সাইটের user wallet-এ credit হবে না।

## User-কে কী করতে হবে

1. Payment page-এ দেখানো **Required receive amount** কপি করতে হবে।
2. নিজের exchange/wallet-এ network হিসেবে সঠিক chain বেছে নিতে হবে।
3. Send করার আগের confirmation screen-এ **Receive amount** দেখতে হবে।
4. Fee কাটার পর Receive amount-টি payment page-এর সংখ্যার সমান হলে তবেই send করতে হবে।

উদাহরণ:

```text
Send:    20.057 USDT
Fee:      0.020 USDT
Receive: 20.037 USDT
```

এখানে সাইটে credit/verify হবে 20.037 USDT-এর জন্য; 0.020 USDT fee সাইটে যোগ হবে না। অন্য gateway-তে fee আলাদা হলে Send amount-ও আলাদা হবে।

## কেন fee আগে থেকে দেখানো হচ্ছে না

প্রতিটি exchange/wallet-এর withdrawal fee আলাদা এবং সময়, network congestion, account tier ও gateway policy অনুযায়ী পরিবর্তন হতে পারে। তাই সাইট থেকে সব gateway-এর exact fee নির্ভরযোগ্যভাবে জানা যায় না। Final fee শুধু sender-এর gateway confirmation screen-এ নির্ভুল দেখা যায়।

## কম বা বেশি amount এলে policy

- **কম Receive amount:** exact match না হওয়ায় automatic verify/credit হবে না। এতে সাইট ভুল করে বেশি টাকা credit করবে না। Admin-কে transaction দেখে manual support/refund/adjustment policy অনুসরণ করতে হবে।
- **বেশি Receive amount:** বর্তমান নিরাপদ matcher exact amount ছাড়া automatic credit করে না; অতিরিক্ত অংশের জন্য automatic bonus দেওয়া হয় না।
- **ভুল network বা Binance Pay/internal transfer:** on-chain token transfer না হলে system detect নাও করতে পারে; user-কে আগে সতর্ক করতে হবে।

## মালিকের লাভ

- Exchange fee সাইটের balance-এ যোগ হয় না।
- Underpayment-এর কারণে সাইটের loss হয় না।
- Exact transaction এবং existing replay protection বজায় থাকে।
- User ভুল করলে কারণটি পরিষ্কারভাবে বোঝানো যায়।

## গুরুত্বপূর্ণ সতর্কতা

Fee tolerance দিয়ে কম amount-এ full credit চালু করা হয়নি। এটি চালু করলে কেউ কম টাকা পাঠিয়েও full credit পেতে পারে এবং একই receiving address-এ একাধিক pending payment ভুল match হওয়ার ঝুঁকি বাড়ে।
