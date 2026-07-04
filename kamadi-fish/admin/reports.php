<?php
$pageTitle = 'Laporan Penjualan';

// ── Export Excel ───────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    require_once __DIR__ . '/../config/database.php';
    require_once __DIR__ . '/../includes/functions.php';
    startSession(); requireAdmin();
    $pdo      = getDB();
    $dateFrom = trim($_GET['date_from'] ?? date('Y-m-01'));
    $dateTo   = trim($_GET['date_to']   ?? date('Y-m-d'));
    $stmt = $pdo->prepare("
        SELECT o.order_number, u.name AS customer, u.email,
               o.total, o.payment_method, o.payment_status, o.order_status,
               DATE_FORMAT(o.created_at,'%d/%m/%Y %H:%i') AS tanggal
        FROM orders o JOIN users u ON o.user_id=u.id
        WHERE DATE(o.created_at) BETWEEN ? AND ?
        ORDER BY o.created_at DESC
    ");
    $stmt->execute([$dateFrom,$dateTo]);
    $rows = $stmt->fetchAll();
    if (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-'.$dateFrom.'_'.$dateTo.'.csv"');
    header('Pragma: no-cache');
    $out = fopen('php://output','w');
    fputs($out,"\xEF\xBB\xBF");
    fputcsv($out,['No. Pesanan','Pelanggan','Email','Total','Metode Bayar','Status Bayar','Status Pesanan','Tanggal'],';');
    foreach ($rows as $r) fputcsv($out,[$r['order_number'],$r['customer'],$r['email'],$r['total'],strtoupper($r['payment_method']),$r['payment_status'],$r['order_status'],$r['tanggal']],';');
    fclose($out); exit;
}

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
$pdo = getDB();

// ── Periode presets ────────────────────────────────────────
$preset   = $_GET['preset'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo   = $_GET['date_to']   ?? '';

if ($preset === 'today')  { $dateFrom = $dateTo = date('Y-m-d'); }
elseif ($preset === 'week')  { $dateFrom = date('Y-m-d',strtotime('monday this week')); $dateTo = date('Y-m-d'); }
elseif ($preset === 'month') { $dateFrom = date('Y-m-01'); $dateTo = date('Y-m-d'); }
elseif ($preset === 'year')  { $dateFrom = date('Y-01-01'); $dateTo = date('Y-12-31'); }
else {
    if (!$dateFrom) $dateFrom = date('Y-m-01');
    if (!$dateTo)   $dateTo   = date('Y-m-d');
}

// ── Queries ────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT COUNT(*) as total_orders, COALESCE(SUM(total),0) as total_revenue, COALESCE(AVG(total),0) as avg_order, COUNT(DISTINCT user_id) as unique_customers FROM orders WHERE payment_status='verified' AND DATE(created_at) BETWEEN ? AND ?");
$stmt->execute([$dateFrom,$dateTo]); $summary = $stmt->fetch();

// Vs periode sebelumnya
$days   = max(1,(strtotime($dateTo)-strtotime($dateFrom))/86400+1);
$prevTo = date('Y-m-d',strtotime($dateFrom)-86400);
$prevFrom = date('Y-m-d',strtotime($prevTo)-($days-1)*86400);
$stmt2 = $pdo->prepare("SELECT COALESCE(SUM(total),0) as rev, COUNT(*) as cnt FROM orders WHERE payment_status='verified' AND DATE(created_at) BETWEEN ? AND ?");
$stmt2->execute([$prevFrom,$prevTo]); $prev = $stmt2->fetch();
$revGrowth = $prev['rev']>0 ? round((($summary['total_revenue']-$prev['rev'])/$prev['rev'])*100,1) : 0;
$ordGrowth = $prev['cnt']>0 ? round((($summary['total_orders']-$prev['cnt'])/$prev['cnt'])*100,1) : 0;

$stmt = $pdo->prepare("SELECT DATE(created_at) as dt, DATE_FORMAT(created_at,'%d %b') as label, COUNT(*) as orders, SUM(total) as revenue FROM orders WHERE payment_status='verified' AND DATE(created_at) BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY dt ASC");
$stmt->execute([$dateFrom,$dateTo]); $dailyRevenue = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT p.name, SUM(oi.quantity) as total_qty, SUM(oi.subtotal) as revenue FROM order_items oi JOIN products p ON oi.product_id=p.id JOIN orders o ON oi.order_id=o.id WHERE o.payment_status='verified' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY oi.product_id ORDER BY revenue DESC LIMIT 8");
$stmt->execute([$dateFrom,$dateTo]); $topProducts = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT order_status,COUNT(*) as cnt FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY order_status");
$stmt->execute([$dateFrom,$dateTo]); $ordersByStatus = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$stmt = $pdo->prepare("SELECT payment_method,COUNT(*) as cnt,COALESCE(SUM(total),0) as rev FROM orders WHERE payment_status='verified' AND DATE(created_at) BETWEEN ? AND ? GROUP BY payment_method");
$stmt->execute([$dateFrom,$dateTo]); $byMethod = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT o.*,u.name as customer_name FROM orders o JOIN users u ON o.user_id=u.id WHERE o.payment_status='verified' AND DATE(o.created_at) BETWEEN ? AND ? ORDER BY o.created_at DESC LIMIT 15");
$stmt->execute([$dateFrom,$dateTo]); $recentOrders = $stmt->fetchAll();
?>

<style>
/* ── Filter card ── */
.rp-filter { background:#fff; border-radius:16px; padding:1rem 1.3rem; box-shadow:0 2px 12px rgba(0,0,0,.06); border:1.5px solid #f0f0f0; margin-bottom:1.5rem; }
.rp-preset { display:inline-flex; align-items:center; gap:.3rem; padding:.38rem .9rem; border-radius:20px; font-size:.8rem; font-weight:700; border:1.5px solid #e0e0e0; text-decoration:none; color:#555; background:#fff; transition:all .2s; white-space:nowrap; }
.rp-preset:hover { border-color:#2d6a4f; color:#2d6a4f; background:#f0faf5; }
.rp-preset.active { background:#2d6a4f; color:#fff; border-color:#2d6a4f; }

/* ── Stat cards ── */
.rp-stat { background:#fff; border-radius:16px; padding:1.2rem 1.3rem; box-shadow:0 3px 16px rgba(0,0,0,.07); border:1.5px solid #f0f0f0; position:relative; overflow:hidden; }
.rp-stat::after { content:''; position:absolute; top:0; left:0; right:0; height:3px; background:var(--accent); border-radius:16px 16px 0 0; }
.rp-stat-icon { width:46px; height:46px; border-radius:13px; display:flex; align-items:center; justify-content:center; font-size:1.1rem; flex-shrink:0; margin-bottom:.75rem; }
.rp-stat-val  { font-size:1.45rem; font-weight:900; color:#1a1a2e; line-height:1; margin-bottom:.2rem; }
.rp-stat-lbl  { font-size:.74rem; color:#888; }
.rp-stat-growth { font-size:.72rem; font-weight:700; display:inline-flex; align-items:center; gap:.2rem; padding:.18rem .5rem; border-radius:20px; margin-top:.4rem; }
.growth-up   { background:#d1fae5; color:#065f46; }
.growth-down { background:#fee2e2; color:#991b1b; }
.growth-flat { background:#f3f4f6; color:#6b7280; }

/* ── Panel ── */
.rp-panel { background:#fff; border-radius:18px; box-shadow:0 3px 16px rgba(0,0,0,.07); border:1.5px solid #f0f0f0; overflow:hidden; }
.rp-panel-header { padding:1rem 1.3rem; border-bottom:1px solid #f0f0f0; display:flex; align-items:center; justify-content:space-between; background:linear-gradient(135deg,#f8fffe,#fff); }
.rp-panel-title { font-size:.9rem; font-weight:700; color:#1a1a2e; display:flex; align-items:center; gap:.5rem; }
.rp-panel-title i { color:#2d6a4f; }

/* ── Table ── */
.rp-table { font-size:.83rem; margin:0; }
.rp-table thead th { background:linear-gradient(135deg,#1b4332,#2d6a4f); color:rgba(255,255,255,.9); font-size:.71rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; padding:.8rem 1rem; border:none; white-space:nowrap; }
.rp-table tbody tr { border-bottom:1px solid #f4f5f7; transition:background .15s; }
.rp-table tbody tr:nth-child(even) { background:#fafbfc; }
.rp-table tbody tr:hover { background:#f0fdfd !important; }
.rp-table tbody td { padding:.8rem 1rem; vertical-align:middle; border:none; }

/* ── Method badge ── */
.rp-method { display:inline-flex; align-items:center; gap:.3rem; padding:.28rem .65rem; border-radius:20px; font-size:.72rem; font-weight:700; }

/* ── Period label ── */
.rp-period { background:#f0faf5; border:1px solid #d8f3dc; border-radius:8px; padding:.35rem .85rem; font-size:.78rem; font-weight:600; color:#2d6a4f; }
</style>

<!-- ══ HEADER ══════════════════════════════════════════════ -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Laporan Penjualan</h5>
        <span class="rp-period"><i class="fas fa-calendar me-1"></i><?= date('d M Y',strtotime($dateFrom)) ?> — <?= date('d M Y',strtotime($dateTo)) ?></span>
    </div>
    <a href="?export=excel&date_from=<?= $dateFrom ?>&date_to=<?= $dateTo ?>"
       class="btn btn-sm btn-success fw-semibold" style="border-radius:10px;">
        <i class="fas fa-file-excel me-1"></i> Export Excel
    </a>
</div>

<!-- ══ FILTER CARD ═════════════════════════════════════════ -->
<div class="rp-filter">
    <!-- Preset buttons -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="?preset=today"  class="rp-preset <?= $preset==='today' ?'active':'' ?>"><i class="fas fa-sun me-1"></i>Hari Ini</a>
        <a href="?preset=week"   class="rp-preset <?= $preset==='week'  ?'active':'' ?>"><i class="fas fa-calendar-week me-1"></i>Minggu Ini</a>
        <a href="?preset=month"  class="rp-preset <?= $preset==='month' ?'active':'' ?>"><i class="fas fa-calendar me-1"></i>Bulan Ini</a>
        <a href="?preset=year"   class="rp-preset <?= $preset==='year'  ?'active':'' ?>"><i class="fas fa-calendar-alt me-1"></i>Tahun Ini</a>
        <span style="border-left:1px solid #e0e0e0;margin:0 .25rem;"></span>
        <span class="rp-preset" style="background:#f4f5f7;cursor:default;color:#888;">Custom:</span>
    </div>
    <form method="GET" action="" class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
            <label class="form-label small fw-semibold mb-1">Dari Tanggal</label>
            <input type="date" name="date_from" class="form-control form-control-sm"
                   value="<?= sanitize($dateFrom) ?>" style="border-color:#e0e0e0;">
        </div>
        <div class="col-12 col-md-4">
            <label class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
            <input type="date" name="date_to" class="form-control form-control-sm"
                   value="<?= sanitize($dateTo) ?>" style="border-color:#e0e0e0;">
        </div>
        <div class="col-12 col-md-4">
            <button type="submit" class="btn btn-primary btn-sm w-100" style="border-radius:10px;background:#2d6a4f;border-color:#2d6a4f;">
                <i class="fas fa-filter me-1"></i> Terapkan Filter
            </button>
        </div>
    </form>
</div>

<!-- ══ STAT CARDS ══════════════════════════════════════════ -->
<div class="row g-3 mb-4">
    <!-- Pendapatan -->
    <div class="col-6 col-xl-3">
        <div class="rp-stat" style="--accent:linear-gradient(90deg,#065f46,#059669);">
            <div class="rp-stat-icon" style="background:#d1fae5;color:#065f46;"><i class="fas fa-wallet"></i></div>
            <div class="rp-stat-val"><?= formatRupiah($summary['total_revenue']) ?></div>
            <div class="rp-stat-lbl">Total Pendapatan</div>
            <div class="rp-stat-growth <?= $revGrowth>0?'growth-up':($revGrowth<0?'growth-down':'growth-flat') ?>">
                <i class="fas fa-arrow-<?= $revGrowth>=0?'up':'down' ?>"></i>
                <?= abs($revGrowth) ?>% vs periode sebelumnya
            </div>
        </div>
    </div>
    <!-- Pesanan -->
    <div class="col-6 col-xl-3">
        <div class="rp-stat" style="--accent:linear-gradient(90deg,#1e40af,#3b82f6);">
            <div class="rp-stat-icon" style="background:#dbeafe;color:#1e40af;"><i class="fas fa-shopping-bag"></i></div>
            <div class="rp-stat-val"><?= $summary['total_orders'] ?></div>
            <div class="rp-stat-lbl">Pesanan Terverifikasi</div>
            <div class="rp-stat-growth <?= $ordGrowth>0?'growth-up':($ordGrowth<0?'growth-down':'growth-flat') ?>">
                <i class="fas fa-arrow-<?= $ordGrowth>=0?'up':'down' ?>"></i>
                <?= abs($ordGrowth) ?>% vs periode sebelumnya
            </div>
        </div>
    </div>
    <!-- Rata-rata -->
    <div class="col-6 col-xl-3">
        <div class="rp-stat" style="--accent:linear-gradient(90deg,#7c3aed,#a78bfa);">
            <div class="rp-stat-icon" style="background:#ede9fe;color:#7c3aed;"><i class="fas fa-chart-line"></i></div>
            <div class="rp-stat-val" style="font-size:1.1rem;"><?= formatRupiah($summary['avg_order']) ?></div>
            <div class="rp-stat-lbl">Rata-rata per Pesanan</div>
        </div>
    </div>
    <!-- Pelanggan -->
    <div class="col-6 col-xl-3">
        <div class="rp-stat" style="--accent:linear-gradient(90deg,#b45309,#f59e0b);">
            <div class="rp-stat-icon" style="background:#fef3c7;color:#b45309;"><i class="fas fa-users"></i></div>
            <div class="rp-stat-val"><?= $summary['unique_customers'] ?></div>
            <div class="rp-stat-lbl">Pelanggan Bertransaksi</div>
        </div>
    </div>
</div>

<!-- ══ GRAFIK + STATUS ═════════════════════════════════════ -->
<div class="row g-3 mb-4">
    <!-- Grafik pendapatan harian -->
    <div class="col-lg-8">
        <div class="rp-panel h-100">
            <div class="rp-panel-header">
                <div class="rp-panel-title"><i class="fas fa-chart-area"></i> Pendapatan Harian</div>
                <span class="rp-period"><?= count($dailyRevenue) ?> hari data</span>
            </div>
            <div style="padding:1rem;">
                <?php if (empty($dailyRevenue)): ?>
                <div class="text-center text-muted py-5">
                    <i class="fas fa-chart-area fa-3x d-block mb-2 opacity-15"></i>
                    Tidak ada data untuk periode ini
                </div>
                <?php else: ?>
                <canvas id="dailyChart" height="110"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Status pesanan + metode bayar -->
    <div class="col-lg-4">
        <div class="rp-panel mb-3">
            <div class="rp-panel-header">
                <div class="rp-panel-title"><i class="fas fa-chart-donut"></i> Status Pesanan</div>
            </div>
            <div style="padding:1rem;">
                <?php if (empty($ordersByStatus)): ?>
                <div class="text-center text-muted py-3 small">Tidak ada data</div>
                <?php else: ?>
                <canvas id="statusChart" height="170"></canvas>
                <div class="mt-2">
                    <?php
                    $stLabels = ['pending'=>'Menunggu','processing'=>'Diproses','ready'=>'Siap Diambil','delivered'=>'Selesai','cancelled'=>'Dibatalkan'];
                    $stColors = ['pending'=>'#f59e0b','processing'=>'#3b82f6','ready'=>'#8b5cf6','delivered'=>'#10b981','cancelled'=>'#ef4444'];
                    foreach ($ordersByStatus as $st => $cnt): ?>
                    <div class="d-flex justify-content-between align-items-center py-1" style="font-size:.78rem;border-bottom:1px solid #f4f5f7;">
                        <div class="d-flex align-items-center gap-2">
                            <div style="width:8px;height:8px;border-radius:50%;background:<?= $stColors[$st]??'#888' ?>;flex-shrink:0;"></div>
                            <?= $stLabels[$st] ?? $st ?>
                        </div>
                        <strong><?= $cnt ?></strong>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Metode pembayaran -->
        <div class="rp-panel">
            <div class="rp-panel-header">
                <div class="rp-panel-title"><i class="fas fa-credit-card"></i> Metode Pembayaran</div>
            </div>
            <div style="padding:.75rem 1rem;">
                <?php if (empty($byMethod)): ?>
                <div class="text-muted small text-center py-2">Tidak ada data</div>
                <?php else: ?>
                <?php foreach ($byMethod as $m): ?>
                <div class="d-flex justify-content-between align-items-center py-2" style="border-bottom:1px solid #f4f5f7;font-size:.82rem;">
                    <div>
                        <span class="rp-method" style="background:#f0fdfd;color:#006064;">
                            <i class="fas fa-<?= $m['payment_method']==='qris'?'qrcode':'university' ?>" style="font-size:.65rem;"></i>
                            <?= strtoupper($m['payment_method']) ?>
                        </span>
                    </div>
                    <div class="text-end">
                        <div class="fw-bold" style="color:#1b4332;"><?= formatRupiah($m['rev']) ?></div>
                        <div class="text-muted" style="font-size:.7rem;"><?= $m['cnt'] ?> transaksi</div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ══ PRODUK TERLARIS ═════════════════════════════════════ -->
<div class="rp-panel mb-4">
    <div class="rp-panel-header">
        <div class="rp-panel-title"><i class="fas fa-trophy"></i> Produk Terlaris</div>
        <span class="text-muted" style="font-size:.78rem;"><?= count($topProducts) ?> produk</span>
    </div>
    <div class="table-responsive">
        <table class="table rp-table">
            <thead>
                <tr><th>#</th><th>Produk</th><th>Qty Terjual</th><th>Pendapatan</th><th>Kontribusi</th></tr>
            </thead>
            <tbody>
            <?php if (empty($topProducts)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada data untuk periode ini</td></tr>
            <?php else: ?>
            <?php
            $totalRev = array_sum(array_column($topProducts,'revenue'));
            $rankColors = ['#f59e0b','#94a3b8','#cd7f32','#2d6a4f','#1e6091','#7c3aed','#ef4444','#0ea5e9'];
            foreach ($topProducts as $i => $tp):
                $pct = $totalRev>0 ? round($tp['revenue']/$totalRev*100,1) : 0;
            ?>
            <tr>
                <td>
                    <div style="width:26px;height:26px;border-radius:8px;background:<?= $rankColors[$i]??'#888' ?>;color:#fff;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800;">
                        <?= $i+1 ?>
                    </div>
                </td>
                <td class="fw-semibold"><?= sanitize($tp['name']) ?></td>
                <td>
                    <span style="background:#f0fdfd;color:#006064;padding:.25rem .6rem;border-radius:20px;font-size:.75rem;font-weight:700;">
                        <?= $tp['total_qty'] ?> unit
                    </span>
                </td>
                <td class="fw-bold" style="color:#065f46;"><?= formatRupiah($tp['revenue']) ?></td>
                <td style="min-width:130px;">
                    <div class="d-flex align-items-center gap-2">
                        <div style="flex:1;height:7px;background:#f0f0f0;border-radius:4px;overflow:hidden;">
                            <div style="width:<?= $pct ?>%;height:100%;background:linear-gradient(90deg,#2d6a4f,#52b788);border-radius:4px;"></div>
                        </div>
                        <small class="fw-semibold" style="color:#2d6a4f;min-width:34px;"><?= $pct ?>%</small>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ══ TABEL PESANAN ═══════════════════════════════════════ -->
<div class="rp-panel">
    <div class="rp-panel-header">
        <div class="rp-panel-title"><i class="fas fa-receipt"></i> Pesanan Terverifikasi</div>
        <small class="text-muted"><?= count($recentOrders) ?> pesanan</small>
    </div>
    <div class="table-responsive">
        <table class="table rp-table">
            <thead>
                <tr><th>No. Pesanan</th><th>Pelanggan</th><th>Total</th><th>Metode</th><th>Status</th><th>Tanggal</th></tr>
            </thead>
            <tbody>
            <?php if (empty($recentOrders)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada data untuk periode ini</td></tr>
            <?php else: ?>
            <?php foreach ($recentOrders as $o): ?>
            <tr>
                <td><span style="font-family:'Courier New',monospace;font-size:.78rem;font-weight:700;background:#f4f5f7;padding:.2rem .45rem;border-radius:6px;"><?= sanitize($o['order_number']) ?></span></td>
                <td class="fw-semibold" style="font-size:.85rem;"><?= sanitize($o['customer_name']) ?></td>
                <td class="fw-bold" style="color:#065f46;"><?= formatRupiah($o['total']) ?></td>
                <td><span class="rp-method" style="background:#f0fdfd;color:#006064;font-size:.72rem;"><?= strtoupper($o['payment_method']) ?></span></td>
                <td><?= getOrderStatusBadge($o['order_status']) ?></td>
                <td><small class="text-muted" style="font-size:.75rem;"><?= formatDateTime($o['created_at']) ?></small></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$chartLabels  = json_encode(array_column($dailyRevenue,'label'));
$chartRevData = json_encode(array_column($dailyRevenue,'revenue'));
$chartOrdData = json_encode(array_column($dailyRevenue,'orders'));
$stKeys   = json_encode(array_keys($ordersByStatus));
$stVals   = json_encode(array_values($ordersByStatus));
$stColors = json_encode(array_values(array_map(fn($k)=>['pending'=>'#f59e0b','processing'=>'#3b82f6','ready'=>'#8b5cf6','delivered'=>'#10b981','cancelled'=>'#ef4444'][$k]??'#888',array_keys($ordersByStatus))));

$extraJs = <<<JS
<script>
// ── Grafik Harian ────────────────────────────────────────
const dCtx = document.getElementById('dailyChart');
if (dCtx) {
    const grad = dCtx.getContext('2d').createLinearGradient(0,0,0,300);
    grad.addColorStop(0,'rgba(45,106,79,.5)');
    grad.addColorStop(1,'rgba(45,106,79,0)');
    new Chart(dCtx.getContext('2d'),{
        data:{
            labels: $chartLabels,
            datasets:[
                {type:'bar', label:'Pendapatan', data:$chartRevData, backgroundColor:'rgba(45,106,79,.75)', borderRadius:6, borderSkipped:false, yAxisID:'y'},
                {type:'line',label:'Pesanan',    data:$chartOrdData, borderColor:'#f59e0b', backgroundColor:'rgba(245,158,11,.1)', borderWidth:2.5, pointRadius:5, pointBackgroundColor:'#fff', pointBorderColor:'#f59e0b', fill:true, tension:.4, yAxisID:'y1'}
            ]
        },
        options:{
            responsive:true,
            interaction:{mode:'index',intersect:false},
            plugins:{
                legend:{position:'top',labels:{usePointStyle:true,pointStyle:'circle',padding:16,font:{family:'Poppins',size:11},color:'#555'}},
                tooltip:{backgroundColor:'rgba(27,67,50,.95)',titleFont:{family:'Poppins',size:12,weight:'600'},bodyFont:{family:'Poppins',size:11},padding:12,cornerRadius:10,callbacks:{label:c=>c.datasetIndex===0?'  Rp '+Number(c.raw).toLocaleString('id-ID'):'  '+c.raw+' pesanan'}}
            },
            scales:{
                x:{grid:{display:false},ticks:{font:{family:'Poppins',size:10},color:'#888'}},
                y:{position:'left',grid:{color:'rgba(0,0,0,.04)'},ticks:{font:{family:'Poppins',size:10},color:'#888',callback:v=>v>=1000000?'Rp '+(v/1000000).toFixed(1)+'jt':'Rp '+(v/1000).toFixed(0)+'k'}},
                y1:{position:'right',grid:{drawOnChartArea:false},ticks:{font:{family:'Poppins',size:10},color:'#888'}}
            }
        }
    });
}

// ── Status Donut ──────────────────────────────────────────
const sCtx = document.getElementById('statusChart');
if (sCtx) {
    new Chart(sCtx.getContext('2d'),{
        type:'doughnut',
        data:{labels:$stKeys.map(k=>({pending:'Menunggu',processing:'Diproses',ready:'Siap Diambil',delivered:'Selesai',cancelled:'Dibatalkan'})[k]||k), datasets:[{data:$stVals,backgroundColor:$stColors,borderWidth:3,borderColor:'#fff',hoverOffset:8}]},
        options:{cutout:'68%',animation:{animateRotate:true,duration:1000},plugins:{legend:{display:false},tooltip:{backgroundColor:'rgba(27,67,50,.95)',cornerRadius:10,padding:10}}}
    });
}
</script>
JS;
?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
