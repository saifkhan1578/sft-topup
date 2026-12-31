/* SFT TOPUP — site-wide language switch (English default / বাংলা)
   Saved in localStorage 'sft_lang'. Works on every page, PJAX swaps, popups. */
(function () {
  'use strict';
  var KEY = 'sft_lang';
  var BN = /[\u0980-\u09FF]/;

  var D = {
    /* ---------- header / nav / footer ---------- */
    'Home':'হোম','Support':'সাপোর্ট','Add Money':'টাকা যোগ','History':'হিস্টোরি','Leaders':'লিডার','Account':'অ্যাকাউন্ট',
    'Login':'লগইন','Log in':'লগইন','Currency':'কারেন্সি','Notifications':'নোটিফিকেশন','Notice':'নোটিশ','Notice:':'নোটিশ:',
    'Privacy Policy':'প্রাইভেসি পলিসি','Developer':'ডেভেলপার','. All rights reserved.':'। সর্বস্বত্ব সংরক্ষিত।','| All Rights Reserved':'| সর্বস্বত্ব সংরক্ষিত',
    'Install App':'অ্যাপ ইনস্টল','Install app':'অ্যাপ ইনস্টল','Install Now':'এখনই ইনস্টল','One tap, no browser tabs':'এক ট্যাপেই, ব্রাউজার ট্যাব ছাড়া',
    'Close':'বন্ধ করুন','Turn on notifications':'নোটিফিকেশন চালু করুন','Get instant alerts on this device':'এই ডিভাইসে তাৎক্ষণিক অ্যালার্ট পান',
    'The moment one lands in your wallet':'ওয়ালেটে টাকা ঢোকার সাথে সাথেই','Wishlist price drops':'উইশলিস্টে দাম কমলে','Never miss a cheaper package':'সস্তা প্যাকেজ কখনো মিস করবেন না',
    'Referral rewards':'রেফারেল রিওয়ার্ড','Know when a friend joins':'বন্ধু জয়েন করলে জানুন','Enable Notifications':'নোটিফিকেশন চালু করুন','Not now':'এখন না',
    "You're all set!":'সব ঠিক আছে!','Notifications are on for this device.':'এই ডিভাইসে নোটিফিকেশন চালু আছে।','Notifications are blocked':'নোটিফিকেশন ব্লক করা আছে',
    'Got it':'বুঝেছি','No notifications':'কোনো নোটিফিকেশন নেই','No notifications.':'কোনো নোটিফিকেশন নেই।','Failed to load':'লোড হয়নি','Starting music…':'মিউজিক চালু হচ্ছে…',
    'Preferred payment currency':'পছন্দের পেমেন্ট কারেন্সি','Toggle dark mode':'ডার্ক মোড','Dark / Light mode':'ডার্ক / লাইট মোড','Install App ':'অ্যাপ ইনস্টল',
    '— Instant Game Top-Up':'— ইনস্ট্যান্ট গেম টপ-আপ',

    /* ---------- account ---------- */
    'My Account':'আমার অ্যাকাউন্ট','Member since':'সদস্য হয়েছেন','Available balance':'বর্তমান ব্যালেন্স','Card holder':'কার্ড হোল্ডার','SFT WALLET':'SFT ওয়ালেট',
    'Completed orders':'সম্পন্ন অর্ডার','Completed spent':'মোট খরচ','Support PIN':'সাপোর্ট পিন','Orders':'অর্ডার','Spin':'স্পিন','Gifts':'গিফট',
    'Rewards':'রিওয়ার্ড','Refer & Earn':'রেফার করে আয়','Invite friends and earn a bonus':'বন্ধুদের ইনভাইট করে বোনাস পান','My Wishlist':'আমার উইশলিস্ট','Saved packages & price updates':'সেভ করা প্যাকেজ ও দামের আপডেট',
    'Player Card':'প্লেয়ার কার্ড','Your gamer ID card — save & share':'আপনার গেমার আইডি কার্ড — সেভ ও শেয়ার করুন','SFT Wrapped':'SFT র‍্যাপড','Your monthly & yearly recap':'মাসিক ও বার্ষিক রিক্যাপ',
    'Squad Wallet':'স্কোয়াড ওয়ালেট','Shared wallet with your team':'টিমের সাথে শেয়ার্ড ওয়ালেট','Ask a Friend to Pay':'বন্ধুকে পেমেন্ট করতে বলুন','Your payment links':'আপনার পেমেন্ট লিংক',
    'My Badges':'আমার ব্যাজ','Your earned achievements':'আপনার অর্জিত অ্যাচিভমেন্ট','Spin & Win':'স্পিন ও জিতুন','Win a bonus from free spins':'ফ্রি স্পিনে বোনাস জিতুন','free':'ফ্রি',
    'Profile':'প্রোফাইল','Account details':'অ্যাকাউন্টের তথ্য','Info & profile photo':'তথ্য ও প্রোফাইল ছবি','Name':'নাম','Email':'ইমেইল','Phone':'ফোন','N/A':'নেই','Profile photo':'প্রোফাইল ছবি',
    'Save photo':'ছবি সেভ করুন','Ready to upload':'আপলোডের জন্য প্রস্তুত','Image selected':'ছবি বাছাই হয়েছে','Uploaded!':'আপলোড হয়েছে!','Uploading…':'আপলোড হচ্ছে…','Optimizing…':'অপ্টিমাইজ হচ্ছে…',
    'Compressing for faster upload…':'দ্রুত আপলোডের জন্য কমপ্রেস হচ্ছে…','Profile photo updated successfully.':'প্রোফাইল ছবি সফলভাবে আপডেট হয়েছে।','Profile photo updated':'প্রোফাইল ছবি আপডেট হয়েছে',
    'JPG, PNG, or WebP · max 5 MB · resized in your browser before upload.':'JPG, PNG বা WebP · সর্বোচ্চ ৫ MB · আপলোডের আগে ব্রাউজারেই ছোট করা হবে।',
    'Talk to our support team':'আমাদের সাপোর্ট টিমের সাথে কথা বলুন','Log out':'লগ আউট','End this session safely':'নিরাপদে সেশন শেষ করুন','Welcome back':'স্বাগতম','Welcome back,':'স্বাগতম,',
    'Support':'সাপোর্ট','Help & Support':'সাহায্য ও সাপোর্ট','Network error — please try again.':'নেটওয়ার্ক সমস্যা — আবার চেষ্টা করুন।','Upload failed. Please try again.':'আপলোড ব্যর্থ। আবার চেষ্টা করুন।',
    'No file was uploaded.':'কোনো ফাইল আপলোড হয়নি।','Please upload a valid JPG, PNG, or WebP image up to 5 MB.':'৫ MB পর্যন্ত বৈধ JPG, PNG বা WebP ছবি দিন।',

    /* ---------- login / register / auth ---------- */
    'Welcome back ':'স্বাগতম','Log in to top up your games in seconds.':'কয়েক সেকেন্ডে গেম টপ-আপ করতে লগইন করুন।','By continuing you agree to our':'চালিয়ে গেলে আপনি আমাদের সাথে একমত হচ্ছেন',
    'or log in with email':'অথবা ইমেইলে লগইন করুন','Password':'পাসওয়ার্ড','Show':'দেখুন','Forgot password?':'পাসওয়ার্ড ভুলে গেছেন?','New here?':'নতুন?','Create an account':'অ্যাকাউন্ট খুলুন',
    'Create account':'অ্যাকাউন্ট খুলুন','Create your account':'আপনার অ্যাকাউন্ট খুলুন','It takes about a minute. Top up right after.':'এক মিনিটের মতো লাগবে। এরপরই টপ-আপ করুন।',
    'By continuing with Google you agree to our':'Google দিয়ে চালিয়ে গেলে আপনি আমাদের সাথে একমত হচ্ছেন','or sign up with email':'অথবা ইমেইলে সাইন আপ করুন',
    'We send a 6-digit code here to confirm it is yours.':'এটি আপনার কিনা নিশ্চিত করতে এখানে ৬ সংখ্যার কোড পাঠানো হবে।','Use 8 or more characters.':'৮ বা তার বেশি অক্ষর ব্যবহার করুন।',
    'I have read and agree to the':'আমি পড়েছি এবং সম্মত আছি','Already have an account?':'আগে থেকেই অ্যাকাউন্ট আছে?','Resend Code':'কোড আবার পাঠান','Wrong email? Go back':'ভুল ইমেইল? ফিরে যান',
    'Verify Your Email':'ইমেইল ভেরিফাই করুন','We sent a 6-digit code to':'আমরা ৬ সংখ্যার কোড পাঠিয়েছি','Verify Email':'ইমেইল ভেরিফাই করুন','Code not in your inbox?':'ইনবক্সে কোড পাননি?',
    'Please check your':'অনুগ্রহ করে দেখুন','Spam / Junk':'স্প্যাম / জাংক','folder too. It can take up to a minute to arrive.':'ফোল্ডারও। আসতে এক মিনিট পর্যন্ত লাগতে পারে।',
    'Account Created!':'অ্যাকাউন্ট তৈরি হয়েছে!','Your email is verified and your account is ready':'আপনার ইমেইল ভেরিফাই হয়েছে এবং অ্যাকাউন্ট প্রস্তুত','Save your login details?':'লগইনের তথ্য সেভ করবেন?',
    'Save as file':'ফাইল হিসেবে সেভ','File saved. Keep it safe.':'ফাইল সেভ হয়েছে। নিরাপদে রাখুন।','Continue to Dashboard':'ড্যাশবোর্ডে যান','Forgot Password':'পাসওয়ার্ড ভুলে গেছি',
    'Enter your registered email to receive a reset code':'রিসেট কোড পেতে আপনার নিবন্ধিত ইমেইল দিন','Send Reset Code':'রিসেট কোড পাঠান','Back to Login':'লগইনে ফিরুন','Reset Password':'পাসওয়ার্ড রিসেট',
    'Enter the code sent to':'যে কোডটি পাঠানো হয়েছে তা দিন','and choose a new password':'এবং নতুন পাসওয়ার্ড বাছুন','New Password':'নতুন পাসওয়ার্ড','Confirm Password':'পাসওয়ার্ড নিশ্চিত করুন',
    'Slide to verify you are human':'মানুষ প্রমাণ করতে স্লাইড করুন','Slide to verify':'ভেরিফাই করতে স্লাইড করুন',"You're confirmed human":'আপনি মানুষ হিসেবে নিশ্চিত',
    'Please try again.':'আবার চেষ্টা করুন।','Please fill in all fields.':'সব ঘর পূরণ করুন।','Incorrect email or password.':'ইমেইল অথবা পাসওয়ার্ড ভুল।','Logged in successfully!':'সফলভাবে লগইন হয়েছে!','Your account is currently blocked. Please contact support.':'আপনার অ্যাকাউন্ট বর্তমানে বন্ধ আছে। সাপোর্টে যোগাযোগ করুন।','Please verify your email before logging in.':'লগইন করার আগে আপনার ইমেইল ভেরিফাই করুন।','Login could not be completed. Please try again.':'লগইন সম্পন্ন হয়নি। আবার চেষ্টা করুন।','Too many login attempts. Please wait a few minutes and try again.':'অনেকবার লগইন চেষ্টা হয়েছে। কয়েক মিনিট পর আবার চেষ্টা করুন।','Registration could not be completed. Please try again.':'রেজিস্ট্রেশন সম্পন্ন হয়নি। আবার চেষ্টা করুন।','Please read and accept the Privacy Policy to create an account.':'অ্যাকাউন্ট খুলতে Privacy Policy পড়ে সম্মতি দিন।','Please enter a valid name, phone and email address.':'সঠিক নাম, ফোন এবং ইমেইল দিন।','Password must be at least 8 characters.':'পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।','An account already exists with this email.':'এই ইমেইলে আগে থেকেই অ্যাকাউন্ট আছে।','We could not send the verification email right now. Please try again.':'এই মুহূর্তে ভেরিফিকেশন ইমেইল পাঠানো যায়নি। আবার চেষ্টা করুন।','Verification code sent to your email.':'আপনার ইমেইলে ভেরিফিকেশন কোড পাঠানো হয়েছে।','Your verification session has expired. Please register again.':'ভেরিফিকেশন সেশন শেষ হয়ে গেছে। আবার রেজিস্ট্রেশন করুন।','Please enter a valid email address.':'সঠিক ইমেইল ঠিকানা দিন।','If that email is registered, a password reset code has been sent.':'ইমেইলটি নিবন্ধিত হলে পাসওয়ার্ড রিসেট কোড পাঠানো হয়েছে।','Password changed successfully. You are now logged in.':'পাসওয়ার্ড পরিবর্তন হয়েছে। আপনি এখন লগইন করেছেন।',

    'Too many requests. Please wait and try again.':'অনেকবার অনুরোধ হয়েছে। অপেক্ষা করে আবার চেষ্টা করুন।','Please wait 60 seconds before requesting another code.':'নতুন কোডের জন্য ৬০ সেকেন্ড অপেক্ষা করুন।','Could not send a new reset code.':'নতুন রিসেট কোড পাঠানো যায়নি।','A new reset code has been sent.':'নতুন রিসেট কোড পাঠানো হয়েছে।','Enter the 6-digit code.':'৬ সংখ্যার কোড দিন।','Passwords do not match.':'পাসওয়ার্ড দুটো মেলেনি।','That code is invalid or expired. Request a new code.':'কোডটি ভুল বা মেয়াদ শেষ। নতুন কোড নিন।','Incorrect reset code.':'রিসেট কোডটি ভুল।','Password reset could not be completed. Please try again.':'পাসওয়ার্ড রিসেট সম্পন্ন হয়নি। আবার চেষ্টা করুন।','Too many OTP requests. Please wait a few minutes.':'অনেকবার OTP চাওয়া হয়েছে। কয়েক মিনিট অপেক্ষা করুন।','Could not send the new verification code. Please try again.':'নতুন ভেরিফিকেশন কোড পাঠানো যায়নি। আবার চেষ্টা করুন।','A new verification code has been sent.':'নতুন ভেরিফিকেশন কোড পাঠানো হয়েছে।','Enter the 6-digit verification code.':'৬ সংখ্যার ভেরিফিকেশন কোড দিন।','Incorrect verification code.':'ভেরিফিকেশন কোডটি ভুল।','Verification could not be completed. Please try again.':'ভেরিফিকেশন সম্পন্ন হয়নি। আবার চেষ্টা করুন।','Email verified successfully. Welcome aboard!':'ইমেইল সফলভাবে ভেরিফাই হয়েছে। স্বাগতম!','The previous Google request was cancelled. Try again.':'আগের Google অনুরোধ বাতিল হয়েছে। আবার চেষ্টা করুন।','The Firebase API key is invalid.':'Firebase API key সঠিক নয়।','The Firebase API key is invalid or restricted for this domain.':'Firebase API key সঠিক নয় বা এই domain-এ restricted।','A Firebase internal error occurred. Please try again later.':'Firebase internal error হয়েছে। পরে আবার চেষ্টা করুন।','This domain is not listed in Firebase Authorized domains.':'এই domain Firebase Authorized domains-এ নেই।','The sign-in popup was blocked. Allow popups and try again.':'Sign-in popup বন্ধ হয়েছে। Popup allow করে আবার চেষ্টা করুন।','A network error occurred. Check your internet and try again.':'Network সমস্যা হয়েছে। Internet check করে আবার চেষ্টা করুন।','The Google sign-in window was closed. Try again.':'Google sign-in window বন্ধ হয়েছে। আবার চেষ্টা করুন।','Google sign-in could not load. Check your internet and refresh the page.':'Google sign-in লোড হয়নি। Internet check করে refresh করুন।','Google sign-in does not work in this in-app browser. Open this page in Chrome or Safari.':'এই in-app browser-এ Google sign-in চলে না। Chrome বা Safari-তে খুলুন।','Success! Redirecting you…':'সফল! আপনাকে নিয়ে যাওয়া হচ্ছে…',
    /* ---------- home ---------- */
    'Fast • Secure • Simple':'দ্রুত • নিরাপদ • সহজ','Instant top-up for your favorite games, delivered in minutes.':'প্রিয় গেমের ইনস্ট্যান্ট টপ-আপ, মিনিটেই ডেলিভারি।','Tutorial':'টিউটোরিয়াল',
    'Flash Sale':'ফ্ল্যাশ সেল','Live now':'এখন চলছে','No games available yet — check back soon.':'এখনো কোনো গেম নেই — শীঘ্রই আবার দেখুন।','No games found':'কোনো গেম পাওয়া যায়নি',
    'Latest Orders':'সর্বশেষ অর্ডার','The largest top-up platform in Bangladesh':'বাংলাদেশের সবচেয়ে বড় টপ-আপ প্ল্যাটফর্ম','Game Diamond Top-Up':'গেম ডায়মন্ড টপ-আপ','All':'সব',
    'Search games…':'গেম খুঁজুন…','Facebook':'ফেসবুক','YouTube':'ইউটিউব','Telegram':'টেলিগ্রাম','WhatsApp':'হোয়াটসঅ্যাপ','Messenger':'মেসেঞ্জার','Website':'ওয়েবসাইট',

    /* ---------- top-up page ---------- */
    'Back to Games':'গেমে ফিরুন','reviews':'রিভিউ','Select Package':'প্যাকেজ বাছুন','No packages available':'কোনো প্যাকেজ নেই','Account Info':'অ্যাকাউন্ট তথ্য','Reordering':'আবার অর্ডার হচ্ছে',
    'Your saved IDs for this game — tap to fill':'এই গেমের সেভ করা আইডি — ট্যাপ করে বসান','Select a package to see the exact information required for that product.':'প্যাকেজ বাছলে কী কী তথ্য লাগবে তা দেখা যাবে।',
    'Player ID / UID':'প্লেয়ার আইডি / UID','Check':'চেক','Server / Zone ID':'সার্ভার / জোন আইডি','Select Server / Zone ID':'সার্ভার / জোন আইডি বাছুন','Character Name':'ক্যারেক্টারের নাম','Save this ID as':'এই আইডি সেভ করুন',
    "You're buying":'আপনি কিনছেন','Subtotal':'সাবটোটাল','Coupon Discount':'কুপন ডিসকাউন্ট','Payable':'প্রদেয়','Select Payment':'পেমেন্ট বাছুন','Wallet Pay':'ওয়ালেট পে','Use BDT Balance':'BDT ব্যালেন্স ব্যবহার করুন',
    'Instant Pay':'ইনস্ট্যান্ট পে','BDT / USD / USDT Gateway':'BDT / USD / USDT গেটওয়ে',"Pay from your team's shared balance":'টিমের শেয়ার্ড ব্যালেন্স থেকে পরিশোধ করুন','Which squad pays?':'কোন স্কোয়াড পেমেন্ট করবে?',
    'Every member of the squad can see this purchase.':'স্কোয়াডের সবাই এই কেনাকাটা দেখতে পাবে।','Manage squads':'স্কোয়াড পরিচালনা','Gateway currency':'গেটওয়ে কারেন্সি','Gateway charge will use the selected currency equivalent.':'গেটওয়ে চার্জ নির্বাচিত কারেন্সির সমমানে হবে।',
    'Your wallet balance:':'আপনার ওয়ালেট ব্যালেন্স:','Buy Now':'এখনই কিনুন','Processing…':'প্রসেস হচ্ছে…','Gift This Pack to a Friend':'এই প্যাক বন্ধুকে গিফট করুন','Creating link…':'লিংক তৈরি হচ্ছে…',
    'Gift link created! Send it to your friend:':'গিফট লিংক তৈরি হয়েছে! বন্ধুকে পাঠান:','Valid for 7 days. Unclaimed gifts are refunded to your wallet automatically.':'৭ দিন বৈধ। কেউ না নিলে টাকা স্বয়ংক্রিয়ভাবে ওয়ালেটে ফেরত আসবে।',
    'View your gifts':'আপনার গিফট দেখুন','গুরুত্বপূর্ণ নোটিশ · Important Notice':'গুরুত্বপূর্ণ নোটিশ','Important Notice':'গুরুত্বপূর্ণ নোটিশ','Placing Your Order':'অর্ডার দেওয়া হচ্ছে','Sending your top-up request securely…':'নিরাপদে টপ-আপ রিকুয়েস্ট পাঠানো হচ্ছে…',
    'Community feedback':'কমিউনিটি ফিডব্যাক','What buyers say':'ক্রেতারা কী বলছেন','Select an option':'একটি অপশন বাছুন','Loading provider server options...':'সার্ভার অপশন লোড হচ্ছে...','Select Server / Zone':'সার্ভার / জোন বাছুন','Checking...':'চেক হচ্ছে...',
    'Have a coupon code? · কুপন থাকলে এখানে চাপো':'কুপন কোড আছে? এখানে চাপুন','Apply':'প্রয়োগ','Coupon bonus':'কুপন বোনাস','Wallet credit':'ওয়ালেট ক্রেডিট','Copy':'কপি','Copied':'কপি হয়েছে','Add':'যোগ','Other':'অন্যান্য','Open':'খুলুন',

    /* ---------- add money ---------- */
    'Wallet Balance':'ওয়ালেট ব্যালেন্স','Secure':'নিরাপদ','You pay':'আপনি দিবেন','Proceed to Secure Payment':'নিরাপদ পেমেন্টে এগিয়ে যান','Please wait…':'অপেক্ষা করুন…','Secure checkout ·':'নিরাপদ চেকআউট ·',
    'Instant credit':'তাৎক্ষণিক ক্রেডিট','Deposits · last 30 days':'ডিপোজিট · গত ৩০ দিন','Confirm payment':'পেমেন্ট নিশ্চিত করুন','Payment currency':'পেমেন্ট কারেন্সি','Exchange rate':'এক্সচেঞ্জ রেট','Edit amount':'পরিমাণ বদলান',
    'Redirecting to Payment':'পেমেন্টে নেওয়া হচ্ছে','Taking you to the secure gateway':'নিরাপদ গেটওয়েতে নেওয়া হচ্ছে','Pending':'পেন্ডিং','Completed':'সম্পন্ন','Earned':'অর্জিত',

    /* ---------- history / track ---------- */
    'Order History':'অর্ডার হিস্টোরি','গত ৩০ দিনের সব অর্ডার · Track your orders and review completed purchases':'গত ৩০ দিনের সব অর্ডার — ট্র্যাক করুন ও রিভিউ দিন','No orders yet':'এখনো কোনো অর্ডার নেই',
    'Package:':'প্যাকেজ:','Server / Zone:':'সার্ভার / জোন:','Character:':'ক্যারেক্টার:','Order:':'অর্ডার:','Reorder — same ID':'আবার অর্ডার — একই আইডি','Your review':'আপনার রিভিউ','Review this product':'এই পণ্যের রিভিউ দিন','Submit review':'রিভিউ জমা দিন',
    'Track Your Order':'অর্ডার ট্র্যাক করুন','Check your order status anytime with your order number — no login needed':'অর্ডার নম্বর দিয়ে যেকোনো সময় স্ট্যাটাস দেখুন — লগইন লাগবে না','No order found with this order number. Please check the number again.':'এই নম্বরে কোনো অর্ডার পাওয়া যায়নি। নম্বরটি আবার দেখুন।',
    'Order #':'অর্ডার #','Order time:':'অর্ডারের সময়:','Order Received':'অর্ডার গৃহীত','Payment Confirmed':'পেমেন্ট নিশ্চিত','Share this tracking link':'এই ট্র্যাকিং লিংক শেয়ার করুন','bKash':'বিকাশ','Nagad':'নগদ','Rocket':'রকেট','Card':'কার্ড','Saved for later':'পরের জন্য সেভ',

    /* ---------- tutorial ---------- */
    'Video Tutorials':'ভিডিও টিউটোরিয়াল','How to use our service':'আমাদের সার্ভিস কীভাবে ব্যবহার করবেন','How to Place an Order':'কীভাবে অর্ডার করবেন','Select your game from the home page':'হোম পেজ থেকে গেম বাছুন','Choose a package':'প্যাকেজ বাছুন',
    'Enter your Player ID':'আপনার প্লেয়ার আইডি দিন','Select Wallet Pay or Instant Pay':'ওয়ালেট পে বা ইনস্ট্যান্ট পে বাছুন','Click the Buy Now button':'"এখনই কিনুন" বাটনে চাপুন','How to Add Money':'কীভাবে টাকা যোগ করবেন','Tap "Add Money" from the bottom menu':'নিচের মেনু থেকে "টাকা যোগ" চাপুন',
    'Click Proceed to Payment':'"পেমেন্টে এগিয়ে যান" চাপুন','Complete the payment — your balance updates automatically':'পেমেন্ট সম্পন্ন করুন — ব্যালেন্স নিজে থেকেই আপডেট হবে','Important':'গুরুত্বপূর্ণ','Updates':'আপডেট','video':'ভিডিও','Video guides are coming soon.':'ভিডিও গাইড শীঘ্রই আসছে।',
    '• Enter the correct Player ID — diamonds sent to a wrong ID cannot be refunded':'• সঠিক প্লেয়ার আইডি দিন — ভুল আইডিতে ডায়মন্ড গেলে ফেরত পাওয়া যায় না','• Delivery happens within 1–30 minutes after ordering':'• অর্ডারের ১–৩০ মিনিটের মধ্যে ডেলিভারি হয়','• Contact us on WhatsApp if you run into any issue':'• কোনো সমস্যা হলে হোয়াটসঅ্যাপে যোগাযোগ করুন',

    /* ---------- support ---------- */
    'Support center':'সাপোর্ট সেন্টার','How can we help?':'কীভাবে সাহায্য করতে পারি?','Fast, friendly help for your orders and wallet.':'অর্ডার ও ওয়ালেট নিয়ে দ্রুত ও আন্তরিক সহায়তা।','Typical response time: under 15 minutes':'সাধারণত ১৫ মিনিটের মধ্যে উত্তর',
    'Your support PIN':'আপনার সাপোর্ট পিন','Choose a channel':'মাধ্যম বাছুন','We are ready to help':'আমরা সাহায্যের জন্য প্রস্তুত','Fastest response for urgent order help':'জরুরি অর্ডার সহায়তায় সবচেয়ে দ্রুত','Order updates and support chat':'অর্ডার আপডেট ও সাপোর্ট চ্যাট',
    'Facebook page':'ফেসবুক পেজ','Message us whenever you need assistance':'সাহায্য লাগলেই মেসেজ করুন','Before you message':'মেসেজ করার আগে','Help us resolve it faster':'দ্রুত সমাধানে সাহায্য করুন','Order ID':'অর্ডার আইডি','Find it in your order history.':'অর্ডার হিস্টোরিতে পাবেন।',
    'Short description':'সংক্ষিপ্ত বিবরণ','Add a screenshot or payment reference if available.':'স্ক্রিনশট বা পেমেন্ট রেফারেন্স থাকলে যোগ করুন।','Quick answers':'দ্রুত উত্তর','Frequently asked questions':'সাধারণ জিজ্ঞাসা','How long does delivery take?':'ডেলিভারিতে কত সময় লাগে?',
    'I entered the wrong Player ID':'আমি ভুল প্লেয়ার আইডি দিয়েছি','Contact us immediately with your Order ID. If the order has not been processed yet, we can try to correct it.':'অর্ডার আইডি সহ এখনই যোগাযোগ করুন। অর্ডার প্রসেস না হয়ে থাকলে আমরা ঠিক করার চেষ্টা করব।',
    'My payment was deducted but balance did not update':'পেমেন্ট কেটেছে কিন্তু ব্যালেন্স আপডেট হয়নি','Send your transaction ID and amount. Our team will verify the payment and assist you as quickly as possible.':'ট্রানজ্যাকশন আইডি ও পরিমাণ পাঠান। আমাদের টিম যাচাই করে দ্রুত সাহায্য করবে।',
    'How do I place an order?':'কীভাবে অর্ডার করব?','Follow the step-by-step':'ধাপে ধাপে অনুসরণ করুন','tutorial guide':'টিউটোরিয়াল গাইড','for ordering and adding money.':'অর্ডার ও টাকা যোগ করার জন্য।',

    /* ---------- refer / wishlist / leaderboard / spin / gifts / squad ---------- */
    'Refer & Earn a Bonus':'রেফার করে বোনাস আয় করুন','When a friend signs up with your link and completes their first top-up, you get':'বন্ধু আপনার লিংকে সাইন আপ করে প্রথম টপ-আপ করলে আপনি পাবেন','and your friend gets':'আর আপনার বন্ধু পাবে','wallet bonus!':'ওয়ালেট বোনাস!',
    'Share with Friends':'বন্ধুদের সাথে শেয়ার করুন','Total Referrals':'মোট রেফারেল','Bonus Earned':'অর্জিত বোনাস','People You Referred':'যাদের রেফার করেছেন','No one has used your link yet.':'এখনো কেউ আপনার লিংক ব্যবহার করেনি।','Bonus Received':'বোনাস পেয়েছেন','Share':'শেয়ার','Share করো':'শেয়ার',
    'Price Drop':'দাম কমেছে','Unavailable':'অনুপলব্ধ','Buy':'কিনুন','Remove':'সরান','SFT TOPUP COMMUNITY':'SFT টপ-আপ কমিউনিটি','Top Spenders':'সেরা খরচকারী','Our most loyal players, ranked by completed BDT top-up spending.':'সম্পন্ন BDT টপ-আপ খরচ অনুযায়ী আমাদের সবচেয়ে বিশ্বস্ত প্লেয়াররা।',
    'Your current rank':'আপনার বর্তমান র‍্যাঙ্ক','Keep topping up to climb the board.':'টপ-আপ চালিয়ে যান, র‍্যাঙ্কে উঠুন।','No completed top-ups yet. Be the first champion.':'এখনো কোনো সম্পন্ন টপ-আপ নেই। প্রথম চ্যাম্পিয়ন হোন।','completed':'সম্পন্ন','All-time ranking':'সর্বকালের র‍্যাঙ্কিং','More champions':'আরও চ্যাম্পিয়ন','completed orders':'সম্পন্ন অর্ডার',
    'Free Spin On Every Order':'প্রতি অর্ডারে ফ্রি স্পিন','Spin & Win 🎡':'স্পিন ও জিতুন 🎡','Your Free Spins:':'আপনার ফ্রি স্পিন:',"You'll get 1 free spin after every successful order":'প্রতিটি সফল অর্ডারের পর ১টি ফ্রি স্পিন পাবেন','Spin History':'স্পিন হিস্টোরি',"You haven't spun yet.":'এখনো স্পিন করেননি।',
    'My Gift Links':'আমার গিফট লিংক','গত ৩০ দিনে পাঠানো gift। কেউ না নিলে ৭ দিন পর টাকা নিজে থেকেই ফেরত আসে।':'গত ৩০ দিনে পাঠানো গিফট। কেউ না নিলে ৭ দিন পর টাকা নিজে থেকেই ফেরত আসে।',"You haven't sent any gifts yet.":'এখনো কোনো গিফট পাঠাননি।','Browse games →':'গেম দেখুন →','Cancel':'বাতিল','Expires':'মেয়াদ শেষ','Claimed on':'গ্রহণের তারিখ','OWNER':'মালিক',
    'যেকোনো গেম খুলে প্যাকেজ বাছুন, তারপর Payment-এ':'যেকোনো গেম খুলে প্যাকেজ বাছুন, তারপর পেমেন্টে','"Squad Wallet"':'"স্কোয়াড ওয়ালেট"',

    /* ---------- privacy ---------- */
    'Last updated:':'সর্বশেষ আপডেট:','1. Who we are':'১. আমরা কারা','2. Information we collect':'২. যে তথ্য আমরা সংগ্রহ করি','3. How we use your information':'৩. আপনার তথ্য কীভাবে ব্যবহার করি','4. Sharing your information':'৪. তথ্য শেয়ারিং','5. Cookies and local storage':'৫. কুকিজ ও লোকাল স্টোরেজ',
    '6. Your responsibilities':'৬. আপনার দায়িত্ব','7. Data retention and security':'৭. ডেটা সংরক্ষণ ও নিরাপত্তা','8. Your choices':'৮. আপনার পছন্দ','9. Changes to this policy':'৯. এই পলিসির পরিবর্তন','10. Contact':'১০. যোগাযোগ','Account details:':'অ্যাকাউন্টের তথ্য:','Password:':'পাসওয়ার্ড:','Order details:':'অর্ডারের তথ্য:','Payment records:':'পেমেন্ট রেকর্ড:','Technical data:':'টেকনিক্যাল ডেটা:',
    'Questions about this policy? Reach us any time through the':'এই পলিসি নিয়ে প্রশ্ন? যেকোনো সময় যোগাযোগ করুন'
  };

  /* Bangla→English for the few bilingual leftovers so English mode is clean */
  var EN_FIX = {
    'Share করো':'Share','গত ৩০ দিনের সব অর্ডার · Track your orders and review completed purchases':'Last 30 days of orders · Track your orders and review completed purchases',
    'গুরুত্বপূর্ণ নোটিশ · Important Notice':'Important Notice','Have a coupon code? · কুপন থাকলে এখানে চাপো':'Have a coupon code?',
    'গত ৩০ দিনে পাঠানো gift। কেউ না নিলে ৭ দিন পর টাকা নিজে থেকেই ফেরত আসে।':'Gifts sent in the last 30 days. Unclaimed gifts are refunded to your wallet after 7 days.',
    'যেকোনো গেম খুলে প্যাকেজ বাছুন, তারপর Payment-এ':'Open any game, choose a package, then on Payment choose',
    'এই domain Firebase → Authentication → Settings → Authorized domains-এ যোগ করা নেই।':'This domain is not added to Firebase Authorized domains.',
    'Firebase-এ Google provider চালু নেই (Authentication → Sign-in method → Google → Enable)।':'Google sign-in is not enabled in Firebase.',
    'Popup blocked হয়েছে। Browser-এর popup allow করে আবার চেষ্টা করুন।':'The sign-in popup was blocked. Allow popups and try again.',
    'Network সমস্যা হয়েছে। Internet check করে আবার চেষ্টা করুন।':'A network error occurred. Check your internet and try again.',
    'Google login window বন্ধ করা হয়েছে। আবার চেষ্টা করুন।':'The Google sign-in window was closed. Try again.',
    'Google সেবা লোড হয়নি। Internet check করে পেজ রিফ্রেশ করুন (gstatic.com ব্লক থাকতে পারে)।':'Google sign-in could not load. Check your internet and refresh the page.',
    'এই in-app browser-এ Google লগইন চলে না। পেজটি Chrome বা Safari-তে খুলুন (⋮ মেনু → Open in browser)।':'Google sign-in does not work in this in-app browser. Open this page in Chrome or Safari.',
    'সফল! আপনাকে নিয়ে যাওয়া হচ্ছে…':'Success! Redirecting you…'

  };

  var MONTHS = {Jan:'জানু',Feb:'ফেব',Mar:'মার্চ',Apr:'এপ্রিল',May:'মে',Jun:'জুন',Jul:'জুলাই',Aug:'আগস্ট',Sep:'সেপ্টেম্বর',Oct:'অক্টোবর',Nov:'নভেম্বর',Dec:'ডিসেম্বর'};
  function bnMonths(s){ return s.replace(/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\b/g,function(m){return MONTHS[m];}); }

  /* pattern rules (dynamic text) */
  var RX = [
    [/^\d{1,2} (Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) \d{4}$/, function(m){return bnMonths(m[0]);}],
    [/^Member since (.+)$/, function(m){return 'সদস্য হয়েছেন '+bnMonths(m[1]);}],
    [/^Welcome back, (.+)!$/, function(m){return 'স্বাগতম, '+m[1]+'!';}],
    [/^(\d+) free$/, function(m){return m[1]+'টি ফ্রি';}],
    [/^Order #(.+)$/, function(m){return 'অর্ডার #'+m[1];}],
    [/^Last updated: (.+)$/, function(m){return 'সর্বশেষ আপডেট: '+bnMonths(m[1]);}],
    [/^(\d+) reviews?$/, function(m){return m[1]+' রিভিউ';}],
    [/^Your wallet balance: (.+)$/, function(m){return 'আপনার ওয়ালেট ব্যালেন্স: '+m[1];}]
  ];

  var lang = 'en';
  try { lang = localStorage.getItem(KEY) === 'bn' ? 'bn' : 'en'; } catch (e) {}
  window.__sftLang = lang;

  var SKIP = {SCRIPT:1,STYLE:1,TEXTAREA:1,CODE:1,PRE:1,NOSCRIPT:1,OPTION_X:1};
  var busy = false, mo = null;

  function norm(s){ return s.replace(/\s+/g,' ').trim(); }

  function pick(txt){               // returns translated string for current lang, or null
    var k = norm(txt); if (!k) return null;
    if (lang === 'bn') {
      if (D.hasOwnProperty(k)) return D[k];
      for (var i = 0; i < RX.length; i++) { var m = k.match(RX[i][0]); if (m) return RX[i][1](m); }
      if (k.indexOf(' · ') > -1) { var p = k.split(' · '); if (p.length === 2) { var b0 = BN.test(p[0]), b1 = BN.test(p[1]); if (b0 !== b1) return b0 ? p[0] : p[1]; } }
      return null;
    }
    if (EN_FIX.hasOwnProperty(k)) return EN_FIX[k];
    if (BN.test(k) && k.indexOf(' · ') > -1) { var q = k.split(' · '); if (q.length === 2) { var c0 = BN.test(q[0]), c1 = BN.test(q[1]); if (c0 !== c1) return c0 ? q[1] : q[0]; } }
    return null;
  }

  function doText(node){
    var cur = node.nodeValue;
    if (node.__sftT !== undefined && cur !== node.__sftT) { node.__sftO = undefined; node.__sftT = undefined; }   // site changed it
    var base = node.__sftO !== undefined ? node.__sftO : cur;
    var t = pick(base);
    if (t === null) { if (node.__sftO !== undefined && cur !== node.__sftO) { node.nodeValue = node.__sftO; } node.__sftO = undefined; node.__sftT = undefined; return; }
    var lead = (base.match(/^\s*/) || [''])[0], trail = (base.match(/\s*$/) || [''])[0];
    var out = lead + t + trail;
    if (node.__sftO === undefined) node.__sftO = base;
    node.__sftT = out;
    if (cur !== out) node.nodeValue = out;
  }

  var ATTRS = ['placeholder','title','aria-label','alt'];
  function doAttrs(el){
    for (var i = 0; i < ATTRS.length; i++) {
      var a = ATTRS[i]; if (!el.hasAttribute(a)) continue;
      var key = '__sft_' + a, cur = el.getAttribute(a), rec = el[key];
      if (rec && cur !== rec.t) rec = el[key] = undefined;
      var base = rec ? rec.o : cur, t = pick(base);
      if (t === null) { if (rec) el.setAttribute(a, rec.o); el[key] = undefined; continue; }
      if (!rec) el[key] = {o: base, t: t};
      if (cur !== t) el.setAttribute(a, t);
    }
    if (el.tagName === 'INPUT' && /^(submit|button)$/i.test(el.type || '')) {
      var v = el.value, r2 = el.__sft_v; if (r2 && v !== r2.t) r2 = el.__sft_v = undefined;
      var b2 = r2 ? r2.o : v, t2 = pick(b2);
      if (t2 === null) { if (r2) el.value = r2.o; el.__sft_v = undefined; } else { if (!r2) el.__sft_v = {o: b2, t: t2}; if (v !== t2) el.value = t2; }
    }
  }

  function walk(root){
    if (!root) return;
    if (root.nodeType === 3) { if (root.parentNode && !SKIP[root.parentNode.nodeName]) doText(root); return; }
    if (root.nodeType !== 1 || SKIP[root.nodeName]) return;
    if (root.getAttribute && root.getAttribute('data-no-i18n') !== null) return;
    doAttrs(root);
    var w = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
      acceptNode: function(n){
        if (n.nodeType === 1) { if (SKIP[n.nodeName] || n.hasAttribute('data-no-i18n')) return NodeFilter.FILTER_REJECT; doAttrs(n); return NodeFilter.FILTER_SKIP; }
        return NodeFilter.FILTER_ACCEPT;
      }
    });
    var n; while ((n = w.nextNode())) doText(n);
  }

  function title(){
    if (window.__sftTitleO === undefined) window.__sftTitleO = document.title;
    if (lang === 'bn') { var t = window.__sftTitleO; document.title = t.replace('— Instant Game Top-Up','— ইনস্ট্যান্ট গেম টপ-আপ'); }
    else document.title = window.__sftTitleO;
  }

  function apply(root){
    busy = true;
    try { walk(root || document.body); } catch (e) {}
    busy = false;
  }

  function paintToggle(){
    document.documentElement.setAttribute('lang', lang);
    document.documentElement.setAttribute('data-lang', lang);
    var b = document.querySelectorAll('.sft-lang-btn');
    for (var i = 0; i < b.length; i++) {
      var en = b[i].querySelector('[data-l="en"]'), bn = b[i].querySelector('[data-l="bn"]');
      if (en) en.classList.toggle('on', lang === 'en');
      if (bn) bn.classList.toggle('on', lang === 'bn');
    }
  }

  function start(){
    paintToggle(); title(); apply(document.body);
    if (mo) mo.disconnect();
    mo = new MutationObserver(function(list){
      if (busy) return;
      busy = true;
      try {
        for (var i = 0; i < list.length; i++) {
          var m = list[i];
          if (m.type === 'characterData') { if (m.target.parentNode && !SKIP[m.target.parentNode.nodeName]) doText(m.target); }
          else if (m.type === 'attributes') { doAttrs(m.target); }
          else for (var j = 0; j < m.addedNodes.length; j++) walk(m.addedNodes[j]);
        }
      } catch (e) {}
      busy = false;
    });
    mo.observe(document.body, {childList:true, subtree:true, characterData:true, attributes:true, attributeFilter:ATTRS.concat(['value'])});
  }

  function setLang(l){
    lang = l === 'bn' ? 'bn' : 'en'; window.__sftLang = lang;
    try { localStorage.setItem(KEY, lang); } catch (e) {}
    paintToggle(); title(); apply(document.body);
    document.dispatchEvent(new CustomEvent('sft:lang-change', {detail:{lang:lang}}));
  }
  window.SFT_setLang = setLang;
  window.SFT_i18n = apply;

  document.addEventListener('click', function(e){
    var b = e.target.closest && e.target.closest('.sft-lang-btn'); if (!b) return;
    e.preventDefault(); setLang(lang === 'en' ? 'bn' : 'en');
  });
  document.addEventListener('sft:page-ready', function(){ window.__sftTitleO = undefined; paintToggle(); title(); apply(document.body); });
  window.addEventListener('pageshow', function(){ paintToggle(); apply(document.body); });

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
