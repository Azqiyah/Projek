<?php
$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();

// ── Stats ──────────────────────────────────────────────────────
$totalOrders     = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$pendingOrders   = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'pending'")->fetchColumn();
$totalRevenue    = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status = 'verified'")->fetchColumn();
$totalCustomers  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
$totalProducts   = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1")->fetchColumn();
$pendingPayments = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status = 'uploaded'")->fetchColumn();
$lowStock        = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE stock <= 10 AND is_active = 1")->fetchColumn();
$deliveredOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'delivered'")->fetchColumn();

// ── Revenue this month
$revenueThisMonth = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='verified' AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetchColumn();
$revenueLastMonth = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='verified' AND MONTH(created_at)=MONTH(DATE_SUB(NOW(),INTERVAL 1 MONTH)) AND YEAR(created_at)=YEAR(DATE_SUB(NOW(),INTERVAL 1 MONTH))")->fetchColumn();
$revenueGrowth = $revenueLastMonth > 0 ? round((($revenueThisMonth - $revenueLastMonth) / $revenueLastMonth) * 100, 1) : 0;

// New customers this month
$newCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer' AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetchColumn();

// Orders this week
$ordersThisWeek = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();

// ── Pendapatan hari ini & minggu ini ──────────────────────────
$revenueToday = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='verified' AND DATE(created_at)=CURDATE()")->fetchColumn();
$revenueWeek  = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='verified' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();

// ── Statistik pembayaran ──────────────────────────────────────
$payVerified  = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='verified'")->fetchColumn();
$payUploaded  = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='uploaded'")->fetchColumn();
$payRejected  = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='rejected'")->fetchColumn();
$payPending   = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='pending' AND order_status != 'cancelled'")->fetchColumn();

