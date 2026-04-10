/**
 * 聊天室前端应用 - Toast 通知 & 工具函数
 */
const Toast = {
    container: null,
    init() {
        this.container = document.createElement('div');
        this.container.className = 'toast-container';
        document.body.appendChild(this.container);
    },
    show(msg, type = 'success', duration = 3000) {
        if (!this.container) this.init();
        const el = document.createElement('div');
        el.className = `toast toast-${type}`;
        el.textContent = msg;
        this.container.appendChild(el);
        setTimeout(() => { el.style.opacity = '0'; setTimeout(() => el.remove(), 300); }, duration);
    },
    success(msg) { this.show(msg, 'success'); },
    error(msg) { this.show(msg, 'error'); },
    warning(msg) { this.show(msg, 'warning'); },
};

/**
 * 自定义确认弹窗（替代浏览器 confirm/alert）
 */
const Confirm = {
    show({ title = '提示', message = '', type = 'warning', confirmText = '确认', cancelText = '取消', showCancel = true }) {
        return new Promise((resolve) => {
            const overlay = document.createElement('div');
            overlay.className = 'confirm-overlay';
            const iconMap = { warning: '⚠️', danger: '❗', info: 'ℹ️' };
            overlay.innerHTML = `
                <div class="confirm-box">
                    <div class="confirm-header">
                        <div class="confirm-icon ${type}">${iconMap[type] || iconMap.warning}</div>
                        <div class="confirm-title">${title}</div>
                    </div>
                    <div class="confirm-body">${message}</div>
                    <div class="confirm-footer">
                        ${showCancel ? `<button class="btn btn-outline confirm-cancel-btn">${cancelText}</button>` : ''}
                        <button class="btn btn-primary confirm-ok-btn">${confirmText}</button>
                    </div>
                </div>`;
            document.body.appendChild(overlay);
            const close = (result) => { overlay.remove(); resolve(result); };
            overlay.querySelector('.confirm-ok-btn').onclick = () => close(true);
            const cancelBtn = overlay.querySelector('.confirm-cancel-btn');
            if (cancelBtn) cancelBtn.onclick = () => close(false);
            overlay.onclick = (e) => { if (e.target === overlay) close(false); };
        });
    },
    async confirm(message, title = '确认操作') {
        return this.show({ title, message, type: 'warning' });
    },
    async alert(message, title = '提示') {
        return this.show({ title, message, type: 'info', showCancel: false, confirmText: '知道了' });
    }
};

/**
 * 自定义 Select 下拉框（Element Plus 风格）
 */
