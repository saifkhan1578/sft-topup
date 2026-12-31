# V40 — USDT (BEP20 / EVM) অটো-ভেরিফাই পেমেন্ট  (Tron বাদ)

## কীভাবে কাজ করে
- **BDT** সিলেক্ট করলে আগের মতোই বাংলাদেশি গেটওয়ে (SecurePay/ZinuPay) — কিছু বদলায়নি।
- **USD / USDT** সিলেক্ট করলে `usdt-pay.php` খোলে: নেটওয়ার্কের নাম (বড় করে) + তোর Trust Wallet-এর `0x…` অ্যাড্রেস + পাঠানোর **এক্সাক্ট অ্যামাউন্ট** (যেমন 10.037) + QR + টাইমার + বাংলা/ইংরেজি সতর্কবার্তা।
- সার্ভার পাবলিক RPC নোড থেকে ওই অ্যাড্রেসে আসা USDT ট্রান্সফার (`eth_getLogs`) পড়ে, **এক্সাক্ট অ্যামাউন্ট** মেলায়, **কনফার্মেশন** (BSC: ১৫, Polygon: ৬৪) পূর্ণ হলে ওয়ালেটে ক্রেডিট দেয়। ব্রাউজারের কথা বিশ্বাস করা হয় না।
- পেমেন্ট সময় ৩০ মিনিট, দেরিতে এলেও আরও ৩ ঘণ্টা ধরা হয়। একই TxID দ্বিতীয়বার চলে না।
- ইউজার পেজ বন্ধ করে দিলেও `cron-sync.php` চালু থাকলে পেমেন্ট ধরা পড়ে।
- ক্রিপ্টোর আলাদা সর্বনিম্ন লিমিট: Admin → Settings (ডিফল্ট 5 USDT)। BDT-র লিমিট (`min_deposit`) আলাদা।

## ফ্রি API নিয়ে সত্যি কথা (ওয়েব সার্চে যাচাই)
- Etherscan V2-এর **ফ্রি প্ল্যানে এখন BNB Chain নেই**, আর পুরনো BscScan API বন্ধ। তাই BSC-র জন্য Etherscan/BscScan কী কোনো কাজে লাগবে না।
- তাই সিস্টেম **পাবলিক RPC নোড** (publicnode, dRPC, 1rpc, bnbchain) ব্যবহার করে — কোনো key লাগে না। একটা নোড ফেল করলে পরেরটা চেষ্টা করে।
- পাবলিক নোডে `eth_getLogs`-এর ব্লক-রেঞ্জ সীমা থাকে; কোড নিজে রেঞ্জ ছোট করে মানিয়ে নেয়।
- **কোন নোড আজ তোর সার্ভার থেকে আসলে কাজ করছে** সেটা আমি আমার জায়গা থেকে দেখতে পারিনি — Admin টেস্ট পেজের **Check connection** প্রতিটা নোড আলাদা করে দেখায়।
- সব নোড ফেল করলে: নিজের ফ্রি RPC URL (NodeReal / dRPC / Alchemy) বসাতে পারিস — Admin টেস্ট পেজের বক্সে (Save & test key) অথবা `config.secrets.php`-এর `EVM_RPC_URL`-এ। ভুল হলে (401/403) নিজে থেকে পাবলিক নোডে ফিরে যায়।

## নেটওয়ার্ক (সহজে বদলানো যায়)
`includes/usdt.php`-এর `usdt_chains()`-এ প্রতি নেটওয়ার্কের চেইন ID, টোকেন কনট্র্যাক্ট, ডেসিমাল, কনফার্মেশন, RPC লিস্ট আলাদা আছে।
| নেটওয়ার্ক | কনট্র্যাক্ট | ডেসিমাল |
|---|---|---|
| BNB Smart Chain (BEP20) — ডিফল্ট | `0x55d398326f99059fF775485246999027B3197955` | **18** |
| Polygon (PoS) | `0xc2132D05D31c914a87C6611C10748AEb04B58e8F` | 6 |
| BSC Testnet (শুধু অ্যাডমিন টেস্ট) | `0x337610d27c682E347C9cD60BD4b3b107C9d34dDd` | 18 |

