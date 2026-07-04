<?php
$pageTitle = 'Tambah Produk';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();

$errors = [];
$formData = ['name' => '', 'category_id' => '', 'description' => '', 'price' => '', 'stock' => '', 'unit' => 'kg', 'weight' => ''];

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
        ];

        if (empty($formData['name'])) $errors[] = 'Nama produk wajib diisi.';
        if ($formData['price'] <= 0) $errors[] = 'Harga harus lebih dari 0.';
        if ($formData['stock'] < 0) $errors[] = 'Stok tidak boleh negatif.';

        if (empty($errors)) {
            $slug = createSlug($formData['name']);
            // Ensure unique slug
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = ?");
            $stmt->execute([$slug]);
            if ($stmt->fetchColumn() > 0) {
                $slug .= '-' . time();
            }

            $image = null;
            if (!empty($_FILES['image']['name'])) {
                $image = uploadImage($_FILES['image'], 'products');
                if (!$image) $errors[] = 'Gagal upload gambar. Format JPG/PNG, maks 5MB.';
            }

            if (empty($errors)) {
                $stmt = $pdo->prepare("
                    INSERT INTO products (category_id, name, slug, description, price, stock, unit, weight, image)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $formData['category_id'] ?: null,
                    $formData['name'], $slug,
                    $formData['description'],
                    $formData['price'], $formData['stock'],
                    $formData['unit'], $formData['weight'],
                    $image
                ]);
                $productId = $pdo->lastInsertId();

                // Log stok awal
                if ($formData['stock'] > 0) {
                    $stmt = $pdo->prepare("INSERT INTO stock_logs (product_id, type, quantity, note, created_by) VALUES (?, 'in', ?, 'Stok awal produk baru', ?)");
                    $stmt->execute([$productId, $formData['stock'], $_SESSION['user_id']]);
                }

                setFlash('success', 'Produk berhasil ditambahkan!');
                header('Location: ' . ADMIN_URL . '/products.php');
                exit;
            }
        }
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Tambah Produk Baru</h5>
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
                        <label class="form-label fw-semibold">Stok Awal <span class="text-danger">*</span></label>
                        <input type="number" name="stock" class="form-control"
                               value="<?= $formData['stock'] ?>" min="0" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Berat (kg)</label>
                        <input type="number" name="weight" class="form-control"
                               value="<?= $formData['weight'] ?>" min="0" step="0.1">
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Deskripsi Produk</label>
                        <textarea name="description" class="form-control" rows="4"
                                  placeholder="Deskripsi lengkap produk..."><?= sanitize($formData['description']) ?></textarea>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Foto Produk</label>
                        <input type="file" name="image" id="productImage" class="form-control" accept="image/*">
                        <div class="form-text">Format: JPG, PNG. Ukuran maks: 5MB</div>
                        <div id="imagePreview" class="mt-2 d-none">
                            <img id="previewImg" src="" class="img-thumbnail" style="max-height:200px;" alt="Preview">
                        </div>
                    </div>
                </div>

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="fas fa-save me-2"></i> Simpan Produk
                    </button>
                    <a href="<?= ADMIN_URL ?>/products.php" class="btn btn-outline-secondary px-4">Batal</a>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="table-card p-4">
            <h6 class="fw-semibold mb-3"><i class="fas fa-info-circle text-primary me-2"></i> Panduan</h6>
            <ul class="list-unstyled small text-muted">
                <li class="mb-2"><i class="fas fa-check text-success me-2"></i> Nama produk harus unik dan deskriptif</li>
                <li class="mb-2"><i class="fas fa-check text-success me-2"></i> Harga dalam Rupiah tanpa titik/koma</li>
                <li class="mb-2"><i class="fas fa-check text-success me-2"></i> Stok awal akan dicatat di log stok</li>
                <li class="mb-2"><i class="fas fa-check text-success me-2"></i> Foto produk opsional, maks 5MB</li>
                <li><i class="fas fa-check text-success me-2"></i> Deskripsi membantu pelanggan memilih produk</li>
            </ul>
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
