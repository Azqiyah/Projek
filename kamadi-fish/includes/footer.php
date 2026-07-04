<!-- Footer -->
<footer class="footer mt-5">
    <div class="footer-top py-5">
        <div class="container">
            <div class="row g-4">
                <div class="col-lg-4 col-md-6">
                    <div class="d-flex align-items-center mb-3">
                        <div class="brand-icon me-2" style="font-size:1.5rem;">
                            <i class="fas fa-fish text-warning"></i>
                        </div>
                        <div>
                            <h5 class="mb-0 text-white fw-bold">PT Kamadi Fish Farm</h5>
                            <small class="text-light opacity-75">Ikan Nila Berkualitas Tinggi</small>
                        </div>
                    </div>
                    <p class="text-light opacity-75 small">
                        Penyedia ikan nila segar berkualitas langsung dari kolam budidaya di Bogor.
                        Higienis, terjamin, dan siap partai besar.
                    </p>
                    <div class="social-links mt-3">
                        <a href="https://facebook.com" target="_blank" class="btn btn-outline-light btn-sm me-1" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                        <a href="https://instagram.com" target="_blank" class="btn btn-outline-light btn-sm me-1" title="Instagram"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6">
                    <h6 class="text-white fw-semibold mb-3">Menu</h6>
                    <ul class="list-unstyled footer-links">
                        <li><a href="<?= SITE_URL ?>/">Beranda</a></li>
                        <li><a href="<?= SITE_URL ?>/?page=products">Produk</a></li>
                        <li><a href="<?= SITE_URL ?>/login.php">Masuk</a></li>
                        <li><a href="<?= SITE_URL ?>/register.php">Daftar</a></li>
                    </ul>
                </div>
                <div class="col-lg-3 col-md-6">
                    <h6 class="text-white fw-semibold mb-3">Produk Kami</h6>
                    <ul class="list-unstyled footer-links">
                        <li><a href="#">Ikan Nila Segar</a></li>
                        <li><a href="#">Fillet Ikan Nila</a></li>
                        <li><a href="#">Ikan Nila Beku</a></li>
                        <li><a href="#">Bibit Ikan Nila</a></li>
                    </ul>
                </div>
                <div class="col-lg-3 col-md-6">
                    <h6 class="text-white fw-semibold mb-3">Kontak</h6>
                    <ul class="list-unstyled footer-contact">
                        <li>
                            <i class="fas fa-map-marker-alt me-2 text-warning"></i>
                            <a href="https://maps.google.com/?q=Kp.+Bugel+Ds.+Jampang+Gunung+Sindur+Bogor" target="_blank" class="text-light opacity-75" style="text-decoration:none;">
                                Kp. Bugel, Ds. Jampang, Kec. Gunung Sindur, RT13/RW03, Proyek Kolam Ikan Nila, Kab. Bogor, Jawa Barat 16340
                                <span style="color:#00e5e5;font-size:.7rem;display:block;"><i class="fas fa-external-link-alt me-1"></i>Lihat di Google Maps</span>
                            </a>
                        </li>
                        <li>
                            <i class="fas fa-phone me-2 text-warning"></i>
                            <span>+62 896-2173-7799</span>
                        </li>
                        <li>
                            <i class="fas fa-envelope me-2 text-warning"></i>
                            <span>info@kamadifishfarm.com</span>
                        </li>
                        <li>
                            <i class="fas fa-clock me-2 text-warning"></i>
                            <span>Senin - Sabtu: 08.00 - 17.00</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <div class="footer-bottom py-3">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6 text-center text-md-start">
                    <small class="text-light opacity-75">
                        &copy; <?= date('Y') ?> PT Kamadi Fish Farm. Hak Cipta Dilindungi.
                    </small>
                </div>
                <div class="col-md-6 text-center text-md-end">
                    <small class="text-light opacity-75">
                        Dibuat dengan <i class="fas fa-heart text-danger"></i> untuk nelayan Indonesia
                    </small>
                </div>
            </div>
        </div>
    </div>
</footer>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- Custom JS -->
<script src="<?= SITE_URL ?>/assets/js/main.js"></script>

<?php if (isLoggedIn()): ?>
<!-- Chat Widget -->
<button class="chat-fab" id="chatFab" title="Chat dengan Admin">
    <i class="fas fa-comment-dots icon-open"></i>
    <i class="fas fa-times icon-close"></i>
    <span class="chat-fab-badge" id="chatFabBadge">0</span>
</button>

