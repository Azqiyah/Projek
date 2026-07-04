<?php
$pageTitle = 'Kelola Pesanan';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();

// ── Update status ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $id     = sanitizeInt($_POST['id'] ?? 0);
        $status = $_POST['order_status'] ?? '';
        $valid  = ['pending','processing','ready','delivered','cancelled'];
        if (in_array($status, $valid)) {
            $pdo->prepare("UPDATE orders SET order_status=?,updated_at=NOW() WHERE id=?")->execute([$status,$id]);
            setFlash('success', 'Status pesanan berhasil diperbarui.');
        }
    }
    $qs = http_build_query(array_filter(['status'=>$_GET['status']??'','payment'=>$_GET['payment']??'','search'=>$_GET['search']??'','date_from'=>$_GET['date_from']??'','date_to'=>$_GET['date_to']??'','p'=>$_GET['p']??'']));
    header('Location: '.ADMIN_URL.'/orders.php'.($qs?'?'.$qs:'')); exit;
}

// ── Statistik ─────────────────────────────────────────────
$stRows = $pdo->query("SELECT order_status,payment_status,COUNT(*) as cnt FROM orders GROUP BY order_status,payment_status")->fetchAll();
$stats  = ['total'=>0,'pending'=>0,'uploaded'=>0,'processing'=>0,'delivered'=>0,'cancelled'=>0];
foreach ($stRows as $r) {
    $stats['total'] += $r['cnt'];
    if ($r['order_status']  === 'pending')    $stats['pending']    += $r['cnt'];
    if ($r['payment_status']=== 'uploaded')   $stats['uploaded']   += $r['cnt'];
    if (in_array($r['order_status'],['processing','ready'])) $stats['processing'] += $r['cnt'];
    if ($r['order_status']  === 'delivered')  $stats['delivered']  += $r['cnt'];
    if ($r['order_status']  === 'cancelled')  $stats['cancelled']  += $r['cnt'];
}

// ── Filters & Pagination ───────────────────────────────────
$statusFilter  = $_GET['status']    ?? '';
$paymentFilter = $_GET['payment']   ?? '';
$methodFilter  = $_GET['method']    ?? '';
$search        = trim($_GET['search']    ?? '');
$dateFrom      = $_GET['date_from'] ?? '';
$dateTo        = $_GET['date_to']   ?? '';
$perPage       = 15;
$pageNum       = max(1,(int)($_GET['p'] ?? 1));
$offset        = ($pageNum-1)*$perPage;

