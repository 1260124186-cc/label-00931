/**
 * 后台管理应用
 */
const AdminToast = {
    container: null,
    init() { this.container = document.createElement('div'); this.container.className = 'toast-container'; document.body.appendChild(this.container); },
    show(msg, type = 'success') { if (!this.container) this.init(); const el = document.createElement('div'); el.className = `toast toast-${type}`; el.textContent = msg; this.container.appendChild(el); setTimeout(() => el.remove(), 3000); },
    success(msg) { this.show(msg, 'success'); },
    error(msg) { this.show(msg, 'error'); },
};

function escapeHtml(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
function formatTime(s) { if (!s) return '-'; return new Date(s).toLocaleString('zh-CN'); }

/**
 * 自定义 Select 下拉框（Element Plus 风格）- 后台专用
 */
function createAdminSelect(container, { options = [], value = '', placeholder = '请选择', onChange = null, name = '' } = {}) {
    let isOpen = false;
    let currentValue = value;

    function getLabel() {
        const opt = options.find(o => String(o.value) === String(currentValue));
        return opt ? opt.label : '';
    }

    function render() {
        const label = getLabel();
        container.innerHTML = `
            <div class="admin-custom-select" ${name ? `data-name="${name}"` : ''}>
                <div class="admin-select-trigger${isOpen ? ' active' : ''}">
                    <span class="${label ? '' : 'placeholder'}">${label || placeholder}</span>
                    <svg class="admin-select-arrow${isOpen ? ' open' : ''}" viewBox="0 0 1024 1024" fill="currentColor" width="14" height="14"><path d="M512 714.7L131.5 334.2c-12.5-12.5-12.5-32.8 0-45.3s32.8-12.5 45.3 0L512 624.1l335.2-335.2c12.5-12.5 32.8-12.5 45.3 0s12.5 32.8 0 45.3L512 714.7z"/></svg>
                </div>
                ${isOpen ? `<div class="admin-select-dropdown">${options.map(o => `<div class="admin-select-option${String(o.value) === String(currentValue) ? ' selected' : ''}" data-value="${o.value}">${o.label}</div>`).join('')}</div>` : ''}
            </div>`;

        container.querySelector('.admin-select-trigger').onclick = (e) => {
            e.stopPropagation();
            isOpen = !isOpen;
            render();
        };

        if (isOpen) {
            container.querySelectorAll('.admin-select-option').forEach(el => {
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

class AdminApp {
    constructor() {
        this.currentPage = 'dashboard';
        this.user = null;
        this._selectInstances = [];
    }

    init() {
        AdminToast.init();
        this.user = AdminAPI.getUser();
        if (!this.user || !AdminAPI.token) {
            window.location.href = '/admin/login';
            return;
        }
        if (this.user.role != 1) {
            AdminAPI.clearToken();
            window.location.href = '/admin/login';
            return;
        }
        this.render();
        const validPages = ['dashboard', 'users', 'rooms', 'announcements', 'shop', 'orders', 'recharge-cards', 'settings', 'logs'];
        const hashPage = (location.hash || '').replace(/^#\/?/, '').trim();
        const initialPage = validPages.includes(hashPage) ? hashPage : 'dashboard';
        this.navigate(initialPage);
        window.addEventListener('hashchange', () => {
            const page = (location.hash || '').replace(/^#\/?/, '').trim();
            if (validPages.includes(page) && page !== this.currentPage) this.navigate(page);
        });
    }

    _destroySelects() {
        this._selectInstances.forEach(s => s.destroy && s.destroy());
        this._selectInstances = [];
    }

    render() {
        document.getElementById('adminApp').innerHTML = `
        <div class="admin-layout">
            <div class="admin-sidebar">
                <div class="logo">⚙️ 后台管理</div>
                <div class="menu" id="adminMenu">
                    <div class="menu-section">概览</div>
                    <div class="menu-item active" data-page="dashboard">📊 仪表盘</div>
                    <div class="menu-section">管理</div>
                    <div class="menu-item" data-page="users">👥 用户管理</div>
                    <div class="menu-item" data-page="rooms">💬 聊天室管理</div>
                    <div class="menu-item" data-page="announcements">📢 公告管理</div>
                    <div class="menu-item" data-page="shop">🛒 商品管理</div>
                    <div class="menu-item" data-page="orders">📋 订单管理</div>
                    <div class="menu-item" data-page="recharge-cards">💳 充值卡管理</div>
                    <div class="menu-section">系统</div>
                    <div class="menu-item" data-page="settings">⚙️ 全局设置</div>
                    <div class="menu-item" data-page="logs">📝 操作日志</div>
                </div>
            </div>
            <div class="admin-main">
                <div class="admin-header">
                    <h2 id="pageTitle">仪表盘</h2>
                    <div class="header-user-wrap" id="headerUserWrap">
                        <div class="header-user-trigger" id="headerUserTrigger">
                            <div class="header-user-avatar">${escapeHtml(this.user.nickname.charAt(0))}</div>
                            <span class="header-user-name">${escapeHtml(this.user.nickname)}</span>
                            <svg class="header-user-arrow" viewBox="0 0 1024 1024" fill="currentColor" width="12" height="12"><path d="M512 714.7L131.5 334.2c-12.5-12.5-12.5-32.8 0-45.3s32.8-12.5 45.3 0L512 624.1l335.2-335.2c12.5-12.5 32.8-12.5 45.3 0s12.5 32.8 0 45.3L512 714.7z"/></svg>
                        </div>
                        <div class="header-user-dropdown" id="headerUserDropdown">
                            <a href="/" class="dropdown-item">🏠 返回前台</a>
                            <div class="dropdown-divider"></div>
                            <div class="dropdown-item dropdown-item-danger" onclick="admin.logout()">🚪 退出登录</div>
                        </div>
                    </div>
                </div>
                <div class="admin-body" id="adminBody"></div>
            </div>
        </div>`;
        document.querySelectorAll('#adminMenu .menu-item').forEach(el => {
            el.onclick = () => this.navigate(el.dataset.page);
        });
        // Header 用户下拉
        const trigger = document.getElementById('headerUserTrigger');
        const dropdown = document.getElementById('headerUserDropdown');
        const wrap = document.getElementById('headerUserWrap');
        trigger.onclick = (e) => {
            e.stopPropagation();
            wrap.classList.toggle('open');
        };
        document.addEventListener('click', (e) => {
            if (!wrap.contains(e.target)) wrap.classList.remove('open');
        });
    }

    navigate(page) {
        this.currentPage = page;
        if (location.hash.replace(/^#\/?/, '') !== page) {
            location.replace('#/' + page);
        }
        this._destroySelects();
        document.querySelectorAll('#adminMenu .menu-item').forEach(el => el.classList.remove('active'));
        const item = document.querySelector(`#adminMenu .menu-item[data-page="${page}"]`);
        if (item) item.classList.add('active');
        const titles = { dashboard: '仪表盘', users: '用户管理', rooms: '聊天室管理', announcements: '公告管理', shop: '商品管理', orders: '订单管理', 'recharge-cards': '充值卡管理', settings: '全局设置', logs: '操作日志' };
        document.getElementById('pageTitle').textContent = titles[page] || '';
        switch (page) {
            case 'dashboard': this.showDashboard(); break;
            case 'users': this.showUsers(); break;
            case 'rooms': this.showRooms(); break;
            case 'announcements': this.showAnnouncements(); break;
            case 'shop': this.showShop(); break;
            case 'orders': this.showOrders(); break;
            case 'recharge-cards': this.showRechargeCards(); break;
            case 'settings': this.showSettings(); break;
            case 'logs': this.showLogs(); break;
        }
    }

    // ========== 仪表盘 ==========
    async showDashboard() {
        document.getElementById('adminBody').innerHTML = '<div style="text-align:center;padding:40px;color:var(--text-secondary);">加载中...</div>';
        try {
            const res = await AdminAPI.request('GET', '/api/admin/dashboard');
            const d = res.data;
            document.getElementById('adminBody').innerHTML = `
            <div class="stat-grid">
                <div class="stat-card stat-card-users">
                    <div class="stat-card-icon">👥</div>
                    <div class="stat-card-content">
                        <div class="label">总用户数</div>
                        <div class="value">${d.total_users}</div>
                        <div class="sub">📈 今日新增 <strong>${d.today_users}</strong></div>
                    </div>
                </div>
                <div class="stat-card stat-card-online">
                    <div class="stat-card-icon">🟢</div>
                    <div class="stat-card-content">
                        <div class="label">在线用户</div>
                        <div class="value">${d.online_users}</div>
                        <div class="sub">实时在线</div>
                    </div>
                </div>
                <div class="stat-card stat-card-rooms">
                    <div class="stat-card-icon">💬</div>
                    <div class="stat-card-content">
                        <div class="label">聊天室数</div>
                        <div class="value">${d.total_rooms}</div>
                        <div class="sub">活跃聊天室</div>
                    </div>
                </div>
                <div class="stat-card stat-card-messages">
                    <div class="stat-card-icon">📨</div>
                    <div class="stat-card-content">
                        <div class="label">总消息数</div>
                        <div class="value">${d.total_messages}</div>
                        <div class="sub">📈 今日 <strong>${d.today_messages}</strong></div>
                    </div>
                </div>
                <div class="stat-card stat-card-redpacket">
                    <div class="stat-card-icon">🧧</div>
                    <div class="stat-card-content">
                        <div class="label">红包总数</div>
                        <div class="value">${d.total_redpackets}</div>
                        <div class="sub">今日 <strong>${d.today_redpackets}</strong> · 总额 ¥${parseFloat(d.total_redpacket_amount||0).toFixed(2)}</div>
                    </div>
                </div>
                <div class="stat-card stat-card-transfer">
                    <div class="stat-card-icon">💸</div>
                    <div class="stat-card-content">
                        <div class="label">转账总额</div>
                        <div class="value">¥${parseFloat(d.total_transfer_amount||0).toFixed(2)}</div>
                        <div class="sub">共 ${d.total_transfers||0} 笔转账</div>
                    </div>
                </div>
                <div class="stat-card stat-card-orders">
                    <div class="stat-card-icon">📋</div>
                    <div class="stat-card-content">
                        <div class="label">订单总额</div>
                        <div class="value">¥${parseFloat(d.total_order_amount||0).toFixed(2)}</div>
                        <div class="sub">共 <strong>${d.total_orders}</strong> 笔订单</div>
                    </div>
                </div>
            </div>
            <div class="table-card">
                <div class="table-header"><h3>📝 最近操作日志</h3></div>
                <table><thead><tr><th>用户</th><th>操作</th><th>模块</th><th>详情</th><th>时间</th></tr></thead>
                <tbody>${(d.recent_logs||[]).length ? (d.recent_logs||[]).map(l => `<tr><td>${escapeHtml(l.nickname||'系统')}</td><td>${escapeHtml(l.action)}</td><td><span class="badge badge-info">${escapeHtml(l.module)}</span></td><td>${escapeHtml((l.detail||'').substring(0,50))}</td><td>${formatTime(l.created_at)}</td></tr>`).join('') : '<tr><td colspan="5" style="text-align:center;padding:32px;color:var(--text-secondary);">暂无数据</td></tr>'}</tbody></table>
            </div>`;
        } catch (e) { AdminToast.error(e.message); }
    }

    // ========== 用户管理 ==========
    async showUsers(page = 1) {
        document.getElementById('adminBody').innerHTML = `
        <div class="search-bar"><input type="text" id="userSearch" placeholder="搜索用户名/昵称..."><button class="btn btn-primary" onclick="admin.searchUsers()">搜索</button></div>
        <div class="table-card"><table><thead><tr><th>ID</th><th>用户名</th><th>昵称</th><th>余额</th><th>角色</th><th>状态</th><th>最后登录</th><th>操作</th></tr></thead><tbody id="userTableBody"><tr><td colspan="8" style="text-align:center;padding:20px;">加载中...</td></tr></tbody></table><div class="pagination" id="userPagination"></div></div>`;
        await this.loadUsers(page);
    }

    async loadUsers(page = 1, keyword = '') {
        try {
            const res = await AdminAPI.request('GET', '/api/admin/users', { page, keyword });
            const data = res.data;
            const userList = data.list || [];
            document.getElementById('userTableBody').innerHTML = userList.length ? userList.map(u => `
                <tr>
                    <td>${u.id}</td><td>${escapeHtml(u.username)}</td><td>${escapeHtml(u.nickname)}</td>
                    <td>¥${parseFloat(u.balance).toFixed(2)}</td>
                    <td>${u.role==1?'<span class="badge badge-warning">管理员</span>':'<span class="badge badge-info">普通</span>'}</td>
                    <td>${u.status==1?'<span class="badge badge-success">正常</span>':'<span class="badge badge-danger">禁用</span>'}</td>
                    <td>${formatTime(u.login_at)}</td>
                    <td>
                        <button class="btn btn-sm ${u.status==1?'btn-danger':'btn-success'}" onclick="admin.toggleUserStatus(${u.id},${u.status==1?0:1})">${u.status==1?'禁用':'启用'}</button>
                        <button class="btn btn-sm btn-outline" onclick="admin.showAdjustBalance(${u.id},'${escapeHtml(u.nickname)}',${u.balance})">调整余额</button>
                    </td>
                </tr>`).join('') : '<tr><td colspan="8" style="text-align:center;padding:32px;color:var(--text-secondary);">暂无数据</td></tr>';
            this.renderPagination('userPagination', data, (p) => this.loadUsers(p, keyword));
        } catch (e) { AdminToast.error(e.message); }
    }

    searchUsers() { const kw = document.getElementById('userSearch')?.value || ''; this.loadUsers(1, kw); }

    async toggleUserStatus(id, status) {
        if (!confirm(`确认${status==1?'启用':'禁用'}该用户？`)) return;
        try { await AdminAPI.request('PUT', `/api/admin/users/${id}/status`, { status }); AdminToast.success('操作成功'); this.showUsers(); } catch (e) { AdminToast.error(e.message); }
    }

    showAdjustBalance(id, nickname, currentBalance) {
        this.showModal('调整余额', `
            <p style="margin-bottom:12px;">用户: <strong>${escapeHtml(nickname)}</strong>，当前余额: ¥${parseFloat(currentBalance).toFixed(2)}</p>
            <div class="form-group"><label>调整金额（正数增加，负数减少）</label><input type="number" id="adjustAmount" step="0.01" placeholder="如: 100 或 -50"></div>
            <div class="form-group"><label>备注</label><input type="text" id="adjustRemark" placeholder="调整原因" value="管理员调整"></div>
        `, async () => {
            const amount = parseFloat(document.getElementById('adjustAmount').value);
            const remark = document.getElementById('adjustRemark').value;
            if (isNaN(amount) || amount === 0) { AdminToast.error('请输入有效金额'); return; }
            try { await AdminAPI.request('PUT', `/api/admin/users/${id}/balance`, { amount, remark }); AdminToast.success('余额调整成功'); this.closeModal(); this.showUsers(); } catch (e) { AdminToast.error(e.message); }
        });
    }

    // ========== 聊天室管理 ==========
    async showRooms() {
        document.getElementById('adminBody').innerHTML = '<div class="table-card"><table><thead><tr><th>ID</th><th>名称</th><th>描述</th><th>房主</th><th>成员数</th><th>状态</th><th>操作</th></tr></thead><tbody id="roomTableBody"><tr><td colspan="7" style="text-align:center;padding:20px;">加载中...</td></tr></tbody></table><div class="pagination" id="roomPagination"></div></div>';
        try {
            const res = await AdminAPI.request('GET', '/api/admin/rooms');
            const data = res.data;
            const list = data.list || [];
            // 去重：按 id 去重
            const seen = new Set();
            const uniqueList = list.filter(r => { if (seen.has(r.id)) return false; seen.add(r.id); return true; });
            document.getElementById('roomTableBody').innerHTML = uniqueList.length ? uniqueList.map(r => `
                <tr><td>${r.id}</td><td>${escapeHtml(r.name)}</td><td>${escapeHtml((r.description||'').substring(0,30))}</td><td>${escapeHtml(r.owner_name||'')}</td><td>${r.member_count}</td>
                <td>${r.status==1?'<span class="badge badge-success">开放</span>':'<span class="badge badge-danger">关闭</span>'}</td>
                <td><button class="btn btn-sm ${r.status==1?'btn-danger':'btn-success'}" onclick="admin.toggleRoomStatus(${r.id},${r.status==1?0:1})">${r.status==1?'关闭':'开放'}</button></td></tr>`).join('') : '<tr><td colspan="7" style="text-align:center;padding:32px;color:var(--text-secondary);">暂无数据</td></tr>';
            this.renderPagination('roomPagination', data, (p) => this.showRooms(p));
        } catch (e) { AdminToast.error(e.message); }
    }

    async toggleRoomStatus(id, status) {
        try { await AdminAPI.request('PUT', `/api/admin/rooms/${id}/status`, { status }); AdminToast.success('操作成功'); this.showRooms(); } catch (e) { AdminToast.error(e.message); }
    }

    // ========== 公告管理 ==========
    async showAnnouncements() {
        document.getElementById('adminBody').innerHTML = `
        <div style="margin-bottom:16px;"><button class="btn btn-primary" onclick="admin.showAnnouncementForm()">+ 新建公告</button></div>
        <div class="table-card"><table><thead><tr><th>ID</th><th>标题</th><th>类型</th><th>状态</th><th>创建人</th><th>创建时间</th><th>操作</th></tr></thead><tbody id="annTableBody"><tr><td colspan="7" style="text-align:center;padding:20px;">加载中...</td></tr></tbody></table><div class="pagination" id="annPagination"></div></div>`;
        try {
            const res = await AdminAPI.request('GET', '/api/admin/announcements');
            const data = res.data;
            const list = data.list || [];
            // 去重：按 id 去重
            const seen = new Set();
            const uniqueList = list.filter(a => { if (seen.has(a.id)) return false; seen.add(a.id); return true; });
            const typeMap = { 0: '普通', 1: '紧急' };
            document.getElementById('annTableBody').innerHTML = uniqueList.length ? uniqueList.map(a => `
                <tr><td>${a.id}</td><td>${escapeHtml(a.title)}</td><td><span class="badge ${a.type==1?'badge-danger':'badge-info'}">${typeMap[a.type]!==undefined?typeMap[a.type]:'普通'}</span></td>
                <td>${a.status==1?'<span class="badge badge-success">显示</span>':'<span class="badge badge-danger">隐藏</span>'}</td>
                <td>${escapeHtml(a.admin_name||'')}</td><td>${formatTime(a.created_at)}</td>
                <td><button class="btn btn-sm btn-outline" onclick='admin.showAnnouncementForm(${a.id}, ${JSON.stringify(JSON.stringify(a))})'>编辑</button> <button class="btn btn-sm btn-danger" onclick="admin.deleteAnnouncement(${a.id})">删除</button></td></tr>`).join('') : '<tr><td colspan="7" style="text-align:center;padding:32px;color:var(--text-secondary);">暂无数据</td></tr>';
            this.renderPagination('annPagination', data, (p) => this.showAnnouncements(p));
        } catch (e) { AdminToast.error(e.message); }
    }

    showAnnouncementForm(id = null, itemJson = null) {
        const isEdit = id !== null;
        let item = null;
        if (isEdit && itemJson) {
            try { item = JSON.parse(itemJson); } catch(e) {}
        }
        this.showModal(isEdit ? '编辑公告' : '新建公告', `
            <div class="form-group"><label>标题</label><input type="text" id="annTitle" maxlength="200" value="${item ? escapeHtml(item.title||'') : ''}"></div>
            <div class="form-group"><label>内容</label><textarea id="annContent" rows="5">${item ? escapeHtml(item.content||'') : ''}</textarea></div>
            <div class="form-group"><label>类型</label><div id="annTypeWrap"></div></div>
            <div class="form-group"><label>状态</label><div id="annStatusWrap"></div></div>
        `, async () => {
            const annTypeVal = this._annTypeSelect ? this._annTypeSelect.getValue() : '0';
            const annStatusVal = this._annStatusSelect ? this._annStatusSelect.getValue() : '1';
            const payload = { title: document.getElementById('annTitle').value, content: document.getElementById('annContent').value, type: parseInt(annTypeVal), status: parseInt(annStatusVal) };
            if (!payload.title || !payload.content) { AdminToast.error('请填写完整'); return; }
            try {
                if (isEdit) { await AdminAPI.request('PUT', `/api/admin/announcements/${id}`, payload); }
                else { await AdminAPI.request('POST', '/api/admin/announcements', payload); }
                AdminToast.success(isEdit ? '更新成功' : '创建成功');
                this.closeModal(); this.showAnnouncements();
            } catch (e) { AdminToast.error(e.message); }
        });
        // 初始化自定义 select
        setTimeout(() => {
            this._annTypeSelect = createAdminSelect(document.getElementById('annTypeWrap'), {
                options: [{ value: '0', label: '普通' }, { value: '1', label: '紧急' }],
                value: item ? String([0,1].indexOf(Number(item.type))>=0 ? item.type : 0) : '0',
                placeholder: '请选择类型',
            });
            this._annStatusSelect = createAdminSelect(document.getElementById('annStatusWrap'), {
                options: [{ value: '1', label: '显示' }, { value: '0', label: '隐藏' }],
                value: item ? String(item.status!=null?item.status:1) : '1',
                placeholder: '请选择状态',
            });
            this._selectInstances.push(this._annTypeSelect, this._annStatusSelect);
        }, 50);
    }

    async deleteAnnouncement(id) {
        if (!confirm('确认删除该公告？')) return;
        try { await AdminAPI.request('DELETE', `/api/admin/announcements/${id}`); AdminToast.success('已删除'); this.showAnnouncements(); } catch (e) { AdminToast.error(e.message); }
    }

    // ========== 商品管理 ==========
    async showShop() {
        document.getElementById('adminBody').innerHTML = `
        <div style="margin-bottom:16px;"><button class="btn btn-primary" onclick="admin.showShopForm()">+ 添加商品</button></div>
        <div class="table-card"><table><thead><tr><th>ID</th><th>名称</th><th>价格</th><th>库存</th><th>排序</th><th>状态</th><th>操作</th></tr></thead><tbody id="shopTableBody"><tr><td colspan="7" style="text-align:center;padding:20px;">加载中...</td></tr></tbody></table><div class="pagination" id="shopPagination"></div></div>`;
        try {
            const res = await AdminAPI.request('GET', '/api/admin/shop/items');
            const data = res.data;
            const list = data?.list || [];
            // 去重：按 id 去重
            const seen = new Set();
            const uniqueList = list.filter(i => { if (seen.has(i.id)) return false; seen.add(i.id); return true; });
            document.getElementById('shopTableBody').innerHTML = uniqueList.length ? uniqueList.map(i => `
                <tr><td>${i.id}</td><td>${escapeHtml(i.name)}</td><td>¥${parseFloat(i.price).toFixed(2)}</td><td>${i.stock==-1?'无限':i.stock}</td><td>${i.sort_order}</td>
                <td>${i.status==1?'<span class="badge badge-success">上架</span>':'<span class="badge badge-danger">下架</span>'}</td>
                <td><button class="btn btn-sm btn-outline" onclick='admin.showShopForm(${i.id}, ${JSON.stringify(JSON.stringify(i))})'>编辑</button> <button class="btn btn-sm btn-danger" onclick="admin.deleteShopItem(${i.id})">删除</button></td></tr>`).join('') : '<tr><td colspan="7" style="text-align:center;padding:32px;color:var(--text-secondary);">暂无数据</td></tr>';
            this.renderPagination('shopPagination', data, (p) => this.showShop(p));
        } catch (e) { AdminToast.error(e.message); }
    }

    showShopForm(id = null, itemJson = null) {
        const isEdit = id !== null;
        let item = null;
        if (isEdit && itemJson) {
            try { item = JSON.parse(itemJson); } catch(e) {}
        }
        this.showModal(isEdit ? '编辑商品' : '添加商品', `
            <div class="form-group"><label>名称</label><input type="text" id="itemName" maxlength="100" value="${item ? escapeHtml(item.name||'') : ''}"></div>
            <div class="form-group"><label>描述</label><textarea id="itemDesc" rows="3">${item ? escapeHtml(item.description||'') : ''}</textarea></div>
            <div class="form-group"><label>价格</label><input type="number" id="itemPrice" step="0.01" min="0.01" value="${item ? item.price : ''}"></div>
            <div class="form-group"><label>库存 (-1为无限)</label><input type="number" id="itemStock" value="${item ? item.stock : '-1'}"></div>
            <div class="form-group"><label>排序</label><input type="number" id="itemSort" value="${item ? item.sort_order : '0'}"></div>
            <div class="form-group"><label>状态</label><div id="itemStatusWrap"></div></div>
        `, async () => {
            const statusVal = this._itemStatusSelect ? this._itemStatusSelect.getValue() : '1';
            const payload = { name: document.getElementById('itemName').value, description: document.getElementById('itemDesc').value, price: parseFloat(document.getElementById('itemPrice').value), stock: parseInt(document.getElementById('itemStock').value), sort_order: parseInt(document.getElementById('itemSort').value), status: parseInt(statusVal) };
            if (!payload.name || !payload.price) { AdminToast.error('请填写名称和价格'); return; }
            try {
                if (isEdit) { await AdminAPI.request('PUT', `/api/admin/shop/items/${id}`, payload); }
                else { await AdminAPI.request('POST', '/api/admin/shop/items', payload); }
                AdminToast.success('操作成功'); this.closeModal(); this.showShop();
            } catch (e) { AdminToast.error(e.message); }
        });
        // 初始化自定义 select
        setTimeout(() => {
            this._itemStatusSelect = createAdminSelect(document.getElementById('itemStatusWrap'), {
                options: [{ value: '1', label: '上架' }, { value: '0', label: '下架' }],
                value: item ? String(item.status!=null?item.status:1) : '1',
                placeholder: '请选择状态',
            });
            this._selectInstances.push(this._itemStatusSelect);
        }, 50);
    }

    async deleteShopItem(id) {
        if (!confirm('确认删除该商品？')) return;
        try { await AdminAPI.request('DELETE', `/api/admin/shop/items/${id}`); AdminToast.success('已删除'); this.showShop(); } catch (e) { AdminToast.error(e.message); }
    }

    // ========== 订单管理 ==========
    async showOrders(page = 1) {
        document.getElementById('adminBody').innerHTML = '<div class="table-card"><table><thead><tr><th>订单号</th><th>用户</th><th>商品</th><th>数量</th><th>金额</th><th>状态</th><th>时间</th></tr></thead><tbody id="orderTableBody"><tr><td colspan="7" style="text-align:center;padding:20px;">加载中...</td></tr></tbody></table><div class="pagination" id="orderPagination"></div></div>';
        try {
            const res = await AdminAPI.request('GET', '/api/admin/orders', { page });
            const data = res.data;
            const orderList = data.list || [];
            document.getElementById('orderTableBody').innerHTML = orderList.length ? orderList.map(o => `
                <tr><td style="font-family:monospace;font-size:12px;">${o.order_no}</td><td>${escapeHtml(o.user_nickname||'')}</td><td>${escapeHtml(o.item_name||'')}</td><td>${o.quantity}</td><td>¥${parseFloat(o.total_price).toFixed(2)}</td>
                <td>${o.status==1?'<span class="badge badge-success">已完成</span>':'<span class="badge badge-danger">已取消</span>'}</td><td>${formatTime(o.created_at)}</td></tr>`).join('') : '<tr><td colspan="7" style="text-align:center;padding:32px;color:var(--text-secondary);">暂无数据</td></tr>';
            this.renderPagination('orderPagination', data, (p) => this.showOrders(p));
        } catch (e) { AdminToast.error(e.message); }
    }

    // ========== 充值卡管理 ==========
    async showRechargeCards(page = 1) {
        document.getElementById('adminBody').innerHTML = `
        <div style="margin-bottom:16px;">
            <button class="btn btn-primary" onclick="admin.showGenerateCardForm()">+ 生成充值卡</button>
            <div class="search-bar" style="margin-top:12px;">
                <input type="text" id="cardSearch" placeholder="搜索兑换码...">
                <select id="cardStatusFilter" style="padding:6px 10px;border:1px solid var(--border);border-radius:6px;">
                    <option value="">全部状态</option>
                    <option value="0">未使用</option>
                    <option value="1">已使用</option>
                    <option value="2">已过期</option>
                </select>
                <button class="btn btn-primary" onclick="admin.searchCards()">搜索</button>
            </div>
        </div>
        <div class="table-card"><table><thead><tr><th>ID</th><th>兑换码</th><th>面值</th><th>状态</th><th>使用用户</th><th>使用时间</th><th>过期时间</th><th>创建时间</th><th>操作</th></tr></thead><tbody id="cardTableBody"><tr><td colspan="9" style="text-align:center;padding:20px;">加载中...</td></tr></tbody></table><div class="pagination" id="cardPagination"></div></div>`;
        await this.loadCards(page);
    }

    async loadCards(page = 1, keyword = '', status = '') {
        try {
            const res = await AdminAPI.request('GET', '/api/admin/recharge-cards', { page, code: keyword, status });
            const data = res.data;
            const cardList = data.list || [];
            const statusMap = {
                0: { text: '未使用', class: 'badge-success' },
                1: { text: '已使用', class: 'badge-info' },
                2: { text: '已过期', class: 'badge-danger' }
            };
            document.getElementById('cardTableBody').innerHTML = cardList.length ? cardList.map(c => `
                <tr>
                    <td>${c.id}</td>
                    <td style="font-family:monospace;font-weight:bold;letter-spacing:1px;">${escapeHtml(c.code)}</td>
                    <td><strong style="color:var(--success);">¥${parseFloat(c.amount).toFixed(2)}</strong></td>
                    <td><span class="badge ${statusMap[c.status]?.class || 'badge-secondary'}">${statusMap[c.status]?.text || '未知'}</span></td>
                    <td>${c.user_username ? `${escapeHtml(c.user_username)}<br><small style="color:var(--text-muted);">${escapeHtml(c.user_nickname||'')}</small>` : '-'}</td>
                    <td>${formatTime(c.used_at)}</td>
                    <td>${formatTime(c.expire_at)}</td>
                    <td>${formatTime(c.created_at)}</td>
                    <td>${c.status === 0 ? `<button class="btn btn-sm btn-danger" onclick="admin.deleteCard(${c.id},'${escapeHtml(c.code)}')">删除</button>` : '-'}</td>
                </tr>`).join('') : '<tr><td colspan="9" style="text-align:center;padding:32px;color:var(--text-secondary);">暂无数据</td></tr>';
            this.renderPagination('cardPagination', data, (p) => this.loadCards(p, keyword, status));
        } catch (e) { AdminToast.error(e.message); }
    }

    searchCards() {
        const kw = document.getElementById('cardSearch')?.value || '';
        const status = document.getElementById('cardStatusFilter')?.value || '';
        this.loadCards(1, kw, status);
    }

    showGenerateCardForm() {
        this.showModal('生成充值卡', `
            <div class="form-group"><label>面值金额（元）</label><input type="number" id="cardAmount" step="0.01" min="0.01" value="100" placeholder="请输入面值"></div>
            <div class="form-group"><label>生成数量（1-100张）</label><input type="number" id="cardCount" min="1" max="100" value="10" placeholder="生成数量"></div>
            <div class="form-group"><label>有效期（天，0=永不过期）</label><input type="number" id="cardExpireDays" min="0" value="365" placeholder="有效期天数"></div>
        `, async () => {
            const amount = parseFloat(document.getElementById('cardAmount').value);
            const count = parseInt(document.getElementById('cardCount').value);
            const expireDays = parseInt(document.getElementById('cardExpireDays').value);
            if (isNaN(amount) || amount <= 0) { AdminToast.error('请输入有效面值'); return; }
            if (isNaN(count) || count < 1 || count > 100) { AdminToast.error('生成数量需在1-100之间'); return; }
            try {
                const res = await AdminAPI.request('POST', '/api/admin/recharge-cards/generate', { amount, count, expire_days: expireDays });
                AdminToast.success(`成功生成${count}张面值¥${amount.toFixed(2)}的充值卡`);
                this.closeModal();
                this.showCardListResult(res.data?.cards || []);
                this.showRechargeCards();
            } catch (e) { AdminToast.error(e.message); }
        });
    }

    showCardListResult(cards) {
        if (!cards.length) return;
        let text = cards.map(c => `${c.code}  ¥${parseFloat(c.amount).toFixed(2)}`).join('\n');
        const div = document.createElement('div');
        div.innerHTML = `<div style="padding:15px 0;border-bottom:1px solid var(--border);margin-bottom:15px;">
            <p style="color:var(--text-muted);margin:0 0 8px;">请复制保存以下兑换码（关闭后将不再显示）：</p>
            <textarea onclick="this.select()" style="width:100%;height:150px;padding:8px;border:1px solid var(--border);border-radius:6px;resize:none;line-height:1.6;">${text}</textarea>
        </div>`;
        const modal = document.querySelector('#adminModal .modal-body');
        if (modal) modal.insertBefore(div, modal.firstChild);
    }

    async deleteCard(id, code) {
        if (!confirm(`确认删除充值卡 ${code}？此操作不可恢复`)) return;
        try { await AdminAPI.request('DELETE', `/api/admin/recharge-cards/${id}`); AdminToast.success('充值卡已删除'); this.showRechargeCards(); } catch (e) { AdminToast.error(e.message); }
    }

    // ========== 全局设置 ==========
    async showSettings() {
        document.getElementById('adminBody').innerHTML = '<div style="text-align:center;padding:40px;">加载中...</div>';
        try {
            const res = await AdminAPI.request('GET', '/api/admin/settings');
            const groups = res.data;
            const groupNames = { basic: '基础设置', chat: '聊天设置', redpacket: '红包设置', transfer: '转账设置', register: '注册设置', security: '安全设置' };
            // 需要移除的非必要设置项
            const hiddenKeys = ['site_logo', 'site_favicon', 'site_keywords', 'site_description', 'site_footer', 'site_copyright', 'site_icp'];
            let html = '';
            for (const [group, items] of Object.entries(groups)) {
                const filteredItems = items.filter(s => !hiddenKeys.includes(s.setting_key));
                if (filteredItems.length === 0) continue;
                html += `<div class="settings-group"><div class="settings-group-header">${groupNames[group] || group}</div><div class="settings-group-body">`;
                filteredItems.forEach(s => {
                    let control = '';
                    if (s.type === 'switch') {
                        control = `<div id="setting_${s.setting_key}_wrap" class="setting-select-wrap"></div>`;
                    }
                    else if (s.type === 'textarea') { control = `<textarea data-key="${s.setting_key}" class="setting-input" rows="2" style="width:100%;padding:6px 10px;border:1px solid var(--border);border-radius:6px;font-size:13px;">${escapeHtml(s.setting_value)}</textarea>`; }
                    else { control = `<input type="${s.type==='number'?'number':'text'}" data-key="${s.setting_key}" class="setting-input" value="${escapeHtml(s.setting_value)}">`; }
                    html += `<div class="setting-row"><div class="label"><div class="name">${escapeHtml(s.description||s.setting_key)}</div><div class="desc">${escapeHtml(s.setting_key)}</div></div><div class="control">${control}</div></div>`;
                });
                html += '</div></div>';
            }
            html += '<div style="text-align:right;margin-top:16px;"><button class="btn btn-primary" onclick="admin.saveSettings()">保存设置</button></div>';
            document.getElementById('adminBody').innerHTML = html;
            // 初始化 switch 类型的自定义 select
            for (const [group, items] of Object.entries(groups)) {
                items.filter(s => s.type === 'switch' && !hiddenKeys.includes(s.setting_key)).forEach(s => {
                    const wrap = document.getElementById(`setting_${s.setting_key}_wrap`);
                    if (wrap) {
                        const sel = createAdminSelect(wrap, {
                            options: [{ value: '1', label: '开启' }, { value: '0', label: '关闭' }],
                            value: s.setting_value || '1',
                            name: s.setting_key,
                        });
                        this._selectInstances.push(sel);
                    }
                });
            }
        } catch (e) { AdminToast.error(e.message); }
    }

    async saveSettings() {
        const inputs = document.querySelectorAll('.setting-input');
        const settings = {};
        inputs.forEach(el => { if (el.dataset.key) settings[el.dataset.key] = el.value; });
        // 收集自定义 select 的值（switch 类型）
        document.querySelectorAll('.setting-select-wrap .admin-custom-select[data-name]').forEach(el => {
            const name = el.dataset.name;
            if (name) {
                const selectedEl = el.querySelector('.admin-select-option.selected');
                if (selectedEl) {
                    settings[name] = selectedEl.dataset.value;
                } else {
                    const triggerSpan = el.querySelector('.admin-select-trigger span:not(.placeholder)');
                    if (triggerSpan) settings[name] = triggerSpan.textContent === '开启' ? '1' : '0';
                }
            }
        });
        try { await AdminAPI.request('PUT', '/api/admin/settings', { settings }); AdminToast.success('设置已保存'); } catch (e) { AdminToast.error(e.message); }
    }

    // ========== 操作日志 ==========
    async showLogs(page = 1) {
        document.getElementById('adminBody').innerHTML = '<div class="table-card"><table><thead><tr><th>ID</th><th>用户</th><th>操作</th><th>模块</th><th>详情</th><th>IP</th><th>时间</th></tr></thead><tbody id="logTableBody"><tr><td colspan="7" style="text-align:center;padding:20px;">加载中...</td></tr></tbody></table><div class="pagination" id="logPagination"></div></div>';
        try {
            const res = await AdminAPI.request('GET', '/api/admin/logs', { page });
            const data = res.data;
            const logList = data.list || [];
            document.getElementById('logTableBody').innerHTML = logList.length ? logList.map(l => `
                <tr><td>${l.id}</td><td>${escapeHtml(l.nickname||'系统')}</td><td>${escapeHtml(l.action)}</td><td><span class="badge badge-info">${escapeHtml(l.module)}</span></td><td title="${escapeHtml(l.detail||'')}">${escapeHtml((l.detail||'').substring(0,40))}</td><td>${l.ip}</td><td>${formatTime(l.created_at)}</td></tr>`).join('') : '<tr><td colspan="7" style="text-align:center;padding:32px;color:var(--text-secondary);">暂无数据</td></tr>';
            this.renderPagination('logPagination', data, (p) => this.showLogs(p));
        } catch (e) { AdminToast.error(e.message); }
    }

    // ========== 通用方法 ==========
    renderPagination(containerId, data, callback) {
        const el = document.getElementById(containerId);
        if (!el || !data) return;
        const page = data.page || 1;
        const totalPages = data.total_pages || 1;
        const total = data.total || 0;
        el.innerHTML = `<span class="pagination-info">共 ${total} 条，第 ${page}/${totalPages} 页</span>
            <div class="pagination-btns">
                <button class="btn btn-sm btn-outline" ${page <= 1 ? 'disabled' : ''} id="${containerId}_prev">上一页</button>
                <button class="btn btn-sm btn-outline" ${page >= totalPages ? 'disabled' : ''} id="${containerId}_next">下一页</button>
            </div>`;
        const prev = document.getElementById(`${containerId}_prev`);
        const next = document.getElementById(`${containerId}_next`);
        if (prev && page > 1) prev.onclick = () => callback(page - 1);
        if (next && page < totalPages) next.onclick = () => callback(page + 1);
    }

    showModal(title, bodyHtml, onConfirm) {
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay'; overlay.id = 'adminModal';
        overlay.innerHTML = `<div class="modal"><div class="modal-header"><h3>${title}</h3><button class="modal-close" onclick="admin.closeModal()">✕</button></div><div class="modal-body">${bodyHtml}</div>${onConfirm ? '<div class="modal-footer"><button class="btn btn-outline" onclick="admin.closeModal()">取消</button><button class="btn btn-primary" id="modalConfirm">确认</button></div>' : ''}</div>`;
        document.body.appendChild(overlay);
        overlay.onclick = (e) => { if (e.target === overlay) this.closeModal(); };
        if (onConfirm) document.getElementById('modalConfirm').onclick = onConfirm;
    }

    closeModal() { const o = document.getElementById('adminModal'); if (o) o.remove(); }

    async logout() {
        try { await AdminAPI.request('POST', '/api/auth/logout'); } catch (e) {}
        AdminAPI.clearToken();
        window.location.href = '/admin/login';
    }
}

const admin = new AdminApp();
window.admin = admin;
document.addEventListener('DOMContentLoaded', () => admin.init());