<div class="chat-window" id="chatWindow">
    <!-- Header -->
    <div class="chat-header">
        <div class="chat-header-avatar">
            <i class="fas fa-headset"></i>
        </div>
        <div class="chat-header-info">
            <div class="chat-header-name">CS Kamadi Fish Farm</div>
            <div class="chat-header-sub">Siap membantu Anda</div>
        </div>
        <button class="chat-close-btn" id="chatCloseBtn" title="Tutup">
            <i class="fas fa-times"></i>
        </button>
    </div>

    <!-- Quick Replies -->
    <div class="chat-quick-replies" id="chatQuickReplies">
        <button class="chat-quick-btn" data-msg="Halo, saya ingin tanya tentang produk 🐟">Tanya Produk</button>
        <button class="chat-quick-btn" data-msg="Bagaimana cara pemesanan?">Cara Pesan</button>
        <button class="chat-quick-btn" data-msg="Berapa ongkos kirimnya?">Ongkir</button>
        <button class="chat-quick-btn" data-msg="Apakah ada promo hari ini?">Promo</button>
    </div>

    <!-- Messages -->
    <div class="chat-messages" id="chatMessages">
        <div class="chat-empty" id="chatEmptyState">
            <div class="chat-empty-icon">
                <i class="fas fa-fish"></i>
            </div>
            <h6>Halo, <?= sanitize(explode(' ', $_SESSION['user_name'] ?? 'Kak')[0]) ?>! 👋</h6>
            <p>Selamat datang di Kamadi Fish Farm.<br>Ada yang bisa kami bantu?</p>
            <div class="chat-welcome-bubbles">
                <div class="chat-welcome-bubble">🐟 Ikan nila segar tersedia setiap hari!</div>
                <div class="chat-welcome-bubble">📦 Pengiriman ke seluruh Indonesia</div>
                <div class="chat-welcome-bubble">💬 Ketik pesan atau pilih topik di atas</div>
            </div>
        </div>
    </div>

    <!-- Typing indicator -->
    <div class="chat-typing" id="chatTyping">
        <div class="chat-msg-avatar">
            <i class="fas fa-headset" style="font-size:0.65rem;"></i>
        </div>
        <div class="typing-bubble">
            <div class="typing-dot"></div>
            <div class="typing-dot"></div>
            <div class="typing-dot"></div>
        </div>
    </div>

    <!-- Input -->
    <div class="chat-input-area">
        <div class="chat-input-wrap">
            <textarea class="chat-input" id="chatInput"
                placeholder="Ketik pesan..." rows="1"></textarea>
        </div>
        <button class="chat-send-btn" id="chatSendBtn" title="Kirim">
            <i class="fas fa-paper-plane"></i>
        </button>
    </div>
</div>