Gate.io-তে ফি দেখে Admin → Settings → "Network customers pay on" থেকে বদলা। **Check connection** টোকেনের নিজের `decimals()` চেয়ে কনফিগের সাথে মিলিয়ে দেখে; না মিললে লাল লেখা আসবে — তখন লাইভ করিস না।

## আপলোড (ধাপে ধাপে)
1. হোস্টিং File Manager খোল → `htdocs` (সাইটের ফোল্ডার)। **আগে পুরো সাইটের ব্যাকআপ zip করে রাখ।**
2. নতুন zip আপলোড করে Extract করো, "Overwrite" দাও।
3. **`config.secrets.php` সার্ভারেরটাই রাখতে পারিস** (ওভাররাইট না করলেই হয়) — এতে ডাটাবেস পাসওয়ার্ড আছে। নতুন zip-এর এই ফাইলে শুধু একটা ঐচ্ছিক লাইন বদলেছে (`TRONGRID_API_KEY` গিয়ে `EVM_RPC_URL`)। সার্ভারের ফাইলে `TRONGRID_API_KEY` লাইন থাকলে থাকুক, ক্ষতি নেই।
4. সাইটে যেকোনো পেজ একবার খোল — ডাটাবেসে নতুন কলাম (`usdt_chain`) নিজে থেকে যোগ হবে।

## চালু করার ধাপ
1. Admin → **Settings** → "USDT (BEP20 / EVM)" বক্স:
   - ✔ Enable
   - Network: BNB Smart Chain (BEP20)
   - Receiving address: Trust Wallet থেকে **Copy** করে বসা (হাতে টাইপ করিস না)। সেভের সময় 0x + ৪০ হেক্স আর EIP-55 চেকসাম যাচাই হয়।
   - Minimum USD/USDT deposit: 5 (বদলানো যায়)
   - নিচে **Save** চাপ।
2. Admin → **USDT (Crypto)** পেজ (বাম মেনুতে)।

## টাকা ছাড়া টেস্ট (এই ক্রমে)
**ক) Free simulation** — সাইট-অ্যাকাউন্টের ইমেইল (Gmail) দাও → "Run free simulation"।
সবুজ ✅ লাইনগুলো আসতে হবে, শেষে: **🎉 All checks passed**। এতে ভুল অ্যামাউন্ট, কম কনফার্মেশন, সঠিক পেমেন্ট, ওয়ালেট ক্রেডিট, রিপ্লে-ব্লক, একই TxID দ্বিতীয় ডিপোজিটে ব্লক, আর ব্যালেন্স আগের মতো ফেরা — সব টেস্ট হয়।

**খ) Check connection** — Network = BNB Smart Chain (live) → বাটন চাপ।
ভালো: **"Connection OK ✓ — N of M node(s) pass every check"** + প্রতিটা নোডের নিচে ✓ (Chain ID 56, Token decimals 18, eth_getLogs works)।
খারাপ: "No node passed every check" → উপরের "সব নোড ফেল করলে" অংশ দেখ, আর ওই লেখাটা আমাকে পাঠা।

