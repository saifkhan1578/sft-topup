<?php
require 'config.php';
$page_title = 'Privacy Policy';
require 'includes/header.php';
$brand = (string)($site_name ?? 'SFT TOPUP');
?>

<section class="animate-fade-in pt-2">
    <div class="glass rounded-3xl p-5 mb-4">
        <h1 class="font-display font-extrabold text-xl text-slate-800 mb-1">Privacy Policy</h1>
        <p class="text-xs text-slate-500">Last updated: <?= date('F Y') ?></p>
    </div>

    <div class="glass rounded-3xl p-5 space-y-5 text-sm text-slate-600 leading-relaxed">
        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">1. Who we are</h2>
            <p><?= e($brand) ?> is an independently owned game top-up service. By creating an account or using this website you agree to this Privacy Policy. If you do not agree, please do not register or use the service.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">2. Information we collect</h2>
            <ul class="list-disc pl-5 space-y-1">
                <li><b>Account details:</b> your name, phone number and email address (or the name and email from your Google account if you sign in with Google).</li>
                <li><b>Password:</b> stored only in an encrypted (hashed) form. We can never see your real password.</li>
                <li><b>Order details:</b> the game, package, Player ID / UID, server and character name you enter so we can deliver your top-up.</li>
                <li><b>Payment records:</b> deposit and wallet history, amounts, currency and transaction references. Card, mobile-banking or crypto credentials are handled by the payment gateway and are not stored by us.</li>
                <li><b>Technical data:</b> IP address, browser/device type and cookies needed to keep you logged in and to protect the site from abuse.</li>
            </ul>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">3. How we use your information</h2>
            <ul class="list-disc pl-5 space-y-1">
                <li>To create and secure your account and process your orders and deposits.</li>
                <li>To deliver top-ups to the Player ID you provide and to resolve problems with an order.</li>
                <li>To send you account notifications such as order status, wallet updates, bonuses and support replies.</li>
                <li>To prevent fraud, spam and misuse, and to follow the law when required.</li>
            </ul>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">4. Sharing your information</h2>
            <p>We do not sell your personal information. We share only what is needed with the services that make <?= e($brand) ?> work: payment gateways (to process payments), top-up providers (your Player ID / UID and package to deliver the order), and Google / Firebase (if you choose Google sign-in). We may also disclose information if required by law or to protect our users and service.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">5. Cookies and local storage</h2>
            <p>We use cookies and similar storage to keep you signed in, remember your preferences and keep the site secure. If you disable cookies, some parts of the site (such as logging in) may not work.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">6. Your responsibilities</h2>
            <p>Please keep your password and support PIN private and enter your Player ID / UID carefully. Top-ups sent to a wrong ID because of an entry mistake are not refunded (see section 14). You must provide accurate information and use the service lawfully.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">7. Data retention and security</h2>
            <p>We keep your information while your account is active and as long as needed for order, payment and legal records. We use reasonable technical measures to protect your data, but no online service can be guaranteed to be 100% secure.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">8. Your choices</h2>
            <p>You can review and update your profile from the Account page. To ask for corrections or account deletion, contact our support team from the <a href="support.php" class="text-emerald-600 font-bold underline">Support</a> page.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">9. Changes to this policy</h2>
            <p>We may update this Privacy Policy from time to time. The latest version is always available on this page, and continued use of the service means you accept the updated policy.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">10. Contact</h2>
            <p>Questions about this policy? Reach us any time through the <a href="support.php" class="text-emerald-600 font-bold underline">Support</a> page.</p>
        </div>
    </div>

    <div class="glass rounded-3xl p-5 mt-4 space-y-5 text-sm text-slate-600 leading-relaxed" id="terms">
        <div>
            <h2 class="font-display font-extrabold text-lg text-slate-800 mb-1">Terms of Service, Ownership &amp; Refund Policy</h2>
            <p class="text-xs text-slate-500">নিয়ম, মালিকানা ও রিফান্ড নীতি — <?= e($brand) ?> ব্যবহার করলে আপনি এগুলো মেনে নিচ্ছেন।</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">11. Ownership &amp; Copyright · মালিকানা</h2>
            <p><?= e($brand) ?> — এর নাম, লোগো, ডিজাইন, ওয়েবসাইট ও অ্যাপের সম্পূর্ণ কোড এবং কনটেন্ট মালিকের নিজের তৈরি ও নিজস্ব সম্পত্তি। মালিকের লিখিত অনুমতি ছাড়া কেউ এটি বিক্রি, ভাড়া, কপি, পুনঃবিতরণ, নকল বা নিজের নামে ব্যবহার করতে পারবে না। অনুমতি ছাড়া এমন কিছু করলে আইনগত ব্যবস্থা নেওয়া হতে পারে।</p>
            <p class="mt-1 text-slate-500">The name, logo, design, source code and content of <?= e($brand) ?> are the exclusive property of its owner. Nobody may sell, resell, rent, copy, clone, redistribute or pass it off as their own without the owner's written permission.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">12. Independent Service · স্বাধীন সেবা</h2>
            <p><?= e($brand) ?> একটি স্বাধীন প্ল্যাটফর্ম। এটি কোনো সরকার, রাজনৈতিক দল, ব্যক্তি, কোম্পানি বা সংস্থার অধীনে চলে না এবং কারো প্রতিনিধি হিসেবে কাজ করে না। আমাদের নিজস্ব মতামত ও নীতিমালা অনুযায়ী সেবা পরিচালিত হয়; কোনো ব্যক্তি বা দলের ব্যক্তিগত চাপ বা অনুরোধে নিয়ম বদলানো হবে না। তবে প্রযোজ্য আইন, নিরাপত্তা বা সেবা পরিচালনার প্রয়োজনে নীতিমালা হালনাগাদ করা হতে পারে। ব্যবহারকারীরা নিজেদের প্রয়োজনমতো সেবা ব্যবহার করতে পারবেন, তবে এই ওয়েবসাইটের নিয়ম অবশ্যই মানতে হবে। নিয়ম ও বিরোধের ক্ষেত্রে অ্যাডমিনের সিদ্ধান্তই চূড়ান্ত। আমরা স্বতন্ত্র ও আলাদা অভিজ্ঞতা দেওয়ার চেষ্টা করি; তবে অন্য কোথাও অনুরূপ ওয়েবসাইট বা সেবা নেই—এমন নিশ্চয়তা দিচ্ছি না। গেম ও ব্র্যান্ডের নাম (Free Fire, PUBG ইত্যাদি) তাদের নিজ নিজ মালিকের; এগুলোর সাথে আমাদের অফিসিয়াল সম্পর্ক আছে বলে দাবি করা হয় না।</p>
            <p class="mt-1 text-slate-500"><?= e($brand) ?> is independently owned and is not affiliated with or operated by any government, political party, person, company or organization. We follow our own views and policies and do not change our rules merely because of an individual's or party's pressure or request. Policies may be updated when required by applicable law, security or service operations. Users may use the service for their needs, provided they follow these website rules; the admin's decision is final in disputes. We aim to provide a distinctive experience, but do not claim that no similar website or service exists elsewhere. Game names and trademarks belong to their respective owners, and we do not claim an official relationship with them.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">13. Admin's Decision Is Final · অ্যাডমিনের সিদ্ধান্তই চূড়ান্ত</h2>
            <p>অর্ডার, ডিপোজিট, রিফান্ড, কুপন, বোনাস, স্পিন রিওয়ার্ড, অ্যাকাউন্ট ব্লক বা যেকোনো বিরোধের ক্ষেত্রে অ্যাডমিনের সিদ্ধান্তই চূড়ান্ত। নিয়ম ভঙ্গ, প্রতারণা, ভুয়া তথ্য বা অপব্যবহার ধরা পড়লে আগে না জানিয়েই অ্যাকাউন্ট ব্লক, ব্যালেন্স আটকানো বা বোনাস/কুপন বাতিল করার অধিকার আমাদের আছে। সার্ভিস, দাম, অফার ও নিয়ম আমরা যেকোনো সময় বদলাতে পারি।</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">14. Wrong UID / Wrong Information — No Refund · ভুল UID দিলে রিফান্ড নেই</h2>
            <p>টপআপ দেওয়ার আগে আপনার Player ID / UID, সার্ভার ও ক্যারেক্টার নাম ভালো করে মিলিয়ে নিন। <b>ভুল UID বা ভুল তথ্য দিয়ে টপআপ করলে এবং অর্ডার সম্পন্ন (Completed) হয়ে গেলে <?= e($brand) ?> কোনো টাকা ফেরত (refund) দেবে না এবং ওই টপআপ ফিরিয়েও আনা যাবে না।</b> ভুল ID-তে ডেলিভারি হওয়ার দায় সম্পূর্ণ ব্যবহারকারীর।</p>
            <p class="mt-1 text-slate-500">If you enter a wrong UID / server / wrong details and the order is completed, <?= e($brand) ?> will not refund the amount and the top-up cannot be reversed. You are responsible for checking your details before you confirm.</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">15. Refund Rules · রিফান্ড কখন হয়</h2>
            <ul class="list-disc pl-5 space-y-1">
                <li>আমাদের বা সরবরাহকারীর দিক থেকে অর্ডার ব্যর্থ (Failed/Cancelled) হলে টাকা স্বয়ংক্রিয়ভাবে আপনার <?= e($brand) ?> Wallet-এ ফেরত যায়। মোবাইল ব্যাংকিং/কার্ডে ফেরত দেওয়া হয় না।</li>
                <li>সম্পন্ন (Completed) অর্ডার, ব্যবহার করা কুপন, জেতা স্পিন রিওয়ার্ড বা বোনাস ফেরতযোগ্য নয়।</li>
                <li>Wallet-এ জমা করা টাকা শুধু <?= e($brand) ?>-এর সেবা কেনার জন্য। অ্যাকাউন্ট নিয়ম ভাঙার কারণে ব্লক হলে ব্যালেন্স আটকে যেতে পারে।</li>
                <li>পেমেন্ট গেটওয়েতে টাকা কেটে গিয়ে ডিপোজিট না এলে সাথে সাথে Support-এ Transaction ID ও স্ক্রিনশট দিন। যাচাই করে সঠিক হলে যোগ করে দেওয়া হবে।</li>
                <li>রিফান্ডের যোগ্যতা যাচাই করে সিদ্ধান্ত নেবেন অ্যাডমিন।</li>
            </ul>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">16. Mistakes or Money Problems — Contact Support · ভুল বা টাকার সমস্যা হলে</h2>
            <p>ভুল করে কিছু করে ফেললে, টাকা কেটে গিয়ে কাজ না হলে, ডিপোজিট না এলে বা অর্ডারে কোনো সমস্যা হলে <b>দেরি না করে <a href="support.php" class="text-emerald-600 font-bold underline">Support</a>-এ মেসেজ দিন</b>। সাথে অর্ডার নম্বর, Transaction ID ও স্ক্রিনশট দিলে দ্রুত দেখা সম্ভব হয়। অর্ডার সম্পন্ন হওয়ার পর অনেক দেরিতে জানালে সাহায্য করা সম্ভব নাও হতে পারে।</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">17. Account Security · অ্যাকাউন্টের নিরাপত্তা</h2>
            <p>আপনার পাসওয়ার্ড ও Support PIN কাউকে বলবেন না। আপনার অ্যাকাউন্ট থেকে যা হয় তার দায়িত্ব আপনার। একজন ব্যক্তি একটির বেশি অ্যাকাউন্ট খুলে বোনাস, কুপন, রেফারেল বা স্পিনের অপব্যবহার করলে সব অ্যাকাউন্ট ব্লক হতে পারে।</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">18. Coupons, Bonus &amp; Spin · কুপন, বোনাস ও স্পিন</h2>
            <p>প্রতিটি কুপন, গিফট লিংক ও স্পিন রিওয়ার্ড শুধু একবার ব্যবহার করা যায় এবং মেয়াদ শেষ হলে বাতিল হয়ে যায়। কুপন বা বোনাস অন্যকে বিক্রি বা হস্তান্তর করা যাবে না। কোনো প্রতারণা ধরা পড়লে বোনাস/কুপন বাতিল ও ব্যালেন্স সমন্বয় করা হবে।</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">19. Delivery &amp; Service Availability · ডেলিভারি ও সেবা</h2>
            <p>সাধারণত অর্ডার দ্রুত সম্পন্ন হয়, তবে সরবরাহকারী, নেটওয়ার্ক বা গেমের সার্ভারের সমস্যায় দেরি হতে পারে। সার্ভার মেইনটেন্যান্স, স্টক শেষ বা গেমের নিয়ম বদলের কারণে সেবা সাময়িক বন্ধ থাকতে পারে। এর জন্য আমরা অতিরিক্ত ক্ষতিপূরণ দিতে বাধ্য নই। গেম কোম্পানির নিয়মে কোনো গেম অ্যাকাউন্টে সমস্যা হলে তার দায় <?= e($brand) ?>-এর নয়।</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">20. Prohibited Use · যা করা নিষেধ</h2>
            <ul class="list-disc pl-5 space-y-1">
                <li>চুরি করা বা ভুয়া পেমেন্ট দিয়ে অর্ডার/ডিপোজিট করা, চার্জব্যাক বা পেমেন্ট ফ্রড করা।</li>
                <li>বট, স্ক্রিপ্ট বা হ্যাকিং দিয়ে সাইট ও সিস্টেমে আঘাত করা।</li>
                <li>সাইটের কোড, ডিজাইন বা কনটেন্ট কপি করা, বিক্রি করা বা নিজের নামে চালানো।</li>
                <li>অন্য ব্যবহারকারী বা অ্যাডমিন টিমকে হয়রানি, গালিগালাজ বা ভুয়া অভিযোগ করা।</li>
            </ul>
            <p class="mt-1">এগুলো করলে অ্যাকাউন্ট স্থায়ীভাবে ব্লক এবং আইনি পদক্ষেপ নেওয়া হতে পারে।</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">21. Limitation of Liability · দায়ের সীমা</h2>
            <p><?= e($brand) ?>-এর সর্বোচ্চ দায় সংশ্লিষ্ট অর্ডারের টাকার পরিমাণের বেশি হবে না। ব্যবহারকারীর ভুল, তৃতীয় পক্ষের (পেমেন্ট গেটওয়ে, গেম কোম্পানি, ইন্টারনেট) সমস্যা বা আমাদের নিয়ন্ত্রণের বাইরের কারণে হওয়া ক্ষতির দায় আমরা নিই না।</p>
        </div>

        <div>
            <h2 class="font-display font-bold text-slate-800 mb-1">22. Acceptance · সম্মতি</h2>
            <p>অ্যাকাউন্ট খুলে বা এই ওয়েবসাইট/অ্যাপ ব্যবহার করে আপনি এই পলিসি ও নিয়মগুলো পড়েছেন এবং মেনে নিয়েছেন বলে ধরা হবে। নিয়ম মানতে না চাইলে অনুগ্রহ করে সেবা ব্যবহার করবেন না। যেকোনো প্রশ্নে <a href="support.php" class="text-emerald-600 font-bold underline">Support</a>-এ যোগাযোগ করুন।</p>
        </div>
    </div>
</section>

<?php require 'includes/footer.php'; ?>
