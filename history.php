<?php
require 'config.php';
require_login();

$user = get_user();
$stmt = db()->prepare("SELECT o.*, p.name as product_name, p.provider_pack, p.user_id_label, s.name as service_name, r.id as review_id, r.rating as review_rating, r.review_text, r.created_at as review_created_at FROM orders o JOIN products p ON p.id = o.product_id JOIN services s ON s.id = o.service_id LEFT JOIN reviews r ON r.order_id = o.id WHERE o.user_id = ? AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY o.created_at DESC LIMIT 500");
$stmt->execute([$user['id']]);
$orders = $stmt->fetchAll();
$history_counts = ['all'=>count($orders), 'completed'=>0, 'pending'=>0, 'failed'=>0];
$history_total = 0;
foreach ($orders as $history_order) {
    $history_total += (float)$history_order['amount'];
    if ($history_order['status'] === 'completed') $history_counts['completed']++;
    elseif (in_array($history_order['status'], ['pending','processing'], true)) $history_counts['pending']++;
    elseif (in_array($history_order['status'], ['cancelled','failed'], true)) $history_counts['failed']++;
}

require 'includes/header.php';
?>
<style>
    .hist-page { --hist-ink:#142b25; --hist-muted:#71837c; --hist-line:rgba(20,43,37,.09); --hist-card:rgba(255,255,255,.9); }
    .hist-hero { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; padding:17px 16px; border-radius:23px; color:#fff; background:radial-gradient(80% 110% at 100% 0%,rgba(251,191,36,.22),transparent 55%),linear-gradient(135deg,#0f2f28,#047857 62%,#0e7490); box-shadow:0 18px 35px -24px rgba(4,120,87,.75); }
    .hist-eyebrow { color:rgba(255,255,255,.68); font-size:10px; font-weight:800; letter-spacing:.14em; text-transform:uppercase; }
    .hist-title { margin-top:4px; font:800 21px 'Sora',sans-serif; letter-spacing:-.03em; }
    .hist-sub { margin-top:5px; color:rgba(255,255,255,.75); font-size:10.5px; line-height:1.45; }
    .hist-hero-icon { display:grid; place-items:center; width:42px; height:42px; flex-shrink:0; border-radius:15px; color:#fff; background:rgba(255,255,255,.15); border:1px solid rgba(255,255,255,.18); font-size:17px; }
    .hist-summary { display:grid; grid-template-columns:1.2fr repeat(3,1fr); gap:7px; margin:10px 0; }
    .hist-stat { min-width:0; padding:10px 8px; border:1px solid var(--hist-line); border-radius:16px; background:var(--hist-card); }
    .hist-stat b { display:block; overflow:hidden; color:var(--hist-ink); font:800 16px 'Sora',sans-serif; text-overflow:ellipsis; white-space:nowrap; }
    .hist-stat:first-child b { font-size:15px; }
    .hist-stat span { display:block; margin-top:3px; overflow:hidden; color:var(--hist-muted); font-size:9px; font-weight:700; text-overflow:ellipsis; white-space:nowrap; }
    .hist-filters { display:flex; gap:6px; overflow-x:auto; padding:3px 0 8px; scrollbar-width:none; }
    .hist-filters::-webkit-scrollbar { display:none; }
    .hist-filter { flex:0 0 auto; padding:7px 11px; border:1px solid var(--hist-line); border-radius:999px; color:var(--hist-muted); background:var(--hist-card); font-size:10px; font-weight:800; cursor:pointer; }
    .hist-filter.active { color:#fff; border-color:#059669; background:linear-gradient(135deg,#10b981,#047857); box-shadow:0 8px 14px -10px rgba(4,120,87,.8); }
    .hist-list { display:grid; gap:9px; }
    .hist-card { position:relative; overflow:hidden; padding:14px; border:1px solid var(--hist-line); border-radius:20px; background:var(--hist-card); box-shadow:0 12px 25px -24px rgba(20,43,37,.8); }
    .hist-card::before { content:''; position:absolute; left:0; top:0; bottom:0; width:3px; background:var(--status-color,#10b981); }
    .hist-top { display:flex; justify-content:space-between; gap:10px; }
    .hist-service { min-width:0; color:var(--hist-ink); font:800 13px/1.35 'Sora',sans-serif; }
    .hist-date { margin-top:4px; color:var(--hist-muted); font-size:10px; }
    .hist-amount { color:var(--hist-ink); font:800 15px 'Sora',sans-serif; text-align:right; white-space:nowrap; }
    .hist-status { display:inline-flex; margin-top:5px; padding:4px 8px; border-radius:999px; font-size:9px; font-weight:800; }
    .hist-details { margin-top:11px; padding-top:10px; border-top:1px dashed var(--hist-line); }
    .hist-product { color:var(--hist-ink); font-size:12px; font-weight:800; line-height:1.4; }
    .hist-meta { margin-top:4px; color:var(--hist-muted); font-size:10px; line-height:1.55; }
    .hist-meta strong { color:var(--hist-ink); font-weight:800; }
    .hist-actions { display:flex; flex-wrap:wrap; gap:7px; margin-top:10px; }
    .hist-reorder { display:inline-flex; align-items:center; gap:6px; padding:8px 10px; border-radius:10px; color:#fff; background:linear-gradient(135deg,#7c3aed,#4f46e5); font-size:10px; font-weight:800; text-decoration:none; }
    .hist-review { margin-top:11px; padding-top:11px; border-top:1px solid var(--hist-line); }
    .hist-review-box { padding:10px; border-radius:14px; background:rgba(16,185,129,.08); border:1px solid rgba(16,185,129,.18); }
    .hist-review-form { padding:10px; border-radius:14px; background:rgba(139,92,246,.07); border:1px solid rgba(139,92,246,.16); }
    .hist-empty { padding:38px 18px; text-align:center; border:1px solid var(--hist-line); border-radius:22px; background:var(--hist-card); }
    .hist-empty-icon { display:grid; place-items:center; width:58px; height:58px; margin:0 auto 11px; border-radius:19px; color:#10b981; background:#ecfdf5; font-size:23px; }
    .hist-qr { display:flex; align-items:center; gap:12px; margin-top:11px; padding:10px; border-radius:16px; border:1px dashed var(--hist-line); background:rgba(100,116,139,.06); }
    .hist-qr canvas { flex:none; width:76px; height:76px; border-radius:10px; background:#fff; border:1px solid var(--hist-line); cursor:pointer; }
    .hist-qr-t { min-width:0; } .hist-qr-t b { display:block; color:var(--hist-ink); font-size:11.5px; font-weight:800; }
    .hist-qr-t span { display:block; margin-top:2px; color:var(--hist-muted); font-size:10px; line-height:1.45; }
    .hist-qr-b { display:flex; flex-wrap:wrap; gap:6px; margin-top:7px; }
    .hist-qr-b button { padding:6px 9px; border-radius:9px; border:1px solid var(--hist-line); background:var(--hist-card); color:var(--hist-ink); font-size:10px; font-weight:800; cursor:pointer; }
    #qr-modal { position:fixed; inset:0; z-index:90; display:none; align-items:center; justify-content:center; padding:18px; background:rgba(2,6,23,.72); backdrop-filter:blur(4px); }
    #qr-modal.on { display:flex; }
    #qr-modal .box { width:100%; max-width:340px; padding:18px; border-radius:24px; background:#fff; text-align:center; box-shadow:0 30px 60px -20px rgba(0,0,0,.6); }
    #qr-modal canvas { width:100%; max-width:260px; height:auto; aspect-ratio:1; border-radius:14px; border:1px solid #e2e8f0; }
    #qr-modal h5 { margin:10px 0 2px; font:800 14px 'Sora',sans-serif; color:#0f172a; } #qr-modal p { margin:0 0 12px; font-size:11px; color:#64748b; word-break:break-all; }
    #qr-modal .row { display:grid; grid-template-columns:repeat(3,1fr); gap:7px; } #qr-modal .row button { padding:9px 4px; border-radius:11px; border:1px solid #e2e8f0; background:#f8fafc; color:#334155; font-size:11px; font-weight:800; cursor:pointer; }
    #qr-modal .close { margin-top:8px; width:100%; padding:10px; border-radius:11px; background:#0f172a; color:#fff; font-size:12px; font-weight:800; }
    html[data-theme="dark"] .hist-page { --hist-ink:#e8f5ef; --hist-muted:#91a89e; --hist-line:rgba(255,255,255,.09); --hist-card:rgba(18,27,24,.9); }
    html[data-theme="dark"] .hist-empty-icon { background:rgba(16,185,129,.14); }
    html[data-theme="dark"] .hist-review-box { background:rgba(16,185,129,.12); } html[data-theme="dark"] .hist-review-form { background:rgba(139,92,246,.13); }
    @media(max-width:360px){.hist-summary{grid-template-columns:repeat(3,1fr)}.hist-summary .hist-stat:first-child{grid-column:1/-1}.hist-amount{font-size:13px}}
</style>
<section class="hist-page animate-fade-in">
    <div class="hist-hero"><div><div class="hist-eyebrow"><i class="fas fa-clock-rotate-left mr-1"></i> Activity center</div><h2 class="hist-title">Order History</h2><p class="hist-sub">গত ৩০ দিনের অর্ডার, status ও review এক জায়গায়।</p></div><div class="hist-hero-icon"><i class="fas fa-receipt"></i></div></div>
    <div class="hist-summary">
        <div class="hist-stat"><b class="js-currency-money" data-bdt="<?= e((string)$history_total) ?>"></b><span>Total value</span></div>
        <div class="hist-stat"><b><?= $history_counts['all'] ?></b><span>All</span></div>
        <div class="hist-stat"><b><?= $history_counts['completed'] ?></b><span>Done</span></div>
        <div class="hist-stat"><b><?= $history_counts['pending'] ?></b><span>Pending</span></div>
    </div>
    <div class="hist-filters" role="tablist" aria-label="Filter orders"><button class="hist-filter active" type="button" data-filter="all">All (<?= $history_counts['all'] ?>)</button><button class="hist-filter" type="button" data-filter="completed">Completed (<?= $history_counts['completed'] ?>)</button><button class="hist-filter" type="button" data-filter="pending">Pending (<?= $history_counts['pending'] ?>)</button><button class="hist-filter" type="button" data-filter="failed">Failed (<?= $history_counts['failed'] ?>)</button></div>
    <div class="hist-list" id="history-list">
    <?php if (empty($orders)): ?><div class="hist-empty"><div class="hist-empty-icon"><i class="fas fa-inbox"></i></div><p class="font-bold text-sm" style="color:var(--hist-ink)">No orders yet</p><p class="text-[11px] mt-1" style="color:var(--hist-muted)">Your recent top-ups will appear here.</p><a href="index.php" class="inline-flex mt-4 px-4 py-2.5 rounded-xl btn-glow text-white text-xs font-bold no-underline"><i class="fas fa-gamepad mr-1.5"></i> Browse games</a></div>
    <?php else: foreach ($orders as $order):
        $order_currency = currency_name((string)($order['payment_currency'] ?? 'BDT'));
        $order_product_label = sft_package_display_name((string)($order['service_name'] ?? ''), '', (string)($order['product_name'] ?? ''), (string)($order['provider_pack'] ?? ''));
        $status_group = in_array($order['status'], ['pending','processing'], true) ? 'pending' : (in_array($order['status'], ['cancelled','failed','refunded'], true) ? 'failed' : 'completed');
        $status_class = match($status_group) { 'completed' => 'background:#d1fae5;color:#047857;--status-color:#10b981;', 'pending' => 'background:#fef3c7;color:#b45309;--status-color:#f59e0b;', default => 'background:#ffe4e6;color:#be123c;--status-color:#f43f5e;' };
        // Finished orders (completed / cancelled / failed / refunded) get their own QR -> /o/CODE receipt page
        $qr_url = '';
        if (order_is_final((string)$order['status'])) { $qr_code = order_public_code((int)$order['id']); if ($qr_code !== '') $qr_url = order_verify_link($qr_code); }
    ?>
    <article class="hist-card" data-status-group="<?= e($status_group) ?>" style="<?= $status_class ?>">
        <div class="hist-top"><div class="min-w-0"><h4 class="hist-service truncate"><?= e($order['service_name']) ?></h4><p class="hist-date"><i class="far fa-calendar mr-1"></i><?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></p></div><div><p class="hist-amount js-currency-money" data-bdt="<?= e((string)$order['amount']) ?>"></p><span class="hist-status" style="<?= $status_class ?>"><?= e(ucfirst($order['status'])) ?></span></div></div>
        <div class="hist-details"><p class="hist-product"><?= e($order_product_label) ?></p><?php if (!empty($order['provider_pack'])): ?><p class="hist-meta">Package: <strong><?= e($order['provider_pack']) ?></strong></p><?php endif; ?><?php if (!empty($order['player_id'])): ?><p class="hist-meta"><?= e($order['user_id_label'] ?: 'Account ID') ?>: <strong><?= e($order['player_id']) ?></strong></p><?php endif; ?><?php if (!empty($order['server_id'])): ?><p class="hist-meta">Server / Zone: <strong><?= e($order['server_id']) ?></strong></p><?php endif; ?><?php if (!empty($order['char_name'])): ?><p class="hist-meta">Character: <strong><?= e($order['char_name']) ?></strong></p><?php endif; ?><p class="hist-meta">Order: <strong><?= e($order['order_no']) ?></strong></p><?php if (($order['provider_name'] ?? '') === 'freeunipin' && ($order['fulfillment_status'] ?? '') === 'completed' && !empty($order['provider_reference']) && empty($order['player_id'])): ?><p class="hist-meta">Your code: <strong style="user-select:all;word-break:break-all"><?= e($order['provider_reference']) ?></strong></p><?php endif; ?>
        <?php if (($order['payment_status'] ?? '') === 'paid'): ?><div class="hist-actions"><a href="topup.php?id=<?= (int)$order['service_id'] ?>&amp;reorder=<?= (int)$order['id'] ?>" class="hist-reorder"><i class="fas fa-rotate-right"></i> Reorder same ID</a></div><?php endif; ?><?php if ($qr_url !== ''): ?><div class="hist-qr"><canvas width="168" height="168" data-qr="<?= e($qr_url) ?>" aria-label="Order QR"></canvas><div class="hist-qr-t"><b><?= $status_group === 'completed' ? 'সম্পন্ন অর্ডারের QR' : 'বাতিল অর্ডারের QR' ?></b><span>স্ক্যান করলে এই অর্ডারের স্ট্যাটাস আর প্রমাণ দেখা যাবে।</span><div class="hist-qr-b"><button type="button" data-qr-open="<?= e($qr_url) ?>" data-qr-label="<?= e($order['order_no']) ?>"><i class="fas fa-expand"></i> বড় করো</button><button type="button" data-qr-copy="<?= e($qr_url) ?>"><i class="fas fa-link"></i> লিংক কপি</button></div></div></div><?php endif; ?></div>
        <?php if ($order['status'] === 'completed' && ($order['fulfillment_status'] ?? '') === 'completed' && ($order['payment_status'] ?? '') === 'paid'): ?><div class="hist-review"><?php if (!empty($order['review_id'])): ?><div class="hist-review-box"><div class="flex items-center justify-between gap-2"><span class="text-xs font-bold text-emerald-700">Your review</span><span class="text-amber-500 tracking-wide"><?= str_repeat('★', (int)$order['review_rating']) . str_repeat('☆', 5 - (int)$order['review_rating']) ?></span></div><?php if ($order['review_text'] !== ''): ?><p class="text-xs text-emerald-800 mt-1 break-words"><?= e($order['review_text']) ?></p><?php endif; ?></div><?php else: ?><form method="POST" action="submit-review.php" class="hist-review-form review-form" data-review-form><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><label class="block text-xs font-bold text-violet-800 mb-2">Review this purchase</label><div class="flex gap-1 mb-2" role="radiogroup" aria-label="Rating"><?php for ($star=1;$star<=5;$star++): ?><label class="cursor-pointer"><input type="radio" name="rating" value="<?= $star ?>" <?= $star===5?'checked':'' ?> class="sr-only"><span class="text-xl text-slate-300 hover:text-amber-400 review-star-choice" data-star="<?= $star ?>" aria-hidden="true">★</span></label><?php endfor; ?></div><textarea name="review_text" maxlength="1000" rows="2" placeholder="Write an optional review..." class="w-full rounded-lg px-3 py-2 text-xs mb-2"></textarea><button type="submit" class="btn-glow text-white px-3 py-2 rounded-lg text-xs font-bold">Submit review</button></form><?php endif; ?></div><?php endif; ?>
    </article>
    <?php endforeach; endif; ?>
    </div>
    <p id="history-filter-empty" class="hidden text-center text-xs py-8" style="color:var(--hist-muted)">No orders match this filter.</p>
</section>
<script>
(function(){const buttons=[...document.querySelectorAll('[data-filter]')],cards=[...document.querySelectorAll('[data-status-group]')],empty=document.getElementById('history-filter-empty');buttons.forEach(btn=>btn.addEventListener('click',()=>{buttons.forEach(b=>b.classList.toggle('active',b===btn));const f=btn.dataset.filter;let shown=0;cards.forEach(card=>{const show=f==='all'||card.dataset.statusGroup===f;card.style.display=show?'':'none';if(show)shown++;});if(empty)empty.classList.toggle('hidden',shown>0);}))})();
document.querySelectorAll('[data-review-form]').forEach(function(form){const stars=[...form.querySelectorAll('[data-star]')];function paint(v){stars.forEach(s=>{s.classList.toggle('text-amber-400',Number(s.dataset.star)<=v);s.classList.toggle('text-slate-300',Number(s.dataset.star)>v);});}stars.forEach(s=>s.parentElement.addEventListener('click',()=>paint(Number(s.dataset.star))));const checked=form.querySelector('input:checked');if(checked)paint(Number(checked.value));});
</script>
<div id="qr-modal" role="dialog" aria-modal="true" aria-label="Order QR"><div class="box">
    <canvas id="qr-big" width="520" height="520"></canvas>
    <h5 id="qr-big-t">Order QR</h5><p id="qr-big-u"></p>
    <div class="row"><button type="button" id="qr-big-copy"><i class="fas fa-copy"></i> কপি</button><button type="button" id="qr-big-save"><i class="fas fa-download"></i> সেভ</button><button type="button" id="qr-big-share"><i class="fas fa-share-nodes"></i> শেয়ার</button></div>
    <button type="button" class="close" id="qr-big-close">বন্ধ করো</button>
</div></div>
<script src="assets/qr.js"></script>
<script>
(function(){
    if(!window.SFTQR) return;
    function paint(cv, url, quiet){
        try { var q=SFTQR.encode(url,'M'), c=cv.getContext('2d'); c.fillStyle='#fff'; c.fillRect(0,0,cv.width,cv.height); SFTQR.draw(c,q,0,0,cv.width,{dark:'#000',light:'#fff',quiet:quiet}); } catch(e){}
    }
    document.querySelectorAll('canvas[data-qr]').forEach(function(cv){ paint(cv, cv.getAttribute('data-qr'), 2); });
    var modal=document.getElementById('qr-modal'), big=document.getElementById('qr-big'), cur={url:'',label:''};
    function open(url,label){ cur={url:url,label:label}; paint(big,url,4); document.getElementById('qr-big-t').textContent='অর্ডার '+label; document.getElementById('qr-big-u').textContent=url; modal.classList.add('on'); }
    function close(){ modal.classList.remove('on'); }
    function copy(url,btn){
        function fb(){ window.prompt('লিংক কপি করো:', url); }
        if(navigator.clipboard && navigator.clipboard.writeText){ navigator.clipboard.writeText(url).then(function(){ if(btn){ var t=btn.innerHTML; btn.textContent='কপি হয়েছে ✓'; setTimeout(function(){ btn.innerHTML=t; },1600); } }, fb); } else fb();
    }
    document.addEventListener('click', function(ev){
        var o=ev.target.closest('[data-qr-open]'); if(o){ open(o.getAttribute('data-qr-open'), o.getAttribute('data-qr-label')||''); return; }
        var cvs=ev.target.closest('canvas[data-qr]'); if(cvs){ var b=cvs.parentNode.querySelector('[data-qr-open]'); if(b) open(b.getAttribute('data-qr-open'), b.getAttribute('data-qr-label')||''); return; }
        var c=ev.target.closest('[data-qr-copy]'); if(c){ copy(c.getAttribute('data-qr-copy'), c); }
    });
    document.getElementById('qr-big-close').addEventListener('click', close);
    modal.addEventListener('click', function(ev){ if(ev.target===modal) close(); });
    document.addEventListener('keydown', function(ev){ if(ev.key==='Escape') close(); });
    document.getElementById('qr-big-copy').addEventListener('click', function(){ copy(cur.url, this); });
    document.getElementById('qr-big-save').addEventListener('click', function(){ big.toBlob(function(b){ if(!b) return; var a=document.createElement('a'); a.href=URL.createObjectURL(b); a.download='order-'+cur.label+'-qr.png'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function(){ URL.revokeObjectURL(a.href); },1500); }); });
    document.getElementById('qr-big-share').addEventListener('click', function(){
        if(navigator.share){ navigator.share({title:'অর্ডার '+cur.label, text:'আমার অর্ডারের প্রমাণ:', url:cur.url}).catch(function(){}); } else copy(cur.url, this);
    });
})();
</script>
<?php $hide_site_credit = true; require 'includes/footer.php'; ?>
