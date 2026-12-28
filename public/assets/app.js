/* Là Mộc ERP — vanilla UI controller */
(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const metaContent = (name) => ($(`meta[name="${name}"]`)?.content || '').trim();

    let TOKEN = metaContent('api-token');
    const API_BASE = (metaContent('api-base') || '/api').replace(/\/+$/, '');
    const CSRF = metaContent('csrf-token');
    const nf = new Intl.NumberFormat('vi-VN');
    const nf1 = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 });

    const optionSets = {};
    let confirmResolver = null;
    let drawerTimer = null;

    class ApiError extends Error {
        constructor(message, status, data) {
            super(message);
            this.status = status;
            this.data = data;
        }
    }

    function esc(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function extractError(data, status) {
        if (data && typeof data === 'object') {
            if (data.errors && typeof data.errors === 'object') {
                const first = Object.values(data.errors).flat().filter(Boolean)[0];
                if (first) return first;
            }
            if (data.message) return data.message;
        }
        if (typeof data === 'string' && data && !data.includes('<html')) return data;
        return `Không thể hoàn tất yêu cầu (${status}).`;
    }

    let tokenRefresh = null;

    async function refreshSessionToken() {
        if (!tokenRefresh) {
            const base = API_BASE.replace(/\/api\/?$/, '');
            tokenRefresh = fetch(`${base}/phien/api-token`, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
                credentials: 'same-origin',
            }).then(async (response) => {
                if (!response.ok) return null;
                const data = await response.json().catch(() => null);
                if (data?.token) TOKEN = data.token;
                return data?.token || null;
            }).catch(() => null).finally(() => {
                window.setTimeout(() => { tokenRefresh = null; }, 0);
            });
        }

        return tokenRefresh;
    }

    async function parseApiResponse(response) {
        const contentType = response.headers.get('content-type') || '';
        return contentType.includes('application/json')
            ? response.json().catch(() => null)
            : response.text();
    }

    async function api(path, options = {}) {
        const method = (options.method || 'GET').toUpperCase();
        const headers = { Accept: 'application/json', ...(options.headers || {}) };
        if (TOKEN) headers.Authorization = `Bearer ${TOKEN}`;

        let body = options.body;
        if (body && typeof body !== 'string' && !(body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(body);
        }
        if (!['GET', 'HEAD'].includes(method) && CSRF) {
            headers['X-CSRF-TOKEN'] = CSRF;
        }

        const send = () => fetch(API_BASE + path, { ...options, method, headers, body });
        let response = await send();
        let data = await parseApiResponse(response);

        // Token web hết hạn: xin token mới rồi thử lại, tránh tải lại cả trang.
        if (response.status === 401) {
            const fresh = await refreshSessionToken();
            if (fresh) {
                headers.Authorization = `Bearer ${fresh}`;
                response = await send();
                data = await parseApiResponse(response);
            }
        }

        if (!response.ok) {
            if (response.status === 401) {
                toast('Phiên làm việc đã hết hạn. Vui lòng tải lại trang để đăng nhập lại.', 'error');
            }
            throw new ApiError(extractError(data, response.status), response.status, data);
        }

        return data;
    }

    function toast(message, type = 'success') {
        const stack = $('#toast-stack');
        if (!stack || !message) return;

        const el = document.createElement('div');
        el.className = 'toast' + (type === 'error' ? ' is-error' : type === 'info' ? ' is-info' : '');
        el.innerHTML = `<span class="toast-dot"></span><span>${esc(message)}</span>`;
        el.addEventListener('click', () => el.remove());
        stack.appendChild(el);

        window.setTimeout(() => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(6px)';
            window.setTimeout(() => el.remove(), 260);
        }, 4600);
    }

    function flashMessages() {
        $$('[data-flash]').forEach((el) => {
            toast(el.dataset.flash, el.dataset.flashType || 'success');
            el.remove();
        });
    }

    function formatMoney(value) {
        if (value === null || value === undefined || value === '') return '—';
        const number = Number(value);
        if (!Number.isFinite(number)) return '—';
        return nf.format(Math.round(number)) + ' đ';
    }

    function formatNumber(value, digits = 0) {
        if (value === null || value === undefined || value === '') return '—';
        const number = Number(value);
        if (!Number.isFinite(number)) return '—';
        return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: digits }).format(number);
    }

    function compactMoney(value) {
        const number = Number(value || 0);
        if (Math.abs(number) >= 1e9) return nf1.format(number / 1e9) + ' tỷ';
        if (Math.abs(number) >= 1e6) return nf1.format(number / 1e6) + ' tr';
        if (Math.abs(number) >= 1e3) return nf1.format(number / 1e3) + ' ng';
        return nf.format(number);
    }

    function formatDate(value) {
        if (!value) return '—';
        const text = String(value);
        if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
            const [y, m, d] = text.split('-');
            return `${d}/${m}/${y}`;
        }
        const date = new Date(text.replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return text;
        return `${String(date.getDate()).padStart(2, '0')}/${String(date.getMonth() + 1).padStart(2, '0')}/${date.getFullYear()}`;
    }

    function formatDateTime(value) {
        if (!value) return '—';
        const text = String(value).replace(' ', 'T');
        const date = new Date(text);
        if (Number.isNaN(date.getTime())) return String(value);
        return `${formatDate(value)} ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    }

    function formatTime(value) {
        if (!value) return '—';
        return String(value).slice(0, 5);
    }

    function optionLabel(setName, value) {
        if (!value) return '';
        const set = optionSets[setName] || {};
        return set[value] || '';
    }

    function badgeTone(value) {
        const raw = String(value || '').toUpperCase();
        const green = ['HOAT_DONG', 'DA_DUYET', 'DAT', 'DA_NHAN', 'HOAN_THANH', 'DA_XONG', 'DU_MAT', 'DA_GIAO', 'DA_CHOT'];
        const amber = ['NHAP', 'CHO_DUYET', 'CHO', 'CHO_KIEM', 'CHO_NGHIEM_THU', 'CHO_VAT_TU', 'DU_KIEN', 'DANG_MUA', 'DANG_SAN_XUAT', 'DANG_LAM', 'DANG_GIU', 'TAM_TINH', 'TAM_DUNG', 'MO', 'DE_XUAT', 'CHUA_LAM', 'MOT_PHAN'];
        const blue = ['DA_DAT', 'SAN_SANG', 'DA_XAC_NHAN', 'DA_CAP'];
        const red = ['HUY', 'TU_CHOI', 'KHONG_DAT', 'KHOA', 'HET_KHA_DUNG', 'VANG_KHONG_PHEP', 'DA_XUAT'];
        const purple = ['BAO_HANH', 'PHUC_CHE', 'LAM_LAI'];

        if (green.includes(raw)) return 'green';
        if (amber.includes(raw)) return 'amber';
        if (blue.includes(raw)) return 'blue';
        if (red.includes(raw)) return 'red';
        if (purple.includes(raw)) return 'purple';
        return 'gray';
    }

    function badge(value, setName) {
        const label = (setName && optionLabel(setName, value)) || value;
        if (!label) return '<span class="cell-muted">—</span>';
        return `<span class="badge tone-${badgeTone(value)}">${esc(label)}</span>`;
    }

    function isMoneyColumn(column) {
        if (column.type === 'money') return true;
        if (!['decimal', 'number'].includes(column.type)) return false;
        return /(tien|gia|chi_phi|so_tien|gia_tri|don_gia)/i.test(column.name || '');
    }

    function isPercentColumn(column) {
        if (column.type === 'percent') return true;
        return /(^|_)(ty_le|tien_do|hao_hut_pct)$/i.test(column.name || '');
    }

    function plainValue(column, row) {
        const value = row?.[column.name];
        if (value === null || value === undefined || value === '') return '—';

        if (column.type === 'option') {
            return (column.options && column.options[value]) || value;
        }
        if (column.type === 'ref') {
            const code = row[column.name + '__code'];
            const label = row[column.name + '__label'];
            const text = [code, label].filter(Boolean).join(' · ');
            return text || `#${value}`;
        }
        if (column.type === 'boolean') return Number(value) ? 'Có' : 'Không';
        if (isPercentColumn(column)) return formatNumber(value, 1) + '%';
        if (isMoneyColumn(column)) return formatMoney(value);
        if (column.type === 'date') return formatDate(value);
        if (column.type === 'datetime') return formatDateTime(value);
        if (column.type === 'time') return formatTime(value);
        if (column.type === 'number' || column.type === 'decimal') return formatNumber(value, 2);
        return String(value);
    }

    function displayValue(column, row) {
        const value = row?.[column.name];
        if (value === null || value === undefined || value === '') return '<span class="cell-muted">—</span>';

        if (column.type === 'option') {
            const label = (column.options && column.options[value]) || value;
            return `<span class="badge tone-${badgeTone(value)}">${esc(label)}</span>`;
        }
        if (column.type === 'ref') {
            const code = row[column.name + '__code'];
            const label = row[column.name + '__label'];
            const main = code || `#${value}`;
            return `<span class="cell-main">${esc(main)}</span>${label ? `<span class="cell-sub">${esc(label)}</span>` : ''}`;
        }
        if (column.type === 'boolean') return Number(value) ? 'Có' : 'Không';
        if (isPercentColumn(column)) return `<span class="cell-num">${formatNumber(value, 1)}%</span>`;
        if (isMoneyColumn(column)) return `<span class="cell-money">${formatMoney(value)}</span>`;
        if (column.type === 'date') return `<span class="cell-num">${formatDate(value)}</span>`;
        if (column.type === 'datetime') return `<span class="cell-num">${formatDateTime(value)}</span>`;
        if (column.type === 'time') return `<span class="cell-num">${formatTime(value)}</span>`;
        if (column.type === 'number' || column.type === 'decimal') return `<span class="cell-num">${formatNumber(value, 2)}</span>`;

        const text = String(value);
        return `<span class="cell-ellipsis" title="${esc(text)}">${esc(text)}</span>`;
    }

    function recordLabel(meta, row) {
        if (!row) return 'bản ghi';
        const candidates = ['ma', 'ten', 'ho_ten', 'ten_dang_nhap', 'muc_dich', 'ma_lo', 'ma_gd', 'ky', 'khoa'];
        for (const key of candidates) {
            if (row[key]) return String(row[key]);
        }
        return `#${row.id}`;
    }

    function confirmDialog({ title, text, okText = 'Đồng ý' }) {
        const modal = $('#confirm-modal');
        if (!modal) return Promise.resolve(window.confirm(text || title));

        $('#confirm-title').textContent = title || 'Xác nhận';
        $('#confirm-text').textContent = text || '';
        $('[data-confirm-ok]', modal).textContent = okText;
        modal.hidden = false;

        return new Promise((resolve) => {
            confirmResolver = resolve;
        });
    }

    function settleConfirm(value) {
        const modal = $('#confirm-modal');
        if (!modal) return;
        modal.hidden = true;
        const resolver = confirmResolver;
        confirmResolver = null;
        if (resolver) resolver(value);
    }

    function showDrawer(title, eyebrow) {
        const overlay = $('#drawer-overlay');
        const drawer = $('#drawer');
        if (!overlay || !drawer) return;

        window.clearTimeout(drawerTimer);
        $('#drawer-title').textContent = title;
        $('#drawer-eyebrow').textContent = eyebrow || 'Chi tiết';
        overlay.hidden = false;
        drawer.hidden = false;
        document.body.style.overflow = 'hidden';
        window.requestAnimationFrame(() => drawer.classList.add('is-open'));
    }

    function closeDrawer() {
        const overlay = $('#drawer-overlay');
        const drawer = $('#drawer');
        if (!drawer || drawer.hidden) return;

        drawer.classList.remove('is-open');
        overlay.hidden = true;
        document.body.style.overflow = '';
        drawerTimer = window.setTimeout(() => {
            drawer.hidden = true;
            $('#drawer-body').innerHTML = '';
            $('#drawer-foot').innerHTML = '';
        }, 280);
    }

    function setDrawerBody(html) {
        $('#drawer-body').innerHTML = html;
    }

    function setDrawerFoot(html) {
        $('#drawer-foot').innerHTML = html;
    }

    function downloadBlob(blob, filename) {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    function downloadText(content, filename, type = 'text/csv;charset=utf-8') {
        downloadBlob(new Blob([content], { type }), filename);
    }

    /* ======================================================================
       Shell, auth, global events
       ====================================================================== */
    function initShell() {
        $('[data-sidebar-open]')?.addEventListener('click', () => document.body.classList.add('sidebar-open'));
        $$('[data-sidebar-close]').forEach((el) => el.addEventListener('click', () => document.body.classList.remove('sidebar-open')));

        // Giữ vị trí cuộn của menu khi chuyển trang.
        const sideNav = $('.side-nav');
        const rememberSideNav = () => {
            if (!sideNav) return;
            try { sessionStorage.setItem('lm:sidebar-scroll', String(sideNav.scrollTop)); } catch (error) { /* bỏ qua */ }
        };
        if (sideNav) {
            let saved = 0;
            try { saved = Number(sessionStorage.getItem('lm:sidebar-scroll') || '0') || 0; } catch (error) { saved = 0; }
            if (saved > 0) {
                sideNav.scrollTop = saved;
                // Font tải xong có thể đổi chiều cao, đặt lại sau khi layout ổn định.
                requestAnimationFrame(() => { sideNav.scrollTop = saved; });
                window.addEventListener('load', () => { sideNav.scrollTop = saved; });
            }
            window.addEventListener('beforeunload', rememberSideNav);
        }

        $('#drawer-overlay')?.addEventListener('click', closeDrawer);
        $('#confirm-modal')?.addEventListener('click', (event) => {
            if (event.target === $('#confirm-modal')) settleConfirm(false);
        });
        $('[data-confirm-ok]')?.addEventListener('click', () => settleConfirm(true));
        $('[data-confirm-cancel]')?.addEventListener('click', () => settleConfirm(false));

        document.addEventListener('click', (event) => {
            if (event.target.closest('[data-drawer-close]')) closeDrawer();
            const link = event.target.closest('.nav-link');
            if (link) {
                rememberSideNav();
                document.body.classList.remove('sidebar-open');
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                if (!$('#confirm-modal')?.hidden) {
                    settleConfirm(false);
                } else if (!$('#drawer')?.hidden) {
                    closeDrawer();
                }
                document.body.classList.remove('sidebar-open');
            }
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                const search = $('#resource-search') || $('#page-search');
                if (search) {
                    event.preventDefault();
                    search.focus();
                    search.select();
                }
            }
        });
    }

    function initAuthUi() {
        const eyeSvg = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>';
        const eyeOffSvg = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.9 4.2A9.5 9.5 0 0 1 12 4c7 0 11 8 11 8a18.4 18.4 0 0 1-2.2 3.2M6.6 6.6A13.5 13.5 0 0 0 1 12s4 8 11 8a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/><path d="m2 2 20 20"/></svg>';
        $$('[data-password-toggle]').forEach((button) => {
            button.setAttribute('aria-pressed', 'false');
            button.addEventListener('click', () => {
                const input = $(button.dataset.passwordToggle);
                if (!input) return;
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.innerHTML = show ? eyeOffSvg : eyeSvg;
                button.classList.toggle('is-showing', show);
                button.setAttribute('aria-pressed', show ? 'true' : 'false');
                button.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
                input.focus({ preventScroll: true });
            });
        });
    }

    /* ======================================================================
       Resource table
       ====================================================================== */
    const resourceState = {
        key: null,
        meta: null,
        rows: [],
        total: 0,
        lastPage: 1,
        page: 1,
        perPage: 25,
        q: '',
        sort: 'id',
        direction: 'desc',
        dateFrom: '',
        dateTo: '',
        includeDeleted: false,
        filters: {},
        seq: 0,
    };

    function loadOptionSets(meta) {
        if (!meta) return;
        meta.filters?.forEach((filter) => {
            if (filter.options) optionSets[filter.name] = filter.options;
        });
        meta.fields?.forEach((field) => {
            if (field.options) optionSets[field.name] = field.options;
        });
    }

    async function initResource() {
        const root = $('#resource-root');
        if (!root) return;

        resourceState.key = root.dataset.resource;
        const params = new URLSearchParams(window.location.search);
        resourceState.page = Math.max(1, Number(params.get('page')) || 1);
        resourceState.perPage = [10, 25, 50, 100].includes(Number(params.get('per_page'))) ? Number(params.get('per_page')) : 25;
        resourceState.q = params.get('q') || '';
        resourceState.sort = params.get('sort') || 'id';
        resourceState.direction = params.get('direction') === 'asc' ? 'asc' : 'desc';
        resourceState.dateFrom = params.get('date_from') || '';
        resourceState.dateTo = params.get('date_to') || '';
        resourceState.includeDeleted = params.get('include_deleted') === '1';
        resourceState.filters = {};
        params.forEach((value, key) => {
            const match = key.match(/^filters\[(.+)]$/);
            if (match) resourceState.filters[match[1]] = value;
        });

        $('#resource-search').value = resourceState.q;

        try {
            resourceState.meta = await api(`/resources/${encodeURIComponent(resourceState.key)}/meta`);
        } catch (error) {
            toast(error.message, 'error');
            $('#resource-summary').textContent = 'Không tải được cấu hình dữ liệu.';
            return;
        }

        loadOptionSets(resourceState.meta);
        renderResourceActions();
        renderResourceFilters();
        renderResourceHead();
        bindResourceToolbar();
        await loadResourceRows();
    }

    function renderResourceActions() {
        const meta = resourceState.meta;
        const wrap = $('#resource-actions');
        if (!meta || !wrap) return;

        wrap.innerHTML = `
            <button class="btn btn-sm btn-refresh" type="button" id="resource-refresh">${iconRefresh()} Làm mới</button>
            ${meta.can_create ? `<button class="btn btn-primary" type="button" id="resource-create">${iconPlus()} Thêm mới</button>` : ''}
            <button class="btn btn-outline" type="button" id="resource-export">${iconDownload()} Xuất CSV</button>
        `;

        $('#resource-refresh')?.addEventListener('click', async () => {
            resourceState.page = 1;
            await loadResourceRows();
        });
        $('#resource-create')?.addEventListener('click', () => openRecordForm('create', null));
        $('#resource-export')?.addEventListener('click', exportResourceCsv);
    }

    function iconPlus() {
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>';
    }

    function iconRefresh() {
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>';
    }

    function iconDownload() {
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 20h16"/></svg>';
    }

    function renderResourceFilters() {
        const meta = resourceState.meta;
        const filtersWrap = $('#resource-filters');
        const extraWrap = $('#resource-extra');
        if (!meta || !filtersWrap || !extraWrap) return;

        filtersWrap.innerHTML = '';
        meta.filters.forEach((filter) => {
            const select = document.createElement('select');
            select.className = 'filter-select';
            select.dataset.filter = filter.name;
            select.setAttribute('aria-label', filter.label);
            select.innerHTML = `<option value="">${esc(filter.label)} · Tất cả</option>`;
            if (filter.options) {
                Object.entries(filter.options).forEach(([value, label]) => {
                    const option = document.createElement('option');
                    option.value = value;
                    option.textContent = label;
                    select.appendChild(option);
                });
                select.value = resourceState.filters[filter.name] || '';
            } else {
                select.disabled = true;
                select.innerHTML = `<option value="">${esc(filter.label)} · Đang tải…</option>`;
                api(`/resources/${encodeURIComponent(resourceState.key)}/options/${encodeURIComponent(filter.name)}`)
                    .then((data) => {
                        select.innerHTML = `<option value="">${esc(filter.label)} · Tất cả</option>`;
                        (data.options || []).forEach((option) => {
                            const el = document.createElement('option');
                            el.value = option.id;
                            el.textContent = option.code ? `${option.code} · ${option.label}` : option.label;
                            select.appendChild(el);
                        });
                        select.value = resourceState.filters[filter.name] || '';
                        select.disabled = false;
                    })
                    .catch(() => {
                        select.innerHTML = `<option value="">${esc(filter.label)} · Tất cả</option>`;
                        select.disabled = false;
                    });
            }
            select.addEventListener('change', () => {
                if (select.value) {
                    resourceState.filters[filter.name] = select.value;
                } else {
                    delete resourceState.filters[filter.name];
                }
                resourceState.page = 1;
                loadResourceRows();
            });
            filtersWrap.appendChild(select);
        });

        const dateWrap = document.createElement('div');
        dateWrap.className = 'date-range';
        dateWrap.innerHTML = `
            <input class="date-input" type="date" id="resource-date-from" value="${esc(resourceState.dateFrom)}" aria-label="Từ ngày" title="Từ ngày">
            <span class="date-sep">→</span>
            <input class="date-input" type="date" id="resource-date-to" value="${esc(resourceState.dateTo)}" aria-label="Đến ngày" title="Đến ngày">
        `;
        filtersWrap.appendChild(dateWrap);

        extraWrap.innerHTML = `
            <label class="check-inline"><input type="checkbox" id="resource-include-deleted" ${resourceState.includeDeleted ? 'checked' : ''}> Gồm đã xóa</label>
            <select class="per-page" id="resource-per-page" aria-label="Số dòng mỗi trang">
                ${[10, 25, 50, 100].map((n) => `<option value="${n}" ${resourceState.perPage === n ? 'selected' : ''}>${n} dòng</option>`).join('')}
            </select>
            <button class="btn-reset" type="button" id="resource-reset">Xóa lọc</button>
        `;

        $('#resource-date-from').addEventListener('change', (event) => {
            resourceState.dateFrom = event.target.value;
            resourceState.page = 1;
            loadResourceRows();
        });
        $('#resource-date-to').addEventListener('change', (event) => {
            resourceState.dateTo = event.target.value;
            resourceState.page = 1;
            loadResourceRows();
        });
        $('#resource-include-deleted').addEventListener('change', (event) => {
            resourceState.includeDeleted = event.target.checked;
            resourceState.page = 1;
            loadResourceRows();
        });
        $('#resource-per-page').addEventListener('change', (event) => {
            resourceState.perPage = Number(event.target.value);
            resourceState.page = 1;
            loadResourceRows();
        });
        $('#resource-reset').addEventListener('click', resetResourceFilters);

        updateResetButton();
    }

    function updateResetButton() {
        const button = $('#resource-reset');
        if (!button) return;
        const active = resourceState.q !== ''
            || resourceState.dateFrom !== ''
            || resourceState.dateTo !== ''
            || resourceState.includeDeleted
            || Object.values(resourceState.filters).some(Boolean);
        button.style.visibility = active ? 'visible' : 'hidden';
    }

    function resetResourceFilters() {
        resourceState.q = '';
        resourceState.dateFrom = '';
        resourceState.dateTo = '';
        resourceState.includeDeleted = false;
        resourceState.filters = {};
        resourceState.page = 1;
        $('#resource-search').value = '';
        $$('#resource-filters select').forEach((el) => { el.value = ''; });
        $('#resource-date-from').value = '';
        $('#resource-date-to').value = '';
        $('#resource-include-deleted').checked = false;
        loadResourceRows();
    }

    function bindResourceToolbar() {
        const search = $('#resource-search');
        let timer = null;
        search?.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                resourceState.q = search.value.trim();
                resourceState.page = 1;
                loadResourceRows();
            }, 320);
        });
    }

    function renderResourceHead() {
        const head = $('#resource-head');
        const meta = resourceState.meta;
        if (!head || !meta) return;

        const cells = [`<th class="row-index">#</th>`];
        meta.columns.forEach((column) => {
            const numeric = isMoneyColumn(column) || isPercentColumn(column) || ['number', 'decimal'].includes(column.type);
            const active = resourceState.sort === column.name;
            const indicator = active ? (resourceState.direction === 'asc' ? '▲' : '▼') : '↕';
            cells.push(`<th class="${numeric ? 'num' : ''}"><button class="sort-btn ${active ? 'is-active' : ''}" type="button" data-sort="${esc(column.name)}">${esc(column.label)} <span class="sort-ind">${indicator}</span></button></th>`);
        });
        cells.push('<th class="actions-col">Thao tác</th>');
        head.innerHTML = cells.join('');

        head.onclick = (event) => {
            const button = event.target.closest('[data-sort]');
            if (!button) return;
            const field = button.dataset.sort;
            if (resourceState.sort === field) {
                resourceState.direction = resourceState.direction === 'asc' ? 'desc' : 'asc';
            } else {
                resourceState.sort = field;
                resourceState.direction = 'asc';
            }
            resourceState.page = 1;
            renderResourceHead();
            loadResourceRows();
        };
    }

    function resourceQuery() {
        const params = new URLSearchParams();
        params.set('page', resourceState.page);
        params.set('per_page', resourceState.perPage);
        params.set('sort', resourceState.sort);
        params.set('direction', resourceState.direction);
        if (resourceState.q) params.set('q', resourceState.q);
        if (resourceState.dateFrom) params.set('date_from', resourceState.dateFrom);
        if (resourceState.dateTo) params.set('date_to', resourceState.dateTo);
        if (resourceState.includeDeleted) params.set('include_deleted', '1');
        Object.entries(resourceState.filters).forEach(([name, value]) => {
            if (value) params.set(`filters[${name}]`, value);
        });
        return params;
    }

    function syncResourceUrl() {
        const params = resourceQuery();
        params.delete('per_page');
        if (resourceState.perPage !== 25) params.set('per_page', resourceState.perPage);
        const query = params.toString();
        window.history.replaceState(null, '', window.location.pathname + (query ? '?' + query : ''));
    }

    function setResourceLoading(loading) {
        const skeleton = $('#resource-loading');
        const table = $('#resource-table');
        const empty = $('#resource-empty');
        if (!skeleton || !table || !empty) return;

        if (loading) {
            if (!resourceState.rows.length) {
                skeleton.hidden = false;
                table.hidden = true;
                empty.hidden = true;
            }
        } else {
            skeleton.hidden = true;
        }
    }

    async function loadResourceRows() {
        const table = $('#resource-table');
        const empty = $('#resource-empty');
        const summary = $('#resource-summary');
        if (!resourceState.meta) return;

        const seq = ++resourceState.seq;
        setResourceLoading(true);

        try {
            const data = await api(`/resources/${encodeURIComponent(resourceState.key)}?${resourceQuery().toString()}`);
            if (seq !== resourceState.seq) return;

            resourceState.rows = data.rows || [];
            resourceState.total = data.total || 0;
            resourceState.lastPage = data.last_page || 1;
            resourceState.page = data.page || 1;

            renderResourceRows();
            renderPagination();

            if (table) table.hidden = resourceState.rows.length === 0;
            if (empty) empty.hidden = resourceState.rows.length !== 0;

            const start = resourceState.total ? (resourceState.page - 1) * resourceState.perPage + 1 : 0;
            const end = Math.min(resourceState.page * resourceState.perPage, resourceState.total);
            if (summary) summary.innerHTML = resourceState.total
                ? `Hiển thị <b>${start}–${end}</b> trên <b>${formatNumber(resourceState.total)}</b> bản ghi`
                : 'Không có bản ghi phù hợp';

            const emptyActions = $('#resource-empty-actions');
            if (emptyActions) {
                emptyActions.innerHTML = '';
                if (resourceState.meta.can_create) {
                    const button = document.createElement('button');
                    button.className = 'btn btn-primary';
                    button.type = 'button';
                    button.textContent = 'Thêm bản ghi đầu tiên';
                    button.addEventListener('click', () => openRecordForm('create', null));
                    emptyActions.appendChild(button);
                }
            }

            syncResourceUrl();
            updateResetButton();
        } catch (error) {
            if (seq === resourceState.seq) {
                toast(error.message, 'error');
                if (summary) summary.textContent = 'Không tải được dữ liệu.';
            }
        } finally {
            if (seq === resourceState.seq) setResourceLoading(false);
        }
    }

    function renderResourceRows() {
        const body = $('#resource-body');
        const meta = resourceState.meta;
        if (!body || !meta) return;

        body.innerHTML = resourceState.rows.map((row, index) => {
            const number = (resourceState.page - 1) * resourceState.perPage + index + 1;
            const cells = meta.columns.map((column) => `<td class="${isMoneyColumn(column) ? 'num' : ''}">${displayValue(column, row)}</td>`);
            const isSelf = meta.resource?.table === 'tai_khoan' && Number(row.id) === Number(meta.current_user_id);

            const actions = [
                `<button class="icon-btn" type="button" data-action="detail" data-id="${row.id}" title="Xem chi tiết" aria-label="Xem chi tiết">${iconEye()}</button>`,
            ];
            if (meta.can_edit) {
                actions.push(`<button class="icon-btn" type="button" data-action="edit" data-id="${row.id}" title="Sửa" aria-label="Sửa">${iconEdit()}</button>`);
            }
            if (meta.can_delete && !isSelf) {
                actions.push(`<button class="icon-btn danger" type="button" data-action="delete" data-id="${row.id}" title="Xóa" aria-label="Xóa">${iconTrash()}</button>`);
            }

            return `<tr data-id="${row.id}">
                <td class="row-index">${number}</td>
                ${cells.join('')}
                <td class="cell-actions">${actions.join('')}</td>
            </tr>`;
        }).join('');

        body.onclick = (event) => {
            const button = event.target.closest('[data-action]');
            if (!button) return;
            const id = Number(button.dataset.id);
            const row = resourceState.rows.find((item) => Number(item.id) === id);
            if (!row) return;

            if (button.dataset.action === 'detail') openRecordDetail(row);
            if (button.dataset.action === 'edit') openRecordForm('edit', row);
            if (button.dataset.action === 'delete') deleteRecord(row);
        };
    }

    function iconEye() {
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>';
    }
    function iconEdit() {
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4l11-11-4-4L4 16v4Z"/><path d="m14 5 4 4"/></svg>';
    }
    function iconTrash() {
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6M14 11v6"/></svg>';
    }

    function renderPagination() {
        const wrap = $('#resource-pagination');
        if (!wrap) return;
        wrap.innerHTML = '';
        if (resourceState.lastPage <= 1) return;

        const current = resourceState.page;
        const last = resourceState.lastPage;

        const makeButton = (label, page, options = {}) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'page-btn' + (options.active ? ' is-active' : '');
            button.innerHTML = label;
            button.disabled = Boolean(options.disabled);
            if (page && !options.disabled && !options.active) {
                button.addEventListener('click', () => {
                    resourceState.page = page;
                    loadResourceRows();
                });
            }
            return button;
        };

        wrap.appendChild(makeButton('<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>', current - 1, { disabled: current <= 1 }));

        const pages = new Set([1, last, current - 1, current, current + 1]);
        const list = Array.from(pages).filter((p) => p >= 1 && p <= last).sort((a, b) => a - b);
        let previous = 0;
        list.forEach((page) => {
            if (previous && page - previous > 1) {
                const dots = document.createElement('span');
                dots.className = 'page-dots';
                dots.textContent = '…';
                wrap.appendChild(dots);
            }
            wrap.appendChild(makeButton(String(page), page, { active: page === current }));
            previous = page;
        });

        wrap.appendChild(makeButton('<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>', current + 1, { disabled: current >= last }));
    }

    async function exportResourceCsv() {
        try {
            const params = resourceQuery();
            params.delete('page');
            params.delete('per_page');
            const response = await fetch(`${API_BASE}/resources/${encodeURIComponent(resourceState.key)}/export?${params.toString()}`, {
                headers: { Accept: 'text/csv', Authorization: `Bearer ${TOKEN}` },
            });
            if (!response.ok) {
                const data = await response.json().catch(() => null);
                throw new ApiError(extractError(data, response.status), response.status, data);
            }
            const disposition = response.headers.get('content-disposition') || '';
            const match = /filename="?([^";]+)"?/i.exec(disposition);
            const filename = match ? match[1] : `lamoc-${resourceState.key}-${Date.now()}.csv`;
            downloadBlob(await response.blob(), filename);
            toast('Đã xuất tệp CSV.');
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function formFieldControl(field, value, editing) {
        const id = `field-${field.name}`;
        const required = editing ? field.required : field.required_create;
        const requiredMark = required ? '<span class="req">*</span>' : '';
        const help = field.help ? `<span class="help">${esc(field.help)}</span>` : '';

        if (field.type === 'checkbox') {
            return `<div class="field check-field" data-field="${field.name}">
                <input type="checkbox" id="${id}" name="${field.name}" ${Number(value) ? 'checked' : ''}>
                <label for="${id}">${esc(field.label)}</label>
                ${help}
            </div>`;
        }

        let control = '';
        if (field.dependent_ref) {
            const current = value === null || value === undefined ? '' : String(value);
            const parent = field.dependent_ref.field;
            control = `<select id="${id}" name="${field.name}" data-dependent-ref="${esc(parent)}" data-dep-map="${esc(JSON.stringify(field.dependent_ref.map || {}))}" data-value="${esc(current)}" ${required ? 'required' : ''} disabled>
                <option value="">— Chọn đối tượng trước —</option>
            </select>`;
        } else if (field.type === 'select') {
            const current = value === null || value === undefined ? '' : String(value);
            if (field.options) {
                const entries = Object.entries(field.options);
                const hasCurrent = current === '' || entries.some(([optionValue]) => String(optionValue) === current);
                const currentOption = hasCurrent ? '' : `<option value="${esc(current)}" selected>${esc(current)} (giá trị hiện tại)</option>`;
                control = `<select id="${id}" name="${field.name}" ${required ? 'required' : ''}>
                    <option value="">— Chọn —</option>
                    ${currentOption}
                    ${entries.map(([optionValue, label]) => `<option value="${esc(optionValue)}" ${String(optionValue) === current ? 'selected' : ''}>${esc(label)}</option>`).join('')}
                </select>`;
            } else {
                control = `<select id="${id}" name="${field.name}" data-ref="${field.name}" data-value="${esc(current)}" ${required ? 'required' : ''} disabled>
                    <option value="">— Đang tải —</option>
                </select>`;
            }
        } else if (field.type === 'textarea') {
            control = `<textarea id="${id}" name="${field.name}" ${required ? 'required' : ''} ${field.maxlength ? `maxlength="${field.maxlength}"` : ''}>${esc(value ?? '')}</textarea>`;
        } else {
            const typeMap = {
                text: 'text', email: 'email', tel: 'tel', password: 'password', number: 'number',
                decimal: 'number', date: 'date', datetime: 'datetime-local', time: 'time',
            };
            let inputValue = value ?? '';
            if (field.type === 'datetime' && inputValue) inputValue = String(inputValue).replace(' ', 'T').slice(0, 16);
            if (field.type === 'date' && inputValue) inputValue = String(inputValue).slice(0, 10);
            if (field.type === 'time' && inputValue) inputValue = String(inputValue).slice(0, 5);
            const step = field.type === 'decimal' ? `step="${field.step || '0.001'}"` : (field.type === 'number' ? 'step="1"' : '');
            const placeholder = field.name === 'mat_khau' && editing ? 'Để trống nếu không đổi' : '';
            control = `<input id="${id}" name="${field.name}" type="${typeMap[field.type] || 'text'}" value="${esc(inputValue)}" ${required ? 'required' : ''} ${field.maxlength ? `maxlength="${field.maxlength}"` : ''} ${step} placeholder="${esc(placeholder)}" ${field.name === 'email' ? 'autocomplete="off"' : ''}>`;
        }

        const full = field.type === 'textarea' || /^(mo_ta|ghi_chu|du_lieu|cong_thuc|can_cu|dien_giai|tieu_chi|ly_do|nguyen_nhan|phuong_an)$/.test(field.name);
        return `<div class="field ${full ? 'is-full' : ''}" data-field="${field.name}">
            <label for="${id}">${esc(field.label)}${requiredMark}</label>
            ${control}
            ${help}
        </div>`;
    }

    function buildFormSections(fields) {
        const sections = new Map();
        fields.forEach((field) => {
            const title = field.section || 'Thông tin khác';
            if (!sections.has(title)) sections.set(title, []);
            sections.get(title).push(field);
        });

        return Array.from(sections.entries()).map(([title, sectionFields]) => `
            <div class="form-section">
                <h3>${esc(title)}</h3>
                <div class="form-grid">${sectionFields.map((field) => formFieldControl(field, null, false)).join('')}</div>
            </div>
        `).join('');
    }

    function openRecordForm(mode, row) {
        const meta = resourceState.meta;
        if (!meta) return;
        const editing = mode === 'edit';
        const fields = meta.fields || [];

        const grouped = new Map();
        fields.forEach((field) => {
            const title = field.section || 'Thông tin khác';
            if (!grouped.has(title)) grouped.set(title, []);
            grouped.get(title).push(field);
        });

        const sectionsHtml = Array.from(grouped.entries()).map(([title, sectionFields]) => `
            <div class="form-section">
                <h3>${esc(title)}</h3>
                <div class="form-grid">
                    ${sectionFields.map((field) => formFieldControl(field, row ? row[field.name] : null, editing)).join('')}
                </div>
            </div>
        `).join('');

        showDrawer(editing ? `Sửa ${meta.resource.label.toLowerCase()}` : `Thêm ${meta.resource.label.toLowerCase()}`, meta.resource.code || 'Biểu mẫu');
        setDrawerBody(`<form id="drawer-form" novalidate><div class="form-alert" hidden></div>${sectionsHtml}</form>`);
        setDrawerFoot(`
            <button class="btn btn-ghost" type="button" data-drawer-close>Hủy</button>
            <button class="btn btn-primary" type="submit" form="drawer-form" id="drawer-save">Lưu bản ghi</button>
        `);

        const form = $('#drawer-form');
        loadFormRefs(form);

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            clearFormErrors(form);
            const payload = collectFormPayload(form, fields, editing);
            const button = $('#drawer-save');
            const original = button.textContent;
            button.disabled = true;
            button.textContent = 'Đang lưu…';

            try {
                const path = editing
                    ? `/resources/${encodeURIComponent(resourceState.key)}/${row.id}`
                    : `/resources/${encodeURIComponent(resourceState.key)}`;
                const data = await api(path, { method: editing ? 'PUT' : 'POST', body: payload });
                toast(data.message || (editing ? 'Đã cập nhật bản ghi.' : 'Đã thêm bản ghi mới.'));
                closeDrawer();
                resourceState.page = editing ? resourceState.page : 1;
                await loadResourceRows();
            } catch (error) {
                showFormError(form, error);
                button.disabled = false;
                button.textContent = original;
            }
        });

        window.setTimeout(() => {
            const first = form.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
            first?.focus();
        }, 330);
    }

    function loadFormRefs(form) {
        $$('select[data-ref]', form).forEach(async (select) => {
            const name = select.dataset.ref;
            const current = select.dataset.value || '';
            try {
                const data = await api(`/resources/${encodeURIComponent(resourceState.key)}/options/${encodeURIComponent(name)}`);
                select.innerHTML = '<option value="">— Chọn —</option>' + (data.options || []).map((option) => {
                    const label = option.code ? `${option.code} · ${option.label}` : option.label;
                    return `<option value="${esc(option.id)}">${esc(label)}</option>`;
                }).join('');
                select.value = current;
                select.disabled = false;
            } catch (error) {
                select.innerHTML = '<option value="">Không tải được danh sách</option>';
                select.disabled = false;
                toast(error.message, 'error');
            }
        });

        $$('select[data-dependent-ref]', form).forEach((select) => {
            const parentName = select.dataset.dependentRef;
            const map = JSON.parse(select.dataset.depMap || '{}');
            const parent = form.elements[parentName];
            const current = select.dataset.value || '';
            let token = 0;
            const load = async () => {
                const refField = map[parent ? parent.value : ''] || '';
                const my = ++token;
                if (!refField) {
                    select.innerHTML = '<option value="">— Chọn đối tượng để tải danh sách —</option>';
                    select.disabled = true;
                    return;
                }
                select.disabled = true;
                select.innerHTML = '<option value="">— Đang tải —</option>';
                try {
                    const data = await api(`/resources/${encodeURIComponent(resourceState.key)}/options/${encodeURIComponent(refField)}`);
                    if (my !== token) return;
                    select.innerHTML = '<option value="">— Chọn —</option>' + (data.options || []).map((option) => {
                        const label = option.code ? `${option.code} · ${option.label}` : option.label;
                        return `<option value="${esc(option.id)}">${esc(label)}</option>`;
                    }).join('');
                    select.value = select.dataset.value || '';
                    select.disabled = false;
                } catch (error) {
                    if (my !== token) return;
                    select.innerHTML = '<option value="">Không tải được danh sách</option>';
                    select.disabled = false;
                }
            };
            parent?.addEventListener('change', () => {
                select.dataset.value = '';
                load();
            });
            load();
        });
    }

    function collectFormPayload(form, fields, editing) {
        const payload = {};
        fields.forEach((field) => {
            const input = form.elements[field.name];
            if (!input) return;
            if (field.type === 'checkbox') {
                payload[field.name] = input.checked ? 1 : 0;
                return;
            }
            const value = input.value;
            if (field.name === 'mat_khau') {
                if (value !== '') payload[field.name] = value;
                return;
            }
            if (value === '') {
                if (field.nullable) payload[field.name] = null;
                return;
            }
            payload[field.name] = value;
        });
        return payload;
    }

    function clearFormErrors(form) {
        $$('.field-error', form).forEach((el) => el.remove());
        $$('.has-error', form).forEach((el) => el.classList.remove('has-error'));
        const alert = $('.form-alert', form);
        if (alert) {
            alert.hidden = true;
            alert.textContent = '';
        }
    }

    function showFormError(form, error) {
        const alert = $('.form-alert', form);
        if (alert) {
            alert.hidden = false;
            alert.textContent = error.message;
        }

        const errors = error.data?.errors;
        if (errors && typeof errors === 'object') {
            Object.entries(errors).forEach(([name, messages]) => {
                const wrapper = form.querySelector(`[data-field="${name}"]`);
                if (!wrapper) return;
                wrapper.classList.add('has-error');
                const span = document.createElement('span');
                span.className = 'field-error';
                span.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                wrapper.appendChild(span);
            });
        }
        $('#drawer-body').scrollTop = 0;
    }

    function openRecordDetail(row) {
        const meta = resourceState.meta;
        if (!meta) return;

        const fields = (meta.fields || []).filter((field) => field.type !== 'password');
        const grouped = new Map();
        fields.forEach((field) => {
            const title = field.section || 'Thông tin khác';
            if (!grouped.has(title)) grouped.set(title, []);
            grouped.get(title).push(field);
        });

        const body = Array.from(grouped.entries()).map(([title, sectionFields]) => {
            const items = sectionFields.map((field) => {
                const displayColumn = {
                    ...field,
                    type: field.ref ? 'ref' : (field.options ? 'option' : (field.type === 'checkbox' ? 'boolean' : field.type)),
                    name: field.name,
                    options: field.options || null,
                };
                const full = field.type === 'textarea';
                const value = plainValue(displayColumn, row);
                return `<div class="detail-item ${full ? 'full' : ''}">
                    <dt>${esc(field.label)}</dt>
                    <dd>${value === '—' ? '<span class="cell-muted">—</span>' : esc(value)}</dd>
                </div>`;
            }).join('');

            return `<div class="detail-section-title">${esc(title)}</div>${items}`;
        }).join('');

        const audit = `
            <div class="audit-strip">
                <span>Ngày tạo: <b>${formatDateTime(row.created_date)}</b></span>
                <span>Cập nhật: <b>${formatDateTime(row.updated_date)}</b></span>
                ${row.deleted ? '<span class="badge tone-red">Đã xóa</span>' : ''}
            </div>`;

        showDrawer(recordLabel(meta, row), meta.resource.code || 'Chi tiết');
        setDrawerBody(`<dl class="detail-grid">${body}</dl>${audit}`);
        setDrawerFoot(`
            <button class="btn btn-ghost" type="button" data-drawer-close>Đóng</button>
            <span class="spacer"></span>
            ${meta.can_edit ? '<button class="btn btn-primary" type="button" id="drawer-edit">Sửa bản ghi</button>' : ''}
        `);

        $('#drawer-edit')?.addEventListener('click', () => openRecordForm('edit', row));
    }

    async function deleteRecord(row) {
        const meta = resourceState.meta;
        const label = recordLabel(meta, row);
        const ok = await confirmDialog({
            title: 'Xóa bản ghi?',
            text: `“${label}” sẽ được chuyển sang trạng thái đã xóa và không còn hiển thị trong danh sách mặc định.`,
            okText: 'Xóa bản ghi',
        });
        if (!ok) return;

        try {
            const data = await api(`/resources/${encodeURIComponent(resourceState.key)}/${row.id}`, { method: 'DELETE' });
            toast(data.message || 'Đã xóa bản ghi.');
            if ($('#drawer')?.classList.contains('is-open')) closeDrawer();
            await loadResourceRows();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    /* ======================================================================
       Dashboard
       ====================================================================== */
    async function initDashboard() {
        if (!$('#dashboard-root')) return;

        try {
            const data = await api('/dashboard');
            Object.entries(data.option_sets || {}).forEach(([key, value]) => { optionSets[key] = value; });
            renderKpis(data.kpis || {});
            renderFlow(data.flow || []);
            renderLowStock(data.low_stock || []);
            renderRecentOrders(data.recent_orders || []);
            renderWorkOrders(data.work_orders || []);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function renderKpis(kpis) {
        $$('[data-kpi]').forEach((el) => {
            const value = kpis[el.dataset.kpi] ?? 0;
            if (el.dataset.format === 'money') el.textContent = formatMoney(value);
            else if (el.dataset.format === 'number') el.textContent = formatNumber(value, 1);
            else el.textContent = formatNumber(value);
        });
    }

    function renderFlow(flow) {
        const chart = $('#dashboard-chart');
        if (!chart) return;
        const max = Math.max(...flow.map((item) => Number(item.value) || 0), 0);
        if (max <= 0) {
            chart.innerHTML = '<div class="panel-empty" style="margin:auto">Chưa có đơn hàng trong 6 tháng gần đây.</div>';
            return;
        }
        chart.innerHTML = flow.map((item) => {
            const value = Number(item.value) || 0;
            const height = Math.max(3, Math.round(value / max * 88));
            return `<div class="bar-col">
                <div class="bar-track">
                    <div class="bar-fill" style="height:${height}%">
                        <span class="bar-tip">${esc(item.label)} · ${esc(compactMoney(value))}</span>
                    </div>
                </div>
                <span class="bar-label">${esc(item.label)}</span>
            </div>`;
        }).join('');
    }

    function renderLowStock(rows) {
        const wrap = $('#dashboard-low-stock');
        if (!wrap) return;
        if (!rows.length) {
            wrap.innerHTML = '<div class="panel-empty">Không có vật tư nào dưới định mức.</div>';
            return;
        }
        wrap.innerHTML = `<div class="mini-list">${rows.map((row) => {
            const stock = Number(row.ton_kha_dung) || 0;
            const min = Number(row.ton_toi_thieu) || 0;
            const percent = min > 0 ? Math.min(100, Math.max(4, Math.round(stock / min * 100))) : 0;
            return `<div class="mini-row">
                <div class="mini-row-main">
                    <b>${esc(row.ten)}</b>
                    <small>${esc(row.ma)} · còn ${formatNumber(stock, 2)} / tối thiểu ${formatNumber(min, 2)} ${esc(row.don_vi_tinh || '')}</small>
                    <div class="stock-meter"><span style="width:${percent}%"></span></div>
                </div>
                <span class="badge tone-red">Thiếu</span>
            </div>`;
        }).join('')}</div>`;
    }

    function renderRecentOrders(rows) {
        const wrap = $('#dashboard-orders');
        if (!wrap) return;
        if (!rows.length) {
            wrap.innerHTML = '<div class="panel-empty">Chưa có đơn hàng. Tạo đơn đầu tiên từ phân hệ Đơn hàng.</div>';
            return;
        }
        wrap.innerHTML = `<div class="mini-list">${rows.map((row) => `
            <div class="mini-row">
                <div class="mini-row-main">
                    <b>${esc(row.ma)} · ${esc(row.khach_hang || 'Khách lẻ')}</b>
                    <small>Đặt ${formatDate(row.ngay_dat)} · hẹn giao ${formatDate(row.ngay_hen_giao)}</small>
                </div>
                <div class="mini-row-value">
                    ${formatMoney(row.tong_tien)}
                    <small>${badge(row.trang_thai, 'order')}</small>
                </div>
            </div>`).join('')}</div>`;
    }

    function renderWorkOrders(rows) {
        const wrap = $('#dashboard-work-orders');
        if (!wrap) return;
        if (!rows.length) {
            wrap.innerHTML = '<div class="panel-empty">Chưa có lệnh sản xuất nào.</div>';
            return;
        }
        wrap.innerHTML = `<div class="mini-list">${rows.map((row) => {
            const progress = Number(row.tien_do) || 0;
            return `<div class="mini-row">
                <div class="mini-row-main">
                    <b>${esc(row.ma)} · ${esc(row.muc_dich)}</b>
                    <small>Cam kết ${formatDate(row.ngay_cam_ket)} · ${badge(row.trang_thai, 'work')}</small>
                    <div class="progress-line">
                        <div class="progress-track"><span style="width:${progress}%"></span></div>
                        <span class="progress-num">${formatNumber(progress)}%</span>
                    </div>
                </div>
            </div>`;
        }).join('')}</div>`;
    }

    /* ======================================================================
       Reports
       ====================================================================== */
    const reportState = { key: null, data: null, loading: false };

    function initReports() {
        const root = $('#reports-root');
        if (!root) return;

        $$('.report-item').forEach((button) => {
            button.addEventListener('click', () => loadReport(button.dataset.report));
        });
        $('#report-refresh')?.addEventListener('click', () => loadReport(reportState.key));
        $('#report-reload')?.addEventListener('click', () => loadReport(reportState.key));
        $('#report-export')?.addEventListener('click', exportReportCsv);
        initReportFilters();

        const first = $('.report-item');
        if (first) loadReport(first.dataset.report);
    }

    function initReportFilters() {
        const month = $('#report-month');
        const quarter = $('#report-quarter');
        const year = $('#report-year');
        if (!month || !quarter || !year) return;

        const apply = () => {
            const from = $('#report-from');
            const to = $('#report-to');
            const now = new Date();
            let selectedYear = Number(year.value);

            if (!selectedYear && (month.value || quarter.value)) {
                selectedYear = now.getFullYear();
                const currentOption = Array.from(year.options).find((option) => option.value === String(selectedYear));
                if (currentOption) year.value = String(selectedYear);
            }
            if (!selectedYear) selectedYear = now.getFullYear();

            if (month.value) {
                const m = Number(month.value);
                const lastDay = new Date(selectedYear, m, 0).getDate();
                from.value = `${selectedYear}-${String(m).padStart(2, '0')}-01`;
                to.value = `${selectedYear}-${String(m).padStart(2, '0')}-${String(lastDay).padStart(2, '0')}`;
            } else if (quarter.value) {
                const startMonth = (Number(quarter.value) - 1) * 3 + 1;
                const endMonth = startMonth + 2;
                const lastDay = new Date(selectedYear, endMonth, 0).getDate();
                from.value = `${selectedYear}-${String(startMonth).padStart(2, '0')}-01`;
                to.value = `${selectedYear}-${String(endMonth).padStart(2, '0')}-${String(lastDay).padStart(2, '0')}`;
            } else if (year.value) {
                from.value = `${selectedYear}-01-01`;
                to.value = `${selectedYear}-12-31`;
            } else {
                from.value = '';
                to.value = '';
            }

            loadReport(reportState.key);
        };

        month.addEventListener('change', () => {
            if (month.value) quarter.value = '';
            apply();
        });
        quarter.addEventListener('change', () => {
            if (quarter.value) month.value = '';
            apply();
        });
        year.addEventListener('change', apply);

        ['#report-from', '#report-to'].forEach((selector) => {
            $(selector)?.addEventListener('change', () => {
                month.value = '';
                quarter.value = '';
                year.value = '';
            });
        });

        api('/reports/filters').then((data) => {
            const years = (data?.years || []).map(Number).filter((value) => Number.isFinite(value));
            if (!years.length) return;
            year.insertAdjacentHTML('beforeend', years.map((value) => `<option value="${value}">${value}</option>`).join(''));
        }).catch(() => {
            // Không chặn trang báo cáo nếu danh sách năm tải thất bại.
        });
    }

    async function loadReport(key) {
        if (!key) return;
        reportState.key = key;
        $$('.report-item').forEach((button) => button.classList.toggle('is-active', button.dataset.report === key));

        const loading = $('#report-loading');
        const table = $('#report-table');
        const empty = $('#report-empty');
        if (loading) loading.hidden = false;
        if (table) table.hidden = true;
        if (empty) empty.hidden = true;

        const params = new URLSearchParams();
        const from = $('#report-from')?.value;
        const to = $('#report-to')?.value;
        if (from) params.set('date_from', from);
        if (to) params.set('date_to', to);

        try {
            const data = await api(`/reports/${encodeURIComponent(key)}?${params.toString()}`);
            reportState.data = data;
            renderReport(data);
        } catch (error) {
            toast(error.message, 'error');
            if (empty) empty.hidden = false;
        } finally {
            if (loading) loading.hidden = true;
        }
    }

    function reportCell(column, value) {
        if (value === null || value === undefined || value === '') return '<span class="cell-muted">—</span>';
        if (isMoneyColumn(column)) return `<span class="cell-money">${formatMoney(value)}</span>`;
        if (isPercentColumn(column)) return `<span class="cell-num">${formatNumber(value, 1)}%</span>`;
        if (column.type === 'number' || column.type === 'decimal') return `<span class="cell-num">${formatNumber(value, 2)}</span>`;
        if (column.type === 'date') return formatDate(value);
        return `<span class="cell-ellipsis" title="${esc(value)}">${esc(value)}</span>`;
    }

    function renderReport(data) {
        const title = $('#report-title');
        const desc = $('#report-desc');
        const head = $('#report-head');
        const body = $('#report-body');
        const foot = $('#report-foot');
        const table = $('#report-table');
        const empty = $('#report-empty');
        const note = $('#report-note');

        if (title) title.textContent = data.title;
        if (desc) desc.textContent = data.desc;
        if (head) {
            head.innerHTML = data.columns.map((column) => {
                const numeric = isMoneyColumn(column) || isPercentColumn(column) || ['number', 'decimal'].includes(column.type);
                return `<th class="${numeric ? 'num' : ''}">${esc(column.label)}</th>`;
            }).join('');
        }

        const rows = data.rows || [];
        if (body) {
            body.innerHTML = rows.map((row) => `<tr>${data.columns.map((column) => `<td class="${isMoneyColumn(column) ? 'num' : ''}">${reportCell(column, row[column.name])}</td>`).join('')}</tr>`).join('');
        }

        if (foot) {
            const hasTotals = data.totals && Object.keys(data.totals).length > 0;
            foot.innerHTML = hasTotals
                ? `<tr>${data.columns.map((column, index) => {
                    if (index === 0) return '<td>Tổng cộng</td>';
                    if (data.totals[column.name] === undefined) return '<td>—</td>';
                    const value = data.totals[column.name];
                    return `<td class="${isMoneyColumn(column) ? 'num' : ''}">${isMoneyColumn(column) ? formatMoney(value) : (isPercentColumn(column) ? formatNumber(value, 1) + '%' : formatNumber(value, 2))}</td>`;
                }).join('')}</tr>`
                : '';
        }

        if (table) table.hidden = rows.length === 0;
        if (empty) empty.hidden = rows.length !== 0;
        if (note) {
            note.textContent = `${rows.length} dòng · Cập nhật ${formatDateTime(data.generated_at)}`;
        }
    }

    function exportReportCsv() {
        const data = reportState.data;
        if (!data || !data.rows?.length) {
            toast('Chưa có dữ liệu để xuất.', 'error');
            return;
        }
        const escapeCsv = (value) => `"${String(value ?? '').replace(/"/g, '""')}"`;
        const lines = [data.columns.map((column) => escapeCsv(column.label)).join(',')];
        data.rows.forEach((row) => {
            lines.push(data.columns.map((column) => escapeCsv(row[column.name])).join(','));
        });
        downloadText('\uFEFF' + lines.join('\r\n'), `lamoc-bao-cao-${data.key}-${new Date().toISOString().slice(0, 10)}.csv`);
        toast('Đã xuất báo cáo CSV.');
    }

    /* Ô tìm kiếm lọc nhanh bảng trên từng trang (trang bảng dữ liệu đã có ô riêng). */
    function initPageSearch() {
        if ($('#resource-search') || $('#page-search') || $('#workshop')) return;

        // Các workspace đã có ô tìm riêng trong bảng: bỏ ô đó, chỉ giữ ô tìm phía trên.
        const stripRoots = [
            '#warehouse-root', '#hr-root', '#aps-root',
            '#orders-root', '#pricing-root', '#quality-root', '#warranty-root',
            '#internal-root', '#intake-root', '#finance-root', '#admin-root',
        ];
        const stripInner = stripRoots.some((selector) => $(selector));

        let scope = null;

        function mount() {
            if ($('#page-search')) return true;
            const wsPanel = $('[id$="-panel"].data-card');
            const reportPanel = $('.report-panel');
            let barParent = null;
            let barBefore = null;
            scope = null;

            if (wsPanel) {
                scope = wsPanel;
                barParent = wsPanel.parentElement;
                barBefore = wsPanel;
            } else if (reportPanel) {
                scope = reportPanel;
                barParent = reportPanel;
                barBefore = reportPanel.querySelector('.report-body');
            } else if ($('#dashboard-root')) {
                scope = $('#dashboard-root');
                barParent = scope;
                barBefore = scope.querySelector('.kpi-grid') || scope.children[1] || null;
            } else {
                const table = $('.page table');
                if (!table) return false;
                const card = table.closest('section, .panel, .data-card') || table.parentElement;
                scope = $('#dashboard-root') || $('.page');
                barParent = card;
                barBefore = card.firstChild;
            }
            if (!barParent || !scope) return false;

            const bar = document.createElement('div');
            bar.className = 'data-toolbar page-search-bar';
            bar.innerHTML = `<div class="toolbar-search"><span class="search-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></span><input type="search" id="page-search" placeholder="Tìm trong bảng này…" autocomplete="off" aria-label="Tìm trong bảng này"></div><span class="page-search-count" id="page-search-count"></span>`;
            barParent.insertBefore(bar, barBefore);

            const input = $('#page-search');
            const count = $('#page-search-count');
            const normalize = (value) => String(value ?? '')
                .toLocaleLowerCase('vi')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/đ/g, 'd');

            function applyFilter() {
                const query = normalize(input.value.trim());
                let visible = 0;
                let total = 0;
                scope.querySelectorAll('table').forEach((table) => {
                    const bodyRows = table.querySelectorAll('tbody tr').length
                        ? table.querySelectorAll('tbody tr')
                        : Array.from(table.querySelectorAll('tr')).filter((row) => !row.closest('thead'));
                    bodyRows.forEach((row) => {
                        total += 1;
                        const match = !query || normalize(row.textContent).includes(query);
                        row.style.display = match ? '' : 'none';
                        if (match) visible += 1;
                    });
                });
                if (!scope.querySelectorAll('table').length) {
                    // Dashboard dùng danh sách dòng thay cho bảng.
                    scope.querySelectorAll('.mini-row').forEach((row) => {
                        total += 1;
                        const match = !query || normalize(row.textContent).includes(query);
                        row.style.display = match ? '' : 'none';
                        if (match) visible += 1;
                    });
                }
                if (count) count.textContent = query ? `${visible}/${total} dòng` : '';
            }

            input.addEventListener('input', applyFilter);

            // Bỏ ô tìm nhỏ bên trong bảng (nếu có) để mỗi trang chỉ còn một ô tìm.
            function stripDuplicates() {
                if (!stripInner) return;
                scope.querySelectorAll('.toolbar-search').forEach((el) => el.remove());
                scope.querySelectorAll('input.ws-search[type="search"]').forEach((el) => el.remove());
            }
            stripDuplicates();

            let scheduled = false;
            const observer = new MutationObserver(() => {
                stripDuplicates();
                if (!input.value.trim() || scheduled) return;
                scheduled = true;
                requestAnimationFrame(() => {
                    scheduled = false;
                    applyFilter();
                });
            });
            observer.observe(scope, { childList: true, subtree: true });
            applyFilter();
            return true;
        }

        if (!mount()) {
            // Bảng được tải bằng JS sau: chờ xuất hiện rồi mới gắn ô tìm.
            const page = $('.page');
            if (!page) return;
            const retry = new MutationObserver(() => {
                if (mount()) retry.disconnect();
            });
            retry.observe(page, { childList: true, subtree: true });
        }
    }

    /* ======================================================================
       Boot
       ====================================================================== */
    document.addEventListener('DOMContentLoaded', () => {
        initShell();
        initAuthUi();
        flashMessages();

        if ($('#resource-root')) initResource();
        initPageSearch();
        if ($('#dashboard-root')) initDashboard();
        document.addEventListener('workshop:updated', initDashboard);
        if ($('#reports-root')) initReports();
    });
})();