// ── Grafik harian 14 hari terakhir ───────────────────────────
$dailyData = $pdo->query("
    SELECT DATE(created_at) as day,
           DATE_FORMAT(created_at,'%d %b') as label,
           COALESCE(SUM(total),0) as revenue,
           COUNT(*) as orders
    FROM orders
    WHERE payment_status='verified' AND created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
    GROUP BY DATE(created_at) ORDER BY day ASC
")->fetchAll();

// ── Pesanan baru (untuk real-time notif) ─────────────────────
$latestOrderId = (int)$pdo->query("SELECT COALESCE(MAX(id),0) FROM orders")->fetchColumn();

// ── Recent orders ──────────────────────────────────────────────
$recentOrders = $pdo->query("
    SELECT o.*, u.name as customer_name
    FROM orders o JOIN users u ON o.user_id = u.id
    ORDER BY o.created_at DESC LIMIT 7
")->fetchAll();

// ── Monthly revenue (last 7 months) ───────────────────────────
$monthlyRevenue = $pdo->query("
    SELECT DATE_FORMAT(created_at,'%Y-%m') as month,
           DATE_FORMAT(created_at,'%b') as label,
           COALESCE(SUM(total),0) as revenue,
           COUNT(*) as orders
    FROM orders
    WHERE payment_status='verified' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 MONTH)
    GROUP BY DATE_FORMAT(created_at,'%Y-%m')
    ORDER BY month ASC
")->fetchAll();

// ── Order status breakdown ─────────────────────────────────────
$statusBreakdown = $pdo->query("
    SELECT order_status, COUNT(*) as cnt FROM orders GROUP BY order_status
")->fetchAll(PDO::FETCH_KEY_PAIR);

// ── Top products ───────────────────────────────────────────────
$topProducts = $pdo->query("
    SELECT p.name, p.image, SUM(oi.quantity) as total_sold, SUM(oi.subtotal) as revenue
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    JOIN orders o ON oi.order_id = o.id
    WHERE o.payment_status = 'verified'
    GROUP BY oi.product_id ORDER BY total_sold DESC LIMIT 5
")->fetchAll();

// Max sold for progress bar
$maxSold = !empty($topProducts) ? max(array_column($topProducts, 'total_sold')) : 1;

// ── Recent customers ───────────────────────────────────────────
$recentCustomers = $pdo->query("
    SELECT name, email, created_at FROM users
    WHERE role='customer' ORDER BY created_at DESC LIMIT 5
")->fetchAll();
?>

<!-- ═══════════════════════════════════════════════════════════
     WELCOME BANNER
═══════════════════════════════════════════════════════════ -->
<div class="dash-welcome mb-4">
    <div class="dash-welcome-content">
        <div>
            <h4 class="dash-welcome-title">
                Selamat datang, <?= sanitize(explode(' ', $_SESSION['user_name'] ?? 'Admin')[0]) ?>! 👋
            </h4>
            <p class="dash-welcome-sub">
                <i class="fas fa-calendar-alt me-1"></i>
                <?= date('l, d F Y') ?> &nbsp;·&nbsp;
                <i class="fas fa-clock me-1"></i>
                <span id="liveClock"></span>
            </p>
        </div>
        <div class="dash-welcome-actions">
            <a href="<?= ADMIN_URL ?>/orders.php" class="btn btn-light btn-sm fw-semibold">
                <i class="fas fa-shopping-bag me-1"></i> Pesanan
            </a>
            <a href="<?= ADMIN_URL ?>/products_add.php" class="btn btn-warning btn-sm fw-semibold">
                <i class="fas fa-plus me-1"></i> Produk Baru
            </a>
        </div>
    </div>
    <!-- inline stats -->
    <div class="dash-welcome-stats">
        <div class="dash-welcome-stat">
            <span class="dash-welcome-stat-val"><?= formatRupiah($revenueThisMonth) ?></span>
            <span class="dash-welcome-stat-lbl">Pendapatan Bulan Ini</span>
        </div>
        <div class="dash-welcome-divider"></div>
        <div class="dash-welcome-stat">
            <span class="dash-welcome-stat-val"><?= $ordersThisWeek ?></span>
            <span class="dash-welcome-stat-lbl">Pesanan Minggu Ini</span>
        </div>
        <div class="dash-welcome-divider"></div>
        <div class="dash-welcome-stat">
            <span class="dash-welcome-stat-val"><?= $newCustomers ?></span>
            <span class="dash-welcome-stat-lbl">Pelanggan Baru</span>
        </div>
        <div class="dash-welcome-divider"></div>
        <div class="dash-welcome-stat">
            <span class="dash-welcome-stat-val <?= $revenueGrowth >= 0 ? '' : 'text-danger' ?>" style="color:<?= $revenueGrowth >= 0 ? '#6ee7b7' : '#fca5a5' ?>">
                <?= $revenueGrowth >= 0 ? '+' : '' ?><?= $revenueGrowth ?>%
            </span>
            <span class="dash-welcome-stat-lbl">vs Bulan Lalu</span>
        </div>
    </div>
    <div class="dash-welcome-fish"><i class="fas fa-fish"></i></div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     ALERT NOTIFICATIONS
═══════════════════════════════════════════════════════════ -->
<?php if ($pendingPayments > 0 || $lowStock > 0): ?>
<div class="row g-2 mb-4">
    <?php if ($pendingPayments > 0): ?>
    <div class="col-md-6">
        <div class="dash-alert dash-alert-warning">
            <div class="dash-alert-icon"><i class="fas fa-credit-card"></i></div>
            <div class="flex-1">
                <strong><?= $pendingPayments ?> pembayaran</strong> menunggu verifikasi
            </div>
            <a href="<?= ADMIN_URL ?>/verify_payment.php" class="btn btn-sm btn-warning fw-semibold">
                Verifikasi <i class="fas fa-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($lowStock > 0): ?>
    <div class="col-md-6">
        <div class="dash-alert dash-alert-danger">
            <div class="dash-alert-icon"><i class="fas fa-exclamation-triangle"></i></div>
            <div class="flex-1">
                <strong><?= $lowStock ?> produk</strong> stok hampir habis
            </div>
            <a href="<?= ADMIN_URL ?>/stock.php" class="btn btn-sm btn-danger fw-semibold">
                Kelola <i class="fas fa-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════
     QUICK ACTIONS
═══════════════════════════════════════════════════════════ -->
<div class="dash-quick-actions mb-4">
    <a href="<?= ADMIN_URL ?>/products_add.php" class="dash-quick-btn">
        <div class="dash-quick-icon" style="background:linear-gradient(135deg,#d8f3dc,#b7e4c7); color:#2d6a4f;">
            <i class="fas fa-plus-circle"></i>
        </div>
        <span class="dash-quick-label">Tambah Produk</span>
    </a>
    <a href="<?= ADMIN_URL ?>/orders.php" class="dash-quick-btn">
        <div class="dash-quick-icon" style="background:linear-gradient(135deg,#dbeafe,#bfdbfe); color:#1e6091;">
            <i class="fas fa-shopping-bag"></i>
        </div>
        <span class="dash-quick-label">Kelola Pesanan</span>
    </a>
    <a href="<?= ADMIN_URL ?>/verify_payment.php" class="dash-quick-btn">
        <div class="dash-quick-icon" style="background:linear-gradient(135deg,#fef9c3,#fde68a); color:#b45309;">
            <i class="fas fa-credit-card"></i>
        </div>
        <span class="dash-quick-label">Verifikasi Bayar
            <?php if ($pendingPayments > 0): ?>
            <span class="badge bg-danger ms-1" style="font-size:0.6rem;"><?= $pendingPayments ?></span>
            <?php endif; ?>
        </span>
    </a>
    <a href="<?= ADMIN_URL ?>/stock.php" class="dash-quick-btn">
        <div class="dash-quick-icon" style="background:linear-gradient(135deg,#fee2e2,#fecaca); color:#b91c1c;">
            <i class="fas fa-boxes"></i>
        </div>
        <span class="dash-quick-label">Kelola Stok
            <?php if ($lowStock > 0): ?>
            <span class="badge bg-danger ms-1" style="font-size:0.6rem;"><?= $lowStock ?></span>
            <?php endif; ?>
        </span>
    </a>
</div>

<!-- ═══════════════════════════════════════════════════════════
     STAT CARDS
═══════════════════════════════════════════════════════════ -->
<div class="row g-3 mb-4">

    <!-- Revenue -->
    <div class="col-6 col-xl-3">
        <a href="<?= ADMIN_URL ?>/reports.php?preset=month" style="text-decoration:none;">
        <div class="dash-stat-card dash-stat-green" style="cursor:pointer;" title="Lihat Laporan Pendapatan">
            <div class="dash-stat-icon"><i class="fas fa-wallet"></i></div>
            <div class="dash-stat-body">
                <div class="dash-stat-value"><?= formatRupiah($totalRevenue) ?></div>
                <div class="dash-stat-label">Total Pendapatan</div>
                <div class="dash-stat-sub <?= $revenueGrowth >= 0 ? 'text-success' : 'text-danger' ?>">
                    <i class="fas fa-arrow-<?= $revenueGrowth >= 0 ? 'up' : 'down' ?>"></i>
                    <?= abs($revenueGrowth) ?>% vs bulan lalu
                </div>
            </div>
            <div class="dash-stat-bg-icon"><i class="fas fa-wallet"></i></div>
        </div>
        </a>
    </div>

    <!-- Orders -->
    <div class="col-6 col-xl-3">
        <a href="<?= ADMIN_URL ?>/orders.php" style="text-decoration:none;">
        <div class="dash-stat-card dash-stat-blue" style="cursor:pointer;" title="Kelola Pesanan">
            <div class="dash-stat-icon"><i class="fas fa-shopping-bag"></i></div>
            <div class="dash-stat-body">
                <div class="dash-stat-value"><?= $totalOrders ?></div>
                <div class="dash-stat-label">Total Pesanan</div>
                <div class="dash-stat-sub text-info">
                    <i class="fas fa-clock"></i> <?= $ordersThisWeek ?> minggu ini
                </div>
            </div>
            <?php if ($pendingOrders > 0): ?>
            <span class="dash-stat-badge"><?= $pendingOrders ?> pending</span>
            <?php endif; ?>
            <div class="dash-stat-bg-icon"><i class="fas fa-shopping-bag"></i></div>
        </div>
        </a>
    </div>

    <!-- Customers -->
    <div class="col-6 col-xl-3">
        <a href="<?= ADMIN_URL ?>/customers.php" style="text-decoration:none;">
        <div class="dash-stat-card dash-stat-purple" style="cursor:pointer;" title="Kelola Pelanggan">
            <div class="dash-stat-icon"><i class="fas fa-users"></i></div>
            <div class="dash-stat-body">
                <div class="dash-stat-value"><?= $totalCustomers ?></div>
                <div class="dash-stat-label">Total Pelanggan</div>
                <div class="dash-stat-sub text-success">
                    <i class="fas fa-user-plus"></i> +<?= $newCustomers ?> bulan ini
                </div>
            </div>
            <div class="dash-stat-bg-icon"><i class="fas fa-users"></i></div>
        </div>
        </a>
    </div>

    <!-- Products -->
    <div class="col-6 col-xl-3">
        <a href="<?= ADMIN_URL ?>/products.php" style="text-decoration:none;">
        <div class="dash-stat-card dash-stat-orange" style="cursor:pointer;" title="Kelola Produk">
            <div class="dash-stat-icon"><i class="fas fa-fish"></i></div>
            <div class="dash-stat-body">
                <div class="dash-stat-value"><?= $totalProducts ?></div>
                <div class="dash-stat-label">Produk Aktif</div>
                <div class="dash-stat-sub <?= $lowStock > 0 ? 'text-danger' : 'text-success' ?>">
                    <i class="fas fa-<?= $lowStock > 0 ? 'exclamation-triangle' : 'check-circle' ?>"></i>
                    <?= $lowStock > 0 ? "$lowStock stok rendah" : 'Semua stok aman' ?>
                </div>
            </div>
            <div class="dash-stat-bg-icon"><i class="fas fa-fish"></i></div>
        </div>
        </a>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MINI STATS ROW + REVENUE THIS MONTH
═══════════════════════════════════════════════════════════ -->
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="row g-3 h-100">
            <div class="col-6 col-md-3">
                <div class="dash-mini-card">
                    <div class="dash-mini-icon" style="background:rgba(46,204,113,0.12); color:#27ae60;">
                        <i class="fas fa-check-double"></i>
                    </div>
                    <div>
                        <div class="dash-mini-value"><?= $deliveredOrders ?></div>
                        <div class="dash-mini-label">Selesai</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="dash-mini-card">
                    <div class="dash-mini-icon" style="background:rgba(52,152,219,0.12); color:#2980b9;">
                        <i class="fas fa-truck"></i>
                    </div>
                    <div>
                        <div class="dash-mini-value"><?= $statusBreakdown['ready'] ?? 0 ?></div>
                        <div class="dash-mini-label">Siap Diambil</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="dash-mini-card">
                    <div class="dash-mini-icon" style="background:rgba(243,156,18,0.12); color:#e67e22;">
                        <i class="fas fa-cog"></i>
                    </div>
                    <div>
                        <div class="dash-mini-value"><?= $statusBreakdown['processing'] ?? 0 ?></div>
                        <div class="dash-mini-label">Diproses</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="dash-mini-card">
                    <div class="dash-mini-icon" style="background:rgba(231,76,60,0.12); color:#e74c3c;">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div>
                        <div class="dash-mini-value"><?= $statusBreakdown['cancelled'] ?? 0 ?></div>
                        <div class="dash-mini-label">Dibatalkan</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Revenue this month highlight -->
    <div class="col-lg-4">
        <div class="dash-card h-100">
            <div class="dash-card-body d-flex flex-column justify-content-center gap-3">
                <div class="dash-month-card">
                    <div class="dash-month-icon"><i class="fas fa-chart-line"></i></div>
                    <div>
                        <div class="dash-month-val"><?= formatRupiah($revenueThisMonth) ?></div>
                        <div class="dash-month-lbl">Pendapatan Bulan Ini</div>
                    </div>
                    <div class="dash-month-growth">
                        <div class="dash-month-pct <?= $revenueGrowth >= 0 ? 'text-success' : 'text-danger' ?>">
                            <i class="fas fa-arrow-<?= $revenueGrowth >= 0 ? 'up' : 'down' ?>" style="font-size:0.8rem;"></i>
                            <?= abs($revenueGrowth) ?>%
                        </div>
                        <div style="font-size:0.65rem; color:#aaa;">vs bln lalu</div>
                    </div>
                </div>
                <!-- Completion rate -->
                <?php
                $completionRate = $totalOrders > 0 ? round(($deliveredOrders / $totalOrders) * 100) : 0;
                $pendingRate    = $totalOrders > 0 ? round(($pendingOrders / $totalOrders) * 100) : 0;
                ?>
                <div>
                    <div class="d-flex justify-content-between mb-1">
                        <small class="fw-semibold text-muted">Tingkat Penyelesaian</small>
                        <small class="fw-bold" style="color:#27ae60;"><?= $completionRate ?>%</small>
                    </div>
                    <div style="height:8px; background:#f0f0f0; border-radius:4px; overflow:hidden;">
                        <div style="height:100%; width:<?= $completionRate ?>%; background:linear-gradient(90deg,#2d6a4f,#52b788); border-radius:4px; transition:width 1s ease;"></div>
                    </div>
                </div>
                <div>
                    <div class="d-flex justify-content-between mb-1">
                        <small class="fw-semibold text-muted">Pesanan Pending</small>
                        <small class="fw-bold" style="color:#e67e22;"><?= $pendingRate ?>%</small>
                    </div>
                    <div style="height:8px; background:#f0f0f0; border-radius:4px; overflow:hidden;">
                        <div style="height:100%; width:<?= $pendingRate ?>%; background:linear-gradient(90deg,#e67e22,#f39c12); border-radius:4px; transition:width 1s ease;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     RINGKASAN PENDAPATAN + STATISTIK PEMBAYARAN
═══════════════════════════════════════════════════════════ -->
<div class="row g-3 mb-4">
    <!-- Pendapatan hari ini -->
    <div class="col-6 col-md-3">
        <div class="dash-card p-3 text-center">
            <div class="small text-muted mb-1"><i class="fas fa-sun me-1 text-warning"></i> Hari Ini</div>
            <div class="fw-bold" style="font-size:1.1rem;color:#2d6a4f;"><?= formatRupiah($revenueToday) ?></div>
        </div>
    </div>
    <!-- Pendapatan minggu ini -->
    <div class="col-6 col-md-3">
        <div class="dash-card p-3 text-center">
            <div class="small text-muted mb-1"><i class="fas fa-calendar-week me-1 text-primary"></i> Minggu Ini</div>
            <div class="fw-bold" style="font-size:1.1rem;color:#1e6091;"><?= formatRupiah($revenueWeek) ?></div>
        </div>
    </div>
    <!-- Pembayaran terverifikasi -->
    <div class="col-6 col-md-3">
        <div class="dash-card p-3 text-center">
            <div class="small text-muted mb-1"><i class="fas fa-check-circle me-1 text-success"></i> Terverifikasi</div>
            <div class="fw-bold" style="font-size:1.4rem;color:#27ae60;"><?= $payVerified ?></div>
        </div>
    </div>
    <!-- Pembayaran menunggu/ditolak -->
    <div class="col-6 col-md-3">
        <div class="dash-card p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small text-muted">Menunggu Verifikasi</span>
                <span class="badge bg-warning text-dark"><?= $payUploaded ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small text-muted">Belum Bayar</span>
                <span class="badge bg-secondary"><?= $payPending ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
                <span class="small text-muted">Ditolak</span>
                <span class="badge bg-danger"><?= $payRejected ?></span>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     GRAFIK HARIAN 14 HARI + EKSPOR
═══════════════════════════════════════════════════════════ -->
<div class="dash-card mb-4">
    <div class="dash-card-header">
        <div class="dash-card-title">
            <i class="fas fa-chart-bar"></i> Penjualan Harian (14 Hari Terakhir)
        </div>
        <div class="d-flex gap-2">
            <a href="<?= ADMIN_URL ?>/reports.php?export=excel&date_from=<?= date('Y-m-01') ?>&date_to=<?= date('Y-m-d') ?>" class="btn btn-sm btn-success fw-semibold">
                <i class="fas fa-file-excel me-1"></i> Export Excel
            </a>
            <a href="<?= ADMIN_URL ?>/reports.php" class="dash-card-link">
                Laporan Lengkap
            </a>
        </div>
    </div>
    <div class="dash-card-body">
        <canvas id="dailyChart" height="80"></canvas>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     CHART + TOP PRODUCTS
═══════════════════════════════════════════════════════════ -->
<div class="row g-4 mb-4">

    <!-- Revenue Chart -->
    <div class="col-lg-8">
        <div class="dash-card h-100">
            <div class="dash-card-header">
                <div class="dash-card-title">
                    <i class="fas fa-chart-area"></i> Pendapatan & Pesanan
                </div>
                <span class="dash-card-badge">7 Bulan Terakhir</span>
            </div>
            <div class="dash-card-body" style="padding-top:0.75rem;">
                <canvas id="revenueChart" height="115"></canvas>
            </div>
        </div>
    </div>

    <!-- Order Donut -->
    <div class="col-lg-4">
        <div class="dash-card h-100">
            <div class="dash-card-header">
                <div class="dash-card-title">
                    <i class="fas fa-chart-pie"></i> Status Pesanan
                </div>
            </div>
            <div class="dash-card-body d-flex flex-column align-items-center justify-content-center">
                <canvas id="statusChart" width="180" height="180" style="max-width:180px;"></canvas>
                <div class="dash-donut-legend mt-3 w-100">
                    <?php
                    $statusColors = [
                        'pending'    => ['#f39c12','Pending'],
                        'processing' => ['#3498db','Diproses'],
                        'ready'      => ['#9b59b6','Siap Diambil'],
                        'delivered'  => ['#27ae60','Selesai'],
                        'cancelled'  => ['#e74c3c','Dibatalkan'],
                    ];
                    foreach ($statusColors as $key => [$color, $label]):
                        $cnt = $statusBreakdown[$key] ?? 0;
                        if ($cnt === 0) continue;
                    ?>
                    <div class="dash-legend-item">
                        <span class="dash-legend-dot" style="background:<?= $color ?>"></span>
                        <span class="dash-legend-label"><?= $label ?></span>
                        <span class="dash-legend-val"><?= $cnt ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     TOP PRODUCTS + RECENT CUSTOMERS
═══════════════════════════════════════════════════════════ -->
<div class="row g-4 mb-4">

    <!-- Top Products -->
    <div class="col-lg-7">
        <div class="dash-card h-100">
            <div class="dash-card-header">
                <div class="dash-card-title">
                    <i class="fas fa-trophy"></i> Produk Terlaris
                </div>
                <a href="<?= ADMIN_URL ?>/products.php" class="dash-card-link">Lihat semua</a>
            </div>
            <div class="dash-card-body">
                <?php if (empty($topProducts)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-box-open"></i>
                        <p>Belum ada data penjualan</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($topProducts as $i => $tp):
                        $pct = $maxSold > 0 ? round(($tp['total_sold'] / $maxSold) * 100) : 0;
                        $rankColors = ['#f39c12','#95a5a6','#cd7f32','#2d6a4f','#1e6091'];
                    ?>
                    <div class="dash-product-row">
                        <div class="dash-product-rank" style="background:<?= $rankColors[$i] ?? '#ccc' ?>">
                            <?= $i + 1 ?>
                        </div>
                        <div class="dash-product-info">
                            <div class="dash-product-name"><?= sanitize($tp['name']) ?></div>
                            <div class="dash-product-bar-wrap">
                                <div class="dash-product-bar" style="width:<?= $pct ?>%"></div>
                            </div>
                        </div>
                        <div class="dash-product-stats">
                            <div class="dash-product-sold"><?= number_format($tp['total_sold']) ?> terjual</div>
                            <div class="dash-product-rev"><?= formatRupiah($tp['revenue']) ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent Customers -->
    <div class="col-lg-5">
        <div class="dash-card h-100">
            <div class="dash-card-header">
                <div class="dash-card-title">
                    <i class="fas fa-user-plus"></i> Pelanggan Baru
                </div>
                <a href="<?= ADMIN_URL ?>/customers.php" class="dash-card-link">Lihat semua</a>
            </div>
            <div class="dash-card-body">
                <?php if (empty($recentCustomers)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-users"></i>
                        <p>Belum ada pelanggan</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($recentCustomers as $c):
                        $initial = strtoupper(substr($c['name'], 0, 1));
                        $colors = ['#2d6a4f','#1e6091','#9b59b6','#e67e22','#e74c3c'];
                        $color = $colors[ord($initial) % count($colors)];
                    ?>
                    <div class="dash-customer-row">
                        <div class="dash-customer-avatar" style="background:<?= $color ?>">
                            <?= $initial ?>
                        </div>
                        <div class="dash-customer-info">
                            <div class="dash-customer-name"><?= sanitize($c['name']) ?></div>
                            <div class="dash-customer-email"><?= sanitize($c['email']) ?></div>
                        </div>
                        <div class="dash-customer-time">
                            <?= date('d M', strtotime($c['created_at'])) ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     RECENT ORDERS TABLE
═══════════════════════════════════════════════════════════ -->
<div class="dash-card mb-4">
    <div class="dash-card-header">
        <div class="dash-card-title">
            <i class="fas fa-receipt"></i> Pesanan Terbaru
        </div>
        <a href="<?= ADMIN_URL ?>/orders.php" class="dash-card-link">Lihat semua</a>
    </div>
    <div class="table-responsive">
        <table class="table dash-table mb-0">
            <thead>
                <tr>
                    <th>No. Pesanan</th>
                    <th>Pelanggan</th>
                    <th>Total</th>
                    <th>Pembayaran</th>
                    <th>Status</th>
                    <th>Tanggal</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentOrders)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-5">
                        <i class="fas fa-inbox fa-2x d-block mb-2 opacity-25"></i>
                        Belum ada pesanan
                    </td></tr>
                <?php else: ?>
                    <?php foreach ($recentOrders as $order): ?>
                    <tr>
                        <td>
                            <span class="dash-order-num"><?= sanitize($order['order_number']) ?></span>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="dash-table-avatar">
                                    <?= strtoupper(substr($order['customer_name'], 0, 1)) ?>
                                </div>
                                <span class="fw-medium"><?= sanitize($order['customer_name']) ?></span>
                            </div>
                        </td>
                        <td class="fw-bold" style="color:var(--primary)"><?= formatRupiah($order['total']) ?></td>
                        <td><?= getPaymentStatusBadge($order['payment_status']) ?></td>
                        <td><?= getOrderStatusBadge($order['order_status']) ?></td>
                        <td><small class="text-muted"><?= formatDateTime($order['created_at']) ?></small></td>
                        <td>
                            <a href="<?= ADMIN_URL ?>/order_detail.php?id=<?= $order['id'] ?>"
                               class="btn btn-sm dash-btn-view">
                                <i class="fas fa-eye me-1"></i> Detail
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$chartLabels  = json_encode(array_column($monthlyRevenue, 'label'));
$chartRevenue = json_encode(array_column($monthlyRevenue, 'revenue'));
$chartOrders  = json_encode(array_column($monthlyRevenue, 'orders'));

$dailyLabels  = json_encode(array_column($dailyData, 'label'));
$dailyRevenue = json_encode(array_column($dailyData, 'revenue'));
$dailyOrders  = json_encode(array_column($dailyData, 'orders'));

$donutLabels = [];
$donutData   = [];
$donutColors = [];
foreach ($statusColors as $key => [$color, $label]) {
    $cnt = $statusBreakdown[$key] ?? 0;
    if ($cnt > 0) {
        $donutLabels[] = $label;
        $donutData[]   = $cnt;
        $donutColors[] = $color;
    }
}
$donutLabelsJson = json_encode($donutLabels);
$donutDataJson   = json_encode($donutData);
$donutColorsJson = json_encode($donutColors);

$extraJs = <<<JS
<script>
// ── Live clock ──────────────────────────────────────────────
(function() {
    const el = document.getElementById('liveClock');
    if (!el) return;
    function tick() {
        const now = new Date();
        el.textContent = now.toLocaleTimeString('id-ID', {hour:'2-digit',minute:'2-digit',second:'2-digit'});
    }
    tick(); setInterval(tick, 1000);
})();

// ── Real-time notifikasi pesanan baru ───────────────────────
(function() {
    let lastId = $latestOrderId;
    function checkNew() {
        fetch('<?= ADMIN_URL ?>/notif_api.php')
            .then(r => r.json())
            .then(data => {
                const orders = data.filter(n => n.type === 'order');
                if (orders.length > 0) {
                    // Cek apakah ada yang lebih baru dari lastId
                    fetch('<?= ADMIN_URL ?>/new_order_check.php?since=' + lastId)
                        .then(r => r.json())
                        .then(d => {
                            if (d.count > 0) {
                                lastId = d.latest_id;
                                showNewOrderToast(d.count, d.customer);
                            }
                        }).catch(() => {});
                }
            }).catch(() => {});
    }
    setInterval(checkNew, 30000); // cek tiap 30 detik

    window.showNewOrderToast = function(count, customer) {
        const t = document.createElement('div');
        t.style.cssText = 'position:fixed;bottom:24px;right:24px;background:#1b4332;color:#fff;padding:1rem 1.25rem;border-radius:14px;font-size:0.88rem;font-weight:600;z-index:9999;box-shadow:0 8px 28px rgba(0,0,0,0.25);max-width:300px;animation:slideIn .3s ease;';
        t.innerHTML = '<div style="display:flex;align-items:center;gap:.75rem;"><div style="width:36px;height:36px;background:#52b788;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><i class="fas fa-shopping-bag"></i></div><div><div>' + count + ' Pesanan Baru!</div><div style="font-weight:400;font-size:.78rem;color:rgba(255,255,255,.7);">' + (customer || 'Pelanggan baru') + '</div></div></div>';
        document.body.appendChild(t);
        setTimeout(() => { t.style.opacity='0'; t.style.transition='opacity .4s'; setTimeout(() => t.remove(), 400); }, 5000);
        // Update badge notif
        document.getElementById('notifDot').style.display = 'block';
    };
})();

// ── Grafik Harian ────────────────────────────────────────────
const ctxDaily = document.getElementById('dailyChart').getContext('2d');
new Chart(ctxDaily, {
    type: 'bar',
    data: {
        labels: $dailyLabels,
        datasets: [{
            label: 'Pendapatan (Rp)',
            data: $dailyRevenue,
            backgroundColor: function(ctx) {
                const g = ctx.chart.ctx.createLinearGradient(0, 0, 0, 200);
                g.addColorStop(0, 'rgba(0,184,184,0.85)');
                g.addColorStop(1, 'rgba(0,97,107,0.6)');
                return g;
            },
            borderColor: 'transparent',
            borderRadius: 8,
            yAxisID: 'y'
        },{
            type: 'line',
            label: 'Pesanan',
            data: $dailyOrders,
            borderColor: '#f39c12',
            backgroundColor: 'rgba(243,156,18,0.1)',
            borderWidth: 2,
            pointRadius: 4,
            pointBackgroundColor: '#fff',
            pointBorderColor: '#f39c12',
            fill: true,
            tension: 0.4,
            yAxisID: 'y1'
        }]
    },
    options: {
        responsive: true,
        animation: { duration: 1000, easing: 'easeOutQuart' },
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: {
                position: 'top',
                labels: { usePointStyle: true, pointStyle: 'circle', padding: 16, font: { family: 'Poppins', size: 11 }, color: '#555' }
            },
            tooltip: {
                backgroundColor: 'rgba(0,60,70,0.95)',
                titleFont: { family: 'Poppins', size: 12, weight: '600' },
                bodyFont: { family: 'Poppins', size: 11 },
                padding: 12, cornerRadius: 10,
                callbacks: {
                    label: function(c) {
                        if (c.datasetIndex === 0) return '  Rp ' + Number(c.raw).toLocaleString('id-ID');
                        return '  ' + c.raw + ' pesanan';
                    }
                }
            }
        },
        scales: {
            x: { grid: { display: false }, ticks: { font: { family: 'Poppins', size: 10 }, color: '#888' } },
            y: {
                position: 'left',
                grid: { color: 'rgba(0,0,0,0.04)' },
                ticks: {
                    font: { family: 'Poppins', size: 10 }, color: '#888',
                    callback: v => v >= 1000000 ? 'Rp '+(v/1000000).toFixed(1)+'jt' : 'Rp '+(v/1000).toFixed(0)+'k'
                }
            },
            y1: {
                position: 'right',
                grid: { drawOnChartArea: false },
                ticks: { font: { family: 'Poppins', size: 10 }, color: '#888' }
            }
        }
    }
});

// ── Grafik Bulanan ───────────────────────────────────────────

// ── Animate counters ────────────────────────────────────────
function animateCounter(el, target, prefix, suffix, duration) {
    prefix = prefix || ''; suffix = suffix || ''; duration = duration || 1200;
    const start = performance.now();
    function update(now) {
        const elapsed = now - start;
        const progress = Math.min(elapsed / duration, 1);
        const ease = 1 - Math.pow(1 - progress, 3);
        const current = Math.round(ease * target);
        el.textContent = prefix + current.toLocaleString('id-ID') + suffix;
        if (progress < 1) requestAnimationFrame(update);
    }
    requestAnimationFrame(update);
}

// Observe stat values and animate when visible
const observer = new IntersectionObserver(function(entries) {
    entries.forEach(function(entry) {
        if (entry.isIntersecting) {
            const el = entry.target;
            const raw = el.dataset.raw;
            if (!raw) return;
            const num = parseFloat(raw);
            if (el.dataset.type === 'currency') {
                animateCounter(el, num, 'Rp ', '', 1400);
            } else {
                animateCounter(el, num, '', '', 1000);
            }
            observer.unobserve(el);
        }
    });
}, { threshold: 0.3 });

document.querySelectorAll('.dash-stat-value').forEach(function(el) {
    observer.observe(el);
});

// ── Revenue Chart (Bulanan) ──────────────────────────────────
const ctx1 = document.getElementById('revenueChart').getContext('2d');
const gradGreen = ctx1.createLinearGradient(0, 0, 0, 280);
gradGreen.addColorStop(0, 'rgba(45,106,79,0.3)');
gradGreen.addColorStop(1, 'rgba(45,106,79,0)');
const gradBlue = ctx1.createLinearGradient(0, 0, 0, 280);
gradBlue.addColorStop(0, 'rgba(30,96,145,0.25)');
gradBlue.addColorStop(1, 'rgba(30,96,145,0)');

new Chart(ctx1, {
    data: {
        labels: $chartLabels,
        datasets: [{
            type: 'bar',
            label: 'Pendapatan',
            data: $chartRevenue,
            backgroundColor: function(ctx) {
                const g = ctx.chart.ctx.createLinearGradient(0, 0, 0, 300);
                g.addColorStop(0, 'rgba(45,106,79,0.85)');
                g.addColorStop(1, 'rgba(82,183,136,0.6)');
                return g;
            },
            borderColor: 'transparent',
            borderWidth: 0,
            borderRadius: 10,
            borderSkipped: false,
            yAxisID: 'y'
        },{
            type: 'line',
            label: 'Pesanan',
            data: $chartOrders,
            borderColor: '#1e6091',
            backgroundColor: gradBlue,
            borderWidth: 2.5,
            pointRadius: 5,
            pointBackgroundColor: '#fff',
            pointBorderColor: '#1e6091',
            pointBorderWidth: 2.5,
            pointHoverRadius: 7,
            fill: true,
            tension: 0.45,
            yAxisID: 'y1'
        }]
    },
    options: {
        responsive: true,
        animation: { duration: 1200, easing: 'easeOutQuart' },
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: {
                position: 'top',
                labels: {
                    usePointStyle: true, pointStyle: 'circle',
                    padding: 20, font: { family: 'Poppins', size: 12 },
                    color: '#555'
                }
            },
            tooltip: {
                backgroundColor: 'rgba(27,67,50,0.95)',
                titleFont: { family: 'Poppins', size: 12, weight: '600' },
                bodyFont: { family: 'Poppins', size: 12 },
                padding: 14, cornerRadius: 12,
                borderColor: 'rgba(82,183,136,0.3)', borderWidth: 1,
                callbacks: {
                    label: function(c) {
                        if (c.datasetIndex === 0)
                            return '  Rp ' + Number(c.raw).toLocaleString('id-ID');
                        return '  ' + c.raw + ' pesanan';
                    }
                }
            }
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { family: 'Poppins', size: 11 }, color: '#888' }
            },
            y: {
                position: 'left',
                grid: { color: 'rgba(0,0,0,0.04)', drawBorder: false },
                ticks: {
                    font: { family: 'Poppins', size: 11 }, color: '#888',
                    callback: v => 'Rp ' + (v >= 1000000 ? (v/1000000).toFixed(1)+'jt' : (v/1000).toFixed(0)+'k')
                }
            },
            y1: {
                position: 'right',
                grid: { drawOnChartArea: false },
                ticks: { font: { family: 'Poppins', size: 11 }, color: '#888' }
            }
        }
    }
});

// ── Donut Chart ──────────────────────────────────────────────
const ctx2 = document.getElementById('statusChart').getContext('2d');
new Chart(ctx2, {
    type: 'doughnut',
    data: {
        labels: $donutLabelsJson,
        datasets: [{
            data: $donutDataJson,
            backgroundColor: $donutColorsJson,
            borderWidth: 4,
            borderColor: '#fff',
            hoverOffset: 10,
            hoverBorderWidth: 2
        }]
    },
    options: {
        cutout: '70%',
        animation: { animateRotate: true, duration: 1200, easing: 'easeOutQuart' },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: 'rgba(27,67,50,0.95)',
                titleFont: { family: 'Poppins', size: 12, weight: '600' },
                bodyFont: { family: 'Poppins', size: 12 },
                padding: 12, cornerRadius: 10,
                borderColor: 'rgba(82,183,136,0.3)', borderWidth: 1
            }
        }
    }
});
</script>
JS;
?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
