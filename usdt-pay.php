<?php
require 'config.php';

$ref = trim((string)($_GET['ref'] ?? ''));
$is_admin = !empty($_SESSION['admin_id']);
$friend_code = strtolower(trim((string)($_GET['c'] ?? '')));   // friend paying for someone else's order (no login needed)
if (!$is_admin && $friend_code === '') require_login();

usdt_payreq_schema_ready();
$stmt = db()->prepare("SELECT * FROM deposits WHERE reference=? AND pay_method=? LIMIT 1");
$stmt->execute([$ref, USDT_METHOD]);
$dep = $stmt->fetch();
$is_friend = $dep && $friend_code !== '' && (int)($dep['target_order_id'] ?? 0) > 0 && hash_equals(strtolower((string)($dep['pay_request_code'] ?? '')), $friend_code);
if (!$dep || (!$is_admin && !$is_friend && (int)$dep['user_id'] !== (int)($_SESSION['user_id'] ?? 0))) {
    flash_set('error', 'Payment not found.');
    redirect($friend_code !== '' ? 'index.php' : 'add-money.php');
}
$back_url  = $is_friend ? rtrim(SITE_URL, '/') . '/pay/' . rawurlencode($friend_code) : 'add-money.php';
$done_url  = $is_friend ? rtrim(SITE_URL, '/') . '/pay-done.php?c=' . urlencode($friend_code) : 'add-money.php';

$cfg     = usdt_chain_cfg((string)($dep['usdt_chain'] ?? '') ?: 'bsc');
$net     = (string)$cfg['label'];          // e.g. "BNB Smart Chain (BEP20)"
$net_short = (string)$cfg['name'];         // e.g. "BNB Smart Chain"
$exact   = number_format((float)$dep['usdt_exact'], 3, '.', '');
$address = (string)$dep['usdt_address'];
$contract = (string)$cfg['contract'];
$expires = (int)$dep['usdt_expires_ts'];
$status  = (string)$dep['status'];
$credit_bdt = (float)($dep['amount_bdt'] ?? 0);
$is_test = !empty($dep['is_test']);
$tx_url  = (string)$cfg['tx_url'];
$created = (int)($dep['usdt_created_ts'] ?? 0);
$win_len = ($created > 0 && $expires > $created) ? ($expires - $created) : USDT_PAY_WINDOW;
$server_now = time();
$conf_need = (int)$cfg['confirmations'];

