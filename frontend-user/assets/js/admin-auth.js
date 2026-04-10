/**
 * 管理后台独立鉴权：使用 admin_token / admin_user，与前台 chat_token 完全分离。
 * 依赖 api.js 已加载（使用全局 md5）。
 */
const AdminAPI = {
    baseUrl: '',
    get token() {
        return localStorage.getItem('admin_token') || '';
    },
    setToken(t) {
        localStorage.setItem('admin_token', t || '');
    },
    clearToken() {
        localStorage.removeItem('admin_token');
        localStorage.removeItem('admin_user');
    },
    getUser() {
        try {
            return JSON.parse(localStorage.getItem('admin_user') || 'null');
        } catch {
            return null;
        }
    },
    setUser(user) {
        if (user) {
            localStorage.setItem('admin_user', JSON.stringify(user));
        } else {
            localStorage.removeItem('admin_user');
        }
    },
    async request(method, url, data = null) {
        const headers = { 'Content-Type': 'application/json' };
        const token = this.token;
        if (token) {
            headers['Authorization'] = 'Bearer ' + token;
        }
        const timestamp = Math.floor(Date.now() / 1000).toString();
        const signKey = 'ChatRoom2024SecretKey_X7m9Pq';
        headers['X-Timestamp'] = timestamp;
        headers['X-Sign'] = (typeof md5 === 'function' ? md5(timestamp + token + signKey) : '');
        const opts = { method, headers };
        if (data && (method === 'POST' || method === 'PUT')) {
            opts.body = JSON.stringify(data);
        }
        if (method === 'GET' && data) {
            const qs = new URLSearchParams(data).toString();
            url += (url.includes('?') ? '&' : '?') + qs;
        }
        const resp = await fetch(this.baseUrl + url, opts);
        const json = await resp.json();
        if (resp.status === 401) {
            this.clearToken();
            if (window.location.pathname.indexOf('/admin') === 0 && !window.location.pathname.endsWith('login.html')) {
                window.location.href = '/admin/login';
            }
            throw new Error(json.message || '请先登录');
        }
        if (resp.status === 403) {
            this.clearToken();
            if (window.location.pathname.indexOf('/admin') === 0 && !window.location.pathname.endsWith('login.html')) {
                window.location.href = '/admin/login';
            }
            throw new Error(json.message || '无管理员权限');
        }
        if (json.code >= 400) {
            throw new Error(json.message || '请求失败');
        }
        return json;
    },
};
