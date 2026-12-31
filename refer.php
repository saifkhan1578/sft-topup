<?php
require 'config.php';
require_login();

$user = get_user();
$code = ensure_user_referral_code((int)$user['id']);
$link = referral_link($code);
$stats = referral_stats((int)$user['id']);
$referrer_bonus = (float)get_setting('referral_bonus_referrer', '20');
$referred_bonus = (float)get_setting('referral_bonus_referred', '20');
$site_name = get_setting('site_name', 'SFT TOPUP');

require 'includes/header.php';
?>
<link rel="stylesheet" href="assets/sft-premium.css?v=9">
<section class="ref-page animate-fade-in">
    <div class="ref-hero">
        <div class="ref-hero-content">
            <span class="ref-kicker"><i class="fas fa-user-group"></i> INVITE · EARN · REPEAT</span>
            <h1 class="ref-title">বন্ধুকে ডাকো,<br>দুজনেই বোনাস পাও</h1>
            <p class="ref-sub">তোমার invite link শেয়ার করো। বন্ধু প্রথম top-up সম্পন্ন করলেই reward দুজনের wallet-এ যোগ হবে।</p>
            <div class="ref-bonus-row">
                <div class="ref-bonus"><small><i class="fas fa-star mr-1"></i> তোমার reward</small><b><?= e(money($referrer_bonus)) ?></b></div>
                <div class="ref-bonus"><small><i class="fas fa-gift mr-1"></i> বন্ধুর reward</small><b><?= e(money($referred_bonus)) ?></b></div>
            </div>
            <label class="ref-link-label" for="ref-link-input"><span>তোমার personal invite link</span><span><i class="fas fa-lock"></i> নিরাপদ লিংক</span></label>
            <div class="ref-link-box">
                <input type="text" readonly id="ref-link-input" value="<?= e($link) ?>" aria-label="Referral link" onclick="this.select()">
                <button type="button" class="ref-copy-btn" id="ref-copy-btn" onclick="copyRefLink()"><i class="fas fa-copy"></i> Copy</button>
            </div>
            <button type="button" onclick="shareRefLink()" class="ref-share-btn"><i class="fas fa-share-nodes mr-1"></i> বন্ধুদের সঙ্গে শেয়ার করো</button>
        </div>
    </div>

    <div class="ref-stats" aria-label="Referral stats">
        <div class="ref-stat"><span class="ref-stat-icon"><i class="fas fa-user-plus"></i></span><span><b><?= (int)$stats['total'] ?></b><span>মোট invite</span></span></div>
        <div class="ref-stat"><span class="ref-stat-icon"><i class="fas fa-circle-check"></i></span><span><b><?= (int)$stats['converted'] ?></b><span>বোনাস পাওয়া বন্ধু</span></span></div>
    </div>

    <div class="ref-steps">
        <h2 class="ref-steps-title">মাত্র ৩ ধাপে শুরু</h2>
        <div class="ref-steps-grid">
            <div class="ref-step"><span class="ref-step-no">১</span><span>তোমার লিংক বন্ধুকে পাঠাও</span></div>
            <div class="ref-step"><span class="ref-step-no">২</span><span>বন্ধু লিংক দিয়ে account খোলে</span></div>
            <div class="ref-step"><span class="ref-step-no">৩</span><span>প্রথম top-up হলেই reward</span></div>
        </div>
    </div>

    <div class="ref-panel">
        <div class="ref-panel-head">
            <div><h2 class="ref-panel-title"><i class="fas fa-users mr-1" style="color:#10b981"></i> তোমার invite করা বন্ধুরা</h2><p class="ref-panel-sub">কারা যোগ দিয়েছে আর reward পেয়েছে—এখানে দেখো</p></div>
            <span class="ref-live">LIVE</span>
        </div>
        <?php if (empty($stats['list'])): ?>
        <div class="ref-empty"><span class="ref-empty-icon"><i class="fas fa-user-plus"></i></span><b>এখনো কোনো বন্ধু যোগ দেয়নি</b><p>উপরে থাকা লিংকটি শেয়ার করলেই তোমার invite list তৈরি হবে।</p></div>
        <?php else: foreach ($stats['list'] as $r): ?>
        <div class="ref-row">
            <span class="ref-avatar"><?= e(mb_strtoupper(mb_substr((string)$r['name'], 0, 1))) ?></span>
            <span class="ref-row-name"><span class="ref-person-name"><?= e($r['name']) ?></span><span class="ref-row-date">যোগ দিয়েছেন <?= date('d M Y', strtotime((string)$r['created_at'])) ?></span></span>
            <?php if ((int)$r['referral_bonus_awarded'] === 1): ?><span class="ref-status done"><i class="fas fa-check mr-1"></i>বোনাস পেয়েছে</span><?php else: ?><span class="ref-status pending">অপেক্ষায়</span><?php endif; ?>
        </div>
        <?php endforeach; endif; ?>
    </div>
</section>
<script>
function copyRefLink(){
    var input=document.getElementById('ref-link-input'),btn=document.getElementById('ref-copy-btn');
    if(!input)return;
    function finish(ok){
        if(btn){btn.innerHTML=ok?'<i class="fas fa-check"></i> কপি হয়েছে':'আবার চেষ্টা করুন';if(ok){setTimeout(function(){btn.innerHTML='<i class="fas fa-copy"></i> Copy';},1500);}}
        if(!ok){input.focus();input.select();}
    }
    function fallback(){input.focus();input.select();try{finish(document.execCommand('copy'));}catch(e){finish(false);}}
    if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(input.value).then(function(){finish(true);}).catch(fallback);}else fallback();
}
function shareRefLink(){
    var input=document.getElementById('ref-link-input');if(!input)return;
    var link=input.value,text='SFT TOPUP-এ join করে প্রথম top-up-এ bonus পাও—আমার invite link: '+link;
    if(navigator.share){navigator.share({title:<?= json_encode($site_name, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,text:text,url:link}).catch(function(){});}else copyRefLink();
}
</script>
<?php require 'includes/footer.php'; ?>
