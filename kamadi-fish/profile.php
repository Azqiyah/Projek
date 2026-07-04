<?php
$pageTitle = 'Profil Saya';
require_once __DIR__ . '/includes/functions.php';
startSession();
requireLogin();

$pdo    = getDB();
$userId = $_SESSION['user_id'];
$errors = [];
$success = '';

// Load user
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND is_active = 1");
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!$user) { header('Location: ' . SITE_URL . '/logout.php'); exit; }

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        $action = $_POST['action'] ?? '';

        // ── Upload foto profil ──
        if ($action === 'upload_photo') {
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $file     = $_FILES['photo'];
                $allowed  = ['image/jpeg','image/png','image/webp','image/gif'];
                $maxSize  = 3 * 1024 * 1024;

                if (!in_array($file['type'], $allowed)) {
                    $errors[] = 'Format foto tidak didukung. Gunakan JPG, PNG, atau WebP.';
                } elseif ($file['size'] > $maxSize) {
                    $errors[] = 'Ukuran foto maksimal 3MB.';
                } else {
                    $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    // Prefix "cust_" agar tidak bentrok dengan foto admin
                    $filename = 'cust_' . $userId . '_' . time() . '.' . $ext;
                    $dir      = UPLOAD_PATH . 'avatars/';
                    if (!is_dir($dir)) mkdir($dir, 0755, true);

                    // Hapus foto lama (yang bukan milik admin)
                    if ($user['avatar'] && !str_starts_with($user['avatar'], 'admin_')
                        && file_exists($dir . $user['avatar'])) {
                        @unlink($dir . $user['avatar']);
                    }

                    if (move_uploaded_file($file['tmp_name'], $dir . $filename)) {
                        $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?")
                            ->execute([$filename, $userId]);
                        $_SESSION['user_avatar'] = $filename;
                        $user['avatar'] = $filename;
                        setFlash('success', 'Foto profil berhasil diperbarui!');
                        header('Location: ' . SITE_URL . '/profile.php');
                        exit;
                    } else {
                        $errors[] = 'Gagal mengupload foto. Coba lagi.';
                    }
                }
            } else {
                $errors[] = 'Pilih foto terlebih dahulu.';
            }
        }

        // ── Hapus foto profil ──
        if ($action === 'delete_photo') {
            $dir = UPLOAD_PATH . 'avatars/';
            if ($user['avatar'] && !str_starts_with($user['avatar'], 'admin_')
                && file_exists($dir . $user['avatar'])) {
                @unlink($dir . $user['avatar']);
            }
            $pdo->prepare("UPDATE users SET avatar = NULL WHERE id = ?")->execute([$userId]);
            $_SESSION['user_avatar'] = null;
            $user['avatar'] = null;
            setFlash('success', 'Foto profil dihapus.');
            header('Location: ' . SITE_URL . '/profile.php');
            exit;
        }

        // ── Update profil ──
        if ($action === 'update_profile') {
            $name    = trim($_POST['name'] ?? '');
            $phone   = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');

            if (empty($name)) $errors[] = 'Nama tidak boleh kosong.';
            if (mb_strlen($name) > 150) $errors[] = 'Nama terlalu panjang.';

            if (empty($errors)) {
                $pdo->prepare("UPDATE users SET name=?, phone=?, address=?, updated_at=NOW() WHERE id=?")
                    ->execute([$name, $phone, $address, $userId]);
                $_SESSION['user_name'] = $name;
                setFlash('success', 'Profil berhasil diperbarui!');
                header('Location: ' . SITE_URL . '/profile.php');
                exit;
            }
        }

        // ── Ganti password ──
        if ($action === 'change_password') {
            $oldPass  = $_POST['old_password'] ?? '';
            $newPass  = $_POST['new_password'] ?? '';
            $confPass = $_POST['confirm_password'] ?? '';

            if (!password_verify($oldPass, $user['password'])) {
                $errors[] = 'Password lama tidak sesuai.';
            } elseif (strlen($newPass) < 6) {
                $errors[] = 'Password baru minimal 6 karakter.';
            } elseif ($newPass !== $confPass) {
                $errors[] = 'Konfirmasi password tidak cocok.';
            } else {
                $hash = password_hash($newPass, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET password=?, updated_at=NOW() WHERE id=?")
                    ->execute([$hash, $userId]);
                setFlash('success', 'Password berhasil diubah!');
                header('Location: ' . SITE_URL . '/profile.php');
                exit;
            }
        }
    }
}

// Avatar URL — tampilkan semua foto customer (bukan foto admin)
function getAvatarUrl(?string $avatar): string {
    if ($avatar && !str_starts_with($avatar, 'admin_')
        && file_exists(UPLOAD_PATH . 'avatars/' . $avatar)) {
        return UPLOAD_URL . 'avatars/' . $avatar;
    }
    return '';
}

$avatarUrl = getAvatarUrl($user['avatar']);
$initial   = strtoupper(substr($user['name'], 0, 1));

