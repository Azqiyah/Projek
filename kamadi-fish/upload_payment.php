<?php
$pageTitle = 'Upload Bukti Pembayaran';
require_once __DIR__ . '/includes/functions.php';
startSession();
requireLogin();

$pdo    = getDB();
$userId = $_SESSION['user_id'];

$orderNumber = trim($_GET['order'] ?? '');
if (empty($orderNumber)) { header('Location: ' . SITE_URL . '/order_status.php'); exit; }

$stmt = $pdo->prepare("
    SELECT o.*, p.id as payment_id, p.payment_proof
    FROM orders o LEFT JOIN payments p ON o.id = p.order_id
    WHERE o.order_number = ? AND o.user_id = ?
");
$stmt->execute([$orderNumber, $userId]);
$order = $stmt->fetch();

if (!$order) { setFlash('danger', 'Pesanan tidak ditemukan.'); header('Location: ' . SITE_URL . '/order_status.php'); exit; }
if ($order['payment_status'] === 'verified') { setFlash('info', 'Pembayaran sudah terverifikasi.'); header('Location: ' . SITE_URL . '/order_status.php'); exit; }

// Ambil item pesanan
$stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
$stmt->execute([$order['id']]);
$orderItems = $stmt->fetchAll();

// Batas waktu bayar: 24 jam dari created_at
$deadline    = strtotime($order['created_at']) + (24 * 3600);
$now         = time();
$remaining   = $deadline - $now;
$isExpired   = $remaining <= 0;
$isWarning   = $remaining > 0 && $remaining < 3600; // < 1 jam

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        if (empty($_FILES['payment_proof']) || $_FILES['payment_proof']['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Bukti pembayaran wajib diunggah.';
        } else {
            if ($_FILES['payment_proof']['size'] > 5 * 1024 * 1024) {
                $errors[] = 'Ukuran file melebihi batas maksimal 5MB.';
            } else {
                $filename = uploadImage($_FILES['payment_proof'], 'payments');
                if (!$filename) {
                    $errors[] = 'Format file tidak didukung. Gunakan JPG, PNG, atau GIF.';
                } else {
                    if ($order['payment_proof']) {
                        $oldFile = UPLOAD_PATH . 'payments/' . $order['payment_proof'];
                        if (file_exists($oldFile)) unlink($oldFile);
                    }
                    $pdo->prepare("UPDATE payments SET payment_proof = ?, updated_at = NOW() WHERE order_id = ?")->execute([$filename, $order['id']]);
                    $pdo->prepare("UPDATE orders SET payment_status = 'uploaded', updated_at = NOW() WHERE id = ?")->execute([$order['id']]);
                    setFlash('success', '✅ Bukti pembayaran berhasil diunggah! Admin akan memverifikasi dalam 1x24 jam.');
                    header('Location: ' . SITE_URL . '/order_status.php');
                    exit;
                }
            }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
/* ── Progress Steps ── */
.pay-progress { display:flex; align-items:center; justify-content:center; gap:0; margin-bottom:2rem; flex-wrap:nowrap; }
.pay-step { display:flex; flex-direction:column; align-items:center; position:relative; flex:1; max-width:100px; }
.pay-step-dot {
    width:32px; height:32px; border-radius:50%;
    display:flex; align-items:center; justify-content:center;
    font-size:.75rem; font-weight:800; z-index:1; position:relative;
}
.pay-step-dot.done  { background:#00b8b8; color:#fff; }
.pay-step-dot.active{ background:#006064; color:#fff; box-shadow:0 0 0 4px rgba(0,184,184,.2); }
.pay-step-dot.idle  { background:#e0e0e0; color:#aaa; }
.pay-step-label { font-size:.65rem; color:#888; margin-top:.35rem; text-align:center; font-weight:600; }
.pay-step-line {
    flex:1; height:2px; background:#e0e0e0; min-width:20px;
    position:relative; top:-16px;
}
.pay-step-line.done { background:#00b8b8; }

/* ── Rekening Card ── */
.rek-card {
    background: linear-gradient(135deg, #006064, #00838f);
    border-radius: 18px; padding: 1.4rem 1.5rem; color: #fff;
    position: relative; overflow: hidden;
}
.rek-card::before {
    content:''; position:absolute; top:-30px; right:-30px;
    width:120px; height:120px; border-radius:50%;
    background:rgba(255,255,255,.06);
}
.rek-bank  { font-size:.75rem; color:rgba(255,255,255,.7); margin-bottom:.15rem; }
.rek-num   { font-size:1.5rem; font-weight:900; letter-spacing:.08em; margin-bottom:.15rem; }
.rek-name  { font-size:.9rem; font-weight:700; color:rgba(255,255,255,.9); }
.btn-copy-rek {
    background:rgba(255,255,255,.15); border:1.5px solid rgba(255,255,255,.3);
    border-radius:10px; color:#fff; font-size:.78rem; font-weight:700;
    padding:.35rem .85rem; cursor:pointer; transition:all .2s;
    display:inline-flex; align-items:center; gap:.4rem;
}
.btn-copy-rek:hover { background:rgba(255,255,255,.28); }

/* ── Nominal Box ── */
.nominal-box {
    background: linear-gradient(135deg, #e0f7f7, #b2ebeb);
    border: 2px solid #00b8b8; border-radius: 16px;
    padding: 1rem 1.4rem; text-align: center;
}
.nominal-label  { font-size:.72rem; color:#00838f; font-weight:700; text-transform:uppercase; letter-spacing:.5px; }
.nominal-amount { font-size:1.9rem; font-weight:900; color:#006064; line-height:1.1; }

/* ── Deadline ── */
.deadline-box {
    border-radius:14px; padding:.85rem 1.1rem;
    display:flex; align-items:center; gap:.75rem; font-size:.85rem;
}
.deadline-ok      { background:#fff8e1; border:1.5px solid #ffe082; color:#7c5c00; }
.deadline-warning { background:#ffeaea; border:1.5px solid #ffcdd2; color:#b71c1c; animation:pulse .8s ease-in-out infinite alternate; }
.deadline-expired { background:#ffeaea; border:1.5px solid #e74c3c; color:#b71c1c; }
@keyframes pulse { from{opacity:1} to{opacity:.7} }

/* ── Steps ── */
.step-item { display:flex; align-items:flex-start; gap:.75rem; padding:.55rem .5rem; border-radius:10px; transition:background .15s; }
.step-item:hover { background:#f0fdfd; }
.step-num  { width:26px; height:26px; border-radius:50%; background:linear-gradient(135deg,#00b8b8,#0097a7); color:#fff; font-size:.72rem; font-weight:800; display:flex; align-items:center; justify-content:center; flex-shrink:0; margin-top:1px; }
.step-text { font-size:.88rem; color:#444; line-height:1.5; }

/* ── Upload Area ── */
.upload-area {
    border:2.5px dashed #b2ebeb; border-radius:18px;
    padding:2.5rem 1rem; text-align:center; cursor:pointer;
    transition:all .2s; background:#f8fffe; position:relative;
}
.upload-area:hover, .upload-area.drag-over {
    border-color:#00b8b8; background:#e0f7f7;
}
.upload-area input[type=file] { display:none; }
.upload-icon  { font-size:2.8rem; color:#00b8b8; margin-bottom:.6rem; }
.upload-title { font-size:1rem; font-weight:700; color:#006064; margin-bottom:.3rem; }
.upload-sub   { font-size:.8rem; color:#888; }
.format-badges { display:flex; justify-content:center; gap:.4rem; margin-top:.5rem; flex-wrap:wrap; }
.format-badge {
    font-size:.68rem; font-weight:700; padding:.2rem .6rem;
    border-radius:20px; border:1px solid #b2ebeb;
    background:#f0fdfd; color:#00838f;
}

/* ── Preview ── */
.preview-wrap { border:2px solid #b2ebeb; border-radius:16px; overflow:hidden; }
.preview-wrap img { width:100%; max-height:300px; object-fit:contain; background:#f8f8f8; }
.preview-info { background:#f0fdfd; padding:.5rem .75rem; font-size:.78rem; color:#00838f; font-weight:600; display:flex; align-items:center; gap:.4rem; border-top:1px solid #b2ebeb; }

/* ── Progress bar ── */
.upload-progress-wrap { margin-bottom:.75rem; }
.upload-progress-track { height:7px; background:#e0e0e0; border-radius:4px; overflow:hidden; }
.upload-progress-bar   { height:100%; background:linear-gradient(90deg,#00b8b8,#0097a7); width:0; transition:width .3s; border-radius:4px; }

/* ── QR Card ── */
.qris-card-wrap { background:#fff; border-radius:20px; border:2px solid #e0e0e0; padding:1.2rem; text-align:center; cursor:zoom-in; transition:box-shadow .2s; }
.qris-card-wrap:hover { box-shadow:0 8px 28px rgba(0,0,0,0.12); }
.qris-img { width:100%; max-width:260px; height:auto; border-radius:8px; }
.btn-download-qr { display:inline-flex; align-items:center; gap:.5rem; background:linear-gradient(135deg,#00b8b8,#0097a7); color:#fff; border:none; border-radius:50px; padding:.55rem 1.5rem; font-size:.85rem; font-weight:700; text-decoration:none; transition:all .2s; box-shadow:0 3px 12px rgba(0,184,184,0.35); }
.btn-download-qr:hover { color:#fff; transform:translateY(-2px); }

/* ── Summary produk ── */
.order-item-row { display:flex; justify-content:space-between; align-items:center; padding:.45rem 0; border-bottom:1px solid #f0f2f5; font-size:.85rem; }
.order-item-row:last-child { border-bottom:none; }

/* ── Status badge ── */
.pay-status-pill { display:inline-flex; align-items:center; gap:.4rem; padding:.38rem .9rem; border-radius:50px; font-size:.78rem; font-weight:700; }

/* Lightbox */
#qrisLightbox { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.85); z-index:9999; align-items:center; justify-content:center; }
#qrisLightbox.show { display:flex; }
#qrisLightbox img { max-width:90vw; max-height:90vh; border-radius:12px; }
#qrisLightbox .close-lb { position:absolute; top:20px; right:24px; color:#fff; font-size:2rem; cursor:pointer; }

/* Toast */
#copyToast { display:none; position:fixed; bottom:24px; left:50%; transform:translateX(-50%); background:#006064; color:#fff; padding:.65rem 1.4rem; border-radius:12px; font-size:.85rem; font-weight:700; z-index:9999; box-shadow:0 6px 24px rgba(0,0,0,.2); }
</style>

<!-- Lightbox QRIS -->
<div id="qrisLightbox" onclick="this.classList.remove('show')">
    <span class="close-lb">&times;</span>
    <img src="<?= SITE_URL ?>/assets/images/qris-kamadi.png" alt="QRIS"
         onerror="this.src='<?= SITE_URL ?>/assets/images/qr-payment.svg'">
</div>

<!-- Copy Toast -->
<div id="copyToast"><i class="fas fa-check me-2"></i> Nomor rekening disalin!</div>

<div class="container py-4">
<div class="row justify-content-center">
<div class="col-md-9 col-lg-7">

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-3">
            <?php foreach ($errors as $e): ?><div><i class="fas fa-times-circle me-2"></i><?= sanitize($e) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- ══ Progress Steps ══════════════════════════ -->
    <div class="pay-progress mb-4">
        <div class="pay-step">
            <div class="pay-step-dot done"><i class="fas fa-shopping-cart"></i></div>
            <div class="pay-step-label">Keranjang</div>
        </div>
        <div class="pay-step-line done"></div>
        <div class="pay-step">
            <div class="pay-step-dot done"><i class="fas fa-clipboard-list"></i></div>
            <div class="pay-step-label">Checkout</div>
        </div>
        <div class="pay-step-line done"></div>
        <div class="pay-step">
            <div class="pay-step-dot active"><i class="fas fa-upload"></i></div>
            <div class="pay-step-label">Pembayaran</div>
        </div>
        <div class="pay-step-line idle"></div>
        <div class="pay-step">
            <div class="pay-step-dot idle"><i class="fas fa-check-circle"></i></div>
            <div class="pay-step-label">Verifikasi</div>
        </div>
        <div class="pay-step-line idle"></div>
        <div class="pay-step">
            <div class="pay-step-dot idle"><i class="fas fa-flag-checkered"></i></div>
            <div class="pay-step-label">Selesai</div>
        </div>
    </div>

    <!-- ══ Header Card ════════════════════════════ -->
    <div class="card border-0 shadow-sm mb-3" style="border-radius:20px;overflow:hidden;">
        <div class="card-header py-3 px-4" style="background:linear-gradient(135deg,#006064,#00838f);">
            <div class="d-flex align-items-center justify-content-between">
                <h5 class="mb-0 text-white fw-bold">
                    <i class="fas fa-upload me-2"></i> Upload Bukti Pembayaran
                </h5>
                <?php
                $stMap = [
                    'pending'  => ['warning','Belum Bayar','clock'],
                    'uploaded' => ['info','Menunggu Verifikasi','hourglass-half'],
                    'verified' => ['success','Terverifikasi','check-circle'],
                    'rejected' => ['danger','Ditolak','times-circle'],
                ];
                $st = $stMap[$order['payment_status']] ?? ['secondary',$order['payment_status'],'circle'];
                ?>
                <span class="pay-status-pill bg-white text-<?= $st[0] ?>">
                    <i class="fas fa-<?= $st[2] ?>"></i> <?= $st[1] ?>
                </span>
            </div>
        </div>

        <!-- Ringkasan pesanan -->
        <div class="card-body px-4 py-3" style="background:#f8fffe;">
            <div class="row g-3 align-items-start">
                <div class="col-sm-5">
                    <div class="small text-muted mb-1">No. Pesanan</div>
                    <div class="fw-bold" style="font-size:.92rem;"><?= sanitize($order['order_number']) ?></div>
                    <div class="small text-muted mt-2">Metode</div>
                    <div class="fw-bold text-uppercase"><?= sanitize($order['payment_method']) ?></div>
                </div>
                <div class="col-sm-4">
                    <div class="small text-muted mb-1">Item Pesanan</div>
                    <?php foreach ($orderItems as $oi): ?>
                        <div class="order-item-row">
                            <span><?= sanitize($oi['product_name']) ?> ×<?= $oi['quantity'] ?></span>
                            <span class="fw-semibold"><?= formatRupiah($oi['subtotal']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="col-sm-3">
                    <div class="nominal-box">
                        <div class="nominal-label">Total Bayar</div>
                        <div class="nominal-amount"><?= formatRupiah($order['total']) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ══ Batas Waktu ════════════════════════════ -->
    <?php if (!$isExpired && $order['payment_status'] === 'pending'): ?>
    <div class="deadline-box <?= $isWarning ? 'deadline-warning' : 'deadline-ok' ?> mb-3">
        <i class="fas fa-<?= $isWarning ? 'exclamation-triangle' : 'clock' ?> fa-lg"></i>
        <div>
            <strong>Batas Waktu Pembayaran:</strong>
            <?= date('d M Y H:i', $deadline) ?> WIB
            <?php if ($isWarning): ?>
                — <strong>Segera lakukan pembayaran!</strong>
            <?php endif; ?>
            <div class="small mt-1" id="countdownWrap">
                Sisa waktu: <strong id="countdown"></strong>
            </div>
        </div>
    </div>
    <?php elseif ($isExpired && $order['payment_status'] === 'pending'): ?>
    <div class="deadline-box deadline-expired mb-3">
        <i class="fas fa-times-circle fa-lg"></i>
        <div><strong>Batas waktu pembayaran telah habis.</strong> Silakan hubungi admin.</div>
    </div>
    <?php endif; ?>

    <!-- ══ Status uploaded ═══════════════════════ -->
    <?php if ($order['payment_status'] === 'uploaded'): ?>
    <div class="alert mb-3" style="background:#e0f7f7;border:1.5px solid #00b8b8;border-radius:14px;">
        <div class="d-flex align-items-center gap-3">
            <i class="fas fa-hourglass-half fa-lg" style="color:#00838f;"></i>
            <div>
                <div class="fw-bold" style="color:#006064;">Menunggu Verifikasi Admin</div>
                <div class="small text-muted">Bukti pembayaran sudah diterima. Admin akan memverifikasi dalam 1×24 jam.</div>
            </div>
        </div>
        <?php if ($order['payment_proof']): ?>
            <div class="mt-3">
                <div class="preview-wrap">
                    <img src="<?= UPLOAD_URL ?>payments/<?= sanitize($order['payment_proof']) ?>" alt="Bukti">
                    <div class="preview-info"><i class="fas fa-check-circle text-success"></i> Bukti yang sudah diunggah</div>
                </div>
            </div>
        <?php endif; ?>
        <p class="small text-muted mt-2 mb-0">Ingin mengganti? Upload ulang di bawah.</p>
    </div>
    <?php endif; ?>

    <!-- ══ Instruksi Pembayaran ═══════════════════ -->
    <div class="card border-0 shadow-sm mb-3" style="border-radius:20px;">
        <div class="card-body p-4">

        <?php if ($order['payment_method'] === 'qris'): ?>
            <h6 class="fw-bold mb-4" style="color:#006064;">
                <i class="fas fa-qrcode me-2"></i> Instruksi Pembayaran QRIS
            </h6>
            <div class="text-center mb-3">
                <div class="qris-card-wrap d-inline-block"
                     onclick="document.getElementById('qrisLightbox').classList.add('show')"
                     title="Klik untuk perbesar">
                    <div class="d-flex align-items-center justify-content-between mb-2 px-1">
                        <span class="fw-bold" style="font-size:.7rem;color:#c62828;">QRIS</span>
                        <span style="font-size:.65rem;color:#888;">QR Code Standar<br>Pembayaran Nasional</span>
                    </div>
                    <hr class="my-1">
                    <div class="fw-bold text-dark" style="font-size:.88rem;">PUSAT PENJUALAN IKAN SEGAR</div>
                    <div class="text-muted" style="font-size:.68rem;">NMID: ID1026524031774 · A01</div>
                    <img class="qris-img my-2"
                         src="<?= SITE_URL ?>/assets/images/qris-kamadi.png"
                         alt="QR Code QRIS"
                         onerror="this.src='<?= SITE_URL ?>/assets/images/qr-payment.svg'">
                    <div style="font-size:.65rem;color:#888;"><strong>SATU QRIS UNTUK SEMUA</strong></div>
                </div>
                <div class="text-muted mt-1" style="font-size:.72rem;"><i class="fas fa-search-plus me-1"></i> Klik untuk perbesar</div>
            </div>
            <div class="text-center mb-4">
                <a href="<?= SITE_URL ?>/assets/images/qris-kamadi.png" download="QRIS-KamadiFish.png" class="btn-download-qr">
                    <i class="fas fa-download"></i> Download QR Code
                </a>
            </div>
            <?php
            $steps = [
                'Buka aplikasi e-wallet atau mobile banking Anda',
                'Pilih menu <strong>"Scan QR"</strong> atau <strong>"QRIS"</strong>',
                'Scan atau upload QR Code di atas',
                'Nominal otomatis: <strong style="color:#006064;font-size:1rem;">'.formatRupiah($order['total']).'</strong>',
                'Konfirmasi dan selesaikan pembayaran',
                '<strong>Screenshot</strong> bukti pembayaran, lalu upload di bawah',
            ];
            ?>

        <?php else: ?>
            <h6 class="fw-bold mb-3" style="color:#006064;">
                <i class="fas fa-university me-2"></i> Instruksi Transfer Bank
            </h6>

            <!-- Rekening Card -->
            <div class="rek-card mb-3">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="rek-bank">Bank</div>
                        <div style="font-size:1.1rem;font-weight:800;color:#fff;margin-bottom:.5rem;">Mandiri</div>
                        <div class="rek-bank">No. Rekening</div>
                        <div class="rek-num" id="rekNum">1330031285182</div>
                        <div class="rek-bank">Atas Nama</div>
                        <div class="rek-name">Dalilatul Azqiyah</div>
                    </div>
                    <button onclick="copyRek()" class="btn-copy-rek">
                        <i class="fas fa-copy" id="copyIcon"></i> Salin
                    </button>
                </div>
            </div>

            <div class="alert alert-warning small mb-3" style="border-radius:12px;">
                <i class="fas fa-exclamation-triangle me-2"></i>
                Transfer <strong>tepat sebesar <?= formatRupiah($order['total']) ?></strong> untuk mempercepat verifikasi.
            </div>

            <?php
            $steps = [
                'Buka aplikasi m-banking atau internet banking Anda',
                'Pilih menu <strong>Transfer</strong>',
                'Masukkan nomor rekening: <strong>1330031285182 (Mandiri)</strong>',
                'Masukkan nominal: <strong style="color:#006064;font-size:1rem;">'.formatRupiah($order['total']).'</strong>',
                'Konfirmasi dan selesaikan transfer',
                '<strong>Screenshot</strong> bukti transfer, lalu upload di bawah',
            ];
        endif; ?>

            <!-- Steps -->
            <div class="mb-2">
                <?php foreach ($steps as $i => $step): ?>
                <div class="step-item">
                    <div class="step-num"><?= $i+1 ?></div>
                    <div class="step-text"><?= $step ?></div>
                </div>
                <?php endforeach; ?>
            </div>

        </div>
    </div>

    <!-- ══ Upload Form ════════════════════════════ -->
    <div class="card border-0 shadow-sm" style="border-radius:20px;">
        <div class="card-body p-4">
            <h6 class="fw-bold mb-4" style="color:#006064;">
                <i class="fas fa-image me-2"></i>
                <?= $order['payment_status'] === 'uploaded' ? 'Ganti Bukti Pembayaran' : 'Upload Bukti Pembayaran' ?>
            </h6>

            <form method="POST" action="" enctype="multipart/form-data" id="uploadForm">
                <?= csrfField() ?>

                <!-- Drag & drop area -->
                <div class="upload-area mb-3" id="uploadArea"
                     onclick="document.getElementById('paymentProof').click()">
                    <input type="file" name="payment_proof" id="paymentProof" accept="image/*" required>
                    <div id="uploadPlaceholder">
                        <div class="upload-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                        <div class="upload-title">Klik atau Seret File ke Sini</div>
                        <div class="upload-sub">Screenshot bukti pembayaran Anda</div>
                        <div class="format-badges mt-2">
                            <span class="format-badge"><i class="fas fa-file-image me-1"></i>JPG</span>
                            <span class="format-badge"><i class="fas fa-file-image me-1"></i>PNG</span>
                            <span class="format-badge"><i class="fas fa-file-image me-1"></i>GIF</span>
                            <span class="format-badge text-muted">Maks 5MB</span>
                        </div>
                    </div>
                </div>

                <!-- Preview -->
                <div id="previewSection" class="d-none mb-3">
                    <div class="preview-wrap">
                        <img id="previewImg" src="" alt="Preview">
                        <div class="preview-info">
                            <i class="fas fa-file-image"></i>
                            <span id="previewFileName">-</span>
                            <span id="previewFileSize" class="ms-auto text-muted"></span>
                            <button type="button" onclick="clearFile()"
                                    class="btn btn-sm btn-outline-danger ms-2"
                                    style="padding:.1rem .4rem;font-size:.7rem;border-radius:6px;">
                                Hapus
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Progress -->
                <div id="uploadProgressWrap" class="d-none upload-progress-wrap">
                    <div class="d-flex justify-content-between small text-muted mb-1">
                        <span>Mengunggah...</span>
                        <span id="uploadPct">0%</span>
                    </div>
                    <div class="upload-progress-track">
                        <div class="upload-progress-bar" id="uploadProgressBar"></div>
                    </div>
                </div>

                <button type="submit" id="submitBtn"
                        class="btn w-100 btn-lg fw-bold"
                        style="background:linear-gradient(135deg,#006064,#00838f);color:#fff;border-radius:14px;margin-top:.5rem;">
                    <i class="fas fa-upload me-2"></i> Upload Bukti Pembayaran
                </button>
            </form>

            <div class="text-center mt-3">
                <a href="<?= SITE_URL ?>/order_status.php" class="text-decoration-none"
                   style="font-size:.82rem;color:#00838f;">
                    <i class="fas fa-list me-1"></i> Lihat Status Pesanan
                </a>
            </div>
        </div>
    </div>

</div><!-- col -->
</div><!-- row -->
</div><!-- container -->

<script>
// ── Copy rekening ────────────────────────────────────────
function copyRek() {
    const num = document.getElementById('rekNum');
    if (num) {
        navigator.clipboard.writeText(num.textContent.trim()).then(function() {
            const t = document.getElementById('copyToast');
            t.style.display = 'block';
            const ic = document.getElementById('copyIcon');
            if (ic) { ic.classList.replace('fa-copy','fa-check'); }
            setTimeout(() => {
                t.style.display = 'none';
                if (ic) ic.classList.replace('fa-check','fa-copy');
            }, 2500);
        });
    }
}

// ── Countdown ────────────────────────────────────────────
(function() {
    const el = document.getElementById('countdown');
    if (!el) return;
    const deadline = <?= $deadline ?> * 1000;
    function tick() {
        const diff = Math.max(0, deadline - Date.now());
        const h = Math.floor(diff / 3600000);
        const m = Math.floor((diff % 3600000) / 60000);
        const s = Math.floor((diff % 60000) / 1000);
        el.textContent = h + 'j ' + String(m).padStart(2,'0') + 'm ' + String(s).padStart(2,'0') + 'd';
        if (diff > 0) setTimeout(tick, 1000);
        else el.textContent = 'Waktu habis';
    }
    tick();
})();

// ── Upload area ──────────────────────────────────────────
const input       = document.getElementById('paymentProof');
const preview     = document.getElementById('previewSection');
const placeholder = document.getElementById('uploadPlaceholder');
const previewImg  = document.getElementById('previewImg');
const fileName    = document.getElementById('previewFileName');
const fileSize    = document.getElementById('previewFileSize');
const uploadArea  = document.getElementById('uploadArea');
const submitBtn   = document.getElementById('submitBtn');
const MAX_MB      = 5;

input.addEventListener('change', function() {
    const file = this.files[0];
    if (!file) return;
    const allowed = ['image/jpeg','image/png','image/gif'];
    if (!allowed.includes(file.type)) {
        alert('Format tidak didukung. Gunakan JPG, PNG, atau GIF.'); clearFile(); return;
    }
    if (file.size > MAX_MB * 1024 * 1024) {
        alert('Ukuran file melebihi 5MB.'); clearFile(); return;
    }
    const reader = new FileReader();
    reader.onload = function(e) {
        previewImg.src = e.target.result;
        fileName.textContent = file.name;
        fileSize.textContent = (file.size/1024).toFixed(0) + ' KB';
        preview.classList.remove('d-none');
        placeholder.innerHTML = '<div style="color:#00838f;font-weight:700;font-size:.95rem;"><i class="fas fa-check-circle me-2"></i>File siap diunggah</div>';
    };
    reader.readAsDataURL(file);
});

function clearFile() {
    input.value = '';
    preview.classList.add('d-none');
    placeholder.innerHTML = `
        <div class="upload-icon"><i class="fas fa-cloud-upload-alt"></i></div>
        <div class="upload-title">Klik atau Seret File ke Sini</div>
        <div class="upload-sub">Screenshot bukti pembayaran Anda</div>
        <div class="format-badges mt-2">
            <span class="format-badge"><i class="fas fa-file-image me-1"></i>JPG</span>
            <span class="format-badge"><i class="fas fa-file-image me-1"></i>PNG</span>
            <span class="format-badge"><i class="fas fa-file-image me-1"></i>GIF</span>
            <span class="format-badge text-muted">Maks 5MB</span>
        </div>`;
}

// Drag & drop
uploadArea.addEventListener('dragover', e => { e.preventDefault(); uploadArea.classList.add('drag-over'); });
uploadArea.addEventListener('dragleave', () => uploadArea.classList.remove('drag-over'));
uploadArea.addEventListener('drop', e => {
    e.preventDefault(); uploadArea.classList.remove('drag-over');
    if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; input.dispatchEvent(new Event('change')); }
});

// Progress bar saat submit
document.getElementById('uploadForm').addEventListener('submit', function() {
    if (!input.files.length) return;
    const pw  = document.getElementById('uploadProgressWrap');
    const pb  = document.getElementById('uploadProgressBar');
    const pct = document.getElementById('uploadPct');
    pw.classList.remove('d-none');
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Mengunggah...';
    let p = 0;
    const iv = setInterval(() => {
        p = Math.min(p + Math.random() * 15, 90);
        pb.style.width = p + '%'; pct.textContent = Math.round(p) + '%';
        if (p >= 90) clearInterval(iv);
    }, 200);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
