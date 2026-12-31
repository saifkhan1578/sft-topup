<?php
require '../config.php';
require_admin();
require '../includes/image_fetch.php';

// Test a few real game logos the same way the site loads them, and show exactly why one fails.
$rows = db()->query("SELECT id, name, image, provider_image, provider_game_code FROM services ORDER BY id DESC LIMIT 5")->fetchAll();
$tests = [];
foreach ($rows as $r) {
    $u = image_url($r['image'], $r['provider_image']);
    $entry = ['name' => $r['name'], 'stored' => (string)($r['image'] ?: $r['provider_image']), 'url' => (string)$u, 'kind' => '', 'res' => null];
    if (!$u) { $entry['kind'] = 'No image saved for this game'; }
    elseif (!preg_match('#^https?://#i', $u)) { $entry['kind'] = 'Own file'; $entry['res'] = ['ok' => is_file(__DIR__ . '/../' . ltrim($u, '/')) || strpos($u, 'site-image.php') === 0, 'error' => 'Local file not found on the server', 'http' => 0, 'mime' => 'local']; }
    else { $entry['kind'] = 'Remote image'; $entry['res'] = sft_fetch_remote_image($u); unset($entry['res']['body']); }
    $tests[] = $entry;
}
$cache_dir = __DIR__ . '/../uploads/cache';
if (!is_dir($cache_dir)) @mkdir($cache_dir, 0755, true);
$checks = [
    ['cURL installed', function_exists('curl_init')],
    ['uploads/cache folder can be written', is_dir($cache_dir) && is_writable($cache_dir)],
    ['Games found in database', count($rows) > 0],
];

$page_title = 'Game Logo Check';
$page_icon = 'fa-image';
require 'includes/admin_header.php';
?>
<div class="card p-5 mb-4">
    <h3 class="font-display font-bold text-slate-800 mb-3">Setup check</h3>
    <?php foreach ($checks as $c): ?>
    <p class="text-sm mb-1"><?= $c[1] ? '✅' : '❌' ?> <?= e($c[0]) ?></p>
    <?php endforeach; ?>
</div>

<div class="card p-5">
    <h3 class="font-display font-bold text-slate-800 mb-1">Latest 5 games — logo test</h3>
    <p class="text-xs text-slate-400 mb-3">Each logo is downloaded from the server side, exactly like the site does it.</p>
    <?php if (!$tests): ?><p class="text-sm text-slate-500">No games yet. Add or sync games first, then open this page again.</p><?php endif; ?>
    <?php foreach ($tests as $t): $ok = $t['res']['ok'] ?? false; ?>
    <div class="border-t border-slate-100 py-3">
        <p class="text-sm font-bold text-slate-700"><?= $ok ? '✅' : '❌' ?> <?= e($t['name']) ?> <span class="text-xs font-normal text-slate-400">· <?= e($t['kind']) ?></span></p>
        <p class="text-[11px] text-slate-400 break-all mt-0.5">URL: <?= e($t['url'] ?: '—') ?></p>
        <?php if ($t['res']): ?>
            <?php if ($ok): ?>
            <p class="text-xs text-emerald-600 mt-1">Works — HTTP <?= (int)$t['res']['http'] ?>, type <?= e($t['res']['mime']) ?></p>
            <?php else: ?>
            <p class="text-xs text-rose-600 mt-1">Problem: <?= e($t['res']['error']) ?><?= !empty($t['res']['http']) ? ' (HTTP ' . (int)$t['res']['http'] . ')' : '' ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php require 'includes/admin_footer.php'; ?>
