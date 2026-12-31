<?php
require 'config.php';

$join_code = trim((string)($_GET['join'] ?? ''));
if (!is_logged_in()) {
    $back = $join_code !== '' ? 'squad.php?join=' . rawurlencode($join_code) : 'squad.php';
    redirect('login.php?redirect=' . rawurlencode($back));
}
$user = get_user();
$uid = (int)$user['id'];

// ---------------- actions (all POST + CSRF) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $squad_id = (int)($_POST['squad_id'] ?? 0);
    $back = $squad_id > 0 ? 'squad.php?id=' . $squad_id : 'squad.php';

    if ($action === 'create') {
        if (!throttle_allowed('squad_create', 5, 3600)) { flash_set('error', 'অনেকবার চেষ্টা হয়েছে। কিছুক্ষণ পর আবার করুন।'); redirect('squad.php'); }
        throttle_hit('squad_create', 3600);
        $r = squad_create($uid, (string)($_POST['name'] ?? ''));
        if ($r['success']) { flash_set('success', 'স্কোয়াড তৈরি হয়েছে! এবার বন্ধুদের ইনভাইট লিংক পাঠান।'); redirect('squad.php?id=' . (int)$r['squad_id']); }
        flash_set('error', $r['message']); redirect('squad.php');
    } elseif ($action === 'join') {
        $r = squad_join($uid, (string)($_POST['code'] ?? ''));
        if ($r['success']) { flash_set('success', !empty($r['already']) ? 'আপনি আগেই এই স্কোয়াডে আছেন।' : 'স্কোয়াডে যোগ দিয়েছেন! 🎉'); redirect('squad.php?id=' . (int)$r['squad_id']); }
        flash_set('error', $r['message']); redirect('squad.php');
    } elseif ($action === 'contribute') {
        $r = squad_contribute($uid, $squad_id, (float)($_POST['amount'] ?? 0), (string)($_POST['request_id'] ?? ''));
        if ($r['success']) flash_set('success', !empty($r['duplicate']) ? 'এই টাকা আগেই যোগ হয়ে গেছে।' : '৳' . number_format((float)$r['amount'], 2) . ' স্কোয়াড ওয়ালেটে যোগ হয়েছে ✅');
        else flash_set('error', $r['message']);
        redirect($back);
    } elseif ($action === 'mode') {
        squad_set_spend_mode($uid, $squad_id, (string)($_POST['mode'] ?? ''));
        flash_set('success', 'সেটিং বদলানো হয়েছে।'); redirect($back);
    } elseif ($action === 'close') {
        $r = squad_close($uid, $squad_id);
        if ($r['success']) { flash_set('success', 'স্কোয়াড বন্ধ হয়েছে। বাকি টাকা সবার ওয়ালেটে ফেরত গেছে।'); redirect('squad.php'); }
        flash_set('error', $r['message']); redirect($back);
    } elseif ($action === 'leave') {
        $r = squad_leave($uid, $squad_id);
        if ($r['success']) { flash_set('success', 'আপনি স্কোয়াড ছেড়েছেন।'); redirect('squad.php'); }
        flash_set('error', $r['message']); redirect($back);
    }
    redirect('squad.php');
}

$view_id = (int)($_GET['id'] ?? 0);
$squad = $view_id > 0 ? squad_get_for_member($view_id, $uid) : null;
$invite_preview = ($join_code !== '' && !$squad) ? squad_get_by_invite($join_code) : null;
$request_id = bin2hex(random_bytes(16));

