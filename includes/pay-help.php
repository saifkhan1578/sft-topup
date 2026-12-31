<?php
// "Problem? Message the admin" box for the public pay-for-a-friend pages.
// Builds a ready-made message (link code, amount, name, TrxID) and opens WhatsApp /
// Telegram with it, so the admin gets every detail needed to verify the payment.

function sft_help_wa_url(string $link, string $text): string {
    $link = trim($link);
    if ($link === '' || $link === '#') return '';
    // Only wa.me / api.whatsapp.com links accept a prefilled ?text=
    if (preg_match('#^https://(wa\.me|api\.whatsapp\.com)/#i', $link) && stripos($link, 'text=') === false) {
        return $link . (strpos($link, '?') !== false ? '&' : '?') . 'text=' . rawurlencode($text);
    }
    return $link;
}


// One source of truth for the contact buttons on the friend pay pages.
// Admin > Settings > "Friend Pay Page - Help Box" (pay_wa_number / pay_telegram / pay_notice_text);
// when those are empty it falls back to the normal Support links.
function sft_pay_contacts(): array {
    $wa = '';
    $num = preg_replace('/\D+/', '', (string)get_setting('pay_wa_number', ''));
    if (strlen($num) >= 8 && strlen($num) <= 15) {
        $wa = 'https://wa.me/' . $num;
    } else {
        $l = trim((string)get_setting('whatsapp_link', '#'));
        if ($l !== '' && $l !== '#' && preg_match('#^https://#i', $l)) $wa = $l;
    }
    $tg = '';
    $raw = trim((string)get_setting('pay_telegram', ''));
    if ($raw !== '') {
        if (preg_match('#^https://(t\.me|telegram\.me)/[A-Za-z0-9_+/\-]+$#i', $raw)) $tg = $raw;
        elseif (preg_match('/^@?([A-Za-z0-9_]{4,32})$/', $raw, $m)) $tg = 'https://t.me/' . $m[1];
    }
    if ($tg === '') {
        $l = trim((string)get_setting('telegram_link', '#'));
        if ($l !== '' && $l !== '#' && preg_match('#^https://#i', $l)) $tg = $l;
    }
    $notice = trim((string)get_setting('pay_notice_text', ''));
    if ($notice === '') $notice = 'পেমেন্ট ভেরিফাই করার সময় কোন সমস্যা হলে WhatsApp এ মেসেজ দিন';
    return ['wa' => $wa, 'tg' => $tg, 'notice' => $notice];
}

