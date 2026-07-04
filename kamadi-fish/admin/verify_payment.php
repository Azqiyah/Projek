<?php
$pageTitle = 'Verifikasi Pembayaran';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();

// ── Handle POST ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token tidak valid.');
    } else {
        $orderId = sanitizeInt($_POST['order_id'] ?? 0);
        $action  = $_POST['action'] ?? '';
        $reason  = trim($_POST['rejection_reason'] ?? '');

        if ($action === 'approve') {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE payments SET verified_by=?,verified_at=NOW(),updated_at=NOW() WHERE order_id=?")->execute([$_SESSION['user_id'],$orderId]);
                $pdo->prepare("UPDATE orders SET payment_status='verified',order_status='processing',updated_at=NOW() WHERE id=?")->execute([$orderId]);
                $pdo->commit();
                setFlash('success', '✅ Pembayaran berhasil diverifikasi!');
            } catch (Exception $e) {
                $pdo->rollBack();
                setFlash('danger', 'Gagal memverifikasi pembayaran.');
            }
        } elseif ($action === 'reject') {
            if (empty($reason)) {
                setFlash('danger', 'Alasan penolakan wajib diisi.');
                header('Location: '.ADMIN_URL.'/verify_payment.php'); exit;
            }
            $pdo->prepare("UPDATE payments SET rejection_reason=?,updated_at=NOW() WHERE order_id=?")->execute([$reason,$orderId]);
            $pdo->prepare("UPDATE orders SET payment_status='rejected',updated_at=NOW() WHERE id=?")->execute([$orderId]);
            setFlash('warning', '❌ Pembayaran ditolak.');
        }
    }

    $next = $pdo->query("SELECT o.id FROM orders o JOIN payments p ON o.id=p.order_id WHERE o.payment_status='uploaded' ORDER BY o.updated_at ASC LIMIT 1")->fetch();
    header('Location: '.ADMIN_URL.'/verify_payment.php'.($next?'?order_id='.$next['id']:''));
    exit;
}

// ── Statistik ──────────────────────────────────────────────
$stUploaded = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='uploaded'")->fetchColumn();
$stVerified = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='verified'")->fetchColumn();
$stRejected = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='rejected'")->fetchColumn();

// ── Filter & Search ────────────────────────────────────────
$filterPay = $_GET['pay_status'] ?? 'uploaded';
$search    = trim($_GET['search'] ?? '');
$perPage   = 6;
$pageNum   = max(1,(int)($_GET['p'] ?? 1));
$offset    = ($pageNum-1)*$perPage;