**গ) টেস্টনেট টেস্ট (ফ্রি নকল টোকেন)** — "2) Test a payment" → Network = BSC Testnet → Start test।
একটা অ্যামাউন্ট + তোর অ্যাড্রেস দেখাবে। ফ্রি টেস্ট টোকেন নেওয়ার ধাপ পেজেই "How to get FREE test tokens" ড্রপডাউনে আছে:
1. **MetaMask**-কে সেন্ডার ওয়ালেট বানা (Trust Wallet শুধু রিসিভার, টেস্টনেট জানার দরকার নেই)। **Recovery Phrase কাউকে দিবি না।**
2. MetaMask-এ "BNB Smart Chain Testnet" যোগ কর (Chain ID 97, সিম্বল tBNB, RPC `https://bsc-testnet-rpc.publicnode.com`)।
3. **bnbchain.org/en/testnet-faucet** থেকে tBNB + test USDT নে। (ফসেট ওই অ্যাড্রেসে BSC মেইননেটে ০.০০২ BNB চাইতে পারে; না থাকলে QuickNode/Chainstack-এর tBNB ফসেট ট্রাই কর — তাদেরও শর্ত আছে।)
4. ফসেটের টেস্ট-USDT কনট্র্যাক্ট যদি পেজে দেখানোটার থেকে আলাদা হয়, সেটা পেজের "Test token contract" ঘরে বসা।
5. MetaMask থেকে **ঠিক ওই অ্যামাউন্ট** ওই অ্যাড্রেসে পাঠা।
সফল হলে পেজে: **"✅ Payment detected and confirmed! Everything works."** (মাঝে "👀 waiting for confirmations (x/y)" দেখাতে পারে)।
টেস্টনেট কখনো আসল ক্রেডিট দেয় না, কোডে ব্লক করা আছে।
> ফসেট না পেলে (ক) আর (খ) পাশ হলেই যথেষ্ট ভরসা; (গ) হল বাড়তি যাচাই।

**ঘ) Scan now** — চাপলে: **"Scan OK ✓ — pending: N, credited now: N, waiting for confirmations: N"**।

## cron (ঐচ্ছিক কিন্তু ভালো)
ইউজার পেজ বন্ধ করলেও পেমেন্ট ধরতে: cron-job.org-এ `https://sft.kesug.com/cron-sync.php?secret=…` ৫ মিনিটে একবার (secret তোর আগের সেটআপের মতোই)।

## Admin → Deposits
প্রতিটি USDT ডিপোজিটে নেটওয়ার্ক + TxID (এক্সপ্লোরার লিংকসহ) দেখায়। অটো না ধরলে: এক্সপ্লোরার থেকে TxID (`0x…` ৬৬ অক্ষর) কপি করে ঘরে পেস্ট করে **Approve** চাপ। একই TxID দ্বিতীয়বার নেবে না।

## নতুন / বদলানো ফাইল
- নতুন: `USDT_EVM_SETUP_BN.md` (এই গাইড)
- সম্পূর্ণ নতুন করে লেখা: `includes/usdt.php`, `usdt-pay.php`, `sft_bhai_admin/usdt-test.php`
- বদলেছে: `usdt-check.php`, `add-money.php`, `cron-sync.php`, `sft_bhai_admin/settings.php`, `sft_bhai_admin/deposits.php`, `sft_bhai_admin/includes/admin_header.php` (মেনুর নাম), `config.secrets.php` (শুধু ঐচ্ছিক `EVM_RPC_URL` লাইন)
- মুছে গেছে: `USDT_SETUP_BN.md` (পুরনো Tron গাইড)
- `config.php` এবার বদলাইনি (শুধু `includes/usdt.php` লোড করে, আগের মতোই)।

## সতর্কতা
- শুধু **নির্দিষ্ট নেটওয়ার্কে** USDT পাঠাতে হবে; ভুল নেটওয়ার্কে পাঠালে টাকা হারাবে — পেমেন্ট পেজে বড় করে লেখা আছে।
- Binance Pay / ইন্টারনাল ট্রান্সফার অন-চেইনে আসে না, তাই ধরা পড়বে না।
- পুরনো (Tron) অপেক্ষমাণ ডিপোজিট থাকলে সেগুলো আর অটো-চেক হয় না; Admin → Deposits থেকে Reject করে দে।
- ⚠️ এই কোড **PHP চালিয়ে টেস্ট করা হয়নি**। হিসাবের অংশ (Keccak/চেকসাম/বড় সংখ্যা) আলাদা ভাবে যাচাই হয়েছে, কিন্তু আসল পরীক্ষা তোর সার্ভারে — উপরের ক)–ঘ) ধাপ।
- `config.secrets.php` কাউকে শেয়ার করিস না। Recovery Phrase / private key কখনো কোথাও দিবি না।
