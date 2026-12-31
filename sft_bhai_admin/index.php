<?php
require '../config.php';
require_admin();

// Dashboard stats
$total_users = db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_orders = db()->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$pending_orders = db()->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn();
$total_deposits = db()->query("SELECT COUNT(*) FROM deposits")->fetchColumn();
$total_revenue = db()->query("SELECT COALESCE(SUM(amount), 0) FROM orders WHERE status IN ('pending','processing','completed')")->fetchColumn();
$total_balance = db()->query("SELECT COALESCE(SUM(balance), 0) FROM users")->fetchColumn();
$total_games = db()->query("SELECT COUNT(*) FROM services")->fetchColumn();
$total_products = db()->query("SELECT COUNT(*) FROM products")->fetchColumn();

$recent_orders = db()->query("SELECT o.*, u.name as user_name, p.name as product_name, p.provider_pack, s.name as service_name, s.provider_game_code FROM orders o JOIN users u ON u.id = o.user_id JOIN products p ON p.id = o.product_id JOIN services s ON s.id = o.service_id ORDER BY o.created_at DESC LIMIT 6")->fetchAll();

$page_title = 'Dashboard';
$page_icon = 'fa-gauge-high';
require 'includes/admin_header.php';
?>

<!-- Stats Grid -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
    <div class="card p-4">
        <div class="w-10 h-10 rounded-xl bg-gold-50 flex items-center justify-center mb-3"><i class="fas fa-users text-gold-600"></i></div>
        <p class="text-2xl font-display font-bold text-slate-800"><?= $total_users ?></p>
        <p class="text-xs text-slate-500 mt-0.5">Total Users</p>
    </div>
    <div class="card p-4">
        <div class="w-10 h-10 rounded-xl bg-sapphire-50 flex items-center justify-center mb-3"><i class="fas fa-cart-shopping text-sapphire-500"></i></div>
        <p class="text-2xl font-display font-bold text-slate-800"><?= $total_orders ?></p>
        <p class="text-xs text-slate-500 mt-0.5">Total Orders</p>
    </div>
    <div class="card p-4">
        <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center mb-3"><i class="fas fa-clock text-amber-500"></i></div>
        <p class="text-2xl font-display font-bold text-slate-800"><?= $pending_orders ?></p>
        <p class="text-xs text-slate-500 mt-0.5">Pending Orders</p>
    </div>
    <div class="card p-4">
        <div class="w-10 h-10 rounded-xl bg-pink-50 flex items-center justify-center mb-3"><i class="fas fa-money-bill-wave text-pink-500"></i></div>
        <p class="text-2xl font-display font-bold text-slate-800"><?= $total_deposits ?></p>
        <p class="text-xs text-slate-500 mt-0.5">Total Deposits</p>
    </div>
    <div class="card p-4">
        <div class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center mb-3"><i class="fas fa-sack-dollar text-emerald-500"></i></div>
        <p class="text-2xl font-display font-bold text-slate-800">৳<?= number_format($total_revenue, 0) ?></p>
        <p class="text-xs text-slate-500 mt-0.5">Revenue</p>
    </div>
    <div class="card p-4">
        <div class="w-10 h-10 rounded-xl bg-rose-50 flex items-center justify-center mb-3"><i class="fas fa-wallet text-rose-500"></i></div>
        <p class="text-2xl font-display font-bold text-slate-800">৳<?= number_format($total_balance, 0) ?></p>
        <p class="text-xs text-slate-500 mt-0.5">User Balances</p>
    </div>
    <div class="card p-4">
        <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center mb-3"><i class="fas fa-gamepad text-indigo-500"></i></div>
        <p class="text-2xl font-display font-bold text-slate-800"><?= $total_games ?></p>
        <p class="text-xs text-slate-500 mt-0.5">Games</p>
    </div>
    <div class="card p-4">
        <div class="w-10 h-10 rounded-xl bg-cyan-50 flex items-center justify-center mb-3"><i class="fas fa-box text-cyan-500"></i></div>
        <p class="text-2xl font-display font-bold text-slate-800"><?= $total_products ?></p>
        <p class="text-xs text-slate-500 mt-0.5">Products</p>
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-6">
    <!-- Recent Orders -->
    <div class="lg:col-span-2 card p-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-display font-bold text-slate-800">Recent Orders</h3>
            <a href="orders.php" class="text-xs font-bold text-gold-600 hover:underline">View all <i class="fas fa-arrow-right ml-0.5"></i></a>
        </div>
        <div class="space-y-1">
            <?php if (empty($recent_orders)): ?>
            <p class="text-sm text-slate-400 text-center py-6">No orders yet</p>
            <?php else: ?>
                <?php foreach ($recent_orders as $o): ?>
                <?php $dashboard_product_label = sft_package_display_name((string)($o['service_name'] ?? ''), (string)($o['provider_game_code'] ?? ''), (string)($o['product_name'] ?? ''), (string)($o['provider_pack'] ?? '')); ?>
                <div class="flex items-center justify-between py-2.5 border-b border-slate-50 last:border-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-lg grad-brand flex items-center justify-center flex-shrink-0"><i class="fas fa-gamepad text-[#ffffff] text-xs"></i></div>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-700 truncate"><?= e($o['service_name']) ?> — <?= e($dashboard_product_label) ?></p>
                            <p class="text-xs text-slate-400 truncate"><?= e($o['user_name']) ?></p>
                        </div>
                    </div>
                    <span class="text-xs font-bold px-2 py-1 rounded-full flex-shrink-0 <?= $o['status'] === 'completed' ? 'bg-emerald-50 text-emerald-600' : ($o['status'] === 'pending' ? 'bg-amber-50 text-amber-600' : 'bg-rose-50 text-rose-600') ?>"><?= e(ucfirst($o['status'])) ?></span>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Quick Nav -->
    <div class="space-y-3">
        <a href="products.php" class="card p-4 flex items-center justify-between hover:shadow-md transition no-underline group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-pink-50 flex items-center justify-center"><i class="fas fa-box text-pink-500"></i></div>
                <div>
                    <p class="font-semibold text-slate-700 text-sm">Add Product</p>
                    <p class="text-xs text-slate-400">With image upload</p>
                </div>
            </div>
            <i class="fas fa-chevron-right text-slate-300 group-hover:text-gold-500 transition"></i>
        </a>
        <a href="services.php" class="card p-4 flex items-center justify-between hover:shadow-md transition no-underline group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center"><i class="fas fa-gamepad text-indigo-500"></i></div>
                <div>
                    <p class="font-semibold text-slate-700 text-sm">Add Game</p>
                    <p class="text-xs text-slate-400">Unlimited games</p>
                </div>
            </div>
            <i class="fas fa-chevron-right text-slate-300 group-hover:text-gold-500 transition"></i>
        </a>
        <a href="deposits.php" class="card p-4 flex items-center justify-between hover:shadow-md transition no-underline group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center"><i class="fas fa-money-bill-wave text-emerald-500"></i></div>
                <div>
                    <p class="font-semibold text-slate-700 text-sm">Review Deposits</p>
                    <p class="text-xs text-slate-400">Approve / reject</p>
                </div>
            </div>
            <i class="fas fa-chevron-right text-slate-300 group-hover:text-gold-500 transition"></i>
        </a>
        <a href="banners.php" class="card p-4 flex items-center justify-between hover:shadow-md transition no-underline group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gold-50 flex items-center justify-center"><i class="fas fa-images text-gold-600"></i></div>
                <div>
                    <p class="font-semibold text-slate-700 text-sm">Manage Banners</p>
                    <p class="text-xs text-slate-400">Homepage slider</p>
                </div>
            </div>
            <i class="fas fa-chevron-right text-slate-300 group-hover:text-gold-500 transition"></i>
        </a>
        <a href="settings.php" class="card p-4 flex items-center justify-between hover:shadow-md transition no-underline group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-violet-50 flex items-center justify-center"><i class="fas fa-bullhorn text-violet-600"></i></div>
                <div>
                    <p class="font-semibold text-slate-700 text-sm">Homepage Settings</p>
                    <p class="text-xs text-slate-400">Notice, logo & currency rates</p>
                </div>
            </div>
            <i class="fas fa-chevron-right text-slate-300 group-hover:text-gold-500 transition"></i>
        </a>
    </div>
</div>

<?php require 'includes/admin_footer.php'; ?>
