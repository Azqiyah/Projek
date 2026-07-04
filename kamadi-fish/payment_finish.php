<?php
/**
 * Halaman Status Pembayaran
 * PT Kamadi Fish Farm
 */
require_once __DIR__ . '/includes/functions.php';
startSession();
requireLogin();

$orderNumber = trim($_GET['order'] ?? '');
if (empty($orderNumber)) {
    header('Location: ' . SITE_URL . '/order_status.php');
    exit;
}

$pdo    = getDB();
$userId = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM orders WHERE order_number = ? AND user_id = ?");
$stmt->execute([$orderNumber, $userId]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: ' . SITE_URL . '/order_status.php');
    exit;
}

$pageTitle = 'Status Pembayaran';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 text-center">

            <?php if ($order['payment_status'] === 'verified'): ?>
                <div class="mb-4">
                    <div style="width:90px;height:90px;background:#d8f3dc;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto;">
                        <i class="fas fa-check-circle text-success" style="font-size:2.5rem;"></i>
                    </div>
                </div>
                <h3 class="fw-bold text-success mb-2">Pembayaran Berhasil!</h3>
                <p class="text-muted mb-4">Pesanan <strong><?= sanitize($orderNumber) ?></strong> sudah dikonfirmasi dan sedang diproses.</p>

            <?php elseif ($order['payment_status'] === 'pending'): ?>
                <div class="mb-4">
                    <div style="width:90px;height:90px;background:#fff3cd;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto;">
                        <i class="fas fa-clock text-warning" style="font-size:2.5rem;"></i>
                    </div>
                </div>
                <h3 class="fw-bold text-warning mb-2">Menunggu Pembayaran</h3>
                <p class="text-muted mb-4">Pesanan <strong><?= sanitize($orderNumber) ?></strong> menunggu konfirmasi pembayaran.</p>

            <?php else: ?>
                <div class="mb-4">
                    <div style="width:90px;height:90px;background:#f8d7da;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto;">
                        <i class="fas fa-times-circle text-danger" style="font-size:2.5rem;"></i>
                    </div>
                </div>
                <h3 class="fw-bold text-danger mb-2">Pembayaran Gagal</h3>
                <p class="text-muted mb-4">Pesanan <strong><?= sanitize($orderNumber) ?></strong> tidak berhasil dibayar.</p>
            <?php endif; ?>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">No. Pesanan</span>
                        <strong><?= sanitize($order['order_number']) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Total</span>
                        <strong class="text-primary"><?= formatRupiah($order['total']) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Status</span>
                        <?= getPaymentStatusBadge($order['payment_status']) ?>
                    </div>
                </div>
            </div>

            <a href="<?= SITE_URL ?>/order_status.php" class="btn btn-primary btn-lg w-100">
                <i class="fas fa-list me-2"></i> Lihat Status Pesanan
            </a>
            <a href="<?= SITE_URL ?>/" class="btn btn-outline-secondary w-100 mt-2">
                <i class="fas fa-home me-2"></i> Kembali ke Beranda
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
