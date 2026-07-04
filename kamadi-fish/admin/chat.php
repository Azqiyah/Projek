<?php
/**
 * Admin Chat Page
 * PT Kamadi Fish Farm
 */
$pageTitle = 'Chat Pelanggan';
require_once __DIR__ . '/../includes/functions.php';
startSession();
requireAdmin();

$pdo = getDB();

// Get all customers who have sent messages
$customers = $pdo->query("
    SELECT u.id, u.name, u.email, u.avatar,
           COUNT(CASE WHEN cm.sender_role = 'customer' AND cm.is_read = 0 THEN 1 END) as unread,
           MAX(cm.created_at) as last_msg_time,
           (SELECT message FROM chat_messages
            WHERE user_id = u.id ORDER BY created_at DESC LIMIT 1) as last_message
    FROM users u
    INNER JOIN chat_messages cm ON cm.user_id = u.id
    WHERE u.role = 'customer'
    GROUP BY u.id
    ORDER BY last_msg_time DESC
")->fetchAll();

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<style>
/* ── Chat Layout ── */
.ac-wrap {
    display: flex;
    height: calc(100vh - 130px);
    overflow: hidden;
    border-radius: 20px;
    box-shadow: 0 4px 30px rgba(0,0,0,0.08);
    border: 1px solid #eaecf0;
    background: #fff;
}

/* ── Sidebar ── */
.ac-sidebar {
    width: 310px;
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    border-right: 1px solid #f0f2f5;
    background: #fafbfc;
}
.ac-sidebar-head {
    padding: 1.1rem 1.25rem 0.9rem;
    border-bottom: 1px solid #f0f2f5;
    background: #fff;
}
.ac-sidebar-title {
    font-size: 1rem; font-weight: 800; color: #1a1a2e;
    display: flex; align-items: center; gap: 0.5rem;
    margin-bottom: 0.75rem;
}
.ac-sidebar-title i { color: #2d6a4f; }
.ac-search-wrap {
    position: relative;
}
.ac-search-wrap i {
    position: absolute; left: 0.75rem; top: 50%;
    transform: translateY(-50%);
    color: #aaa; font-size: 0.8rem;
}
.ac-search {
    width: 100%; border: 1.5px solid #eaecf0;
    border-radius: 10px; padding: 0.45rem 0.75rem 0.45rem 2.1rem;
    font-size: 0.82rem; font-family: 'Poppins', sans-serif;
    outline: none; background: #f4f5f7;
    transition: all 0.2s;
}
.ac-search:focus { border-color: #52b788; background: #fff; box-shadow: 0 0 0 3px rgba(82,183,136,0.1); }

.ac-list { flex: 1; overflow-y: auto; }
.ac-list::-webkit-scrollbar { width: 3px; }
.ac-list::-webkit-scrollbar-thumb { background: #ddd; border-radius: 3px; }

.ac-item {
    display: flex; align-items: center; gap: 0.75rem;
    padding: 0.85rem 1.1rem;
    cursor: pointer;
    transition: all 0.15s;
    border-bottom: 1px solid #f4f5f7;
    position: relative;
}
.ac-item:hover { background: #f0faf5; }
.ac-item.active {
    background: linear-gradient(135deg, #f0faf5, #e8f4fd);
    border-left: 3px solid #2d6a4f;
}
.ac-item.active .ac-item-name { color: #2d6a4f; }

.ac-avatar {
    width: 44px; height: 44px; border-radius: 50%;
    background: linear-gradient(135deg, #2d6a4f, #1e6091);
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem; font-weight: 800; color: #fff;
    flex-shrink: 0;
    box-shadow: 0 2px 8px rgba(45,106,79,0.25);
    position: relative;
}
.ac-avatar-online {
    position: absolute; bottom: 1px; right: 1px;
    width: 11px; height: 11px; border-radius: 50%;
    background: #2ecc71; border: 2px solid #fff;
}
.ac-item-body { flex: 1; min-width: 0; }
.ac-item-row { display: flex; justify-content: space-between; align-items: center; }
.ac-item-name { font-size: 0.855rem; font-weight: 700; color: #1a1a2e; }
.ac-item-time { font-size: 0.68rem; color: #aaa; white-space: nowrap; }
.ac-item-preview {
    font-size: 0.76rem; color: #888;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    max-width: 160px; margin-top: 2px;
}
.ac-unread {
    background: linear-gradient(135deg, #2d6a4f, #1e6091);
    color: #fff; font-size: 0.62rem; font-weight: 800;
    min-width: 20px; height: 20px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    padding: 0 5px; flex-shrink: 0;
    box-shadow: 0 2px 6px rgba(45,106,79,0.35);
}

.ac-empty-list {
    display: flex; flex-direction: column; align-items: center;
    justify-content: center; height: 200px; gap: 0.5rem;
    color: #bbb;
}
.ac-empty-list i { font-size: 2.5rem; opacity: 0.3; }
.ac-empty-list p { font-size: 0.8rem; margin: 0; }

/* ── Main Panel ── */
.ac-main {
    flex: 1; display: flex; flex-direction: column;
    background: #fff; min-width: 0;
}

/* Empty state */
.ac-empty-state {
    flex: 1; display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    gap: 0.75rem; color: #bbb;
}
.ac-empty-state-icon {
    width: 80px; height: 80px; border-radius: 50%;
    background: linear-gradient(135deg, #f0faf5, #e8f4fd);
    display: flex; align-items: center; justify-content: center;
    font-size: 2rem; color: #52b788;
    box-shadow: 0 4px 16px rgba(45,106,79,0.1);
}
.ac-empty-state h6 { font-size: 0.95rem; font-weight: 700; color: #555; margin: 0; }
.ac-empty-state p { font-size: 0.8rem; margin: 0; }

/* Chat header */
.ac-chat-head {
    padding: 0.9rem 1.25rem;
    border-bottom: 1px solid #f0f2f5;
    display: flex; align-items: center; gap: 0.85rem;
    background: #fff;
    box-shadow: 0 1px 6px rgba(0,0,0,0.04);
    flex-shrink: 0;
}
.ac-head-avatar {
    width: 42px; height: 42px; border-radius: 50%;
    background: linear-gradient(135deg, #2d6a4f, #1e6091);
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem; font-weight: 800; color: #fff;
    box-shadow: 0 2px 8px rgba(45,106,79,0.25);
    position: relative; flex-shrink: 0;
}
.ac-head-avatar::after {
    content: ''; position: absolute; bottom: 1px; right: 1px;
    width: 11px; height: 11px; border-radius: 50%;
    background: #2ecc71; border: 2px solid #fff;
}
.ac-head-name { font-size: 0.92rem; font-weight: 700; color: #1a1a2e; line-height: 1.2; }
.ac-head-status {
    font-size: 0.7rem; color: #2ecc71; font-weight: 500;
    display: flex; align-items: center; gap: 0.3rem;
}
.ac-head-status::before {
    content: ''; width: 6px; height: 6px; border-radius: 50%;
    background: #2ecc71; display: inline-block;
}
.ac-head-actions { margin-left: auto; display: flex; gap: 0.4rem; }
.ac-head-btn {
    width: 34px; height: 34px; border-radius: 10px;
    background: #f4f5f7; border: none; color: #888;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; font-size: 0.82rem;
    transition: all 0.2s;
}
.ac-head-btn:hover { background: #e8f5e9; color: #2d6a4f; }

/* Messages */
.ac-messages {
    flex: 1; overflow-y: auto;
    padding: 1.25rem 1.5rem;
    background: #f7f9fc;
    display: flex; flex-direction: column; gap: 0.4rem;
    scroll-behavior: smooth;
}
.ac-messages::-webkit-scrollbar { width: 4px; }
.ac-messages::-webkit-scrollbar-thumb { background: #ddd; border-radius: 4px; }

.ac-date-divider {
    display: flex; align-items: center; gap: 0.75rem;
    margin: 0.75rem 0 0.5rem;
    font-size: 0.68rem; color: #9aa5b4;
    font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase;
}
.ac-date-divider::before, .ac-date-divider::after {
    content: ''; flex: 1; height: 1px;
    background: linear-gradient(90deg, transparent, #dde1e7, transparent);
}

.ac-msg { display: flex; align-items: flex-end; gap: 0.5rem; max-width: 72%; animation: acMsgIn 0.22s ease; }
@keyframes acMsgIn {
    from { opacity: 0; transform: translateY(8px) scale(0.97); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}
.ac-msg.sent     { align-self: flex-end; flex-direction: row-reverse; }
.ac-msg.received { align-self: flex-start; }

.ac-msg-avatar {
    width: 30px; height: 30px; border-radius: 50%;
    background: linear-gradient(135deg, #2d6a4f, #1e6091);
    display: flex; align-items: center; justify-content: center;
    font-size: 0.7rem; font-weight: 800; color: #fff;
    flex-shrink: 0; box-shadow: 0 2px 6px rgba(45,106,79,0.2);
}
.ac-msg-admin-avatar {
    width: 30px; height: 30px; border-radius: 50%;
    background: linear-gradient(135deg, #1b4332, #2d6a4f);
    display: flex; align-items: center; justify-content: center;
    font-size: 0.65rem; color: #fff; flex-shrink: 0;
    box-shadow: 0 2px 6px rgba(27,67,50,0.25);
}

.ac-bubble-wrap { display: flex; flex-direction: column; gap: 3px; }
.ac-msg.sent     .ac-bubble-wrap { align-items: flex-end; }
.ac-msg.received .ac-bubble-wrap { align-items: flex-start; }

.ac-bubble {
    padding: 0.6rem 0.95rem; border-radius: 18px;
    font-size: 0.875rem; line-height: 1.55; word-break: break-word;
    position: relative;
}
.ac-msg.received .ac-bubble {
    background: #fff; color: #2c2c3e;
    border-bottom-left-radius: 5px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.07), 0 0 0 1px rgba(0,0,0,0.03);
}
.ac-msg.sent .ac-bubble {
    background: linear-gradient(135deg, #2d6a4f, #1e6091);
    color: #fff; border-bottom-right-radius: 5px;
    box-shadow: 0 4px 14px rgba(45,106,79,0.3);
}
.ac-msg-time {
    font-size: 0.62rem; color: #b0b8c4; padding: 0 0.2rem;
    display: flex; align-items: center; gap: 0.25rem;
}
.ac-msg.sent .ac-msg-time { color: rgba(255,255,255,0.5); }

/* Input area */
.ac-input-area {
    padding: 0.85rem 1.25rem;
    background: #fff;
    border-top: 1px solid #f0f2f5;
    display: flex; align-items: flex-end; gap: 0.6rem;
    flex-shrink: 0;
}
.ac-input-wrap {
    flex: 1; background: #f4f5f7;
    border-radius: 22px; border: 1.5px solid transparent;
    display: flex; align-items: flex-end;
    padding: 0.55rem 1rem;
    transition: all 0.2s;
}
.ac-input-wrap:focus-within {
    border-color: #52b788; background: #fff;
    box-shadow: 0 0 0 4px rgba(82,183,136,0.1);
}
.ac-input {
    flex: 1; border: none; background: transparent;
    font-size: 0.875rem; font-family: 'Poppins', sans-serif;
    outline: none; resize: none; max-height: 100px;
    line-height: 1.45; color: #1a1a2e; padding: 0;
}
.ac-input::placeholder { color: #b0b8c4; }
.ac-send-btn {
    width: 44px; height: 44px;
    background: linear-gradient(135deg, #2d6a4f, #1e6091);
    border: none; border-radius: 50%; color: #fff;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; font-size: 1rem; flex-shrink: 0;
    transition: all 0.22s cubic-bezier(0.34,1.56,0.64,1);
    box-shadow: 0 4px 14px rgba(45,106,79,0.35);
}
.ac-send-btn:hover { transform: scale(1.12) rotate(-10deg); box-shadow: 0 6px 20px rgba(45,106,79,0.45); }
.ac-send-btn:disabled { opacity: 0.4; cursor: not-allowed; transform: none; box-shadow: none; }

/* Typing indicator */
.ac-typing {
    display: none; align-items: center; gap: 0.5rem;
    padding: 0.2rem 0 0.4rem; align-self: flex-start;
}
.ac-typing.show { display: flex; }
.ac-typing-bubble {
    background: #fff; border-radius: 18px; border-bottom-left-radius: 5px;
    padding: 0.55rem 0.85rem; display: flex; gap: 5px; align-items: center;
    box-shadow: 0 1px 4px rgba(0,0,0,0.07);
}
.ac-typing-dot {
    width: 7px; height: 7px; background: #52b788;
    border-radius: 50%; animation: acTyping 1.3s ease-in-out infinite;
}
.ac-typing-dot:nth-child(2) { animation-delay: 0.18s; }
.ac-typing-dot:nth-child(3) { animation-delay: 0.36s; }
@keyframes acTyping {
    0%,60%,100% { transform: translateY(0); opacity: 0.5; }
    30%          { transform: translateY(-7px); opacity: 1; }
}

/* Chat empty */
.ac-chat-empty {
    flex: 1; display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    gap: 0.5rem; color: #bbb; padding: 2rem;
}
.ac-chat-empty i { font-size: 2.5rem; opacity: 0.3; display: block; margin-bottom: 0.5rem; }
.ac-chat-empty p { font-size: 0.82rem; margin: 0; }

@media (max-width: 768px) {
    .ac-sidebar { width: 100%; position: absolute; z-index: 10; }
    .ac-wrap { border-radius: 12px; }
}
</style>

<div class="ac-wrap">

    <!-- Customer List -->
    <div class="ac-sidebar">
        <!-- Header + Search -->
        <div class="ac-sidebar-head">
            <div class="ac-sidebar-title">
                <i class="fas fa-comments"></i> Chat Pelanggan
            </div>
            <div class="ac-search-wrap">
                <i class="fas fa-search"></i>
                <input type="text" class="ac-search" id="chatSearch" placeholder="Cari pelanggan...">
            </div>
        </div>

        <!-- List -->
        <div class="ac-list" id="customerList">
            <?php if (empty($customers)): ?>
                <div class="ac-empty-list">
                    <i class="fas fa-comment-slash"></i>
                    <p>Belum ada pesan masuk</p>
                </div>
            <?php else: ?>
                <?php foreach ($customers as $c):
                    $colors  = ['#2d6a4f','#1e6091','#7b2d8b','#e67e22','#e74c3c','#16a085'];
                    $color   = $colors[ord(strtoupper($c['name'][0])) % count($colors)];
                    $cAvatar = ($c['avatar'] && file_exists(UPLOAD_PATH . 'avatars/' . $c['avatar']))
                               ? UPLOAD_URL . 'avatars/' . $c['avatar'] : '';
                ?>
                <div class="ac-item" data-user-id="<?= $c['id'] ?>"
                     data-name="<?= sanitize($c['name']) ?>"
                     data-email="<?= sanitize($c['email']) ?>"
                     data-color="<?= $color ?>"
                     data-avatar="<?= $cAvatar ?>">
                    <div class="ac-avatar" style="<?= $cAvatar ? 'background:none;padding:0;overflow:hidden;' : "background:linear-gradient(135deg,{$color},{$color}cc);" ?>">
                        <?php if ($cAvatar): ?>
                            <img src="<?= $cAvatar ?>" alt="<?= sanitize($c['name']) ?>"
                                 style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
                        <?php else: ?>
                            <?= strtoupper(substr($c['name'], 0, 1)) ?>
                        <?php endif; ?>
                        <div class="ac-avatar-online"></div>
                    </div>
                    <div class="ac-item-body">
                        <div class="ac-item-row">
                            <span class="ac-item-name"><?= sanitize($c['name']) ?></span>
                            <span class="ac-item-time">
                                <?= $c['last_msg_time'] ? date('H:i', strtotime($c['last_msg_time'])) : '' ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <span class="ac-item-preview"><?= sanitize($c['last_message'] ?? 'Belum ada pesan') ?></span>
                            <?php if ($c['unread'] > 0): ?>
                                <span class="ac-unread"><?= $c['unread'] ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Main Chat Panel -->
    <div class="ac-main">
        <!-- Empty state -->
        <div id="chatEmptyState" class="ac-empty-state">
            <div class="ac-empty-state-icon">
                <i class="fas fa-comments"></i>
            </div>
            <h6>Pilih Percakapan</h6>
            <p>Klik nama pelanggan di sebelah kiri untuk membuka chat</p>
        </div>

        <!-- Active chat panel -->
        <div id="activeChatPanel" class="d-none" style="display:flex; flex-direction:column; flex:1; height:100%;">

            <!-- Header -->
            <div class="ac-chat-head">
                <div class="ac-head-avatar" id="activeChatAvatar">?</div>
                <div>
                    <div class="ac-head-name" id="activeChatName">-</div>
                    <div class="ac-head-status" id="activeChatStatus">Online</div>
                </div>
                <div class="ac-head-actions">
                    <button class="ac-head-btn" title="Info pelanggan" id="btnCustomerInfo">
                        <i class="fas fa-info-circle"></i>
                    </button>
                    <button class="ac-head-btn" title="Refresh" onclick="loadAdminMessages()">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                </div>
            </div>

            <!-- Messages -->
            <div class="ac-messages" id="adminChatMessages">
                <div class="ac-chat-empty">
                    <i class="fas fa-comment-dots"></i>
                    <p>Memuat pesan...</p>
                </div>
            </div>

            <!-- Typing indicator -->
            <div class="ac-typing" id="acTyping" style="padding: 0 1.5rem 0.25rem;">
                <div class="ac-msg-avatar" id="acTypingAvatar">?</div>
                <div class="ac-typing-bubble">
                    <div class="ac-typing-dot"></div>
                    <div class="ac-typing-dot"></div>
                    <div class="ac-typing-dot"></div>
                </div>
            </div>

            <!-- Input -->
            <div class="ac-input-area">
                <div class="ac-input-wrap">
                    <textarea class="ac-input" id="adminChatInput"
                        placeholder="Ketik balasan..." rows="1"></textarea>
                </div>
                <button class="ac-send-btn" id="adminSendBtn" title="Kirim (Enter)">
                    <i class="fas fa-paper-plane"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const SITE_URL = '<?= SITE_URL ?>';
const CSRF_TOKEN = '<?= generateCsrfToken() ?>';
let activeUserId = null;
let activeUserName = '';
let activeUserColor = '#2d6a4f';
let lastMsgId = 0;
let pollTimer = null;

/* ── Select customer ── */
document.querySelectorAll('.ac-item').forEach(function(item) {
    item.addEventListener('click', function() {
        document.querySelectorAll('.ac-item').forEach(i => i.classList.remove('active'));
        this.classList.add('active');

        activeUserId    = this.dataset.userId;
        activeUserName  = this.dataset.name;
        activeUserColor = this.dataset.color || '#2d6a4f';
        const activeUserAvatar = this.dataset.avatar || '';

        const initial = activeUserName.charAt(0).toUpperCase();

        // Update header avatar
        const avatarEl = document.getElementById('activeChatAvatar');
        if (activeUserAvatar) {
            avatarEl.innerHTML = `<img src="${activeUserAvatar}" alt="${activeUserName}"
                style="width:100%;height:100%;object-fit:cover;border-radius:50%;">`;
            avatarEl.style.background = 'none';
            avatarEl.style.padding    = '0';
            avatarEl.style.overflow   = 'hidden';
        } else {
            avatarEl.textContent = initial;
            avatarEl.style.background = `linear-gradient(135deg, ${activeUserColor}, ${activeUserColor}cc)`;
            avatarEl.style.padding    = '';
            avatarEl.style.overflow   = '';
        }

        // Store avatar for bubbles
        avatarEl.dataset.avatarUrl = activeUserAvatar;
        avatarEl.dataset.initial   = initial;
        avatarEl.dataset.color     = activeUserColor;

        document.getElementById('activeChatName').textContent = activeUserName;
        document.getElementById('activeChatStatus').textContent = 'Pelanggan · Online';

        // Typing avatar
        const typingAv = document.getElementById('acTypingAvatar');
        if (activeUserAvatar) {
            typingAv.innerHTML = `<img src="${activeUserAvatar}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">`;
            typingAv.style.background = 'none';
            typingAv.style.padding    = '0';
            typingAv.style.overflow   = 'hidden';
        } else {
            typingAv.textContent = initial;
            typingAv.style.background = `linear-gradient(135deg, ${activeUserColor}, ${activeUserColor}cc)`;
        }

        // Show panel
        document.getElementById('chatEmptyState').classList.add('d-none');
        const panel = document.getElementById('activeChatPanel');
        panel.classList.remove('d-none');
        panel.style.display = 'flex';

        // Remove unread badge
        const badge = this.querySelector('.ac-unread');
        if (badge) badge.remove();

        lastMsgId = 0;
        loadAdminMessages();

        if (pollTimer) clearInterval(pollTimer);
        pollTimer = setInterval(pollAdminMessages, 3000);
    });
});

/* ── Search filter ── */
document.getElementById('chatSearch').addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('.ac-item').forEach(function(item) {
        const name = item.dataset.name.toLowerCase();
        item.style.display = name.includes(q) ? '' : 'none';
    });
});

/* ── Load history ── */
function loadAdminMessages() {
    if (!activeUserId) return;
    const container = document.getElementById('adminChatMessages');
    container.innerHTML = '<div class="ac-chat-empty"><i class="fas fa-spinner fa-spin"></i><p>Memuat pesan...</p></div>';

    fetch(`${SITE_URL}/admin/chat_api.php?action=history&user_id=${activeUserId}`)
        .then(r => r.json())
        .then(data => {
            if (data.messages) {
                renderAdminMessages(data.messages);
                if (data.messages.length > 0)
                    lastMsgId = data.messages[data.messages.length - 1].id;
            }
        }).catch(() => {});
}

/* ── Poll new messages ── */
function pollAdminMessages() {
    if (!activeUserId) return;
    fetch(`${SITE_URL}/admin/chat_api.php?action=get&user_id=${activeUserId}&since=${lastMsgId}`)
        .then(r => r.json())
        .then(data => {
            if (data.messages && data.messages.length > 0) {
                appendAdminMessages(data.messages);
                lastMsgId = data.messages[data.messages.length - 1].id;
                // Update preview in sidebar
                const preview = data.messages[data.messages.length - 1].message;
                const item = document.querySelector(`.ac-item[data-user-id="${activeUserId}"]`);
                if (item) item.querySelector('.ac-item-preview').textContent = preview;
            }
        }).catch(() => {});
}

/* ── Render all ── */
function renderAdminMessages(messages) {
    const container = document.getElementById('adminChatMessages');
    if (messages.length === 0) {
        container.innerHTML = '<div class="ac-chat-empty"><i class="fas fa-comment-dots"></i><p>Belum ada pesan. Mulai percakapan!</p></div>';
        return;
    }
    container.innerHTML = '';
    let lastDate = '';
    messages.forEach(function(msg) {
        if (msg.date !== lastDate) {
            container.appendChild(makeDateDivider(msg.date));
            lastDate = msg.date;
        }
        container.appendChild(buildBubble(msg));
    });
    scrollBottom();
}

function appendAdminMessages(messages) {
    const container = document.getElementById('adminChatMessages');
    const empty = container.querySelector('.ac-chat-empty');
    if (empty) empty.remove();
    messages.forEach(msg => container.appendChild(buildBubble(msg)));
    scrollBottom();
}

/* ── Build bubble ── */
function buildBubble(msg) {
    const isAdmin = msg.sender_role === 'admin';
    const wrap = document.createElement('div');
    wrap.className = `ac-msg ${isAdmin ? 'sent' : 'received'}`;

    // Customer avatar — foto atau inisial
    let avatarHtml = '';
    if (!isAdmin) {
        const avatarEl  = document.getElementById('activeChatAvatar');
        const avatarUrl = avatarEl.dataset.avatarUrl || '';
        const initial   = avatarEl.dataset.initial || activeUserName.charAt(0).toUpperCase();
        const color     = avatarEl.dataset.color || activeUserColor;

        if (avatarUrl) {
            avatarHtml = `<div class="ac-msg-avatar" style="background:none;padding:0;overflow:hidden;">
                <img src="${avatarUrl}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;" alt="">
            </div>`;
        } else {
            avatarHtml = `<div class="ac-msg-avatar" style="background:linear-gradient(135deg,${color},${color}cc);">
                ${initial}
            </div>`;
        }
    } else {
        avatarHtml = `<div class="ac-msg-admin-avatar"><i class="fas fa-headset" style="font-size:0.65rem;"></i></div>`;
    }

    wrap.innerHTML = `
        ${avatarHtml}
        <div class="ac-bubble-wrap">
            <div class="ac-bubble">${escapeHtml(msg.message)}</div>
            <div class="ac-msg-time">${msg.time}${isAdmin ? ' <i class="fas fa-check-double" style="font-size:0.55rem;"></i>' : ''}</div>
        </div>
    `;
    return wrap;
}

function makeDateDivider(date) {
    const d = document.createElement('div');
    d.className = 'ac-date-divider';
    d.textContent = date;
    return d;
}

function scrollBottom() {
    const c = document.getElementById('adminChatMessages');
    requestAnimationFrame(() => { c.scrollTop = c.scrollHeight; });
}

/* ── Send ── */
document.getElementById('adminSendBtn').addEventListener('click', sendAdminMessage);
document.getElementById('adminChatInput').addEventListener('keydown', function(e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendAdminMessage(); }
});
document.getElementById('adminChatInput').addEventListener('input', function() {
    this.style.height = 'auto';
    this.style.height = Math.min(this.scrollHeight, 100) + 'px';
});

function sendAdminMessage() {
    if (!activeUserId) return;
    const input  = document.getElementById('adminChatInput');
    const btn    = document.getElementById('adminSendBtn');
    const message = input.value.trim();
    if (!message || btn.disabled) return;

    btn.disabled = true;
    input.value  = '';
    input.style.height = 'auto';

    // Optimistic bubble
    const container = document.getElementById('adminChatMessages');
    const empty = container.querySelector('.ac-chat-empty');
    if (empty) empty.remove();

    const bubble = document.createElement('div');
    bubble.className = 'ac-msg sent';
    bubble.innerHTML = `
        <div class="ac-msg-admin-avatar"><i class="fas fa-headset" style="font-size:0.65rem;"></i></div>
        <div class="ac-bubble-wrap">
            <div class="ac-bubble">${escapeHtml(message)}</div>
            <div class="ac-msg-time" style="opacity:.5;"><i class="fas fa-clock" style="font-size:0.5rem;"></i> Mengirim...</div>
        </div>
    `;
    container.appendChild(bubble);
    scrollBottom();

    const fd = new FormData();
    fd.append('action', 'send');
    fd.append('user_id', activeUserId);
    fd.append('message', message);
    fd.append('csrf_token', CSRF_TOKEN);

    fetch(`${SITE_URL}/admin/chat_api.php`, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            const timeEl = bubble.querySelector('.ac-msg-time');
            if (data.status === 'ok') {
                timeEl.style.opacity = '1';
                timeEl.innerHTML = `${data.time} <i class="fas fa-check-double" style="font-size:0.55rem;"></i>`;
                lastMsgId = data.id;
                // Update sidebar preview
                const item = document.querySelector(`.ac-item[data-user-id="${activeUserId}"]`);
                if (item) {
                    item.querySelector('.ac-item-preview').textContent = message;
                    item.querySelector('.ac-item-time').textContent = data.time;
                }
            } else {
                timeEl.innerHTML = '<span style="color:#ff8a80;">⚠ Gagal</span>';
            }
        })
        .catch(() => {
            btn.disabled = false;
            bubble.querySelector('.ac-msg-time').innerHTML = '<span style="color:#ff8a80;">⚠ Gagal</span>';
        });
}

function escapeHtml(text) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(text));
    return d.innerHTML;
}
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
