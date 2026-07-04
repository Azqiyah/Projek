<?php
$pageTitle = 'Status Pesanan';
require_once __DIR__ . '/includes/functions.php';
startSession();
requireLogin();

$pdo    = getDB();
$userId = $_SESSION['user_id'];

// Handle konfirmasi pengambilan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_pickup') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token tidak valid.');
    } else {
        $confirmNumber = trim($_POST['order_number'] ?? '');
        $stmt = $pdo->prepare("
            SELECT id FROM orders
            WHERE order_number = ? AND user_id = ?
              AND order_status = 'ready'
              AND payment_status = 'verified'
        ");
        $stmt->execute([$confirmNumber, $userId]);
        $confirmOrder = $stmt->fetch();
        if ($confirmOrder) {
            $pdo->prepare("UPDATE orders SET order_status='delivered', updated_at=NOW() WHERE id=?")
                ->execute([$confirmOrder['id']]);
            setFlash('success', '✅ Terima kasih! Pesanan #'.$confirmNumber.' telah dikonfirmasi selesai.');
        } else {
            setFlash('danger', 'Konfirmasi gagal. Pastikan pesanan sudah berstatus Siap Diambil dan pembayaran terverifikasi.');
        }
    }
    header('Location: '.SITE_URL.'/order_status.php'); exit;
}

// Handle pembatalan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_order') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token tidak valid.');
    } else {
        $cancelNumber = trim($_POST['order_number'] ?? '');
        $stmt = $pdo->prepare("SELECT id FROM orders WHERE order_number=? AND user_id=? AND order_status='pending' AND payment_status IN('pending','rejected')");
        $stmt->execute([$cancelNumber, $userId]);
        $cancelOrder = $stmt->fetch();
        if ($cancelOrder) {
            $stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id=?");
            $stmt->execute([$cancelOrder['id']]);
            foreach ($stmt->fetchAll() as $item) {
                $pdo->prepare("UPDATE products SET stock=stock+? WHERE id=?")->execute([$item['quantity'],$item['product_id']]);
                $pdo->prepare("INSERT INTO stock_logs(product_id,type,quantity,note,created_by) VALUES(?,'in',?,?,?)")->execute([$item['product_id'],$item['quantity'],'Pembatalan Order #'.$cancelNumber,$userId]);
            }
            $pdo->prepare("UPDATE orders SET order_status='cancelled',payment_status='cancelled',updated_at=NOW() WHERE id=?")->execute([$cancelOrder['id']]);
            setFlash('success', 'Pesanan #'.$cancelNumber.' berhasil dibatalkan. Stok dikembalikan otomatis.');
        } else {
            setFlash('danger', 'Pesanan tidak dapat dibatalkan.');
        }
    }
    header('Location: '.SITE_URL.'/order_status.php'); exit;
}

// Daftar pesanan dengan search, filter, pagination
$perPage    = 10;
$pageNum    = max(1, (int)($_GET['p'] ?? 1));
$offset     = ($pageNum - 1) * $perPage;
$search     = trim($_GET['search'] ?? '');
$filterSt   = trim($_GET['status'] ?? '');
$filterPay  = trim($_GET['payment'] ?? '');

$where  = ["o.user_id = ?"];
$params = [$userId];
if ($search)    { $where[] = "o.order_number LIKE ?"; $params[] = "%$search%"; }
if ($filterSt)  { $where[] = "o.order_status = ?";   $params[] = $filterSt; }
if ($filterPay) { $where[] = "o.payment_status = ?";  $params[] = $filterPay; }
$whereStr = implode(' AND ', $where);

// Total count
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE $whereStr");
$stmtCount->execute($params);
$totalOrders = (int)$stmtCount->fetchColumn();
$totalPages  = max(1, ceil($totalOrders / $perPage));

// Orders dengan item pertama
$stmt = $pdo->prepare("
    SELECT o.*, p.payment_proof,
           (SELECT GROUP_CONCAT(product_name ORDER BY id SEPARATOR ', ')
            FROM order_items WHERE order_id = o.id) AS item_names,
           (SELECT SUM(quantity) FROM order_items WHERE order_id = o.id) AS total_items
    FROM orders o
    LEFT JOIN payments p ON o.id = p.order_id
    WHERE $whereStr
    ORDER BY o.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Statistik
$stats = [
    'total'      => (int)$pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id=?")->execute([$userId]) ? $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id=?")->execute([$userId]) && ($s=$pdo->query("SELECT COUNT(*) FROM orders WHERE user_id=$userId")->fetchColumn()) ? $s : 0 : 0,
    'pending'    => 0,
    'processing' => 0,
    'delivered'  => 0,
];
$stmtSt = $pdo->prepare("SELECT order_status, COUNT(*) as cnt FROM orders WHERE user_id=? GROUP BY order_status");
$stmtSt->execute([$userId]);
$stTotal = 0;
foreach ($stmtSt->fetchAll() as $row) {
    $stTotal += $row['cnt'];
    if ($row['order_status'] === 'pending')    $stats['pending']    = $row['cnt'];
    if (in_array($row['order_status'],['processing','ready'])) $stats['processing'] += $row['cnt'];
    if ($row['order_status'] === 'delivered')  $stats['delivered']  = $row['cnt'];
}
$stats['total'] = $stTotal;

