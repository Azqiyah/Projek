<?php
$pageTitle = 'Kelola Produk';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $id = sanitizeInt($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT image FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch();
        if ($product) {
            if ($product['image']) {
                $imgPath = UPLOAD_PATH . 'products/' . $product['image'];
                if (file_exists($imgPath)) unlink($imgPath);
            }
            $stmt = $pdo->prepare("UPDATE products SET is_active = 0 WHERE id = ?");
            $stmt->execute([$id]);
            setFlash('success', 'Produk berhasil dihapus.');
        }
    }
    header('Location: ' . ADMIN_URL . '/products.php');
    exit;
}

// Filter
$search = trim($_GET['search'] ?? '');
$categoryFilter = sanitizeInt($_GET['category'] ?? 0);

$where = ["p.is_active = 1"];
$params = [];
if ($search) { $where[] = "p.name LIKE ?"; $params[] = "%$search%"; }
if ($categoryFilter) { $where[] = "p.category_id = ?"; $params[] = $categoryFilter; }
$whereStr = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT p.*, c.name as category_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE $whereStr
    ORDER BY p.created_at DESC
");
$stmt->execute($params);
$products = $stmt->fetchAll();

$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Daftar Produk</h5>
        <small class="text-muted"><?= count($products) ?> produk ditemukan</small>
    </div>
    <a href="<?= ADMIN_URL ?>/products_add.php" class="btn btn-primary">
        <i class="fas fa-plus me-2"></i> Tambah Produk
    </a>
</div>

<!-- Filter -->
<div class="table-card mb-4">
    <div class="card-header">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Cari Produk</label>
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Nama produk..." value="<?= sanitize($search) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Kategori</label>
                <select name="category" class="form-select form-select-sm">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= $categoryFilter == $cat['id'] ? 'selected' : '' ?>>
                            <?= sanitize($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">
                    <i class="fas fa-search me-1"></i> Filter
                </button>
            </div>
            <?php if ($search || $categoryFilter): ?>
                <div class="col-md-2">
                    <a href="<?= ADMIN_URL ?>/products.php" class="btn btn-outline-secondary btn-sm w-100">
                        <i class="fas fa-times me-1"></i> Reset
                    </a>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Products Table -->
<div class="table-card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th width="50">#</th>
                    <th width="60">Foto</th>
                    <th>Nama Produk</th>
                    <th>Kategori</th>
                    <th>Harga</th>
                    <th>Stok</th>
                    <th>Satuan</th>
                    <th width="120">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-5">
                            <i class="fas fa-fish fa-2x mb-2 d-block"></i>
                            Tidak ada produk ditemukan
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $i => $product): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td>
                                <img src="<?= getProductImageUrl($product['image']) ?>"
                                     width="45" height="45" class="rounded"
                                     style="object-fit:cover;" alt="">
                            </td>
                            <td>
                                <div class="fw-semibold"><?= sanitize($product['name']) ?></div>
                                <small class="text-muted"><?= sanitize(substr($product['description'] ?? '', 0, 60)) ?>...</small>
                            </td>
                            <td><span class="badge bg-light text-dark"><?= sanitize($product['category_name'] ?? '-') ?></span></td>
                            <td class="fw-semibold text-primary"><?= formatRupiah($product['price']) ?></td>
                            <td>
                                <?php if ($product['stock'] <= 0): ?>
                                    <span class="badge bg-danger"><?= $product['stock'] ?></span>
                                <?php elseif ($product['stock'] <= 10): ?>
                                    <span class="badge bg-warning text-dark"><?= $product['stock'] ?></span>
                                <?php else: ?>
                                    <span class="badge bg-success"><?= $product['stock'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= sanitize($product['unit']) ?></td>
                            <td>
                                <div class="d-flex gap-1">
                                    <a href="<?= ADMIN_URL ?>/products_edit.php?id=<?= $product['id'] ?>"
                                       class="btn btn-sm btn-outline-primary" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" action="" class="d-inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $product['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger btn-delete" title="Hapus">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
