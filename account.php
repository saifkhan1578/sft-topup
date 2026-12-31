<?php
require 'config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'update_avatar') {
    verify_csrf();
    $is_ajax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
    $current_user = get_user();
    $avatar = upload_profile_image('avatar');

    $result = ['success' => false, 'message' => 'No file was uploaded.'];
    if ($avatar === false) {
        $result['message'] = 'Please upload a valid JPG, PNG, or WebP image up to 5 MB.';
    } elseif ($avatar !== null) {
        $stmt = db()->prepare('UPDATE users SET avatar_url = ? WHERE id = ?');
        $stmt->execute([$avatar, $current_user['id']]);
        delete_uploaded_image($current_user['avatar_url'] ?? null);
        $result = [
            'success' => true,
            'message' => 'Profile photo updated successfully.',
            'avatar_url' => image_url($avatar),
        ];
    }

    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    flash_set($result['success'] ? 'success' : 'error', $result['message']);
    redirect('account.php');
}

$user = get_user();
if (!$user) { unset($_SESSION['user_id']); redirect('login.php'); }
$completed_totals = get_completed_order_totals((int)$user['id']);
try { district_close_finished_weeks(); } catch (Throwable $e) { /* never block the page */ }
$avatar_url = !empty($user['avatar_url']) ? image_url($user['avatar_url']) : null;
$initial = mb_strtoupper(mb_substr((string)$user['name'], 0, 1));

$show_welcome = !empty($_SESSION['show_login_welcome']);
unset($_SESSION['show_login_welcome']);
$welcome_site_name = get_setting('site_name', 'SFT TOPUP');

require 'includes/header.php';
?>

<?php if ($show_welcome): ?>
<div id="welcome-splash" class="welcome-splash">
    <div class="welcome-splash-glow"></div>
    <div class="welcome-splash-rays"></div>
    <i class="fas fa-gem welcome-splash-gem welcome-splash-gem-1"></i>
    <i class="fas fa-gem welcome-splash-gem welcome-splash-gem-2"></i>
    <i class="fas fa-gem welcome-splash-gem welcome-splash-gem-3"></i>
    <div class="welcome-splash-badge">
        <i class="fas fa-check"></i>
    </div>
    <h1 class="welcome-splash-title"><?= e($welcome_site_name) ?></h1>
    <p class="welcome-splash-sub">Welcome back, <?= e($user['name']) ?>!</p>