$where  = ["1=1"];
$params = [];
if ($filterPay) { $where[] = "o.payment_status=?"; $params[] = $filterPay; }
if ($search)    { $where[] = "(o.order_number LIKE ? OR u.name LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
$whereStr = implode(' AND ', $where);

$stmtC = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN users u ON o.user_id=u.id JOIN payments p ON o.id=p.order_id WHERE $whereStr");
$stmtC->execute($params);
$totalCount = (int)$stmtC->fetchColumn();
$totalPages = max(1,ceil($totalCount/$perPage));

$stmt = $pdo->prepare("
    SELECT o.*, u.name as customer_name, u.email as customer_email,
           p.payment_proof, p.id as payment_id, p.verified_at, p.rejection_reason
    FROM orders o JOIN users u ON o.user_id=u.id JOIN payments p ON o.id=p.order_id
    WHERE $whereStr ORDER BY o.updated_at ASC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$payments = $stmt->fetchAll();

// ── Riwayat ────────────────────────────────────────────────
$perPageHist = 10;
$pageHist    = max(1,(int)($_GET['ph'] ?? 1));
$offsetHist  = ($pageHist-1)*$perPageHist;
$stmtH = $pdo->query("
    SELECT o.order_number, u.name as customer_name, o.total, o.payment_status,
           p.verified_at, vu.name as verified_by_name
    FROM orders o JOIN users u ON o.user_id=u.id
    LEFT JOIN payments p ON o.id=p.order_id
    LEFT JOIN users vu ON p.verified_by=vu.id
    WHERE o.payment_status IN('verified','rejected')
    ORDER BY COALESCE(p.verified_at,o.updated_at) DESC
    LIMIT $perPageHist OFFSET $offsetHist
");
$histRows   = $stmtH->fetchAll();
$totalHist  = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status IN('verified','rejected')")->fetchColumn();
$totalPagesH = max(1,ceil($totalHist/$perPageHist));
?>

<style>
/* ── Stats ── */
.vp-stat { background:#fff; border-radius:14px; padding:1rem 1.2rem; box-shadow:0 2px 12px rgba(0,0,0,.06); border:1.5px solid #f0f0f0; display:flex; align-items:center; gap:.85rem; transition:all .2s; cursor:pointer; text-decoration:none; }
.vp-stat:hover { transform:translateY(-3px); box-shadow:0 6px 20px rgba(0,0,0,.1); }
.vp-stat.active { border-width:2px; }
.vp-stat-icon { width:44px; height:44px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.05rem; flex-shrink:0; }
.vp-stat-num { font-size:1.5rem; font-weight:800; line-height:1; }
.vp-stat-lbl { font-size:.7rem; color:#888; margin-top:2px; }

/* ── Filter bar ── */
.vp-filter { background:#fff; border-radius:14px; padding:.85rem 1.1rem; box-shadow:0 2px 10px rgba(0,0,0,.05); border:1.5px solid #f0f0f0; margin-bottom:1.25rem; }

/* ── Payment card ── */
.vp-card {
    background:#fff; border-radius:18px;
    box-shadow:0 4px 20px rgba(0,0,0,.08);
    border:1.5px solid #f0f0f0; overflow:hidden;
    transition:all .2s; display:flex; flex-direction:column;
}
.vp-card:hover { box-shadow:0 8px 32px rgba(0,0,0,.12); transform:translateY(-2px); }
.vp-card-header { padding:.9rem 1.1rem; border-bottom:1px solid #f0f0f0; display:flex; align-items:center; justify-content:space-between; background:linear-gradient(135deg,#f8fffe,#fff); }
.vp-card-body   { padding:1rem 1.1rem; flex:1; }
.vp-card-footer { padding:.85rem 1.1rem; border-top:1px solid #f0f0f0; display:flex; gap:.6rem; }

/* ── Proof image ── */
.vp-proof-wrap { position:relative; border-radius:12px; overflow:hidden; cursor:zoom-in; border:1.5px solid #e0e0e0; }
.vp-proof-wrap img { width:100%; height:220px; object-fit:cover; display:block; transition:transform .3s; }
.vp-proof-wrap:hover img { transform:scale(1.04); }
.vp-proof-overlay { position:absolute; inset:0; background:rgba(0,0,0,0); display:flex; align-items:center; justify-content:center; transition:background .2s; }
.vp-proof-wrap:hover .vp-proof-overlay { background:rgba(0,0,0,.3); }
.vp-proof-zoom { color:#fff; font-size:1.8rem; opacity:0; transition:opacity .2s; }
.vp-proof-wrap:hover .vp-proof-zoom { opacity:1; }

/* ── Info rows ── */
.vp-info-row { display:flex; justify-content:space-between; align-items:center; padding:.38rem 0; font-size:.83rem; border-bottom:1px solid #f4f5f7; }
.vp-info-row:last-child { border-bottom:none; }
.vp-info-label { color:#888; }
.vp-info-val   { font-weight:600; color:#1a1a2e; text-align:right; }

/* ── Nominal highlight ── */
.vp-nominal { background:linear-gradient(135deg,#e0f7f7,#b2ebeb); border:1.5px solid #00b8b8; border-radius:12px; padding:.75rem 1rem; text-align:center; margin:.75rem 0; }
.vp-nominal-lbl { font-size:.7rem; color:#00838f; font-weight:700; text-transform:uppercase; letter-spacing:.5px; }
.vp-nominal-amt { font-size:1.5rem; font-weight:900; color:#006064; line-height:1.1; }

/* ── Buttons ── */
.btn-vp-approve { background:linear-gradient(135deg,#065f46,#059669); color:#fff; border:none; border-radius:10px; padding:.55rem .9rem; font-size:.83rem; font-weight:700; flex:1; transition:all .2s; cursor:pointer; }
.btn-vp-approve:hover { transform:translateY(-1px); box-shadow:0 4px 14px rgba(5,150,105,.4); color:#fff; }
.btn-vp-reject  { background:#fff; color:#dc2626; border:1.5px solid #fecaca; border-radius:10px; padding:.55rem .9rem; font-size:.83rem; font-weight:700; flex:1; transition:all .2s; cursor:pointer; }
.btn-vp-reject:hover  { background:#dc2626; color:#fff; border-color:#dc2626; }
.btn-vp-detail  { background:#f0fdfd; color:#00838f; border:1.5px solid #b2ebeb; border-radius:10px; padding:.55rem .75rem; font-size:.83rem; font-weight:700; transition:all .2s; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center; }
.btn-vp-detail:hover  { background:#00b8b8; color:#fff; border-color:#00b8b8; }

/* ── Status badge ── */
.vp-badge { display:inline-flex; align-items:center; gap:.3rem; padding:.3rem .75rem; border-radius:20px; font-size:.76rem; font-weight:700; }
.vp-badge-pending  { background:#fef3c7; color:#92400e; }
.vp-badge-verified { background:#d1fae5; color:#065f46; }
.vp-badge-rejected { background:#fee2e2; color:#991b1b; }

/* ── History table ── */
.vp-hist-wrap { background:#fff; border-radius:18px; box-shadow:0 3px 16px rgba(0,0,0,.07); overflow:hidden; border:1.5px solid #f0f0f0; margin-top:2rem; }
.vp-hist-table { font-size:.84rem; margin:0; }
.vp-hist-table thead th { background:linear-gradient(135deg,#1b4332,#2d6a4f); color:rgba(255,255,255,.9); font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; padding:.85rem 1rem; border:none; }
.vp-hist-table tbody tr { border-bottom:1px solid #f4f5f7; transition:background .15s; }
.vp-hist-table tbody tr:hover { background:#f0fdfd; }
.vp-hist-table tbody td { padding:.8rem 1rem; vertical-align:middle; border:none; }

/* ── Empty state ── */
.vp-empty { text-align:center; padding:3rem 1rem; }
.vp-empty-icon { width:80px; height:80px; border-radius:50%; background:#e0f7f7; display:flex; align-items:center; justify-content:center; font-size:2rem; color:#00b8b8; margin:0 auto 1rem; }

/* ── Lightbox ── */
#vpLightbox { display:none; position:fixed; inset:0; background:rgba(0,0,0,.88); z-index:9999; align-items:center; justify-content:center; }
#vpLightbox.show { display:flex; }
#vpLightbox img { max-width:90vw; max-height:90vh; border-radius:12px; box-shadow:0 8px 40px rgba(0,0,0,.5); }
#vpLightbox .close-lb { position:absolute; top:20px; right:24px; color:#fff; font-size:2rem; cursor:pointer; line-height:1; }

/* ── Reject modal ── */
#rejectModal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9998; align-items:center; justify-content:center; }
#rejectModal.show { display:flex; }
#rejectModal .modal-box { background:#fff; border-radius:20px; padding:1.75rem; max-width:420px; width:90%; box-shadow:0 20px 60px rgba(0,0,0,.2); }

/* ── Approve modal ── */
#approveModal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9998; align-items:center; justify-content:center; }
#approveModal.show { display:flex; }
#approveModal .modal-box { background:#fff; border-radius:20px; padding:1.75rem; max-width:380px; width:90%; box-shadow:0 20px 60px rgba(0,0,0,.2); }
</style>

<!-- Lightbox -->
<div id="vpLightbox" onclick="this.classList.remove('show')">
    <span class="close-lb">&times;</span>
    <img id="vpLightboxImg" src="" alt="">
</div>

<!-- Approve Modal -->
<div id="approveModal">
    <div class="modal-box">
        <h5 class="fw-bold mb-2"><i class="fas fa-check-circle text-success me-2"></i>Setujui Pembayaran?</h5>
        <p class="text-muted small mb-3">Pastikan nominal dan bukti pembayaran sudah sesuai sebelum menyetujui.</p>
        <p class="mb-3">Pesanan: <strong id="approveOrderNum"></strong></p>
        <form method="POST" action="" id="approveForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="approve">
            <input type="hidden" name="order_id" id="approveOrderId">
            <div class="d-flex gap-2">
                <button type="button" onclick="document.getElementById('approveModal').classList.remove('show')"
                        class="btn btn-outline-secondary flex-fill" style="border-radius:10px;">Batal</button>
                <button type="submit" class="btn btn-success flex-fill fw-bold" style="border-radius:10px;">
                    <i class="fas fa-check me-1"></i> Ya, Setujui
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reject Modal -->
<div id="rejectModal">
    <div class="modal-box">
        <h5 class="fw-bold mb-2"><i class="fas fa-times-circle text-danger me-2"></i>Tolak Pembayaran</h5>
        <p class="text-muted small mb-3">Masukkan alasan penolakan yang akan dilihat oleh pelanggan.</p>
        <form method="POST" action="" id="rejectForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="order_id" id="rejectOrderId">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Alasan Penolakan <span class="text-danger">*</span></label>
                <textarea name="rejection_reason" class="form-control" rows="3"
                          placeholder="Contoh: Nominal tidak sesuai, bukti tidak jelas..." required
                          style="border-radius:10px;border-color:#e0e0e0;"></textarea>
            </div>
            <div class="d-flex gap-2">
                <button type="button" onclick="document.getElementById('rejectModal').classList.remove('show')"
                        class="btn btn-outline-secondary flex-fill" style="border-radius:10px;">Batal</button>
                <button type="submit" class="btn btn-danger flex-fill fw-bold" style="border-radius:10px;">
                    <i class="fas fa-times me-1"></i> Tolak Pembayaran
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ══ HEADER ══════════════════════════════════════════════ -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Verifikasi Pembayaran</h5>
        <small class="text-muted">Periksa dan verifikasi bukti pembayaran dari pelanggan</small>
    </div>
    <?php if ($stUploaded > 0): ?>
    <span class="badge bg-warning text-dark" style="font-size:.85rem;padding:.5rem .9rem;border-radius:10px;">
        <i class="fas fa-clock me-1"></i> <?= $stUploaded ?> menunggu verifikasi
    </span>
    <?php endif; ?>
</div>

<!-- ══ STAT CARDS ══════════════════════════════════════════ -->
<div class="row g-3 mb-4">
    <?php
    $statDef = [
        ['val'=>$stUploaded,'label'=>'Menunggu Verifikasi','icon'=>'hourglass-half','color'=>'#92400e','bg'=>'#fef3c7','filter'=>'uploaded'],
        ['val'=>$stVerified,'label'=>'Terverifikasi',      'icon'=>'check-double', 'color'=>'#065f46','bg'=>'#d1fae5','filter'=>'verified'],
        ['val'=>$stRejected,'label'=>'Ditolak',             'icon'=>'times-circle', 'color'=>'#991b1b','bg'=>'#fee2e2','filter'=>'rejected'],
    ];
    foreach ($statDef as $sc):
        $isActive = $filterPay === $sc['filter'];
    ?>
    <div class="col-4">
        <a href="?pay_status=<?= $sc['filter'] ?><?= $search?'&search='.urlencode($search):'' ?>"
           class="vp-stat <?= $isActive?'active':'' ?>"
           style="border-color:<?= $isActive?$sc['color']:'#f0f0f0' ?>;">
            <div class="vp-stat-icon" style="background:<?= $sc['bg'] ?>;color:<?= $sc['color'] ?>;">
                <i class="fas fa-<?= $sc['icon'] ?>"></i>
            </div>
            <div>
                <div class="vp-stat-num" style="color:<?= $sc['color'] ?>;"><?= $sc['val'] ?></div>
                <div class="vp-stat-lbl"><?= $sc['label'] ?></div>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>

<!-- ══ FILTER ══════════════════════════════════════════════ -->
<div class="vp-filter">
    <form method="GET" action="" class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <div class="input-group input-group-sm">
                <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-search" style="color:#2d6a4f;"></i></span>
                <input type="text" name="search" class="form-control" placeholder="No. pesanan / nama pelanggan..."
                       value="<?= sanitize($search) ?>" style="border-color:#e0e0e0;">
            </div>
        </div>
        <div class="col-6 col-md-4">
            <select name="pay_status" class="form-select form-select-sm" style="border-color:#e0e0e0;">
                <option value="">Semua Status</option>
                <option value="uploaded" <?= $filterPay==='uploaded'?'selected':'' ?>>⏳ Menunggu</option>
                <option value="verified" <?= $filterPay==='verified'?'selected':'' ?>>✅ Terverifikasi</option>
                <option value="rejected" <?= $filterPay==='rejected'?'selected':'' ?>>❌ Ditolak</option>
            </select>
        </div>
        <div class="col-6 col-md-3 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-primary flex-fill" style="border-radius:8px;background:#2d6a4f;border-color:#2d6a4f;"><i class="fas fa-filter me-1"></i> Filter</button>
            <?php if ($search||($filterPay&&$filterPay!=='uploaded')): ?>
            <a href="<?= ADMIN_URL ?>/verify_payment.php" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;"><i class="fas fa-times"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- ══ PAYMENT CARDS GRID ══════════════════════════════════ -->
<?php if (empty($payments)): ?>
<div class="vp-empty">
    <div class="vp-empty-icon"><i class="fas fa-check-double"></i></div>
    <h5 class="fw-bold" style="color:#1a1a2e;">
        <?= $filterPay==='uploaded' ? 'Tidak ada pembayaran yang menunggu verifikasi' : 'Tidak ada data ditemukan' ?>
    </h5>
    <p class="text-muted small">
        <?= $filterPay==='uploaded' ? 'Semua pembayaran sudah diproses 🎉' : 'Coba ubah filter atau kata kunci pencarian.' ?>
    </p>
</div>
<?php else: ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <small class="text-muted">Menampilkan <?= $offset+1 ?>–<?= min($offset+$perPage,$totalCount) ?> dari <?= $totalCount ?> pembayaran</small>
</div>

<div class="row g-3 mb-4">
<?php foreach ($payments as $pay):
    $badgeClass = match($pay['payment_status']) { 'verified'=>'vp-badge-verified','rejected'=>'vp-badge-rejected',default=>'vp-badge-pending' };
    $badgeIcon  = match($pay['payment_status']) { 'verified'=>'check-double','rejected'=>'times-circle',default=>'hourglass-half' };
    $badgeLabel = match($pay['payment_status']) { 'verified'=>'Terverifikasi','rejected'=>'Ditolak',default=>'Menunggu' };
?>
<div class="col-12 col-md-6 col-xl-4">
    <div class="vp-card">
        <!-- Card header -->
        <div class="vp-card-header">
            <div>
                <div style="font-family:'Courier New',monospace;font-size:.8rem;font-weight:700;color:#1a1a2e;"><?= sanitize($pay['order_number']) ?></div>
                <div style="font-size:.72rem;color:#888;"><i class="fas fa-clock me-1"></i><?= formatDateTime($pay['updated_at']) ?></div>
            </div>
            <span class="vp-badge <?= $badgeClass ?>">
                <i class="fas fa-<?= $badgeIcon ?>" style="font-size:.65rem;"></i>
                <?= $badgeLabel ?>
            </span>
        </div>

        <!-- Card body -->
        <div class="vp-card-body">
            <!-- Bukti pembayaran -->
            <?php if ($pay['payment_proof']): ?>
            <div class="vp-proof-wrap mb-3"
                 onclick="openLightbox('<?= UPLOAD_URL ?>payments/<?= sanitize($pay['payment_proof']) ?>')">
                <img src="<?= UPLOAD_URL ?>payments/<?= sanitize($pay['payment_proof']) ?>"
                     alt="Bukti Bayar" loading="lazy">
                <div class="vp-proof-overlay">
                    <i class="fas fa-search-plus vp-proof-zoom"></i>
                </div>
            </div>
            <?php else: ?>
            <div class="d-flex align-items-center justify-content-center mb-3"
                 style="height:160px;background:#f8f9fb;border-radius:12px;border:1.5px dashed #e0e0e0;">
                <div class="text-center text-muted">
                    <i class="fas fa-image fa-2x mb-2 d-block opacity-25"></i>
                    <small>Belum ada bukti</small>
                </div>
            </div>
            <?php endif; ?>

            <!-- Nominal -->
            <div class="vp-nominal">
                <div class="vp-nominal-lbl">Total Pembayaran</div>
                <div class="vp-nominal-amt"><?= formatRupiah($pay['total']) ?></div>
            </div>

            <!-- Info rows -->
            <div class="vp-info-row">
                <span class="vp-info-label">Pelanggan</span>
                <span class="vp-info-val"><?= sanitize($pay['customer_name']) ?></span>
            </div>
            <div class="vp-info-row">
                <span class="vp-info-label">Email</span>
                <span class="vp-info-val" style="font-size:.75rem;"><?= sanitize($pay['customer_email']) ?></span>
            </div>
            <div class="vp-info-row">
                <span class="vp-info-label">Metode</span>
                <span class="vp-info-val"><span class="badge bg-light text-dark"><?= strtoupper($pay['payment_method']) ?></span></span>
            </div>
            <div class="vp-info-row">
                <span class="vp-info-label">Tgl Upload</span>
                <span class="vp-info-val" style="font-size:.75rem;"><?= formatDateTime($pay['updated_at']) ?></span>
            </div>

            <?php if ($pay['payment_status'] === 'rejected' && $pay['rejection_reason']): ?>
            <div class="mt-2 p-2 rounded-3" style="background:#fee2e2;border:1px solid #fecaca;font-size:.78rem;color:#991b1b;">
                <i class="fas fa-exclamation-circle me-1"></i>
                <strong>Alasan:</strong> <?= sanitize($pay['rejection_reason']) ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Card footer -->
        <div class="vp-card-footer">
            <a href="<?= ADMIN_URL ?>/order_detail.php?id=<?= $pay['id'] ?>"
               class="btn-vp-detail">
                <i class="fas fa-eye me-1"></i> Detail
            </a>
            <?php if ($pay['payment_status'] === 'uploaded'): ?>
            <button type="button" class="btn-vp-approve"
                    onclick="openApprove(<?= $pay['id'] ?>,'<?= sanitize($pay['order_number']) ?>')">
                <i class="fas fa-check me-1"></i> Terima
            </button>
            <button type="button" class="btn-vp-reject"
                    onclick="openReject(<?= $pay['id'] ?>)">
                <i class="fas fa-times me-1"></i> Tolak
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<nav class="d-flex justify-content-center mb-4">
    <ul class="pagination" style="gap:.25rem;">
        <?php for ($i=1;$i<=$totalPages;$i++): ?>
        <li class="page-item <?= $i===$pageNum?'active':'' ?>">
            <a class="page-link" href="?p=<?= $i ?>&pay_status=<?= urlencode($filterPay) ?>&search=<?= urlencode($search) ?>"
               style="border-radius:8px;<?= $i===$pageNum?'background:#2d6a4f;border-color:#2d6a4f;':'' ?>"><?= $i ?></a>
        </li>
        <?php endfor; ?>
    </ul>
</nav>
<?php endif; ?>

<?php endif; ?>

<!-- ══ RIWAYAT VERIFIKASI ══════════════════════════════════ -->
<div class="vp-hist-wrap">
    <div style="padding:1rem 1.4rem;border-bottom:1px solid #f0f0f0;display:flex;align-items:center;justify-content:space-between;">
        <div class="fw-bold" style="font-size:.92rem;"><i class="fas fa-history me-2" style="color:#2d6a4f;"></i>Riwayat Verifikasi</div>
        <small class="text-muted"><?= $totalHist ?> entri</small>
    </div>
    <div class="table-responsive">
        <table class="table vp-hist-table">
            <thead>
                <tr>
                    <th>No. Pesanan</th>
                    <th>Pelanggan</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Diverifikasi Oleh</th>
                    <th>Waktu</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($histRows)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada riwayat</td></tr>
            <?php else: ?>
            <?php foreach ($histRows as $rv):
                $badgeClass = $rv['payment_status']==='verified' ? 'vp-badge-verified' : 'vp-badge-rejected';
                $badgeLabel = $rv['payment_status']==='verified' ? 'Terverifikasi' : 'Ditolak';
            ?>
            <tr>
                <td><span style="font-family:'Courier New',monospace;font-size:.8rem;font-weight:700;background:#f4f5f7;padding:.2rem .5rem;border-radius:6px;"><?= sanitize($rv['order_number']) ?></span></td>
                <td class="fw-semibold" style="font-size:.85rem;"><?= sanitize($rv['customer_name']) ?></td>
                <td class="fw-bold" style="color:#1b4332;"><?= formatRupiah($rv['total']) ?></td>
                <td><span class="vp-badge <?= $badgeClass ?>"><?= $badgeLabel ?></span></td>
                <td><small><?= sanitize($rv['verified_by_name']??'-') ?></small></td>
                <td><small class="text-muted" style="font-size:.75rem;"><?= $rv['verified_at'] ? formatDateTime($rv['verified_at']) : '-' ?></small></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <!-- Pagination riwayat -->
    <?php if ($totalPagesH > 1): ?>
    <div class="d-flex justify-content-center py-2" style="border-top:1px solid #f0f0f0;">
        <nav><ul class="pagination pagination-sm mb-0" style="gap:.2rem;">
            <?php for ($i=1;$i<=$totalPagesH;$i++): ?>
            <li class="page-item <?= $i===$pageHist?'active':'' ?>">
                <a class="page-link" href="?ph=<?= $i ?>&pay_status=<?= urlencode($filterPay) ?>&search=<?= urlencode($search) ?>"
                   style="border-radius:8px;<?= $i===$pageHist?'background:#2d6a4f;border-color:#2d6a4f;':'' ?>"><?= $i ?></a>
            </li>
            <?php endfor; ?>
        </ul></nav>
    </div>
    <?php endif; ?>
</div>

<script>
function openLightbox(src) {
    document.getElementById('vpLightboxImg').src = src;
    document.getElementById('vpLightbox').classList.add('show');
}
function openApprove(id, num) {
    document.getElementById('approveOrderId').value   = id;
    document.getElementById('approveOrderNum').textContent = num;
    document.getElementById('approveModal').classList.add('show');
}
function openReject(id) {
    document.getElementById('rejectOrderId').value = id;
    document.getElementById('rejectModal').classList.add('show');
}
['approveModal','rejectModal','vpLightbox'].forEach(function(id){
    document.getElementById(id).addEventListener('click',function(e){if(e.target===this)this.classList.remove('show');});
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
