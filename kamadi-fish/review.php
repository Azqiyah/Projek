<?php
$pageTitle = 'Beri Ulasan';
require_once __DIR__ . '/includes/functions.php';
startSession();
requireLogin();

$pdo    = getDB();
$userId = $_SESSION['user_id'];

$orderNumber = trim($_GET['order'] ?? '');
if (empty($orderNumber)) { header('Location: '.SITE_URL.'/order_status.php'); exit; }

// Ambil order — hanya boleh review jika sudah delivered
$stmt = $pdo->prepare("
    SELECT o.* FROM orders o
    WHERE o.order_number=? AND o.user_id=? AND o.order_status='delivered'
");
$stmt->execute([$orderNumber, $userId]);
$order = $stmt->fetch();

if (!$order) {
    setFlash('danger', 'Ulasan hanya bisa diberikan untuk pesanan yang sudah selesai.');
    header('Location: '.SITE_URL.'/order_status.php'); exit;
}

// Ambil item pesanan
$stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id=?");
$stmt->execute([$order['id']]);
$items = $stmt->fetchAll();

// Cek item yang sudah direview
$stmt = $pdo->prepare("SELECT product_id FROM reviews WHERE order_id=? AND user_id=?");
$stmt->execute([$order['id'], $userId]);
$reviewed = $stmt->fetchAll(PDO::FETCH_COLUMN);

$allReviewed = count($reviewed) >= count($items);

// Handle submit
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        $ratings  = $_POST['rating']  ?? [];
        $comments = $_POST['comment'] ?? [];
        $prodIds  = $_POST['product_id'] ?? [];
        $saved = 0;

        foreach ($prodIds as $idx => $productId) {
            $productId = (int)$productId;
            $rating    = max(1, min(5, (int)($ratings[$idx] ?? 5)));
            $comment   = trim($comments[$idx] ?? '');

            if (in_array($productId, $reviewed)) continue; // sudah review

            // Pastikan produk ini memang ada di order
            $check = false;
            foreach ($items as $item) {
                if ((int)$item['product_id'] === $productId) { $check = true; break; }
            }
            if (!$check) continue;

            try {
                $pdo->prepare("
                    INSERT INTO reviews (order_id,user_id,product_id,rating,comment)
                    VALUES (?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE rating=VALUES(rating),comment=VALUES(comment)
                ")->execute([$order['id'], $userId, $productId, $rating, $comment]);
                $saved++;
            } catch (Exception $e) {}
        }

        if ($saved > 0) {
            setFlash('success', '⭐ Terima kasih! Ulasan kamu sudah tersimpan.');
            header('Location: '.SITE_URL.'/order_status.php?order='.urlencode($orderNumber));
            exit;
        } else {
            $errors[] = 'Tidak ada ulasan baru yang disimpan.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
.review-card { background:#fff; border-radius:20px; box-shadow:0 4px 20px rgba(0,0,0,.08); border:1.5px solid #f0f0f0; overflow:hidden; margin-bottom:1.25rem; }
.review-card-header { background:linear-gradient(135deg,#f8fffe,#fff); padding:1rem 1.4rem; border-bottom:1px solid #f0f0f0; display:flex; align-items:center; gap:.85rem; }
.review-card-body { padding:1.2rem 1.4rem; }
.star-group { display:flex; gap:.3rem; flex-direction:row-reverse; justify-content:flex-end; }
.star-group input[type=radio] { display:none; }
.star-group label {
    font-size:2rem; color:#d1d5db; cursor:pointer;
    transition:color .15s, transform .1s;
}
.star-group input:checked      ~ label { color:#f59e0b; }
.star-group label:hover,
.star-group label:hover ~ label { color:#fbbf24; transform:scale(1.1); }
.review-already { background:#f0fdfd; border:1.5px solid #b2ebeb; border-radius:12px; padding:.85rem 1rem; display:flex; align-items:center; gap:.75rem; }
.stars-display { color:#f59e0b; font-size:1.1rem; letter-spacing:1px; }
</style>

<div class="container py-5" style="max-width:780px;">
    <div class="mb-4">
        <a href="<?= SITE_URL ?>/order_status.php?order=<?= urlencode($orderNumber) ?>" class="btn btn-sm btn-outline-secondary" style="border-radius:10px;">
            <i class="fas fa-arrow-left me-2"></i> Kembali
        </a>
    </div>

    <!-- Header -->
    <div class="text-center mb-4">
        <div style="width:72px;height:72px;background:linear-gradient(135deg,#fef3c7,#fde68a);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:2rem;margin:0 auto .75rem;">⭐</div>
        <h3 class="fw-bold" style="color:#1a1a2e;">Beri Ulasan</h3>
        <p class="text-muted">Pesanan <strong><?= sanitize($orderNumber) ?></strong> · Bagikan pengalamanmu!</p>
    </div>

    <?php if (!empty($errors)): ?>
    <div class="alert alert-danger mb-3" style="border-radius:12px;">
        <?php foreach ($errors as $e): ?><div><?= sanitize($e) ?></div><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($allReviewed): ?>
    <div class="text-center py-4" style="background:#f0fdf4;border-radius:18px;border:1.5px solid #10b981;">
        <div style="font-size:3rem;">✅</div>
        <h5 class="fw-bold mt-2" style="color:#065f46;">Semua produk sudah diulas!</h5>
        <p class="text-muted small">Terima kasih atas ulasan kamu.</p>
        <a href="<?= SITE_URL ?>/order_status.php" class="btn btn-sm btn-success mt-1" style="border-radius:10px;">Lihat Pesanan</a>
    </div>
    <?php else: ?>

    <form method="POST" action="" id="reviewForm">
        <?= csrfField() ?>
        <?php foreach ($items as $idx => $item):
            $alreadyReviewed = in_array($item['product_id'], $reviewed);
            $existing = null;
            if ($alreadyReviewed) {
                $s = $pdo->prepare("SELECT * FROM reviews WHERE order_id=? AND user_id=? AND product_id=?");
                $s->execute([$order['id'], $userId, $item['product_id']]);
                $existing = $s->fetch();
            }
        ?>
        <div class="review-card">
            <div class="review-card-header">
                <div style="width:46px;height:46px;border-radius:12px;background:#f0fdfd;display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0;">🐟</div>
                <div>
                    <div class="fw-semibold" style="color:#1a1a2e;"><?= sanitize($item['product_name']) ?></div>
                    <small class="text-muted"><?= $item['quantity'] ?> × <?= formatRupiah($item['product_price']) ?></small>
                </div>
                <?php if ($alreadyReviewed): ?>
                <span class="ms-auto badge" style="background:#d1fae5;color:#065f46;font-size:.72rem;">Sudah Diulas</span>
                <?php endif; ?>
            </div>
            <div class="review-card-body">
                <?php if ($alreadyReviewed && $existing): ?>
                    <div class="review-already">
                        <div>
                            <div class="stars-display"><?= str_repeat('★', $existing['rating']) . str_repeat('☆', 5 - $existing['rating']) ?></div>
                            <div class="mt-1 text-muted small"><?= sanitize($existing['comment'] ?: 'Tidak ada komentar') ?></div>
                        </div>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="product_id[]" value="<?= $item['product_id'] ?>">

                    <!-- Bintang -->
                    <label class="form-label small fw-semibold mb-2">Rating <span class="text-danger">*</span></label>
                    <div class="star-group mb-3" id="stars-<?= $idx ?>">
                        <?php for ($s=5;$s>=1;$s--): ?>
                        <input type="radio" name="rating[]" id="r<?= $idx ?>s<?= $s ?>" value="<?= $s ?>" <?= $s===5?'checked':'' ?>>
                        <label for="r<?= $idx ?>s<?= $s ?>" title="<?= $s ?> bintang">★</label>
                        <?php endfor; ?>
                    </div>
                    <div id="ratingLabel-<?= $idx ?>" class="small text-muted mb-3" style="font-style:italic;">Sangat Puas</div>

                    <!-- Komentar -->
                    <label class="form-label small fw-semibold mb-1">Komentar <span class="text-muted">(opsional)</span></label>
                    <textarea name="comment[]" class="form-control" rows="3"
                              placeholder="Bagaimana kualitas produk ini? Ceritakan pengalamanmu..."
                              style="border-radius:12px;border-color:#e0e0e0;resize:none;"></textarea>
                    <div class="form-text text-muted">Ulasan kamu membantu pelanggan lain memilih produk yang tepat</div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <?php
        $unreviewed = array_filter($items, fn($i) => !in_array($i['product_id'], $reviewed));
        if (!empty($unreviewed)):
        ?>
        <div class="text-center mt-2">
            <button type="submit" class="btn btn-lg fw-bold px-5"
                    style="background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;border:none;border-radius:14px;box-shadow:0 4px 16px rgba(245,158,11,.4);">
                <i class="fas fa-paper-plane me-2"></i> Kirim Ulasan
            </button>
        </div>
        <?php endif; ?>
    </form>

    <?php endif; ?>
</div>

<script>
const ratingLabels = ['','Sangat Buruk','Buruk','Cukup','Bagus','Sangat Puas'];
document.querySelectorAll('.star-group').forEach(function(group, idx) {
    group.querySelectorAll('input[type=radio]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            const lbl = document.getElementById('ratingLabel-'+idx);
            if (lbl) lbl.textContent = ratingLabels[this.value] || '';
        });
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
