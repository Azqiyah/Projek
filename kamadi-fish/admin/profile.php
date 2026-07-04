<?php
$pageTitle = 'Profil Admin';
require_once __DIR__ . '/../includes/functions.php';
startSession();
requireAdmin();

$pdo    = getDB();
$userId = $_SESSION['user_id'];
$errors = [];

// Load admin user
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'admin'");
$stmt->execute([$userId]);
$admin = $stmt->fetch();
if (!$admin) { header('Location: ' . ADMIN_URL . '/logout.php'); exit; }

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        $action = $_POST['action'] ?? '';

        // Upload foto
        if ($action === 'upload_photo') {
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $file    = $_FILES['photo'];
                $allowed = ['image/jpeg','image/png','image/webp'];
                $maxSize = 3 * 1024 * 1024;

                if (!in_array($file['type'], $allowed)) {
                    $errors[] = 'Format tidak didukung. Gunakan JPG, PNG, atau WebP.';
                } elseif ($file['size'] > $maxSize) {
                    $errors[] = 'Ukuran foto maksimal 3MB.';
                } else {
                    $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    // Prefix "admin_" agar tidak bentrok dengan foto customer
                    $filename = 'admin_' . $userId . '_' . time() . '.' . $ext;
                    $dir      = UPLOAD_PATH . 'avatars/';
                    if (!is_dir($dir)) mkdir($dir, 0755, true);

                    // Hapus foto lama (hanya yang prefix admin_)
                    if ($admin['avatar'] && str_starts_with($admin['avatar'], 'admin_')
                        && file_exists($dir . $admin['avatar'])) {
                        @unlink($dir . $admin['avatar']);
                    }

                    if (move_uploaded_file($file['tmp_name'], $dir . $filename)) {
                        $pdo->prepare("UPDATE users SET avatar=? WHERE id=?")->execute([$filename, $userId]);
                        $_SESSION['user_avatar'] = $filename;
                        setFlash('success', 'Foto profil berhasil diperbarui!');
                        header('Location: ' . ADMIN_URL . '/profile.php'); exit;
                    } else {
                        $errors[] = 'Gagal mengupload foto.';
                    }
                }
            } else {
                $errors[] = 'Pilih foto terlebih dahulu.';
            }
        }

        // Hapus foto
        if ($action === 'delete_photo') {
            $dir = UPLOAD_PATH . 'avatars/';
            if ($admin['avatar'] && str_starts_with($admin['avatar'], 'admin_')
                && file_exists($dir . $admin['avatar'])) {
                @unlink($dir . $admin['avatar']);
            }
            $pdo->prepare("UPDATE users SET avatar=NULL WHERE id=?")->execute([$userId]);
            $_SESSION['user_avatar'] = null;
            setFlash('success', 'Foto profil dihapus.');
            header('Location: ' . ADMIN_URL . '/profile.php'); exit;
        }

        // Update profil
        if ($action === 'update_profile') {
            $name  = trim($_POST['name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            if (empty($name)) { $errors[] = 'Nama tidak boleh kosong.'; }
            else {
                $pdo->prepare("UPDATE users SET name=?, phone=?, updated_at=NOW() WHERE id=?")
                    ->execute([$name, $phone, $userId]);
                $_SESSION['user_name'] = $name;
                setFlash('success', 'Profil berhasil diperbarui!');
                header('Location: ' . ADMIN_URL . '/profile.php'); exit;
            }
        }

        // Ganti password
        if ($action === 'change_password') {
            $old  = $_POST['old_password'] ?? '';
            $new  = $_POST['new_password'] ?? '';
            $conf = $_POST['confirm_password'] ?? '';
            if (!password_verify($old, $admin['password'])) {
                $errors[] = 'Password lama tidak sesuai.';
            } elseif (strlen($new) < 6) {
                $errors[] = 'Password baru minimal 6 karakter.';
            } elseif ($new !== $conf) {
                $errors[] = 'Konfirmasi password tidak cocok.';
            } else {
                $pdo->prepare("UPDATE users SET password=?, updated_at=NOW() WHERE id=?")
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
                setFlash('success', 'Password berhasil diubah!');
                header('Location: ' . ADMIN_URL . '/profile.php'); exit;
            }
        }
    }
}