require 'includes/header.php';
?>
<link rel="stylesheet" href="assets/sft-premium.css?v=7">
<style>
    .sq-hero { position:relative; overflow:hidden; border-radius:26px; padding:20px 18px; color:#fff;
        background:linear-gradient(135deg,#7c3aed,#c026d3 55%,#db2777); box-shadow:0 26px 46px -24px rgba(124,58,237,.7); }
    .sq-card { background:#fff; border:1px solid rgba(124,58,237,.12); border-radius:20px; padding:14px; box-shadow:0 14px 30px -26px rgba(15,23,42,.5); }
    .sq-chip { padding:6px 12px; border-radius:999px; border:1px solid #e9d5ff; background:#faf5ff; color:#7c3aed; font-size:12px; font-weight:800; }
    html[data-theme="dark"] .sq-card { background:#111c19; border-color:rgba(255,255,255,.08); }
</style>
<section class="animate-fade-in">

<?php if ($invite_preview): /* ---------- someone opened an invite link ---------- */ ?>
    <div class="sq-hero mb-4 text-center">
        <i class="fas fa-people-group text-3xl mb-2"></i>
        <p class="text-xs uppercase tracking-wide" style="color:rgba(255,255,255,.8);">স্কোয়াডে ইনভাইট</p>
        <p class="font-display font-bold text-xl mt-1"><?= e($invite_preview['name']) ?></p>
        <p class="text-xs mt-1" style="color:rgba(255,255,255,.85);"><?= e(social_first_name((string)$invite_preview['owner_name'])) ?> আপনাকে ডেকেছে · <?= (int)$invite_preview['member_count'] ?>/<?= (int)SQUAD_MAX_MEMBERS ?> জন</p>
    </div>
    <?php if ($invite_preview['status'] !== 'active'): ?>
        <div class="sq-card text-center text-sm text-slate-500">এই স্কোয়াড বন্ধ হয়ে গেছে।</div>
    <?php else: ?>
        <div class="sq-card text-center">
            <p class="text-sm text-slate-600 mb-3">যোগ দিলে আপনি স্কোয়াডের শেয়ার্ড ওয়ালেটে টাকা দিতে পারবেন, আর টিমের ওয়ালেট থেকে টপ-আপও কিনতে পারবেন। কে কত দিল আর কে কী কিনল, সবাই দেখতে পাবে।</p>
            <form method="POST"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="join"><input type="hidden" name="code" value="<?= e($invite_preview['invite_code']) ?>">
                <button type="submit" class="w-full btn-glow text-slate-800 py-3 rounded-xl font-bold text-sm"><i class="fas fa-user-plus mr-1"></i> স্কোয়াডে যোগ দিন</button></form>
        </div>
    <?php endif; ?>

<?php elseif ($join_code !== ''): ?>
    <div class="sq-card text-center"><i class="fas fa-circle-exclamation text-4xl text-rose-400 mb-2"></i><p class="font-bold text-slate-700">ইনভাইট লিংকটি সঠিক নয়</p><a href="squad.php" class="text-sm font-bold text-violet-600 no-underline">← আমার স্কোয়াড</a></div>

<?php elseif ($squad): /* ---------- squad detail ---------- */
    $members = squad_members_with_totals((int)$squad['id']);
    $feed = squad_feed((int)$squad['id']);
    $invite_link = rtrim(SITE_URL, '/') . '/squad.php?join=' . rawurlencode((string)$squad['invite_code']);
    $is_owner = $squad['role'] === 'owner';
    $active = $squad['status'] === 'active';
    $share_msg = '"' . $squad['name'] . '" স্কোয়াডে আমাদের টপ-আপ ওয়ালেটে জয়েন কর! সবাই মিলে টাকা জমিয়ে ডায়মন্ড কিনব 💎 ' . $invite_link;
?>
    <a href="squad.php" class="text-xs font-bold text-violet-600 no-underline">← আমার স্কোয়াড</a>
    <div class="sq-hero mt-2 mb-4">
        <p class="text-[11px] uppercase tracking-wide" style="color:rgba(255,255,255,.8);"><i class="fas fa-people-group mr-1"></i> স্কোয়াড ওয়ালেট<?= $active ? '' : ' · বন্ধ' ?></p>
        <p class="font-display font-bold text-xl mt-0.5"><?= e($squad['name']) ?></p>
        <p class="font-display font-extrabold text-3xl mt-3 js-currency-money" data-bdt="<?= e((string)$squad['balance']) ?>">৳<?= number_format((float)$squad['balance'], 2) ?></p>
        <p class="text-[11px] mt-1" style="color:rgba(255,255,255,.8);"><?= count($members) ?>/<?= (int)SQUAD_MAX_MEMBERS ?> জন সদস্য · মালিক: <?= e(social_first_name((string)$squad['owner_name'])) ?></p>
        <div class="sq-avs"><?php foreach (array_slice($members, 0, 6) as $mm): ?><i><?= e(mb_strtoupper(mb_substr((string)$mm['name'], 0, 1))) ?></i><?php endforeach; ?></div>
        <div class="pm-stats" style="grid-template-columns:repeat(2,1fr);">
            <div class="pm-stat"><b class="js-currency-money" data-bdt="<?= e((string)array_sum(array_map(function ($x) { return (float)$x['contributed']; }, $members))) ?>"></b><span>মোট জমা</span></div>
            <div class="pm-stat"><b class="js-currency-money" data-bdt="<?= e((string)array_sum(array_map(function ($x) { return (float)$x['spent']; }, $members))) ?>"></b><span>মোট খরচ</span></div>
        </div>
    </div>

    <?php if ($active): ?>
    <div class="sq-card mb-3">
        <p class="text-xs font-extrabold text-slate-500 uppercase tracking-wide mb-2"><i class="fas fa-circle-plus text-violet-500 mr-1"></i> টাকা যোগ করুন (আপনার ওয়ালেট থেকে)</p>
        <form method="POST" onsubmit="return sqConfirm(this);">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="contribute"><input type="hidden" name="squad_id" value="<?= (int)$squad['id'] ?>"><input type="hidden" name="request_id" value="<?= e($request_id) ?>">
            <div class="flex gap-1.5 mb-2"><?php foreach ([100, 200, 500, 1000] as $q): ?><button type="button" class="sq-chip" onclick="document.getElementById('sq-amount').value=<?= $q ?>">৳<?= $q ?></button><?php endforeach; ?></div>
            <div class="flex gap-2">
                <input type="number" id="sq-amount" name="amount" min="<?= (int)SQUAD_MIN_CONTRIBUTION ?>" max="<?= (int)SQUAD_MAX_CONTRIBUTION ?>" step="1" required placeholder="পরিমাণ (৳)" class="flex-1 min-w-0 px-3 py-2.5 rounded-xl border border-slate-200 text-sm font-bold">
                <button type="submit" class="px-5 rounded-xl text-white text-sm font-bold" style="background:linear-gradient(135deg,#7c3aed,#c026d3);">যোগ করুন</button>
            </div>
            <p class="text-[10px] text-slate-400 mt-1.5">আপনার ওয়ালেটে আছে: ৳<?= number_format((float)$user['balance'], 2) ?> · <a href="add-money.php" class="font-bold text-violet-600 no-underline">Add Money</a>. যোগ করা টাকা স্কোয়াড বন্ধ না হওয়া পর্যন্ত স্কোয়াডের থাকে।</p>
        </form>
    </div>

    <div class="sq-card mb-3">
        <p class="text-xs font-extrabold text-slate-500 uppercase tracking-wide mb-2"><i class="fas fa-bolt text-amber-500 mr-1"></i> স্কোয়াডের টাকায় কিনুন</p>
        <p class="text-xs text-slate-600 mb-2">যেকোনো গেম খুলে প্যাকেজ বাছুন, তারপর Payment-এ <b>"Squad Wallet"</b> সিলেক্ট করুন।<?= $squad['spend_mode'] === 'owner' ? ' <span class="text-amber-600 font-bold">(এখন শুধু মালিক কিনতে পারে)</span>' : '' ?></p>
        <a href="index.php" class="block text-center btn-glow text-slate-800 py-2.5 rounded-xl font-bold text-sm no-underline"><i class="fas fa-gamepad mr-1"></i> গেম বেছে নিন</a>
    </div>

    <div class="sq-card mb-3">
        <p class="text-xs font-extrabold text-slate-500 uppercase tracking-wide mb-2"><i class="fas fa-link text-sky-500 mr-1"></i> বন্ধুদের ইনভাইট করুন</p>
        <div class="flex gap-1.5"><input type="text" readonly value="<?= e($invite_link) ?>" class="flex-1 min-w-0 border border-violet-200 bg-white rounded-lg px-2.5 py-2 text-[11px]" onclick="this.select()"><button type="button" class="px-3 rounded-lg bg-violet-600 text-white text-xs font-bold" onclick="sqCopy(this, <?= e(json_encode($invite_link)) ?>)">Copy</button></div>
        <div class="flex gap-1.5 mt-1.5">
            <a href="https://wa.me/?text=<?= e(rawurlencode($share_msg)) ?>" target="_blank" rel="noopener" class="flex-1 text-center py-2 rounded-lg text-[11px] font-bold text-white no-underline" style="background:#25d366;"><i class="fab fa-whatsapp mr-1"></i>WhatsApp</a>
            <a href="fb-messenger://share/?link=<?= e(rawurlencode($invite_link)) ?>" class="flex-1 text-center py-2 rounded-lg text-[11px] font-bold text-white no-underline" style="background:#0084ff;"><i class="fab fa-facebook-messenger mr-1"></i>Messenger</a>
        </div>
    </div>
    <?php endif; ?>

    <div class="sq-card mb-3">
        <p class="text-xs font-extrabold text-slate-500 uppercase tracking-wide mb-2"><i class="fas fa-users text-emerald-500 mr-1"></i> কে কত দিল</p>
        <?php $max_c = 0.0; foreach ($members as $m) { $max_c = max($max_c, (float)$m['contributed']); } $mi = 0; ?>
        <?php foreach ($members as $m): $mi++; $pct = $max_c > 0 ? max(4, round(((float)$m['contributed'] / $max_c) * 100)) : 0; $medal = [1 => '🥇', 2 => '🥈', 3 => '🥉'][$mi] ?? ''; ?>
        <div class="sq-mem">
            <span class="sq-medal"><?= $max_c > 0 ? $medal : '' ?></span>
            <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-white text-sm flex-shrink-0" style="background:linear-gradient(145deg,#4f46e5,#c026d3);"><?= e(mb_strtoupper(mb_substr((string)$m['name'], 0, 1))) ?></div>
            <div class="min-w-0 flex-1"><p class="text-sm font-bold text-slate-800 truncate"><?= e($m['name']) ?><?= $m['role'] === 'owner' ? ' <span class="text-[9px] font-bold text-violet-600 bg-violet-50 px-1.5 py-0.5 rounded-full ml-1">OWNER</span>' : '' ?></p>
                <p class="text-[10px] text-slate-400">খরচ করেছে ৳<?= number_format((float)$m['spent'], 2) ?></p>
                <div class="sq-bar"><i style="width:<?= (int)$pct ?>%"></i></div></div>
            <p class="font-display font-bold text-sm text-emerald-600">৳<?= number_format((float)$m['contributed'], 2) ?></p>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="sq-card mb-3">
        <p class="text-xs font-extrabold text-slate-500 uppercase tracking-wide mb-2"><i class="fas fa-list-ul text-slate-400 mr-1"></i> হিসাবের খাতা</p>
        <?php if (empty($feed)): ?><p class="text-xs text-slate-400 py-2">এখনো কোনো লেনদেন নেই।</p><?php endif; ?>
        <?php foreach ($feed as $f):
            $who = social_first_name((string)($f['user_name'] ?? ''));
            $amt = (float)$f['amount'];
            switch ($f['type']) {
                case 'contribute': $ic = 'fa-arrow-down text-emerald-500'; $tx = $who . ' টাকা যোগ করেছে'; break;
                case 'purchase':   $ic = 'fa-bolt text-amber-500';          $tx = $who . ' কিনেছে: ' . $f['note']; break;
                case 'refund':     $ic = 'fa-rotate-left text-sky-500';     $tx = 'ফেরত এসেছে: ' . $f['note']; break;
                case 'payout':     $ic = 'fa-hand-holding-dollar text-violet-500'; $tx = $who . '-এর ভাগ ফেরত গেছে'; break;
                default:           $ic = 'fa-circle text-slate-300';        $tx = (string)$f['note'];
            }
        ?>
        <div class="flex items-start gap-2.5 py-2 border-b border-slate-100 last:border-0">
            <i class="fas <?= $ic ?> mt-1 text-sm w-4 text-center"></i>
            <div class="min-w-0 flex-1"><p class="text-xs text-slate-700 leading-snug"><?= e($tx) ?></p><p class="text-[10px] text-slate-400"><?= date('d M, h:i A', strtotime((string)$f['created_at'])) ?></p></div>
            <p class="font-bold text-xs <?= $amt >= 0 ? 'text-emerald-600' : 'text-rose-500' ?> whitespace-nowrap"><?= $amt >= 0 ? '+' : '−' ?>৳<?= number_format(abs($amt), 2) ?></p>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ($active): ?>
    <div class="sq-card mb-6">
        <?php if ($is_owner): ?>
            <p class="text-xs font-extrabold text-slate-500 uppercase tracking-wide mb-2"><i class="fas fa-gear mr-1"></i> মালিকের সেটিংস</p>
            <form method="POST" class="mb-3">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="mode"><input type="hidden" name="squad_id" value="<?= (int)$squad['id'] ?>">
                <label class="block text-xs font-bold text-slate-600 mb-1">স্কোয়াডের টাকা কে খরচ করতে পারবে?</label>
                <div class="flex gap-2">
                    <select name="mode" class="flex-1 px-3 py-2 rounded-xl border border-slate-200 text-sm font-semibold">
                        <option value="everyone" <?= $squad['spend_mode'] === 'everyone' ? 'selected' : '' ?>>টিমের সবাই</option>
                        <option value="owner" <?= $squad['spend_mode'] === 'owner' ? 'selected' : '' ?>>শুধু মালিক</option>
                    </select>
                    <button type="submit" class="px-4 rounded-xl bg-slate-800 text-white text-xs font-bold">সেভ</button>
                </div>
            </form>
            <form method="POST" onsubmit="return confirm('স্কোয়াড বন্ধ করলে বাকি টাকা সবার দেওয়া টাকার অনুপাতে ওয়ালেটে ফেরত যাবে, আর স্কোয়াডটি আর চালু করা যাবে না। নিশ্চিত?');">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="close"><input type="hidden" name="squad_id" value="<?= (int)$squad['id'] ?>">
                <button type="submit" class="w-full py-2.5 rounded-xl border-2 border-rose-200 text-rose-600 text-sm font-bold bg-rose-50">স্কোয়াড বন্ধ করে টাকা ভাগ করুন</button>
            </form>
        <?php else: ?>
            <form method="POST" onsubmit="return confirm('স্কোয়াড ছাড়বেন?');">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="leave"><input type="hidden" name="squad_id" value="<?= (int)$squad['id'] ?>">
                <button type="submit" class="w-full py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm font-bold">স্কোয়াড ছাড়ুন</button>
                <p class="text-[10px] text-slate-400 mt-1.5">টাকা যোগ করে থাকলে ছাড়া যাবে না; মালিক স্কোয়াড বন্ধ করলে আপনার ভাগ ফেরত পাবেন।</p>
            </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>

<?php else: /* ---------- list + create ---------- */
    $mine = squad_list_for_user($uid);
?>
    <div class="section-heading">
        <div><span class="eyebrow">টিমের জন্য</span><h3>স্কোয়াড ওয়ালেট</h3></div>
        <span class="heading-icon"><i class="fas fa-people-group"></i></span>
    </div>
    <div class="sq-card mb-4 text-xs text-slate-600 leading-relaxed">চার বন্ধু মিলে একটা শেয়ার্ড ওয়ালেট বানান। সবাই কিছু কিছু টাকা দেবে, আর টিমের যে কেউ সেই টাকা থেকে ডায়মন্ড কিনতে পারবে। কে কত দিল আর কে কী কিনল, সব সবাই দেখতে পাবে।</div>

    <?php if (!empty($mine)): ?>
    <div class="space-y-2.5 mb-5">
        <?php foreach ($mine as $s): ?>
        <a href="squad.php?id=<?= (int)$s['id'] ?>" class="sq-card flex items-center gap-3 no-underline">
            <div class="w-11 h-11 rounded-2xl flex items-center justify-center text-white flex-shrink-0" style="background:linear-gradient(135deg,#7c3aed,#db2777);"><i class="fas fa-people-group"></i></div>
            <div class="min-w-0 flex-1"><p class="font-bold text-sm text-slate-800 truncate"><?= e($s['name']) ?></p><p class="text-[11px] text-slate-400"><?= (int)$s['member_count'] ?> জন · <?= $s['role'] === 'owner' ? 'আপনি মালিক' : 'সদস্য' ?></p></div>
            <p class="font-display font-bold text-sm text-violet-600">৳<?= number_format((float)$s['balance'], 2) ?></p>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="sq-card mb-6">
        <p class="text-xs font-extrabold text-slate-500 uppercase tracking-wide mb-2"><i class="fas fa-plus text-violet-500 mr-1"></i> নতুন স্কোয়াড বানান</p>
        <form method="POST" class="flex gap-2">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create">
            <input type="text" name="name" minlength="3" maxlength="40" required placeholder="যেমন: Rafi's Squad" class="flex-1 min-w-0 px-3 py-2.5 rounded-xl border border-slate-200 text-sm font-semibold">
            <button type="submit" class="px-5 rounded-xl text-white text-sm font-bold" style="background:linear-gradient(135deg,#7c3aed,#c026d3);">বানান</button>
        </form>
    </div>
<?php endif; ?>
</section>
<script>
function sqCopy(btn, text) {
    function done(ok) { btn.textContent = ok ? 'Copied!' : 'Hold to copy'; setTimeout(function () { btn.textContent = 'Copy'; }, 1800); }
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(function () { done(true); }, function () { done(false); }); }
    else { var i = btn.previousElementSibling; i.select(); try { done(document.execCommand('copy')); } catch (e) { done(false); } }
}
function sqConfirm(form) {
    var a = parseFloat(form.amount.value || '0');
    if (!(a > 0)) return false;
    return confirm('৳' + a.toFixed(2) + ' আপনার ওয়ালেট থেকে স্কোয়াড ওয়ালেটে যাবে। স্কোয়াড বন্ধ না হওয়া পর্যন্ত এটা ফেরত নেওয়া যাবে না। নিশ্চিত?');
}
</script>
<?php require 'includes/footer.php'; ?>