</div>
<style>
.welcome-splash{position:fixed;inset:0;z-index:9999;display:flex;flex-direction:column;align-items:center;justify-content:center;
    background:radial-gradient(70% 60% at 50% 30%,#0a3b30 0%,#06231d 55%,#04120e 100%);
    animation:welcomeFadeOut .5s ease 1.5s forwards;overflow:hidden;}
.welcome-splash-glow{position:absolute;width:340px;height:340px;border-radius:50%;
    background:radial-gradient(circle,rgba(52,211,153,.45),transparent 68%);
    animation:welcomePulse 1.8s ease-in-out infinite;}
.welcome-splash-rays{position:absolute;inset:-20%;
    background:conic-gradient(from 0deg,transparent 0 10deg,rgba(251,191,36,.10) 12deg 16deg,transparent 18deg 40deg);
    animation:welcomeSpin 6s linear infinite;}
.welcome-splash-gem{position:absolute;color:rgba(251,191,36,.85);filter:drop-shadow(0 0 10px rgba(251,191,36,.6));animation:welcomeFloat 2.6s ease-in-out infinite;}
.welcome-splash-gem-1{top:22%;left:20%;font-size:18px;animation-delay:0s;}
.welcome-splash-gem-2{top:30%;right:18%;font-size:13px;animation-delay:.6s;}
.welcome-splash-gem-3{bottom:24%;left:30%;font-size:11px;animation-delay:1.2s;}
.welcome-splash-badge{position:relative;width:84px;height:84px;border-radius:50%;display:flex;align-items:center;justify-content:center;
    background:linear-gradient(135deg,#6ee7b7,#10b981 55%,#047857);color:#fff;font-size:34px;margin-bottom:18px;
    box-shadow:0 0 0 6px rgba(16,185,129,.18),0 20px 40px -14px rgba(4,120,87,.7);
    animation:welcomePop .55s cubic-bezier(.34,1.56,.64,1) both;}
.welcome-splash-title{position:relative;font-family:'Sora',sans-serif;font-weight:800;font-size:26px;letter-spacing:.02em;
    background:linear-gradient(135deg,#fde68a,#fbbf24 55%,#f59e0b);-webkit-background-clip:text;background-clip:text;color:transparent;
    animation:welcomeFadeUp .5s ease .15s both;}
.welcome-splash-sub{position:relative;color:rgba(255,255,255,.75);font-size:13px;margin-top:6px;animation:welcomeFadeUp .5s ease .3s both;}
@keyframes welcomePop{0%{transform:scale(.4);opacity:0;}100%{transform:scale(1);opacity:1;}}
@keyframes welcomeFadeUp{from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);}}
@keyframes welcomePulse{0%,100%{transform:scale(1);opacity:.7;}50%{transform:scale(1.15);opacity:1;}}
@keyframes welcomeSpin{to{transform:rotate(360deg);}}
@keyframes welcomeFloat{0%,100%{transform:translateY(0);}50%{transform:translateY(-10px);}}
@keyframes welcomeFadeOut{to{opacity:0;visibility:hidden;pointer-events:none;}}
@media (prefers-reduced-motion: reduce){.welcome-splash,.welcome-splash *{animation-duration:.01ms !important;}}
</style>
<script>setTimeout(function(){var el=document.getElementById('welcome-splash');if(el)el.remove();},1900);</script>
<?php endif; ?>

<?php
if (!function_exists('ax_ic')) {
    // Thin line icons (1.6px stroke)
    function ax_ic(string $n): string {
        static $p = [
            'bag'     => '<path d="M5 8h14l-1 12H6L5 8z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
            'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'spin'    => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2"/><path d="M12 3v7M12 14v7M3 12h7M14 12h7M5.6 5.6l4.9 4.9M13.5 13.5l4.9 4.9M18.4 5.6l-4.9 4.9M10.5 13.5l-4.9 4.9"/>',
            'gift'    => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
            'plus'    => '<path d="M12 5v14M5 12h14"/>',
            'arrow'   => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'chev'    => '<path d="M9 6l6 6-6 6"/>',
            'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
            'headset' => '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/><path d="M19 20c0 1.4-2 2-5 2"/>',
            'logout'  => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
            'camera'  => '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="3.5"/>',
            'star'    => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
            'wave'    => '<path class="w1" d="M5 12.5a10 10 0 0 1 14 0"/><path class="w2" d="M8 15.5a6 6 0 0 1 8 0"/><circle class="w3" cx="12" cy="18.5" r=".8"/>',
            'userplus'=> '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M19 8v6M16 11h6"/>',
            'heart'   => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21.2l7.8-7.7 1-1.1a5.5 5.5 0 0 0 0-7.8z"/>',
            'idcard'  => '<rect x="3" y="5" width="18" height="14" rx="2.5"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.5-1.5 1.7-2 3-2s2.5.5 3 2M15 10h3M15 14h3"/>',
            'sparkle' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 16v4M17 18h4"/>',
            'squad'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20c0-2.8-1.6-4.8-4-5.6"/>',
            'link'    => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
            'award'   => '<circle cx="12" cy="9" r="6"/><path d="M8.5 14.5L7 21l5-3 5 3-1.5-6.5"/>',
            'wallet'  => '<rect x="3" y="6" width="18" height="14" rx="3"/><path d="M3 10h18M16.5 15h1.5M6 6l9-3 2 3"/>',
            'check'   => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 9.5"/>',
            'chart'   => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
            'key'     => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3"/>',
            'trophy'  => '<path d="M8 4h8v6a4 4 0 0 1-8 0V4z"/><path d="M8 6H4v2a3 3 0 0 0 4 2.8M16 6h4v2a3 3 0 0 1-4 2.8M12 14v4M8.5 21h7M10 18h4"/>',
        ];
        return '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
    }
}
// List row: coloured icon + title + subtitle + chevron
function ax_row(string $href, string $tone, string $icon, string $title, string $sub, string $extra = ''): string {
    return '<a href="' . $href . '" class="sx-row t-' . $tone . '"><span class="ic">' . ax_ic($icon) . '</span><span class="tx"><b>' . $title . '</b><small>' . $sub . '</small></span>' . $extra . '<span class="go">' . ax_ic('chev') . '</span></a>';
}
$fs = user_free_spins((int)$user['id']);
?>
<style>
/* =====================  ACCOUNT — dark metal · cyan glow · live card  ===================== */
#sx { --cy:#37d8f8; --cy2:#9aeeff; --ln:rgba(255,255,255,.09); --tx:#f3f6f8; --mut:#8e9aa2;
      position:relative; isolation:isolate; overflow:hidden; margin:-12px -12px 0; padding:20px 14px 30px; color:var(--tx);
      background:linear-gradient(128deg,#2a3136 0%,#14181b 22%,#20262a 22.2%,#0e1113 50%,#252b2f 50.2%,#13171a 76%,#20262a 76.2%,#0b0d0f 100%); }
#sx *, #sx *::before, #sx *::after { box-sizing:border-box; }
#sx svg { display:block; }
#sx a { text-decoration:none; color:inherit; }
#sx::before { content:''; position:absolute; inset:0; z-index:-1; pointer-events:none; background:repeating-linear-gradient(90deg,rgba(255,255,255,.012) 0 1px,transparent 1px 4px); }
#sx .sx-neon { position:absolute; z-index:-1; height:2px; border-radius:2px; pointer-events:none; background:linear-gradient(90deg,transparent,var(--cy2),var(--cy)); box-shadow:0 0 6px rgba(55,216,248,.5); animation:sxNeon 3.2s ease-in-out infinite; }
#sx .n1 { width:140px; top:60px; right:-34px; transform:rotate(-38deg); }
#sx .n2 { width:100px; top:330px; left:-40px; transform:rotate(40deg); animation-delay:1.1s; }
#sx .n3 { width:120px; top:760px; right:-40px; transform:rotate(-40deg); animation-delay:2s; }
@keyframes sxNeon { 0%,100%{opacity:.35} 50%{opacity:1} }
@keyframes sxRise { to { opacity:1; transform:none; } }
@keyframes sxSpin { to { transform:rotate(360deg); } }
@keyframes sxShine { 0%{transform:translateX(-160%) skewX(-22deg);} 55%,100%{transform:translateX(650%) skewX(-22deg);} }
@keyframes sxDrift1 { 0%,100%{transform:translate(0,0) scale(1);} 50%{transform:translate(38%,18%) scale(1.25);} }
@keyframes sxDrift2 { 0%,100%{transform:translate(0,0) scale(1.1);} 50%{transform:translate(-40%,-16%) scale(.9);} }
@keyframes sxWave { 0%,100%{opacity:.25} 50%{opacity:1} }
@keyframes sxText { to { background-position:200% 0; } }
@keyframes sxPulse { 0%,100%{box-shadow:0 0 0 0 rgba(55,216,248,.5), 0 0 12px rgba(55,216,248,.35);} 50%{box-shadow:0 0 0 7px rgba(55,216,248,0), 0 0 18px rgba(55,216,248,.55);} }
@keyframes sxPop { 50% { transform:scale(1.12); } }
#sx .rv { opacity:0; transform:translateY(12px); animation:sxRise .5s cubic-bezier(.2,.7,.2,1) forwards; animation-delay:calc(var(--i,0) * 60ms); }

/* identity */
.sx-id { display:flex; align-items:center; gap:14px; padding:0 2px 16px; }
.sx-avwrap { position:relative; flex-shrink:0; }
.sx-ring { position:relative; width:74px; height:74px; border-radius:50%; padding:2px; overflow:hidden; }
.sx-ring::before { content:''; position:absolute; inset:-50%; background:conic-gradient(from 0deg,var(--cy),transparent 35%,#0b6f86 60%,var(--cy2) 80%,var(--cy)); animation:sxSpin 5s linear infinite; }
.sx-avatar { position:relative; width:100%; height:100%; border-radius:50%; overflow:hidden; display:flex; align-items:center; justify-content:center; font-family:'Sora',sans-serif; font-weight:600; font-size:29px; color:#fff; background:#05070a; }
.sx-avatar img { width:100%; height:100%; object-fit:cover; }
.sx-cam { position:absolute; right:-2px; bottom:0; width:24px; height:24px; border-radius:50%; display:grid; place-items:center; cursor:pointer; color:#04161b; font-size:13px; background:var(--cy); border:2px solid #0c0f11; z-index:3; }
.sx-who { min-width:0; flex:1; }
.sx-hi { font-size:10.5px; font-weight:400; letter-spacing:.3em; text-transform:uppercase; color:#aab5bb; }
.sx-name { font-family:'Sora',sans-serif; font-weight:600; font-size:23px; line-height:1.2; color:#fff; margin-top:2px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.sx-mail { font-size:12px; color:var(--mut); margin-top:2px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.sx-since { display:inline-flex; align-items:center; gap:7px; margin-top:8px; padding:4px 12px 4px 9px; border-radius:999px; font-size:10.5px; font-weight:500; letter-spacing:.08em; color:#d8e3e8; background:rgba(0,0,0,.45); border:1px solid rgba(55,216,248,.35); }
.sx-since svg { color:var(--cy); font-size:13px; }

/* Wallet card — static glass gradients avoid Android scroll/compositor flicker. */
.sx-cardwrap { position:relative; border-radius:26px; padding:1.5px; overflow:hidden; margin-bottom:14px; }
.sx-cardwrap::before { content:''; position:absolute; inset:0; border-radius:inherit; background:linear-gradient(125deg,rgba(255,255,255,.32),var(--cy) 38%,rgba(120,90,255,.55) 72%,rgba(255,255,255,.25)); }
.sx-card { position:relative; overflow:hidden; isolation:isolate; border-radius:24.5px; padding:20px 20px 18px; min-height:226px; display:flex; flex-direction:column;
           background:linear-gradient(135deg,#20282d 0%,#0b0e11 48%,#151b1f 100%); }
.sx-card::before { content:''; position:absolute; inset:0; z-index:-1; background:linear-gradient(112deg,transparent 0 46%,rgba(255,255,255,.07) 46% 58%,transparent 58%), linear-gradient(112deg,transparent 0 70%,rgba(55,216,248,.09) 70% 72%,transparent 72%); }
.sx-blob { position:absolute; z-index:-1; border-radius:50%; pointer-events:none; }
.sx-blob.b1 { width:60%; height:75%; left:-10%; top:-22%; background:radial-gradient(ellipse,rgba(55,216,248,.28),transparent 72%); }
.sx-blob.b2 { width:55%; height:60%; right:-12%; bottom:-22%; background:radial-gradient(ellipse,rgba(120,90,255,.24),transparent 72%); }
.sx-ctop { display:flex; justify-content:space-between; align-items:center; }
.sx-brand { font-family:'Sora',sans-serif; font-weight:600; font-size:15px; letter-spacing:.14em; color:#fff; }
.sx-brand small { display:block; margin-top:3px; font-family:'Plus Jakarta Sans',sans-serif; font-weight:400; font-size:8.5px; letter-spacing:.28em; color:#9fb0b8; text-transform:uppercase; }
.sx-wave { font-size:26px; color:var(--cy2); transform:rotate(90deg); }
.sx-chip { width:44px; height:33px; margin-top:16px; border-radius:8px; position:relative; overflow:hidden; background:linear-gradient(135deg,#f3f5f6,#a8b0b5 45%,#e8ebed); border:1px solid #1b2024; }
.sx-chip::before, .sx-chip::after { content:''; position:absolute; background:#1b2024; opacity:.65; }
.sx-chip::before { left:0; right:0; top:50%; height:1px; box-shadow:0 -10px 0 #1b2024,0 10px 0 #1b2024; }
.sx-chip::after { top:0; bottom:0; left:50%; width:1px; box-shadow:-14px 0 0 #1b2024,14px 0 0 #1b2024; }
.sx-lbl { margin-top:auto; padding-top:18px; font-size:10.5px; font-weight:400; letter-spacing:.3em; text-transform:uppercase; color:#a3b0b7; }
.sx-amt { font-family:'Sora',sans-serif; font-weight:600; font-size:40px; line-height:1.15; letter-spacing:-.01em; margin-top:2px; min-height:46px;
          background:linear-gradient(100deg,#ffffff 0%,#9aeeff 28%,#ffffff 58%,#b4bec4 82%,#ffffff 100%); background-size:100% 100%; -webkit-background-clip:text; background-clip:text; -webkit-text-fill-color:transparent; }
.sx-cfoot { display:flex; justify-content:space-between; align-items:center; gap:10px; margin-top:8px; }
.sx-holder small { display:block; font-size:8.5px; letter-spacing:.28em; color:#8fa0a8; text-transform:uppercase; }
.sx-holder b { display:block; margin-top:2px; font-size:12.5px; font-weight:500; letter-spacing:.2em; color:#e8eff2; max-width:150px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.sx-topup { display:inline-flex; align-items:center; gap:8px; padding:8px 16px 8px 8px; border-radius:999px; font-size:14.5px; font-weight:600; color:#031a20 !important; white-space:nowrap; background:linear-gradient(180deg,#9af0ff,#3dd9f8); box-shadow:0 8px 18px -12px rgba(55,216,248,.75); transition:transform .15s; }
.sx-topup .pl { width:28px; height:28px; border-radius:50%; display:grid; place-items:center; background:#05161b; color:#fff; font-size:15px; }
.sx-topup:active { transform:scale(.97); }
.sx-shine { display:none; }

/* stats */
.sx-stats { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:9px; margin-bottom:12px; }
.sx-box { border-radius:18px; background:linear-gradient(180deg,rgba(16,20,23,.92),rgba(6,8,10,.96)); border:1px solid rgba(55,216,248,.22); }
.sx-stat { padding:12px 8px 11px; text-align:center; }
.sx-stat .ic { width:30px; height:30px; margin:0 auto 7px; border-radius:50%; display:grid; place-items:center; font-size:16px; color:var(--cy2); background:rgba(55,216,248,.09); }
.sx-stat b { display:block; font-size:14px; font-weight:600; color:#fff; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.sx-stat span.lb { display:block; margin-top:2px; font-size:9.5px; color:var(--mut); letter-spacing:.04em; }

/* quick tiles */
.sx-tiles { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:9px; margin-bottom:6px; }
.sx-tile { position:relative; padding:13px 4px 11px; text-align:center; transition:transform .15s; }
.sx-tile:active { transform:scale(.94); }
.sx-tile .ic { width:42px; height:42px; margin:0 auto 7px; border-radius:50%; display:grid; place-items:center; font-size:21px; color:var(--cy2); border:1px solid rgba(55,216,248,.4); background:radial-gradient(circle at 50% 30%,rgba(55,216,248,.16),rgba(0,0,0,.4) 72%); }
.sx-tile .lb { font-size:11.5px; font-weight:500; color:#e9f0f3; }
.sx-tile em { position:absolute; top:6px; right:8px; font-style:normal; min-width:17px; padding:1px 5px; border-radius:999px; font-size:9.5px; font-weight:700; color:#031a20; background:var(--cy); animation:sxPop 1.8s ease-in-out infinite; }

/* section labels + lists */
.sx-sec { margin:18px 4px 9px; font-size:10.5px; font-weight:500; letter-spacing:.3em; text-transform:uppercase; color:var(--mut); display:flex; align-items:center; gap:10px; }
.sx-sec::after { content:''; flex:1; height:1px; background:linear-gradient(90deg,rgba(55,216,248,.4),transparent); }
.sx-list { padding:3px 12px; }
.sx-row, .sx-rowbtn { position:relative; display:flex; align-items:center; gap:13px; width:100%; padding:12px 0; background:none; border:0; text-align:left; cursor:pointer; font:inherit; color:#fff; -webkit-tap-highlight-color:transparent; }
.sx-list > .sx-row + .sx-row::before, .sx-list > .sx-rowbtn + .sx-fold + .sx-row::before { content:''; position:absolute; top:0; left:0; right:0; height:1px; background:var(--ln); }
.sx-row .ic, .sx-rowbtn .ic { width:42px; height:42px; border-radius:13px; display:grid; place-items:center; flex-shrink:0; font-size:21px; color:var(--t,#9aeeff); background:color-mix(in srgb,var(--t,#37d8f8) 12%,transparent); border:1px solid color-mix(in srgb,var(--t,#37d8f8) 40%,transparent); }
.sx-row .tx, .sx-rowbtn .tx { flex:1; min-width:0; display:block; }
.sx-row .tx b, .sx-rowbtn .tx b { display:block; font-size:15px; font-weight:500; color:#fff; }
.sx-row .tx small, .sx-rowbtn .tx small { display:block; margin-top:2px; font-size:11.5px; color:var(--mut); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.sx-row .go, .sx-rowbtn .go { font-size:18px; color:#c3ced3; transition:transform .25s; }
.sx-rowbtn[aria-expanded=true] .go { transform:rotate(90deg); }
.sx-row:active, .sx-rowbtn:active { background:rgba(55,216,248,.05); }
.sx-row .tag { padding:2px 9px; border-radius:999px; font-size:10.5px; font-weight:700; color:#031a20; background:var(--cy); animation:sxPop 1.8s ease-in-out infinite; }
.t-e { --t:#34e3a4; } .t-p { --t:#ff7eb6; } .t-s { --t:#52c2ff; } .t-v { --t:#a995ff; } .t-a { --t:#ffc857; } .t-c { --t:#37d8f8; } .t-r { --t:#ff7b92; }
.sx-row.danger .tx b { color:#ff9aab; }
.sx-fold { display:grid; grid-template-rows:0fr; transition:grid-template-rows .35s ease; }
.sx-fold.open { grid-template-rows:1fr; }
.sx-fold > div { overflow:hidden; min-height:0; }
.sx-kv { padding:2px 2px 6px; }
.sx-kv div { display:flex; justify-content:space-between; gap:12px; padding:9px 0; font-size:13.5px; }
.sx-kv div + div { border-top:1px dashed rgba(255,255,255,.12); }
.sx-kv span { color:var(--mut); } .sx-kv b { font-weight:500; color:#fff; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
#sx #avatar-form { margin:6px 0 10px; padding:11px; border-radius:14px; background:rgba(0,0,0,.4); border:1px dashed rgba(55,216,248,.3) !important; }
#sx #avatar-form label, #sx #avatar-form p, #sx #avatar-form span { color:var(--mut) !important; }
#sx #avatar-form input[type=file] { background:transparent; color:#dfe8ec; border-color:rgba(255,255,255,.2); }
#sx #avatar-form input[type=file]::file-selector-button { margin-right:8px; padding:4px 8px; border:0; border-radius:8px; background:rgba(55,216,248,.15); color:var(--cy2); font-weight:700; font-size:11px; }
#sx #avatar-form .btn-glow { background:var(--cy) !important; color:#031a20 !important; box-shadow:none !important; }

.sx-foot { display:flex; align-items:center; gap:12px; padding:22px 4px 0; }
.sx-foot b { font-family:'Sora',sans-serif; font-weight:600; font-size:19px; color:#fff; }
.sx-foot i { flex:1; height:1px; background:linear-gradient(90deg,rgba(255,255,255,.3),rgba(255,255,255,.04)); }
.sx-foot span { font-size:8.5px; letter-spacing:.3em; line-height:1.7; text-transform:uppercase; color:var(--mut); text-align:right; }

@media (max-width:360px) { .sx-amt{font-size:33px} .sx-name{font-size:20px} .sx-tile .lb{font-size:10.5px} .sx-topup{font-size:13px;padding-right:12px} }
/* Respect reduced-motion and leave revealed content visible. */
@media (prefers-reduced-motion:reduce) {
  #sx *, #sx *::before, #sx *::after { animation:none !important; transition:none !important; scroll-behavior:auto !important; }
  #sx .rv { opacity:1 !important; transform:none !important; }
}
</style>

<section id="sx">
    <i class="sx-neon n1"></i><i class="sx-neon n2"></i><i class="sx-neon n3"></i>

    <!-- Profile header -->
    <div class="sx-id rv" style="--i:0">
        <div class="sx-avwrap">
            <div class="sx-ring"><div class="sx-avatar" id="account-avatar" data-initial="<?= e($initial) ?>">
                <?php if ($avatar_url): ?>
                <img src="<?= e($avatar_url) ?>" alt="Profile photo" onerror="this.hidden=true; this.nextElementSibling.hidden=false;">
                <span hidden><?= e($initial) ?></span>
                <?php else: ?>
                <span><?= e($initial) ?></span>
                <?php endif; ?>
            </div></div>
            <label class="sx-cam" id="sx-cam" for="avatar" aria-label="Change profile photo"><?= ax_ic('camera') ?></label>
        </div>
        <div class="sx-who">
            <p class="sx-hi">My Account</p>
            <h2 class="sx-name"><?= e($user['name']) ?></h2>
            <p class="sx-mail"><?= e($user['email']) ?></p>
            <span class="sx-since"><?= ax_ic('star') ?> Member since <?= date('M Y', strtotime($user['created_at'])) ?></span>
        </div>
    </div>

    <!-- SFT Wallet card -->
    <div class="sx-cardwrap" id="sx-cardwrap">
        <div class="sx-card" id="sx-card">
            <i class="sx-blob b1"></i><i class="sx-blob b2"></i>
            <div class="sx-ctop">
                <div class="sx-brand">SFT WALLET<small>Your world. More rewards.</small></div>
                <span class="sx-wave"><?= ax_ic('wave') ?></span>
            </div>
            <span class="sx-chip"></span>
            <p class="sx-lbl">Available balance</p>
            <p class="sx-amt js-currency-money" data-bdt="<?= e((string)$user['balance']) ?>"><?= e(money((float)$user['balance'])) ?></p>
            <div class="sx-cfoot">
                <div class="sx-holder"><small>Card holder</small><b><?= e(mb_strtoupper((string)$user['name'])) ?></b></div>
                <a href="add-money.php" class="sx-topup"><span class="pl"><?= ax_ic('plus') ?></span>Add Money</a>
            </div>
            <div class="sx-shine"></div>
        </div>
    </div>

    <!-- Stats -->
    <div class="sx-stats rv" style="--i:2">
        <div class="sx-box sx-stat"><span class="ic"><?= ax_ic('check') ?></span><b><?= (int)$completed_totals['orders'] ?></b><span class="lb">Completed orders</span></div>
        <div class="sx-box sx-stat"><span class="ic"><?= ax_ic('chart') ?></span><b class="js-currency-money" data-bdt="<?= e((string)$completed_totals['spent']) ?>"><?= e(money((float)$completed_totals['spent'])) ?></b><span class="lb">Completed spent</span></div>
        <div class="sx-box sx-stat"><span class="ic"><?= ax_ic('key') ?></span><b><?= e((string)$user['support_pin']) ?></b><span class="lb">Support PIN</span></div>
    </div>

    <!-- Quick tiles -->
    <div class="sx-tiles rv" style="--i:3">
        <a href="add-money.php" class="sx-box sx-tile"><span class="ic"><?= ax_ic('wallet') ?></span><span class="lb">Add Money</span></a>
        <a href="history.php" class="sx-box sx-tile"><span class="ic"><?= ax_ic('clock') ?></span><span class="lb">Orders</span></a>
        <a href="spin.php" class="sx-box sx-tile"><?php if ($fs > 0): ?><em><?= (int)$fs ?></em><?php endif; ?><span class="ic"><?= ax_ic('spin') ?></span><span class="lb">Spin</span></a>
        <a href="gifts.php" class="sx-box sx-tile"><span class="ic"><?= ax_ic('gift') ?></span><span class="lb">Gifts</span></a>
    </div>

    <!-- Rewards (all buttons, one after another) -->
    <p class="sx-sec rv" style="--i:4">Rewards</p>
    <div class="sx-box sx-list rv" style="--i:4">
        <?= ax_row('refer.php', 'e', 'userplus', 'Refer &amp; Earn', 'Invite friends and earn a bonus') ?>
        <?= ax_row('wishlist.php', 'p', 'heart', 'My Wishlist', 'Saved packages &amp; price updates') ?>
        <?= ax_row('player-card.php', 's', 'idcard', 'Player Card', 'Your gamer ID card — save &amp; share') ?>
        <?= ax_row('wrapped.php', 'p', 'sparkle', 'SFT Wrapped', 'Your monthly &amp; yearly recap') ?>
        <?= ax_row('squad.php', 'v', 'squad', 'Squad Wallet', 'Shared wallet with your team') ?>
        <?= ax_row('pay-requests.php', 'e', 'link', 'Ask a Friend to Pay', 'Your payment links') ?>
        <?= ax_row('badges.php', 'a', 'award', 'My Badges', 'Your earned achievements') ?>
        <?= ax_row('districts.php', 'a', 'trophy', 'District War', !empty($user['district']) ? e('Your district: ' . $user['district']) : 'Pick your district &amp; compete weekly') ?>
        <?= ax_row('spin.php', 'v', 'spin', 'Spin &amp; Win', 'Win a bonus from free spins', $fs > 0 ? '<span class="tag">' . (int)$fs . ' free</span>' : '') ?>
    </div>

    <!-- Profile -->
    <p class="sx-sec rv" style="--i:5">Profile</p>
    <div class="sx-box sx-list rv" style="--i:5">
        <button type="button" class="sx-rowbtn t-s" id="sx-acc-btn" aria-expanded="false"><span class="ic"><?= ax_ic('user') ?></span><span class="tx"><b>Account details</b><small>Info &amp; profile photo</small></span><span class="go"><?= ax_ic('chev') ?></span></button>
        <div class="sx-fold" id="sx-fold">
            <div>
                <div class="sx-kv">
                    <div><span>Name</span><b><?= e($user['name']) ?></b></div>
                    <div><span>Email</span><b><?= e($user['email']) ?></b></div>
                    <div><span>Phone</span><b><?= e($user['phone'] ?? 'N/A') ?></b></div>
                    <div><span>Member since</span><b><?= date('d M Y', strtotime($user['created_at'])) ?></b></div>
                </div>
                <form method="POST" enctype="multipart/form-data" id="avatar-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="form_action" value="update_avatar">
                    <label for="avatar" class="block text-xs font-bold uppercase tracking-wide mb-2">Profile photo</label>
                    <div class="flex items-center gap-2"><input id="avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required class="min-w-0 flex-1 text-xs border border-dashed rounded-xl px-2 py-2"><button type="submit" id="avatar-submit" class="btn-glow text-white px-3 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap">Save photo</button></div>
                    <div id="avatar-preview-wrap" class="hidden mt-3 items-center gap-2"><img id="avatar-preview" class="w-10 h-10 rounded-xl object-cover" alt="Preview"><span id="avatar-status" class="text-[10px]">Ready to upload</span></div>
                    <p class="text-[10px] mt-2">JPG, PNG, or WebP · max 5 MB · resized in your browser before upload.</p>
                </form>
            </div>
        </div>
    </div>

    <!-- Support -->
    <p class="sx-sec rv" style="--i:6">Support</p>
    <div class="sx-box sx-list rv" style="--i:6">
        <?= ax_row('support.php', 'c', 'headset', 'Help &amp; Support', 'Talk to our support team') ?>
        <a href="logout.php?t=<?= urlencode(csrf_token()) ?>" class="sx-row danger t-r"><span class="ic"><?= ax_ic('logout') ?></span><span class="tx"><b>Log out</b><small>End this session safely</small></span><span class="go"><?= ax_ic('chev') ?></span></a>
    </div>

    <div class="sx-foot"><b>SFT</b><i></i><span>Play · Earn · Belong</span></div>
</section>

<script>
(function(){
    // Account details fold
    var btn = document.getElementById('sx-acc-btn'), fold = document.getElementById('sx-fold');
    if (btn && fold) btn.addEventListener('click', function(){
        var open = !fold.classList.contains('open');
        fold.classList.toggle('open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    // Keep the wallet card static: mobile scroll should never fight a 3D tilt layer.

    // Camera badge: pick a photo and upload straight away
    var cam = document.getElementById('sx-cam'), input = document.getElementById('avatar'), form = document.getElementById('avatar-form'), fromCamera = false;
    if (cam) cam.addEventListener('click', function(){ fromCamera = true; });
    if (input) input.addEventListener('change', function(){
        if (fromCamera && input.files && input.files[0]) { fromCamera = false; if (form.requestSubmit) form.requestSubmit(); else form.dispatchEvent(new Event('submit', {cancelable:true})); }
    });
})();
</script>
<script>
(function(){
    const form = document.getElementById('avatar-form'),
          input = document.getElementById('avatar'),
          wrap = document.getElementById('avatar-preview-wrap'),
          preview = document.getElementById('avatar-preview'),
          status = document.getElementById('avatar-status'),
          submit = document.getElementById('avatar-submit'),
          avatarBox = document.getElementById('account-avatar');
    if (!form || !input) return;
    const originalSubmitText = submit ? submit.innerHTML : 'Save photo';

    input.addEventListener('change', function () {
        const file = input.files && input.files[0];
        if (!file) return;
        if (wrap) { wrap.classList.remove('hidden'); wrap.classList.add('flex'); }
        if (preview) preview.src = URL.createObjectURL(file);
        if (status) { status.textContent = 'Image selected'; status.style.color = ''; }
    });

    function compress(file) {
        return new Promise(function (resolve) {
            if (!window.createImageBitmap || file.size < 900 * 1024) return resolve(file);
            createImageBitmap(file).then(function (bitmap) {
                const scale = Math.min(1, 1200 / Math.max(bitmap.width, bitmap.height)), canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(bitmap.width * scale));
                canvas.height = Math.max(1, Math.round(bitmap.height * scale));
                canvas.getContext('2d', { alpha: false }).drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(function (blob) {
                    resolve(blob ? new File([blob], 'avatar.jpg', { type: 'image/jpeg', lastModified: Date.now() }) : file);
                }, 'image/jpeg', .82);
            }).catch(function () { resolve(file); });
        });
    }

    // Puts the newly-confirmed photo into the real avatar circle at the top
    // of the page, replacing whatever was there before (photo or initial).
    function applyConfirmedAvatar(url) {
        if (!avatarBox) return;
        avatarBox.innerHTML = '';
        const img = document.createElement('img');
        img.src = url;
        img.alt = 'Profile photo';
        img.style.cssText = 'width:100%;height:100%;object-fit:cover';
        img.onerror = function () {
            // Only if this specific fresh URL fails do we fall back to the
            // initial — this never fires just because of a stale cache.
            avatarBox.innerHTML = '<span class="font-display font-bold">' + (avatarBox.dataset.initial || '') + '</span>';
        };
        avatarBox.appendChild(img);
    }

    function toast(icon, title) {
        if (window.Swal) {
            Swal.fire({ toast: true, position: 'top', icon: icon, title: title, showConfirmButton: false, timer: 2200, timerProgressBar: true });
        } else {
            alert(title);
        }
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const file = input.files && input.files[0];
        if (!file) return;

        if (submit) { submit.disabled = true; submit.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Optimizing…'; }
        if (status) status.textContent = 'Compressing for faster upload…';

        const optimized = await compress(file);
        try {
            const transfer = new DataTransfer();
            transfer.items.add(optimized);
            input.files = transfer.files;
        } catch (err) {}

        if (status) status.textContent = 'Uploading…';
        if (submit) submit.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading…';

        try {
            const formData = new FormData(form);
            const res = await fetch('account.php', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();

            if (data && data.success && data.avatar_url) {
                applyConfirmedAvatar(data.avatar_url);
                if (status) { status.textContent = 'Uploaded!'; status.style.color = '#37d8f8'; }
                toast('success', data.message || 'Profile photo updated');
                form.reset();
                if (wrap) { wrap.classList.add('hidden'); wrap.classList.remove('flex'); }
            } else {
                const msg = (data && data.message) || 'Upload failed. Please try again.';
                if (status) { status.textContent = msg; status.style.color = '#ff8da1'; }
                toast('error', msg);
            }
        } catch (err) {
            if (status) { status.textContent = 'Network error — please try again.'; status.style.color = '#ff8da1'; }
            toast('error', 'Network error while uploading. Please try again.');
        } finally {
            if (submit) { submit.disabled = false; submit.innerHTML = originalSubmitText; }
        }
    });
})();
</script>
<?php $hide_site_credit = true; require 'includes/footer.php'; ?>
