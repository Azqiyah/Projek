<?php
$pageTitle = 'Edit Produk';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();
$id = sanitizeInt($_GET['id'] ?? 0);

$product = getProductById($id);
if (!$product) {
    setFlash('danger', 'Produk tidak ditemukan.');
    header('Location: ' . ADMIN_URL . '/products.php');
    exit;
}

$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$errors = [];
$formData = $product;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        $formData = [
            'name'        => trim($_POST['name'] ?? ''),
            'category_id' => sanitizeInt($_POST['category_id'] ?? 0),
            'description' => trim($_POST['description'] ?? ''),
            'price'       => sanitizeFloat($_POST['price'] ?? 0),
            'stock'       => sanitizeInt($_POST['stock'] ?? 0),
            'unit'        => trim($_POST['unit'] ?? 'kg'),
            'weight'      => sanitizeFloat($_POST['weight'] ?? 0),
            'is_active'   => sanitizeInt($_POST['is_active'] ?? 1),
        ];

        if (empty($formData['name'])) $errors[] = 'Nama produk wajib diisi.';
        if ($formData['price'] <= 0) $errors[] = 'Harga harus lebih dari 0.';

        if (empty($errors)) {
            $slug = createSlug($formData['name']);
            // Ensure unique slug (exclude current)
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = ? AND id != ?");
            $stmt->execute([$slug, $id]);
            if ($stmt->fetchColumn() > 0) {
                $slug .= '-' . $id;
            }

            $image = $product['image'];
            if (!empty($_FILES['image']['name'])) {
                $newImage = uploadImage($_FILES['image'], 'products');
                if (!$newImage) {
                    $errors[] = 'Gagal upload gambar.';
                } else {
                    // Hapus gambar lama
                    if ($image) {
                        $oldPath = UPLOAD_PATH . 'products/' . $image;
                        if (file_exists($oldPath)) unlink($oldPath);
                    }
                    $image = $newImage;
                }
            }

            if (empty($errors)) {
                // Log stok jika berubah
                $oldStock = $product['stock'];
                $newStock = $formData['stock'];
                if ($oldStock !== $newStock) {
                    $diff = $newStock - $oldStock;
                    $type = $diff > 0 ? 'in' : 'out';
                    $stmt = $pdo->prepare("INSERT INTO stock_logs (product_id, type, quantity, note, created_by) VALUES (?, ?, ?, 'Penyesuaian stok manual', ?)");
                    $stmt->execute([$id, $type, abs($diff), $_SESSION['user_id']]);
                }

                $stmt = $pdo->prepare("
                    UPDATE products SET
                        category_id = ?, name = ?, slug = ?, description = ?,
                        price = ?, stock = ?, unit = ?, weight = ?, image = ?,
                        is_active = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([
                    $formData['category_id'] ?: null,
                    $formData['name'], $slug, $formData['description'],
                    $formData['price'], $formData['stock'],
                    $formData['unit'], $formData['weight'],
                    $image, $formData['is_active'], $id
                ]);

                setFlash('success', 'Produk berhasil diperbarui!');
                header('Location: ' . ADMIN_URL . '/products.php');
                exit;
            }
        }
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Edit Produk</h5>
        <small class="text-muted"><?= sanitize($product['name']) ?></small>
    </div>
    <a href="<?= ADMIN_URL ?>/products.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-2"></i> Kembali
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?><li><?= sanitize($err) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="table-card p-4">
            <form method="POST" action="" enctype="multipart/form-data">
                <?= csrfField() ?>

                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-semibold">Nama Produk <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control"
                               value="<?= sanitize($formData['name']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Kategori</label>
                        <select name="category_id" class="form-select">
                            <option value="">-- Pilih Kategori --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>" <?= $formData['category_id'] == $cat['id'] ? 'selected' : '' ?>>
                                    <?= sanitize($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Satuan</label>
                        <select name="unit" class="form-select">
                            <option value="kg" <?= $formData['unit'] === 'kg' ? 'selected' : '' ?>>Kilogram (kg)</option>
                            <option value="pack" <?= $formData['unit'] === 'pack' ? 'selected' : '' ?>>Pack</option>
                            <option value="ekor" <?= $formData['unit'] === 'ekor' ? 'selected' : '' ?>>Ekor</option>
                            <option value="gram" <?= $formData['unit'] === 'gram' ? 'selected' : '' ?>>Gram</option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Harga (Rp) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" name="price" class="form-control"
                                   value="<?= $formData['price'] ?>" min="0" step="500" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Stok</label>
                        <input type="number" name="stock" class="form-control"
                               value="<?= $formData['stock'] ?>" min="0">
                        <div class="form-text">Perubahan stok akan dicatat otomatis</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Berat (kg)</label>
                        <input type="number" name="weight" class="form-control"
                               value="<?= $formData['weight'] ?>" min="0" step="0.1">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Status</label>
                        <select name="is_active" class="form-select">
                            <option value="1" <?= $formData['is_active'] ? 'selected' : '' ?>>Aktif</option>
                            <option value="0" <?= !$formData['is_active'] ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Deskripsi Produk</label>
                        <textarea name="description" class="form-control" rows="4"><?= sanitize($formData['description'] ?? '') ?></textarea>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Foto Produk</label>
                        <?php if ($product['image']): ?>
                            <div class="mb-2">
                                <img src="<?= getProductImageUrl($product['image']) ?>"
                                     class="img-thumbnail" style="max-height:120px;" alt="Foto saat ini">
                                <small class="text-muted d-block mt-1">Foto saat ini</small>
                            </div>
                        <?php endif; ?>
                        <input type="file" name="image" id="productImage" class="form-control" accept="image/*">
                        <div class="form-text">Kosongkan jika tidak ingin mengubah foto. Format: JPG, PNG. Maks: 5MB</div>
                        <div id="imagePreview" class="mt-2 d-none">
                            <img id="previewImg" src="" class="img-thumbnail" style="max-height:150px;" alt="Preview">
                        </div>
                    </div>
                </div>

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="fas fa-save me-2"></i> Simpan Perubahan
                    </button>
                    <a href="<?= ADMIN_URL ?>/products.php" class="btn btn-outline-secondary px-4">Batal</a>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="table-card p-4">
            <h6 class="fw-semibold mb-3">Info Produk</h6>
            <div class="small text-muted">
                <div class="mb-2"><strong>ID:</strong> #<?= $product['id'] ?></div>
                <div class="mb-2"><strong>Slug:</strong> <?= sanitize($product['slug']) ?></div>
                <div class="mb-2"><strong>Dibuat:</strong> <?= formatDateTime($product['created_at']) ?></div>
                <div><strong>Diperbarui:</strong> <?= formatDateTime($product['updated_at']) ?></div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('productImage').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(ev) {
            document.getElementById('previewImg').src = ev.target.result;
            document.getElementById('imagePreview').classList.remove('d-none');
        };
        reader.readAsDataURL(file);
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
