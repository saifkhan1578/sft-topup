<?php
require 'config.php';
$page_title = 'Developer — SAIF KHAN';
require 'includes/header.php';
$wa_link = 'https://wa.me/8801909816273?text=' . rawurlencode('আসসালামু আলাইকুম ভাই, আমি একটা ওয়েবসাইট বানাতে চাই। বিস্তারিত জানতে চাই।');
$tg_user = 'saif273';
$tg_link = 'https://t.me/' . $tg_user;
?>
<style>
.cs-prog{position:fixed;top:0;left:0;height:3px;width:0;z-index:9999;background:linear-gradient(90deg,#34d399,#22d3ee,#a78bfa,#f472b6);box-shadow:0 0 12px #22d3ee}
.cs-back{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;color:#0f766e;text-decoration:none;margin:6px 0 10px}
html[data-theme="dark"] .cs-back{color:#6ee7b7}
.cs{position:relative;overflow:hidden;border-radius:30px;padding:22px 14px 120px;color:#e2e8f0;margin-bottom:90px;
 background:radial-gradient(500px 380px at 10% 0%,rgba(16,185,129,.28),transparent 70%),radial-gradient(480px 420px at 100% 30%,rgba(99,102,241,.3),transparent 70%),radial-gradient(500px 400px at 0% 75%,rgba(236,72,153,.2),transparent 70%),#05060f;
 box-shadow:0 30px 70px -30px rgba(34,211,238,.5)}
.cs-bg{position:sticky;top:0;display:block;width:100%;height:100vh;margin-bottom:-100vh;pointer-events:none}
.cs>*:not(canvas){position:relative;z-index:1}
.cs-mq div,.cs-cube,.cs-orb{will-change:transform}
.cs-b,.cs-faq details{contain:layout paint}
.cs-rev{opacity:0;transform:translateY(30px);transition:opacity .8s,transform .8s}
.cs-rev.in{opacity:1;transform:none}
/* HERO */
.cs-hero{text-align:center;padding-top:6px}
.cs-tag{display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:99px;font-size:11.5px;font-weight:700;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.18);}
.cs-tag i{width:8px;height:8px;border-radius:50%;background:#22c55e;animation:csPing 1.6s infinite}
@keyframes csPing{50%{opacity:.35;transform:scale(1.5)}}
.cs-stage{height:210px;margin:14px auto 0;display:flex;align-items:center;justify-content:center;perspective:700px;touch-action:pan-y;cursor:grab;position:relative}
.cs-stage::after{content:'';position:absolute;bottom:6px;width:150px;height:26px;border-radius:50%;background:radial-gradient(rgba(34,211,238,.55),transparent 70%);filter:blur(4px)}
.cs-cube{position:relative;width:116px;height:116px;transform-style:preserve-3d}
.cs-f{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:44px;border-radius:18px;background:rgba(8,15,35,.8);border:1.5px solid var(--c);color:var(--c);box-shadow:0 0 26px var(--c),inset 0 0 26px rgba(255,255,255,.07);backface-visibility:visible}
.cs-hint{font-size:10.5px;opacity:.6;margin-top:4px}
.cs-name{position:relative;display:inline-block;font-family:'Sora',sans-serif;font-weight:800;font-size:36px;letter-spacing:.08em;margin:10px 0 0;color:#fff;text-shadow:0 0 22px rgba(34,211,238,.7)}
.cs-name::before,.cs-name::after{content:attr(data-t);position:absolute;left:0;top:0;width:100%;overflow:hidden}
.cs-name::before{color:#f472b6;text-shadow:none;animation:csGl 3.2s infinite steps(1);transform:translate(-2px,0)}
.cs-name::after{color:#22d3ee;text-shadow:none;animation:csGl 2.6s infinite steps(1) reverse;transform:translate(2px,0)}
@keyframes csGl{0%,88%,100%{clip-path:inset(0 0 100% 0)}90%{clip-path:inset(10% 0 60% 0)}93%{clip-path:inset(55% 0 20% 0)}96%{clip-path:inset(30% 0 45% 0)}}
.cs-role{margin-top:6px;font-size:12px;font-weight:700;letter-spacing:.2em;color:#94a3b8}
.cs-typed{margin-top:14px;font-size:15px;font-weight:700;min-height:24px;color:#6ee7b7}
.cs-typed .cur{display:inline-block;width:2px;height:1em;background:#6ee7b7;margin-left:2px;vertical-align:-2px;animation:csBl .8s steps(1) infinite}
@keyframes csBl{50%{opacity:0}}
.cs-cta{position:relative;display:inline-flex;align-items:center;gap:9px;margin-top:20px;padding:14px 28px;border-radius:99px;font-weight:800;font-size:14.5px;color:#04201c!important;text-decoration:none!important;background:linear-gradient(90deg,#34d399,#22d3ee,#a78bfa);background-size:200% 100%;animation:csSh 4s linear infinite,csBeat 2s ease-in-out infinite;box-shadow:0 0 34px rgba(34,211,238,.6)}
@keyframes csSh{to{background-position:200% 0}}@keyframes csBeat{50%{transform:scale(1.07)}}
/* HEADINGS */
.cs-h{font-family:'Sora',sans-serif;font-weight:800;font-size:20px;margin:34px 0 4px;text-align:center;color:#fff}
.cs-h span{background:linear-gradient(90deg,#34d399,#22d3ee,#f472b6);-webkit-background-clip:text;background-clip:text;color:transparent}
.cs-s{font-size:12.5px;color:#94a3b8;text-align:center;margin:0 0 16px;line-height:1.7}
/* MARQUEE */
.cs-mq{margin:22px -14px 0;overflow:hidden;-webkit-mask-image:linear-gradient(90deg,transparent,#000 12%,#000 88%,transparent);mask-image:linear-gradient(90deg,transparent,#000 12%,#000 88%,transparent)}
.cs-mq div{display:flex;gap:10px;width:max-content;animation:csMq 26s linear infinite}
.cs-mq.rv div{animation-direction:reverse;animation-duration:32s;margin-top:10px}
.cs-mq span{padding:8px 16px;border-radius:99px;font-size:12px;font-weight:700;white-space:nowrap;color:#a7f3d0;background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.3)}
.cs-mq.rv span{color:#ddd6fe;background:rgba(139,92,246,.12);border-color:rgba(139,92,246,.35)}
@keyframes csMq{to{transform:translateX(-50%)}}
/* BENTO */
.cs-bento{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}
.cs-b{position:relative;overflow:hidden;border-radius:22px;padding:16px 13px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.12);;transition:transform .3s,border-color .3s}
.cs-b::before{content:'';position:absolute;inset:0;background:radial-gradient(170px circle at var(--mx,50%) var(--my,-50%),rgba(34,211,238,.28),transparent 70%);opacity:0;transition:opacity .3s}
.cs-b:hover{transform:translateY(-4px);border-color:rgba(34,211,238,.6)}.cs-b:hover::before{opacity:1}
.cs-b.big{grid-column:span 2;display:flex;gap:14px;align-items:center;background:linear-gradient(135deg,rgba(16,185,129,.22),rgba(99,102,241,.22))}
.cs-ic{flex:0 0 48px;width:48px;height:48px;border-radius:16px;display:flex;align-items:center;justify-content:center;font-size:20px;color:#fff;margin-bottom:10px;background:linear-gradient(135deg,#10b981,#0891b2);box-shadow:0 0 22px rgba(16,185,129,.55);animation:csBob 3s ease-in-out infinite}
.cs-b.big .cs-ic{margin:0;width:58px;height:58px;flex-basis:58px;font-size:25px}
.cs-b:nth-child(3n) .cs-ic{background:linear-gradient(135deg,#6366f1,#a855f7);box-shadow:0 0 22px rgba(139,92,246,.6)}
.cs-b:nth-child(4n) .cs-ic{background:linear-gradient(135deg,#f59e0b,#ef4444);box-shadow:0 0 22px rgba(245,158,11,.55)}
@keyframes csBob{50%{transform:translateY(-5px) rotate(-5deg)}}
.cs-b h3{font-size:13.5px;font-weight:800;margin:0 0 3px;color:#fff}
.cs-b p{font-size:11.5px;margin:0;color:#94a3b8;line-height:1.6}
/* PROOF */
.cs-proof{position:relative;margin-top:30px;border-radius:26px;padding:20px 16px;overflow:hidden;background:rgba(255,255,255,.04);border:1px solid transparent;}
.cs-proof::before{content:'';position:absolute;left:50%;top:50%;width:700px;height:700px;margin:-350px;z-index:-1;background:conic-gradient(#34d399,#22d3ee,#a78bfa,#f472b6,#34d399);animation:csSp 6s linear infinite;will-change:transform}

.cs-proof::after{content:'';position:absolute;inset:1.5px;z-index:-1;border-radius:25px;background:#0a0d1f}
.cs-proof b{display:inline-flex;align-items:center;gap:7px;font-size:11px;letter-spacing:.12em;color:#86efac}
.cs-proof b i{width:8px;height:8px;border-radius:50%;background:#22c55e;animation:csPing 1.5s infinite}
.cs-proof h2{font-family:'Sora',sans-serif;font-size:17px;font-weight:800;margin:8px 0 6px;color:#fff}
.cs-proof p{font-size:12.5px;line-height:1.8;margin:0;color:#cbd5e1}
/* TIMELINE */
.cs-tl{position:relative;margin:0 auto;max-width:340px;padding-left:46px}
.cs-tl::before,.cs-tl::after{content:'';position:absolute;left:17px;top:6px;width:3px;border-radius:3px}
.cs-tl::before{bottom:6px;background:rgba(255,255,255,.12)}
.cs-tl::after{height:calc((100% - 12px)*var(--p,0));background:linear-gradient(#34d399,#22d3ee,#a78bfa,#f472b6);box-shadow:0 0 14px #22d3ee}
.cs-st{position:relative;padding:4px 0 22px}
.cs-st b{position:absolute;left:-46px;top:0;width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:14px;color:#94a3b8;background:#0b1024;border:2px solid rgba(255,255,255,.2);transition:.5s}
.cs-st.on b{color:#fff;border-color:#22d3ee;background:linear-gradient(135deg,#10b981,#6366f1);box-shadow:0 0 22px #22d3ee}
.cs-st h4{margin:0 0 2px;font-size:14px;font-weight:800;color:#fff}.cs-st p{margin:0;font-size:12px;color:#94a3b8}
/* WHY */
.cs-why{display:grid;gap:10px}
.cs-why div{display:flex;gap:12px;align-items:center;padding:12px 14px;border-radius:18px;font-size:13px;color:#e2e8f0;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1)}
.cs-why i{flex:0 0 32px;height:32px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:13px;color:#fff;background:linear-gradient(135deg,#10b981,#0891b2)}
/* FAQ */
.cs-faq details{border-radius:18px;margin-bottom:10px;padding:0 14px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.12);transition:.3s}
.cs-faq details[open]{border-color:#22d3ee;box-shadow:0 0 24px -8px rgba(34,211,238,.6)}
.cs-faq summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:10px;padding:14px 0;font-size:13.5px;font-weight:800;color:#fff}
.cs-faq summary::-webkit-details-marker{display:none}
.cs-faq summary::after{content:'+';margin-left:auto;flex:0 0 26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:17px;background:linear-gradient(135deg,#10b981,#6366f1);transition:transform .3s}
.cs-faq details[open] summary::after{transform:rotate(135deg)}
.cs-faq p{margin:0;padding:0 0 14px;font-size:12.5px;line-height:1.75;color:#94a3b8;animation:csOp .4s}
@keyframes csOp{from{opacity:0;transform:translateY(-8px)}}
/* PORTAL CONTACT */
.cs-portal{position:relative;text-align:center;margin-top:34px;padding:34px 14px 24px;border-radius:30px;overflow:hidden;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.14)}
.cs-rg{position:absolute;left:50%;top:70px;width:90px;height:90px;margin:-45px;border-radius:50%;border:2px solid #22d3ee;animation:csRg 3.6s ease-out infinite;opacity:0}
.cs-rg:nth-child(2){animation-delay:1.2s;border-color:#a78bfa}.cs-rg:nth-child(3){animation-delay:2.4s;border-color:#f472b6}
@keyframes csRg{0%{transform:scale(.4);opacity:.9}100%{transform:scale(4.5);opacity:0}}
.cs-orb{position:relative;width:76px;height:76px;margin:0 auto 14px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:30px;color:#fff;background:conic-gradient(#34d399,#22d3ee,#a78bfa,#f472b6,#34d399);animation:csSp 5s linear infinite;box-shadow:0 0 40px rgba(34,211,238,.7)}
.cs-orb::before{content:'';position:absolute;inset:4px;border-radius:50%;background:#070b1c}
.cs-orb i{position:relative;animation:csSp 5s linear infinite reverse}
@keyframes csSp{to{transform:rotate(360deg)}}
.cs-portal h2{position:relative;font-family:'Sora',sans-serif;font-weight:800;font-size:21px;margin:0 0 4px;color:#fff}
.cs-portal p{position:relative;font-size:12.5px;color:#94a3b8;margin:0 0 16px}
.cs-btn{position:relative;overflow:hidden;display:flex;align-items:center;gap:14px;padding:14px 16px;margin-top:11px;border-radius:22px;text-align:left;text-decoration:none!important;color:#fff!important;background:linear-gradient(135deg,var(--c),#0b1024 220%);box-shadow:0 12px 30px -10px var(--c);transition:transform .2s}
.cs-btn:hover{transform:translateY(-3px) scale(1.01)}.cs-btn:active{transform:scale(.97)}
.cs-btn .bi{position:relative;flex:0 0 50px;height:50px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:27px;background:rgba(255,255,255,.22)}
.cs-btn .bi::after,.cs-dock a::after{content:'';position:absolute;inset:0;border-radius:50%;border:2px solid rgba(255,255,255,.6);animation:csRing 2s infinite}
@keyframes csRing{0%{transform:scale(1);opacity:.8}100%{transform:scale(1.55);opacity:0}}
.cs-btn small{display:block;font-size:11px;opacity:.9;font-weight:600}.cs-btn strong{font-size:16px;font-weight:800}
.cs-btn .ar{margin-left:auto;animation:csNg 1.3s ease-in-out infinite}@keyframes csNg{50%{transform:translateX(6px)}}
.cs-btn::after{content:'';position:absolute;top:0;left:-100%;width:45%;height:100%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.4),transparent);transform:skewX(-20deg);animation:csShn 3.4s ease-in-out infinite}
@keyframes csShn{55%,100%{left:170%}}
/* DOCK */
.cs-dock{position:fixed;right:14px;bottom:104px;z-index:60;display:flex;flex-direction:column;gap:10px;opacity:0;transform:translateY(20px) scale(.8);transition:.5s}
.cs-dock.show{opacity:1;transform:none}
.cs-dock a{width:54px;height:54px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:27px;color:#fff!important;text-decoration:none!important;background:var(--c);box-shadow:0 12px 24px -8px rgba(0,0,0,.5)}
.cs-dock a{position:relative}.cs-dock a:nth-child(2)::after{animation-delay:-1s}
@media (prefers-reduced-motion:reduce){.cs *,.cs *::before,.cs *::after,.cs-dock a{animation:none!important}.cs-rev{opacity:1;transform:none;transition:none}}
</style>

<div class="cs-prog" id="csProg"></div>
<div class="cs-dock" id="csDock">
  <a style="--c:#25d366" href="<?= e($wa_link) ?>" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
  <a style="--c:#2aabee" href="<?= e($tg_link) ?>" target="_blank" rel="noopener noreferrer" aria-label="Telegram"><i class="fab fa-telegram-plane"></i></a>
</div>
<a href="index.php" class="cs-back"><i class="fas fa-arrow-left"></i> Back</a>

<section class="cs">
<canvas class="cs-bg" id="csBg"></canvas>

<div class="cs-hero cs-rev">
  <span class="cs-tag"><i></i> নতুন প্রজেক্টের জন্য অ্যাভেইলেবল</span>
  <div class="cs-stage" id="csStage"><div class="cs-cube" id="csCube">
    <div class="cs-f" style="--c:#fb923c;transform:translateZ(58px)"><i class="fab fa-html5"></i></div>
    <div class="cs-f" style="--c:#38bdf8;transform:rotateY(90deg) translateZ(58px)"><i class="fab fa-css3-alt"></i></div>
    <div class="cs-f" style="--c:#facc15;transform:rotateY(180deg) translateZ(58px)"><i class="fab fa-js"></i></div>
    <div class="cs-f" style="--c:#a78bfa;transform:rotateY(-90deg) translateZ(58px)"><i class="fab fa-php"></i></div>
    <div class="cs-f" style="--c:#34d399;transform:rotateX(90deg) translateZ(58px)"><i class="fas fa-mobile-screen"></i></div>
    <div class="cs-f" style="--c:#f472b6;transform:rotateX(-90deg) translateZ(58px)"><i class="fas fa-bolt"></i></div>
  </div></div>
  <div class="cs-hint">👆 কিউবটা ঘুরিয়ে দেখুন</div>
  <h1 class="cs-name" data-t="SAIF KHAN">SAIF KHAN</h1>
  <div class="cs-role">WEB DEVELOPER • DESIGNER</div>
  <div class="cs-typed"><span id="csTyped"></span><span class="cur"></span></div>
  <a href="#csContact" class="cs-cta"><i class="fas fa-rocket"></i> ওয়েবসাইট বানাতে মেসেজ দিন</a>
</div>

<div class="cs-mq cs-rev"><div>
<?php $a=['🎮 টপ-আপ সাইট','🛒 ই-কমার্স','💼 পোর্টফোলিও','🚀 ল্যান্ডিং পেজ','🛡️ অ্যাডমিন প্যানেল','📱 মোবাইল-ফ্রেন্ডলি','⚡ ফাস্ট লোডিং','🎨 সুন্দর ডিজাইন']; foreach (array_merge($a,$a) as $t) echo "<span>$t</span>"; ?>
</div><div style="display:none"></div></div>
<div class="cs-mq rv cs-rev"><div>
<?php $b=['HTML5','CSS3','JavaScript','PHP','MySQL','Responsive','PWA','Animation','Security','SEO']; foreach (array_merge($b,$b) as $t) echo "<span>$t</span>"; ?>
</div></div>

<h2 class="cs-h cs-rev">আমি যা বানিয়ে দিই <span>✦</span></h2>
<p class="cs-s cs-rev">আপনার আইডিয়া অনুযায়ী সুন্দর, দ্রুত আর মোবাইল-ফ্রেন্ডলি</p>
<div class="cs-bento cs-rev">
  <div class="cs-b big"><div class="cs-ic"><i class="fas fa-gamepad"></i></div><div><h3>টপ-আপ ওয়েবসাইট</h3><p>গেম টপ-আপ ও ডায়মন্ড সেলিং সাইট, অটো অর্ডার সিস্টেম সহ</p></div></div>
  <div class="cs-b"><div class="cs-ic"><i class="fas fa-cart-shopping"></i></div><h3>ই-কমার্স</h3><p>অনলাইন শপ, পেমেন্ট ও অর্ডার ম্যানেজমেন্ট</p></div>
  <div class="cs-b"><div class="cs-ic"><i class="fas fa-briefcase"></i></div><h3>পোর্টফোলিও</h3><p>নিজের বা ব্যবসার প্রফেশনাল সাইট</p></div>
  <div class="cs-b"><div class="cs-ic"><i class="fas fa-rocket"></i></div><h3>ল্যান্ডিং পেজ</h3><p>প্রমোশনের আকর্ষণীয় পেজ</p></div>
  <div class="cs-b"><div class="cs-ic"><i class="fas fa-user-shield"></i></div><h3>অ্যাডমিন প্যানেল</h3><p>সব কন্ট্রোল করার ড্যাশবোর্ড</p></div>
  <div class="cs-b big"><div class="cs-ic"><i class="fas fa-screwdriver-wrench"></i></div><div><h3>সংশোধন ও সাপোর্ট</h3><p>পুরোনো সাইটের সমস্যা ঠিক করা ও নতুন ফিচার যোগ</p></div></div>
</div>

<div class="cs-proof cs-rev">
  <b><i></i> LIVE PROOF</b>
  <h2>এই সাইটটাই আমার কাজের প্রমাণ ✨</h2>
  <p>যে ওয়েবসাইটে আপনি এখন আছেন, এর ডিজাইন ও সিস্টেম আমি নিজে ডেভলপ করেছি। আপনারটাও এভাবেই সুন্দর, দ্রুত আর নিরাপদ করে বানিয়ে দেব।</p>
</div>

<h2 class="cs-h cs-rev">কেন আমার কাছে? <span>✦</span></h2>
<div class="cs-why cs-rev">
  <div><i class="fas fa-palette"></i>সুন্দর ও আধুনিক ডিজাইন, এনিমেশন সহ</div>
  <div><i class="fas fa-mobile-screen"></i>সব স্ক্রিনে রেসপন্সিভ, মোবাইলে দারুণ চলে</div>
  <div><i class="fas fa-bolt"></i>দ্রুত লোড হয়, নিরাপত্তায় বিশেষ নজর</div>
  <div><i class="fas fa-wand-magic-sparkles"></i>আপনার আইডিয়া অনুযায়ী কাস্টম ডিজাইন</div>
  <div><i class="fas fa-headset"></i>কাজ শেষে সাপোর্ট ও আপডেট</div>
</div>

<h2 class="cs-h cs-rev">কাজ শুরুর যাত্রা <span>✦</span></h2>
<p class="cs-s cs-rev">স্ক্রল করুন, লাইন জ্বলে উঠবে</p>
<div class="cs-tl cs-rev" id="csTl">
  <div class="cs-st"><b>1</b><h4>মেসেজ দিন</h4><p>WhatsApp বা Telegram এ আইডিয়া জানান</p></div>
  <div class="cs-st"><b>2</b><h4>আইডিয়া ও বাজেট ঠিক</h4><p>কী লাগবে আর কত সময় লাগবে ঠিক হয়</p></div>
  <div class="cs-st"><b>3</b><h4>ডিজাইন ও ডেভেলপ</h4><p>আপনার সাইট তৈরি হতে থাকে</p></div>
  <div class="cs-st"><b>4</b><h4>লাইভ ও ডেলিভারি 🎉</h4><p>সাইট চালু, সাথে সাপোর্ট</p></div>
</div>

<h2 class="cs-h cs-rev">সাধারণ প্রশ্ন <span>✦</span></h2>
<div class="cs-faq cs-rev">
  <details><summary>খরচ কত হবে?</summary><p>সাইটের ধরন ও ফিচারের ওপর নির্ভর করে। মেসেজ দিয়ে আইডিয়া জানান, বাজেট অনুযায়ী পরিষ্কার জানিয়ে দেব।</p></details>
  <details><summary>কতদিনে সাইট পাব?</summary><p>কাজের আকারের ওপর নির্ভর করে। শুরুতেই আনুমানিক সময় জানিয়ে দেওয়া হয়।</p></details>
  <details><summary>মোবাইলে ঠিকমতো চলবে?</summary><p>হ্যাঁ, মোবাইল, ট্যাব ও পিসি সব স্ক্রিনের জন্য রেসপন্সিভ করে বানানো হয়।</p></details>
  <details><summary>পুরোনো সাইট আপডেট করে দেন?</summary><p>হ্যাঁ, সমস্যা ঠিক করা, নতুন ফিচার বা নতুন ডিজাইন, সবই।</p></details>
</div>

<div class="cs-portal cs-rev" id="csContact">
  <span class="cs-rg"></span><span class="cs-rg"></span><span class="cs-rg"></span>
  <div class="cs-orb"><i class="fas fa-comments"></i></div>
  <h2>ওয়েবসাইট বানাতে মেসেজ দিন</h2>
  <p>যেকোনো একটাতে চাপ দিলেই সরাসরি চ্যাট খুলবে</p>
  <a class="cs-btn" style="--c:#16a34a" href="<?= e($wa_link) ?>" target="_blank" rel="noopener noreferrer">
    <span class="bi"><i class="fab fa-whatsapp"></i></span><span><small>WhatsApp</small><strong>+880 1909-816273</strong></span><i class="fas fa-arrow-right ar"></i></a>
  <a class="cs-btn" style="--c:#0284c7" href="<?= e($tg_link) ?>" target="_blank" rel="noopener noreferrer">
    <span class="bi"><i class="fab fa-telegram-plane"></i></span><span><small>Telegram</small><strong>@<?= e($tg_user) ?></strong></span><i class="fas fa-arrow-right ar"></i></a>
</div>
</section>

<script>
(function(){
  var rm=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
  // typing
  var L=['আপনার স্বপ্নের ওয়েবসাইট বানাই','সুন্দর ডিজাইন • দ্রুত • নিরাপদ','ওয়েবসাইট বানাতে মেসেজ দিন!'],el=document.getElementById('csTyped');
  if(rm){el.textContent=L[0]}else{var li=0,ci=0,d=false;(function t(){var f=Array.from(L[li]);el.textContent=f.slice(0,ci).join('');var w=d?35:75;
    if(!d&&ci===f.length){d=true;w=1600}else if(d&&ci===0){d=false;li=(li+1)%L.length;w=400}else{ci+=d?-1:1}setTimeout(t,w)})()}
  // reveal
  var n=document.querySelectorAll('.cs-rev');
  if('IntersectionObserver' in window){var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}})},{threshold:.08});n.forEach(function(x){io.observe(x)})}else n.forEach(function(x){x.classList.add('in')});
  // starfield
  var cv=document.getElementById('csBg'),sec=cv.parentNode;
  if(!rm){var c=cv.getContext('2d'),W,H,S=[],sh=null,dp=1,vis=true;
    function rs(){W=cv.clientWidth;H=cv.clientHeight;cv.width=W*dp;cv.height=H*dp;c.setTransform(dp,0,0,dp,0,0);S=[];for(var i=0;i<Math.min(90,W*H/6000);i++)S.push({x:Math.random()*W,y:Math.random()*H,r:Math.random()*1.4+.3,p:Math.random()*6,v:.01+Math.random()*.03})}
    rs();addEventListener('resize',rs);
    new IntersectionObserver(function(e){vis=e[0].isIntersecting}).observe(sec);
    (function f(){if(!vis||document.hidden){requestAnimationFrame(f);return}c.clearRect(0,0,W,H);for(var i=0;i<S.length;i++){var s=S[i];s.p+=s.v;c.globalAlpha=.35+.65*Math.abs(Math.sin(s.p));c.fillStyle=i%7?'#fff':'#67e8f9';c.beginPath();c.arc(s.x,s.y,s.r,0,6.3);c.fill()}
      if(!sh&&Math.random()<.008)sh={x:Math.random()*W,y:Math.random()*H*.5,l:0};
      if(sh){sh.x+=7;sh.y+=4;sh.l++;c.globalAlpha=1;var g=c.createLinearGradient(sh.x-60,sh.y-34,sh.x,sh.y);g.addColorStop(0,'transparent');g.addColorStop(1,'#fff');c.strokeStyle=g;c.lineWidth=1.6;c.beginPath();c.moveTo(sh.x-60,sh.y-34);c.lineTo(sh.x,sh.y);c.stroke();if(sh.l>45)sh=null}
      requestAnimationFrame(f)})()}
  // 3D cube
  var cube=document.getElementById('csCube'),st=document.getElementById('csStage'),rx=-22,ry=30,vy=.5,dr=false,lx=0,ly=0;
  st.addEventListener('pointerdown',function(e){dr=true;lx=e.clientX;ly=e.clientY;st.style.cursor='grabbing'});
  addEventListener('pointerup',function(){dr=false;st.style.cursor='grab'});addEventListener('pointercancel',function(){dr=false});
  addEventListener('pointermove',function(e){if(!dr)return;ry+=(e.clientX-lx)*.8;rx-=(e.clientY-ly)*.8;vy=(e.clientX-lx)*.1||vy;lx=e.clientX;ly=e.clientY});
  var cvis=true;new IntersectionObserver(function(e){cvis=e[0].isIntersecting}).observe(st);
  (function a(){if(cvis&&!document.hidden){if(!dr&&!rm){ry+=vy;vy+=(.5-vy)*.02}cube.style.transform='rotateX('+rx+'deg) rotateY('+ry+'deg)'}requestAnimationFrame(a)})();
  // card spotlight
  document.querySelectorAll('.cs-b').forEach(function(b){b.addEventListener('pointermove',function(e){var r=b.getBoundingClientRect();b.style.setProperty('--mx',(e.clientX-r.left)+'px');b.style.setProperty('--my',(e.clientY-r.top)+'px')})});
  // burst
  function burst(x,y){var em=['✨','💚','⚡','⭐','💙'];for(var i=0;i<14;i++){var s=document.createElement('span');s.textContent=em[i%5];s.style.cssText='position:fixed;left:'+x+'px;top:'+y+'px;font-size:16px;pointer-events:none;z-index:99999';document.body.appendChild(s);
    var a=Math.PI*2*i/14,d=50+Math.random()*60;s.animate([{transform:'translate(-50%,-50%) scale(.4)',opacity:1},{transform:'translate(calc(-50% + '+Math.cos(a)*d+'px),calc(-50% + '+Math.sin(a)*d+'px)) scale(1.3)',opacity:0}],{duration:800,easing:'ease-out'}).onfinish=function(){this.effect.target.remove()}}}
  document.querySelectorAll('.cs-btn,.cs-cta,.cs-dock a').forEach(function(b){b.addEventListener('click',function(e){burst(e.clientX,e.clientY)})});
  // scroll: progress, dock, timeline
  var pg=document.getElementById('csProg'),dk=document.getElementById('csDock'),tl=document.getElementById('csTl'),sts=tl.querySelectorAll('.cs-st');
  function sc(){var h=document.documentElement,t=h.scrollTop||document.body.scrollTop,m=h.scrollHeight-h.clientHeight;pg.style.width=(m>0?t/m*100:0)+'%';dk.classList.toggle('show',t>260);
    var r=tl.getBoundingClientRect(),p=Math.max(0,Math.min(1,(innerHeight*.7-r.top)/r.height));tl.style.setProperty('--p',p);
    sts.forEach(function(s,i){s.classList.toggle('on',p>=i/sts.length+.02)})}
  var tk=false;addEventListener('scroll',function(){if(tk)return;tk=true;requestAnimationFrame(function(){tk=false;sc()})},{passive:true});sc();
})();
</script>
<?php $hide_site_credit = true; require 'includes/footer.php'; ?>