function sft_pay_help_block(array $pr, string $code): string {
    $contacts = sft_pay_contacts();
    $wa = $contacts['wa'];
    $tg = $contacts['tg'];
    $has_wa = $wa !== '';
    $has_tg = $tg !== '';
    if (!$has_wa && !$has_tg) return '';

    $amount = number_format((float)($pr['amount_bdt'] ?? 0), 2);
    $order  = (string)($pr['order_no'] ?? '');
    $base   = "আসসালামু আলাইকুম, পে-লিংকে পেমেন্ট নিয়ে সমস্যা হচ্ছে।\nলিংক কোড: {$code}\nঅর্ডার: {$order}\nপরিমাণ: ৳{$amount}";
    $wa_url = $has_wa ? sft_help_wa_url($wa, $base) : '';

    ob_start(); ?>
<div class="ph-box" id="ph-box" data-base="<?= e($base) ?>" data-wa="<?= e($has_wa ? $wa : '') ?>" data-tg="<?= e($has_tg ? $tg : '') ?>">
  <style>
    .ph-box{margin-top:14px;border-radius:20px;padding:14px 16px;background:#fff;border:1px solid #e2e8f0;text-align:left}
    html[data-theme="dark"] .ph-box{background:#111b17;border-color:rgba(255,255,255,.09);color:#e8f3ee}
    .ph-box summary{list-style:none;display:flex;align-items:center;gap:10px;font-weight:800;font-size:13.5px;cursor:pointer}
    .ph-box summary::-webkit-details-marker{display:none}
    .ph-ic{width:34px;height:34px;border-radius:11px;display:grid;place-items:center;background:rgba(245,158,11,.14);color:#d97706;flex:none}
    .ph-chev{margin-left:auto;font-size:11px;opacity:.6;transition:transform .25s}
    details[open] .ph-chev{transform:rotate(180deg)}
    .ph-in{margin-top:12px}
    .ph-safe{font-size:12px;line-height:1.6;color:#047857;background:rgba(16,185,129,.1);border-radius:12px;padding:9px 12px;margin-bottom:10px}
    .ph-in input{width:100%;padding:10px 12px;border-radius:12px;border:1.5px solid #e2e8f0;font-size:13px;margin-bottom:8px;background:transparent;color:inherit}
    html[data-theme="dark"] .ph-in input{border-color:rgba(255,255,255,.14)}
    .ph-in input:focus{outline:none;border-color:#10b981;box-shadow:0 0 0 3px rgba(16,185,129,.15)}
    .ph-row{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:4px}
    .ph-btn{display:flex;align-items:center;justify-content:center;gap:8px;min-height:46px;border-radius:14px;border:0;font-weight:800;font-size:13px;color:#fff;text-decoration:none;cursor:pointer}
    .ph-wa{background:#16a34a}.ph-tg{background:#229ed9}
    .ph-copy{width:100%;margin-top:8px;background:transparent;border:1.5px dashed #cbd5e1;color:inherit;min-height:42px}
    .ph-btn i{font-family:'Font Awesome 6 Brands','Font Awesome 6 Free';font-style:normal}
  </style>
  <details>
    <summary><span class="ph-ic"><i class="fas fa-headset"></i></span>সমস্যা হচ্ছে? অ্যাডমিনকে মেসেজ করুন<i class="fas fa-chevron-down ph-chev"></i></summary>
    <div class="ph-in">
      <p class="ph-safe"><i class="fas fa-shield-heart"></i> টাকা কেটে গেলেও ভয় নেই, আপনার পেমেন্ট নিরাপদ। TrxID সহ মেসেজ দিলে আমরা দ্রুত যাচাই করে দেব।</p>
      <input type="text" id="ph-trx" maxlength="40" placeholder="TrxID (থাকলে লিখুন)" autocomplete="off">
      <input type="text" id="ph-name" maxlength="60" placeholder="আপনার নাম (ঐচ্ছিক)" autocomplete="off">
      <div class="ph-row">
        <?php if ($has_wa): ?><a class="ph-btn ph-wa" id="ph-wa" href="<?= e($wa_url) ?>" target="_blank" rel="noopener noreferrer"><i class="fab fa-whatsapp"></i> WhatsApp</a><?php endif; ?>
        <?php if ($has_tg): ?><a class="ph-btn ph-tg" id="ph-tg" href="<?= e($tg) ?>" target="_blank" rel="noopener noreferrer"><i class="fab fa-telegram-plane"></i> Telegram</a><?php endif; ?>
      </div>
      <button type="button" class="ph-btn ph-copy" id="ph-copy"><i class="fas fa-copy"></i> মেসেজ কপি করুন</button>
    </div>
  </details>
  <script>
  (function(){
    var box=document.getElementById('ph-box'); if(!box) return;
    var trx=document.getElementById('ph-trx'), nm=document.getElementById('ph-name');
    var wa=document.getElementById('ph-wa'), tg=document.getElementById('ph-tg'), cp=document.getElementById('ph-copy');
    function msg(){
      var t=box.dataset.base;
      if(trx.value.trim()) t+="\nTrxID: "+trx.value.trim();
      if(nm.value.trim()) t+="\nনাম: "+nm.value.trim();
      return t;
    }
    function sync(){
      var base=box.dataset.wa;
      if(wa && /^https:\/\/(wa\.me|api\.whatsapp\.com)\//i.test(base)){
        base=base.replace(/([?&])text=[^&]*/,'$1').replace(/[?&]$/,'');
        wa.href=base+(base.indexOf('?')>-1?'&':'?')+'text='+encodeURIComponent(msg());
      }
    }
    function copy(){ try{ return navigator.clipboard.writeText(msg()); }catch(e){ return Promise.reject(); } }
    trx.addEventListener('input',sync); nm.addEventListener('input',sync);
    if(tg) tg.addEventListener('click',function(){ copy(); });          // Telegram cannot prefill, so the text is copied for pasting
    if(cp) cp.addEventListener('click',function(){
      copy().then(function(){ cp.innerHTML='<i class="fas fa-check"></i> কপি হয়েছে'; setTimeout(function(){cp.innerHTML='<i class="fas fa-copy"></i> মেসেজ কপি করুন';},1800); },function(){ window.prompt('মেসেজটি কপি করুন:',msg()); });
    });
  })();
  </script>
</div>
<?php
    return (string)ob_get_clean();
}
