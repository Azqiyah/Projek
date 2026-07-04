<?php
$pageTitle = 'Keranjang Belanja';
require_once __DIR__ . '/includes/functions.php';
startSession();
requireLogin();

$pdo    = getDB();
$userId = $_SESSION['user_id'];

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token tidak valid.');
        header('Location: ' . SITE_URL . '/cart.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $productId = sanitizeInt($_POST['product_id'] ?? 0);
        $qty = max(1, sanitizeInt($_POST['qty'] ?? 1));
        if (addToCart($userId, $productId, $qty)) {
            setFlash('success', '✅ Produk berhasil ditambahkan ke keranjang!');
        } else {
            setFlash('danger', 'Produk tidak tersedia.');
        }
        $redirect = $_POST['redirect'] ?? SITE_URL . '/cart.php';
        header('Location: ' . $redirect);
        exit;
    }

    if ($action === 'update') {
        $cartId = sanitizeInt($_POST['cart_id'] ?? 0);
        $qty    = max(1, sanitizeInt($_POST['qty'] ?? 1));
        $stmt   = $pdo->prepare("SELECT p.stock FROM cart c JOIN products p ON c.product_id = p.id WHERE c.id = ? AND c.user_id = ?");
        $stmt->execute([$cartId, $userId]);
        $item = $stmt->fetch();
        if ($item) {
            $qty = min($qty, $item['stock']);
            $pdo->prepare("UPDATE cart SET quantity = ?, updated_at = NOW() WHERE id = ? AND user_id = ?")->execute([$qty, $cartId, $userId]);
        }
        header('Location: ' . SITE_URL . '/cart.php');
        exit;
    }

    if ($action === 'remove') {
        $cartId = sanitizeInt($_POST['cart_id'] ?? 0);
        $pdo->prepare("DELETE FROM cart WHERE id = ? AND user_id = ?")->execute([$cartId, $userId]);
        setFlash('success', 'Produk dihapus dari keranjang.');
        header('Location: ' . SITE_URL . '/cart.php');
        exit;
    }

    if ($action === 'clear') {
        $pdo->prepare("DELETE FROM cart WHERE user_id = ?")->execute([$userId]);
        setFlash('success', 'Keranjang dikosongkan.');
        header('Location: ' . SITE_URL . '/cart.php');
        exit;
    }
}

$cartItems    = getCartItems($userId);
$cartTotal    = getCartTotal($userId);
$shippingCost = 0;
$grandTotal   = $cartTotal;
$totalItems   = array_sum(array_column($cartItems, 'quantity'));
$totalWeight  = array_sum(array_map(fn($i) => ($i['quantity'] * ($i['weight'] ?? 0)), $cartItems));

require_once __DIR__ . '/includes/header.php';
?>