<script>
(function() {
    const SITE_URL = '<?= SITE_URL ?>';
    const CSRF_TOKEN = '<?= generateCsrfToken() ?>';
    const userName = '<?= sanitize($_SESSION['user_name'] ?? 'U') ?>';

    const fab        = document.getElementById('chatFab');
    const win        = document.getElementById('chatWindow');
    const closeBtn   = document.getElementById('chatCloseBtn');
    const msgArea    = document.getElementById('chatMessages');
    const input      = document.getElementById('chatInput');
    const sendBtn    = document.getElementById('chatSendBtn');
    const badge      = document.getElementById('chatFabBadge');
    const typing     = document.getElementById('chatTyping');
    const emptyEl    = document.getElementById('chatEmptyState');
    const quickPanel = document.getElementById('chatQuickReplies');

    let isOpen    = false;
    let lastId    = 0;
    let pollTimer = null;
    let loaded    = false;

    /* ── Toggle ── */
    fab.addEventListener('click', function() {
        isOpen = !isOpen;
        win.classList.toggle('open', isOpen);
        fab.classList.toggle('is-open', isOpen);
        if (isOpen) {
            badge.classList.remove('show');
            badge.textContent = '0';
            if (!loaded) { loadHistory(); loaded = true; }
            startPolling();
            setTimeout(() => input.focus(), 320);
        } else {
            stopPolling();
        }
    });

    closeBtn.addEventListener('click', function() {
        isOpen = false;
        win.classList.remove('open');
        fab.classList.remove('is-open');
        stopPolling();
    });

    /* ── Quick Replies ── */
    document.querySelectorAll('.chat-quick-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            input.value = this.dataset.msg;
            input.dispatchEvent(new Event('input'));
            input.focus();
            sendMessage();
        });
    });

    /* ── Load history ── */
    function loadHistory() {
        fetch(`${SITE_URL}/chat.php?action=history`)
            .then(r => r.json())
            .then(data => {
                if (data.messages && data.messages.length > 0) {
                    hideEmpty();
                    renderMessages(data.messages);
                    lastId = data.messages[data.messages.length - 1].id;
                }
            }).catch(() => {});
    }

    /* ── Polling ── */
    function startPolling() {
        if (pollTimer) return;
        pollTimer = setInterval(function() {
            fetch(`${SITE_URL}/chat.php?action=get&since=${lastId}`)
                .then(r => r.json())
                .then(data => {
                    if (data.messages && data.messages.length > 0) {
                        hideEmpty();
                        appendMessages(data.messages);
                        lastId = data.messages[data.messages.length - 1].id;
                    }
                }).catch(() => {});
        }, 3000);
    }
    function stopPolling() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    /* ── Unread badge (when closed) ── */
    setInterval(function() {
        if (!isOpen) {
            fetch(`${SITE_URL}/chat.php?action=unread`)
                .then(r => r.json())
                .then(data => {
                    if (data.count > 0) {
                        badge.textContent = data.count > 9 ? '9+' : data.count;
                        badge.classList.add('show');
                    } else {
                        badge.classList.remove('show');
                    }
                }).catch(() => {});
        }
    }, 8000);

    /* ── Helpers ── */
    function hideEmpty() {
        if (emptyEl && emptyEl.parentNode) emptyEl.remove();
        if (quickPanel) quickPanel.style.display = 'none';
    }

    function renderMessages(msgs) {
        let lastDate = '';
        msgs.forEach(function(msg) {
            if (msg.date !== lastDate) {
                msgArea.appendChild(makeDateDivider(msg.date));
                lastDate = msg.date;
            }
            msgArea.appendChild(buildBubble(msg));
        });
        scrollBottom();
    }

    function appendMessages(msgs) {
        msgs.forEach(function(msg) { msgArea.appendChild(buildBubble(msg)); });
        scrollBottom();
    }

    function buildBubble(msg) {
        const isSent = msg.sender_role === 'customer';
        const wrap = document.createElement('div');
        wrap.className = `chat-msg ${isSent ? 'sent' : 'received'}`;
        const avatarHtml = !isSent
            ? `<div class="chat-msg-avatar"><i class="fas fa-headset" style="font-size:0.65rem;"></i></div>`
            : '';
        wrap.innerHTML = `
            ${avatarHtml}
            <div class="chat-bubble-wrap">
                <div class="chat-bubble">${escapeHtml(msg.message)}</div>
                <div class="chat-msg-time">${msg.time}</div>
            </div>
        `;
        return wrap;
    }

    function makeDateDivider(date) {
        const d = document.createElement('div');
        d.className = 'chat-date-divider';
        d.textContent = date;
        return d;
    }

    function scrollBottom() {
        requestAnimationFrame(() => { msgArea.scrollTop = msgArea.scrollHeight; });
    }

    /* ── Send ── */
    sendBtn.addEventListener('click', sendMessage);
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
    });
    input.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 90) + 'px';
    });

    function sendMessage() {
        const msg = input.value.trim();
        if (!msg || sendBtn.disabled) return;

        sendBtn.disabled = true;
        input.value = '';
        input.style.height = 'auto';
        hideEmpty();

        /* optimistic bubble */
        const bubble = document.createElement('div');
        bubble.className = 'chat-msg sent';
        bubble.innerHTML = `
            <div class="chat-bubble-wrap">
                <div class="chat-bubble">${escapeHtml(msg)}</div>
                <div class="chat-msg-time" style="opacity:.45;">
                    <i class="fas fa-clock" style="font-size:0.5rem;"></i> Mengirim...
                </div>
            </div>
        `;
        msgArea.appendChild(bubble);
        scrollBottom();

        const fd = new FormData();
        fd.append('action', 'send');
        fd.append('message', msg);
        fd.append('csrf_token', CSRF_TOKEN);

        fetch(`${SITE_URL}/chat.php`, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                sendBtn.disabled = false;
                const timeEl = bubble.querySelector('.chat-msg-time');
                if (data.status === 'ok') {
                    timeEl.style.opacity = '1';
                    timeEl.innerHTML = `${data.time} <i class="fas fa-check-double" style="font-size:0.55rem; color:rgba(255,255,255,0.55);"></i>`;
                    lastId = data.id;
                } else {
                    timeEl.innerHTML = '<span style="color:#ff8a80;">⚠ Gagal</span>';
                }
            })
            .catch(() => {
                sendBtn.disabled = false;
                const timeEl = bubble.querySelector('.chat-msg-time');
                timeEl.innerHTML = '<span style="color:#ff8a80;">⚠ Gagal</span>';
            });
    }

    function escapeHtml(text) {
        const d = document.createElement('div');
        d.appendChild(document.createTextNode(text));
        return d.innerHTML;
    }
})();
</script>
<?php endif; ?>
</body>
</html>
