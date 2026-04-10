/**
 * 聊天室 API 客户端
 */

/**
 * MD5 哈希（轻量实现，用于 API 签名）
 */
function md5(string) {
    function md5cycle(x, k) {
        var a = x[0], b = x[1], c = x[2], d = x[3];
        a = ff(a, b, c, d, k[0], 7, -680876936); d = ff(d, a, b, c, k[1], 12, -389564586);
        c = ff(c, d, a, b, k[2], 17, 606105819); b = ff(b, c, d, a, k[3], 22, -1044525330);
        a = ff(a, b, c, d, k[4], 7, -176418897); d = ff(d, a, b, c, k[5], 12, 1200080426);
        c = ff(c, d, a, b, k[6], 17, -1473231341); b = ff(b, c, d, a, k[7], 22, -45705983);
        a = ff(a, b, c, d, k[8], 7, 1770035416); d = ff(d, a, b, c, k[9], 12, -1958414417);
        c = ff(c, d, a, b, k[10], 17, -42063); b = ff(b, c, d, a, k[11], 22, -1990404162);
        a = ff(a, b, c, d, k[12], 7, 1804603682); d = ff(d, a, b, c, k[13], 12, -40341101);
        c = ff(c, d, a, b, k[14], 17, -1502002290); b = ff(b, c, d, a, k[15], 22, 1236535329);
        a = gg(a, b, c, d, k[1], 5, -165796510); d = gg(d, a, b, c, k[6], 9, -1069501632);
        c = gg(c, d, a, b, k[11], 14, 643717713); b = gg(b, c, d, a, k[0], 20, -373897302);
        a = gg(a, b, c, d, k[5], 5, -701558691); d = gg(d, a, b, c, k[10], 9, 38016083);
        c = gg(c, d, a, b, k[15], 14, -660478335); b = gg(b, c, d, a, k[4], 20, -405537848);
        a = gg(a, b, c, d, k[9], 5, 568446438); d = gg(d, a, b, c, k[14], 9, -1019803690);
        c = gg(c, d, a, b, k[3], 14, -187363961); b = gg(b, c, d, a, k[8], 20, 1163531501);
        a = gg(a, b, c, d, k[13], 5, -1444681467); d = gg(d, a, b, c, k[2], 9, -51403784);
        c = gg(c, d, a, b, k[7], 14, 1735328473); b = gg(b, c, d, a, k[12], 20, -1926607734);
        a = hh(a, b, c, d, k[5], 4, -378558); d = hh(d, a, b, c, k[8], 11, -2022574463);
        c = hh(c, d, a, b, k[11], 16, 1839030562); b = hh(b, c, d, a, k[14], 23, -35309556);
        a = hh(a, b, c, d, k[1], 4, -1530992060); d = hh(d, a, b, c, k[4], 11, 1272893353);
        c = hh(c, d, a, b, k[7], 16, -155497632); b = hh(b, c, d, a, k[10], 23, -1094730640);
        a = hh(a, b, c, d, k[13], 4, 681279174); d = hh(d, a, b, c, k[0], 11, -358537222);
        c = hh(c, d, a, b, k[3], 16, -722521979); b = hh(b, c, d, a, k[6], 23, 76029189);
        a = hh(a, b, c, d, k[9], 4, -640364487); d = hh(d, a, b, c, k[12], 11, -421815835);
        c = hh(c, d, a, b, k[15], 16, 530742520); b = hh(b, c, d, a, k[2], 23, -995338651);
        a = ii(a, b, c, d, k[0], 6, -198630844); d = ii(d, a, b, c, k[7], 10, 1126891415);
        c = ii(c, d, a, b, k[14], 15, -1416354905); b = ii(b, c, d, a, k[5], 21, -57434055);
        a = ii(a, b, c, d, k[12], 6, 1700485571); d = ii(d, a, b, c, k[3], 10, -1894986606);
        c = ii(c, d, a, b, k[10], 15, -1051523); b = ii(b, c, d, a, k[1], 21, -2054922799);
        a = ii(a, b, c, d, k[8], 6, 1873313359); d = ii(d, a, b, c, k[15], 10, -30611744);
        c = ii(c, d, a, b, k[14 - 12], 15, -1560198380); b = ii(b, c, d, a, k[9], 21, 1309151649);
        a = ii(a, b, c, d, k[6], 6, -145523070); d = ii(d, a, b, c, k[13], 10, -1120210379);
        c = ii(c, d, a, b, k[4], 15, 718787259); b = ii(b, c, d, a, k[11], 21, -343485551);
        x[0] = add32(a, x[0]); x[1] = add32(b, x[1]); x[2] = add32(c, x[2]); x[3] = add32(d, x[3]);
    }
    function cmn(q, a, b, x, s, t) { a = add32(add32(a, q), add32(x, t)); return add32((a << s) | (a >>> (32 - s)), b); }
    function ff(a, b, c, d, x, s, t) { return cmn((b & c) | ((~b) & d), a, b, x, s, t); }
    function gg(a, b, c, d, x, s, t) { return cmn((b & d) | (c & (~d)), a, b, x, s, t); }
    function hh(a, b, c, d, x, s, t) { return cmn(b ^ c ^ d, a, b, x, s, t); }
    function ii(a, b, c, d, x, s, t) { return cmn(c ^ (b | (~d)), a, b, x, s, t); }
    function md51(s) {
        var n = s.length, state = [1732584193, -271733879, -1732584194, 271733878], i;
        for (i = 64; i <= n; i += 64) { md5cycle(state, md5blk(s.substring(i - 64, i))); }
        s = s.substring(i - 64);
        var tail = [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0];
        for (i = 0; i < s.length; i++) tail[i >> 2] |= s.charCodeAt(i) << ((i % 4) << 3);
        tail[i >> 2] |= 0x80 << ((i % 4) << 3);
        if (i > 55) { md5cycle(state, tail); tail = [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0]; }
        tail[14] = n * 8;
        md5cycle(state, tail);
        return state;
    }
    function md5blk(s) {
        var md5blks = [], i;
        for (i = 0; i < 64; i += 4) { md5blks[i >> 2] = s.charCodeAt(i) + (s.charCodeAt(i+1) << 8) + (s.charCodeAt(i+2) << 16) + (s.charCodeAt(i+3) << 24); }
        return md5blks;
    }
    var hex_chr = '0123456789abcdef'.split('');
    function rhex(n) { var s = '', j = 0; for (; j < 4; j++) s += hex_chr[(n >> (j * 8 + 4)) & 0x0F] + hex_chr[(n >> (j * 8)) & 0x0F]; return s; }
    function hex(x) { for (var i = 0; i < x.length; i++) x[i] = rhex(x[i]); return x.join(''); }
    function add32(a, b) { return (a + b) & 0xFFFFFFFF; }
    if (hex(md51('hello')) !== '5d41402abc4b2a76b9719d911017c592') {
        add32 = function(x, y) { var lsw = (x & 0xFFFF) + (y & 0xFFFF), msw = (x >> 16) + (y >> 16) + (lsw >> 16); return (msw << 16) | (lsw & 0xFFFF); };
    }
    return hex(md51(string));
}

