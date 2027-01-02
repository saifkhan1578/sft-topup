<?php
require 'config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');
verify_csrf();

$user = get_user();
$service_id = (int)($_POST['service_id'] ?? 0);
$product_id = (int)($_POST['product_id'] ?? 0);
$player_id = trim((string)($_POST['player_id'] ?? ''));
$server_id = trim((string)($_POST['server_id'] ?? ''));
$char_name = trim((string)($_POST['char_name'] ?? ''));
$payment_method = $_POST['payment_method'] ?? 'wallet';
if (!in_array($payment_method, ['wallet', 'gateway', 'squad'], true)) $payment_method = 'wallet';
$squad_id = $payment_method === 'squad' ? (int)($_POST['squad_id'] ?? 0) : 0;
if ($payment_method === 'squad' && $squad_id <= 0) {
    flash_set('error', 'Please choose which squad wallet to pay from.');
    redirect('topup.php?id=' . (int)($_POST['service_id'] ?? 0));
}
$payment_currency = $payment_method === 'gateway' ? currency_name((string)($_POST['payment_currency'] ?? 'BDT')) : 'BDT';
$rate = currency_rate($payment_currency);

if (!$service_id || !$product_id) {
    flash_set('error', 'Please select a valid product.');
    redirect("topup.php?id=$service_id");
}

$stmt = db()->prepare('SELECT p.*, s.provider_game_code FROM products p JOIN services s ON s.id=p.service_id WHERE p.id=? AND p.service_id=? AND p.status=1 AND s.status=1');
$stmt->execute([$product_id, $service_id]);
$product = $stmt->fetch();
if (!$product) { flash_set('error', 'Package not found.'); redirect("topup.php?id=$service_id"); }
if (($product['provider_name'] ?? '') === 'freeunipin') {
    $stock_state = (string)($product['provider_stock_status'] ?? 'available');
    if ($stock_state === 'unavailable_tag_line' || strpos((string)($product['provider_pack'] ?? ''), 'live:') === 0) { flash_set('error', 'এই package-এর provider API mapping এখনো পাওয়া যায়নি। Admin থেকে সঠিক tag_line যোগ করুন।'); redirect("topup.php?id=$service_id"); }
    if (array_key_exists('provider_stock_count', $product) && $product['provider_stock_count'] !== null && (int)$product['provider_stock_count'] <= 0) { flash_set('error', 'এই package বর্তমানে stock out।'); redirect("topup.php?id=$service_id"); }
}

if (($product['provider_name'] ?? '') === 'bay2game' && (string)($product['provider_stock_status'] ?? 'available') === 'out_of_stock') {
    flash_set('error', 'এই package বর্তমানে stock out।'); redirect("topup.php?id=$service_id");
}

// Same rules the product page used to decide which fields to show.
$svc_stmt = db()->prepare('SELECT * FROM services WHERE id=?');
$svc_stmt->execute([$service_id]);
$service_row = $svc_stmt->fetch() ?: [];
$input_meta = topup_input_meta($product, $service_row);
$requires_user = (int)$input_meta['requires_user_id'];
$requires_server = (int)$input_meta['requires_server_id'];
$requires_char = (int)$input_meta['requires_char_name'];
if ($requires_user === 1 && $player_id === '') {
    flash_set('error', $input_meta['user_id_label'] . ' is required.');
    redirect("topup.php?id=$service_id");
}
if ($requires_server === 1 && $server_id === '') {
    flash_set('error', $input_meta['server_id_label'] . ' is required.');
    redirect("topup.php?id=$service_id");
}
if ($requires_char === 1 && $char_name === '') {
    flash_set('error', $input_meta['char_name_label'] . ' is required.');
    redirect("topup.php?id=$service_id");
}

$priced = flash_sale_effective_price((int)$product['id'], (float)$product['price']);
$amount_bdt = $priced['price'];
$order_no = generate_order_no();
$snapshot = order_snapshot_from_product($product);

// ---- Coupon (order_discount) ----
$coupon_code = trim((string)($_POST['coupon_code'] ?? ''));
$coupon_discount = 0.0;
$applied_coupon = null;
if ($coupon_code !== '') {
    $validation = validate_coupon($coupon_code, 'order', (int)$user['id'], $amount_bdt);
    if (!$validation['valid']) {
        flash_set('error', $validation['message']);
        redirect("topup.php?id=$service_id");
    }
    $coupon_discount = $validation['discount'];
    $applied_coupon = $validation['coupon'];
    $amount_bdt = round($amount_bdt - $coupon_discount, 2);
}

$gateway_amount = from_bdt($amount_bdt, $payment_currency, $rate);

