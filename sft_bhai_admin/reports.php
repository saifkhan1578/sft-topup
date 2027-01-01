<?php
require '../config.php';
require_admin();

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
$from_dt = $from . ' 00:00:00';
$to_dt = $to . ' 23:59:59';

$stmt = db()->prepare("SELECT COUNT(*) total_orders, COALESCE(SUM(amount),0) sales, COALESCE(SUM(total_cost_bdt),0) costs, COALESCE(SUM(gateway_fee),0) gateway_fees, COALESCE(SUM(other_cost),0) other_costs, COALESCE(SUM(gross_profit),0) gross_profit, COALESCE(AVG(profit_margin),0) avg_margin FROM orders WHERE created_at BETWEEN ? AND ? AND payment_status='paid' AND status IN ('pending','processing','completed','refunded')");
$stmt->execute([$from_dt, $to_dt]);
$totals = $stmt->fetch();
$stmt = db()->prepare("SELECT COUNT(*) FROM orders WHERE created_at BETWEEN ? AND ? AND status='refunded'");
$stmt->execute([$from_dt, $to_dt]);
$refund_count = (int)$stmt->fetchColumn();
$stmt = db()->prepare("SELECT p.name, s.name service_name, COUNT(o.id) orders_count, COALESCE(SUM(o.amount),0) sales, COALESCE(SUM(o.total_cost_bdt),0) costs, COALESCE(SUM(o.gross_profit),0) profit FROM orders o JOIN products p ON p.id=o.product_id JOIN services s ON s.id=o.service_id WHERE o.created_at BETWEEN ? AND ? AND o.payment_status='paid' GROUP BY o.product_id, p.name, s.name ORDER BY profit DESC LIMIT 100");
$stmt->execute([$from_dt, $to_dt]);
$by_product = $stmt->fetchAll();

$page_title = 'Profit Reports';
$page_icon = 'fa-chart-line';
require 'includes/admin_header.php';
?>
<div class="card p-5 mb-5">
    <form class="flex flex-wrap gap-3 items-end"><label class="text-xs font-semibold text-slate-500">From<input type="date" name="from" value="<?= e($from) ?>" class="mt-1 border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label><label class="text-xs font-semibold text-slate-500">To<input type="date" name="to" value="<?= e($to) ?>" class="mt-1 border border-slate-200 rounded-xl px-3 py-2.5 text-sm"></label><button class="btn-glow text-[#ffffff] px-5 py-2.5 rounded-xl text-sm font-bold">Filter Report</button></form>
</div>
<div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
<?php foreach ([['Orders',(int)$totals['total_orders'],'fa-cart-shopping','text-sapphire-600'],['Sales','৳'.number_format((float)$totals['sales'],2),'fa-arrow-trend-up','text-blue-600'],['Total Cost','৳'.number_format((float)$totals['costs'],2),'fa-coins','text-amber-600'],['Gross Profit','৳'.number_format((float)$totals['gross_profit'],2),'fa-chart-line',((float)$totals['gross_profit']>=0?'text-emerald-600':'text-rose-600')]] as $card): ?><div class="card p-4"><p class="text-xs font-semibold text-slate-400 uppercase tracking-wide"><?= $card[0] ?></p><p class="font-display font-bold text-2xl <?= $card[3] ?> mt-1"><?= $card[1] ?></p><i class="fas <?= $card[2] ?> absolute"></i></div><?php endforeach; ?>
</div>
<div class="grid sm:grid-cols-3 gap-4 mb-5"><div class="card p-4"><p class="text-xs text-slate-400">Average margin</p><p class="text-xl font-bold text-slate-800 mt-1"><?= number_format((float)$totals['avg_margin'],2) ?>%</p></div><div class="card p-4"><p class="text-xs text-slate-400">Gateway + other fees</p><p class="text-xl font-bold text-slate-800 mt-1">৳<?= number_format((float)$totals['gateway_fees']+(float)$totals['other_costs'],2) ?></p></div><div class="card p-4"><p class="text-xs text-slate-400">Refunded orders</p><p class="text-xl font-bold text-rose-600 mt-1"><?= $refund_count ?></p></div></div>
<div class="card overflow-hidden"><div class="p-5 border-b border-slate-100"><h3 class="font-display font-bold text-slate-800">Product Performance</h3><p class="text-xs text-slate-400 mt-1">Historical cost snapshots are used, so later dollar-rate changes do not rewrite old profit.</p></div><div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr class="text-left text-xs text-slate-400 uppercase"><th class="p-4">Product</th><th class="p-4">Orders</th><th class="p-4">Sales</th><th class="p-4">Cost</th><th class="p-4">Profit</th></tr></thead><tbody><?php foreach ($by_product as $row): ?><tr class="border-t border-slate-100"><td class="p-4"><b><?= e($row['name']) ?></b><div class="text-xs text-slate-400"><?= e($row['service_name']) ?></div></td><td class="p-4"><?= (int)$row['orders_count'] ?></td><td class="p-4">৳<?= number_format((float)$row['sales'],2) ?></td><td class="p-4">৳<?= number_format((float)$row['costs'],2) ?></td><td class="p-4 font-bold <?= (float)$row['profit']>=0?'text-emerald-600':'text-rose-600' ?>">৳<?= number_format((float)$row['profit'],2) ?></td></tr><?php endforeach; ?><?php if (!$by_product): ?><tr><td colspan="5" class="p-8 text-center text-slate-400">No paid orders in this date range.</td></tr><?php endif; ?></tbody></table></div></div>
<?php require 'includes/admin_footer.php'; ?>