function createCustomSelect(container, { options = [], value = '', placeholder = '请选择', onChange = null } = {}) {
    let isOpen = false;
    let currentValue = value;

    function getLabel() {
        const opt = options.find(o => String(o.value) === String(currentValue));
        return opt ? opt.label : '';
    }

    function render() {
        const label = getLabel();
        container.innerHTML = `
            <div class="custom-select">
                <div class="select-trigger${isOpen ? ' active' : ''}">
                    <span class="${label ? '' : 'placeholder'}">${label || placeholder}</span>
                    <svg class="select-arrow${isOpen ? ' open' : ''}" viewBox="0 0 1024 1024" fill="currentColor"><path d="M512 714.7L131.5 334.2c-12.5-12.5-12.5-32.8 0-45.3s32.8-12.5 45.3 0L512 624.1l335.2-335.2c12.5-12.5 32.8-12.5 45.3 0s12.5 32.8 0 45.3L512 714.7z"/></svg>
                </div>
                ${isOpen ? `<div class="select-dropdown">${options.map(o => `<div class="select-option${String(o.value) === String(currentValue) ? ' selected' : ''}" data-value="${o.value}">${o.label}</div>`).join('')}</div>` : ''}
            </div>`;

        container.querySelector('.select-trigger').onclick = (e) => {
            e.stopPropagation();
            isOpen = !isOpen;
            render();
        };

        if (isOpen) {
            container.querySelectorAll('.select-option').forEach(el => {
                el.onclick = (e) => {
                    e.stopPropagation();
                    currentValue = el.dataset.value;
                    isOpen = false;
                    render();
                    if (onChange) onChange(currentValue);
                };
            });
        }
    }

    // 点击外部关闭
    const closeHandler = (e) => {
        if (!container.contains(e.target) && isOpen) {
            isOpen = false;
            render();
        }
    };
    document.addEventListener('click', closeHandler);

    render();

    return {
        getValue: () => currentValue,
        setValue: (v) => { currentValue = v; render(); },
        destroy: () => document.removeEventListener('click', closeHandler),
    };
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

function formatTime(dateStr) {
    if (!dateStr) return '';
    const d = new Date(dateStr);
    const now = new Date();
    const diff = now - d;
    if (diff < 60000) return '刚刚';
    if (diff < 3600000) return Math.floor(diff / 60000) + '分钟前';
    if (diff < 86400000) return Math.floor(diff / 3600000) + '小时前';
    return d.toLocaleDateString('zh-CN') + ' ' + d.toLocaleTimeString('zh-CN', { hour: '2-digit', minute: '2-digit' });
}

function getInitial(name) {
    return (name || '?').charAt(0).toUpperCase();
}

/**
 * 主应用类
 */
class ChatApp {
    constructor() {
        this.currentView = 'chat';
        this.currentRoom = null;
        this.rooms = [];
        this.messages = [];
        this.members = [];
        this.user = API.getUser();
        this.pollTimer = null;
        this.heartbeatTimer = null;
        this.useWebSocket = true; // WebSocket 模式开关
    }

    init() {
        Toast.init();
        if (this.user && API.token) {
            this.showMain();
        } else {
            this.showAuth();
        }
    }

    // ========== 认证页面 ==========
    showAuth(mode = 'login') {
        this.stopPolling();
        document.getElementById('app').innerHTML = `
        <div class="auth-page">
            <div class="auth-card">
                <h1>💬 聊天室</h1>
                <p class="subtitle" id="authSubtitle">${mode === 'login' ? '欢迎回来，请登录您的账号' : '创建新账号，开始聊天'}</p>
                <div id="authForm">
                    ${mode === 'register' ? '<div class="input-group"><label>昵称</label><input type="text" id="regNickname" placeholder="请输入昵称" maxlength="20"></div>' : ''}
                    <div class="input-group">
                        <label>用户名</label>
                        <input type="text" id="authUsername" placeholder="请输入用户名" maxlength="20">
                    </div>
                    <div class="input-group">
                        <label>密码</label>
                        <input type="password" id="authPassword" placeholder="请输入密码" maxlength="32">
                    </div>
                    <button class="btn btn-primary btn-block" id="authBtn" style="padding:12px;font-size:16px;">
                        ${mode === 'login' ? '登 录' : '注 册'}
                    </button>
                </div>
                <div class="auth-switch">
                    ${mode === 'login'
                        ? '还没有账号？<a id="switchAuth">立即注册</a>'
                        : '已有账号？<a id="switchAuth">去登录</a>'}
                </div>
            </div>
        </div>`;

        document.getElementById('authBtn').onclick = () => this.handleAuth(mode);
        document.getElementById('switchAuth').onclick = () => this.showAuth(mode === 'login' ? 'register' : 'login');
        // Enter 键提交
        document.getElementById('authPassword').onkeydown = (e) => { if (e.key === 'Enter') this.handleAuth(mode); };
    }

    async handleAuth(mode) {
        const btn = document.getElementById('authBtn');
        const username = document.getElementById('authUsername').value.trim();
        const password = document.getElementById('authPassword').value;

        if (!username || !password) { Toast.error('请填写完整信息'); return; }

        btn.disabled = true;
        btn.innerHTML = '<span class="loading-spinner"></span> 处理中...';

        try {
            // 获取公钥并加密密码，避免明文传输
            const keyRes = await API.getPublicKey();
            const password_encrypted = await rsaEncrypt(keyRes.data.public_key, password);

            let res;
            if (mode === 'login') {
                res = await API.login({ username, password_encrypted });
            } else {
                const nickname = document.getElementById('regNickname').value.trim();
                if (!nickname) { Toast.error('请输入昵称'); btn.disabled = false; btn.textContent = '注 册'; return; }
                res = await API.register({ username, password_encrypted, nickname });
            }
            API.setToken(res.data.token);
            API.setUser(res.data.user);
            this.user = res.data.user;
            Toast.success(res.message);
            this.showMain();
        } catch (e) {
            Toast.error(e.message);
            btn.disabled = false;
            btn.textContent = mode === 'login' ? '登 录' : '注 册';
        }
    }

    // ========== 主布局 ==========
    async showMain() {
        // 建立 WebSocket 连接
        this.initWebSocket();

        document.getElementById('app').innerHTML = `
        <div class="app-layout">
            <div class="sidebar">
                <div class="sidebar-header">
                    <div class="logo">💬</div>
                    <h2>聊天室</h2>
                </div>
                <div class="sidebar-nav" id="sidebarNav">
                    <div class="nav-section">聊天室</div>
                    <div id="roomList"></div>
                    <div class="nav-section">功能</div>
                    <div class="nav-item" data-view="shop"><span class="icon">🛒</span><span>商城</span></div>
                    <div class="nav-item" data-view="wallet"><span class="icon">💰</span><span>钱包</span></div>
                    <div class="nav-item" data-view="recharge"><span class="icon">💳</span><span>充值</span></div>
                    <div class="nav-item" data-view="orders"><span class="icon">📋</span><span>我的订单</span></div>
                </div>
                <div class="sidebar-footer">
                    <div class="user-avatar">${getInitial(this.user?.nickname)}</div>
                    <div class="user-info">
                        <div class="name">${escapeHtml(this.user?.nickname || '')}${this.user?.is_vip ? ' <span class="vip-badge">VIP</span>' : ''}</div>
                        <div class="balance">余额: ¥<span id="sidebarBalance">${this.user?.balance || '0.00'}</span></div>
                    </div>
                    <button class="btn btn-sm btn-outline" onclick="app.handleLogout()" style="color:#fff;border-color:rgba(255,255,255,0.3);font-size:12px;">退出</button>
                </div>
            </div>
            <div class="main-content" id="mainContent">
                <div id="announcementBar"></div>
                <div id="viewContainer" style="flex:1;display:flex;overflow:hidden;min-width:480px;"></div>
            </div>
        </div>`;

        document.querySelectorAll('#sidebarNav .nav-item[data-view]').forEach(el => {
            el.onclick = () => this.switchView(el.dataset.view);
        });

        await this.loadAnnouncements();
        await this.loadRooms();

        // 恢复上次的视图和房间
        const savedView = localStorage.getItem('chatapp_view') || 'chat';
        const savedRoomId = localStorage.getItem('chatapp_room');
        if (savedView === 'chat' && savedRoomId) {
            const room = this.rooms.find(r => String(r.id) === String(savedRoomId));
            if (room) {
                this.currentRoom = room;
                this.renderRoomList();
            }
        }
        this.switchView(savedView);
    }

    switchView(view) {
        this.currentView = view;
        localStorage.setItem('chatapp_view', view);
        // 只清除功能菜单的高亮，不清除房间列表的高亮
        document.querySelectorAll('#sidebarNav .nav-item[data-view]').forEach(el => el.classList.remove('active'));
        const navItem = document.querySelector(`#sidebarNav .nav-item[data-view="${view}"]`);
        if (navItem) navItem.classList.add('active');
        // 切换到非聊天视图时清除房间高亮，切换到聊天视图时由 showChatView 恢复
        if (view !== 'chat') {
            document.querySelectorAll('#sidebarNav .room-item').forEach(el => el.classList.remove('active'));
        } else {
            this.renderRoomList();
        }
        this.stopPolling();
        switch (view) {
            case 'chat': this.showChatView(); break;
            case 'shop': this.showShopView(); break;
            case 'wallet': this.showWalletView(); break;
            case 'recharge': this.showRechargeView(); break;
            case 'orders': this.showOrdersView(); break;
        }
    }

    stopPolling() {
        if (this.pollTimer) { clearInterval(this.pollTimer); this.pollTimer = null; }
        if (this.heartbeatTimer) { clearInterval(this.heartbeatTimer); this.heartbeatTimer = null; }
    }

    // ========== WebSocket 初始化 ==========
    initWebSocket() {
        if (!this.useWebSocket) return;
        API.connectWebSocket((msg) => this.handleWsMessage(msg));
    }

    handleWsMessage(msg) {
        switch (msg.type) {
            case 'connected':
                console.log('[App] WebSocket 已连接');
                // 如果已在房间中，重新加入
                if (this.currentRoom) {
                    API.wsJoinRoom(this.currentRoom.id);
                }
                break;

            case 'new_message':
                if (msg.data && this.currentRoom && msg.data.room_id == this.currentRoom.id && this.currentView === 'chat') {
                    // 避免重复：检查消息 ID 是否已存在
                    const exists = this.messages.some(m => m.id == msg.data.id);
                    if (!exists) {
                        this.messages.push(msg.data);
                        this.renderMessages();
                    }
                }
                break;

            case 'room_joined':
                if (msg.data?.online_count !== undefined) {
                    const el = document.getElementById('onlineCount');
                    if (el) el.textContent = msg.data.online_count;
                }
                break;

            case 'user_online':
            case 'user_offline':
                if (msg.data?.online_count !== undefined) {
                    const el = document.getElementById('onlineCount');
                    if (el) el.textContent = msg.data.online_count;
                }
                break;

            case 'heartbeat_ack':
                if (msg.data?.online_count !== undefined) {
                    const el = document.getElementById('onlineCount');
                    if (el) el.textContent = msg.data.online_count;
                }
                break;
        }
    }

    async loadAnnouncements() {
        try {
            const res = await API.getAnnouncements();
            const list = res.data || [];
            if (list.length > 0) {
                const a = list[0];
                document.getElementById('announcementBar').innerHTML = `
                <div class="announcement-bar">
                    <span class="icon">${a.type == 1 ? '🚨' : '📢'}</span>
                    <span class="text"><strong>${escapeHtml(a.title)}</strong> — ${escapeHtml(a.content).substring(0, 80)}</span>
                    <button class="close-btn" onclick="this.parentElement.remove()">✕</button>
                </div>`;
            }
        } catch (e) {}
    }

    async loadRooms() {
        try {
            const res = await API.getRooms();
            this.rooms = res.data || [];
            this.renderRoomList();
        } catch (e) { Toast.error('加载聊天室失败'); }
    }

    renderRoomList() {
        const container = document.getElementById('roomList');
        if (!container) return;
        container.innerHTML = this.rooms.map(r => {
            const isActive = this.currentRoom?.id == r.id;
            // 当前所在房间不显示 badge（已读）
            const showBadge = !isActive && r.online_count > 0;
            return `
            <div class="nav-item room-item ${isActive ? 'active' : ''}" data-room-id="${r.id}">
                <span class="icon">${r.id == 1 ? '🏠' : '💬'}</span>
                <span>${escapeHtml(r.name)}</span>
                ${showBadge ? `<span class="badge">${r.online_count}</span>` : ''}
            </div>`;
        }).join('');
        container.querySelectorAll('.room-item').forEach(el => {
            el.onclick = () => this.enterRoom(parseInt(el.dataset.roomId));
        });
    }

    // ========== 聊天视图 ==========
    async showChatView() {
        if (!this.currentRoom && this.rooms.length > 0) {
            await this.enterRoom(this.rooms[0].id);
            return;
        }
        if (!this.currentRoom) {
            document.getElementById('viewContainer').innerHTML = `<div class="chat-area" style="display:flex;align-items:center;justify-content:center;"><div style="text-align:center;color:var(--text-secondary);"><div style="font-size:64px;margin-bottom:16px;">💬</div><p>暂无聊天室</p></div></div>`;
            return;
        }
        this.renderChatView();
        await this.loadMessages();
        if (this.useWebSocket && API.isWsConnected()) {
            API.wsJoinRoom(this.currentRoom.id);
        }
        this.startPolling();
    }

    async enterRoom(roomId) {
        const room = this.rooms.find(r => String(r.id) === String(roomId));
        if (!room) return;
        if (!room.joined) {
            try { await API.joinRoom(roomId); room.joined = true; Toast.success('已加入 ' + room.name); } catch (e) { Toast.error(e.message); return; }
        }
        this.currentRoom = room;
        this.currentView = 'chat';
        localStorage.setItem('chatapp_room', roomId);
        localStorage.setItem('chatapp_view', 'chat');
        // 更新侧边栏高亮
        document.querySelectorAll('#sidebarNav .nav-item').forEach(el => el.classList.remove('active'));
        this.renderRoomList();
        this.renderChatView();
        await this.loadMessages();
        // 通知 WebSocket 加入房间
        if (this.useWebSocket && API.isWsConnected()) {
            API.wsJoinRoom(roomId);
        }
        this.startPolling();
    }

    renderChatView() {
        const room = this.currentRoom;
        document.getElementById('viewContainer').innerHTML = `
        <div class="chat-area">
            <div class="chat-header">
                <div class="room-info"><h3>${escapeHtml(room.name)}</h3><span>${escapeHtml(room.description || '')} · <span id="onlineCount">${room.online_count || 0}</span>人在线</span></div>
                <div class="actions">
                    <button class="btn btn-sm btn-outline" onclick="app.showRedPacketModal()"><span class="btn-icon">🧧</span> <span>发红包</span></button>
                    <button class="btn btn-sm btn-outline" onclick="app.showTransferModal()"><span class="btn-icon">💸</span> <span>转账</span></button>
                    <button class="btn btn-sm btn-outline" onclick="app.toggleMemberPanel()"><span class="btn-icon btn-icon-people"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span> <span>成员</span></button>
                </div>
            </div>
            <div class="chat-messages" id="chatMessages"><div style="text-align:center;color:var(--text-secondary);padding:20px;">加载中...</div></div>
            <div class="chat-input-area">
                <div class="chat-input-toolbar">
                    <button class="tool-btn" title="发红包" onclick="app.showRedPacketModal()">🧧</button>
                    <button class="tool-btn" title="转账" onclick="app.showTransferModal()">💸</button>
                    <button class="tool-btn" title="商城" onclick="app.switchView('shop')">🛒</button>
                </div>
                <div class="chat-input-row">
                    <textarea id="msgInput" rows="1" placeholder="输入消息..." maxlength="500"></textarea>
                    <button class="btn btn-primary" id="sendBtn" onclick="app.handleSendMessage()">发送</button>
                </div>
            </div>
        </div>
        <div class="right-panel" id="memberPanel" style="display:none;">
            <div class="panel-header">成员列表 <span id="memberCount"></span></div>
            <div class="panel-body" id="memberList"></div>
        </div>`;
        const textarea = document.getElementById('msgInput');
        textarea.onkeydown = (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this.handleSendMessage(); } };
        textarea.oninput = () => { textarea.style.height = 'auto'; textarea.style.height = Math.min(textarea.scrollHeight, 120) + 'px'; };
    }

    async loadMessages() {
        if (!this.currentRoom) return;
        try {
            const res = await API.getMessages(this.currentRoom.id);
            this.messages = res.data?.list || [];
            this.renderMessages();
        } catch (e) {}
    }

    renderMessages() {
        const container = document.getElementById('chatMessages');
        if (!container) return;
        if (this.messages.length === 0) { container.innerHTML = '<div style="text-align:center;color:var(--text-secondary);padding:40px;">暂无消息，发送第一条吧 👋</div>'; return; }
        container.innerHTML = this.messages.map(m => this.renderMessageItem(m)).join('');
        container.scrollTop = container.scrollHeight;
    }

    renderMessageItem(m) {
        const isSelf = m.user_id == this.user?.id;
        const msgType = parseInt(m.msg_type);
        if (msgType === 4) return `<div class="message-item message-system"><div class="message-body"><div class="bubble">${escapeHtml(m.content)}</div></div></div>`;
        if (msgType === 2) {
            let extra = {}; try { extra = JSON.parse(m.extra_data || '{}'); } catch(e) {}
            return `<div class="message-item ${isSelf ? 'self' : ''}"><div class="message-avatar">${getInitial(m.nickname)}</div><div class="message-body"><div class="meta">${escapeHtml(m.nickname||'')} · ${formatTime(m.created_at)}</div><div class="bubble message-redpacket" onclick="app.showGrabRedPacket(${extra.packet_id||0})"><div class="rp-icon">🧧</div><div class="rp-greeting">${escapeHtml(m.content||'恭喜发财')}</div><div class="rp-info">红包 · ${extra.total_count||'?'}个</div></div></div></div>`;
        }
        return `<div class="message-item ${isSelf ? 'self' : ''}"><div class="message-avatar">${getInitial(m.nickname)}</div><div class="message-body"><div class="meta">${escapeHtml(m.nickname||'')} · ${formatTime(m.created_at)}</div><div class="bubble">${escapeHtml(m.content)}</div></div></div>`;
    }

    async handleSendMessage() {
        const input = document.getElementById('msgInput');
        const content = input.value.trim();
        if (!content) return;
        const btn = document.getElementById('sendBtn');
        btn.disabled = true;
        try {
            const res = await API.sendMessage(this.currentRoom.id, { content, msg_type: 0 });
            input.value = ''; input.style.height = 'auto';
            if (res.data) {
                // 先检查 WS 是否已经推送了这条消息（避免重复）
                const exists = this.messages.some(m => m.id == res.data.id);
                if (!exists) {
                    this.messages.push(res.data);
                    this.renderMessages();
                }
            }
        } catch (e) { Toast.error(e.message); }
        btn.disabled = false;
    }

    startPolling() {
        this.stopPolling(); // 先清理旧定时器

        // WebSocket 已连接时：仅保留低频轮询作为兜底（30秒同步一次全量消息，防止丢失）
        // WebSocket 未连接时：保持原有 3 秒高频轮询
        const pollInterval = (this.useWebSocket && API.isWsConnected()) ? 30000 : 3000;

        this.pollTimer = setInterval(async () => {
            if (!this.currentRoom || this.currentView !== 'chat') return;
            try {
                const res = await API.getMessages(this.currentRoom.id);
                const newMsgs = res.data?.list || [];
                // 用最后一条消息 ID 判断是否有更新（比 length 更准确）
                const lastNew = newMsgs.length > 0 ? newMsgs[newMsgs.length - 1].id : 0;
                const lastOld = this.messages.length > 0 ? this.messages[this.messages.length - 1].id : 0;
                if (lastNew !== lastOld || newMsgs.length !== this.messages.length) {
                    this.messages = newMsgs;
                    this.renderMessages();
                }
            } catch (e) {}
        }, pollInterval);

        // 心跳：WebSocket 模式下由 WS 自己处理心跳，仅在降级模式下使用 HTTP 心跳
        if (!this.useWebSocket || !API.isWsConnected()) {
            this.heartbeatTimer = setInterval(async () => {
                if (!this.currentRoom) return;
                try { const res = await API.heartbeat(this.currentRoom.id); const el = document.getElementById('onlineCount'); if (el && res.data) el.textContent = res.data.count; } catch (e) {}
            }, 10000);
            if (this.currentRoom) API.heartbeat(this.currentRoom.id).catch(() => {});
        }
    }

    toggleMemberPanel() {
        const panel = document.getElementById('memberPanel');
        if (!panel) return;
        const visible = panel.style.display !== 'none';
        panel.style.display = visible ? 'none' : 'flex';
        if (!visible) this.loadMembers();
    }

    async loadMembers() {
        if (!this.currentRoom) return;
        try {
            const res = await API.getMembers(this.currentRoom.id);
            this.members = res.data || [];
            const countEl = document.getElementById('memberCount');
            if (countEl) countEl.textContent = `(${this.members.length})`;
            const container = document.getElementById('memberList');
            if (!container) return;
            container.innerHTML = this.members.map(m => `<div class="member-item"><div class="avatar">${getInitial(m.nickname)}</div><div class="info"><div class="name">${escapeHtml(m.nickname||'')} ${m.role==1?'<span style="color:var(--warning);font-size:11px;">👑</span>':''}</div><div class="role">${m.role==1?'管理员':'成员'}</div></div><div class="online-dot ${m.is_online?'online':''}"></div></div>`).join('');
        } catch (e) {}
    }

    // ========== 红包弹窗 ==========
    showRedPacketModal() {
        if (!this.currentRoom) { Toast.error('请先进入聊天室'); return; }
        this.showModal('发红包', `
            <div class="input-group"><label>红包金额 (元)</label><input type="number" id="rpAmount" placeholder="0.01 - 200" step="0.01" min="0.01" max="200"></div>
            <div class="input-group"><label>红包个数</label><input type="number" id="rpCount" placeholder="1 - 100" min="1" max="100" value="1"></div>
            <div class="input-group"><label>红包类型</label><div id="rpTypeSelect"></div></div>
            <div class="input-group"><label>祝福语</label><input type="text" id="rpGreeting" placeholder="恭喜发财" maxlength="50"></div>
        `, async () => {
            const amount = parseFloat(document.getElementById('rpAmount').value);
            const count = parseInt(document.getElementById('rpCount').value);
            const type = parseInt(this._rpTypeSelect ? this._rpTypeSelect.getValue() : '0');
            const greeting = document.getElementById('rpGreeting').value || '恭喜发财';
            if (!amount || amount <= 0) { Toast.error('请输入有效金额'); return; }
            if (!count || count < 1) { Toast.error('请输入有效个数'); return; }
            try {
                await API.sendRedPacket({ room_id: this.currentRoom.id, total_amount: amount, total_count: count, type, greeting });
                Toast.success('红包发送成功');
                this.closeModal();
                this.loadMessages();
                this.refreshBalance();
            } catch (e) { Toast.error(e.message); }
        });
        // 初始化自定义 select
        setTimeout(() => {
            const selectContainer = document.getElementById('rpTypeSelect');
            if (selectContainer) {
                this._rpTypeSelect = createCustomSelect(selectContainer, {
                    options: [
                        { value: '0', label: '拼手气红包' },
                        { value: '1', label: '普通红包' },
                    ],
                    value: '0',
                    placeholder: '请选择红包类型',
                });
            }
        }, 50);
    }

    async showGrabRedPacket(packetId) {
        if (!packetId) return;
        try {
            const detail = await API.getRedPacketDetail(packetId);
            const p = detail.data;
            const alreadyGrabbed = p.my_amount !== null;
            const recordsHtml = (p.records && p.records.length > 0)
                ? `<div class="rp-records">${p.records.map(r => `<div class="rp-record-item"><span class="rp-record-name">${escapeHtml(r.nickname||'')} ${r.user_id==p.best_luck_user_id?'🏆':''}</span><span class="rp-record-amount">¥${parseFloat(r.amount).toFixed(2)}</span></div>`).join('')}</div>`
                : '';
            this.showModal('🧧 红包', `
                <div class="redpacket-open">
                    <div class="rp-modal-top">
                        <div class="sender">${escapeHtml(p.sender_name || '')} 的红包</div>
                        <div class="greeting">${escapeHtml(p.greeting || '恭喜发财')}</div>
                        ${!alreadyGrabbed && p.status == 0 ? '<div class="rp-cover" id="grabBtn">🧧</div>' : ''}
                    </div>
                    <div class="rp-modal-body">
                        ${alreadyGrabbed
                            ? `<div class="result">${parseFloat(p.my_amount).toFixed(2)}</div><p style="color:var(--text-secondary);font-size:13px;">你已领取</p>`
                            : (p.status == 0
                                ? '<p style="color:var(--text-secondary);font-size:13px;margin-top:4px;">点击上方红包拆开</p>'
                                : `<p style="color:var(--text-secondary);margin-top:12px;">${p.status == 1 ? '红包已被抢完' : '红包已过期'}</p>`)}
                        <div class="rp-stats">已领取 ${p.received_count}/${p.total_count} 个，共 ¥${parseFloat(p.received_amount).toFixed(2)} / ¥${parseFloat(p.total_amount).toFixed(2)}</div>
                        ${recordsHtml}
                    </div>
                </div>
            `, null);
            if (!alreadyGrabbed && p.status == 0) {
                setTimeout(() => {
                    const grabBtn = document.getElementById('grabBtn');
                    if (grabBtn) grabBtn.onclick = async () => {
                        try {
                            const res = await API.grabRedPacket(packetId);
                            Toast.success(`抢到 ¥${res.data.amount}`);
                            this.closeModal();
                            this.refreshBalance();
                            this.showGrabRedPacket(packetId);
                        } catch (e) { Toast.error(e.message); }
                    };
                }, 100);
            }
        } catch (e) { Toast.error(e.message); }
    }

    // ========== 转账弹窗 ==========
    showTransferModal() {
        this.showModal('转账', `
            <div class="input-group"><label>收款用户名</label><input type="text" id="tfUsername" placeholder="请输入对方用户名" maxlength="20"></div>
            <div class="input-group"><label>转账金额 (元)</label><input type="number" id="tfAmount" placeholder="0.01 - 5000" step="0.01" min="0.01" max="5000"></div>
            <div class="input-group"><label>备注</label><input type="text" id="tfRemark" placeholder="转账备注（可选）" maxlength="100"></div>
        `, async () => {
            const toUsername = document.getElementById('tfUsername').value.trim();
            const amount = parseFloat(document.getElementById('tfAmount').value);
            const remark = document.getElementById('tfRemark').value || '';
            if (!toUsername) { Toast.error('请输入收款用户名'); return; }
            if (!amount || amount <= 0) { Toast.error('请输入有效金额'); return; }
            const ok = await Confirm.confirm(`确认向用户「${toUsername}」转账 ¥${amount.toFixed(2)} 吗？`, '确认转账');
            if (!ok) return;
            try {
                const res = await API.sendTransfer({ to_username: toUsername, amount, remark });
                Toast.success(`转账成功，已转给 ${res.data.to_nickname} ¥${res.data.amount}`);
                this.closeModal();
                this.refreshBalance();
                // 在当前聊天室发送一条转账消息
                if (this.currentRoom && this.currentView === 'chat') {
                    try {
                        const transferMsg = `💸 向 ${res.data.to_nickname} 转账 ¥${res.data.amount}${remark ? '（' + remark + '）' : ''}`;
                        await API.sendMessage(this.currentRoom.id, { content: transferMsg, msg_type: 0 });
                        this.loadMessages();
                    } catch (e2) { /* 转账消息发送失败不影响主流程 */ }
                }
            } catch (e) { Toast.error(e.message); }
        });
    }

    // ========== 商城视图 ==========
    async showShopView() {
        document.getElementById('viewContainer').innerHTML = `<div class="page-container"><div class="page-title">🛒 商城</div><div class="shop-grid" id="shopGrid"><div style="text-align:center;color:var(--text-secondary);padding:40px;">加载中...</div></div></div>`;
        try {
            const res = await API.getShopItems();
            const items = res.data || [];
            const grid = document.getElementById('shopGrid');
            if (items.length === 0) { grid.innerHTML = '<div style="text-align:center;color:var(--text-secondary);padding:40px;">暂无商品</div>'; return; }
            grid.innerHTML = items.map(item => {
                const itemName = item.name || '';
                const isVip = itemName.includes('VIP') || itemName.includes('会员');
                const isLucky = itemName.includes('幸运') || itemName.includes('礼包');
                let shopIcon = '🎁';
                let bgStyle = 'background:linear-gradient(135deg, var(--primary-light), var(--primary));';
                let btnClass = 'btn-primary';
                let btnText = '立即购买';
                if (isVip) {
                    shopIcon = '💳';
                    bgStyle = 'background:linear-gradient(135deg,#D69E2E,#B7791F);';
                    btnClass = 'btn-vip';
                    btnText = '💳 开通VIP';
                } else if (isLucky) {
                    shopIcon = '🎁';
                    bgStyle = 'background:linear-gradient(135deg,#E53E3E,#C53030);';
                    btnText = '🎁 立即抽奖';
                }
                return `
                <div class="shop-card${isVip ? ' shop-card-vip' : ''}">
                    <div class="image" style="${bgStyle}">${item.image ? `<img src="${escapeHtml(item.image)}" style="width:100%;height:100%;object-fit:cover;" alt="">` : shopIcon}</div>
                    <div class="info">
                        <h4>${escapeHtml(item.name)}${isVip ? ' <span style="background:#D69E2E;color:#fff;font-size:11px;padding:2px 6px;border-radius:4px;margin-left:4px;">VIP</span>' : ''}</h4>
                        <div class="desc">${escapeHtml(item.description || '暂无描述')}</div>
                        <div class="price-row">
                            <span class="price">${parseFloat(item.price).toFixed(2)}</span>
                            <span class="stock">${item.stock == -1 ? '库存充足' : `剩余 ${item.stock}`}</span>
                        </div>
                        <button class="btn ${btnClass} btn-block" onclick="app.handleBuy(${item.id}, '${escapeHtml(item.name)}', ${item.price})">${btnText}</button>
                    </div>
                </div>`;
            }).join('');
        } catch (e) { Toast.error(e.message); }
    }

    async handleBuy(itemId, name, price) {
        const isVip = name.includes('VIP') || name.includes('会员');
        const isLucky = name.includes('幸运') || name.includes('礼包');
        const confirmMsg = isLucky
            ? `确认购买「${name}」？\n价格: ¥${parseFloat(price).toFixed(2)}\n购买后将随机获得1-50元余额奖励`
            : (isVip
                ? `确认开通「${name}」？\n价格: ¥${parseFloat(price).toFixed(2)}\n开通后享受VIP专属标识`
                : `确认购买「${name}」？\n价格: ¥${parseFloat(price).toFixed(2)}`);
        const ok = await Confirm.confirm(confirmMsg, isVip ? '开通VIP' : '确认购买');
        if (!ok) return;
        try {
            const res = await API.buyItem({ item_id: itemId, quantity: 1 });
            this.refreshBalance();
            if (isLucky && res.data.lucky_amount !== undefined) {
                // 幸运礼包：显示兑换结果弹窗
                const luckyAmount = parseFloat(res.data.lucky_amount).toFixed(2);
                this.showModal('🎰 幸运礼包', `
                    <div style="text-align:center;padding:20px 0;">
                        <div style="font-size:64px;margin-bottom:16px;animation:emptyFloat 2s ease-in-out infinite;">🎉</div>
                        <div style="font-size:14px;color:var(--text-secondary);margin-bottom:12px;">恭喜你获得</div>
                        <div style="font-size:42px;font-weight:700;color:var(--danger);margin-bottom:8px;">¥${luckyAmount}</div>
                        <div style="font-size:13px;color:var(--text-secondary);">奖励已自动充入您的账户余额</div>
                        <div style="margin-top:16px;padding:12px;background:var(--bg);border-radius:var(--radius-sm);font-size:13px;color:var(--text-secondary);">当前余额: ¥${res.data.balance}</div>
                    </div>
                `, null);
            } else if (isVip) {
                // VIP：更新用户本地信息
                if (this.user) {
                    this.user.is_vip = true;
                    API.setUser(this.user);
                }
                this.updateVipBadge();
                Toast.success('🎉 VIP开通成功！享受专属特权');
            } else {
                Toast.success(`购买成功！余额: ¥${res.data.balance}`);
            }
            // 刷新商城（更新库存）
            if (this.currentView === 'shop') this.showShopView();
        } catch (e) { Toast.error(e.message); }
    }

    updateVipBadge() {
        const nameEl = document.querySelector('.sidebar-footer .user-info .name');
        if (nameEl && this.user?.is_vip && !nameEl.querySelector('.vip-badge')) {
            nameEl.innerHTML = `${escapeHtml(this.user.nickname || '')} <span class="vip-badge">VIP</span>`;
        }
    }

    // ========== 钱包视图 ==========
    async showWalletView() {
        document.getElementById('viewContainer').innerHTML = `
        <div class="page-container">
            <div class="wallet-header">
                <div class="label">账户余额</div>
                <div class="amount" id="walletAmount">--</div>
            </div>
            <div class="card">
                <div style="padding:16px 20px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
                    <strong>交易记录</strong>
                    <div id="txTypeFilterWrap" style="width:160px;"></div>
                </div>
                <div class="transaction-list" id="txList"><div style="text-align:center;padding:40px;color:var(--text-secondary);">加载中...</div></div>
                <div style="padding:16px;text-align:center;" id="txPagination"></div>
            </div>
        </div>`;
        try { const balRes = await API.getBalance(); document.getElementById('walletAmount').textContent = parseFloat(balRes.data?.balance || 0).toFixed(2); } catch (e) {}
        // 初始化自定义 select
        this._txTypeSelect = createCustomSelect(document.getElementById('txTypeFilterWrap'), {
            options: [
                { value: '', label: '全部' },
                { value: '1', label: '充值' },
                { value: '2', label: '红包发出' },
                { value: '3', label: '红包收入' },
                { value: '4', label: '转账发出' },
                { value: '5', label: '转账收入' },
                { value: '6', label: '购买' },
                { value: '7', label: '管理员调整' },
            ],
            value: '',
            placeholder: '全部',
            onChange: () => this.loadTransactions(1),
        });
        this.loadTransactions(1);
    }

    async loadTransactions(page) {
        const type = this._txTypeSelect ? this._txTypeSelect.getValue() : '';
        try {
            const res = await API.getTransactions(page, type);
            const data = res.data;
            const container = document.getElementById('txList');
            if (!data?.list?.length) { container.innerHTML = '<div style="text-align:center;padding:40px;color:var(--text-secondary);">暂无记录</div>'; return; }
            const typeIcons = { 1: '💰', 2: '🧧', 3: '🧧', 4: '💸', 5: '💸', 6: '🛒', 7: '⚙️' };
            container.innerHTML = data.list.map(t => {
                const isIncome = parseFloat(t.amount) > 0;
                return `<div class="transaction-item"><div class="icon-wrap ${isIncome ? 'income' : 'expense'}">${typeIcons[t.type] || '💰'}</div><div class="detail"><div class="desc">${escapeHtml(t.description)}</div><div class="time">${formatTime(t.created_at)}</div></div><div class="amount-col ${isIncome ? 'positive' : 'negative'}">${isIncome ? '+' : ''}${parseFloat(t.amount).toFixed(2)}</div></div>`;
            }).join('');
            const pg = document.getElementById('txPagination');
            if (data.total_pages > 1) {
                pg.innerHTML = `<span style="color:var(--text-secondary);font-size:13px;">第 ${data.page}/${data.total_pages} 页</span> ${data.page > 1 ? `<button class="btn btn-sm btn-outline" onclick="app.loadTransactions(${data.page-1})">上一页</button>` : ''} ${data.page < data.total_pages ? `<button class="btn btn-sm btn-outline" onclick="app.loadTransactions(${data.page+1})">下一页</button>` : ''}`;
            }
        } catch (e) { Toast.error(e.message); }
    }

    // ========== 充值视图 ==========
    async showRechargeView() {
        document.getElementById('viewContainer').innerHTML = `
        <div class="page-container">
            <div class="page-title">💳 账户充值</div>
            <div class="recharge-container">
                <!-- 二维码充值 -->
                <div class="card recharge-card">
                    <div class="recharge-header">
                        <span class="icon">📱</span>
                        <h3>扫码充值</h3>
                    </div>
                    <div class="recharge-body">
                        <div class="input-group">
                            <label>充值金额（元）</label>
                            <input type="number" id="qrAmount" placeholder="请输入充值金额" step="0.01" min="0.01">
                        </div>
                        <div class="quick-amounts">
                            <button class="amount-btn" onclick="app.setQrAmount(10)">¥10</button>
                            <button class="amount-btn" onclick="app.setQrAmount(50)">¥50</button>
                            <button class="amount-btn" onclick="app.setQrAmount(100)">¥100</button>
                            <button class="amount-btn" onclick="app.setQrAmount(200)">¥200</button>
                            <button class="amount-btn" onclick="app.setQrAmount(500)">¥500</button>
                        </div>
                        <button class="btn btn-primary btn-block" onclick="app.generateQrCode()">生成支付二维码</button>
                    </div>
                </div>

                <!-- 兑换码充值 -->
                <div class="card recharge-card">
                    <div class="recharge-header">
                        <span class="icon">🎫</span>
                        <h3>兑换码充值</h3>
                    </div>
                    <div class="recharge-body">
                        <div class="input-group">
                            <label>兑换码</label>
                            <input type="text" id="redeemCode" placeholder="请输入兑换码" maxlength="32" style="text-transform:uppercase;">
                        </div>
                        <p class="recharge-tip">💡 提示：兑换码区分大小写，请输入正确的兑换码</p>
                        <button class="btn btn-primary btn-block" onclick="app.redeemRechargeCard()">立即兑换</button>
                    </div>
                </div>
            </div>

            <!-- 充值记录 -->
            <div class="card" style="margin-top:20px;">
                <div style="padding:16px 20px;border-bottom:1px solid var(--border);">
                    <strong>📋 充值记录</strong>
                </div>
                <div class="transaction-list" id="rechargeList"><div style="text-align:center;padding:40px;color:var(--text-secondary);">加载中...</div></div>
                <div style="padding:16px;text-align:center;" id="rechargePagination"></div>
            </div>
        </div>`;

        this.loadRechargeRecords(1);
    }

    setQrAmount(amount) {
        document.getElementById('qrAmount').value = amount;
    }

    async generateQrCode() {
        const amount = parseFloat(document.getElementById('qrAmount').value);
        if (!amount || amount <= 0) {
            Toast.error('请输入有效的充值金额');
            return;
        }

        try {
            const res = await API.getRechargeQrCode(amount);
            const data = res.data;

            this.showModal('扫码支付', `
                <div style="text-align:center;padding:20px;">
                    <div style="font-size:14px;color:var(--text-secondary);margin-bottom:16px;">
                        订单金额: <strong style="font-size:24px;color:var(--danger);">¥${parseFloat(data.amount).toFixed(2)}</strong>
                    </div>
                    <div style="background:#fff;padding:16px;border-radius:8px;display:inline-block;margin-bottom:16px;">
                        <div style="width:200px;height:200px;background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);display:flex;align-items:center;justify-content:center;color:#fff;font-size:14px;text-align:center;padding:20px;">
                            <div>
                                <div style="font-size:48px;margin-bottom:8px;">📱</div>
                                <div>模拟二维码</div>
                                <div style="font-size:12px;opacity:0.8;margin-top:8px;">${data.order_no}</div>
                            </div>
                        </div>
                    </div>
                    <p style="color:var(--text-secondary);font-size:13px;">请使用支付宝/微信扫描二维码</p>
                    <p style="color:var(--warning);font-size:12px;margin-top:8px;">⏰ 有效期至: ${new Date(data.expire_at).toLocaleString('zh-CN')}</p>
                    <div style="margin-top:16px;padding:12px;background:var(--bg);border-radius:8px;">
                        <p style="font-size:12px;color:var(--text-secondary);margin-bottom:8px;">💡 测试环境：点击下方按钮模拟支付成功</p>
                        <button class="btn btn-success" onclick="app.mockPay('${data.order_no}')">模拟支付成功</button>
                    </div>
                </div>
            `, null);
        } catch (e) {
            Toast.error(e.message);
        }
    }

    async mockPay(orderNo) {
        try {
            const res = await API.mockPayCallback(orderNo);
            Toast.success(`充值成功！金额: ¥${res.data.amount}`);
            this.closeModal();
            this.refreshBalance();
            this.loadRechargeRecords(1);
        } catch (e) {
            Toast.error(e.message);
        }
    }

    async redeemRechargeCard() {
        const code = document.getElementById('redeemCode').value.trim();
        if (!code) {
            Toast.error('请输入兑换码');
            return;
        }

        try {
            const res = await API.redeemCard(code);
            Toast.success(`兑换成功！充值金额: ¥${res.data.amount}`);
            document.getElementById('redeemCode').value = '';
            this.refreshBalance();
            this.loadRechargeRecords(1);
        } catch (e) {
            Toast.error(e.message);
        }
    }

    async loadRechargeRecords(page) {
        try {
            const res = await API.getRechargeRecords(page);
            const data = res.data;
            const container = document.getElementById('rechargeList');

            if (!data?.list?.length) {
                container.innerHTML = '<div style="text-align:center;padding:40px;color:var(--text-secondary);">暂无充值记录</div>';
                document.getElementById('rechargePagination').innerHTML = '';
                return;
            }

            const typeLabels = { 1: '充值卡', 2: '二维码' };
            const statusLabels = { 0: '失败', 1: '成功', 2: '待支付' };
            const statusClasses = { 0: 'danger', 1: 'success', 2: 'warning' };

            container.innerHTML = data.list.map(r => {
                const isSuccess = r.status == 1;
                return `<div class="transaction-item">
                    <div class="icon-wrap ${isSuccess ? 'income' : 'expense'}">💳</div>
                    <div class="detail">
                        <div class="desc">${typeLabels[r.type] || '充值'} ${r.card_code ? '(' + r.card_code + ')' : ''}</div>
                        <div class="time">${formatTime(r.created_at)} · <span class="badge badge-${statusClasses[r.status]}">${statusLabels[r.status]}</span></div>
                    </div>
                    <div class="amount-col ${isSuccess ? 'positive' : 'negative'}">${isSuccess ? '+' : ''}${parseFloat(r.amount).toFixed(2)}</div>
                </div>`;
            }).join('');

            const pg = document.getElementById('rechargePagination');
            if (data.total_pages > 1) {
                pg.innerHTML = `<span style="color:var(--text-secondary);font-size:13px;">第 ${data.page}/${data.total_pages} 页</span>
                    ${data.page > 1 ? `<button class="btn btn-sm btn-outline" onclick="app.loadRechargeRecords(${data.page-1})">上一页</button>` : ''}
                    ${data.page < data.total_pages ? `<button class="btn btn-sm btn-outline" onclick="app.loadRechargeRecords(${data.page+1})">下一页</button>` : ''}`;
            } else {
                pg.innerHTML = '';
            }
        } catch (e) {
            Toast.error(e.message);
        }
    }

    // ========== 订单视图 ==========
    async showOrdersView() {
        document.getElementById('viewContainer').innerHTML = `<div class="page-container" style="display:flex;flex-direction:column;"><div class="page-title">📋 我的订单</div><div class="card" style="flex:1;display:flex;flex-direction:column;"><div class="transaction-list" id="orderList" style="flex:1;display:flex;flex-direction:column;"><div style="text-align:center;padding:40px;color:var(--text-secondary);">加载中...</div></div><div style="padding:16px;text-align:center;" id="orderPagination"></div></div></div>`;
        this.loadOrders(1);
    }

    async loadOrders(page) {
        try {
            const res = await API.getOrders(page);
            const data = res.data;
            const container = document.getElementById('orderList');
            if (!data?.list?.length) { container.innerHTML = '<div class="empty-state"><div class="empty-icon">📋</div><div class="empty-title">暂无订单</div><div class="empty-desc">您还没有购买过商品，去商城逛逛吧</div></div>'; return; }
            container.innerHTML = data.list.map(o => `<div class="transaction-item"><div class="icon-wrap expense">🛒</div><div class="detail"><div class="desc">${escapeHtml(o.item_name||'商品')} x${o.quantity}</div><div class="time">订单号: ${o.order_no} · ${formatTime(o.created_at)}</div></div><div class="amount-col negative">-¥${parseFloat(o.total_price).toFixed(2)}</div></div>`).join('');
            const pg = document.getElementById('orderPagination');
            if (data.total_pages > 1) {
                pg.innerHTML = `<span style="color:var(--text-secondary);font-size:13px;">第 ${data.page}/${data.total_pages} 页</span> ${data.page > 1 ? `<button class="btn btn-sm btn-outline" onclick="app.loadOrders(${data.page-1})">上一页</button>` : ''} ${data.page < data.total_pages ? `<button class="btn btn-sm btn-outline" onclick="app.loadOrders(${data.page+1})">下一页</button>` : ''}`;
            }
        } catch (e) { Toast.error(e.message); }
    }

    // ========== 通用弹窗 ==========
    showModal(title, bodyHtml, onConfirm) {
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.id = 'modalOverlay';
        overlay.innerHTML = `<div class="modal"><div class="modal-header"><h3>${title}</h3><button class="modal-close" onclick="app.closeModal()">✕</button></div><div class="modal-body">${bodyHtml}</div>${onConfirm ? '<div class="modal-footer"><button class="btn btn-outline" onclick="app.closeModal()">取消</button><button class="btn btn-primary" id="modalConfirmBtn">确认</button></div>' : '<div class="modal-footer"><button class="btn btn-primary" onclick="app.closeModal()">关闭</button></div>'}</div>`;
        document.body.appendChild(overlay);
        overlay.onclick = (e) => { if (e.target === overlay) this.closeModal(); };
        if (onConfirm) {
            document.getElementById('modalConfirmBtn').onclick = async () => {
                const btn = document.getElementById('modalConfirmBtn');
                btn.disabled = true; btn.innerHTML = '<span class="loading-spinner"></span>';
                await onConfirm();
                btn.disabled = false; btn.textContent = '确认';
            };
        }
    }

    closeModal() { const o = document.getElementById('modalOverlay'); if (o) o.remove(); }

    async refreshBalance() {
        try {
            const res = await API.getBalance();
            const bal = res.data?.balance || '0.00';
            const el = document.getElementById('sidebarBalance');
            if (el) el.textContent = bal;
            if (this.user) { this.user.balance = bal; API.setUser(this.user); }
        } catch (e) {}
    }

    async handleLogout() {
        const ok = await Confirm.confirm('确定要退出登录吗？', '退出确认');
        if (!ok) return;
        try { await API.logout(); } catch (e) {}
        API.clearToken(); // 内部会断开 WebSocket
        this.user = null;
        this.currentRoom = null;
        this.stopPolling();
        localStorage.removeItem('chatapp_view');
        localStorage.removeItem('chatapp_room');
        Toast.success('已退出登录');
        this.showAuth();
    }
}

// 启动应用
const app = new ChatApp();
window.app = app;
document.addEventListener('DOMContentLoaded', () => app.init());