// Stats
$totalOrders = (int)$pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?")->execute([$userId]) ? 0 : 0;
$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?"); $stmt->execute([$userId]);
$totalOrders = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ? AND order_status='delivered'"); $stmt->execute([$userId]);
$doneOrders = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM orders WHERE user_id = ? AND payment_status='verified'"); $stmt->execute([$userId]);
$totalSpent = (float)$stmt->fetchColumn();

require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="row mb-4">
        <div class="col">
            <h2 class="fw-bold"><i class="fas fa-user-circle me-2 text-primary"></i> Profil Saya</h2>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?= SITE_URL ?>/">Beranda</a></li>
                    <li class="breadcrumb-item active">Profil</li>
                </ol>
            </nav>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- ── Left: Avatar + Stats ── -->
        <div class="col-lg-4">

            <!-- Avatar Card -->
            <div class="profile-avatar-card mb-4">
                <div class="profile-avatar-bg"></div>
                <div class="profile-avatar-content">
                    <!-- Avatar -->
                    <div class="profile-avatar-wrap" id="avatarWrap">
                        <?php if ($avatarUrl): ?>
                            <img src="<?= $avatarUrl ?>?v=<?= time() ?>"
                                 class="profile-avatar-img" id="avatarImg"
                                 alt="Foto Profil">
                        <?php else: ?>
                            <div class="profile-avatar-initial" id="avatarInitial">
                                <?= $initial ?>
                            </div>
                        <?php endif; ?>
                        <!-- Camera overlay -->
                        <label for="photoInput" class="profile-avatar-overlay" title="Ganti foto">
                            <i class="fas fa-camera"></i>
                            <span>Ganti Foto</span>
                        </label>
                    </div>

                    <h5 class="profile-name"><?= sanitize($user['name']) ?></h5>
                    <div class="profile-email"><?= sanitize($user['email']) ?></div>
                    <div class="profile-badge">
                        <i class="fas fa-circle" style="font-size:0.5rem;color:#2ecc71;"></i>
                        Pelanggan Aktif
                    </div>

                    <!-- Upload form (hidden) -->
                    <form method="POST" enctype="multipart/form-data" id="photoForm">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="upload_photo">
                        <input type="file" id="photoInput" name="photo"
                               accept="image/jpeg,image/png,image/webp"
                               class="d-none">
                    </form>

                    <!-- Delete photo -->
                    <?php if ($user['avatar']): ?>
                    <form method="POST" class="mt-2">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="delete_photo">
                        <button type="submit" class="btn-remove-photo"
                                onclick="return confirm('Hapus foto profil?')">
                            <i class="fas fa-trash me-1"></i> Hapus Foto
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Stats Card -->
            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="profile-stat-row">
                        <div class="profile-stat-icon" style="background:#f0faf5;color:#2d6a4f;">
                            <i class="fas fa-shopping-bag"></i>
                        </div>
                        <div class="profile-stat-info">
                            <div class="profile-stat-val"><?= $totalOrders ?></div>
                            <div class="profile-stat-lbl">Total Pesanan</div>
                        </div>
                    </div>
                    <div class="profile-stat-divider"></div>
                    <div class="profile-stat-row">
                        <div class="profile-stat-icon" style="background:#f0fff4;color:#27ae60;">
                            <i class="fas fa-check-double"></i>
                        </div>
                        <div class="profile-stat-info">
                            <div class="profile-stat-val"><?= $doneOrders ?></div>
                            <div class="profile-stat-lbl">Pesanan Selesai</div>
                        </div>
                    </div>
                    <div class="profile-stat-divider"></div>
                    <div class="profile-stat-row">
                        <div class="profile-stat-icon" style="background:#eff6ff;color:#1e6091;">
                            <i class="fas fa-wallet"></i>
                        </div>
                        <div class="profile-stat-info">
                            <div class="profile-stat-val" style="font-size:0.9rem;"><?= formatRupiah($totalSpent) ?></div>
                            <div class="profile-stat-lbl">Total Belanja</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Right: Forms ── -->
        <div class="col-lg-8">

            <!-- Edit Profil -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-semibold">
                        <i class="fas fa-edit me-2 text-primary"></i> Edit Informasi Profil
                    </h6>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="update_profile">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                                    <input type="text" name="name" class="form-control"
                                           value="<?= sanitize($user['name']) ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Email</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                    <input type="email" class="form-control"
                                           value="<?= sanitize($user['email']) ?>" disabled>
                                </div>
                                <small class="text-muted">Email tidak dapat diubah</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Nomor HP</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                    <input type="tel" name="phone" class="form-control"
                                           value="<?= sanitize($user['phone'] ?? '') ?>"
                                           placeholder="08xxxxxxxxxx">
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Alamat</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-map-marker-alt"></i></span>
                                    <textarea name="address" class="form-control" rows="2"
                                              placeholder="Alamat lengkap..."><?= sanitize($user['address'] ?? '') ?></textarea>
                                </div>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary px-4">
                                    <i class="fas fa-save me-2"></i> Simpan Perubahan
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Ganti Password -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-semibold">
                        <i class="fas fa-lock me-2 text-warning"></i> Ganti Password
                    </h6>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="change_password">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-semibold">Password Lama <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                    <input type="password" name="old_password" class="form-control"
                                           placeholder="Masukkan password lama" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Password Baru <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-key"></i></span>
                                    <input type="password" name="new_password" class="form-control"
                                           placeholder="Min. 6 karakter" required minlength="6">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Konfirmasi Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-key"></i></span>
                                    <input type="password" name="confirm_password" class="form-control"
                                           placeholder="Ulangi password baru" required>
                                </div>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-warning px-4">
                                    <i class="fas fa-shield-alt me-2"></i> Ubah Password
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* ── Profile Avatar Card ── */
.profile-avatar-card {
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    position: relative;
    background: #fff;
}
.profile-avatar-bg {
    height: 90px;
    background: linear-gradient(135deg, #1b4332, #2d6a4f, #1e6091);
    position: relative;
}
.profile-avatar-bg::after {
    content: '';
    position: absolute; inset: 0;
    background: url("data:image/svg+xml,%3Csvg width='40' height='40' viewBox='0 0 40 40' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Ccircle cx='20' cy='20' r='10'/%3E%3C/g%3E%3C/svg%3E");
}
.profile-avatar-content {
    padding: 0 1.5rem 1.5rem;
    display: flex; flex-direction: column; align-items: center;
    text-align: center;
}
.profile-avatar-wrap {
    width: 96px; height: 96px;
    border-radius: 50%;
    margin-top: -48px;
    position: relative;
    cursor: pointer;
    flex-shrink: 0;
}
.profile-avatar-img {
    width: 96px; height: 96px; border-radius: 50%;
    object-fit: cover;
    border: 4px solid #fff;
    box-shadow: 0 4px 16px rgba(0,0,0,0.15);
    display: block;
}
.profile-avatar-initial {
    width: 96px; height: 96px; border-radius: 50%;
    background: linear-gradient(135deg, #2d6a4f, #1e6091);
    display: flex; align-items: center; justify-content: center;
    font-size: 2.2rem; font-weight: 900; color: #fff;
    border: 4px solid #fff;
    box-shadow: 0 4px 16px rgba(45,106,79,0.3);
}
.profile-avatar-overlay {
    position: absolute; inset: 0; border-radius: 50%;
    background: rgba(0,0,0,0.5);
    display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    color: #fff; font-size: 0.7rem; font-weight: 600;
    opacity: 0; transition: opacity 0.22s;
    cursor: pointer; gap: 3px;
}
.profile-avatar-overlay i { font-size: 1.1rem; }
.profile-avatar-wrap:hover .profile-avatar-overlay { opacity: 1; }

.profile-name {
    font-size: 1.1rem; font-weight: 800; color: #1a1a2e;
    margin: 0.85rem 0 0.2rem;
}
.profile-email { font-size: 0.8rem; color: #888; margin-bottom: 0.5rem; }
.profile-badge {
    display: inline-flex; align-items: center; gap: 0.35rem;
    background: #f0faf5; color: #2d6a4f;
    font-size: 0.72rem; font-weight: 600;
    padding: 0.25rem 0.75rem; border-radius: 20px;
    border: 1px solid #d8f3dc;
}
.btn-remove-photo {
    background: none; border: none;
    color: #e74c3c; font-size: 0.75rem; font-weight: 600;
    cursor: pointer; padding: 0.2rem 0.5rem;
    transition: color 0.2s;
}
.btn-remove-photo:hover { color: #c0392b; }

/* ── Stats ── */
.profile-stat-row {
    display: flex; align-items: center; gap: 0.85rem;
    padding: 0.9rem 1.1rem;
}
.profile-stat-icon {
    width: 42px; height: 42px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem; flex-shrink: 0;
}
.profile-stat-info { flex: 1; }
.profile-stat-val { font-size: 1.1rem; font-weight: 800; color: #1a1a2e; line-height: 1; }
.profile-stat-lbl { font-size: 0.72rem; color: #888; margin-top: 2px; }
.profile-stat-divider { height: 1px; background: #f4f5f7; margin: 0 1.1rem; }
</style>

<script>
// Auto-submit saat file dipilih
document.getElementById('photoInput').addEventListener('change', function() {
    if (this.files && this.files[0]) {
        // Preview sebelum upload
        const reader = new FileReader();
        reader.onload = function(e) {
            const wrap = document.getElementById('avatarWrap');
            let img = document.getElementById('avatarImg');
            const init = document.getElementById('avatarInitial');
            if (!img) {
                img = document.createElement('img');
                img.id = 'avatarImg';
                img.className = 'profile-avatar-img';
                img.alt = 'Foto Profil';
                if (init) init.replaceWith(img);
                else wrap.insertBefore(img, wrap.querySelector('.profile-avatar-overlay'));
            }
            img.src = e.target.result;
        };
        reader.readAsDataURL(this.files[0]);
        // Submit form
        document.getElementById('photoForm').submit();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