require 'includes/header.php';
?>
<style>
  #ux{--ink:#061a1a;--deep:#0b3b3a;--tether:#26a17b;--mint:#7ee0bd;--amber:#f5b73b;--rose:#ff6b7a;--sky:#5cc8ff;
      --ring:var(--mint);--card:#fff;--card-b:rgba(6,26,26,.09);--tx:#0f1f1e;--tx2:#4a5f5d;--tx3:#7d908e;--soft:#f1f6f5;--accent:#0b7a5c;
      max-width:480px;margin:0 auto;font-family:'Plus Jakarta Sans','Hind Siliguri',sans-serif}
  html[data-theme="dark"] #ux{--card:#0f1f1e;--card-b:rgba(126,224,189,.14);--tx:#e8f4f1;--tx2:#a7bfba;--tx3:#7d9792;--soft:#0a1716;--accent:#7ee0bd}
  /* Icons (<i class="fas ...">) must keep the Font Awesome font, otherwise they show as empty boxes */
  #ux *:not(i){font-family:inherit}
  #ux i.fas,#ux i.far,#ux i.fa-solid{font-family:'Font Awesome 6 Free'!important;font-weight:900;font-style:normal}
  #ux i.far{font-weight:400}
  #ux .bn,#ux .en{display:inline}
  #ux:not(.lang-en) .en{display:none}
  #ux.lang-en .bn{display:none}
  #ux .num{font-family:'Sora',sans-serif;font-variant-numeric:tabular-nums}

  .ux-top{display:flex;align-items:center;gap:10px;margin-bottom:12px}
  .ux-iconbtn{width:42px;height:42px;border-radius:14px;display:grid;place-items:center;background:var(--card);border:1px solid var(--card-b);color:var(--tx);text-decoration:none;flex:none}
  .ux-iconbtn:active{transform:scale(.94)}
  .ux-ttl{flex:1;min-width:0}
  .ux-ttl b{display:block;font-size:16px;font-weight:800;color:var(--tx);line-height:1.2}
  .ux-ttl span{font-size:11.5px;color:var(--tx3);font-weight:600}
  .ux-lang{display:flex;background:var(--card);border:1px solid var(--card-b);border-radius:999px;padding:3px;flex:none}
  .ux-lang button{border:0;background:none;color:var(--tx2);font-weight:800;font-size:11.5px;padding:6px 11px;border-radius:999px;cursor:pointer}
  .ux-lang button.on{background:var(--tether);color:#fff}

  .ux-ticket{filter:drop-shadow(0 22px 28px rgba(6,26,26,.28))}
  .ux-hero{position:relative;overflow:hidden;color:#fff;padding:22px 20px 30px;border-radius:26px 26px 0 0;
      background:radial-gradient(120% 90% at 100% -10%,rgba(38,161,123,.45),transparent 55%),linear-gradient(160deg,#07282a 0%,#061a1a 70%);
      -webkit-mask:radial-gradient(circle 13px at 0 100%,#0000 12.5px,#000 13px) left/51% 100% no-repeat,radial-gradient(circle 13px at 100% 100%,#0000 12.5px,#000 13px) right/51% 100% no-repeat;
      mask:radial-gradient(circle 13px at 0 100%,#0000 12.5px,#000 13px) left/51% 100% no-repeat,radial-gradient(circle 13px at 100% 100%,#0000 12.5px,#000 13px) right/51% 100% no-repeat}
  .ux-hero:before{content:"";position:absolute;inset:0;background-image:radial-gradient(rgba(126,224,189,.13) 1px,transparent 1.3px);background-size:16px 16px;-webkit-mask-image:linear-gradient(180deg,#000,transparent 75%);mask-image:linear-gradient(180deg,#000,transparent 75%);pointer-events:none}
  .ux-hero>*{position:relative}
  .ux-test{display:inline-block;margin-bottom:10px;background:#c4b5fd;color:#2e1065;font-weight:900;font-size:10.5px;border-radius:999px;padding:3px 10px}

  .ux-clockrow{display:flex;align-items:center;gap:16px}
  .ux-ringwrap{position:relative;width:118px;height:118px;flex:none}
  .ux-ring{width:118px;height:118px;transform:rotate(-90deg)}
  .ux-ring circle{fill:none;stroke-width:7}
  .ux-ring .trk{stroke:rgba(255,255,255,.12)}
  .ux-ring .bar{stroke:var(--ring);stroke-linecap:round;transition:stroke-dashoffset .9s linear,stroke .4s}
  .ux-clock{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center}
  .ux-clock b{font-family:'Sora',sans-serif;font-weight:800;font-size:25px;letter-spacing:-.02em;font-variant-numeric:tabular-nums;line-height:1}
  .ux-clock b.sm{font-size:19px}
  .ux-clock i{font-style:normal;font-size:10.5px;color:rgba(255,255,255,.62);margin-top:4px;font-weight:600}
  .ux-chip{display:inline-flex;align-items:center;gap:7px;font-size:12px;font-weight:800;border-radius:999px;padding:6px 12px;background:rgba(255,255,255,.1);color:#fff}
  .ux-chip .d{width:8px;height:8px;border-radius:50%;background:var(--ring);animation:uxp 1.5s ease-in-out infinite}
  @keyframes uxp{50%{transform:scale(1.7);opacity:.35}}
  .ux-clockrow p.sub{font-size:12px;line-height:1.55;color:rgba(255,255,255,.7);margin-top:9px}

  .ux-amtlabel{margin-top:22px;font-size:12.5px;font-weight:700;color:rgba(255,255,255,.7)}
  .ux-amtrow{display:flex;align-items:flex-end;justify-content:space-between;gap:10px;margin-top:4px}
  .ux-amt{font-family:'Sora',sans-serif;font-weight:800;font-size:44px;line-height:1;letter-spacing:-.04em;font-variant-numeric:tabular-nums}
  .ux-amt .dec{color:var(--mint)}
  .ux-amt small{font-size:15px;letter-spacing:0;font-weight:700;color:rgba(255,255,255,.75);margin-left:6px}
  .ux-copy{border:0;cursor:pointer;font-weight:800;font-size:12px;border-radius:12px;padding:9px 13px;background:var(--tether);color:#fff;flex:none;transition:transform .15s,background .2s}
  .ux-copy:active{transform:scale(.94)}
  .ux-copy.ok{background:#fff;color:#0b7a5c}
  .ux-amtnote{font-size:11.5px;line-height:1.55;color:rgba(255,255,255,.62);margin-top:10px}

  .ux-body{background:var(--card);border:1px solid var(--card-b);border-top:0;border-radius:0 0 26px 26px;padding:24px 18px 18px;
      -webkit-mask:radial-gradient(circle 13px at 0 0,#0000 12.5px,#000 13px) left/51% 100% no-repeat,radial-gradient(circle 13px at 100% 0,#0000 12.5px,#000 13px) right/51% 100% no-repeat;
      mask:radial-gradient(circle 13px at 0 0,#0000 12.5px,#000 13px) left/51% 100% no-repeat,radial-gradient(circle 13px at 100% 0,#0000 12.5px,#000 13px) right/51% 100% no-repeat}
  .ux-body:before{content:"";display:block;border-top:2px dashed var(--card-b);margin:-13px 6px 16px}

  .ux-net{display:flex;align-items:center;gap:12px;background:linear-gradient(135deg,#fff3cf,#ffe49a);border:1.5px solid #f5b73b;border-radius:18px;padding:12px 14px;color:#5a3a00}
  html[data-theme="dark"] .ux-net{background:linear-gradient(135deg,#3a2a05,#2c2005);border-color:#8a6410;color:#ffe49a}
  .ux-net .ic{width:38px;height:38px;border-radius:12px;display:grid;place-items:center;background:#f5b73b;color:#3a2600;font-size:16px;flex:none}
  .ux-net small{display:block;font-size:11.5px;font-weight:700;opacity:.8}
  .ux-net b{font-size:16.5px;font-weight:900;line-height:1.2;display:block}

  .ux-lbl{font-size:12.5px;font-weight:800;color:var(--tx2);margin:16px 0 7px}
  .ux-addr{display:flex;align-items:center;gap:10px;background:var(--soft);border:1.5px dashed var(--card-b);border-radius:16px;padding:11px 12px}
  .ux-addr code{flex:1;min-width:0;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px;line-height:1.5;word-break:break-all;color:var(--tx);font-weight:600}
  .ux-addr .ux-copy{background:var(--accent);color:#fff}
  html[data-theme="dark"] .ux-addr .ux-copy{color:#04201b}
  .ux-qrrow{display:flex;gap:14px;align-items:center;margin-top:14px}
  .ux-qr{width:112px;height:112px;flex:none;background:#fff;border-radius:16px;padding:7px;border:1px solid rgba(6,26,26,.1);display:grid;place-items:center}
  .ux-facts{list-style:none;flex:1;min-width:0;display:grid;gap:9px;font-size:12.5px;color:var(--tx2)}
  .ux-facts li{display:flex;gap:9px;align-items:flex-start;line-height:1.4}
  .ux-facts i{color:var(--tether);margin-top:2px;width:14px;text-align:center}
  .ux-facts b{color:var(--tx)}
  .ux-contract{font-size:10.5px;color:var(--tx3);margin-top:12px;word-break:break-all;line-height:1.5}

  .ux-card{background:var(--card);border:1px solid var(--card-b);border-radius:22px;padding:16px;margin-top:14px;box-shadow:0 16px 30px -26px rgba(6,26,26,.55)}
  .ux-track{display:flex;align-items:flex-start}
  .ux-tn{flex:1;text-align:center;position:relative;font-size:11.5px;font-weight:700;color:var(--tx3)}
  .ux-tn:not(:last-child):after{content:"";position:absolute;top:15px;left:calc(50% + 18px);right:calc(-50% + 18px);height:3px;border-radius:3px;background:var(--card-b)}
  .ux-tn.done:not(:last-child):after{background:var(--tether)}
  .ux-tn .dot{width:32px;height:32px;border-radius:50%;margin:0 auto 7px;display:grid;place-items:center;background:var(--soft);border:2px solid var(--card-b);color:var(--tx3);font-size:12px;transition:all .3s}
  .ux-tn.active{color:var(--tx)}
  .ux-tn.active .dot{border-color:var(--amber);color:var(--amber);animation:uxr 1.6s ease-out infinite}
  .ux-tn.done{color:var(--tx)}
  .ux-tn.done .dot{background:var(--tether);border-color:var(--tether);color:#fff}
  @keyframes uxr{0%{box-shadow:0 0 0 0 rgba(245,183,59,.5)}100%{box-shadow:0 0 0 11px rgba(245,183,59,0)}}
  .ux-stt{margin-top:16px;font-size:14px;font-weight:800;color:var(--tx)}
  .ux-sts{margin-top:4px;font-size:12px;line-height:1.6;color:var(--tx2)}
  .ux-tx{display:none;margin-top:8px;font-size:11.5px;word-break:break-all}
  .ux-tx a{color:var(--accent);font-weight:700}
  .ux-check{margin-top:14px;width:100%;border:0;cursor:pointer;min-height:50px;border-radius:16px;font-weight:900;font-size:14.5px;color:#fff;background:linear-gradient(135deg,#26a17b,#0b7a5c);box-shadow:0 14px 24px -14px rgba(11,122,92,.9);transition:transform .15s}
  .ux-check:active{transform:scale(.98)}
  .ux-check[disabled]{opacity:.7}

  .ux-rules h3{font-size:13.5px;font-weight:900;color:var(--tx);margin-bottom:10px}
  .ux-rules li{list-style:none;display:flex;gap:9px;font-size:12.5px;line-height:1.55;color:var(--tx2);margin-top:8px}
  .ux-rules li i{margin-top:3px;color:var(--tether);width:14px;text-align:center;flex:none}
  .ux-rules li.no i{color:var(--rose)}
  .ux-rules li b{color:var(--tx)}
  .ux-more{margin-top:12px;border-top:1px solid var(--card-b);padding-top:10px}
  .ux-more summary{cursor:pointer;font-size:12.5px;font-weight:800;color:var(--accent);list-style:none}
  .ux-more summary::-webkit-details-marker{display:none}
  .ux-more p{font-size:12px;line-height:1.65;color:var(--tx2);margin-top:8px}

  .ux-toast{position:fixed;left:50%;bottom:92px;transform:translate(-50%,20px);background:#061a1a;color:#fff;font-weight:800;font-size:12.5px;padding:10px 16px;border-radius:999px;opacity:0;pointer-events:none;transition:all .25s;z-index:60}
  .ux-toast.show{opacity:1;transform:translate(-50%,0)}

  #ux.s-wait{--ring:#7ee0bd}
  #ux.s-urgent{--ring:#ff6b7a}
  #ux.s-late{--ring:#f5b73b}
  #ux.s-conf{--ring:#5cc8ff}
  #ux.s-ok{--ring:#7ee0bd}
  #ux.s-end{--ring:#8aa09c}
  #ux.s-ok .ux-chip .d,#ux.s-end .ux-chip .d{animation:none}
  @media (max-width:360px){.ux-amt{font-size:36px}.ux-ringwrap,.ux-ring{width:104px;height:104px}.ux-clock b{font-size:22px}}
  @media (prefers-reduced-motion:reduce){#ux *{animation:none!important;transition:none!important}}
  #ux a:focus-visible,#ux button:focus-visible,#ux summary:focus-visible{outline:3px solid #5cc8ff;outline-offset:2px}
</style>

<section id="ux" class="pt-3 pb-24 s-wait" data-ref="<?= e($ref) ?>" data-expires="<?= $expires ?>" data-late-expires="<?= $expires + USDT_GRACE ?>" data-win="<?= $win_len ?>" data-grace="<?= USDT_GRACE ?>" data-now="<?= $server_now ?>" data-status="<?= e($status) ?>" data-need="<?= $conf_need ?>" data-friend="<?= $is_friend ? e($friend_code) : '' ?>" data-done="<?= e($done_url) ?>">

  <div class="ux-top">
    <a href="<?= e($back_url) ?>" class="ux-iconbtn" aria-label="Back"><i class="fas fa-arrow-left"></i></a>
    <div class="ux-ttl">
      <b><span class="bn">USDT পেমেন্ট</span><span class="en">USDT payment</span></b>
      <span><i class="fas fa-lock" style="font-size:10px"></i> <span class="bn">নিরাপদ অটো-ভেরিফিকেশন</span><span class="en">Secure auto-verification</span></span>
    </div>
    <div class="ux-lang" role="group" aria-label="Language">
      <button type="button" class="ux-lang-btn on" data-lang="bn">বাংলা</button>
      <button type="button" class="ux-lang-btn" data-lang="en">EN</button>
    </div>
  </div>

  <div class="ux-ticket">
    <div class="ux-hero">
      <?php if ($is_test): ?><span class="ux-test">TEST PAYMENT</span><?php endif; ?>
      <div class="ux-clockrow">
        <div class="ux-ringwrap">
          <svg class="ux-ring" viewBox="0 0 120 120" aria-hidden="true">
            <circle class="trk" cx="60" cy="60" r="54"/>
            <circle class="bar" id="ux-bar" cx="60" cy="60" r="54" stroke-dasharray="339.292" stroke-dashoffset="0"/>
          </svg>
          <div class="ux-clock" role="timer" aria-live="off">
            <b id="ux-timer">--:--</b>
            <i id="ux-timer-lbl"><span class="bn">পেমেন্ট সময়</span><span class="en">Pay within</span></i>
          </div>
        </div>
        <div style="min-width:0">
          <span class="ux-chip"><span class="d"></span><span id="ux-chip-txt"><span class="bn">অপেক্ষায়</span><span class="en">Waiting</span></span></span>
          <p class="sub" id="ux-hero-sub"><span class="bn">৩০ মিনিটের মধ্যে নিচের পরিমাণ পাঠান। সময় শেষ হলেও আরও ৩ ঘণ্টা আমরা চেক করব।</span><span class="en">Send the amount below within 30 minutes. We keep checking for 3 more hours after that.</span></p>
        </div>
      </div>

      <p class="ux-amtlabel"><span class="bn">আমাদের address-এ পৌঁছাতে হবে</span><span class="en">Must arrive at our address</span></p>
      <div class="ux-amtrow">
        <div class="ux-amt" id="ux-amt" data-v="<?= e($exact) ?>"><?php $pp = explode('.', $exact); echo e($pp[0]); ?><span class="dec">.<?= e($pp[1] ?? '000') ?></span><small>USDT</small></div>
        <button type="button" class="ux-copy" data-copy="<?= e($exact) ?>"><span class="bn">কপি</span><span class="en">Copy</span></button>
      </div>
      <p class="ux-amtnote" data-no-currency><?php if ($is_friend): ?><span class="bn">শেষের অংশটুকু আপনার পেমেন্ট শনাক্ত করে। fee কাটার পর address-এ <b>ঠিক এই পরিমাণ</b> পৌঁছালে তবেই অটো কনফার্ম হবে। কনফার্ম হলে বন্ধুর <b><?= e(money($credit_bdt, 'BDT')) ?></b> অর্ডার নিজে থেকেই প্রসেস হবে।</span><span class="en">The last digits identify your payment. After fees, <b>exactly this amount</b> must arrive to be confirmed automatically. Once confirmed, your friend's <b><?= e(money($credit_bdt, 'BDT')) ?></b> order is processed automatically.</span><?php else: ?><span class="bn">শেষের অংশটুকু আপনার পেমেন্ট শনাক্ত করে। fee কাটার পর wallet-এ <b>ঠিক এই পরিমাণ</b> পৌঁছালে তবেই অটো ক্রেডিট হবে। ক্রেডিট হবে <b><?= e(money($credit_bdt, 'BDT')) ?></b>।</span><span class="en">The last digits identify your payment. After fees, <b>exactly this amount</b> must arrive to be credited automatically. You will receive <b><?= e(money($credit_bdt, 'BDT')) ?></b>.</span><?php endif; ?></p>
    </div>

    <div class="ux-body">
      <div class="ux-net">
        <span class="ic"><i class="fas fa-network-wired"></i></span>
        <div>
          <small><span class="bn">শুধুমাত্র এই নেটওয়ার্কে পাঠান</span><span class="en">Send on this network only</span></small>
          <b><?= e($net) ?></b>
        </div>
      </div>

      <p class="ux-lbl"><span class="bn">Receiving address</span><span class="en">Receiving address</span></p>
      <div class="ux-addr">
        <code id="ux-addr"><?= e($address) ?></code>
        <button type="button" class="ux-copy" data-copy="<?= e($address) ?>"><span class="bn">কপি</span><span class="en">Copy</span></button>
      </div>

      <div class="ux-qrrow">
        <div class="ux-qr" id="ux-qr" aria-label="QR code"></div>
        <ul class="ux-facts">
          <li><i class="fas fa-coins"></i><span><b>USDT</b> (<?= e((string)$cfg['std']) ?>)</span></li>
          <li><i class="fas fa-circle-check"></i><span><span class="bn"><?= $conf_need ?>টি কনফার্মেশনে ক্রেডিট</span><span class="en">Credited after <?= $conf_need ?> confirmations</span></span></li>
          <li><i class="fas fa-bolt"></i><span><span class="bn">সাধারণত ১–৩ মিনিট</span><span class="en">Usually 1–3 minutes</span></span></li>
        </ul>
      </div>
      <p class="ux-contract"><span class="bn">Token contract (wallet-এ মিলিয়ে নিন):</span><span class="en">Token contract (verify in your wallet):</span> <?= e($contract) ?></p>
    </div>
  </div>

  <div class="ux-card" id="ux-status-card">
    <div class="ux-track" aria-hidden="true">
      <div class="ux-tn active" id="ux-t1"><div class="dot"><i class="fas fa-hourglass-half"></i></div><span class="bn">অপেক্ষা</span><span class="en">Waiting</span></div>
      <div class="ux-tn" id="ux-t2"><div class="dot"><i class="fas fa-satellite-dish"></i></div><span class="bn">পাওয়া গেছে</span><span class="en">Detected</span></div>
      <div class="ux-tn" id="ux-t3"><div class="dot"><i class="fas fa-check"></i></div><span class="bn">ক্রেডিট</span><span class="en">Credited</span></div>
    </div>
    <p class="ux-stt" id="ux-stt" aria-live="polite"></p>
    <p class="ux-sts" id="ux-sts"></p>
    <p class="ux-tx" id="ux-tx"></p>
    <button type="button" class="ux-check" id="ux-now"></button>
  </div>

  <div class="ux-card ux-rules">
    <h3><span class="bn">পাঠানোর আগে মিলিয়ে নিন</span><span class="en">Check before you send</span></h3>
    <ul>
      <li><i class="fas fa-check"></i><span><span class="bn">Network: <b><?= e($net_short) ?></b></span><span class="en">Network: <b><?= e($net_short) ?></b></span></span></li>
      <li><i class="fas fa-check"></i><span><span class="bn">Token: <b>USDT</b>, address হুবহু একই</span><span class="en">Token: <b>USDT</b>, same address</span></span></li>
      <li><i class="fas fa-check"></i><span><span class="bn">Receive amount (fee কাটার পর): <b><?= e($exact) ?> USDT</b></span><span class="en">Receive amount after fees: <b><?= e($exact) ?> USDT</b></span></span></li>
      <li class="no"><i class="fas fa-xmark"></i><span><span class="bn">Binance Pay বা internal transfer চলবে না, শুধু on-chain transfer</span><span class="en">No Binance Pay or internal transfers, on-chain only</span></span></li>
    </ul>
    <details class="ux-more">
      <summary><span class="bn">Fee আর ভুল amount সম্পর্কে</span><span class="en">About fees and wrong amounts</span></summary>
      <p><span class="bn">প্রতিটি exchange/wallet-এর fee আলাদা। অ্যাপ fee আগে ধরে না, তাই পাঠানোর শেষ screen-এ <b>Receive amount</b> দেখে নিন। কম বা বেশি পাঠালে অটো ক্রেডিট হবে না এবং কারও balance ভুলভাবে বদলাবে না। একই TxID দ্বিতীয়বার ক্রেডিট হয় না।</span><span class="en">Every exchange or wallet charges a different fee. The app does not add fees for you, so check the <b>Receive amount</b> on the final send screen. A smaller or larger amount will not be credited automatically, and no balance changes by mistake. The same TxID can never be credited twice.</span></p>
    </details>
  </div>

  <a href="<?= e($back_url) ?>" class="ux-iconbtn" style="width:100%;margin-top:14px;height:50px;gap:10px;font-weight:800;font-size:13.5px;display:flex;flex-direction:row;align-items:center;justify-content:center;border-radius:16px"><i class="fas fa-arrow-left"></i><?php if ($is_friend): ?><span class="bn">পেমেন্ট পেজে ফিরে যান</span><span class="en">Back to payment page</span><?php else: ?><span class="bn">Add Money-তে ফিরে যান</span><span class="en">Back to Add Money</span><?php endif; ?></a>
</section>

<div class="ux-toast" id="ux-toast"></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(() => {
  const root = document.getElementById('ux');
  const $ = (id) => document.getElementById(id);
  const ref = root.dataset.ref;
  const friend = root.dataset.friend || '';
  const doneUrl = root.dataset.done || 'add-money.php';
  const expires = parseInt(root.dataset.expires, 10) * 1000;
  const lateExpires = parseInt(root.dataset.lateExpires, 10) * 1000;
  const winMs = Math.max(60, parseInt(root.dataset.win, 10)) * 1000;
  const graceMs = parseInt(root.dataset.grace, 10) * 1000;
  const need = parseInt(root.dataset.need, 10) || 1;
  // Server time offset: timers follow the server clock, not the phone clock.
  const skew = parseInt(root.dataset.now, 10) * 1000 - Date.now();
  const nowMs = () => Date.now() + skew;
  const txBase = <?= json_encode($tx_url) ?>;
  const C = 339.292;
  let lang = 'bn', done = false, busy = false, phase = 'wait', last = {key: 'wait'};

  const T = {
    wait:   {bn: ['পেমেন্টের অপেক্ষায়', 'Blockchain অটো চেক হচ্ছে। পাঠানোর পর ১–৩ মিনিটের মধ্যে এখানেই দেখা যাবে।'], en: ['Waiting for your payment', 'The blockchain is checked automatically. Your transfer shows up here within 1–3 minutes of sending.']},
    late:   {bn: ['মূল সময় শেষ, চেক চলছে', 'এখনো exact USDT পাঠালে ক্রেডিট হবে। পেজ খোলা রাখুন।'], en: ['Main time is over, still checking', 'An exact USDT transfer will still be credited. Keep this page open.']},
    conf:   {bn: ['পেমেন্ট দেখা গেছে', 'Blockchain-এ আপনার transfer পেয়েছি। কনফার্মেশনের জন্য অপেক্ষা করছি, পেজ খোলা রাখুন।'], en: ['Payment detected', 'We can see your transfer on the blockchain. Waiting for confirmations, keep this page open.']},
    paid:   {bn: ['পেমেন্ট সফল', friend ? 'পেমেন্ট কনফার্ম হয়েছে। ধন্যবাদ! কিছুক্ষণের মধ্যে ফিরে যাচ্ছি…' : 'আপনার wallet-এ ক্রেডিট হয়ে গেছে। কিছুক্ষণের মধ্যে ফিরে যাচ্ছি…'], en: ['Payment received', friend ? 'Payment confirmed. Thank you! Redirecting…' : 'Your wallet has been credited. Redirecting…']},
    end:    {bn: ['সময় শেষ', 'মূল সময় ও অতিরিক্ত ৩ ঘণ্টায় মিলে যাওয়া কোনো পেমেন্ট পাওয়া যায়নি। নতুন deposit শুরু করুন।'], en: ['Time is up', 'No matching payment was found in the payment window or the extra 3 hours. Please start a new deposit.']},
    notyet: {bn: ['এখনো পাইনি', 'পাঠানোর পর ১–৩ মিনিট লাগতে পারে। আমরা চেক করতে থাকছি।'], en: ['Not received yet', 'It can take 1–3 minutes after sending. We keep checking.']}
  };
  const CHIP = {wait: ['অপেক্ষায়', 'Waiting'], urgent: ['সময় কম', 'Time running out'], late: ['অতিরিক্ত সময়', 'Extra time'], conf: ['কনফার্ম হচ্ছে', 'Confirming'], ok: ['সম্পন্ন', 'Done'], end: ['শেষ', 'Ended']};
  const BTN = {bn: 'পাঠিয়েছি, এখনই চেক করো', en: "I've paid, check now", ing: {bn: 'চেক হচ্ছে…', en: 'Checking…'}};

  function setState(cls) {
    ['s-wait', 's-urgent', 's-late', 's-conf', 's-ok', 's-end'].forEach(c => root.classList.remove(c));
    root.classList.add(cls);
    const k = cls.slice(2), c = CHIP[k] || CHIP.wait;
    $('ux-chip-txt').innerHTML = '<span class="bn">' + c[0] + '</span><span class="en">' + c[1] + '</span>';
  }
  function setStatus(key, extra) {
    last = {key, extra};
    const t = T[key], i = lang === 'en' ? 1 : 0;
    const l = t[lang];
    $('ux-stt').textContent = l[0] + (key === 'conf' && extra ? ' (' + extra + ')' : '');
    $('ux-sts').textContent = l[1];
  }
  function steps(n) { // 1 waiting, 2 detected, 3 credited
    [1, 2, 3].forEach(i => {
      const el = $('ux-t' + i);
      el.classList.toggle('done', i < n || n === 3);
      el.classList.toggle('active', i === n && n !== 3);
    });
  }
  function setBtn() { $('ux-now').textContent = busy ? BTN.ing[lang] : BTN[lang]; }
  function setLang(l) {
    lang = l === 'en' ? 'en' : 'bn';
    root.classList.toggle('lang-en', lang === 'en');
    document.querySelectorAll('.ux-lang-btn').forEach(b => b.classList.toggle('on', b.dataset.lang === lang));
    try { localStorage.setItem('sft_payment_lang', lang); } catch (_) {}
    setStatus(last.key, last.extra); setBtn();
  }
  document.querySelectorAll('.ux-lang-btn').forEach(b => b.addEventListener('click', () => setLang(b.dataset.lang)));

  let toastT;
  function toast(msg) {
    const t = $('ux-toast'); t.textContent = msg; t.classList.add('show');
    clearTimeout(toastT); toastT = setTimeout(() => t.classList.remove('show'), 1500);
  }
  document.querySelectorAll('.ux-copy').forEach(b => b.addEventListener('click', async () => {
    const v = b.dataset.copy;
    try { await navigator.clipboard.writeText(v); } catch (e) {
      const t = document.createElement('textarea'); t.value = v; document.body.appendChild(t); t.select();
      try { document.execCommand('copy'); } catch (_) {} t.remove();
    }
    b.classList.add('ok'); setTimeout(() => b.classList.remove('ok'), 1400);
    toast(lang === 'en' ? 'Copied' : 'কপি হয়েছে');
  }));

  try {
    if (window.QRCode) new QRCode($('ux-qr'), {text: <?= json_encode($address) ?>, width: 98, height: 98, colorDark: '#061a1a', colorLight: '#ffffff'});
    else $('ux-qr').style.display = 'none';
  } catch (e) { $('ux-qr').style.display = 'none'; }

  function showTx(txid) {
    const el = $('ux-tx'); if (!txid) return;
    el.style.display = 'block';
    el.innerHTML = 'TxID: <a href="' + txBase + encodeURIComponent(txid) + '" target="_blank" rel="noopener">' + txid.slice(0, 14) + '…' + txid.slice(-8) + '</a>';
  }
  function clock(sec) {
    sec = Math.max(0, Math.floor(sec));
    const h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
    const p = (n) => String(n).padStart(2, '0');
    return h > 0 ? h + ':' + p(m) + ':' + p(s) : p(m) + ':' + p(s);
  }
  function ring(frac) { $('ux-bar').style.strokeDashoffset = String(C * (1 - Math.min(1, Math.max(0, frac)))); }
  function lbl(bn, en) { $('ux-timer-lbl').innerHTML = '<span class="bn">' + bn + '</span><span class="en">' + en + '</span>'; }

  function tick() {
    if (done) return;
    const now = nowMs();
    const left = Math.floor((expires - now) / 1000);
    let text;
    if (left > 0) {                       // phase 1: the 30-minute payment window
      phase = 'wait';
      text = clock(left); ring((expires - now) / winMs);
      $('ux-timer').classList.remove('sm'); lbl('পেমেন্ট সময়', 'Pay within');
      if (root.classList.contains('s-wait') || root.classList.contains('s-urgent')) setState(left <= 300 ? 's-urgent' : 's-wait');
    } else if (now < lateExpires) {       // phase 2: extra 3 hours, still auto-credited
      phase = 'late';
      const ll = Math.floor((lateExpires - now) / 1000);
      text = clock(ll); ring((lateExpires - now) / graceMs);
      $('ux-timer').classList.add('sm'); lbl('অতিরিক্ত সময়', 'Extra time');
      if (!root.classList.contains('s-conf')) {
        if (!root.classList.contains('s-late')) { setState('s-late'); setStatus('late'); }
        $('ux-hero-sub').innerHTML = '<span class="bn">মূল ৩০ মিনিট শেষ। exact USDT পাঠালে এই সময়ের মধ্যেও ক্রেডিট হবে।</span><span class="en">The 30 minutes are over. An exact USDT transfer is still credited during this time.</span>';
      }
    } else {                              // over
      phase = 'end'; text = '00:00'; ring(0);
      if (!root.classList.contains('s-conf')) { finishEnded(); }
    }
    $('ux-timer').textContent = text;
    document.title = (done ? '' : text + ' · ') + 'USDT';
  }
  function finishEnded() {
    done = true; setState('s-end'); setStatus('end'); steps(1);
    $('ux-now').style.display = 'none'; $('ux-timer').textContent = '00:00'; lbl('শেষ', 'Ended'); ring(0);
  }
  setInterval(tick, 1000);

  function paid(r) {
    done = true; setState('s-ok'); setStatus('paid'); steps(3); ring(1);
    $('ux-now').style.display = 'none'; $('ux-timer').innerHTML = '<i class="fas fa-check" style="font-size:30px"></i>'; lbl('সফল', 'Paid');
    showTx(r && r.txid);
    setTimeout(() => { location.href = doneUrl; }, 2600);
  }
  async function check(manual) {
    if (done || busy) return; busy = true;
    if (manual) setBtn(); $('ux-now').disabled = true;
    try {
      const r = await fetch('usdt-check.php', {method: 'POST', credentials: 'same-origin',
        headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
        body: 'ref=' + encodeURIComponent(ref) + (friend ? '&c=' + encodeURIComponent(friend) : '')});
      const j = await r.json();
      if (j.state === 'paid') paid(j);
      else if (j.state === 'confirming') {
        setState('s-conf'); steps(2); setStatus('conf', (j.conf || 0) + '/' + (j.need || need)); showTx(j.txid);
        $('ux-hero-sub').innerHTML = '<span class="bn">Transfer পাওয়া গেছে। এখন কনফার্মেশনের অপেক্ষা।</span><span class="en">Transfer found. Waiting for confirmations now.</span>';
      }
      else if (j.state === 'expired') { finishEnded(); }
      else if (manual) { busy = false; setStatus('notyet'); setTimeout(() => { if (!done && last.key === 'notyet') setStatus(phase === 'late' ? 'late' : 'wait'); }, 4000); }
    } catch (e) { /* retry on next poll */ }
    busy = false; $('ux-now').disabled = false; setBtn();
  }
  $('ux-now').addEventListener('click', () => check(true));

  let saved = 'bn';
  try { saved = localStorage.getItem('sft_payment_lang') === 'en' ? 'en' : 'bn'; } catch (_) {}
  setLang(saved); setStatus('wait'); steps(1); tick();
  if (root.dataset.status === 'paid') paid({});
  else { setTimeout(() => check(false), 1500); setInterval(() => { if (!document.hidden) check(false); }, 7000); }
})();
</script>
<?php $hide_footer_copyright = true; require 'includes/footer.php'; ?>