$where  = ["1=1"];
$params = [];
if ($statusFilter)  { $where[] = "o.order_status=?";    $params[] = $statusFilter; }
if ($paymentFilter) { $where[] = "o.payment_status=?";  $params[] = $paymentFilter; }
if ($methodFilter)  { $where[] = "o.payment_method=?";  $params[] = $methodFilter; }
if ($search) {
    $where[] = "(o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
if ($dateFrom) { $where[] = "DATE(o.created_at)>=?"; $params[] = $dateFrom; }
if ($dateTo)   { $where[] = "DATE(o.created_at)<=?"; $params[] = $dateTo; }
$whereStr = implode(' AND ', $where);

// Count
$stmtC = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN users u ON o.user_id=u.id WHERE $whereStr");
$stmtC->execute($params);
$totalCount = (int)$stmtC->fetchColumn();
$totalPages = max(1,ceil($totalCount/$perPage));

// Orders
$stmt = $pdo->prepare("
    SELECT o.*, u.name as customer_name, u.email as customer_email,
           (SELECT GROUP_CONCAT(product_name ORDER BY id SEPARATOR ', ')
            FROM order_items WHERE order_id=o.id) AS item_names,
           (SELECT SUM(quantity) FROM order_items WHERE order_id=o.id) AS total_items
    FROM orders o JOIN users u ON o.user_id=u.id
    WHERE $whereStr ORDER BY o.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Cek pesanan baru (< 30 menit)
$newOrderIds = $pdo->query("SELECT id FROM orders WHERE created_at >= DATE_SUB(NOW(),INTERVAL 30 MINUTE)")->fetchAll(PDO::FETCH_COLUMN);
$newOrderIds = array_flip($newOrderIds);

$hasFilter = $statusFilter||$paymentFilter||$methodFilter||$search||$dateFrom||$dateTo;
$qsBase    = '?'.http_build_query(array_filter(['status'=>$statusFilter,'payment'=>$paymentFilter,'method'=>$methodFilter,'search'=>$search,'date_from'=>$dateFrom,'date_to'=>$dateTo]));
$qsBase    = $qsBase === '?' ? '' : $qsBase;
?>

<style>
/* ── Stat cards ── */
.ao-stat { background:#fff; border-radius:14px; padding:1rem 1.1rem; box-shadow:0 2px 12px rgba(0,0,0,.06); border:1.5px solid #f0f0f0; display:flex; align-items:center; gap:.85rem; transition:all .2s; cursor:pointer; text-decoration:none; }
.ao-stat:hover { transform:translateY(-3px); box-shadow:0 6px 20px rgba(0,0,0,.1); }
.ao-stat.active { border-width:2px; }
.ao-stat-icon { width:42px; height:42px; border-radius:11px; display:flex; align-items:center; justify-content:center; font-size:1rem; flex-shrink:0; }
.ao-stat-num  { font-size:1.35rem; font-weight:800; color:#1a1a2e; line-height:1; }
.ao-stat-lbl  { font-size:.7rem; color:#888; margin-top:2px; }

/* ── Filter card ── */
.ao-filter { background:#fff; border-radius:16px; padding:1rem 1.2rem; box-shadow:0 2px 10px rgba(0,0,0,.05); border:1.5px solid #f0f0f0; margin-bottom:1.25rem; }

/* ── Table ── */
.ao-table-wrap { background:#fff; border-radius:18px; box-shadow:0 3px 16px rgba(0,0,0,.07); overflow:hidden; border:1.5px solid #f0f0f0; }
.ao-table { font-size:.85rem; margin:0; }
.ao-table thead th { background:linear-gradient(135deg,#1b4332,#2d6a4f); color:rgba(255,255,255,.9); font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; padding:.85rem 1rem; border:none; white-space:nowrap; position:sticky; top:0; z-index:2; }
.ao-table tbody tr { transition:background .15s; border-bottom:1px solid #f4f5f7; }
.ao-table tbody tr:nth-child(even) { background:#fafbfc; }
.ao-table tbody tr:hover { background:#f0fdfd !important; }
.ao-table tbody td { padding:.85rem 1rem; vertical-align:middle; border:none; }
.ao-table tbody tr.is-new td:first-child::before { content:'NEW'; background:#e74c3c; color:#fff; font-size:.55rem; font-weight:800; padding:.1rem .35rem; border-radius:4px; margin-right:.4rem; vertical-align:middle; }
.ao-table tbody tr.is-cancelled { background:#fff8f8 !important; }

/* ── Order number ── */
.order-num { font-family:'Courier New',monospace; font-size:.8rem; font-weight:700; color:#1a1a2e; background:#f4f5f7; padding:.2rem .5rem; border-radius:6px; display:inline-block; }

/* ── Payment badge ── */
.pay-badge { display:inline-flex; align-items:center; gap:.3rem; padding:.3rem .7rem; border-radius:20px; font-size:.75rem; font-weight:700; white-space:nowrap; }
.pay-pending  { background:#fff3cd; color:#856404; }
.pay-uploaded { background:#cfe2ff; color:#084298; }
.pay-verified { background:#d1e7dd; color:#0f5132; }
.pay-rejected { background:#f8d7da; color:#842029; }
.pay-cancelled{ background:#e2e3e5; color:#41464b; }

/* ── Status select ── */
.status-select { border-radius:10px; font-size:.78rem; font-weight:600; padding:.3rem .6rem; border:1.5px solid; cursor:pointer; }
.st-pending    { border-color:#ffc107; background:#fff8e1; color:#856404; }
.st-processing { border-color:#0d6efd; background:#cfe2ff; color:#084298; }
.st-ready      { border-color:#6f42c1; background:#e8d5ff; color:#4a0e8f; }
.st-delivered  { border-color:#198754; background:#d1e7dd; color:#0f5132; }
.st-cancelled  { border-color:#dc3545; background:#f8d7da; color:#842029; }

/* ── Action btns ── */
.ao-btn { display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px; border-radius:8px; border:1.5px solid; font-size:.8rem; cursor:pointer; transition:all .15s; text-decoration:none; }
.ao-btn:hover { transform:scale(1.1); }
.ao-btn-view { border-color:#b2ebeb; background:#f0fdfd; color:#00838f; }
.ao-btn-view:hover { background:#00b8b8; color:#fff; border-color:#00b8b8; }
.ao-btn-verify { border-color:#b2dfdb; background:#e0f2f1; color:#00695c; }
.ao-btn-verify:hover { background:#00695c; color:#fff; }

/* ── Pagination ── */
.ao-pagination .page-link { border-radius:8px !important; border-color:#e0e0e0; font-size:.82rem; margin:0 2px; }
.ao-pagination .page-item.active .page-link { background:#2d6a4f; border-color:#2d6a4f; }

/* ── Confirm modal ── */
#confirmModal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:center; justify-content:center; }
#confirmModal.show { display:flex; }
#confirmModal .modal-box { background:#fff; border-radius:20px; padding:1.75rem; max-width:380px; width:90%; box-shadow:0 20px 60px rgba(0,0,0,.2); }
</style>

<!-- Confirm Modal -->
<div id="confirmModal">
    <div class="modal-box">
        <h5 class="fw-bold mb-2" id="confirmTitle"><i class="fas fa-exclamation-triangle text-warning me-2"></i>Konfirmasi</h5>
        <p class="text-muted small mb-3" id="confirmMsg"></p>
        <div class="d-flex gap-2">
            <button onclick="closeConfirm()" class="btn btn-outline-secondary flex-fill" style="border-radius:10px;">Batal</button>
            <button id="confirmOkBtn" class="btn btn-danger flex-fill" style="border-radius:10px;">Ya, Lanjutkan</button>
        </div>
    </div>
</div>

<!-- ══ HEADER ══════════════════════════════════════════════ -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Kelola Pesanan</h5>
        <small class="text-muted">
            <?php if ($totalCount > 0): ?>
                Menampilkan <?= ($offset+1) ?>–<?= min($offset+$perPage,$totalCount) ?> dari <strong><?= $totalCount ?></strong> pesanan
            <?php else: ?>
                Tidak ada pesanan ditemukan
            <?php endif; ?>
        </small>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= ADMIN_URL ?>/reports.php?export=excel&date_from=<?= date('Y-m-01') ?>&date_to=<?= date('Y-m-d') ?>"
           class="btn btn-sm btn-success fw-semibold" style="border-radius:10px;">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </a>
        <a href="<?= ADMIN_URL ?>/reports.php" class="btn btn-sm btn-outline-secondary" style="border-radius:10px;">
            <i class="fas fa-chart-bar me-1"></i> Laporan
        </a>
    </div>
</div>

<!-- ══ STAT CARDS ══════════════════════════════════════════ -->
<div class="row g-2 mb-4">
    <?php
    $statDef = [
        ['key'=>'total',      'label'=>'Total Pesanan',     'icon'=>'shopping-bag',  'color'=>'#1e6091','bg'=>'#dbeafe','filter'=>'','payfilter'=>''],
        ['key'=>'pending',    'label'=>'Menunggu Bayar',    'icon'=>'clock',         'color'=>'#b45309','bg'=>'#fef3c7','filter'=>'pending','payfilter'=>''],
        ['key'=>'uploaded',   'label'=>'Perlu Verifikasi',  'icon'=>'file-invoice',  'color'=>'#0f5132','bg'=>'#d1e7dd','filter'=>'','payfilter'=>'uploaded'],
        ['key'=>'processing', 'label'=>'Diproses',          'icon'=>'cog',           'color'=>'#4a0e8f','bg'=>'#e8d5ff','filter'=>'processing','payfilter'=>''],
        ['key'=>'delivered',  'label'=>'Selesai',           'icon'=>'check-circle',  'color'=>'#065f46','bg'=>'#d1fae5','filter'=>'delivered','payfilter'=>''],
        ['key'=>'cancelled',  'label'=>'Dibatalkan',        'icon'=>'times-circle',  'color'=>'#842029','bg'=>'#f8d7da','filter'=>'cancelled','payfilter'=>''],
    ];
    foreach ($statDef as $sc):
        $href = ADMIN_URL.'/orders.php?'.http_build_query(array_filter(['status'=>$sc['filter'],'payment'=>$sc['payfilter']]));
        $isActive = ($sc['filter'] && $statusFilter===$sc['filter']) || ($sc['payfilter'] && $paymentFilter===$sc['payfilter']) || ($sc['key']==='total' && !$hasFilter);
    ?>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="<?= $href ?>" class="ao-stat <?= $isActive ? 'active' : '' ?>"
           style="border-color:<?= $isActive ? $sc['color'] : '#f0f0f0' ?>;">
            <div class="ao-stat-icon" style="background:<?= $sc['bg'] ?>;color:<?= $sc['color'] ?>;">
                <i class="fas fa-<?= $sc['icon'] ?>"></i>
            </div>
            <div>
                <div class="ao-stat-num" style="color:<?= $sc['color'] ?>;"><?= $stats[$sc['key']] ?></div>
                <div class="ao-stat-lbl"><?= $sc['label'] ?></div>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>

<!-- ══ FILTER ══════════════════════════════════════════════ -->
<div class="ao-filter">
    <form method="GET" action="" class="row g-2 align-items-end">
        <div class="col-12 col-md-3">
            <label class="form-label small fw-semibold mb-1">Cari</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-search" style="color:#00838f;"></i></span>
                <input type="text" name="search" class="form-control" placeholder="No. pesanan / nama / email..."
                       value="<?= sanitize($search) ?>" style="border-color:#e0e0e0;">
            </div>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Status Pesanan</label>
            <select name="status" class="form-select form-select-sm" style="border-color:#e0e0e0;">
                <option value="">Semua Status</option>
                <option value="pending"    <?= $statusFilter==='pending'    ?'selected':'' ?>>Menunggu</option>
                <option value="processing" <?= $statusFilter==='processing' ?'selected':'' ?>>Diproses</option>
                <option value="ready"      <?= $statusFilter==='ready'      ?'selected':'' ?>>Siap Diambil</option>
                <option value="delivered"  <?= $statusFilter==='delivered'  ?'selected':'' ?>>Selesai</option>
                <option value="cancelled"  <?= $statusFilter==='cancelled'  ?'selected':'' ?>>Dibatalkan</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Status Bayar</label>
            <select name="payment" class="form-select form-select-sm" style="border-color:#e0e0e0;">
                <option value="">Semua</option>
                <option value="pending"   <?= $paymentFilter==='pending'   ?'selected':'' ?>>Belum Bayar</option>
                <option value="uploaded"  <?= $paymentFilter==='uploaded'  ?'selected':'' ?>>Bukti Dikirim</option>
                <option value="verified"  <?= $paymentFilter==='verified'  ?'selected':'' ?>>Terverifikasi</option>
                <option value="rejected"  <?= $paymentFilter==='rejected'  ?'selected':'' ?>>Ditolak</option>
                <option value="cancelled" <?= $paymentFilter==='cancelled' ?'selected':'' ?>>Dibatalkan</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Metode</label>
            <select name="method" class="form-select form-select-sm" style="border-color:#e0e0e0;">
                <option value="">Semua</option>
                <option value="qris"     <?= $methodFilter==='qris'     ?'selected':'' ?>>QRIS</option>
                <option value="transfer" <?= $methodFilter==='transfer' ?'selected':'' ?>>Transfer</option>
            </select>
        </div>
        <div class="col-6 col-md-1">
            <label class="form-label small fw-semibold mb-1">Dari</label>
            <input type="date" name="date_from" class="form-control form-control-sm" value="<?= sanitize($dateFrom) ?>" style="border-color:#e0e0e0;">
        </div>
        <div class="col-6 col-md-1">
            <label class="form-label small fw-semibold mb-1">Sampai</label>
            <input type="date" name="date_to" class="form-control form-control-sm" value="<?= sanitize($dateTo) ?>" style="border-color:#e0e0e0;">
        </div>
        <div class="col-12 col-md-1 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-primary flex-fill" style="border-radius:8px;background:#2d6a4f;border-color:#2d6a4f;">
                <i class="fas fa-filter"></i>
            </button>
            <?php if ($hasFilter): ?>
            <a href="<?= ADMIN_URL ?>/orders.php" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;" title="Reset">
                <i class="fas fa-times"></i>
            </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- ══ TABLE ═══════════════════════════════════════════════ -->
<div class="ao-table-wrap">
    <div class="table-responsive">
        <table class="table ao-table">
            <thead>
                <tr>
                    <th>No. Pesanan</th>
                    <th>Pelanggan</th>
                    <th>Produk</th>
                    <th>Total</th>
                    <th>Metode</th>
                    <th>Pembayaran</th>
                    <th>Status</th>
                    <th>Tanggal</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($orders)): ?>
                <tr>
                    <td colspan="9" class="text-center py-5 text-muted">
                        <i class="fas fa-inbox fa-3x d-block mb-2 opacity-25"></i>
                        Tidak ada pesanan ditemukan
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($orders as $order):
                    $isNew       = isset($newOrderIds[$order['id']]);
                    $isCancelled = $order['order_status'] === 'cancelled';
                    $stClass     = match($order['order_status']) {
                        'processing','ready' => 'st-processing',
                        'delivered'  => 'st-delivered',
                        'cancelled'  => 'st-cancelled',
                        default      => 'st-pending'
                    };
                    if ($order['order_status'] === 'ready') $stClass = 'st-ready';
                    $payClass = match($order['payment_status']) {
                        'uploaded'  => 'pay-uploaded',
                        'verified'  => 'pay-verified',
                        'rejected'  => 'pay-rejected',
                        'cancelled' => 'pay-cancelled',
                        default     => 'pay-pending'
                    };
                    $payIcon = match($order['payment_status']) {
                        'uploaded'  => 'hourglass-half',
                        'verified'  => 'check-double',
                        'rejected'  => 'times-circle',
                        'cancelled' => 'ban',
                        default     => 'clock'
                    };
                    $payLabel = match($order['payment_status']) {
                        'uploaded'  => 'Bukti Dikirim',
                        'verified'  => 'Terverifikasi',
                        'rejected'  => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                        default     => 'Belum Bayar'
                    };
                ?>
                <tr class="<?= $isCancelled ? 'is-cancelled' : '' ?> <?= $isNew ? 'is-new' : '' ?>">
                    <!-- No. Pesanan -->
                    <td>
                        <span class="order-num"><?= sanitize($order['order_number']) ?></span>
                        <?php if ($isCancelled && $order['payment_status']==='cancelled'): ?>
                            <div class="mt-1"><small class="text-danger" style="font-size:.68rem;"><i class="fas fa-user me-1"></i>Dibatalkan customer</small></div>
                        <?php endif; ?>
                        <?php if ($isNew): ?>
                            <div class="mt-1"><span class="badge bg-danger" style="font-size:.6rem;">BARU</span></div>
                        <?php endif; ?>
                    </td>
                    <!-- Pelanggan -->
                    <td>
                        <div class="fw-semibold" style="font-size:.86rem;"><?= sanitize($order['customer_name']) ?></div>
                        <small class="text-muted"><?= sanitize($order['customer_email']) ?></small>
                    </td>
                    <!-- Produk -->
                    <td style="max-width:160px;">
                        <?php if ($order['item_names']): ?>
                            <div style="font-size:.78rem;color:#444;white-space:normal;line-height:1.3;">
                                <?= sanitize(mb_strimwidth($order['item_names'],0,60,'...')) ?>
                            </div>
                            <small class="text-muted"><?= $order['total_items'] ?> item</small>
                        <?php else: ?>
                            <small class="text-muted">-</small>
                        <?php endif; ?>
                    </td>
                    <!-- Total -->
                    <td>
                        <span class="fw-bold" style="color:#1b4332;font-size:.92rem;"><?= formatRupiah($order['total']) ?></span>
                    </td>
                    <!-- Metode -->
                    <td>
                        <span class="badge bg-light text-dark" style="font-size:.72rem;"><?= strtoupper($order['payment_method']) ?></span>
                    </td>
                    <!-- Pembayaran -->
                    <td>
                        <span class="pay-badge <?= $payClass ?>">
                            <i class="fas fa-<?= $payIcon ?>" style="font-size:.65rem;"></i>
                            <?= $payLabel ?>
                        </span>
                    </td>
                    <!-- Status dropdown -->
                    <td>
                        <form method="POST" action="" id="form-<?= $order['id'] ?>">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="id" value="<?= $order['id'] ?>">
                            <select name="order_status"
                                    class="status-select <?= $stClass ?>"
                                    data-id="<?= $order['id'] ?>"
                                    data-current="<?= $order['order_status'] ?>"
                                    onchange="confirmStatusChange(this)">
                                <option value="pending"    class="st-pending"    <?= $order['order_status']==='pending'    ?'selected':'' ?>>⏳ Menunggu</option>
                                <option value="processing" class="st-processing" <?= $order['order_status']==='processing' ?'selected':'' ?>>⚙️ Diproses</option>
                                <option value="ready"      class="st-ready"      <?= $order['order_status']==='ready'      ?'selected':'' ?>>🏪 Siap Diambil</option>
                                <option value="delivered"  class="st-delivered"  <?= $order['order_status']==='delivered'  ?'selected':'' ?>>✅ Selesai</option>
                                <option value="cancelled"  class="st-cancelled"  <?= $order['order_status']==='cancelled'  ?'selected':'' ?>>❌ Dibatalkan</option>
                            </select>
                        </form>
                    </td>
                    <!-- Tanggal -->
                    <td><small class="text-muted" style="font-size:.75rem;"><?= formatDateTime($order['created_at']) ?></small></td>
                    <!-- Aksi -->
                    <td>
                        <div class="d-flex gap-1">
                            <a href="<?= ADMIN_URL ?>/order_detail.php?id=<?= $order['id'] ?>"
                               class="ao-btn ao-btn-view" title="Lihat Detail">
                                <i class="fas fa-eye"></i>
                            </a>
                            <?php if ($order['payment_status']==='uploaded'): ?>
                            <a href="<?= ADMIN_URL ?>/verify_payment.php?order_id=<?= $order['id'] ?>"
                               class="ao-btn ao-btn-verify" title="Verifikasi Bayar">
                                <i class="fas fa-check-circle"></i>
                            </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="d-flex justify-content-between align-items-center px-3 py-3" style="border-top:1px solid #f0f0f0;">
        <small class="text-muted">
            Halaman <?= $pageNum ?> dari <?= $totalPages ?>
        </small>
        <nav>
            <ul class="pagination pagination-sm mb-0 ao-pagination">
                <?php if ($pageNum > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="<?= $qsBase ?>?p=<?= $pageNum-1 ?><?= $qsBase ? '&'.ltrim($qsBase,'?') : '' ?>">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                </li>
                <?php endif; ?>
                <?php
                $start = max(1, $pageNum-2);
                $end   = min($totalPages, $pageNum+2);
                for ($i=$start; $i<=$end; $i++):
                    $pHref = ADMIN_URL.'/orders.php?p='.$i.($hasFilter?'&'.http_build_query(array_filter(['status'=>$statusFilter,'payment'=>$paymentFilter,'method'=>$methodFilter,'search'=>$search,'date_from'=>$dateFrom,'date_to'=>$dateTo])):'');
                ?>
                <li class="page-item <?= $i===$pageNum?'active':'' ?>">
                    <a class="page-link" href="<?= $pHref ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
                <?php if ($pageNum < $totalPages): ?>
                <li class="page-item">
                    <a class="page-link" href="<?= ADMIN_URL ?>/orders.php?p=<?= $pageNum+1 ?><?= $hasFilter?'&'.http_build_query(array_filter(['status'=>$statusFilter,'payment'=>$paymentFilter,'method'=>$methodFilter,'search'=>$search,'date_from'=>$dateFrom,'date_to'=>$dateTo])):'' ?>">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<script>
// ── Confirm status change ─────────────────────────────────
function confirmStatusChange(sel) {
    const id      = sel.dataset.id;
    const current = sel.dataset.current;
    const newVal  = sel.value;
    const labels  = {pending:'Menunggu',processing:'Diproses',ready:'Siap Diambil',delivered:'Selesai',cancelled:'Dibatalkan'};
    if (newVal === current) return;

    document.getElementById('confirmTitle').innerHTML = '<i class="fas fa-exchange-alt text-warning me-2"></i>Ubah Status Pesanan';
    document.getElementById('confirmMsg').textContent  = 'Ubah status dari "' + labels[current] + '" menjadi "' + labels[newVal] + '"?';

    const modal = document.getElementById('confirmModal');
    modal.classList.add('show');

    document.getElementById('confirmOkBtn').onclick = function() {
        modal.classList.remove('show');
        document.getElementById('form-' + id).submit();
    };
    document.getElementById('confirmOkBtn').className = 'btn flex-fill ' + (newVal==='cancelled'?'btn-danger':'btn-primary');
    document.getElementById('confirmOkBtn').style.borderRadius = '10px';

    // Kalau batal, kembalikan ke nilai awal
    window._cancelSel = sel;
    window._cancelVal = current;
}
function closeConfirm() {
    document.getElementById('confirmModal').classList.remove('show');
    if (window._cancelSel) window._cancelSel.value = window._cancelVal;
}
document.getElementById('confirmModal').addEventListener('click', function(e) {
    if (e.target === this) closeConfirm();
});

// ── Style select sesuai nilai ────────────────────────────
document.querySelectorAll('.status-select').forEach(function(sel) {
    function updateStyle() {
        const map = {pending:'st-pending',processing:'st-processing',ready:'st-ready',delivered:'st-delivered',cancelled:'st-cancelled'};
        sel.className = 'status-select ' + (map[sel.value] || 'st-pending');
    }
    sel.addEventListener('change', updateStyle);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