<style>
/* ── Cart Page ── */
.cart-page { background: #f8fffe; min-height: 70vh; }

/* Empty state */
.cart-empty-wrap {
    background: #fff; border-radius: 24px;
    padding: 4rem 2rem; text-align: center;
    box-shadow: 0 4px 24px rgba(0,0,0,0.06);
}
.cart-empty-icon {
    width: 100px; height: 100px; border-radius: 50%;
    background: linear-gradient(135deg, #e0f7f7, #b2ebeb);
    display: flex; align-items: center; justify-content: center;
    font-size: 2.5rem; color: #00b8b8; margin: 0 auto 1.5rem;
}

/* Cart item card */
.cart-item-card {
    background: #fff; border-radius: 16px;
    border: 1.5px solid #f0f0f0;
    padding: 1.1rem 1.2rem; margin-bottom: .75rem;
    transition: all .2s;
}
.cart-item-card:hover {
    border-color: #b2ebeb;
    box-shadow: 0 4px 16px rgba(0,184,184,0.08);
}
.cart-item-img {
    width: 90px; height: 90px; border-radius: 14px;
    object-fit: cover; flex-shrink: 0;
    border: 2px solid #f0f0f0;
}
.cart-item-name { font-size: .95rem; font-weight: 700; color: #1a1a2e; margin-bottom: .2rem; }
.cart-item-price { font-size: .8rem; color: #888; }
.cart-item-meta span {
    font-size: .72rem; background: #f0fdfd; color: #00838f;
    border-radius: 20px; padding: .15rem .55rem;
    font-weight: 600;
}
.cart-item-subtotal { font-size: 1.05rem; font-weight: 800; color: #00838f; }

/* Qty control */
.qty-wrap {
    display: flex; align-items: center; gap: 0;
    border: 1.5px solid #e0e0e0; border-radius: 12px;
    overflow: hidden; background: #fff;
}
.qty-btn {
    width: 34px; height: 34px; border: none; background: #f8f8f8;
    color: #444; font-size: .85rem; cursor: pointer;
    transition: background .15s; display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.qty-btn:hover { background: #e0f7f7; color: #00838f; }
.qty-input {
    width: 44px; height: 34px; border: none; text-align: center;
    font-size: .9rem; font-weight: 700; color: #1a1a2e;
    background: #fff; outline: none;
    -moz-appearance: textfield;
}
.qty-input::-webkit-inner-spin-button,
.qty-input::-webkit-outer-spin-button { -webkit-appearance: none; }

/* Btn remove */
.btn-remove {
    width: 34px; height: 34px; border-radius: 10px;
    border: 1.5px solid #fecaca; background: #fef2f2;
    color: #e74c3c; cursor: pointer; transition: all .2s;
    display: flex; align-items: center; justify-content: center;
    font-size: .85rem;
}
.btn-remove:hover { background: #e74c3c; color: #fff; border-color: #e74c3c; }

/* Summary card */
.summary-card {
    background: #fff; border-radius: 20px;
    box-shadow: 0 8px 32px rgba(0,0,0,0.10);
    border: 1.5px solid #e0f7f7;
    overflow: hidden; position: sticky; top: 90px;
}
.summary-header {
    background: linear-gradient(135deg, #006064, #00838f);
    padding: 1.1rem 1.4rem; color: #fff;
}
.summary-header h6 { font-size: .95rem; font-weight: 700; margin: 0; }
.summary-body { padding: 1.2rem 1.4rem; }
.summary-row {
    display: flex; justify-content: space-between; align-items: center;
    padding: .5rem 0; font-size: .88rem;
}
.summary-row .label { color: #777; }
.summary-row .val   { font-weight: 600; color: #1a1a2e; }
.summary-divider { height: 1px; background: #f0f0f0; margin: .5rem 0; }
.summary-total-row {
    display: flex; justify-content: space-between; align-items: center;
    padding: .75rem 0 .5rem;
}
.summary-total-label { font-size: 1rem; font-weight: 700; color: #1a1a2e; }
.summary-total-val   { font-size: 1.4rem; font-weight: 900; color: #006064; }

.btn-checkout {
    display: block; width: 100%;
    background: linear-gradient(135deg, #006064, #00838f);
    color: #fff; border: none; border-radius: 14px;
    padding: .9rem; font-size: 1rem; font-weight: 700;
    text-align: center; text-decoration: none;
    transition: all .25s;
    box-shadow: 0 4px 18px rgba(0,96,100,0.35);
}
.btn-checkout:hover {
    color: #fff; transform: translateY(-2px);
    box-shadow: 0 8px 28px rgba(0,96,100,0.45);
}

/* Update loading */
.qty-saving { opacity: .5; pointer-events: none; }

/* Pickup badge */
.pickup-badge {
    background: linear-gradient(135deg, #e0f7f7, #b2ebeb);
    border: 1.5px solid #00b8b8; border-radius: 14px;
    padding: .85rem 1rem; margin-bottom: 1rem;
    display: flex; align-items: center; gap: .75rem;
}
.pickup-badge .icon { font-size: 1.4rem; }
.pickup-badge .text { font-size: .82rem; color: #006064; font-weight: 600; line-height: 1.4; }
</style>

<div class="cart-page py-5">
<div class="container">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col">
            <h2 class="fw-bold" style="color:#1a1a2e;">
                <i class="fas fa-shopping-cart me-2" style="color:#00b8b8;"></i> Keranjang Belanja
            </h2>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?= SITE_URL ?>/" style="color:#00838f;">Beranda</a></li>
                    <li class="breadcrumb-item active">Keranjang</li>
                </ol>
            </nav>
        </div>
    </div>

    <?php if (empty($cartItems)): ?>
    <!-- Empty State -->
    <div class="cart-empty-wrap">
        <div class="cart-empty-icon"><i class="fas fa-shopping-cart"></i></div>
        <h4 class="fw-bold mb-2" style="color:#1a1a2e;">Keranjang Anda kosong</h4>
        <p class="text-muted mb-4">Belum ada produk yang ditambahkan. Yuk mulai belanja ikan nila segar!</p>
        <a href="<?= SITE_URL ?>/#products" class="btn-checkout d-inline-block" style="width:auto;padding:.75rem 2rem;">
            <i class="fas fa-store me-2"></i> Mulai Belanja
        </a>
    </div>

    <?php else: ?>
    <div class="row g-4">

        <!-- ── Cart Items ── -->
        <div class="col-lg-8">
            <!-- Header items -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-semibold" style="color:#1a1a2e;">
                    <i class="fas fa-box me-2" style="color:#00b8b8;"></i>
                    <?= $totalItems ?> item &nbsp;·&nbsp;
                    <?php if ($totalWeight > 0): ?>
                        <span class="text-muted">Berat: <?= number_format($totalWeight, 2) ?> kg</span>
                    <?php endif; ?>
                </span>
                <form method="POST" action="" onsubmit="return confirm('Yakin ingin mengosongkan semua keranjang?')">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="clear">
                    <button type="submit" class="btn btn-sm btn-outline-danger" style="border-radius:10px;">
                        <i class="fas fa-trash me-1"></i> Kosongkan
                    </button>
                </form>
            </div>

            <!-- Items -->
            <?php foreach ($cartItems as $item): ?>
            <div class="cart-item-card" id="cart-item-<?= $item['id'] ?>">
                <div class="d-flex align-items-center gap-3">
                    <!-- Foto -->
                    <a href="<?= SITE_URL ?>/product_detail.php?slug=<?= urlencode(createSlug($item['name'])) ?>">
                        <img src="<?= getProductImageUrl($item['image']) ?>"
                             class="cart-item-img"
                             alt="<?= sanitize($item['name']) ?>">
                    </a>

                    <!-- Info -->
                    <div class="flex-grow-1 min-w-0">
                        <div class="cart-item-name">
                            <a href="<?= SITE_URL ?>/product_detail.php?slug=<?= urlencode(createSlug($item['name'])) ?>"
                               class="text-decoration-none" style="color:inherit;">
                                <?= sanitize($item['name']) ?>
                            </a>
                        </div>
                        <div class="cart-item-price mb-1">
                            <?= formatRupiah($item['price']) ?> / <?= sanitize($item['unit']) ?>
                        </div>
                        <div class="cart-item-meta d-flex gap-1 flex-wrap">
                            <?php if (($item['weight'] ?? 0) > 0): ?>
                                <span><i class="fas fa-weight-hanging me-1"></i><?= $item['weight'] ?> kg/<?= sanitize($item['unit']) ?></span>
                            <?php endif; ?>
                            <span><i class="fas fa-box me-1"></i>Stok: <?= $item['stock'] ?></span>
                        </div>
                    </div>

                    <!-- Qty + Action -->
                    <div class="d-flex flex-column align-items-end gap-2">
                        <div class="cart-item-subtotal" id="subtotal-<?= $item['id'] ?>">
                            <?= formatRupiah($item['subtotal']) ?>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <form method="POST" action="" id="form-<?= $item['id'] ?>">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="cart_id" value="<?= $item['id'] ?>">
                                <div class="qty-wrap">
                                    <button type="button" class="qty-btn btn-qty-minus" data-id="<?= $item['id'] ?>" data-price="<?= $item['price'] ?>">
                                        <i class="fas fa-minus"></i>
                                    </button>
                                    <input type="number" name="qty" class="qty-input"
                                           id="qty-<?= $item['id'] ?>"
                                           value="<?= $item['quantity'] ?>"
                                           min="1" max="<?= $item['stock'] ?>"
                                           data-id="<?= $item['id'] ?>"
                                           data-price="<?= $item['price'] ?>">
                                    <button type="button" class="qty-btn btn-qty-plus" data-id="<?= $item['id'] ?>" data-max="<?= $item['stock'] ?>" data-price="<?= $item['price'] ?>">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </form>
                            <!-- Hapus -->
                            <form method="POST" action="" onsubmit="return confirmRemove(event, '<?= sanitize($item['name']) ?>')">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="cart_id" value="<?= $item['id'] ?>">
                                <button type="submit" class="btn-remove" title="Hapus produk ini">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                        <!-- Update btn (submit form) -->
                        <button type="button" onclick="submitUpdate(<?= $item['id'] ?>)"
                                class="btn btn-sm" style="font-size:.72rem;color:#00838f;border:1px solid #b2ebeb;border-radius:8px;padding:.2rem .65rem;background:#f0fdfd;">
                            <i class="fas fa-sync-alt me-1"></i> Update
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <div class="mt-3">
                <a href="<?= SITE_URL ?>/#products" class="btn btn-outline-secondary btn-sm" style="border-radius:10px;">
                    <i class="fas fa-arrow-left me-2"></i> Lanjut Belanja
                </a>
            </div>
        </div>

        <!-- ── Summary ── -->
        <div class="col-lg-4">
            <div class="summary-card">
                <div class="summary-header">
                    <h6><i class="fas fa-receipt me-2"></i> Ringkasan Pesanan</h6>
                </div>
                <div class="summary-body">
                    <!-- Pickup info -->
                    <div class="pickup-badge">
                        <div class="icon">🏪</div>
                        <div class="text">Pickup — Ambil langsung ke lokasi kami di Gunung Sindur, Bogor</div>
                    </div>

                    <!-- Stats -->
                    <div class="summary-row">
                        <span class="label"><i class="fas fa-box me-1"></i> Total Item</span>
                        <span class="val"><?= $totalItems ?> item</span>
                    </div>
                    <?php if ($totalWeight > 0): ?>
                    <div class="summary-row">
                        <span class="label"><i class="fas fa-weight-hanging me-1"></i> Total Berat</span>
                        <span class="val"><?= number_format($totalWeight, 2) ?> kg</span>
                    </div>
                    <?php endif; ?>
                    <div class="summary-row">
                        <span class="label">Subtotal</span>
                        <span class="val" id="summary-subtotal"><?= formatRupiah($cartTotal) ?></span>
                    </div>
                    <div class="summary-row">
                        <span class="label">Ongkos Kirim</span>
                        <span class="badge bg-success" style="font-size:.72rem;">GRATIS (Pickup)</span>
                    </div>
                    <div class="summary-divider"></div>
                    <div class="summary-total-row">
                        <span class="summary-total-label">Total Bayar</span>
                        <span class="summary-total-val" id="summary-total"><?= formatRupiah($grandTotal) ?></span>
                    </div>

                    <a href="<?= SITE_URL ?>/checkout.php" class="btn-checkout mt-2">
                        <i class="fas fa-credit-card me-2"></i> Lanjut ke Checkout
                    </a>
                    <a href="<?= SITE_URL ?>/#products" class="d-block text-center mt-2 text-decoration-none"
                       style="font-size:.82rem;color:#888;">
                        <i class="fas fa-arrow-left me-1"></i> Lanjut Belanja
                    </a>
                </div>
            </div>
        </div>

    </div>
    <?php endif; ?>
</div>
</div>

<!-- Toast notif -->
<div id="cartToast" style="display:none;position:fixed;bottom:24px;right:24px;background:#1b4332;color:#fff;padding:.85rem 1.2rem;border-radius:14px;font-size:.88rem;font-weight:600;z-index:9999;box-shadow:0 8px 28px rgba(0,0,0,0.2);"></div>

<script>
const PRICE_MAP = {};
<?php foreach ($cartItems as $item): ?>
PRICE_MAP[<?= $item['id'] ?>] = <?= $item['price'] ?>;
<?php endforeach; ?>

function formatRp(num) {
    return 'Rp ' + Math.round(num).toLocaleString('id-ID');
}

function showToast(msg, color) {
    const t = document.getElementById('cartToast');
    t.textContent = msg;
    t.style.background = color || '#1b4332';
    t.style.display = 'block';
    setTimeout(() => { t.style.display = 'none'; }, 2500);
}

function updateSubtotal(id) {
    const qty = parseInt(document.getElementById('qty-' + id).value) || 1;
    const price = PRICE_MAP[id] || 0;
    const sub = qty * price;
    document.getElementById('subtotal-' + id).textContent = formatRp(sub);

    // Update grand total
    let total = 0;
    Object.keys(PRICE_MAP).forEach(function(k) {
        const q = parseInt(document.getElementById('qty-' + k)?.value) || 0;
        total += q * PRICE_MAP[k];
    });
    const st = document.getElementById('summary-subtotal');
    const tt = document.getElementById('summary-total');
    if (st) st.textContent = formatRp(total);
    if (tt) tt.textContent = formatRp(total);
}

function submitUpdate(id) {
    const form = document.getElementById('form-' + id);
    if (form) {
        const card = document.getElementById('cart-item-' + id);
        if (card) card.classList.add('qty-saving');
        showToast('⏳ Memperbarui keranjang...', '#1e6091');
        form.submit();
    }
}

function confirmRemove(e, name) {
    if (!confirm('Hapus "' + name + '" dari keranjang?')) {
        e.preventDefault();
        return false;
    }
    return true;
}

// Qty buttons
document.querySelectorAll('.btn-qty-minus').forEach(function(btn) {
    btn.addEventListener('click', function() {
        const id = this.dataset.id;
        const input = document.getElementById('qty-' + id);
        let val = parseInt(input.value);
        if (val > 1) { input.value = val - 1; updateSubtotal(id); }
    });
});
document.querySelectorAll('.btn-qty-plus').forEach(function(btn) {
    btn.addEventListener('click', function() {
        const id = this.dataset.id;
        const input = document.getElementById('qty-' + id);
        const max = parseInt(input.max) || 999;
        let val = parseInt(input.value);
        if (val < max) { input.value = val + 1; updateSubtotal(id); }
        else showToast('⚠ Stok maksimal: ' + max, '#e67e22');
    });
});
document.querySelectorAll('.qty-input').forEach(function(input) {
    input.addEventListener('change', function() { updateSubtotal(this.dataset.id); });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