if ($payment_method === 'wallet' || $payment_method === 'squad') {
    $pdo = db();
    $committed = false;
    $pdo->beginTransaction();
    try {
        // Lock this user's row first: it serialises parallel submits (double tap, two tabs, a retry
        // after a slow network) so the duplicate check below is race-free.
        $stmt = $pdo->prepare('SELECT balance FROM users WHERE id=? FOR UPDATE');
        $stmt->execute([$user['id']]);
        $balance_before = (float)$stmt->fetchColumn();
        // Same user + same package + same player within 30 seconds = the same click sent twice. Never charge twice.
        $dup = $pdo->prepare("SELECT order_no FROM orders WHERE user_id=? AND product_id=? AND player_id=? AND COALESCE(server_id,'')=? AND payment_status='paid' AND status NOT IN ('failed','refunded','cancelled') AND created_at >= DATE_SUB(NOW(), INTERVAL 30 SECOND) ORDER BY id DESC LIMIT 1");
        $dup->execute([$user['id'], $product_id, $player_id, $server_id]);
        $dup_no = (string)$dup->fetchColumn();
        if ($dup_no !== '') throw new RuntimeException('Duplicate order:' . $dup_no);
        if ($payment_method === 'wallet' && $balance_before < $amount_bdt) throw new Exception('Insufficient balance. Please add money first.');
        $stmt = $pdo->prepare("INSERT INTO orders (order_no,user_id,service_id,product_id,player_id,server_id,char_name,amount,payment_currency,payment_amount,payment_exchange_rate,payment_method,payment_status,status,provider_name,fulfillment_status,provider_cost_usd,cost_dollar_rate,gateway_fee,other_cost,total_cost_bdt,gross_profit,profit_margin,coupon_code,coupon_discount,ip_address,paid_at) VALUES (?,?,?,?,?,?,?,?, 'BDT', ?, 1, 'wallet','paid','pending','manual','pending',?,?,?,?,?,?,?,?,?,?,NOW())");
        $stmt->execute([$order_no, $user['id'], $service_id, $product_id, $player_id, $server_id ?: null, $char_name ?: null, $amount_bdt, $amount_bdt, $snapshot['provider_cost_usd'], $snapshot['cost_dollar_rate'], $snapshot['gateway_fee'], $snapshot['other_cost'], $snapshot['total_cost_bdt'], $snapshot['gross_profit'], $snapshot['profit_margin'], $applied_coupon ? $applied_coupon['code'] : null, $coupon_discount, fraud_client_ip()]);
        $order_id = (int)$pdo->lastInsertId();
        if (in_array(($service_row['provider_name'] ?? ''), ['freeunipin', 'bay2game'], true)) { $pdo->prepare("UPDATE orders SET provider_name=? WHERE id=?")->execute([$service_row['provider_name'], $order_id]); }
        if ($payment_method === 'squad') {
            // Paid from the shared squad pool; every member can see this line in the squad feed.
            $squad_note = ($service_row['name'] ?? 'Top-up') . ' — ' . sft_package_display_name((string)($service_row['name'] ?? ''), (string)($service_row['provider_game_code'] ?? ''), (string)($product['name'] ?? ''), (string)($product['provider_pack'] ?? '')) . ' (' . $order_no . ')';
            squad_charge_for_order($pdo, $squad_id, (int)$user['id'], $order_id, $amount_bdt, $squad_note);
        } elseif (!wallet_ledger($pdo, (int)$user['id'], $order_id, -$amount_bdt, 'purchase', 'Top-up purchase', $order_no, 'order:' . $order_id . ':purchase')) {
            throw new RuntimeException('Wallet charge was already applied');
        }
        $pdo->commit();
        $committed = true;
        if ($applied_coupon) { try { growth_redeem_order_coupon_if_any($order_id); } catch (Throwable $e) {} }
        try { save_game_id((int)$user['id'], $service_id, $player_id, $server_id, $char_name, trim((string)($_POST['save_id_label'] ?? ''))); } catch (Throwable $e) {}

        // Fraud Risk Score — scored after the charge so a high score can never
        // block money that already left the wallet; it only decides whether the
        // order is auto-submitted to the provider now or held for admin review.
        $fraud = fraud_apply_order($order_id, (int)$user['id'], $amount_bdt);
        if ($fraud['hold']) {
            flash_set('success', 'Order received. Order No: ' . $order_no . ' — this order was flagged for a quick manual review and will be delivered shortly.');
            redirect('history.php');
        }

        $provider = provider_submit_order($order_id);
        if (!($provider['success'] ?? false)) {
            $reason = trim((string)($provider['message'] ?? 'The provider rejected the order'));
            error_log('process-order provider rejected ' . $order_no . ': ' . $reason);
            // Tell the truth: was the money really returned, or is the order waiting for the admin?
            $chk = db()->prepare('SELECT refunded_at FROM orders WHERE id=?');
            $chk->execute([$order_id]);
            if ($chk->fetchColumn()) {
                flash_set('error', 'Order could not be completed right now. Your amount was returned to your ' . ($payment_method === 'squad' ? 'squad wallet' : 'wallet') . '. Please try again or contact support.');
            } else {
                flash_set('success', 'Order received. Order No: ' . $order_no . ' — it will be processed shortly. Please do not order again; check History for the status.');
            }
        } else {
            flash_set('success', 'Order submitted successfully. Order No: ' . $order_no);
        }
        redirect('history.php');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // The money is already taken: never tell the user it failed, or they will order (and pay) again.
        if ($committed) {
            error_log('process-order post-payment error ' . $order_no . ': ' . $ex->getMessage());
            flash_set('success', 'Order received. Order No: ' . $order_no . '. Please do not order again; check History for the status.');
            redirect('history.php');
        }
        // Only our own friendly message is shown; any other error stays in the server log.
        if (strpos($ex->getMessage(), 'Duplicate order:') === 0) {
            flash_set('success', 'এই অর্ডারটি এইমাত্র দেওয়া হয়েছে (Order No: ' . substr($ex->getMessage(), 16) . ')। দুইবার টাকা কাটা ঠেকাতে আবার নেওয়া হয়নি। History-তে দেখুন।');
            redirect('history.php');
        }
        $friendly = (strpos($ex->getMessage(), 'Insufficient balance') === 0 || strpos($ex->getMessage(), 'Squad:') === 0) ? $ex->getMessage() : 'Order failed. Please try again.';
        if ($friendly !== $ex->getMessage()) error_log('process-order failed: ' . $ex->getMessage());
        flash_set('error', $friendly);
        redirect("topup.php?id=$service_id");
    }
}

