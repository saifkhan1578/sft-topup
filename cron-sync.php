<?php
// =====================================================================
// Automatic catalog sync (Bay2Game; provider too while its key is still set) — meant to be called by a CRON JOB (e.g.
// InfinityFree's "Cron Jobs" panel, or a free external cron service like
// cron-job.org), NOT by a logged-in admin. Running this periodically is
// what makes new games AND price/discount changes show up on the site
// automatically, without anyone clicking "Sync All" by hand.
//
// Setup:
//   1. In Admin > Catalog Sync, set a Cron Secret (Cost & Pricing Defaults
//      section) — or set it directly via the `cron_secret` row in the
//      `settings` table.
//   2. Point your cron job at:
//        https://yourdomain.com/cron-sync.php?secret=YOUR_SECRET
//      running every 15–60 minutes (provider prices/discounts change more
//      often than the game list does, so don't go longer than ~1 hour).
//   3. Manually locked product prices (price_locked=1) are still never
//      overwritten by this — same rule as the manual "Sync All" button.
// =====================================================================

require 'config.php';

header('Content-Type: text/plain; charset=utf-8');

$configured_secret = trim((string)get_setting('cron_secret', ''));
$given_secret = trim((string)($_GET['secret'] ?? ''));

if ($configured_secret === '') {
    http_response_code(403);
    echo "Cron sync is disabled: no cron_secret is set. Set one in Admin > Catalog Sync first.\n";
    exit;
}

if (!hash_equals($configured_secret, $given_secret)) {
    http_response_code(403);
    echo "Forbidden: bad or missing secret.\n";
    exit;
}

// USDT (EVM network, default BEP20): auto-credit any pending USDT deposits whose payment arrived (works even if the user closed the page).
echo "[cron] polls start\n"; @ob_flush(); flush(); try { $usdt = usdt_scan_pending(true); if ($usdt['pending']) echo "USDT deposits pending: {$usdt['pending']}, credited: {$usdt['credited']}, confirming: {$usdt['confirming']}" . ($usdt['ok'] ? '' : ' (error: ' . $usdt['error'] . ')') . "\n"; } catch (Throwable $e) { echo "USDT scan error: " . $e->getMessage() . "\n"; }

// Free Unipin: confirm orders whose callback never arrived (safe to run even without provider).
try { $fu_checked = freeunipin_poll_processing(15); if ($fu_checked) echo "Free Unipin orders re-checked: $fu_checked\n"; } catch (Throwable $e) { echo "Free Unipin poll error: " . $e->getMessage() . "\n"; }

// Bay2Game: confirm orders whose callback never arrived.
try { $b2g_checked = bay2game_poll_processing(15); if ($b2g_checked) echo "Bay2Game orders re-checked: $b2g_checked\n"; } catch (Throwable $e) { echo "Bay2Game poll error: " . $e->getMessage() . "\n"; }

// ZBR X LIKE: resolve orders stuck "processing" after a timeout (safe to resubmit — see includes/zbrlike.php).
try { $zbr_checked = zbrlike_poll_processing(15); if ($zbr_checked) echo "ZBR X LIKE orders re-checked: $zbr_checked\n"; } catch (Throwable $e) { echo "ZBR X LIKE poll error: " . $e->getMessage() . "\n"; }


// Free-host cron services can overlap when one provider request is slow. A
// short file lock makes the sync single-flight: the next scheduled run will
// continue from the saved cursor instead of racing and writing duplicates.
$lock_path = sys_get_temp_dir() . '/sfttopup-cron-sync.lock';
// A sync that died/hung must not block catalog updates forever: steal a lock
// older than 4 minutes (unlinking breaks the stuck holder's flock).
if (is_file($lock_path) && time() - (int)@filemtime($lock_path) > 720) @unlink($lock_path);
$lock = @fopen($lock_path, 'c');
if (!$lock || !@flock($lock, LOCK_EX | LOCK_NB)) {
    http_response_code(409);
    echo "Another catalog sync is already running; this run was skipped safely.\n";
    if ($lock) @fclose($lock);
    exit;
}

@touch($lock_path); echo "[cron] lock acquired\n"; @ob_flush(); flush();
set_time_limit(110);

// Free Unipin live catalog: new products auto-add, price changes auto-update
// (price_locked products keep Saif's manual price), removed packages disabled.
try {
    $fu_start = date('Y-m-d H:i:s');
    $GLOBALS['fu_stage_echo']=true; $fu = freeunipin_sync_live_catalog();
    $off = db()->prepare("UPDATE products SET status=0 WHERE provider_name='freeunipin' AND provider_source_id IS NOT NULL AND provider_source_id<>'' AND (provider_updated_at IS NULL OR provider_updated_at < ?) AND status=1");
    $off->execute([$fu_start]);
    echo "Free Unipin catalog sync: pages {$fu['pages']}, games added {$fu['games']}, packages added {$fu['packages_added']}, updated {$fu['packages_updated']}, unmapped " . (int)($fu['unknown'] ?? 0) . ", removed-disabled " . $off->rowCount() . "\n";
} catch (Throwable $e) { echo "Free Unipin catalog sync error: " . $e->getMessage() . "\n"; }

if (bay2game_configured()) {
    $b = bay2game_sync_all_games(12);
    echo "Bay2Game cron sync finished at " . date('Y-m-d H:i:s') . "\n";
    echo "Games processed this run: {$b['processed']} of {$b['games_total']}\n";
    echo "Products processed: {$b['total']}  Added: {$b['added']}  Updated (incl. price changes): {$b['updated']}  Failed games: {$b['failed']}\n";
    if (!empty($b['errors'])) echo "Errors:\n - " . implode("\n - ", $b['errors']) . "\n";
    if ($b['processed'] < $b['games_total']) echo "Note: the next scheduled run continues from where this one stopped.\n";
    echo "\n";
}

@flock($lock, LOCK_UN);
@fclose($lock);