/**
 * 使用 RSA-OAEP 公钥加密字符串（用于登录/注册密码加密传输）
 * @param {string} pem - PEM 格式公钥
 * @param {string} plaintext - 明文
 * @returns {Promise<string>} Base64 密文
 */
async function rsaEncrypt(pem, plaintext) {
    const pemContents = pem
        .replace(/-----BEGIN PUBLIC KEY-----/g, '')
        .replace(/-----END PUBLIC KEY-----/g, '')
        .replace(/\s/g, '');
    const binary = atob(pemContents);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    const key = await crypto.subtle.importKey(
        'spki',
        bytes.buffer,
        { name: 'RSA-OAEP', hash: 'SHA-1' },
        false,
        ['encrypt']
    );
    const encrypted = await crypto.subtle.encrypt(
        { name: 'RSA-OAEP' },
        key,
        new TextEncoder().encode(plaintext)
    );
    const arr = new Uint8Array(encrypted);
    let base64 = '';
    for (let i = 0; i < arr.length; i++) base64 += String.fromCharCode(arr[i]);
    return btoa(base64);
}

const API = {
    baseUrl: '',
    token: localStorage.getItem('chat_token') || '',

    // ========== WebSocket 相关 ==========
    ws: null,
    wsReconnectTimer: null,
    wsReconnectAttempts: 0,
    wsMaxReconnectAttempts: 10,
    wsReconnectBaseDelay: 1000,
    wsReconnectMaxDelay: 30000,
    wsHeartbeatTimer: null,
    wsConnected: false,
    wsMessageHandler: null, // 外部消息回调

    getWsUrl() {
        const protocol = location.protocol === 'https:' ? 'wss:' : 'ws:';
        return `${protocol}//${location.host}/ws?token=${encodeURIComponent(this.token)}`;
    },

    connectWebSocket(onMessage) {
        if (this.ws && (this.ws.readyState === WebSocket.CONNECTING || this.ws.readyState === WebSocket.OPEN)) {
            return; // 已连接或正在连接
        }
        if (!this.token) return;

        this.wsMessageHandler = onMessage || this.wsMessageHandler;
        this.wsConnected = false;

        try {
            this.ws = new WebSocket(this.getWsUrl());
        } catch (e) {
            console.warn('[WS] 创建连接失败:', e.message);
            this.scheduleReconnect();
            return;
        }

        this.ws.onopen = () => {
            console.log('[WS] 已连接');
            this.wsConnected = true;
            this.wsReconnectAttempts = 0;
            // 启动心跳
            this.startWsHeartbeat();
        };

        this.ws.onmessage = (event) => {
            try {
                const msg = JSON.parse(event.data);
                if (msg.type === 'pong' || msg.type === 'heartbeat_ack') {
                    // 心跳响应 — 更新在线人数
                    if (msg.data?.online_count !== undefined && this.wsMessageHandler) {
                        this.wsMessageHandler(msg);
                    }
                    return;
                }
                if (this.wsMessageHandler) {
                    this.wsMessageHandler(msg);
                }
            } catch (e) {}
        };

        this.ws.onclose = (event) => {
            console.log('[WS] 连接关闭:', event.code, event.reason);
            this.wsConnected = false;
            this.stopWsHeartbeat();
            if (event.code !== 4001 && this.token) {
                this.scheduleReconnect();
            }
        };

        this.ws.onerror = () => {
            console.warn('[WS] 连接错误');
        };
    },

    disconnectWebSocket() {
        this.wsConnected = false;
        this.stopWsHeartbeat();
        if (this.wsReconnectTimer) {
            clearTimeout(this.wsReconnectTimer);
            this.wsReconnectTimer = null;
        }
        this.wsReconnectAttempts = 0;
        if (this.ws) {
            this.ws.onclose = null; // 防止触发重连
            this.ws.close();
            this.ws = null;
        }
    },

    scheduleReconnect() {
        if (this.wsReconnectAttempts >= this.wsMaxReconnectAttempts) {
            console.warn('[WS] 达到最大重连次数，停止重连');
            return;
        }
        // 指数退避 + 随机抖动：delay = min(base * 2^attempts, maxDelay) + jitter
        const exponentialDelay = this.wsReconnectBaseDelay * Math.pow(2, this.wsReconnectAttempts);
        const cappedDelay = Math.min(exponentialDelay, this.wsReconnectMaxDelay);
        const jitter = Math.random() * cappedDelay * 0.3; // 0~30% 随机抖动
        const delay = Math.round(cappedDelay + jitter);
        console.log(`[WS] 将在 ${(delay / 1000).toFixed(1)}s 后进行第 ${this.wsReconnectAttempts + 1} 次重连`);
        this.wsReconnectTimer = setTimeout(() => {
            this.wsReconnectAttempts++;
            this.connectWebSocket();
        }, delay);
    },

    startWsHeartbeat() {
        this.stopWsHeartbeat();
        this.wsHeartbeatTimer = setInterval(() => {
            if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                this.ws.send(JSON.stringify({ type: 'heartbeat' }));
            }
        }, 25000);
    },

    stopWsHeartbeat() {
        if (this.wsHeartbeatTimer) {
            clearInterval(this.wsHeartbeatTimer);
            this.wsHeartbeatTimer = null;
        }
    },

    wsSend(data) {
        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
            this.ws.send(typeof data === 'string' ? data : JSON.stringify(data));
            return true;
        }
        return false;
    },

    wsJoinRoom(roomId) {
        return this.wsSend({ type: 'join_room', room_id: roomId });
    },

    isWsConnected() {
        return this.wsConnected && this.ws && this.ws.readyState === WebSocket.OPEN;
    },
    // ========== END WebSocket ==========

    setToken(token) {
        this.token = token;
        localStorage.setItem('chat_token', token);
    },

    clearToken() {
        this.token = '';
        localStorage.removeItem('chat_token');
        localStorage.removeItem('chat_user');
        this.disconnectWebSocket();
    },

    getUser() {
        try {
            return JSON.parse(localStorage.getItem('chat_user') || 'null');
        } catch { return null; }
    },

    setUser(user) {
        localStorage.setItem('chat_user', JSON.stringify(user));
    },

    async request(method, url, data = null) {
        const headers = { 'Content-Type': 'application/json' };
        if (this.token) {
            headers['Authorization'] = 'Bearer ' + this.token;
        }
        // 签名
        const timestamp = Math.floor(Date.now() / 1000).toString();
        const signKey = 'ChatRoom2024SecretKey_X7m9Pq';
        const token = this.token || '';
        headers['X-Timestamp'] = timestamp;
        headers['X-Sign'] = md5(timestamp + token + signKey);

        const opts = { method, headers };
        if (data && (method === 'POST' || method === 'PUT')) {
            opts.body = JSON.stringify(data);
        }
        if (method === 'GET' && data) {
            const qs = new URLSearchParams(data).toString();
            url += (url.includes('?') ? '&' : '?') + qs;
        }

        try {
            const resp = await fetch(this.baseUrl + url, opts);
            const json = await resp.json();
            if (resp.status === 401) {
                this.clearToken();
                window.app && window.app.showAuth();
                throw new Error(json.message || '请先登录');
            }
            if (resp.status === 403) {
                const msg = json.message || '请求被拒绝，请检查系统时间或重新登录';
                if (window.app && this.token) {
                    this.clearToken();
                    window.app.showAuth();
                }
                throw new Error(msg);
            }
            if (json.code >= 400) {
                throw new Error(json.message || '请求失败');
            }
            return json;
        } catch (e) {
            if (e.message === 'Failed to fetch') {
                throw new Error('网络连接失败');
            }
            throw e;
        }
    },

    // Auth
    getPublicKey: () => API.request('GET', '/api/auth/public-key'),
    login: (data) => API.request('POST', '/api/auth/login', data),
    register: (data) => API.request('POST', '/api/auth/register', data),
    logout: () => API.request('POST', '/api/auth/logout'),
    getProfile: () => API.request('GET', '/api/auth/profile'),
    updateProfile: (data) => API.request('PUT', '/api/auth/profile', data),

    // Chat
    getRooms: () => API.request('GET', '/api/chat/rooms'),
    createRoom: (data) => API.request('POST', '/api/chat/rooms', data),
    getMessages: (roomId, page = 1) => API.request('GET', `/api/chat/rooms/${roomId}/messages`, { page, per_page: 50 }),
    sendMessage: (roomId, data) => API.request('POST', `/api/chat/rooms/${roomId}/messages`, data),
    getMembers: (roomId) => API.request('GET', `/api/chat/rooms/${roomId}/members`),
    joinRoom: (roomId) => API.request('POST', `/api/chat/rooms/${roomId}/join`),
    leaveRoom: (roomId) => API.request('POST', `/api/chat/rooms/${roomId}/leave`),
    heartbeat: (roomId) => API.request('GET', `/api/chat/rooms/${roomId}/online`),

    // Red Packet
    sendRedPacket: (data) => API.request('POST', '/api/redpacket/send', data),
    grabRedPacket: (id) => API.request('POST', `/api/redpacket/grab/${id}`),
    getRedPacketDetail: (id) => API.request('GET', `/api/redpacket/${id}/detail`),

    // Transfer
    sendTransfer: (data) => API.request('POST', '/api/transfer/send', data),
    getTransferRecords: (page = 1) => API.request('GET', '/api/transfer/records', { page }),

    // Shop
    getShopItems: () => API.request('GET', '/api/shop/items'),
    buyItem: (data) => API.request('POST', '/api/shop/buy', data),
    getOrders: (page = 1) => API.request('GET', '/api/shop/orders', { page }),

    // Announcement
    getAnnouncements: () => API.request('GET', '/api/announcement/list'),

    // Wallet
    getBalance: () => API.request('GET', '/api/wallet/balance'),
    getTransactions: (page = 1, type = '') => API.request('GET', '/api/wallet/transactions', { page, type }),

    // Recharge
    createQrRecharge: (amount) => API.request('POST', '/api/recharge/qrcode', { amount }),
    checkRechargeOrder: (orderNo) => API.request('GET', `/api/recharge/check/${orderNo}`),
    simulatePay: (orderNo) => API.request('POST', `/api/recharge/simulate-pay/${orderNo}`),
    redeemCard: (code) => API.request('POST', '/api/recharge/redeem', { code }),
    getRechargeOrders: (page = 1) => API.request('GET', '/api/recharge/orders', { page }),

    // Admin Recharge Cards
    adminGetRechargeCards: (params = {}) => API.request('GET', '/api/admin/recharge-cards', params),
    adminGenerateRechargeCards: (data) => API.request('POST', '/api/admin/recharge-cards/generate', data),
    adminDeleteRechargeCard: (id) => API.request('DELETE', `/api/admin/recharge-cards/${id}`),
};
