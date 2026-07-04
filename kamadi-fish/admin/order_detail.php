<?php
$pageTitle = 'Detail Pesanan';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();
$id = sanitizeInt($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT o.*, u.name as customer_name, u.email as customer_email, u.phone as customer_phone,
           p.payment_proof, p.verified_at, p.rejection_reason,
           vu.name as verified_by_name
    FROM orders o
    JOIN users u ON o.user_id = u.id
    LEFT JOIN payments p ON o.id = p.order_id
    LEFT JOIN users vu ON p.verified_by = vu.id
    WHERE o.id = ?
");
$stmt->execute([$id]);
$order = $stmt->fetch();

if (!$order) {
    setFlash('danger', 'Pesanan tidak ditemukan.');
    header('Location: ' . ADMIN_URL . '/orders.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
$stmt->execute([$id]);
$items = $stmt->fetchAll();

// Update status
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token tidak valid.');
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'update_status') {
            $status = $_POST['order_status'] ?? '';
            $validStatuses = ['pending', 'processing', 'ready', 'delivered', 'cancelled'];
            if (in_array($status, $validStatuses)) {
                $stmt = $pdo->prepare("UPDATE orders SET order_status = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$status, $id]);
                setFlash('success', 'Status pesanan diperbarui.');
            }
        }
    }
    header('Location: ' . ADMIN_URL . '/order_detail.php?id=' . $id);
    exit;
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Detail Pesanan</h5>
        <small class="text-muted"><?= sanitize($order['order_number']) ?></small>
    </div>
    <a href="<?= ADMIN_URL ?>/orders.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-2"></i> Kembali
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <!-- Order Items -->
        <div class="table-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-semibold"><i class="fas fa-box me-2 text-primary"></i> Item Pesanan</h6>
                <div class="d-flex gap-2">
                    <?= getOrderStatusBadge($order['order_status']) ?>
                    <?= getPaymentStatusBadge($order['payment_status']) ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Produk</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Harga</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= sanitize($item['product_name']) ?></td>
                                <td class="text-center"><?= $item['quantity'] ?></td>
                                <td class="text-end"><?= formatRupiah($item['product_price']) ?></td>
                                <td class="text-end fw-semibold"><?= formatRupiah($item['subtotal']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <td colspan="3" class="text-end">Subtotal</td>
                            <td class="text-end"><?= formatRupiah($order['subtotal']) ?></td>
                        </tr>
                        <tr>
                            <td colspan="3" class="text-end">Ongkos Kirim</td>
                            <td class="text-end"><?= formatRupiah($order['shipping_cost']) ?></td>
                        </tr>
                        <tr>
                            <td colspan="3" class="text-end fw-bold">Total</td>
                            <td class="text-end fw-bold text-primary fs-5"><?= formatRupiah($order['total']) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Shipping Info -->
        <div class="table-card p-4">
            <h6 class="fw-semibold mb-3"><i class="fas fa-map-marker-alt me-2 text-primary"></i> Informasi Pengiriman</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <small class="text-muted">Nama Penerima</small>
                    <div class="fw-semibold"><?= sanitize($order['shipping_name']) ?></div>
                </div>
                <div class="col-md-6">
                    <small class="text-muted">Nomor HP</small>
                    <div class="fw-semibold"><?= sanitize($order['shipping_phone']) ?></div>
                </div>
                <div class="col-12">
                    <small class="text-muted">Alamat Lengkap</small>
                    <div class="fw-semibold">
                        <?= sanitize($order['shipping_address']) ?>,
                        <?= sanitize($order['shipping_city']) ?>
                        <?= $order['shipping_province'] ? ', ' . sanitize($order['shipping_province']) : '' ?>
                        <?= $order['shipping_postal'] ? ' ' . sanitize($order['shipping_postal']) : '' ?>
                    </div>
                </div>
                <?php if ($order['notes']): ?>
                    <div class="col-12">
                        <small class="text-muted">Catatan</small>
                        <div><?= sanitize($order['notes']) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <!-- Customer Info -->
        <div class="table-card p-4 mb-4">
            <h6 class="fw-semibold mb-3"><i class="fas fa-user me-2 text-primary"></i> Info Pelanggan</h6>
            <div class="mb-2">
                <small class="text-muted">Nama</small>
                <div class="fw-semibold"><?= sanitize($order['customer_name']) ?></div>
            </div>
            <div class="mb-2">
                <small class="text-muted">Email</small>
                <div><?= sanitize($order['customer_email']) ?></div>
            </div>
            <div>
                <small class="text-muted">Tanggal Pesan</small>
                <div><?= formatDateTime($order['created_at']) ?></div>
            </div>
        </div>

        <!-- Update Status -->
        <div class="table-card p-4 mb-4">
            <h6 class="fw-semibold mb-3"><i class="fas fa-edit me-2 text-primary"></i> Update Status</h6>

            <?php if ($order['order_status'] === 'cancelled'): ?>
                <div class="alert alert-danger mb-3 py-2">
                    <i class="fas fa-times-circle me-2"></i>
                    <strong>Pesanan Dibatalkan</strong><br>
                    <small class="text-muted">
                        <?php if ($order['payment_status'] === 'cancelled'): ?>
                            Dibatalkan oleh <strong>customer</strong> sebelum pembayaran.
                        <?php else: ?>
                            Dibatalkan oleh admin.
                        <?php endif; ?>
                    </small>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_status">
                <select name="order_status" class="form-select mb-3"
                        <?= $order['order_status'] === 'cancelled' ? 'disabled' : '' ?>>
                    <option value="pending" <?= $order['order_status'] === 'pending' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="processing" <?= $order['order_status'] === 'processing' ? 'selected' : '' ?>>Sedang Diproses</option>
                    <option value="ready" <?= $order['order_status'] === 'ready' ? 'selected' : '' ?>>Siap Diambil</option>
                    <option value="delivered" <?= $order['order_status'] === 'delivered' ? 'selected' : '' ?>>Selesai</option>
                    <option value="cancelled" <?= $order['order_status'] === 'cancelled' ? 'selected' : '' ?>>Dibatalkan</option>
                </select>
                <?php if ($order['order_status'] === 'cancelled'): ?>
                    <input type="hidden" name="order_status" value="cancelled">
                    <button type="button" class="btn btn-secondary w-100 btn-sm" disabled>
                        <i class="fas fa-lock me-2"></i> Pesanan Sudah Dibatalkan
                    </button>
                <?php else: ?>
                    <button type="submit" class="btn btn-primary w-100 btn-sm">
                        <i class="fas fa-save me-2"></i> Update Status
                    </button>
                <?php endif; ?>
            </form>
        </div>

        <!-- Payment Info -->
        <div class="table-card p-4">
            <h6 class="fw-semibold mb-3"><i class="fas fa-wallet me-2 text-primary"></i> Info Pembayaran</h6>
            <div class="mb-2">
                <small class="text-muted">Metode</small>
                <div class="fw-semibold"><?= strtoupper($order['payment_method']) ?></div>
            </div>
            <div class="mb-2">
                <small class="text-muted">Status</small>
                <div><?= getPaymentStatusBadge($order['payment_status']) ?></div>
            </div>
            <?php if ($order['payment_proof']): ?>
                <div class="mb-2">
                    <small class="text-muted">Bukti Pembayaran</small>
                    <div class="mt-1">
                        <a href="<?= UPLOAD_URL ?>payments/<?= sanitize($order['payment_proof']) ?>" target="_blank">
                            <img src="<?= UPLOAD_URL ?>payments/<?= sanitize($order['payment_proof']) ?>"
                                 class="img-fluid rounded border" style="max-height:150px;" alt="Bukti Bayar">
                        </a>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($order['payment_status'] === 'uploaded'): ?>
                <a href="<?= ADMIN_URL ?>/verify_payment.php?order_id=<?= $order['id'] ?>"
                   class="btn btn-success btn-sm w-100 mt-2">
                    <i class="fas fa-check me-2"></i> Verifikasi Pembayaran
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