$stmt = db()->prepare("INSERT INTO orders (order_no,user_id,service_id,product_id,player_id,server_id,char_name,amount,payment_currency,payment_amount,payment_exchange_rate,payment_method,payment_status,status,provider_name,fulfillment_status,provider_cost_usd,cost_dollar_rate,gateway_fee,other_cost,total_cost_bdt,gross_profit,profit_margin,coupon_code,coupon_discount,ip_address) VALUES (?,?,?,?,?,?,?,?,?,?,?,'gateway','unpaid','awaiting_payment','manual','pending',?,?,?,?,?,?,?,?,?,?)");
$stmt->execute([$order_no, $user['id'], $service_id, $product_id, $player_id, $server_id ?: null, $char_name ?: null, $amount_bdt, $payment_currency, $gateway_amount, $rate, $snapshot['provider_cost_usd'], $snapshot['cost_dollar_rate'], $snapshot['gateway_fee'], $snapshot['other_cost'], $snapshot['total_cost_bdt'], $snapshot['gross_profit'], $snapshot['profit_margin'], $applied_coupon ? $applied_coupon['code'] : null, $coupon_discount, fraud_client_ip()]);
$order_id = (int)db()->lastInsertId();
if (in_array(($service_row['provider_name'] ?? ''), ['freeunipin', 'bay2game'], true)) { db()->prepare("UPDATE orders SET provider_name=? WHERE id=?")->execute([$service_row['provider_name'], $order_id]); }
try { save_game_id((int)$user['id'], $service_id, $player_id, $server_id, $char_name, trim((string)($_POST['save_id_label'] ?? ''))); } catch (Throwable $e) {}
fraud_apply_order($order_id, (int)$user['id'], $amount_bdt);

// The gateway is always charged a plain BDT amount — amount_bdt
// (the real product price) is what's actually charged via the gateway;
// payment_currency/payment_amount stay for the user-facing display only.
$gw = gateway_create_payment([
    'amount_bdt'  => $amount_bdt,
    'name'        => $user['name'],
    'email'       => $user['email'],
    'phone'       => $user['phone'] ?? '',
    'order_ref'   => $order_no,
    'success_url' => SITE_URL . '/success.php?order=' . urlencode($order_no),
    'cancel_url'  => SITE_URL . '/cancel.php?order=' . urlencode($order_no),
]);
$response = $gw['raw'];
if ($gw['success']) {
    // Remember the SFT PAY invoice id: the success page needs it to verify,
    // because the gateway appends no transaction id to the return URL.
    if (!empty($gw['raw']['_omnipay_invoice_id'])) { gateway_invoice_ref_save($order_no, (string)$gw['raw']['_omnipay_invoice_id']); }
    header('Location: ' . $gw['url']); exit;
}

rupantor_log('order-create-failed:' . $order_no, $response);

db()->prepare("UPDATE orders SET status='failed', payment_status='failed', fulfillment_status='failed', provider_last_error=? WHERE id=?")->execute(['Payment gateway error', $order_id]);
flash_set('error', 'Payment gateway error. Please try again later.');
redirect("topup.php?id=$service_id");
