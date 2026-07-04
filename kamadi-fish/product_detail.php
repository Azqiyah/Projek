<?php
require_once __DIR__ . '/includes/functions.php';
startSession();

$slug = trim($_GET['slug'] ?? '');
if (empty($slug)) {
    header('Location: ' . SITE_URL . '/');
    exit;
}

$product = getProductBySlug($slug);
if (!$product) {
    setFlash('danger', 'Produk tidak ditemukan.');
    header('Location: ' . SITE_URL . '/');
    exit;
}

$pageTitle = $product['name'];

// Handle add to cart
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_to_cart') {
    if (!isLoggedIn()) {
        header('Location: ' . SITE_URL . '/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token tidak valid.');
    } else {
        $qty = max(1, sanitizeInt($_POST['qty'] ?? 1));
        if (addToCart($_SESSION['user_id'], $product['id'], $qty)) {
            setFlash('success', 'Produk berhasil ditambahkan ke keranjang!');
        } else {
            setFlash('danger', 'Gagal menambahkan produk ke keranjang.');
        }
    }
    header('Location: ' . SITE_URL . '/product_detail.php?slug=' . urlencode($slug));
    exit;
}

// Related products
$pdo = getDB();
$stmt = $pdo->prepare("
    SELECT p.*, c.name as category_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.is_active = 1 AND p.id != ? AND p.category_id = ?
    LIMIT 4
");
$stmt->execute([$product['id'], $product['category_id']]);
$relatedProducts = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= SITE_URL ?>/">Beranda</a></li>
            <li class="breadcrumb-item"><a href="<?= SITE_URL ?>/?category=<?= $product['category_id'] ?>"><?= sanitize($product['category_name'] ?? 'Produk') ?></a></li>
            <li class="breadcrumb-item active"><?= sanitize($product['name']) ?></li>
        </ol>
    </nav>

    <div class="row g-5">
        <!-- Product Image -->
        <div class="col-md-5">
            <div class="product-detail-img-wrap">
                <img src="<?= getProductImageUrl($product['image']) ?>"
                     class="img-fluid rounded-3 shadow"
                     alt="<?= sanitize($product['name']) ?>"
                     id="mainProductImg">
            </div>
        </div>

        <!-- Product Info -->
        <div class="col-md-7">
            <span class="badge bg-primary mb-2"><?= sanitize($product['category_name'] ?? '') ?></span>
            <h1 class="h2 fw-bold mb-2"><?= sanitize($product['name']) ?></h1>

            <div class="product-detail-price mb-3">
                <?= formatRupiah($product['price']) ?>
                <span class="text-muted fs-6 fw-normal">/ <?= sanitize($product['unit']) ?></span>
            </div>

            <!-- Stock Info -->
            <div class="mb-3">
                <?php if ($product['stock'] > 10): ?>
                    <span class="badge bg-success"><i class="fas fa-check me-1"></i> Stok Tersedia (<?= $product['stock'] ?> <?= sanitize($product['unit']) ?>)</span>
                <?php elseif ($product['stock'] > 0): ?>
                    <span class="badge bg-warning text-dark"><i class="fas fa-exclamation me-1"></i> Stok Terbatas (<?= $product['stock'] ?> <?= sanitize($product['unit']) ?>)</span>
                <?php else: ?>
                    <span class="badge bg-danger"><i class="fas fa-times me-1"></i> Stok Habis</span>
                <?php endif; ?>
            </div>

            <!-- Description -->
            <div class="mb-4">
                <h6 class="fw-semibold">Deskripsi Produk</h6>
                <p class="text-muted"><?= nl2br(sanitize($product['description'] ?? '')) ?></p>
            </div>

            <!-- Add to Cart -->
            <?php if ($product['stock'] > 0): ?>
                <?php if (isLoggedIn()): ?>
                    <form method="POST" action="">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="add_to_cart">
                        <div class="row g-2 align-items-center mb-3">
                            <div class="col-auto">
                                <label class="form-label fw-semibold mb-0">Jumlah:</label>
                            </div>
                            <div class="col-auto">
                                <div class="input-group qty-input">
                                    <button type="button" class="btn btn-outline-secondary" id="qtyMinus">
                                        <i class="fas fa-minus"></i>
                                    </button>
                                    <input type="number" name="qty" id="qtyInput" class="form-control text-center"
                                           value="1" min="1" max="<?= $product['stock'] ?>" style="width:70px">
                                    <button type="button" class="btn btn-outline-secondary" id="qtyPlus">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-auto">
                                <span class="text-muted small">Maks. <?= $product['stock'] ?> <?= sanitize($product['unit']) ?></span>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-lg px-4">
                                <i class="fas fa-cart-plus me-2"></i> Tambah ke Keranjang
                            </button>
                            <a href="<?= SITE_URL ?>/cart.php" class="btn btn-outline-primary btn-lg px-4">
                                <i class="fas fa-shopping-cart me-2"></i> Lihat Keranjang
                            </a>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <a href="<?= SITE_URL ?>/login.php?redirect=<?= urlencode($_SERVER['REQUEST_URI']) ?>" class="fw-semibold">Login</a>
                        untuk menambahkan produk ke keranjang.
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <button class="btn btn-secondary btn-lg" disabled>
                    <i class="fas fa-times me-2"></i> Stok Habis
                </button>
            <?php endif; ?>

            <!-- Product Meta -->
            <div class="product-meta mt-4 pt-3 border-top">
                <div class="row g-2">
                    <div class="col-6">
                        <small class="text-muted"><i class="fas fa-tag me-1"></i> Kategori: <strong><?= sanitize($product['category_name'] ?? '-') ?></strong></small>
                    </div>
                    <div class="col-6">
                        <small class="text-muted"><i class="fas fa-weight me-1"></i> Satuan: <strong><?= sanitize($product['unit']) ?></strong></small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Related Products -->
    <?php if (!empty($relatedProducts)): ?>
        <div class="mt-5">
            <h4 class="fw-bold mb-4">Produk Terkait</h4>
            <div class="row g-4">
                <?php foreach ($relatedProducts as $rp): ?>
                    <div class="col-6 col-md-3">
                        <div class="product-card card h-100 border-0 shadow-sm">
                            <div class="product-img-wrap">
                                <a href="<?= SITE_URL ?>/product_detail.php?slug=<?= urlencode($rp['slug']) ?>">
                                    <img src="<?= getProductImageUrl($rp['image']) ?>"
                                         class="card-img-top product-img"
                                         alt="<?= sanitize($rp['name']) ?>">
                                </a>
                            </div>
                            <div class="card-body">
                                <h6 class="card-title product-name">
                                    <a href="<?= SITE_URL ?>/product_detail.php?slug=<?= urlencode($rp['slug']) ?>" class="text-dark text-decoration-none">
                                        <?= sanitize($rp['name']) ?>
                                    </a>
                                </h6>
                                <div class="product-price"><?= formatRupiah($rp['price']) ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
const qtyInput = document.getElementById('qtyInput');
const maxQty = <?= $product['stock'] ?>;

document.getElementById('qtyMinus')?.addEventListener('click', function() {
    let val = parseInt(qtyInput.value);
    if (val > 1) qtyInput.value = val - 1;
});

document.getElementById('qtyPlus')?.addEventListener('click', function() {
    let val = parseInt(qtyInput.value);
    if (val < maxQty) qtyInput.value = val + 1;
});

qtyInput?.addEventListener('change', function() {
    let val = parseInt(this.value);
    if (isNaN(val) || val < 1) this.value = 1;
    if (val > maxQty) this.value = maxQty;
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