// Hanya tampilkan avatar jika prefix "admin_" (milik admin)
$avatarUrl = ($admin['avatar'] && str_starts_with($admin['avatar'], 'admin_')
              && file_exists(UPLOAD_PATH . 'avatars/' . $admin['avatar']))
             ? UPLOAD_URL . 'avatars/' . $admin['avatar'] : '';
$initial   = strtoupper(substr($admin['name'], 0, 1));

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="row g-4">

    <!-- ── Left: Avatar Card ── -->
    <div class="col-lg-4">
        <div class="admin-profile-card mb-4">
            <div class="admin-profile-bg"></div>
            <div class="admin-profile-body">
                <!-- Avatar -->
                <div class="admin-profile-avatar-wrap" id="avatarWrap">
                    <?php if ($avatarUrl): ?>
                        <img src="<?= $avatarUrl ?>?v=<?= time() ?>"
                             class="admin-profile-avatar-img" id="avatarImg" alt="Foto Admin">
                    <?php else: ?>
                        <div class="admin-profile-avatar-initial" id="avatarInitial">
                            <?= $initial ?>
                        </div>
                    <?php endif; ?>
                    <label for="photoInput" class="admin-profile-avatar-overlay">
                        <i class="fas fa-camera"></i>
                        <span>Ganti Foto</span>
                    </label>
                </div>

                <h5 class="admin-profile-name"><?= sanitize($admin['name']) ?></h5>
                <div class="admin-profile-email"><?= sanitize($admin['email']) ?></div>
                <div class="admin-profile-badge">
                    <i class="fas fa-shield-alt me-1" style="color:#2d6a4f;font-size:0.65rem;"></i>
                    Super Administrator
                </div>

                <!-- Upload form -->
                <form method="POST" enctype="multipart/form-data" id="photoForm">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="upload_photo">
                    <input type="file" id="photoInput" name="photo"
                           accept="image/jpeg,image/png,image/webp" class="d-none">
                </form>

                <?php if ($admin['avatar']): ?>
                <form method="POST" class="mt-2">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="delete_photo">
                    <button type="submit" class="admin-profile-remove-btn"
                            onclick="return confirm('Hapus foto profil?')">
                        <i class="fas fa-trash me-1"></i> Hapus Foto
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Info card -->
        <div class="dash-card">
            <div class="dash-card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div style="width:38px;height:38px;border-radius:10px;background:#f0faf5;display:flex;align-items:center;justify-content:center;color:#2d6a4f;">
                        <i class="fas fa-info-circle"></i>
                    </div>
                    <div>
                        <div class="fw-semibold" style="font-size:0.875rem;">Info Akun</div>
                        <div style="font-size:0.72rem;color:#aaa;">Detail akun admin</div>
                    </div>
                </div>
                <div class="d-flex flex-column gap-2">
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span style="font-size:0.78rem;color:#888;">Role</span>
                        <span class="badge" style="background:#f0faf5;color:#2d6a4f;font-size:0.72rem;font-weight:700;">Administrator</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span style="font-size:0.78rem;color:#888;">Status</span>
                        <span class="badge bg-success" style="font-size:0.72rem;">Aktif</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2">
                        <span style="font-size:0.78rem;color:#888;">Bergabung</span>
                        <span style="font-size:0.78rem;font-weight:600;"><?= date('d M Y', strtotime($admin['created_at'])) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Right: Forms ── -->
    <div class="col-lg-8">

        <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-4">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Edit Profil -->
        <div class="dash-card mb-4">
            <div class="dash-card-header">
                <div class="dash-card-title">
                    <i class="fas fa-edit"></i> Edit Profil
                </div>
            </div>
            <div class="dash-card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="update_profile">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Nama Lengkap <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-user"></i></span>
                                <input type="text" name="name" class="form-control"
                                       value="<?= sanitize($admin['name']) ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Email</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                <input type="email" class="form-control"
                                       value="<?= sanitize($admin['email']) ?>" disabled>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Nomor HP</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                <input type="tel" name="phone" class="form-control"
                                       value="<?= sanitize($admin['phone'] ?? '') ?>"
                                       placeholder="08xxxxxxxxxx">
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
        <div class="dash-card">
            <div class="dash-card-header">
                <div class="dash-card-title">
                    <i class="fas fa-lock"></i> Ganti Password
                </div>
            </div>
            <div class="dash-card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold small">Password Lama <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                <input type="password" name="old_password" class="form-control"
                                       placeholder="Masukkan password lama" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Password Baru <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-key"></i></span>
                                <input type="password" name="new_password" class="form-control"
                                       placeholder="Min. 6 karakter" required minlength="6">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Konfirmasi Password <span class="text-danger">*</span></label>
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