// Detail
$detailOrder = null;
if (isset($_GET['order'])) {
    $orderNumber = trim($_GET['order']);
    $stmt = $pdo->prepare("SELECT o.*,p.payment_proof,p.rejection_reason,p.verified_at FROM orders o LEFT JOIN payments p ON o.id=p.order_id WHERE o.order_number=? AND o.user_id=?");
    $stmt->execute([$orderNumber, $userId]);
    $detailOrder = $stmt->fetch();
    if ($detailOrder) {
        $stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id=?");
        $stmt->execute([$detailOrder['id']]);
        $detailOrder['items'] = $stmt->fetchAll();
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
/* ── Order Status Page ── */
.os-page { background:#f8fffe; min-height:70vh; }

/* ── Detail card ── */
.os-card { background:#fff; border-radius:20px; border:1.5px solid #f0f0f0; box-shadow:0 4px 20px rgba(0,0,0,.06); overflow:hidden; margin-bottom:1rem; }
.os-card-header { padding:1rem 1.4rem; border-bottom:1px solid #f0f2f5; display:flex; align-items:center; justify-content:space-between; background:linear-gradient(135deg,#f8fffe,#fff); }
.os-card-title  { font-size:.92rem; font-weight:700; color:#1a1a2e; display:flex; align-items:center; gap:.5rem; }
.os-card-title i{ color:#00b8b8; }
.os-card-body   { padding:1.2rem 1.4rem; }

/* ── Item row ── */
.item-row { display:flex; align-items:center; gap:.75rem; padding:.65rem 0; border-bottom:1px solid #f4f5f7; }
.item-row:last-child { border-bottom:none; }
.item-img { width:52px; height:52px; border-radius:10px; object-fit:cover; border:1.5px solid #f0f0f0; flex-shrink:0; }
.item-name { font-size:.88rem; font-weight:600; color:#1a1a2e; }
.item-meta { font-size:.75rem; color:#888; }
.item-sub  { font-size:.9rem; font-weight:700; color:#00838f; margin-left:auto; white-space:nowrap; }

/* ── Progress timeline ── */
.progress-track { display:flex; align-items:flex-start; position:relative; }
.progress-track::before { content:''; position:absolute; top:14px; left:14px; right:14px; height:2px; background:#e0e0e0; z-index:0; }
.prog-step { flex:1; display:flex; flex-direction:column; align-items:center; position:relative; z-index:1; }
.prog-dot {
    width:28px; height:28px; border-radius:50%;
    display:flex; align-items:center; justify-content:center;
    font-size:.7rem; font-weight:800; margin-bottom:.35rem;
    border:2px solid #e0e0e0; background:#fff; color:#bbb;
}
.prog-dot.done    { background:#00b8b8; border-color:#00b8b8; color:#fff; }
.prog-dot.active  { background:#006064; border-color:#006064; color:#fff; box-shadow:0 0 0 4px rgba(0,96,100,.15); }
.prog-dot.cancel  { background:#e74c3c; border-color:#e74c3c; color:#fff; }
.prog-label { font-size:.65rem; font-weight:600; color:#888; text-align:center; max-width:60px; }
.prog-label.done   { color:#00838f; }
.prog-label.active { color:#006064; font-weight:700; }
.prog-label.cancel { color:#e74c3c; }
.prog-line { position:absolute; top:14px; left:50%; right:-50%; height:2px; background:#e0e0e0; z-index:0; }
.prog-line.done { background:#00b8b8; }

/* ── Timeline history ── */
.hist-item { display:flex; gap:.75rem; padding:.55rem 0; }
.hist-dot  { width:10px; height:10px; border-radius:50%; margin-top:4px; flex-shrink:0; }
.hist-label{ font-size:.82rem; font-weight:600; color:#1a1a2e; }
.hist-time { font-size:.72rem; color:#aaa; margin-top:1px; }

/* ── Payment card ── */
.pay-info-row { display:flex; justify-content:space-between; align-items:center; padding:.45rem 0; font-size:.85rem; border-bottom:1px solid #f4f5f7; }
.pay-info-row:last-child { border-bottom:none; }

/* ── Btn upload ── */
.btn-upload-proof {
    display:block; width:100%; padding:.75rem;
    background:linear-gradient(135deg,#006064,#00838f);
    color:#fff; border:none; border-radius:14px; font-size:.92rem; font-weight:700;
    text-align:center; text-decoration:none; transition:all .25s;
    box-shadow:0 4px 16px rgba(0,96,100,.3);
}
.btn-upload-proof:hover { color:#fff; transform:translateY(-2px); box-shadow:0 8px 24px rgba(0,96,100,.4); }

/* ── Btn invoice ── */
.btn-invoice { display:inline-flex; align-items:center; gap:.4rem; border-radius:10px; padding:.38rem .85rem; font-size:.8rem; font-weight:700; cursor:pointer; transition:all .2s; }

/* ── Cancel card ── */
.cancel-card { border-radius:16px; background:#fff8f8; border:1.5px solid #fecaca; padding:1rem 1.2rem; }

/* ── Order list card ── */
.order-list-card { background:#fff; border-radius:16px; border:1.5px solid #f0f0f0; box-shadow:0 2px 12px rgba(0,0,0,.05); transition:all .2s; }
.order-list-card:hover { border-color:#b2ebeb; box-shadow:0 6px 24px rgba(0,184,184,.1); transform:translateY(-2px); }
.order-status-indicator { width:8px; height:8px; border-radius:50%; flex-shrink:0; }

/* ── Invoice print ── */
@media print {
    .no-print { display:none !important; }
    .os-page   { background:#fff; }
    .os-card   { box-shadow:none; border:1px solid #ddd; }
}
</style>

<div class="os-page py-4">
<div class="container" style="max-width:1100px;">

    <div class="row mb-4">
        <div class="col">
            <h2 class="fw-bold" style="color:#1a1a2e;">
                <i class="fas fa-box me-2" style="color:#00b8b8;"></i> Pesanan Saya
            </h2>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?= SITE_URL ?>/" style="color:#00838f;">Beranda</a></li>
                    <li class="breadcrumb-item active">Pesanan Saya</li>
                </ol>
            </nav>
        </div>
    </div>

<?php if ($detailOrder): ?>
    <!-- ══ DETAIL VIEW ══════════════════════════════════ -->

    <!-- Back + Invoice buttons -->
    <div class="d-flex align-items-center justify-content-between mb-3 no-print">
        <a href="<?= SITE_URL ?>/order_status.php" class="btn btn-sm btn-outline-secondary" style="border-radius:10px;">
            <i class="fas fa-arrow-left me-2"></i> Kembali
        </a>
        <div class="d-flex gap-2">
            <button onclick="window.print()" class="btn-invoice btn btn-sm btn-outline-secondary">
                <i class="fas fa-print"></i> Cetak Invoice
            </button>
            <button onclick="downloadInvoice()" class="btn-invoice btn btn-sm btn-outline-success">
                <i class="fas fa-file-pdf"></i> Download PDF
            </button>
        </div>
    </div>

    <!-- Invoice header (print only) -->
    <div style="display:none;" id="invoiceHeader">
        <div class="text-center mb-3">
            <h4 class="fw-bold">PT Kamadi Fish Farm</h4>
            <p class="small text-muted mb-0">Kp. Bugel, Ds. Jampang, Kec. Gunung Sindur, Kab. Bogor 16340</p>
            <p class="small text-muted">info@kamadifishfarm.com</p>
            <hr>
            <h5 class="fw-bold">INVOICE #<?= sanitize($detailOrder['order_number']) ?></h5>
            <p class="small text-muted">Tanggal: <?= formatDateTime($detailOrder['created_at']) ?></p>
        </div>
    </div>

    <?php
    $statusOrder  = ['pending','processing','ready','delivered'];
    $statusLabels = ['pending'=>'Pesanan Dibuat','processing'=>'Sedang Diproses','ready'=>'Siap Diambil','delivered'=>'Selesai'];
    $statusIcons  = ['pending'=>'clipboard-list','processing'=>'cog','ready'=>'store','delivered'=>'flag-checkered'];
    $currentSt    = $detailOrder['order_status'];
    $currentIdx   = array_search($currentSt, $statusOrder);
    $totalItems   = array_sum(array_column($detailOrder['items'], 'quantity'));

    // Progress %
    $progPct = $currentSt === 'cancelled' ? 0 : ($currentIdx !== false ? round(($currentIdx / (count($statusOrder)-1)) * 100) : 0);
    ?>

    <div class="row g-3">
        <!-- ── LEFT COLUMN ── -->
        <div class="col-lg-8">

            <!-- Progress bar pesanan -->
            <?php if ($currentSt !== 'cancelled'): ?>
            <div class="os-card mb-3">
                <div class="os-card-header">
                    <div class="os-card-title"><i class="fas fa-chart-line"></i> Progress Pesanan</div>
                    <span class="badge" style="background:#00b8b8;color:#fff;"><?= $progPct ?>% Selesai</span>
                </div>
                <div class="os-card-body">
                    <div class="progress mb-3" style="height:8px;border-radius:6px;">
                        <div class="progress-bar" style="width:<?= $progPct ?>%;background:linear-gradient(90deg,#00b8b8,#006064);border-radius:6px;transition:width 1s ease;"></div>
                    </div>
                    <div class="progress-track">
                        <?php foreach ($statusOrder as $i => $st): ?>
                            <?php
                            $isDone    = $i < $currentIdx && $currentSt !== 'cancelled';
                            $isActive  = $i === $currentIdx;
                            $dotClass  = $isDone ? 'done' : ($isActive ? 'active' : '');
                            $lblClass  = $dotClass;
                            ?>
                            <div class="prog-step">
                                <?php if ($i > 0): ?>
                                    <div class="prog-line <?= $isDone ? 'done' : '' ?>" style="left:-50%;right:50%;"></div>
                                <?php endif; ?>
                                <div class="prog-dot <?= $dotClass ?>">
                                    <?php if ($isDone): ?>
                                        <i class="fas fa-check"></i>
                                    <?php elseif ($isActive): ?>
                                        <i class="fas fa-<?= $statusIcons[$st] ?>"></i>
                                    <?php else: ?>
                                        <?= $i+1 ?>
                                    <?php endif; ?>
                                </div>
                                <div class="prog-label <?= $lblClass ?>"><?= $statusLabels[$st] ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="alert mb-3" style="background:#fef2f2;border:1.5px solid #fecaca;border-radius:14px;">
                <i class="fas fa-times-circle text-danger me-2"></i>
                <strong>Pesanan Dibatalkan</strong>
                <?php if ($detailOrder['payment_status'] === 'cancelled'): ?>
                    — Dibatalkan oleh customer. Stok sudah dikembalikan otomatis.
                <?php else: ?>
                    — Dibatalkan oleh admin.
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Detail Pesanan + Waktu -->
            <div class="os-card">
                <div class="os-card-header">
                    <div class="os-card-title">
                        <i class="fas fa-receipt"></i>
                        Detail Pesanan
                    </div>
                    <div class="d-flex gap-2">
                        <?= getOrderStatusBadge($detailOrder['order_status']) ?>
                        <?= getPaymentStatusBadge($detailOrder['payment_status']) ?>
                    </div>
                </div>
                <div class="os-card-body">
                    <!-- Invoice No + Waktu -->
                    <div class="row g-2 mb-3 pb-3" style="border-bottom:1px dashed #e0e0e0;">
                        <div class="col-6 col-md-3">
                            <div class="small text-muted">No. Pesanan</div>
                            <div class="fw-bold" style="font-size:.82rem;"><?= sanitize($detailOrder['order_number']) ?></div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="small text-muted">Tanggal Pesan</div>
                            <div class="fw-semibold" style="font-size:.82rem;"><?= formatDateTime($detailOrder['created_at']) ?></div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="small text-muted">Terakhir Update</div>
                            <div class="fw-semibold" style="font-size:.82rem;"><?= formatDateTime($detailOrder['updated_at']) ?></div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="small text-muted">Total Item</div>
                            <div class="fw-semibold" style="font-size:.82rem;"><?= $totalItems ?> item</div>
                        </div>
                    </div>

                    <!-- Items -->
                    <?php foreach ($detailOrder['items'] as $item): ?>
                    <div class="item-row">
                        <div>
                            <div class="item-name"><?= sanitize($item['product_name']) ?></div>
                            <div class="item-meta"><?= $item['quantity'] ?> × <?= formatRupiah($item['product_price']) ?></div>
                        </div>
                        <div class="item-sub"><?= formatRupiah($item['subtotal']) ?></div>
                    </div>
                    <?php endforeach; ?>

                    <!-- Totals -->
                    <div class="mt-3 pt-2" style="border-top:1px solid #f0f0f0;">
                        <div class="d-flex justify-content-between mb-1 small text-muted">
                            <span>Subtotal</span><span><?= formatRupiah($detailOrder['subtotal']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-1 small text-muted">
                            <span>Ongkos Kirim</span>
                            <span><?= $detailOrder['shipping_cost'] == 0 ? '<strong style="color:#27ae60;">Gratis</strong>' : formatRupiah($detailOrder['shipping_cost']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between mt-2 pt-2" style="border-top:1.5px solid #e0e0e0;">
                            <span class="fw-bold">Total</span>
                            <span class="fw-bold fs-5" style="color:#006064;"><?= formatRupiah($detailOrder['total']) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Informasi Pickup -->
            <div class="os-card">
                <div class="os-card-header">
                    <div class="os-card-title"><i class="fas fa-store"></i> Informasi Pengambilan</div>
                </div>
                <div class="os-card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="small text-muted mb-1">Nama Pemesan</div>
                            <div class="fw-semibold"><?= sanitize($detailOrder['shipping_name']) ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="small text-muted mb-1">Nomor HP</div>
                            <div class="fw-semibold"><?= sanitize($detailOrder['shipping_phone']) ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="small text-muted mb-1">Metode</div>
                            <div class="fw-semibold">Pickup Mandiri</div>
                        </div>
                        <?php if ($detailOrder['notes']): ?>
                        <div class="col-12">
                            <div class="small text-muted mb-1">Catatan</div>
                            <div class="fw-semibold"><?= sanitize($detailOrder['notes']) ?></div>
                        </div>
                        <?php endif; ?>
                        <div class="col-12">
                            <div class="small text-muted mb-1">Alamat Pickup</div>
                            <div class="fw-semibold" style="font-size:.85rem;">
                                <i class="fas fa-map-marker-alt me-1" style="color:#e74c3c;"></i>
                                PT Kamadi Fish Farm — Kp. Bugel, Ds. Jampang, Kec. Gunung Sindur, RT13/RW03, Kab. Bogor, Jawa Barat 16340
                            </div>
                            <div class="small text-muted mt-1">
                                <i class="fas fa-clock me-1"></i> Jam operasional: Senin–Sabtu, 07.00–17.00 WIB
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div><!-- end col-lg-8 -->

        <!-- ── RIGHT COLUMN ── -->
        <div class="col-lg-4">

            <!-- Status Pembayaran -->
            <div class="os-card">
                <div class="os-card-header">
                    <div class="os-card-title"><i class="fas fa-wallet"></i> Status Pembayaran</div>
                </div>
                <div class="os-card-body">
                    <div class="pay-info-row">
                        <span class="text-muted">Status</span>
                        <?= getPaymentStatusBadge($detailOrder['payment_status']) ?>
                    </div>
                    <div class="pay-info-row">
                        <span class="text-muted">Metode</span>
                        <span class="fw-semibold text-uppercase"><?= sanitize($detailOrder['payment_method']) ?></span>
                    </div>
                    <div class="pay-info-row">
                        <span class="text-muted">Total Bayar</span>
                        <span class="fw-bold" style="color:#006064;"><?= formatRupiah($detailOrder['total']) ?></span>
                    </div>
                    <?php if ($detailOrder['verified_at']): ?>
                    <div class="pay-info-row">
                        <span class="text-muted">Diverifikasi</span>
                        <span class="fw-semibold" style="font-size:.78rem;"><?= formatDateTime($detailOrder['verified_at']) ?></span>
                    </div>
                    <?php endif; ?>

                    <?php if ($detailOrder['payment_status'] === 'rejected' && $detailOrder['rejection_reason']): ?>
                    <div class="alert alert-danger mt-2 small" style="border-radius:10px;">
                        <strong>Alasan Penolakan:</strong><br>
                        <?= sanitize($detailOrder['rejection_reason']) ?>
                    </div>
                    <?php endif; ?>

                    <?php if ($detailOrder['payment_proof']): ?>
                    <div class="mt-2">
                        <div class="small text-muted mb-1">Bukti Pembayaran</div>
                        <a href="<?= UPLOAD_URL ?>payments/<?= sanitize($detailOrder['payment_proof']) ?>" target="_blank">
                            <img src="<?= UPLOAD_URL ?>payments/<?= sanitize($detailOrder['payment_proof']) ?>"
                                 class="img-fluid rounded border" style="max-height:140px;width:100%;object-fit:cover;" alt="Bukti">
                        </a>
                        <div class="small text-muted mt-1 text-center">
                            <i class="fas fa-external-link-alt me-1"></i>
                            <a href="<?= UPLOAD_URL ?>payments/<?= sanitize($detailOrder['payment_proof']) ?>" target="_blank" style="color:#00838f;">
                                Lihat Bukti Pembayaran
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (in_array($detailOrder['payment_status'], ['pending','rejected']) && $detailOrder['order_status'] !== 'delivered'): ?>
                    <div class="mt-3">
                        <a href="<?= SITE_URL ?>/upload_payment.php?order=<?= urlencode($detailOrder['order_number']) ?>"
                           class="btn-upload-proof">
                            <i class="fas fa-upload me-2"></i>
                            <?= $detailOrder['payment_status'] === 'rejected' ? 'Upload Ulang Bukti' : 'Upload Bukti Pembayaran' ?>
                        </a>
                    </div>
                    <?php elseif ($detailOrder['payment_status'] === 'uploaded' && $detailOrder['order_status'] !== 'delivered'): ?>
                    <div class="mt-3 p-2 rounded-3 text-center" style="background:#e0f7f7;border:1px solid #00b8b8;">
                        <i class="fas fa-hourglass-half me-1" style="color:#00838f;"></i>
                        <span class="small fw-semibold" style="color:#006064;">Menunggu Verifikasi Admin</span>
                    </div>
                    <?php elseif ($detailOrder['order_status'] === 'delivered'): ?>
                    <div class="mt-3 p-2 rounded-3 text-center" style="background:#d1fae5;border:1px solid #10b981;">
                        <i class="fas fa-check-circle me-1" style="color:#065f46;"></i>
                        <span class="small fw-semibold" style="color:#065f46;">Transaksi Selesai</span>
                    </div>
                    <?php
                    // Cek apakah sudah review
                    $stmtRv = $pdo->prepare("SELECT COUNT(*) FROM reviews WHERE order_id=? AND user_id=?");
                    $stmtRv->execute([$detailOrder['id'],$userId]);
                    $hasReview = (int)$stmtRv->fetchColumn() > 0;
                    ?>
                    <div class="mt-2">
                        <a href="<?= SITE_URL ?>/review.php?order=<?= urlencode($detailOrder['order_number']) ?>"
                           class="btn w-100 fw-bold btn-sm"
                           style="background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;border:none;border-radius:10px;padding:.55rem;">
                            <i class="fas fa-star me-1"></i>
                            <?= $hasReview ? 'Lihat / Edit Ulasan' : 'Beri Ulasan' ?>
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Riwayat Status -->
            <div class="os-card">
                <div class="os-card-header">
                    <div class="os-card-title"><i class="fas fa-history"></i> Riwayat Status</div>
                </div>
                <div class="os-card-body">
                    <?php
                    $histColors = ['pending'=>'#f39c12','processing'=>'#3498db','ready'=>'#9b59b6','delivered'=>'#27ae60','cancelled'=>'#e74c3c'];
                    $histData   = [];

                    // Selalu ada: dibuat
                    $histData[] = ['label'=>'Pesanan Dibuat','time'=>$detailOrder['created_at'],'color'=>'#f39c12','icon'=>'clipboard-list'];

                    if ($detailOrder['order_status'] === 'processing' || $detailOrder['order_status'] === 'ready' || $detailOrder['order_status'] === 'delivered') {
                        $histData[] = ['label'=>'Sedang Diproses','time'=>$detailOrder['updated_at'],'color'=>'#3498db','icon'=>'cog'];
                    }
                    if ($detailOrder['order_status'] === 'ready' || $detailOrder['order_status'] === 'delivered') {
                        $histData[] = ['label'=>'Siap Diambil','time'=>$detailOrder['updated_at'],'color'=>'#9b59b6','icon'=>'store'];
                    }
                    if ($detailOrder['order_status'] === 'delivered') {
                        $histData[] = ['label'=>'Pesanan Selesai','time'=>$detailOrder['updated_at'],'color'=>'#27ae60','icon'=>'check-circle'];
                    }
                    if ($detailOrder['order_status'] === 'cancelled') {
                        $histData[] = ['label'=>'Pesanan Dibatalkan','time'=>$detailOrder['updated_at'],'color'=>'#e74c3c','icon'=>'times-circle'];
                    }
                    if ($detailOrder['payment_status'] === 'verified' && $detailOrder['verified_at']) {
                        $histData[] = ['label'=>'Pembayaran Terverifikasi','time'=>$detailOrder['verified_at'],'color'=>'#27ae60','icon'=>'check-double'];
                    }

                    // Urutkan terbaru di atas
                    usort($histData, fn($a,$b) => strtotime($b['time']) - strtotime($a['time']));
                    foreach ($histData as $h):
                    ?>
                    <div class="hist-item">
                        <div class="hist-dot" style="background:<?= $h['color'] ?>; margin-top:5px;"></div>
                        <div>
                            <div class="hist-label">
                                <i class="fas fa-<?= $h['icon'] ?> me-1" style="color:<?= $h['color'] ?>;font-size:.75rem;"></i>
                                <?= $h['label'] ?>
                            </div>
                            <div class="hist-time"><?= formatDateTime($h['time']) ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Konfirmasi Sudah Diambil -->
                <?php if ($detailOrder['order_status'] === 'ready' && $detailOrder['payment_status'] === 'verified'): ?>
                <div class="mt-3 no-print" style="background:linear-gradient(135deg,#d1fae5,#a7f3d0);border:1.5px solid #10b981;border-radius:16px;padding:1rem 1.2rem;">
                    <p class="small mb-2 fw-semibold" style="color:#065f46;">
                        <i class="fas fa-store me-2"></i>
                        Pesanan sudah <strong>Siap Diambil</strong>! Silakan ambil ke lokasi kami dan klik tombol di bawah setelah barang diterima.
                    </p>
                    <button type="button"
                            onclick="showPickupModal('<?= sanitize($detailOrder['order_number']) ?>')"
                            class="btn w-100 fw-bold"
                            style="background:linear-gradient(135deg,#059669,#047857);color:#fff;border:none;border-radius:10px;padding:.65rem;">
                        <i class="fas fa-check-circle me-2"></i> Konfirmasi Sudah Diambil
                    </button>
                </div>
                <?php endif; ?>

            <!-- Batalkan Pesanan -->
            <?php if ($detailOrder['order_status'] === 'pending' && in_array($detailOrder['payment_status'], ['pending','rejected'])): ?>
            <div class="cancel-card no-print">
                <p class="small mb-2" style="color:#7c1c1c;">
                    <i class="fas fa-exclamation-triangle me-1 text-warning"></i>
                    Batalkan pesanan hanya jika kamu yakin tidak ingin melanjutkan.
                    <strong>Stok akan dikembalikan otomatis.</strong>
                </p>
                <button type="button"
                        onclick="showCancelModal('<?= sanitize($detailOrder['order_number']) ?>')"
                        class="btn btn-outline-danger w-100 btn-sm" style="border-radius:10px;">
                    <i class="fas fa-times-circle me-2"></i> Batalkan Pesanan
                </button>
            </div>
            <?php endif; ?>

        </div><!-- end col-lg-4 -->
    </div>

    <!-- Cancel Modal -->
    <div id="cancelModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center;">
        <div style="background:#fff;border-radius:20px;padding:1.75rem;max-width:400px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,.2);">
            <h5 class="fw-bold mb-2" style="color:#1a1a2e;"><i class="fas fa-exclamation-triangle text-danger me-2"></i> Konfirmasi Pembatalan</h5>
            <p class="text-muted small mb-3">Kamu akan membatalkan pesanan <strong id="cancelOrderNum"></strong>.</p>
            <div class="rounded-3 p-3 mb-3" style="background:#fff8e1;border:1.5px solid #ffe082;">
                <div class="small fw-semibold mb-1" style="color:#7c5c00;"><i class="fas fa-info-circle me-1"></i> Yang akan terjadi:</div>
                <ul class="small mb-0 ps-3" style="color:#7c5c00;">
                    <li>Pesanan akan dibatalkan permanen</li>
                    <li>Stok produk dikembalikan otomatis</li>
                    <li>Pembayaran tidak dapat diproses lagi</li>
                </ul>
            </div>
            <form method="POST" action="<?= SITE_URL ?>/order_status.php" id="cancelForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="cancel_order">
                <input type="hidden" name="order_number" id="cancelOrderInput">
                <div class="d-flex gap-2">
                    <button type="button" onclick="hideCancelModal()"
                            class="btn btn-outline-secondary flex-fill" style="border-radius:10px;">
                        Urungkan
                    </button>
                    <button type="submit" class="btn btn-danger flex-fill" style="border-radius:10px;">
                        <i class="fas fa-times-circle me-1"></i> Ya, Batalkan
                    </button>
                </div>
            </form>
        </div>
    </div>

<?php else: ?>
    <!-- ══ LIST VIEW ════════════════════════════════════ -->
    <?php if (empty($orders) && !$search && !$filterSt && !$filterPay): ?>
        <div class="text-center py-5">
            <div style="width:90px;height:90px;background:#e0f7f7;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:2.2rem;color:#00b8b8;margin:0 auto 1.2rem;">
                <i class="fas fa-box-open"></i>
            </div>
            <h4 class="fw-bold" style="color:#1a1a2e;">Belum ada pesanan</h4>
            <p class="text-muted">Yuk mulai belanja ikan nila segar dari Kamadi Fish Farm!</p>
            <a href="<?= SITE_URL ?>/#products" class="btn btn-primary mt-2" style="border-radius:12px;">
                <i class="fas fa-store me-2"></i> Mulai Belanja
            </a>
        </div>
    <?php else: ?>

        <!-- Stats dashboard -->
        <div class="row g-3 mb-4">
            <?php
            $statCards = [
                ['icon'=>'shopping-bag','label'=>'Total Pesanan','val'=>$stats['total'],'color'=>'#1e6091','bg'=>'#dbeafe','filter'=>''],
                ['icon'=>'clock','label'=>'Menunggu Bayar','val'=>$stats['pending'],'color'=>'#b45309','bg'=>'#fef3c7','filter'=>'pending'],
                ['icon'=>'cog','label'=>'Diproses','val'=>$stats['processing'],'color'=>'#7c3aed','bg'=>'#ede9fe','filter'=>'processing'],
                ['icon'=>'check-circle','label'=>'Selesai','val'=>$stats['delivered'],'color'=>'#065f46','bg'=>'#d1fae5','filter'=>'delivered'],
            ];
            foreach ($statCards as $sc):
                $isActive = $filterSt === $sc['filter'] && ($sc['filter'] !== '' || (!$filterSt && !$filterPay && !$search));
                $href = $sc['filter'] ? '?status='.$sc['filter'] : SITE_URL.'/order_status.php';
            ?>
            <div class="col-6 col-md-3">
                <a href="<?= $href ?>" class="text-decoration-none">
                <div style="background:#fff;border-radius:16px;padding:1.1rem 1.2rem;box-shadow:0 2px 12px rgba(0,0,0,.06);border:1.5px solid <?= $isActive ? $sc['color'] : '#f0f0f0' ?>;display:flex;align-items:center;gap:.9rem;transition:all .2s;cursor:pointer;"
                     onmouseover="this.style.borderColor='<?= $sc['color'] ?>';this.style.boxShadow='0 6px 20px rgba(0,0,0,.1)'"
                     onmouseout="this.style.borderColor='<?= $isActive ? $sc['color'] : '#f0f0f0' ?>';this.style.boxShadow='0 2px 12px rgba(0,0,0,.06)'">
                    <div style="width:44px;height:44px;border-radius:12px;background:<?= $sc['bg'] ?>;color:<?= $sc['color'] ?>;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;">
                        <i class="fas fa-<?= $sc['icon'] ?>"></i>
                    </div>
                    <div>
                        <div style="font-size:1.4rem;font-weight:800;color:<?= $sc['color'] ?>;line-height:1;"><?= $sc['val'] ?></div>
                        <div style="font-size:.72rem;color:#888;margin-top:2px;"><?= $sc['label'] ?></div>
                    </div>
                </div>
                </a>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Search + Filter -->
        <div style="background:#fff;border-radius:16px;padding:1rem 1.2rem;box-shadow:0 2px 12px rgba(0,0,0,.05);border:1.5px solid #f0f0f0;margin-bottom:1.25rem;">
            <form method="GET" action="" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <div class="input-group" style="border-radius:12px;overflow:hidden;">
                        <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;color:#00838f;">
                            <i class="fas fa-search"></i>
                        </span>
                        <input type="text" name="search" class="form-control" placeholder="Cari no. pesanan..."
                               value="<?= sanitize($search) ?>" style="border-color:#e0e0e0;">
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <select name="status" class="form-select" style="border-color:#e0e0e0;border-radius:12px;font-size:.85rem;">
                        <option value="">Semua Status</option>
                        <option value="pending"    <?= $filterSt==='pending'    ? 'selected':'' ?>>Menunggu</option>
                        <option value="processing" <?= $filterSt==='processing' ? 'selected':'' ?>>Diproses</option>
                        <option value="ready"      <?= $filterSt==='ready'      ? 'selected':'' ?>>Siap Diambil</option>
                        <option value="delivered"  <?= $filterSt==='delivered'  ? 'selected':'' ?>>Selesai</option>
                        <option value="cancelled"  <?= $filterSt==='cancelled'  ? 'selected':'' ?>>Dibatalkan</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <select name="payment" class="form-select" style="border-color:#e0e0e0;border-radius:12px;font-size:.85rem;">
                        <option value="">Semua Pembayaran</option>
                        <option value="pending"  <?= $filterPay==='pending'  ? 'selected':'' ?>>Belum Bayar</option>
                        <option value="uploaded" <?= $filterPay==='uploaded' ? 'selected':'' ?>>Bukti Dikirim</option>
                        <option value="verified" <?= $filterPay==='verified' ? 'selected':'' ?>>Terverifikasi</option>
                        <option value="rejected" <?= $filterPay==='rejected' ? 'selected':'' ?>>Ditolak</option>
                    </select>
                </div>
                <div class="col-12 col-md-1 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100" style="border-radius:12px;background:#006064;border-color:#006064;">
                        <i class="fas fa-filter"></i>
                    </button>
                    <?php if ($search || $filterSt || $filterPay): ?>
                    <a href="<?= SITE_URL ?>/order_status.php" class="btn btn-outline-secondary" style="border-radius:12px;" title="Reset">
                        <i class="fas fa-times"></i>
                    </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Hasil filter info -->
        <?php if ($search || $filterSt || $filterPay): ?>
        <div class="small text-muted mb-3">
            Menampilkan <strong><?= $totalOrders ?></strong> pesanan
            <?= $search ? "dengan kata kunci \"<strong>".sanitize($search)."</strong>\"" : '' ?>
        </div>
        <?php endif; ?>

        <!-- Orders list -->
        <?php if (empty($orders)): ?>
        <div class="text-center py-4">
            <i class="fas fa-search fa-3x mb-3" style="color:#b2ebeb;"></i>
            <div class="fw-semibold text-muted">Tidak ada pesanan yang cocok</div>
        </div>
        <?php else: ?>
        <div class="d-flex flex-column gap-3">
            <?php foreach ($orders as $order): ?>
            <div class="order-list-card" style="background:#fff;border-radius:18px;border:1.5px solid #f0f0f0;box-shadow:0 3px 14px rgba(0,0,0,.06);transition:all .2s;overflow:hidden;">
                <!-- Top stripe -->
                <?php
                $stripeColor = match($order['order_status']) {
                    'delivered' => '#27ae60',
                    'processing','ready' => '#3498db',
                    'cancelled' => '#e74c3c',
                    default => '#f39c12'
                };
                ?>
                <div style="height:4px;background:<?= $stripeColor ?>;"></div>

                <div class="p-3 p-md-4">
                    <div class="row align-items-center g-3">

                        <!-- No. Pesanan + Produk -->
                        <div class="col-12 col-md-4">
                            <div class="d-flex align-items-start gap-2">
                                <div style="width:38px;height:38px;border-radius:10px;background:#f0fdfd;color:#00838f;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                    <i class="fas fa-receipt"></i>
                                </div>
                                <div>
                                    <div style="font-size:.82rem;font-weight:800;color:#1a1a2e;font-family:'Courier New',monospace;">
                                        <?= sanitize($order['order_number']) ?>
                                    </div>
                                    <div style="font-size:.72rem;color:#aaa;margin-top:1px;">
                                        <i class="fas fa-clock me-1"></i><?= formatDateTime($order['created_at']) ?>
                                    </div>
                                    <?php if ($order['item_names']): ?>
                                    <div style="font-size:.75rem;color:#555;margin-top:.3rem;">
                                        <i class="fas fa-fish me-1" style="color:#00b8b8;"></i>
                                        <?= sanitize(mb_strimwidth($order['item_names'], 0, 45, '...')) ?>
                                        <?php if ($order['total_items'] > 0): ?>
                                            <span style="color:#00838f;font-weight:700;">(<?= $order['total_items'] ?> item)</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Total -->
                        <div class="col-6 col-md-2">
                            <div style="font-size:.72rem;color:#888;margin-bottom:.2rem;">Total Pembayaran</div>
                            <div style="font-size:1.05rem;font-weight:800;color:#006064;"><?= formatRupiah($order['total']) ?></div>
                        </div>

                        <!-- Status pesanan -->
                        <div class="col-6 col-md-2">
                            <div style="font-size:.72rem;color:#888;margin-bottom:.3rem;">Status Pesanan</div>
                            <?php
                            $stIcon = match($order['order_status']) {
                                'pending'    => 'clock',
                                'processing' => 'cog',
                                'ready'      => 'store',
                                'delivered'  => 'check-circle',
                                'cancelled'  => 'times-circle',
                                default      => 'circle'
                            };
                            ?>
                            <span class="badge d-inline-flex align-items-center gap-1"
                                  style="font-size:.75rem;padding:.35rem .7rem;border-radius:20px;
                                         background:<?= match($order['order_status']) {
                                             'delivered'=>'#d1fae5','processing','ready'=>'#dbeafe',
                                             'cancelled'=>'#fee2e2',default=>'#fef3c7'} ?>;
                                         color:<?= match($order['order_status']) {
                                             'delivered'=>'#065f46','processing','ready'=>'#1e40af',
                                             'cancelled'=>'#991b1b',default=>'#92400e'} ?>;">
                                <i class="fas fa-<?= $stIcon ?>" style="font-size:.65rem;"></i>
                                <?= getOrderStatusBadge($order['order_status']) ? strip_tags(getOrderStatusBadge($order['order_status'])) : $order['order_status'] ?>
                            </span>
                        </div>

                        <!-- Status pembayaran -->
                        <div class="col-6 col-md-2">
                            <div style="font-size:.72rem;color:#888;margin-bottom:.3rem;">Status Bayar</div>
                            <?php
                            $payIcon = match($order['payment_status']) {
                                'verified'  => 'check-double',
                                'uploaded'  => 'hourglass-half',
                                'rejected'  => 'times-circle',
                                'cancelled' => 'ban',
                                default     => 'clock'
                            };
                            $payColors = [
                                'verified'  => ['#d1fae5','#065f46'],
                                'uploaded'  => ['#dbeafe','#1e40af'],
                                'rejected'  => ['#fee2e2','#991b1b'],
                                'cancelled' => ['#f3f4f6','#374151'],
                                'pending'   => ['#fef3c7','#92400e'],
                            ];
                            [$payBg, $payTxt] = $payColors[$order['payment_status']] ?? ['#f3f4f6','#374151'];
                            ?>
                            <span class="badge d-inline-flex align-items-center gap-1"
                                  style="font-size:.75rem;padding:.35rem .7rem;border-radius:20px;background:<?= $payBg ?>;color:<?= $payTxt ?>;">
                                <i class="fas fa-<?= $payIcon ?>" style="font-size:.65rem;"></i>
                                <?= strip_tags(getPaymentStatusBadge($order['payment_status'])) ?>
                            </span>
                        </div>

                        <!-- Tombol -->
                        <div class="col-6 col-md-2 d-flex flex-column flex-sm-row gap-2 justify-content-md-end align-items-start align-items-md-center">
                            <a href="?order=<?= urlencode($order['order_number']) ?>"
                               class="btn btn-sm" style="border-radius:10px;border:1.5px solid #e0e0e0;color:#555;background:#f9f9f9;font-size:.8rem;font-weight:600;white-space:nowrap;transition:all .2s;">
                                <i class="fas fa-eye me-1"></i> Detail
                            </a>
                            <?php if (in_array($order['payment_status'], ['pending','rejected'])): ?>
                            <a href="<?= SITE_URL ?>/upload_payment.php?order=<?= urlencode($order['order_number']) ?>"
                               class="btn btn-sm fw-bold" style="border-radius:10px;background:linear-gradient(135deg,#006064,#00838f);color:#fff;border:none;font-size:.8rem;white-space:nowrap;box-shadow:0 3px 10px rgba(0,96,100,.3);transition:all .2s;">
                                <i class="fas fa-upload me-1"></i> Bayar
                            </a>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <nav class="mt-4 d-flex justify-content-center">
            <ul class="pagination" style="gap:.25rem;">
                <?php if ($pageNum > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="?p=<?= $pageNum-1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($filterSt) ?>&payment=<?= urlencode($filterPay) ?>"
                       style="border-radius:10px;border-color:#e0e0e0;">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                </li>
                <?php endif; ?>
                <?php for ($i=1; $i<=$totalPages; $i++): ?>
                <li class="page-item <?= $i===$pageNum ? 'active' : '' ?>">
                    <a class="page-link" href="?p=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($filterSt) ?>&payment=<?= urlencode($filterPay) ?>"
                       style="border-radius:10px;<?= $i===$pageNum ? 'background:#006064;border-color:#006064;' : 'border-color:#e0e0e0;' ?>">
                        <?= $i ?>
                    </a>
                </li>
                <?php endfor; ?>
                <?php if ($pageNum < $totalPages): ?>
                <li class="page-item">
                    <a class="page-link" href="?p=<?= $pageNum+1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($filterSt) ?>&payment=<?= urlencode($filterPay) ?>"
                       style="border-radius:10px;border-color:#e0e0e0;">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </nav>
        <?php endif; ?>

        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>

</div><!-- container -->
</div><!-- os-page -->

<!-- Pickup Confirm Modal -->
<div id="pickupModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:20px;padding:1.75rem;max-width:400px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,.2);">
        <h5 class="fw-bold mb-2" style="color:#1a1a2e;">
            <i class="fas fa-check-circle text-success me-2"></i> Konfirmasi Pengambilan
        </h5>
        <p class="text-muted small mb-3">Kamu akan mengkonfirmasi bahwa pesanan <strong id="pickupOrderNum"></strong> sudah berhasil diambil.</p>
        <div class="rounded-3 p-3 mb-3" style="background:#d1fae5;border:1.5px solid #10b981;">
            <div class="small fw-semibold mb-1" style="color:#065f46;">
                <i class="fas fa-info-circle me-1"></i> Yang akan terjadi:
            </div>
            <ul class="small mb-0 ps-3" style="color:#065f46;">
                <li>Status pesanan berubah menjadi <strong>Selesai</strong></li>
                <li>Transaksi dianggap telah selesai</li>
                <li>Tidak dapat dibatalkan setelah dikonfirmasi</li>
            </ul>
        </div>
        <form method="POST" action="<?= SITE_URL ?>/order_status.php" id="pickupForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="confirm_pickup">
            <input type="hidden" name="order_number" id="pickupOrderInput">
            <div class="d-flex gap-2">
                <button type="button" onclick="hidePickupModal()"
                        class="btn btn-outline-secondary flex-fill" style="border-radius:10px;">
                    Batal
                </button>
                <button type="submit" class="btn flex-fill fw-bold"
                        style="background:linear-gradient(135deg,#059669,#047857);color:#fff;border:none;border-radius:10px;">
                    <i class="fas fa-check me-1"></i> Ya, Sudah Diambil
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function showPickupModal(orderNum) {
    document.getElementById('pickupOrderNum').textContent = '#' + orderNum;
    document.getElementById('pickupOrderInput').value = orderNum;
    document.getElementById('pickupModal').style.display = 'flex';
}
function hidePickupModal() {
    document.getElementById('pickupModal').style.display = 'none';
}
document.getElementById('pickupModal')?.addEventListener('click', function(e) {
    if (e.target === this) hidePickupModal();
});

function showCancelModal(orderNum) {
    document.getElementById('cancelOrderNum').textContent = '#' + orderNum;
    document.getElementById('cancelOrderInput').value = orderNum;
    const m = document.getElementById('cancelModal');
    m.style.display = 'flex';
}
function hideCancelModal() {
    document.getElementById('cancelModal').style.display = 'none';
}
document.getElementById('cancelModal')?.addEventListener('click', function(e) {
    if (e.target === this) hideCancelModal();
});

function downloadInvoice() {
    // Trigger print dialog sebagai alternatif PDF
    const btn = document.querySelector('[onclick="downloadInvoice()"]');
    if (btn) { btn.textContent = 'Membuka...'; setTimeout(() => { btn.innerHTML = '<i class="fas fa-file-pdf"></i> Download PDF'; }, 2000); }
    document.getElementById('invoiceHeader').style.display = 'block';
    window.print();
    setTimeout(() => { document.getElementById('invoiceHeader').style.display = 'none'; }, 1000);
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
