<?php
$pageTitle = 'Checkout';
require_once __DIR__ . '/includes/functions.php';
startSession();
requireLogin();

$pdo = getDB();
$userId = $_SESSION['user_id'];

$cartItems = getCartItems($userId);
if (empty($cartItems)) {
    setFlash('warning', 'Keranjang Anda kosong. Silakan tambahkan produk terlebih dahulu.');
    header('Location: ' . SITE_URL . '/');
    exit;
}

$cartTotal = getCartTotal($userId);

// ── Pickup Only ──────────────────────────────────────────
define('FREE_SHIPPING_MIN', 100000);
define('SHIPPING_COST_DEFAULT', 0);

// Pickup: ongkir selalu 0
$shippingCost   = 0;
$isFreeShipping = true;
$grandTotal     = $cartTotal;

$user = getCurrentUser();
$errors = [];
$formData = [
    'shipping_name'     => $user['name'] ?? '',
    'shipping_phone'    => $user['phone'] ?? '',
    'shipping_address'  => $user['address'] ?? '',
    'shipping_city'     => '',
    'shipping_province' => '',
    'shipping_postal'   => '',
    'payment_method'    => 'qris',
    'notes'             => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        $allowedPayment = ['qris', 'transfer'];
        $rawPayment = trim($_POST['payment_method'] ?? 'qris');
        $formData = [
            'shipping_name'     => trim($_POST['shipping_name'] ?? ''),
            'shipping_phone'    => trim($_POST['shipping_phone'] ?? ''),
            'shipping_address'  => 'Pickup',
            'shipping_city'     => 'Pickup',
            'shipping_province' => '',
            'shipping_postal'   => '',
            'payment_method'    => in_array($rawPayment, $allowedPayment) ? $rawPayment : 'qris',
            'shipping_courier'  => 'pickup',
            'shipping_service'  => 'PICKUP',
            'notes'             => trim($_POST['notes'] ?? ''),
        ];

        if (empty($formData['shipping_name'])) $errors[] = 'Nama wajib diisi.';
        if (empty($formData['shipping_phone'])) $errors[] = 'Nomor HP wajib diisi.';

        if (empty($errors)) {
            // Re-check cart & stock
            $cartItems = getCartItems($userId);
            if (empty($cartItems)) {
                setFlash('warning', 'Keranjang kosong.');
                header('Location: ' . SITE_URL . '/cart.php');
                exit;
            }

            // Cek stok semua item
            foreach ($cartItems as $item) {
                if ($item['quantity'] > $item['stock']) {
                    $errors[] = 'Stok "' . sanitize($item['name']) . '" tidak mencukupi.';
                }
            }

            if (empty($errors)) {
                $pdo->beginTransaction();
                try {
                    $orderNumber = generateOrderNumber();
                    $subtotal    = getCartTotal($userId);
                    $shipCost    = 0; // Pickup: gratis
                    $total       = $subtotal;

                    // COD: payment_status langsung verified, order_status processing
                    $payStatus = 'pending';
                    $ordStatus = 'pending';

                    // Insert order
                    $stmt = $pdo->prepare("
                        INSERT INTO orders (order_number, user_id, shipping_name, shipping_phone, shipping_address,
                            shipping_city, shipping_province, shipping_postal, subtotal, shipping_cost, total,
                            payment_method, payment_status, order_status, shipping_courier, notes)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $orderNumber, $userId,
                        $formData['shipping_name'], $formData['shipping_phone'],
                        $formData['shipping_address'], $formData['shipping_city'],
                        $formData['shipping_province'], $formData['shipping_postal'],
                        $subtotal, $shipCost, $total,
                        $formData['payment_method'], $payStatus, $ordStatus,
                        'pickup',
                        $formData['notes']
                    ]);
                    $orderId = $pdo->lastInsertId();

                    // Insert order items & update stock
                    foreach ($cartItems as $item) {
                        $stmt = $pdo->prepare("
                            INSERT INTO order_items (order_id, product_id, product_name, product_price, quantity, subtotal)
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $orderId, $item['product_id'], $item['name'],
                            $item['price'], $item['quantity'],
                            $item['quantity'] * $item['price']
                        ]);

                        // Kurangi stok
                        $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
                        $stmt->execute([$item['quantity'], $item['product_id']]);

                        // Log stok
                        $stmt = $pdo->prepare("INSERT INTO stock_logs (product_id, type, quantity, note, created_by) VALUES (?, 'out', ?, ?, ?)");
                        $stmt->execute([$item['product_id'], $item['quantity'], 'Penjualan Order #' . $orderNumber, $userId]);
                    }

                    // Create payment record
                    $stmt = $pdo->prepare("INSERT INTO payments (order_id, amount) VALUES (?, ?)");
                    $stmt->execute([$orderId, $total]);

                    // Clear cart
                    $stmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ?");
                    $stmt->execute([$userId]);

                    $pdo->commit();

                    setFlash('success', 'Pesanan berhasil dibuat! Silakan upload bukti pembayaran.');
                    header('Location: ' . SITE_URL . '/upload_payment.php?order=' . urlencode($orderNumber));
                    exit;

                } catch (Exception $e) {
                    $pdo->rollBack();
                    $errors[] = 'Terjadi kesalahan. Silakan coba lagi.';
                }
            }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="row mb-4">
        <div class="col">
            <h2 class="fw-bold"><i class="fas fa-credit-card me-2 text-primary"></i> Checkout</h2>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?= SITE_URL ?>/">Beranda</a></li>
                    <li class="breadcrumb-item"><a href="<?= SITE_URL ?>/cart.php">Keranjang</a></li>
                    <li class="breadcrumb-item active">Checkout</li>
                </ol>
            </nav>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $err): ?>
                    <li><?= sanitize($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <?= csrfField() ?>
        <div class="row g-4">
            <!-- Shipping Info -->
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-semibold"><i class="fas fa-map-marker-alt me-2 text-primary"></i> Informasi Pemesan</h6>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Nama <span class="text-danger">*</span></label>
                                <input type="text" name="shipping_name" class="form-control"
                                       value="<?= sanitize($formData['shipping_name']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Nomor HP <span class="text-danger">*</span></label>
                                <input type="tel" name="shipping_phone" class="form-control"
                                       value="<?= sanitize($formData['shipping_phone']) ?>" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Catatan (opsional)</label>
                                <textarea name="notes" class="form-control" rows="2"
                                          placeholder="Catatan untuk penjual..."><?= sanitize($formData['notes']) ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Info Pickup -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-semibold">
                            <i class="fas fa-store me-2 text-success"></i> Metode Pengambilan
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="d-flex align-items-start gap-3 p-3 rounded-3" style="background:#f0faf5; border:2px solid #52b788;">
                            <div style="font-size:2rem;">🏪</div>
                            <div>
                                <div class="fw-bold text-success mb-1">Pickup — Ambil Sendiri ke Lokasi</div>
                                <div class="small text-muted mb-2">
                                    <i class="fas fa-map-marker-alt me-1 text-danger"></i>
                                    <strong>PT Kamadi Fish Farm</strong><br>
                                    Kp. Bugel, Ds. Jampang, Kec. Gunung Sindur, RT13/RW03<br>
                                    Proyek Kolam Ikan Nila, Kab. Bogor, Jawa Barat 16340
                                </div>
                                <ul class="small text-muted mb-0 ps-3">
                                    <li>Jam operasional: Senin–Sabtu, 07.00–17.00 WIB</li>
                                    <li>Tunjukkan nomor pesanan saat pengambilan</li>
                                    <li>Pesanan siap diambil setelah pembayaran terverifikasi</li>
                                </ul>
                            </div>
                        </div>
                        <input type="hidden" name="shipping_courier" value="pickup">
                        <input type="hidden" name="shipping_service" value="PICKUP">
                        <input type="hidden" name="shipping_address" value="Pickup">
                        <input type="hidden" name="shipping_city" value="Pickup">
                    </div>
                </div>

                <!-- Metode Pembayaran -->
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-semibold">
                            <i class="fas fa-wallet me-2 text-primary"></i> Metode Pembayaran
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <!-- QRIS -->
                            <div class="col-6">
                                <label class="payment-option w-100 <?= ($formData['payment_method'] === 'qris') ? 'selected' : '' ?>" for="pay_qris">
                                    <input type="radio" name="payment_method" id="pay_qris" value="qris"
                                           <?= ($formData['payment_method'] === 'qris') ? 'checked' : '' ?> class="d-none">
                                    <div class="pay-icon-wrap" style="background:#fff3e0;">
                                        <i class="fas fa-qrcode" style="color:#e65100;font-size:1.5rem;"></i>
                                    </div>
                                    <div class="pay-label">QRIS</div>
                                    <div class="pay-sub">GoPay, OVO, DANA, dll</div>
                                    <i class="fas fa-check-circle pay-check"></i>
                                </label>
                            </div>
                            <!-- Transfer Bank -->
                            <div class="col-6">
                                <label class="payment-option w-100 <?= ($formData['payment_method'] === 'transfer') ? 'selected' : '' ?>" for="pay_transfer">
                                    <input type="radio" name="payment_method" id="pay_transfer" value="transfer"
                                           <?= ($formData['payment_method'] === 'transfer') ? 'checked' : '' ?> class="d-none">
                                    <div class="pay-icon-wrap" style="background:#e3f2fd;">
                                        <i class="fas fa-university" style="color:#1565c0;font-size:1.5rem;"></i>
                                    </div>
                                    <div class="pay-label">Transfer Bank</div>
                                    <div class="pay-sub">BCA, Mandiri, BRI, dll</div>
                                    <i class="fas fa-check-circle pay-check"></i>
                                </label>
                            </div>
                        </div>
                        <p class="small text-muted mt-3 mb-0">
                            <i class="fas fa-info-circle me-1"></i>
                            Setelah pesanan dibuat, kamu akan diarahkan ke halaman pembayaran sesuai metode yang dipilih.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Order Summary -->
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm sticky-top" style="top:80px">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-semibold"><i class="fas fa-receipt me-2 text-primary"></i> Ringkasan Pesanan</h6>
                    </div>
                    <div class="card-body">
                        <!-- Items -->
                        <?php foreach ($cartItems as $item): ?>
                            <div class="d-flex align-items-center mb-3">
                                <img src="<?= getProductImageUrl($item['image']) ?>"
                                     class="rounded me-2" width="50" height="50" style="object-fit:cover;"
                                     alt="<?= sanitize($item['name']) ?>">
                                <div class="flex-grow-1">
                                    <div class="small fw-semibold"><?= sanitize($item['name']) ?></div>
                                    <small class="text-muted"><?= $item['quantity'] ?> x <?= formatRupiah($item['price']) ?></small>
                                </div>
                                <div class="text-end">
                                    <small class="fw-semibold"><?= formatRupiah($item['subtotal']) ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <hr>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Subtotal</span>
                            <span><?= formatRupiah($cartTotal) ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2 align-items-center">
                            <span class="text-muted">Ongkos Kirim</span>
                            <span class="badge bg-success">GRATIS (Pickup)</span>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between mb-4">
                            <span class="fw-bold fs-5">Total</span>
                            <span class="fw-bold fs-5 text-primary" id="grandTotalDisplay"><?= formatRupiah($grandTotal) ?></span>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 btn-lg" id="submitBtn">
                            <i class="fas fa-check-circle me-2"></i>
                            <span id="submitLabel">Buat Pesanan</span>
                        </button>
                        <a href="<?= SITE_URL ?>/cart.php" class="btn btn-outline-secondary w-100 mt-2">
                            <i class="fas fa-arrow-left me-2"></i> Kembali ke Keranjang
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<style>
.payment-option {
    display: flex; flex-direction: column; align-items: center;
    padding: 1rem 0.75rem; border: 2px solid #e9ecef;
    border-radius: 14px; cursor: pointer; text-align: center;
    transition: all 0.2s; position: relative; background: #fff;
}
.payment-option:hover { border-color: #2d6a4f; }
.payment-option.selected { border-color: #2d6a4f; background: #f0faf5; }
.pay-icon-wrap {
    width: 52px; height: 52px; border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    margin-bottom: 0.5rem;
}
.pay-label { font-size: 0.82rem; font-weight: 700; color: #1a1a2e; }
.pay-sub { font-size: 0.68rem; color: #888; margin-top: 1px; }
.pay-check {
    position: absolute; top: 6px; right: 6px;
    color: #2d6a4f; font-size: 0.75rem; display: none;
}
.payment-option.selected .pay-check { display: block; }

/* ── Pay info box ── */
.pay-info-box {
    background: #f8f9fb; border-radius: 12px;
    padding: 1rem 1.1rem; border: 1px solid #eaecf0;
}

/* ── Bank row ── */
.bank-row {
    display: flex; align-items: center; justify-content: space-between;
    background: #fff; border: 1px solid #eaecf0;
    border-radius: 10px; padding: 0.65rem 0.85rem;
}
.bank-info { display: flex; flex-direction: column; gap: 1px; }
.bank-name { font-size: 0.7rem; color: #888; font-weight: 600; text-transform: uppercase; }
.bank-no { font-size: 0.95rem; font-weight: 800; color: #1a1a2e; letter-spacing: 0.05em; }
.bank-an { font-size: 0.7rem; color: #aaa; }
.btn-copy {
    background: #f0faf5; border: 1px solid #d8f3dc;
    border-radius: 8px; padding: 0.35rem 0.65rem;
    color: #2d6a4f; cursor: pointer; font-size: 0.8rem;
    transition: all 0.2s;
}
.btn-copy:hover { background: #2d6a4f; color: #fff; border-color: #2d6a4f; }
</style>

<script>
// ── Payment method toggle ──
document.querySelectorAll('input[name="payment_method"]').forEach(function(radio) {
    radio.addEventListener('change', function() {
        document.querySelectorAll('.payment-option').forEach(el => el.classList.remove('selected'));
        this.closest('.payment-option').classList.add('selected');
    });
});

function copyText(text) {
    navigator.clipboard.writeText(text).then(function() {
        const t = document.createElement('div');
        t.style.cssText = 'position:fixed;bottom:24px;right:24px;background:#2d6a4f;color:#fff;padding:0.6rem 1.2rem;border-radius:10px;font-size:0.85rem;font-weight:600;z-index:9999;box-shadow:0 4px 16px rgba(45,106,79,0.4);';
        t.innerHTML = '<i class="fas fa-check me-2"></i>Nomor disalin!';
        document.body.appendChild(t);
        setTimeout(() => t.remove(), 2500);
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