<style>
.admin-profile-card {
    border-radius: 20px; overflow: hidden;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08); background: #fff;
}
.admin-profile-bg {
    height: 90px;
    background: linear-gradient(135deg, #0a1f14, #1b4332, #1e6091);
    position: relative;
}
.admin-profile-bg::after {
    content: '';
    position: absolute; inset: 0;
    background: url("data:image/svg+xml,%3Csvg width='40' height='40' viewBox='0 0 40 40' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Ccircle cx='20' cy='20' r='10'/%3E%3C/g%3E%3C/svg%3E");
}
.admin-profile-body {
    padding: 0 1.5rem 1.5rem;
    display: flex; flex-direction: column; align-items: center; text-align: center;
}
.admin-profile-avatar-wrap {
    width: 96px; height: 96px; border-radius: 50%;
    margin-top: -48px; position: relative; cursor: pointer; flex-shrink: 0;
}
.admin-profile-avatar-img {
    width: 96px; height: 96px; border-radius: 50%;
    object-fit: cover; border: 4px solid #fff;
    box-shadow: 0 4px 16px rgba(0,0,0,0.15); display: block;
}
.admin-profile-avatar-initial {
    width: 96px; height: 96px; border-radius: 50%;
    background: linear-gradient(135deg, #2d6a4f, #1e6091);
    display: flex; align-items: center; justify-content: center;
    font-size: 2.2rem; font-weight: 900; color: #fff;
    border: 4px solid #fff;
    box-shadow: 0 4px 16px rgba(45,106,79,0.3);
}
.admin-profile-avatar-overlay {
    position: absolute; inset: 0; border-radius: 50%;
    background: rgba(0,0,0,0.52);
    display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    color: #fff; font-size: 0.7rem; font-weight: 600;
    opacity: 0; transition: opacity 0.22s; cursor: pointer; gap: 3px;
}
.admin-profile-avatar-overlay i { font-size: 1.1rem; }
.admin-profile-avatar-wrap:hover .admin-profile-avatar-overlay { opacity: 1; }
.admin-profile-name { font-size: 1.1rem; font-weight: 800; color: #1a1a2e; margin: 0.85rem 0 0.2rem; }
.admin-profile-email { font-size: 0.8rem; color: #888; margin-bottom: 0.5rem; }
.admin-profile-badge {
    display: inline-flex; align-items: center; gap: 0.3rem;
    background: linear-gradient(135deg, #f0faf5, #e8f4fd);
    color: #2d6a4f; font-size: 0.72rem; font-weight: 700;
    padding: 0.28rem 0.85rem; border-radius: 20px;
    border: 1px solid #d8f3dc;
}
.admin-profile-remove-btn {
    background: none; border: none; color: #e74c3c;
    font-size: 0.75rem; font-weight: 600; cursor: pointer;
    padding: 0.2rem 0.5rem; transition: color 0.2s;
}
.admin-profile-remove-btn:hover { color: #c0392b; }
</style>

<script>
document.getElementById('photoInput').addEventListener('change', function() {
    if (this.files && this.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const wrap = document.getElementById('avatarWrap');
            let img  = document.getElementById('avatarImg');
            const init = document.getElementById('avatarInitial');
            if (!img) {
                img = document.createElement('img');
                img.id = 'avatarImg';
                img.className = 'admin-profile-avatar-img';
                img.alt = 'Foto Admin';
                if (init) init.replaceWith(img);
                else wrap.insertBefore(img, wrap.querySelector('.admin-profile-avatar-overlay'));
            }
            img.src = e.target.result;
        };
        reader.readAsDataURL(this.files[0]);
        document.getElementById('photoForm').submit();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
