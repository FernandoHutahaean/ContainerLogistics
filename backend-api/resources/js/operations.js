import './echo';

const appConfig = window.pjlConfig;
const baseUrl = appConfig.baseUrl.replace(/\/+$/, '');
const apiBaseUrl = `${appConfig.apiBaseUrl.replace(/\/+$/, '')}/v1`;
const loginUrl = appConfig.loginUrl;
const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
const role = document.body.dataset.userRole;
let dashboardMiniMap = null;
let dashboardMiniMarkers = new Map();
const pageTitles = {
    dashboard: [role === 'super_admin' ? 'Dashboard Eksekutif' : (role === 'mekanik' ? 'Dashboard Bengkel & Armada' : 'Dashboard Operasional'), 'PJL'],
    workshop: ['Dashboard Bengkel & Armada', 'PJL'],
    'delivery-orders': ['Delivery Order', 'OPERASIONAL'], trips: ['Live GPS & Bukti Foto', 'OPERASIONAL'],
    chat: ['Chat Supir Operasional', 'OPERASIONAL'],
    customers: ['Master Customer', 'MASTER DATA'],
    units: ['Master Unit Armada', 'MASTER DATA'], drivers: ['Master Supir', 'MASTER DATA'],
    containers: ['Kontainer', 'MASTER DATA'], maintenances: ['Transaksi Maintenance', 'BENGKEL'],
    'fleet-status': ['Status Armada & Kunci Unit', 'BENGKEL'],
    'maintenance-history': ['Riwayat Servis & Sparepart', 'BENGKEL'],
    invoices: ['Invoice & Tagihan', 'KEUANGAN'], reports: ['Laporan Operasional', 'LAPORAN'],
};
let cachedPorts = null;
let chatState = { conversations: [], selectedId: null, messages: [] };
let workshopChannel = null;
const OSM_TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const JAWA_SUMATRA_CENTER = [-5.80, 105.80];
const JAWA_SUMATRA_ZOOM = 6;
const state = {
    page: document.body.dataset.initialPage || new URLSearchParams(location.search).get('page') || 'dashboard',
    pageNumber: 1, search: new URLSearchParams(location.search).get('search') || '', period: '7d', loading: false, tripFilter: 'active', tripSearch: '', trips: [], fleetFilter: 'all',
    orderFilters: { status: 'all', dateFrom: '', dateTo: '', customerId: 'all', driverId: 'all' },
};
const pendingPaymentRetries = new Map();
const pendingExportRequests = new Map();
let tripPollingTimer = null;
let trackingMap = null;
let trackingMarkers = new Map();
let trackingCheckpointMarkers = new Map();
let trackingChannel = null;
let trackingPath = null;
let selectedTripId = null;
let tripPhotoRequest = 0;
let trackingAutoFit = true;
const deliveryCheckpointStages = [
    ['CP1_BERANGKAT', 'Berangkat dari Pool'],
    ['CP2_TIBA_DEPO', 'Tiba di Depo Pengambilan'],
    ['CP3_KELUAR_DEPO', 'Keluar Depo menuju Customer'],
    ['CP4_TIBA_TUJUAN', 'Tiba & bongkar di Gudang Customer'],
    ['CP5_KEMBALI_DEPO', 'Kembali ke Depo Pengembalian'],
    ['CP6_SELESAI', 'Selesai drop kontainer kosong'],
];
const $ = (selector, root = document) => root.querySelector(selector);
const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = String(text);
    return node;
};
const formatDate = value => value ? new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(value)) : '-';
const formatMoney = value => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value || 0));
const toLocalInput = value => {
    const date = value ? new Date(value) : new Date();
    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
    return local.toISOString().slice(0, 16);
};
const uuid = () => crypto.randomUUID();

function appUrl(path) {
    return `${baseUrl}/${String(path).replace(/^\/+/, '')}`;
}

function publicAssetUrl(value) {
    if (!value) return '';
    const source = String(value);
    try {
        const parsed = new URL(source, `${baseUrl}/`);
        const storagePath = parsed.pathname.indexOf('/storage/');
        if (storagePath !== -1) {
            return `${baseUrl}${parsed.pathname.slice(storagePath)}${parsed.search}${parsed.hash}`;
        }
        if (/^[a-z][a-z\d+.-]*:/i.test(source)) return parsed.href;
    } catch {}
    return appUrl(`storage/${source.replace(/^(?:\/|storage\/)+/i, '')}`);
}

class ApiError extends Error {
    constructor(status, payload) {
        super(payload?.message || 'Permintaan gagal.');
        this.status = status;
        this.payload = payload || {};
    }
}

async function api(path, options = {}) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(options.headers || {}) };
    if (options.body && !(options.body instanceof FormData)) headers['Content-Type'] = 'application/json';
    if (options.key) headers['Idempotency-Key'] = options.key;
    let response;
    try {
        response = await fetch(`${apiBaseUrl}${path.startsWith('/') ? path : `/${path}`}`, {
            method: options.method || 'GET', credentials: 'same-origin', headers,
            ...(options.body ? { body: options.body instanceof FormData ? options.body : JSON.stringify(options.body) } : {}),
        });
    } catch {
        throw new ApiError(0, { message: 'Jaringan terputus. Periksa koneksi lalu coba lagi.' });
    }
    if (response.status === 204) return null;
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new ApiError(response.status, payload);
    return payload;
}

async function webData(path) {
    const response = await fetch(appUrl(path), { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new ApiError(response.status, payload);
    return payload;
}

function toast(message, type = 'success') {
    const node = el('div', `toast ${type}`, message);
    node.setAttribute('role', type === 'error' ? 'alert' : 'status');
    document.body.append(node);
    setTimeout(() => node.remove(), 4200);
}
function fail(error) {
    if (error.status === 401 || error.status === 419) {
        window.location.assign(loginUrl);
        return;
    }
    toast(error.message, 'error');
    const region = $('#alert-region');
    if (region) {
        region.replaceChildren();
        const note = el('div', 'alert alert-danger');
        const copy = el('div', 'alert-copy');
        copy.append(el('span', 'alert-message', error.message));
        if (error.payload?.request_id) copy.append(el('small', 'cell-muted', `ID dukungan: ${error.payload.request_id}`));
        note.append(copy);
        if (error.status === 0 || error.status >= 500) note.append(button('Coba lagi', () => loadPage(), 'button-quiet'));
        region.append(note);
    }
    const workspace = $('#workspace');
    if (workspace?.querySelector('.loading-state')) {
        const errorState = el('div', 'loading-state');
        errorState.append(el('p', '', `Data gagal dimuat: ${error.message}`));
        errorState.append(button('Coba lagi', () => loadPage(), 'button-primary'));
        workspace.replaceChildren(errorState);
    }
}
function setLoading(container, message = 'Memuat data...') {
    container.replaceChildren();
    const inner = el('div', 'loading-state');
    inner.append(el('span', 'spinner'), el('p', '', message));
    container.append(inner);
}
function statusBadge(status, label = status) {
    return el('span', `status-badge status-${String(status).replaceAll(' ', '_')}`, label);
}
function button(text, action, style = 'button-quiet') {
    const node = el('button', `button button-small ${style}`, text);
    node.type = 'button';
    if (typeof action === 'function') node.addEventListener('click', action);
    return node;
}
function actionDialog({ title, description, confirmText = 'Simpan', danger = false, fields = [] }) {
    return new Promise(resolve => {
        const dialog = el('dialog', 'dialog action-dialog');
        const form = el('form', 'dialog-form');
        const heading = el('div', 'dialog-heading');
        const copy = el('div');
        copy.append(el('p', 'eyebrow', 'KONFIRMASI TINDAKAN'), el('h2', '', title), el('p', 'muted', description));
        const close = el('button', 'icon-button', '×'); close.type = 'button'; close.setAttribute('aria-label', 'Tutup');
        close.addEventListener('click', () => dialog.close());
        heading.append(copy, close);
        const grid = el('div', 'form-grid');
        fields.forEach(field => {
            const label = el('label', field.full ? 'field-span' : '');
            label.append(el('span', '', field.label));
            const input = field.type === 'textarea' ? el('textarea') : el('input');
            if (input.tagName === 'INPUT') input.type = field.type || 'text';
            input.name = field.name;
            input.required = Boolean(field.required);
            if (field.min !== undefined) input.min = field.min;
            if (field.step !== undefined) input.step = field.step;
            if (field.maxLength) input.maxLength = field.maxLength;
            if (field.placeholder) input.placeholder = field.placeholder;
            if (field.value !== undefined && field.type !== 'checkbox') input.value = field.value;
            if (field.type === 'checkbox') {
                const line = el('span', 'check-label');
                line.append(input, el('span', '', field.label));
                label.replaceChildren(line);
            } else label.append(input);
            grid.append(label);
        });
        const actions = el('div', 'dialog-actions');
        const cancel = el('button', 'button button-quiet', 'Batal'); cancel.type = 'button'; cancel.addEventListener('click', () => dialog.close());
        const submit = el('button', `button ${danger ? 'button-danger' : 'button-primary'}`, confirmText); submit.type = 'submit';
        actions.append(cancel, submit);
        form.append(heading, grid, actions);
        dialog.append(form); document.body.append(dialog);
        let result = null;
        form.addEventListener('submit', event => {
            event.preventDefault();
            result = Object.fromEntries(new FormData(form).entries());
            dialog.close();
        });
        dialog.addEventListener('close', () => { dialog.remove(); resolve(result); }, { once: true });
        dialog.showModal();
        fields.find(field => field.required)?.name && form.elements[fields.find(field => field.required).name]?.focus();
    });
}
async function confirmAction(title, description, confirmText = 'Konfirmasi', danger = false) {
    return (await actionDialog({ title, description, confirmText, danger })) !== null;
}
function empty(message, title = 'Belum ada data') {
    const box = el('div', 'empty-state');
    box.append(el('span', 'empty-mark', '—'), el('strong', '', title), el('p', '', message));
    return box;
}
function makeTable(columns, rows, pagination = null) {
    const panel = el('div', 'table-panel');
    const scroll = el('div', 'table-scroll');
    const table = el('table');
    const thead = el('thead');
    const headRow = el('tr');
    columns.forEach(column => headRow.append(el('th', '', column)));
    thead.append(headRow);
    const tbody = el('tbody');
    rows.forEach(row => {
        const tr = el('tr');
        row.forEach((value, index) => {
            const td = el('td');
            td.dataset.label = columns[index] || '';
            if (value instanceof Node) td.append(value); else td.textContent = value ?? '-';
            tr.append(td);
        });
        tbody.append(tr);
    });
    table.append(thead, tbody);
    scroll.append(table);
    panel.append(scroll);
    if (pagination) {
        const footer = el('div', 'pagination');
        footer.append(el('span', '', `Halaman ${pagination.current_page} dari ${pagination.last_page} · ${pagination.total} data`));
        const controls = el('div');
        const prev = el('button', '', 'Sebelumnya');
        prev.disabled = pagination.current_page <= 1;
        prev.onclick = () => { state.pageNumber--; loadPage(); };
        const next = el('button', '', 'Berikutnya');
        next.disabled = pagination.current_page >= pagination.last_page;
        next.onclick = () => { state.pageNumber++; loadPage(); };
        controls.append(prev, document.createTextNode('  '), next);
        footer.append(controls);
        panel.append(footer);
    }
    return panel;
}
function pageHeading(title, description, actionText, action) {
    const head = el('div', 'section-head');
    const copy = el('div');
    copy.append(el('h2', '', title), el('p', '', description));
    head.append(copy);
    if (actionText) head.append(button(actionText, action, 'button-primary'));
    return head;
}
function requireRole(allowed) {
    if (!allowed.includes(role)) {
        $('#workspace').replaceChildren(empty('Role akun Anda tidak memiliki akses ke modul ini.', 'Akses dibatasi'));
        return false;
    }
    return true;
}

function kpiCard(label, value, meta, icon, tint, color, bars) {
    const card = el('article', 'stat-card');
    const top = el('div', 'stat-card-top');
    top.append(el('span', 'stat-label', label), el('span', 'stat-icon', icon));
    card.append(top, el('strong', 'stat-value', value), el('span', 'stat-meta', meta));
    return card;
}

function statusLabel(status) {
    return ({
        draft: 'Draft', confirmed: 'Siap berangkat', in_progress: 'Berlangsung', completed: 'Selesai',
        cancelled: 'Dibatalkan', assigned: 'Ditugaskan', accepted: 'Diterima', in_transit: 'Dalam perjalanan',
        arrived: 'Tiba di tujuan', failed: 'Kendala', scheduled: 'Terjadwal', tersedia: 'Tersedia',
        dalam_perjalanan: 'Sedang Jalan', terkunci_servis: 'Terkunci Servis',
    })[status] || String(status || '-').replaceAll('_', ' ');
}
function paymentLabel(status) {
    return ({
        draft: 'Draft', issued: 'Terbit', void: 'Dibatalkan', paid: 'Lunas', unpaid: 'Belum dibayar',
        partially_paid: 'Dibayar sebagian',
    })[status] || statusLabel(status);
}

function statusDonut(title, counts = {}, entries = [], withPeriod = false) {
    const panel = el('section', 'panel');
    const heading = el('div', 'donut-toolbar');
    const titleNode = el('div');
    titleNode.append(el('h2', '', title), el('p', 'panel-intro', 'Distribusi status operasional'));
    heading.append(titleNode);
    if (withPeriod) {
        const select = el('select');
        [['today', 'Hari ini'], ['7d', '7 hari terakhir'], ['30d', '30 hari terakhir']].forEach(([value, label]) => select.add(new Option(label, value)));
        select.value = state.period;
        select.setAttribute('aria-label', 'Rentang statistik');
        select.addEventListener('change', () => { state.period = select.value; loadDashboard(); });
        heading.append(select);
    }
    const total = entries.reduce((sum, [key]) => sum + Number(counts[key] || 0), 0);
    const chart = el('div', 'donut-chart');
    let progress = 0;
    const segments = entries.map(([key, label, color]) => {
        const count = Number(counts[key] || 0);
        const start = progress;
        progress += total ? (count / total) * 100 : 0;
        return { key, label, color, count, start, end: progress };
    });
    chart.style.background = total
        ? `conic-gradient(${segments.map(segment => `${segment.color} ${segment.start}% ${segment.end}%`).join(', ')})`
        : 'conic-gradient(#e2e8f0 0 100%)';
    const wrap = el('div', 'donut-wrap');
    const center = el('div', 'donut-center');
    center.append(el('strong', '', total), el('span', '', 'Total'));
    wrap.append(chart, center);
    const legend = el('div', 'donut-legend');
    segments.forEach(segment => {
        const row = el('div', 'legend-row');
        const dot = el('i'); dot.style.background = segment.color;
        const percentage = total ? Math.round((segment.count / total) * 100) : 0;
        row.append(dot, el('span', '', segment.label), el('strong', '', `${segment.count} · ${percentage}%`));
        legend.append(row);
    });
    const body = el('div', 'donut-card');
    body.append(wrap, legend);
    panel.append(heading, body);
    return panel;
}

function renderFleetStatusCompact(counts = {}) {
    const panel = el('section', 'panel fleet-compact-panel');
    const head = el('div', 'section-head');
    head.append(el('h2', '', 'Status Unit Armada'));
    if (role === 'super_admin' || role === 'mekanik') {
        head.append(button('Kelola Bengkel →', () => navigate('maintenances'), 'button-quiet button-small'));
    }
    const grid = el('div', 'fleet-compact-grid');
    [
        ['Siap Jalan', Number(counts.tersedia || 0), 'is-good'],
        ['Bertugas', Number(counts.dalam_perjalanan || 0), 'is-navy'],
        ['Bengkel / Kunci', Number(counts.terkunci_servis || 0), 'is-danger'],
    ].forEach(([label, val, cls]) => {
        const item = el('div', `fleet-compact-item ${cls}`);
        item.append(el('span', 'fleet-compact-label', label), el('strong', 'fleet-compact-val', val.toLocaleString('id-ID')));
        grid.append(item);
    });
    panel.append(head, grid);
    return panel;
}

function renderRecentOrders(orders = []) {
    const panel = el('section', 'panel recent-orders-panel');
    panel.append(pageHeading('Pengiriman Aktif', 'Pembaruan Delivery Order terbaru.', 'Lihat Semua', () => navigate('delivery-orders')));
    if (!orders.length) {
        panel.append(empty('Order yang dibuat akan muncul di daftar ini.', 'Belum ada Delivery Order'));
        return panel;
    }
    orders.slice(0, 5).forEach(order => {
        const row = el('div', 'list-row');
        const copy = el('span', 'list-row-copy');
        copy.append(el('strong', '', order.number || 'DO'), el('small', '', `${order.customer || 'Customer'} · ${order.destination || 'Tujuan belum diisi'}`));
        const tail = el('span', 'list-row-tail');
        tail.append(statusBadge(order.status, statusLabel(order.status)));
        row.append(copy, tail);
        panel.append(row);
    });
    return panel;
}

function renderTopDrivers(drivers = []) {
    const panel = el('section', 'panel');
    panel.append(el('h2', '', 'Supir terbaik'), el('p', 'panel-intro', 'Perjalanan selesai dalam rentang terpilih'));
    if (!drivers.length || drivers.every(driver => Number(driver.completed_trips) === 0)) {
        panel.append(empty('Peringkat muncul setelah perjalanan selesai.', 'Belum ada perjalanan selesai'));
        return panel;
    }
    const topValue = Math.max(...drivers.map(driver => Number(driver.completed_trips)));
    const list = el('div', 'rank-list');
    drivers.forEach((driver, index) => {
        const row = el('div', 'rank-row');
        row.append(el('span', 'rank-number', String(index + 1)));
        const avatar = el('span', 'rank-avatar');
        if (driver.photo) {
            const image = el('img'); image.src = driver.photo; image.alt = `Foto ${driver.name}`;
            image.onerror = () => image.remove(); avatar.append(image);
        } else avatar.textContent = String(driver.name || 'S').slice(0, 1).toUpperCase();
        const copy = el('span', 'rank-copy');
        copy.append(el('strong', '', driver.name), el('small', '', driver.code || 'Supir PJL'));
        row.append(avatar, copy, el('strong', 'rank-value', `${driver.completed_trips} DO`));
        const track = el('span', 'rank-track');
        const fill = el('i'); fill.style.width = `${topValue ? (Number(driver.completed_trips) / topValue) * 100 : 0}%`;
        track.append(fill); row.append(track); list.append(row);
    });
    panel.append(list);
    return panel;
}

function renderMiniBarSeries(title, points, field, color, formatter) {
    const values = points.map(point => Number(point[field] || 0));
    const total = values.reduce((sum, value) => sum + value, 0);
    const peak = Math.max(1, ...values);
    const series = el('section', 'mini-chart-series');
    series.style.setProperty('--chart-color', color);
    const heading = el('div', 'mini-chart-heading');
    heading.append(el('strong', '', title), el('span', '', formatter(total)));
    const bars = el('div', 'mini-bar-chart');
    bars.style.setProperty('--point-count', String(Math.max(points.length, 1)));
    bars.setAttribute('role', 'img');
    bars.setAttribute('aria-label', `${title}: ${formatter(total)} total`);
    points.forEach((point, index) => {
        const value = Number(point[field] || 0);
        const column = el('span', 'mini-chart-point');
        const date = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', timeZone: 'UTC' })
            .format(new Date(`${point.date}T00:00:00Z`));
        column.title = `${date}: ${formatter(value)}`;
        const track = el('span', 'mini-chart-track');
        const bar = el('i', 'mini-chart-bar');
        bar.style.height = `${Math.max(2, (value / peak) * 68)}px`;
        track.append(bar);
        const showDate = points.length <= 7 || index === 0 || index === points.length - 1 || index % Math.ceil(points.length / 6) === 0;
        column.append(track, el('span', 'mini-chart-label', showDate ? date : ''));
        bars.append(column);
    });
    series.append(heading, bars);
    return series;
}

function renderRevenuePanel(chart = {}, period = '7d') {
    const panel = el('section', 'panel revenue-panel');
    const periodLabel = { today: 'Hari ini', '7d': '7 hari terakhir', '30d': '30 hari terakhir' }[period] || '7 hari terakhir';
    const heading = el('div', 'revenue-panel-heading');
    const title = el('div');
    title.append(el('h2', '', 'Pengiriman & pendapatan'), el('p', 'panel-intro', 'Pendapatan lunas dan DO pada rentang terpilih'));
    heading.append(title, el('span', 'period-chip', periodLabel));
    const summary = el('div', 'revenue-summary');
    const orderTotal = el('div', 'revenue-total');
    orderTotal.append(el('span', '', 'Total pengiriman'), el('strong', '', Number(chart.orders_total || 0).toLocaleString('id-ID')));
    const paidTotal = el('div', 'revenue-total');
    paidTotal.append(el('span', '', 'Pendapatan lunas'), el('strong', '', formatMoney(chart.paid_revenue_total || 0)));
    summary.append(orderTotal, paidTotal);
    const points = chart.points || [];
    const series = el('div', 'revenue-series-grid');
    series.append(
        renderMiniBarSeries('Delivery Order', points, 'orders', 'var(--pjl-blue)', value => `${value.toLocaleString('id-ID')} DO`),
        renderMiniBarSeries('Pendapatan lunas', points, 'paid_revenue', 'var(--pjl-sky)', formatMoney),
    );
    panel.append(heading, summary, series);
    return panel;
}

function renderDashboardInsights(data = {}) {
    const insightGrid = el('div', 'dashboard-insight-grid');
    insightGrid.append(renderRevenuePanel(data.revenue_chart || {}, data.period));
    if (role === 'admin') {
        insightGrid.append(statusDonut('Status armada', data.fleet_status || {}, [
            ['tersedia', 'Tersedia', '#10b981'], ['dalam_perjalanan', 'Dalam perjalanan', '#2563eb'],
            ['terkunci_servis', 'Terkunci servis', '#ef4444'],
        ]));
    }
    return insightGrid;
}
function renderWorkshopSummary(workshop = {}) {
    const section = el('section', 'workspace');
    const columns = el('div', 'dashboard-ops-grid');
    const recent = el('section', 'panel');
    recent.append(pageHeading('Servis & Pekerjaan Bengkel Terbaru', 'Pantau progres perawatan dan kesiapan armada.', 'Kelola Maintenance →', () => navigate('maintenances')));
    const services = workshop.recent_services || [];
    if (services.length) {
        services.forEach(service => {
            const row = el('div', 'list-row');
            const copy = el('span', 'list-row-copy');
            copy.append(el('strong', '', `${service.unit || 'Unit'} · ${service.number}`), el('small', '', service.complaint || 'Pekerjaan servis'));
            const tail = el('span', 'list-row-tail');
            tail.append(statusBadge(service.status, statusLabel(service.status)));
            row.append(copy, tail); recent.append(row);
        });
    } else recent.append(empty('Jadwal servis yang dicatat mekanik akan tampil di sini.', 'Belum ada servis'));
    const rightCol = el('div', 'dashboard-right-col');
    rightCol.append(renderFleetStatusCompact(workshop.unit_status || {}));
    columns.append(recent, rightCol);
    section.append(columns);
    return section;
}

function renderLockedOrders(orders = []) {
    if (!orders.length) return null;
    const panel = el('section', 'locked-warning');
    const copy = el('div');
    copy.append(el('strong', '', 'Perlu ditinjau: DO memakai unit terkunci servis'), el('p', '', 'Jangan mulai perjalanan sebelum unit dinyatakan siap.'));
    const list = el('div', 'locked-warning-list');
    orders.forEach(order => list.append(el('span', '', `${order.number} · ${order.unit || 'Unit'} · ${order.customer || 'Customer'}`)));
    panel.append(copy, list);
    return panel;
}

function renderPendingAccountsNotice(count) {
    const notice = el('a', 'pending-account-notice');
    notice.href = window.pjlAccountApprovalUrl || '/admin/accounts/pending';
    notice.setAttribute('aria-label', `${count} akun menunggu persetujuan Super Admin`);
    const badge = el('span', 'pending-account-count', count > 99 ? '99+' : String(count));
    const copy = el('span', 'pending-account-copy');
    copy.append(
        el('strong', '', `${count.toLocaleString('id-ID')} akun menunggu persetujuan`),
        el('small', '', 'Tinjau pendaftar baru sebelum akses diberikan.'),
    );
    notice.append(badge, copy, el('span', 'pending-account-action', 'Tinjau akun'));
    return notice;
}

function destroyDashboardMiniMap() {
    dashboardMiniMap?.remove();
    dashboardMiniMap = null;
    dashboardMiniMarkers.clear();
}

function renderDashboardLiveMapCard() {
    const panel = el('section', 'panel dashboard-map-panel');
    const head = el('div', 'dashboard-map-head');
    const titleBox = el('div');
    titleBox.append(
        el('h2', '', 'Peta Armada Aktif (Koridor Jawa–Sumatra)'),
        el('p', 'panel-intro', 'Posisi armada aktif diperbarui otomatis secara real-time · OpenStreetMap.'),
    );
    const actions = el('div', 'dashboard-map-actions');
    actions.append(button('Monitor Penuh →', () => navigate('trips'), 'button-primary'));
    head.append(titleBox, actions);
    const mapBox = el('div', 'dashboard-mini-map');
    mapBox.id = 'dashboard-mini-map';
    mapBox.setAttribute('role', 'region');
    mapBox.setAttribute('aria-label', 'Peta ringkasan Live GPS armada');
    panel.append(head, mapBox);
    return panel;
}

async function loadPortLocations(map) {
    if (!map || !window.L) return;
    try {
        if (!cachedPorts) {
            const res = await fetch(`${appConfig.apiBaseUrl.replace(/\/+$/, '')}/locations`, { headers: { Accept: 'application/json' } });
            const json = await res.json();
            cachedPorts = json.data || [];
        }
        cachedPorts.forEach(port => {
            const marker = window.L.circleMarker([Number(port.latitude), Number(port.longitude)], {
                radius: 5,
                color: '#ffffff',
                weight: 1.5,
                fillColor: port.island === 'Sumatra' ? '#0284c7' : '#144485',
                fillOpacity: 0.78,
            }).addTo(map);
            marker.bindTooltip(`${port.name} (${port.island})`);
        });
    } catch {}
}

async function initDashboardMiniMap() {
    destroyDashboardMiniMap();
    const container = $('#dashboard-mini-map');
    if (!container || !window.L) return;
    ensureTrackingChannel();
    dashboardMiniMap = window.L.map(container, { scrollWheelZoom: false }).setView(JAWA_SUMATRA_CENTER, JAWA_SUMATRA_ZOOM);
    window.L.tileLayer(OSM_TILES, {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(dashboardMiniMap);
    dashboardMiniMap.attributionControl.setPrefix(false);
    window.setTimeout(() => dashboardMiniMap?.invalidateSize(), 60);
    loadPortLocations(dashboardMiniMap);
    try {
        const activeTrips = await Promise.all(['in_transit', 'arrived', 'assigned'].map(status => api(`/trips?status=${status}&per_page=30`)));
        const trips = activeTrips.flatMap(res => res.data || []);
        state.trips = trips;
        updateDashboardMiniMap(trips);
    } catch {}
}

function updateDashboardMiniMap(trips = []) {
    if (!dashboardMiniMap || !window.L) return;
    const L = window.L;
    const bounds = [];
    const seen = new Set();
    trips.forEach(trip => {
        const point = trip.last_location;
        if (!validLocation(point)) return;
        const id = Number(trip.id);
        seen.add(id);
        const latLng = [Number(point.latitude), Number(point.longitude)];
        bounds.push(latLng);
        const existing = dashboardMiniMarkers.get(id);
        if (existing) {
            existing.setLatLng(latLng);
        } else {
            const marker = L.circleMarker(latLng, {
                radius: 9,
                color: '#ffffff',
                weight: 3,
                fillColor: '#0b3b8c',
                fillOpacity: 1,
            }).addTo(dashboardMiniMap);
            marker.bindTooltip(`${trip.unit?.license_plate || trip.number} · ${trip.driver?.name || 'Supir'}`);
            marker.on('click', () => { selectedTripId = id; navigate('trips'); });
            dashboardMiniMarkers.set(id, marker);
        }
    });
    dashboardMiniMarkers.forEach((marker, id) => {
        if (!seen.has(id)) {
            marker.remove();
            dashboardMiniMarkers.delete(id);
        }
    });
    if (bounds.length === 1) dashboardMiniMap.setView(bounds[0], 13);
    else if (bounds.length > 1) dashboardMiniMap.fitBounds(L.latLngBounds(bounds).pad(0.2));
}

async function loadDashboard() {
    const workshopPage = state.page === 'workshop';
    if (!requireRole(workshopPage ? ['super_admin', 'mekanik'] : ['super_admin', 'admin'])) return;
    const response = await webData(`/admin/dashboard-data?period=${encodeURIComponent(state.period)}`);
    const data = response.data;
    const workshop = data.workshop || {};
    const metrics = workshopPage || role === 'mekanik' ? workshop : (data.metrics || {});
    const stats = $('#stats-grid');
    const isWorkshop = workshopPage || role === 'mekanik';
    const cards = isWorkshop ? [
        ['Unit Siap Jalan', metrics.units_available, 'Tersedia untuk penugasan DO', '✓', '#f8fafc', '#64748b', []],
        ['Unit Auto-Lock', metrics.units_in_service, 'Terkunci selama perbaikan bengkel', '⚙', '#f8fafc', '#64748b', []],
        ['Servis Selesai', metrics.services_completed, 'Terselesaikan bulan ini', '↗', '#f8fafc', '#64748b', []],
        ['Biaya Servis', formatMoney(metrics.service_cost), 'Realisasi pemeliharaan bulan ini', 'Rp', '#f8fafc', '#64748b', []],
    ] : (role === 'super_admin' ? [
        ['Total DO Hari Ini', metrics.orders_today, 'Order dibuat hari ini', '▤', '#f8fafc', '#64748b', []],
        ['Perjalanan Aktif', metrics.trips_active, 'Armada sedang beroperasi', '↗', '#f8fafc', '#64748b', []],
        ['Akun Menunggu Persetujuan', Number(data.pending_accounts || 0), 'Pendaftar baru perlu ditinjau', '◷', '#f8fafc', '#64748b', []],
        ['Pendapatan Lunas', formatMoney(data.revenue_chart?.paid_revenue_total || 0), 'Periode statistik terpilih', 'Rp', '#f8fafc', '#64748b', []],
    ] : [
        ['Total DO Hari Ini', metrics.orders_today, 'Order dibuat hari ini', '▤', '#f8fafc', '#64748b', []],
        ['Perjalanan Aktif', metrics.trips_active, 'Supir sedang di lapangan', '↗', '#f8fafc', '#64748b', []],
        ['Menunggu Berangkat', metrics.trips_waiting, 'Penugasan siap dimulai', '◷', '#f8fafc', '#64748b', []],
        ['Tingkat Selesai', `${metrics.completion_rate || 0}%`, 'Periode statistik terpilih', '✓', '#f8fafc', '#64748b', []],
    ]);
    stats.replaceChildren(...cards.map(([label, value, meta, icon, tint, color, bars]) => kpiCard(label, value ?? 0, meta, icon, tint, color, bars)));
    if ($('#business-date')) {
        $('#business-date').textContent = new Intl.DateTimeFormat('id-ID', { dateStyle: 'full', timeZone: 'Asia/Jakarta' }).format(new Date(`${data.business_date}T00:00:00`));
    }
    const workspace = $('#workspace');
    workspace.replaceChildren();

    if (isWorkshop) {
        workspace.append(renderWorkshopSummary(workshop));
        return;
    }

    const warning = renderLockedOrders(data.locked_orders || []);
    if (warning) workspace.append(warning);

    const opsGrid = el('div', 'dashboard-ops-grid');
    const rightCol = el('div', 'dashboard-right-col');
    if (role === 'super_admin' && Number(data.pending_accounts) > 0) {
        rightCol.append(renderPendingAccountsNotice(Number(data.pending_accounts)));
    }
    rightCol.append(
        renderRecentOrders(data.recent_orders || []),
        renderFleetStatusCompact(data.fleet_status || workshop.unit_status || {}),
    );
    opsGrid.append(renderDashboardLiveMapCard(), rightCol);
    workspace.append(opsGrid, renderDashboardInsights(data));
    initDashboardMiniMap();
}

async function loadOrders() {
    if (!requireRole(['super_admin', 'admin'])) return;
    $('#stats-grid').replaceChildren();
    const workspace = $('#workspace');
    setLoading(workspace);
    const params = new URLSearchParams({ page: String(state.pageNumber), per_page: '25' });
    if (state.search) params.set('search', state.search);
    const filters = state.orderFilters;
    if (filters.status !== 'all') params.set('status', filters.status);
    if (filters.dateFrom) params.set('date_from', filters.dateFrom);
    if (filters.dateTo) params.set('date_to', filters.dateTo);
    if (filters.customerId !== 'all') params.set('customer_id', filters.customerId);
    if (filters.driverId !== 'all') params.set('driver_id', filters.driverId);
    const [result, customers, drivers] = await Promise.all([
        api(`/delivery-orders?${params}`), api('/customers?per_page=100'), api('/drivers?per_page=100'),
    ]);
    workspace.replaceChildren();
    const toolbar = el('div', 'toolbar');
    const search = el('input', 'filter-input');
    search.placeholder = 'Cari nomor DO atau customer';
    search.value = state.search;
    search.addEventListener('keydown', event => { if (event.key === 'Enter') { state.search = search.value.trim(); state.pageNumber = 1; loadPage(); } });
    const searchButton = button('Cari', () => { state.search = search.value.trim(); state.pageNumber = 1; loadPage(); });
    const status = el('select');
    [['all', 'Semua status'], ['draft', 'Draft'], ['confirmed', 'Siap berangkat'], ['in_progress', 'Dalam perjalanan'], ['completed', 'Selesai'], ['cancelled', 'Dibatalkan']]
        .forEach(([value, label]) => status.add(new Option(label, value)));
    status.value = filters.status;
    status.setAttribute('aria-label', 'Filter status DO');
    status.addEventListener('change', () => { filters.status = status.value; state.pageNumber = 1; loadPage(); });
    const dateFrom = el('input', 'filter-input');
    dateFrom.type = 'date'; dateFrom.value = filters.dateFrom;
    dateFrom.setAttribute('aria-label', 'Tanggal DO dari');
    dateFrom.addEventListener('change', () => {
        if (dateFrom.value && filters.dateTo && dateFrom.value > filters.dateTo) {
            toast('Tanggal dari tidak boleh melewati tanggal sampai.', 'error');
            dateFrom.value = filters.dateFrom;
            return;
        }
        filters.dateFrom = dateFrom.value; state.pageNumber = 1; loadPage();
    });
    const dateTo = el('input', 'filter-input');
    dateTo.type = 'date'; dateTo.value = filters.dateTo;
    dateTo.setAttribute('aria-label', 'Tanggal DO sampai');
    dateTo.addEventListener('change', () => {
        if (dateTo.value && filters.dateFrom && dateTo.value < filters.dateFrom) {
            toast('Tanggal sampai harus sama atau setelah tanggal dari.', 'error');
            dateTo.value = filters.dateTo;
            return;
        }
        filters.dateTo = dateTo.value; state.pageNumber = 1; loadPage();
    });
    const customer = el('select');
    customer.add(new Option('Semua customer', 'all'));
    (customers.data || []).forEach(item => customer.add(new Option(`${item.code} · ${item.name}`, String(item.id))));
    customer.value = filters.customerId;
    customer.setAttribute('aria-label', 'Filter customer');
    customer.addEventListener('change', () => { filters.customerId = customer.value; state.pageNumber = 1; loadPage(); });
    const driver = el('select');
    driver.add(new Option('Semua supir', 'all'));
    (drivers.data || []).forEach(item => driver.add(new Option(`${item.employee_code} · ${item.name}`, String(item.id))));
    driver.value = filters.driverId;
    driver.setAttribute('aria-label', 'Filter supir');
    driver.addEventListener('change', () => { filters.driverId = driver.value; state.pageNumber = 1; loadPage(); });
    toolbar.append(search, searchButton, status, dateFrom, dateTo, customer, driver);
    const wrap = el('div', 'workspace');
    const canDispatch = ['super_admin', 'admin'].includes(role);
    const heading = pageHeading('Delivery Order', 'Buat order, konfirmasi, lalu rencanakan perjalanannya.', canDispatch ? 'Tambah DO' : null);
    heading.querySelector('button')?.setAttribute('data-open-delivery-order', '');
    wrap.append(heading, toolbar);
    if (result.data.length) {
        wrap.append(makeTable(['Nomor / Tanggal', 'Customer', 'Kontainer / Dokumen', 'Rute', 'Kuantitas', 'Status', 'Tindakan'], result.data.map(order => {
            const qty = order.items.reduce((sum, item) => sum + Number(item.quantity), 0);
            const complete = order.items.reduce((sum, item) => sum + Number(item.completed_quantity), 0);
            const actions = el('div', 'row-actions');
            if (canDispatch && order.status === 'draft') {
                actions.append(button('Ubah', () => openOrderDialog(order)));
                actions.append(button('Hapus', () => deleteOrder(order), 'button-danger'));
                actions.append(button('Konfirmasi', () => confirmOrder(order), 'button-primary'));
            }
            if (canDispatch && ['confirmed', 'in_progress'].includes(order.status)) {
                order.items.filter(item => Number(item.quantity) > item.trips.length).forEach(item => actions.append(button(`Tugaskan ${item.trips.length + 1}/${item.quantity}`, () => openAssignment(order, item), 'button-primary')));
            }
            order.items.forEach(item => item.trips.forEach(trip => {
                if (trip.no_surat_jalan_pjl) actions.append(button(`Cetak SJ ${trip.no_surat_jalan_pjl}`, () => window.open(appUrl(`admin/trips/${trip.id}/waybill`), '_blank', 'noopener')));
            }));
            actions.prepend(button('Detail', () => showOrderDetails(order)));
            actions.append(button('Cetak Surat Jalan', () => window.open(appUrl(`admin/delivery-orders/${order.id}/waybill`), '_blank', 'noopener')));
            const container = el('div');
            container.append(el('strong', 'cell-strong', order.nomor_kontainer || 'Belum diisi'), el('small', 'cell-muted', `${order.ukuran_kontainer || order.items[0]?.container_size || '-'} · Segel ${order.nomor_segel || '-'} · NPE ${order.nomor_npe || '-'}`));
            return [el('div', '', `${order.number} · v${order.version}`), formatDate(order.order_date), container,
                `${order.origin_name} - ${order.destination_name}`, `${complete}/${qty}`, statusBadge(order.status, order.status_label), actions];
        }), result.meta));
    } else wrap.append(empty('Ubah pencarian atau buat Delivery Order baru.', 'Tidak ada Delivery Order'));
    workspace.append(wrap);
    await loadCustomersForDialog();
}

async function showOrderDetails(order) {
    try {
        const response = await api(`/delivery-orders/${order.id}`);
        const record = response.data;
        const dialog = el('dialog', 'dialog order-detail-dialog');
        const content = el('div', 'dialog-form');
        const heading = el('div', 'dialog-heading');
        const title = el('div');
        title.append(el('p', 'eyebrow', 'OPERASIONAL / DELIVERY ORDER'), el('h2', '', record.number));
        heading.append(title, button('Tutup', () => dialog.close()));

        const facts = el('div', 'order-detail-grid');
        const factRows = [
            ['Customer', record.customer?.name],
            ['Status', record.status_label || statusLabel(record.status)],
            ['Tanggal muat', formatDate(record.planned_start_at)],
            ['Depo asal', `${record.origin_name || '-'} · ${record.origin_address || '-'}`],
            ['Tujuan', `${record.destination_name || '-'} · ${record.destination_address || '-'}`],
            ['Nomor kontainer', record.nomor_kontainer || 'Belum diisi'],
            ['Ukuran kontainer', record.ukuran_kontainer || record.items?.[0]?.container_size || '-'],
            ['Nomor segel', record.nomor_segel || '-'],
            ['Nomor NPE / pelabuhan', record.nomor_npe || '-'],
            ['Nomor DO perusahaan', record.no_do_perusahaan || '-'],
            ['Kapal / B-L', `${record.nama_kapal || '-'} / ${record.no_bl || '-'}`],
            ['No. AJU', record.no_aju || '-'],
            ['Party / Packages / Metric Ton', `${record.party_kontainer || '-'} / ${record.qty_packages ?? '-'} / ${record.qty_metric_ton ?? '-'}`],
            ['Catatan muatan', record.notes || '-'],
        ];
        facts.replaceChildren(...factRows.map(([label, value]) => {
            const fact = el('div', 'order-detail-fact');
            fact.append(el('span', '', label), el('strong', '', value || '-'));
            return fact;
        }));

        const itemsPanel = el('section', 'order-detail-items');
        itemsPanel.append(el('h3', '', 'Rincian muatan'));
        const itemList = el('div', 'order-item-list');
        (record.items || []).forEach(item => {
            const row = el('div', 'order-item-row');
            const copy = el('div');
            copy.append(el('strong', '', item.cargo_type || 'Muatan'), el('small', '', `${item.container_size} · ${item.quantity} kontainer · ${item.completed_quantity || 0} perjalanan selesai`));
            row.append(copy, el('strong', '', formatMoney(item.unit_price)));
            itemList.append(row);
            (item.trips || []).forEach(trip => {
                const tripRow = el('div', 'order-trip-row');
                const tripLabel = el('span', '', `${trip.no_surat_jalan_pjl || trip.number} · ${trip.number}`);
                tripRow.append(tripLabel, statusBadge(trip.status, statusLabel(trip.status)));
                if (trip.no_surat_jalan_pjl) tripRow.append(button('Cetak Surat Jalan PJL', () => window.open(appUrl(`admin/trips/${trip.id}/waybill`), '_blank', 'noopener')));
                itemList.append(tripRow);
            });
        });
        if (!(record.items || []).length) itemList.append(empty('Rincian muatan belum ditambahkan.', 'Belum ada muatan'));
        itemsPanel.append(itemList);

        const actions = el('div', 'dialog-actions');
        if (record.external_do_url) actions.append(button('Lihat DO perusahaan', () => window.open(record.external_do_url, '_blank', 'noopener')));
        actions.append(button('Cetak Surat Jalan', () => window.open(appUrl(`admin/delivery-orders/${record.id}/waybill`), '_blank', 'noopener'), 'button-primary'));
        content.append(heading, facts, itemsPanel, actions);
        dialog.append(content);
        document.body.append(dialog);
        dialog.addEventListener('close', () => dialog.remove(), { once: true });
        dialog.showModal();
    } catch (error) { fail(error); }
}

async function loadCustomersForDialog() {
    if (!$('#customer-select')) return;
    const [customers, drivers, units] = await Promise.all([
        api('/customers?per_page=100'), api('/drivers?per_page=100'), api('/units?per_page=100'),
    ]);
    const fill = (selector, placeholder, rows, label) => {
        const select = $(selector);
        if (!select) return;
        select.replaceChildren(new Option(placeholder, ''));
        rows.forEach(row => select.add(new Option(label(row), row.id)));
    };
    const activeCustomers = (customers?.data || []).filter(row => row.is_active);
    const availableDrivers = (drivers?.data || []).filter(row => row.is_active && row.status === 'active' && !['nonaktif', 'bertugas'].includes(row.status_tugas));
    const availableUnits = (units?.data || []).filter(row => row.status === 'tersedia' && row.administrative_status === 'active');
    fill('#customer-select', activeCustomers.length ? 'Pilih customer' : 'Belum ada customer aktif', activeCustomers, row => `${row.code} · ${row.name}`);
    fill('#do-driver-select', availableDrivers.length ? 'Simpan sebagai draft' : 'Belum ada supir tersedia', availableDrivers, row => `${row.employee_code} · ${row.name}`);
    fill('#do-unit-select', availableUnits.length ? 'Simpan sebagai draft' : 'Belum ada unit tersedia', availableUnits, row => `${row.code} · ${row.license_plate}`);
    const hint = $('#do-customer-empty-hint');
    if (hint) hint.hidden = activeCustomers.length > 0;
}
let doPreviewObjectUrl = null;

function renderDoPreview(file = null, storedPath = '') {
    const preview = $('#do-file-preview');
    if (!preview) return;
    if (doPreviewObjectUrl) URL.revokeObjectURL(doPreviewObjectUrl);
    doPreviewObjectUrl = file ? URL.createObjectURL(file) : null;
    const source = doPreviewObjectUrl || (storedPath ? publicAssetUrl(storedPath) : '');
    preview.replaceChildren();
    if (!source) {
        const mark = el('span', 'preview-mark', 'PDF / JPG / PNG');
        preview.append(mark, el('p', '', 'Pratinjau dokumen tampil di sini.'));
        preview.classList.remove('has-document');
        return;
    }
    preview.classList.add('has-document');
    const isImage = file ? file.type.startsWith('image/') : /\.(jpe?g|png)(?:$|\?)/i.test(storedPath);
    if (isImage) {
        const image = el('img', 'do-preview-image');
        image.src = source;
        image.alt = 'Pratinjau dokumen perusahaan';
        preview.append(image);
    } else {
        const frame = el('iframe', 'do-preview-frame');
        frame.src = source;
        frame.title = 'Pratinjau dokumen perusahaan';
        preview.append(frame);
    }
}

function openOrderDialog(order = null) {
    const dialog = $('#do-dialog');
    const form = $('#do-form');
    if (!dialog || !form) {
        fail(new ApiError(0, { message: 'Form Delivery Order tidak tersedia.' }));
        return;
    }
    form.reset();
    const errorBox = $('#do-form-error');
    if (errorBox) { errorBox.textContent = ''; errorBox.hidden = true; }
    $('#do-submit-button').disabled = false;
    form.dataset.recordId = order?.id || '';
    form.dataset.version = order?.version || '';
    $('#do-dialog h2').textContent = order ? `Ubah ${order.number}` : 'Buat Delivery Order';
    $('#do-submit-button').textContent = order ? 'Simpan perubahan' : 'Simpan & lanjut tugaskan';
    renderDoPreview(null, order?.file_do_perusahaan || '');
    if (order) {
        const item = order.items[0];
        Object.entries({
            sumber_do: order.sumber_do || 'perusahaan_pengirim',
            no_do_perusahaan: order.no_do_perusahaan || '', customer_id: order.customer.id,
            lokasi_pickup_depo: order.lokasi_pickup_depo || order.origin_name, depo_kembali: order.depo_kembali || order.lokasi_pickup_depo || order.origin_name,
            origin_address: order.origin_address,
            nama_kapal: order.nama_kapal || '', tgl_tiba: order.tgl_tiba || '', no_bl: order.no_bl || '', no_aju: order.no_aju || '',
            destination_address: order.destination_address, kota_tujuan: order.kota_tujuan || order.destination_name,
            nomor_kontainer: order.nomor_kontainer || '', container_size: item?.container_size || order.ukuran_kontainer,
            nomor_segel: order.nomor_segel || '', party_kontainer: order.party_kontainer || '', cargo_type: item?.cargo_type,
            quantity: item?.quantity || 1, qty_packages: order.qty_packages || '', qty_metric_ton: order.qty_metric_ton || '',
            order_date: order.order_date, unit_price: item?.unit_price || 0,
            planned_start_at: toLocalInput(order.planned_start_at), planned_end_at: toLocalInput(order.planned_end_at), notes: order.notes || '',
        }).forEach(([name, value]) => { if (form.elements[name]) form.elements[name].value = value ?? ''; });
    } else {
        form.elements.sumber_do.value = 'perusahaan_pengirim';
        form.elements.order_date.value = new Date().toISOString().slice(0, 10);
        form.elements.planned_start_at.value = toLocalInput(new Date(Date.now() + 86400000));
        form.elements.planned_end_at.value = toLocalInput(new Date(Date.now() + 2 * 86400000));
    }
    dialog.showModal();
}

async function saveOrder(event) {
    event.preventDefault();
    const form = event.target;
    const errorBox = $('#do-form-error');
    const submitButton = $('#do-submit-button');
    if (errorBox) errorBox.hidden = true;
    const editing = Boolean(form.dataset.recordId);

    try {
        const fields = new FormData(form);
        const body = new FormData();
        const scalarFields = [
            'sumber_do', 'no_do_perusahaan', 'customer_id', 'lokasi_pickup_depo', 'depo_kembali', 'origin_address', 'nama_kapal',
            'tgl_tiba', 'no_bl', 'no_aju', 'destination_address', 'kota_tujuan', 'nomor_kontainer',
            'container_size', 'nomor_segel', 'party_kontainer', 'cargo_type', 'quantity', 'qty_packages',
            'qty_metric_ton', 'order_date', 'unit_price', 'notes',
        ];
        scalarFields.forEach(name => body.append(name, fields.get(name) ?? ''));
        body.append('origin_name', fields.get('lokasi_pickup_depo') || '');
        body.append('destination_name', fields.get('kota_tujuan') || '');
        body.append('planned_start_at', new Date(fields.get('planned_start_at')).toISOString());
        body.append('planned_end_at', new Date(fields.get('planned_end_at')).toISOString());
        body.append('items[0][cargo_type]', fields.get('cargo_type') || '');
        body.append('items[0][container_size]', fields.get('container_size') || '');
        body.append('items[0][quantity]', fields.get('quantity') || '1');
        body.append('items[0][unit_price]', fields.get('unit_price') || '0');
        const upload = fields.get('file_do_perusahaan');
        if (upload instanceof File && upload.size > 0) body.append('file_do_perusahaan', upload);
        if (editing) {
            body.append('expected_version', form.dataset.version);
            body.append('_method', 'PATCH');
        }

        submitButton.disabled = true;
        const result = await api(`/delivery-orders${editing ? `/${form.dataset.recordId}` : ''}`, { method: 'POST', body });
        $('#do-dialog').close();
        if (editing) {
            toast('Delivery Order diperbarui.');
            await loadPage();
            return;
        }

        const order = result.data;
        toast(`DO ${order.number} tersimpan. Menyiapkan penugasan...`);
        try {
            await api(`/delivery-orders/${order.id}/confirm`, { method: 'POST', body: { expected_version: order.version } });
            await navigate('delivery-orders');
            const refreshed = (await api(`/delivery-orders/${order.id}`)).data;
            const nextItem = refreshed.items?.find(item => item.trips.length < Number(item.quantity));
            if (nextItem) await openAssignment(refreshed, nextItem);
            else toast('DO tersimpan dan siap ditugaskan.');
        } catch (error) {
            await navigate('delivery-orders');
            fail(new ApiError(error.status, { ...error.payload, message: `DO ${order.number} tersimpan, tetapi konfirmasi atau penugasan belum selesai. ${error.message}` }));
        }
    } catch (error) {
        const validationMessages = Object.values(error.payload?.errors || {}).flat();
        if (error.status === 422 && validationMessages.length && errorBox) {
            errorBox.textContent = validationMessages.join(' ');
            errorBox.hidden = false;
            toast(errorBox.textContent, 'error');
        } else {
            fail(error);
        }
    } finally {
        submitButton.disabled = false;
    }
}async function deleteOrder(order) {
    if (!await confirmAction(`Hapus ${order.number}?`, 'Hanya Delivery Order draft yang dapat dihapus.', 'Hapus DO', true)) return;
    try {
        await api(`/delivery-orders/${order.id}`, { method: 'DELETE', body: { expected_version: order.version } });
        toast('Delivery Order dihapus.'); await loadPage();
    } catch (error) { fail(error); }
}
async function confirmOrder(order) {
    if (!await confirmAction(`Konfirmasi ${order.number}?`, 'Order draft tidak dapat diedit setelah dikonfirmasi.', 'Konfirmasi DO')) return;
    try {
        await api(`/delivery-orders/${order.id}/confirm`, { method: 'POST', body: { expected_version: order.version } });
        toast(`${order.number} dikonfirmasi.`);
        await loadPage();
    } catch (error) { fail(error); }
}
let availabilityRequestSeq = 0;

function renderAvailabilityError(message, form, requestId = null) {
    const errorBox = $('#availability-error', form);
    if (!errorBox) return;
    errorBox.replaceChildren();
    const copy = el('div', 'alert-copy');
    copy.append(el('span', 'alert-message', message));
    if (requestId) copy.append(el('small', 'cell-muted', `ID dukungan: ${requestId}`));
    errorBox.append(copy, button('Coba lagi', () => refreshAvailability(form), 'button-quiet'));
    errorBox.hidden = false;
}

function clearAvailabilityError(form) {
    const errorBox = $('#availability-error', form);
    if (!errorBox) return;
    errorBox.replaceChildren();
    errorBox.hidden = true;
}

function ensureAssignmentDialog() {
    let dialog = $('#assign-dialog');
    if (dialog) return dialog;
    dialog = el('dialog', 'dialog');
    dialog.id = 'assign-dialog';
    dialog.innerHTML = `<form id="assign-form" class="dialog-form"><div class="dialog-heading"><div><p class="eyebrow">DISPATCH / ASSIGNMENT</p><h2>Penugasan perjalanan</h2><p id="assign-context" class="muted"></p></div><button type="button" class="button button-quiet button-small dialog-close-btn" data-close-dialog aria-label="Tutup dialog">Tutup</button></div><input type="hidden" name="item_id"><input type="hidden" name="expected_do_version"><div class="form-grid"><label>Mulai<input name="planned_start_at" type="datetime-local" required></label><label>Selesai<input name="planned_end_at" type="datetime-local" required></label><label>Ukuran<select name="size"><option value="20ft">20ft</option><option value="40ft">40ft</option></select></label><label>Truk<select name="unit_id" required></select></label><label>Supir<select name="driver_id" required></select></label><label>Kontainer<select name="container_id" required></select></label></div><p class="form-hint" id="availability-hint">Ketersediaan dihitung server.</p><div class="alert alert-danger" id="availability-error" role="alert" aria-live="polite" hidden></div><div class="dialog-actions"><button type="button" class="button button-quiet" data-close-dialog>Batal</button><button class="button button-primary" type="submit">Simpan penugasan</button></div></form>`;
    document.body.append(dialog);
    return dialog;
}
async function openAssignment(order, item) {
    const dialog = ensureAssignmentDialog();
    const form = $('#assign-form', dialog);
    form.dataset.doId = order.id;
    form.dataset.itemId = item.id;
    clearAvailabilityError(form);
    $('#assign-context', dialog).textContent = `${order.number} · ${item.cargo_type} · sisa ${item.quantity - item.trips.length} kontainer`;
    form.elements.item_id.value = item.id;
    form.elements.expected_do_version.value = order.version;
    const rawSize = String(item.container_size || order.ukuran_kontainer || '40ft').toLowerCase();
    form.elements.size.value = ['20ft', '40ft'].includes(rawSize) ? rawSize : '40ft';
    form.elements.planned_start_at.value = order.planned_start_at ? toLocalInput(order.planned_start_at) : '';
    form.elements.planned_end_at.value = order.planned_end_at ? toLocalInput(order.planned_end_at) : '';
    const hasTimes = Boolean(form.elements.planned_start_at.value && form.elements.planned_end_at.value);
    const placeholder = hasTimes ? 'Memuat ketersediaan...' : 'Pilih waktu terlebih dahulu';
    ['unit_id', 'driver_id', 'container_id'].forEach(field => {
        const select = form.elements[field];
        select.replaceChildren(new Option(placeholder, ''));
        select.disabled = !hasTimes;
    });
    if ($('#availability-hint', form)) {
        $('#availability-hint', form).textContent = hasTimes ? 'Memeriksa ketersediaan dari server...' : 'Pilih waktu mulai dan selesai terlebih dahulu.';
    }
    dialog.showModal();
    if (hasTimes) {
        await refreshAvailability(form);
    }
}
async function refreshAvailability(form) {
    const startRaw = form.elements.planned_start_at.value;
    const endRaw = form.elements.planned_end_at.value;
    const hint = $('#availability-hint', form);
    clearAvailabilityError(form);

    if (!startRaw || !endRaw) {
        ['unit_id', 'driver_id', 'container_id'].forEach(field => {
            const select = form.elements[field];
            select.replaceChildren(new Option('Pilih waktu terlebih dahulu', ''));
            select.disabled = true;
        });
        if (hint) hint.textContent = 'Pilih waktu mulai dan selesai terlebih dahulu.';
        return;
    }

    const startDate = new Date(startRaw);
    const endDate = new Date(endRaw);
    if (Number.isNaN(startDate.getTime()) || Number.isNaN(endDate.getTime())) {
        ['unit_id', 'driver_id', 'container_id'].forEach(field => {
            const select = form.elements[field];
            select.replaceChildren(new Option('Format waktu tidak valid', ''));
            select.disabled = true;
        });
        if (hint) hint.textContent = 'Format tanggal/waktu tidak valid.';
        return;
    }
    if (endDate <= startDate) {
        ['unit_id', 'driver_id', 'container_id'].forEach(field => {
            const select = form.elements[field];
            select.replaceChildren(new Option('Waktu selesai harus setelah mulai', ''));
            select.disabled = true;
        });
        if (hint) hint.textContent = 'Waktu selesai harus lebih akhir dari waktu mulai.';
        return;
    }

    const reqId = ++availabilityRequestSeq;
    ['unit_id', 'driver_id', 'container_id'].forEach(field => {
        const select = form.elements[field];
        select.replaceChildren(new Option('Memuat ketersediaan...', ''));
        select.disabled = true;
    });
    if (hint) hint.textContent = 'Memeriksa ketersediaan armada, supir, dan kontainer...';

    const query = new URLSearchParams({
        start: startDate.toISOString(),
        end: endDate.toISOString(),
        size: form.elements.size.value,
    });
    try {
        const result = await api(`/availability?${query}`);
        if (reqId !== availabilityRequestSeq) return;
        const data = result?.data || {};
        const sets = [
            ['unit_id', Array.isArray(data.units) ? data.units : [], 'license_plate', 'truk'],
            ['driver_id', Array.isArray(data.drivers) ? data.drivers : [], 'name', 'supir'],
            ['container_id', Array.isArray(data.containers) ? data.containers : [], 'number', 'kontainer'],
        ];
        const summary = [];
        sets.forEach(([field, records, label, noun]) => {
            const select = form.elements[field];
            const available = records.filter(record => record.available);
            const unavailable = records.filter(record => !record.available);
            const placeholder = available.length
                ? `Pilih ${noun} tersedia`
                : `Tidak ada ${noun} tersedia pada rentang waktu ini`;
            select.replaceChildren(new Option(placeholder, ''));
            available.forEach(record => select.add(new Option(record[label], record.id)));
            unavailable.forEach(record => {
                const option = new Option(`${record[label]} · ${record.reason || 'Tidak tersedia'}`, '');
                option.disabled = true;
                select.add(option);
            });
            select.disabled = false;
            summary.push(`${available.length} ${noun}`);
        });
        if (hint) {
            hint.textContent = `Tersedia: ${summary.join(', ')}. Pilihan tidak tersedia menampilkan alasannya.`;
        }
    } catch (error) {
        if (reqId !== availabilityRequestSeq) return;
        if (error.status === 401 || error.status === 419) {
            window.location.assign(loginUrl);
            return;
        }
        ['unit_id', 'driver_id', 'container_id'].forEach(field => {
            const select = form.elements[field];
            select.replaceChildren(new Option('Gagal memuat ketersediaan dari server', ''));
            select.disabled = true;
        });
        if (hint) hint.textContent = 'Gagal memuat ketersediaan dari server. Silakan coba lagi.';
        renderAvailabilityError(error.message || 'Gagal memuat ketersediaan dari server.', form, error.payload?.request_id);
    }
}
async function saveAssignment(event) {
    event.preventDefault();
    const form = event.target;
    clearAvailabilityError(form);
    const unitId = Number(form.elements.unit_id.value);
    const driverId = Number(form.elements.driver_id.value);
    const containerId = Number(form.elements.container_id.value);
    if (!unitId || !driverId || !containerId) {
        renderAvailabilityError('Pilih truk, supir, dan kontainer yang tersedia sebelum menyimpan.', form);
        return;
    }
    const startDate = new Date(form.elements.planned_start_at.value);
    const endDate = new Date(form.elements.planned_end_at.value);
    if (Number.isNaN(startDate.getTime()) || Number.isNaN(endDate.getTime()) || endDate <= startDate) {
        renderAvailabilityError('Rentang waktu penugasan tidak valid. Waktu selesai harus setelah mulai.', form);
        return;
    }
    const body = {
        unit_id: unitId, driver_id: driverId, container_id: containerId,
        planned_start_at: startDate.toISOString(), planned_end_at: endDate.toISOString(),
        expected_do_version: Number(form.elements.expected_do_version.value),
    };
    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) submitBtn.disabled = true;
    try {
        const result = await api(`/delivery-order-items/${form.elements.item_id.value}/assignments`, { method: 'POST', body, key: uuid() });
        $('#assign-dialog').close();
        toast(`Ditugaskan: ${result.data.no_surat_jalan_pjl || result.data.number}. Surat Jalan tersedia pada Detail DO.`);
        await loadPage();
    } catch (error) {
        if (error.status === 401 || error.status === 419) {
            window.location.assign(loginUrl);
            return;
        }
        if (error.status === 409) await refreshAvailability(form);
        const validationMessages = Object.values(error.payload?.errors || {}).flat();
        const message = error.status === 422 && validationMessages.length
            ? validationMessages.join(' ')
            : (error.message || 'Gagal menyimpan penugasan.');
        renderAvailabilityError(message, form, error.payload?.request_id);
        toast(message, 'error');
    } finally {
        if (submitBtn) submitBtn.disabled = false;
    }
}

const tripPhotoStages = [
    ['ambil_depo', 'Ambil kontainer di depo'],
    ['tiba_tujuan', 'Tiba di tujuan'],
    ['kembali_depo', 'Kembali ke depo'],
];

function ensureTrackingChannel() {
    try {
        if (['super_admin', 'admin'].includes(role) && window.Echo && !trackingChannel) {
            trackingChannel = window.Echo.private('operations.tracking')
                .listen('.location.updated', payload => receiveTrackingEvent('location', payload))
                .listen('.checkpoint.recorded', payload => receiveTrackingEvent('checkpoint', payload))
                .listen('.chat.message.sent', payload => receiveChatEvent(payload))
                .listen('.vehicle.issue.reported', () => {
                    toast('Laporan kendala unit baru diterima dari supir.', 'success');
                    if (['workshop', 'maintenances'].includes(state.page)) loadPage();
                });
        }
        if (['super_admin', 'mekanik'].includes(role) && window.Echo && !workshopChannel) {
            workshopChannel = window.Echo.private('workshop.alerts')
                .listen('.vehicle.issue.reported', payload => {
                    toast(`Kendala unit ${payload?.unit_plate || ''}: ${payload?.category || ''}`, 'error');
                    if (['workshop', 'maintenances'].includes(state.page)) loadPage();
                });
        }
    } catch {
        // Non-blocking: Reverb disconnect must never interrupt page navigation or rendering.
    }
}

function destroyTrackingMap() {
    trackingMap?.remove();
    trackingMap = null;
    trackingMarkers.clear();
    trackingCheckpointMarkers.clear();
    trackingPath = null;
    trackingAutoFit = true;
}

function trackingWorkspace(workspace) {
    destroyTrackingMap();
    const root = el('div', 'workspace tracking-workspace');
    root.append(pageHeading('Live GPS & Bukti Foto', 'Pantau perjalanan, enam checkpoint, dan bukti serah-terima secara real-time.', 'Perbarui', () => loadTrips()));

    const toolbar = el('div', 'toolbar tracking-toolbar');
    const filter = el('select');
    filter.setAttribute('aria-label', 'Filter perjalanan');
    [['active', 'Perjalanan aktif'], ['completed', 'Riwayat selesai'], ['all', 'Semua perjalanan']]
        .forEach(([value, label]) => filter.add(new Option(label, value)));
    filter.value = state.tripFilter;
    filter.addEventListener('change', () => {
        state.tripFilter = filter.value;
        selectedTripId = null;
        loadTrips();
    });
    const search = el('input', 'filter-input');
    search.type = 'search';
    search.placeholder = 'Cari nomor perjalanan';
    search.setAttribute('aria-label', 'Cari nomor perjalanan');
    search.value = state.tripSearch;
    search.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            state.tripSearch = search.value.trim();
            loadTrips();
        }
    });
    toolbar.append(filter, search, button('Cari', () => {
        state.tripSearch = search.value.trim();
        loadTrips();
    }));

    const layout = el('div', 'tracking-layout');
    const mapPanel = el('section', 'panel tracking-map-panel');
    const mapHeading = el('div', 'tracking-panel-heading');
    const mapMeta = el('div', 'row-actions');
    mapMeta.append(
        el('span', 'tracking-map-note', 'Koridor Jawa–Sumatra · OpenStreetMap'),
        button('Auto-Fit Armada', () => fitAllTrackingMarkers(), 'button-quiet'),
    );
    mapHeading.append(el('div', '', 'Live Fleet Tracking Jawa–Sumatra'), mapMeta);
    const map = el('div', 'tracking-map');
    map.id = 'tracking-map';
    map.setAttribute('role', 'region');
    map.setAttribute('aria-label', 'Peta live lokasi perjalanan');
    mapPanel.append(mapHeading, map);

    const sidePanel = el('section', 'panel tracking-side-panel');
    const sideHeading = el('div', 'tracking-panel-heading');
    const count = el('span', 'tracking-count', '0 perjalanan');
    count.id = 'tracking-count';
    sideHeading.append(el('div', '', 'Perjalanan terpantau'), count);
    const list = el('div', 'tracking-list');
    list.id = 'tracking-list';
    const details = el('div', 'tracking-selected');
    details.id = 'tracking-details';
    sidePanel.append(sideHeading, list, details);
    layout.append(mapPanel, sidePanel);

    const photos = el('section', 'panel tracking-photos');
    photos.id = 'tracking-photos';
    photos.append(empty('Pilih perjalanan untuk melihat foto bukti.', 'Belum ada foto dipilih'));
    root.append(toolbar, layout, photos);
    workspace.replaceChildren(root);
    initializeTrackingMap();
}

function initializeTrackingMap() {
    const container = $('#tracking-map');
    if (!container || trackingMap) return;
    ensureTrackingChannel();
    if (!window.L) {
        container.append(empty('Peta belum dapat dimuat. Periksa koneksi jaringan, lalu coba lagi.', 'Peta tidak tersedia'));
        return;
    }
    trackingMap = window.L.map(container, { scrollWheelZoom: false }).setView(JAWA_SUMATRA_CENTER, JAWA_SUMATRA_ZOOM);
    window.L.tileLayer(OSM_TILES, {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(trackingMap);
    trackingMap.attributionControl.setPrefix(false);
    window.setTimeout(() => trackingMap?.invalidateSize(), 0);
    loadPortLocations(trackingMap);
}

function fitAllTrackingMarkers() {
    if (!trackingMap || !window.L) return;
    const pts = (state.trips || [])
        .map(t => t.last_location)
        .filter(validLocation)
        .map(p => [Number(p.latitude), Number(p.longitude)]);
    if (pts.length > 1) {
        trackingMap.fitBounds(window.L.latLngBounds(pts).pad(0.2));
    } else if (pts.length === 1) {
        trackingMap.setView(pts[0], 11);
    } else {
        trackingMap.setView(JAWA_SUMATRA_CENTER, JAWA_SUMATRA_ZOOM);
    }
}

function validLocation(point) {
    const latitude = Number(point?.latitude);
    const longitude = Number(point?.longitude);
    return Number.isFinite(latitude) && Number.isFinite(longitude)
        && Math.abs(latitude) <= 90 && Math.abs(longitude) <= 180;
}

function locationAge(location) {
    if (!location?.recorded_at) return Infinity;
    const timestamp = new Date(location.recorded_at).getTime();
    return Number.isFinite(timestamp) ? Math.max(0, Date.now() - timestamp) : Infinity;
}

function tripLocations(trip) {
    const locations = (trip.location_history || []).filter(validLocation);
    const checkpoints = (trip.checkpoints || []).filter(validLocation).map(checkpoint => ({
        ...checkpoint,
        recorded_at: checkpoint.checked_in_at,
    }));
    if (validLocation(trip.last_location)) locations.push(trip.last_location);
    return [...locations, ...checkpoints]
        .sort((first, second) => new Date(first.recorded_at || first.checked_in_at) - new Date(second.recorded_at || second.checked_in_at))
        .filter((point, index, points) => index === 0
            || point.latitude !== points[index - 1].latitude
            || point.longitude !== points[index - 1].longitude
            || point.recorded_at !== points[index - 1].recorded_at);
}

function updateTrackingMap(trips) {
    if (!trackingMap) return;
    const L = window.L;
    const visibleIds = new Set();
    trips.forEach(trip => {
        const point = trip.last_location;
        if (!validLocation(point)) return;
        const id = Number(trip.id);
        visibleIds.add(id);
        const stale = locationAge(point) > 120000;
        const selected = id === Number(selectedTripId);
        const style = {
            radius: selected ? 10 : 8,
            color: stale ? '#64748b' : '#ffffff',
            weight: 3,
            fillColor: stale ? '#94a3b8' : '#2563eb',
            fillOpacity: 1,
        };
        const marker = trackingMarkers.get(id);
        if (marker) {
            marker.setLatLng([Number(point.latitude), Number(point.longitude)]);
            marker.setStyle(style);
        } else {
            const next = L.circleMarker([Number(point.latitude), Number(point.longitude)], style).addTo(trackingMap);
            next.bindTooltip(el('span', '', trip.number || 'Perjalanan'));
            next.on('click', () => selectTrackingTrip(id, true));
            trackingMarkers.set(id, next);
        }
    });
    trackingMarkers.forEach((marker, id) => {
        if (!visibleIds.has(id)) {
            marker.remove();
            trackingMarkers.delete(id);
        }
    });

    const selectedTrip = trips.find(trip => Number(trip.id) === Number(selectedTripId));
    const visibleCheckpoints = new Set();
    (selectedTrip?.checkpoints || []).filter(validLocation).forEach(checkpoint => {
        const key = `${selectedTrip.id}:${checkpoint.kode_checkpoint}`;
        visibleCheckpoints.add(key);
        const latLng = [Number(checkpoint.latitude), Number(checkpoint.longitude)];
        const marker = trackingCheckpointMarkers.get(key);
        if (marker) marker.setLatLng(latLng);
        else {
            const stageNumber = deliveryCheckpointStages.findIndex(([code]) => code === checkpoint.kode_checkpoint) + 1;
            const next = L.circleMarker(latLng, {
                radius: 6, color: '#fff', weight: 2,
                fillColor: checkpoint.kode_checkpoint === 'CP6_SELESAI' ? '#10b981' : '#0b1f3a', fillOpacity: 1,
            }).addTo(trackingMap);
            next.bindTooltip(`CP${stageNumber} · ${checkpoint.label || checkpoint.lokasi || ''}`);
            trackingCheckpointMarkers.set(key, next);
        }
    });
    trackingCheckpointMarkers.forEach((marker, key) => {
        if (!visibleCheckpoints.has(key)) {
            marker.remove();
            trackingCheckpointMarkers.delete(key);
        }
    });
}

function updateSelectedRoute(trip, fit = false) {
    if (!trackingMap) return;
    if (trackingPath) trackingPath.remove();
    const points = tripLocations(trip).map(point => [Number(point.latitude), Number(point.longitude)]);
    if (points.length > 1) {
        trackingPath = window.L.polyline(points, { color: '#2563eb', weight: 4, opacity: .82, lineCap: 'round' }).addTo(trackingMap);
    } else trackingPath = null;
    if (fit && points.length > 1) trackingMap.fitBounds(window.L.latLngBounds(points).pad(.18));
    else if (fit && points.length === 1) trackingMap.setView(points[0], 13);
}

function receiveTrackingEvent(type, payload) {
    const tripId = Number(payload?.trip_id);
    const orderId = Number(payload?.delivery_order_id);
    const trip = state.trips.find(item =>
        (tripId > 0 && Number(item.id) === tripId)
        || (orderId > 0 && Number(item.delivery_order?.id) === orderId)
    );
    if (!trip) return;
    if (type === 'location') {
        trip.location_history = [...(trip.location_history || []), payload];
        trip.last_location = payload;
    } else {
        const checkpoints = trip.checkpoints || [];
        const index = checkpoints.findIndex(item => item.kode_checkpoint === payload.kode_checkpoint);
        if (index === -1) checkpoints.push(payload);
        else checkpoints[index] = payload;
        trip.checkpoints = checkpoints;
    }
    updateTrackingMap(state.trips);
    updateDashboardMiniMap(state.trips);
    if (Number(trip.id) === Number(selectedTripId) && $('#tracking-details')) {
        updateSelectedRoute(trip);
        renderTripDetails(trip);
    }
}
async function fetchTrips() {
    const page = new URLSearchParams({ page: String(state.pageNumber), per_page: '100' });
    if (state.tripSearch) page.set('search', state.tripSearch);
    if (state.tripFilter === 'active') {
        const results = await Promise.all(['assigned', 'accepted', 'in_transit', 'arrived'].map(status => {
            const query = new URLSearchParams(page);
            query.set('status', status);
            return api(`/trips?${query}`);
        }));
        return {
            data: results.flatMap(result => result.data),
            meta: { total: results.reduce((sum, result) => sum + Number(result.meta?.total || 0), 0) },
        };
    }
    const query = new URLSearchParams(page);
    if (state.tripFilter === 'completed') query.set('status', 'completed');
    return api(`/trips?${query}`);
}

async function loadTrips({ silent = false } = {}) {
    if (!requireRole(['super_admin', 'admin'])) return;
    $('#stats-grid').replaceChildren();
    const workspace = $('#workspace');
    if (!$('#tracking-map')) {
        if (!silent) setLoading(workspace);
        trackingWorkspace(workspace);
    }
    const result = await fetchTrips();
    const trips = result.data || [];
    state.trips = trips;
    $('#tracking-count').textContent = `${result.meta?.total ?? trips.length} perjalanan`;
    updateTrackingMap(trips);

    const selected = trips.find(trip => Number(trip.id) === Number(selectedTripId))
        || trips.find(trip => validLocation(trip.last_location))
        || trips[0];
    if (!selected) {
        selectedTripId = null;
        tripPhotoRequest++;
        if (trackingPath) trackingPath.remove();
        trackingPath = null;
        $('#tracking-list').replaceChildren(empty('Perjalanan dengan filter ini akan tampil di sini.', 'Belum ada perjalanan'));
        $('#tracking-details').replaceChildren(empty('Pilih perjalanan aktif atau riwayat untuk melihat detail.', 'Belum ada perjalanan dipilih'));
        $('#tracking-photos').replaceChildren(empty('Belum ada bukti foto pada hasil ini.', 'Belum ada foto'));
        return;
    }
    const fit = Number(selected.id) !== Number(selectedTripId) || trackingAutoFit;
    selectedTripId = Number(selected.id);
    trackingAutoFit = false;
    renderTrackingList(trips);
    updateTrackingMap(trips);
    updateSelectedRoute(selected, fit);
    renderTripDetails(selected);
    loadTripPhotos(selected, { silent });
}

function renderTrackingList(trips) {
    const list = $('#tracking-list');
    list.replaceChildren();
    trips.forEach(trip => {
        const row = el('button', `tracking-trip${Number(trip.id) === Number(selectedTripId) ? ' is-selected' : ''}`);
        row.type = 'button';
        row.addEventListener('click', () => selectTrackingTrip(Number(trip.id), true));
        const age = locationAge(trip.last_location);
        const signal = age > 120000;
        const marker = el('span', `tracking-signal${signal ? ' is-stale' : ''}`);
        const copy = el('span', 'tracking-trip-copy');
        copy.append(el('strong', '', `${trip.number} · ${trip.driver?.name || 'Supir belum ditetapkan'}`),
            el('small', '', `${trip.origin?.name || '-'} → ${trip.destination?.name || '-'} · ${trip.unit?.license_plate || '-'}`));
        row.append(marker, copy, statusBadge(trip.status, trip.status_label || statusLabel(trip.status)));
        list.append(row);
    });
}

function selectTrackingTrip(id, fit = false) {
    const trip = state.trips.find(item => Number(item.id) === Number(id));
    if (!trip) return;
    selectedTripId = Number(id);
    renderTrackingList(state.trips);
    updateTrackingMap(state.trips);
    updateSelectedRoute(trip, fit);
    renderTripDetails(trip);
    loadTripPhotos(trip);
}

function renderTripDetails(trip) {
    const panel = $('#tracking-details');
    panel.replaceChildren();
    const location = trip.last_location;
    const age = locationAge(location);
    const signal = age > 120000;
    const heading = el('div', 'tracking-detail-heading');
    const copy = el('div');
    copy.append(el('strong', '', trip.number), el('small', '', trip.driver?.name || 'Supir belum ditetapkan'));
    heading.append(copy, statusBadge(signal ? 'stale' : 'active', signal ? 'Tidak ada sinyal' : 'Live'));
    const facts = el('div', 'tracking-facts');
    const factRows = [
        ['Customer', trip.customer?.name || '-'],
        ['Nopol', trip.unit?.license_plate || '-'],
        ['Rute', `${trip.origin?.name || '-'} → ${trip.destination?.name || '-'}`],
        ['Kontainer', `${trip.container?.number || '-'} · ${trip.container?.size || '-'}`],
        ['Kecepatan', location?.speed_kph == null ? '-' : `${Number(location.speed_kph).toFixed(0)} km/jam`],
        ['Update terakhir', location?.recorded_at ? formatDate(location.recorded_at) : 'Belum ada data lokasi'],
    ];
    facts.replaceChildren(...factRows.map(([label, value]) => {
        const row = el('div', 'tracking-fact');
        row.append(el('span', '', label), el('strong', '', value));
        return row;
    }));
    const actions = el('div', 'row-actions tracking-actions');
    if (['assigned', 'accepted'].includes(trip.status)) actions.append(button('Batalkan perjalanan', () => cancelTrip(trip), 'button-danger'));
    if (['in_transit', 'arrived'].includes(trip.status)) actions.append(button('Tutup kendala', () => closeTripException(trip), 'button-quiet'));
    const timeline = el('div', 'tracking-checkpoint-timeline');
    const recordedCheckpoints = trip.checkpoints || [];
    deliveryCheckpointStages.forEach(([code, label], index) => {
        const checkpoint = recordedCheckpoints.find(item => item.kode_checkpoint === code);
        const row = el('div', `tracking-checkpoint${checkpoint ? ' is-recorded' : ''}`);
        const marker = el('span', 'tracking-checkpoint-marker', `CP${index + 1}`);
        const copy = el('span', 'tracking-checkpoint-copy');
        copy.append(
            el('strong', '', label),
            el('small', '', checkpoint?.checked_in_at
                ? `${formatDate(checkpoint.checked_in_at)}${checkpoint.is_mock_location === false ? ' · Terverifikasi GPS' : ''}${checkpoint.notes ? ` · ${checkpoint.notes}` : ''}`
                : 'Menunggu check-in'),
        );
        const tail = el('span', 'row-actions');
        if (checkpoint?.proof_photo_url) {
            tail.append(button('Foto', () => openPhotoPreview(publicAssetUrl(checkpoint.proof_photo_url), `${label} · ${trip.number}`), 'button-quiet'));
        }
        tail.append(el('span', 'tracking-checkpoint-status', checkpoint ? 'Tercatat' : 'Menunggu'));
        row.append(marker, copy, tail);
        timeline.append(row);
    });
    panel.append(heading, facts, timeline);
    if (actions.childElementCount) panel.append(actions);
}

async function loadTripPhotos(trip, { silent = false } = {}) {
    const panel = $('#tracking-photos');
    const requestId = ++tripPhotoRequest;
    const deliveryOrderId = trip.delivery_order?.id;
    if (!deliveryOrderId) {
        panel.replaceChildren(empty('Delivery Order tidak tersedia untuk perjalanan ini.', 'Bukti tidak tersedia'));
        return;
    }
    if (!silent) setLoading(panel, 'Memuat bukti foto perjalanan...');
    try {
        const response = await api(`/delivery-orders/${deliveryOrderId}/photos`);
        if (requestId !== tripPhotoRequest || Number(trip.id) !== Number(selectedTripId)) return;
        renderPhotoReview(panel, trip, response.data || []);
    } catch (error) {
        if (requestId !== tripPhotoRequest) return;
        panel.replaceChildren(el('div', 'error-state', error.message), button('Coba lagi', () => loadTripPhotos(trip), 'button-quiet'));
        fail(error);
    }
}

function renderPhotoReview(panel, trip, photos) {
    panel.replaceChildren();
    const byStage = new Map(photos.map(photo => [photo.tahap_foto, photo]));
    const fullyVerified = tripPhotoStages.every(([stage]) => byStage.get(stage)?.status_verifikasi === 'terverifikasi');
    const heading = el('div', 'tracking-panel-heading photo-review-heading');
    const title = el('div');
    title.append(el('h2', '', `Bukti foto · ${trip.number}`), el('p', 'panel-intro', 'Periksa foto, waktu unggah, dan koordinat sebelum mengunci verifikasi.'));
    heading.append(title, statusBadge(fullyVerified ? 'completed' : 'pending', fullyVerified ? 'Terverifikasi Penuh' : 'Menunggu verifikasi'));
    const grid = el('div', 'photo-review-grid');
    tripPhotoStages.forEach(([stage, label], index) => {
        const photo = byStage.get(stage);
        const card = el('article', 'photo-review-card');
        const imageButton = el('button', 'photo-review-image', photo ? '' : 'Belum diunggah');
        imageButton.type = 'button';
        imageButton.disabled = !photo?.url;
        imageButton.setAttribute('aria-label', photo ? `Pratinjau ${label}` : `${label} belum diunggah`);
        if (photo?.url) {
            const image = el('img');
            const imageUrl = publicAssetUrl(photo.url);
            image.src = imageUrl;
            image.alt = label;
            image.loading = 'lazy';
            image.addEventListener('error', () => imageButton.replaceChildren(el('span', '', 'Foto tidak dapat dimuat')));
            imageButton.append(image);
            imageButton.addEventListener('click', () => openPhotoPreview(imageUrl, label));
        }
        const details = el('div', 'photo-review-copy');
        details.append(el('small', 'photo-stage-step', `TAHAP 0${index + 1}`));
        details.append(el('strong', '', label));
        if (photo) {
            const status = photo.status_verifikasi || 'menunggu';
            details.append(statusBadge(status, status === 'terverifikasi' ? 'Terverifikasi' : status === 'ditolak' ? 'Ditolak' : 'Menunggu'));
            details.append(el('small', '', `Diunggah ${formatDate(photo.uploaded_at)}`));
            details.append(el('small', '', `Koordinat ${photo.latitude ?? '-'}, ${photo.longitude ?? '-'}`));
            if (photo.catatan_penolakan) details.append(el('small', 'photo-rejection-note', `Alasan: ${photo.catatan_penolakan}`));
        } else details.append(el('small', '', 'Supir belum mengunggah tahap ini.'));
        card.append(imageButton, details);
        if (photo?.status_verifikasi === 'menunggu') {
            const actions = el('div', 'photo-review-actions');
            actions.append(
                button('Verifikasi & kunci', () => verifyTripPhoto(trip, photo), 'button-primary'),
                button('Tolak & minta unggah ulang', () => rejectTripPhoto(trip, photo), 'button-danger'),
            );
            card.append(actions);
        }
        grid.append(card);
    });
    panel.append(heading, grid);
}

async function verifyTripPhoto(trip, photo) {
    const confirmed = await confirmAction('Kunci verifikasi foto?', 'Foto yang sudah diverifikasi tidak dapat ditinjau ulang.', 'Verifikasi & kunci');
    if (!confirmed) return;
    try {
        await api(`/delivery-orders/${trip.delivery_order.id}/photos/${photo.id}/verify`, { method: 'POST' });
        toast('Foto diverifikasi dan supir diberi notifikasi.');
        await loadTripPhotos(trip);
    } catch (error) { fail(error); }
}

async function rejectTripPhoto(trip, photo) {
    const result = await actionDialog({
        title: 'Tolak foto bukti?',
        description: 'Tulis alasan yang akan diterima supir untuk mengunggah ulang foto tahap ini.',
        confirmText: 'Tolak dan minta unggah ulang',
        danger: true,
        fields: [{ name: 'alasan', label: 'Alasan penolakan', type: 'textarea', required: true, min: 3, maxLength: 2000, full: true }],
    });
    if (!result?.alasan || result.alasan.trim().length < 3) return;
    try {
        await api(`/delivery-orders/${trip.delivery_order.id}/photos/${photo.id}/reject`, {
            method: 'POST', body: { alasan: result.alasan.trim() },
        });
        toast('Foto ditolak. Supir diminta mengunggah ulang.');
        await loadTripPhotos(trip);
    } catch (error) { fail(error); }
}

function openPhotoPreview(url, label) {
    const dialog = el('dialog', 'dialog photo-preview-dialog');
    const form = el('div', 'dialog-form');
    const heading = el('div', 'dialog-heading');
    const copy = el('div');
    copy.append(el('p', 'eyebrow', 'BUKTI PENGIRIMAN'), el('h2', '', label));
    const close = button('Tutup', () => dialog.close());
    heading.append(copy, close);
    const image = el('img', 'photo-preview-image');
    image.src = url;
    image.alt = label;
    form.append(heading, image);
    dialog.append(form);
    document.body.append(dialog);
    dialog.addEventListener('close', () => dialog.remove(), { once: true });
    dialog.showModal();
}
async function cancelTrip(trip) {
    const result = await actionDialog({ title: `Batalkan ${trip.number}?`, description: 'Alasan pembatalan tersimpan dalam audit operasional.', confirmText: 'Batalkan perjalanan', danger: true, fields: [{ name: 'reason', label: 'Alasan pembatalan', type: 'textarea', required: true, maxLength: 2000, full: true }] });
    if (!result?.reason || result.reason.trim().length < 3) return;
    try { await api(`/trips/${trip.id}/cancel`, { method: 'POST', body: { version: trip.version, reason: result.reason.trim() } }); toast('Perjalanan dibatalkan.'); await loadPage(); }
    catch (error) { fail(error); }
}
async function closeTripException(trip) {
    const result = await actionDialog({ title: `Tutup kendala ${trip.number}?`, description: 'Catatan ini menutup perjalanan sebagai kendala.', confirmText: 'Tutup kendala', danger: true, fields: [{ name: 'reason', label: 'Rincian kendala', type: 'textarea', required: true, maxLength: 2000, full: true }] });
    if (!result?.reason || result.reason.trim().length < 3) return;
    try { await api(`/trips/${trip.id}/close-exception`, { method: 'POST', body: { version: trip.version, reason: result.reason.trim() } }); toast('Perjalanan ditutup sebagai kendala.'); await loadPage(); }
    catch (error) { fail(error); }
}
const masterFields = {
    customers: [['code','Kode customer','text'],['name','Nama perusahaan','text'],['pic_name','Nama PIC','text'],['billing_address','Alamat tagih','text'],['phone','Telepon','tel'],['email','Email','email'],['tax_number','Nomor pajak','text']],
    units: [['code','Kode armada','text'],['license_plate','Nomor polisi','text'],['supported_container_size','Ukuran kontainer','select:20ft,40ft'],['merk','Merek','text'],['jenis_kendaraan','Jenis kendaraan','text'],['tahun','Tahun kendaraan','number'],['odometer_km','Odometer (km)','number'],['inspection_valid_until','KIR berlaku sampai','date'],['registration_valid_until','STNK berlaku sampai','date']],
    drivers: [['name','Nama supir','text'],['email','Email','email'],['password','Kata sandi awal (min. 12 karakter)','password'],['employee_code','Kode karyawan','text'],['phone','Telepon','tel'],['license_number','Nomor SIM','text'],['license_type','Golongan SIM','text'],['license_expires_at','SIM berlaku sampai','date'],['alamat','Alamat','text'],['profile_photo','Foto profil (JPG/PNG, maks. 2 MB)','file']],
    containers: [['number','Nomor kontainer','text'],['size','Ukuran','select:20ft,40ft,40hc'],['current_location','Lokasi saat ini','text']],
};

function ensureSimpleDialog(id, title, fields) {
    let dialog = document.getElementById(id);
    if (!dialog) {
        dialog = el('dialog', 'dialog'); dialog.id = id;
        const form = el('form', 'dialog-form'); form.id = `${id}-form`;
        const heading = el('div', 'dialog-heading');
        const copy = el('div'); copy.append(el('p', 'eyebrow', 'OPERATIONS / RECORD'), el('h2', '', title));
        const close = el('button', 'icon-button', 'Tutup'); close.type = 'button'; close.dataset.closeDialog = '';
        heading.append(copy, close);
        const grid = el('div', 'form-grid');
        fields.forEach(([name, label, type]) => {
            const field = el('label', ''); field.append(el('span', '', label));
            let input;
            if (type.startsWith('select:')) {
                input = el('select'); type.split(':')[1].split(',').forEach(option => input.add(new Option(option, option)));
            } else if (type === 'unit-select') {
                input = el('select'); input.add(new Option('Pilih armada', ''));
            } else { input = el('input'); input.type = type; }
            input.name = name;
            input.required = !['email', 'tax_number', 'profile_photo', 'password'].includes(name);
            if (type === 'file') input.accept = 'image/jpeg,image/png';
            if (type === 'password') input.minLength = 12;
            field.append(input); grid.append(field);
        });
        const actions = el('div', 'dialog-actions');
        const cancel = el('button', 'button button-quiet', 'Batal'); cancel.type = 'button'; cancel.dataset.closeDialog = '';
        const save = el('button', 'button button-primary', 'Simpan'); save.type = 'submit';
        actions.append(cancel, save); form.append(heading, grid, actions); dialog.append(form); document.body.append(dialog);
    } else {
        const headingTitle = dialog.querySelector('h2');
        if (headingTitle) headingTitle.textContent = title;
    }
    return dialog;
}
function normalizeMasterBody(type, form, editing = false) {
    const fields = new FormData(form);
    if (type === 'drivers' && fields.get('profile_photo')?.size) {
        if (editing) {
            if (!fields.get('password')) fields.delete('password');
            if (!fields.get('employee_code')) fields.delete('employee_code');
            if (!fields.get('license_number')) fields.delete('license_number');
            if (!fields.get('license_expires_at')) fields.delete('license_expires_at');
            fields.append('_method', 'PATCH');
        }
        return fields;
    }
    const body = Object.fromEntries(fields.entries());
    delete body.profile_photo;
    if (type === 'drivers') {
        if (!body.password) delete body.password;
        if (editing && !body.employee_code) delete body.employee_code;
        if (editing && !body.license_number) delete body.license_number;
        if (editing && !body.license_expires_at) delete body.license_expires_at;
    }
    ['odometer_km'].forEach(key => { if (body[key] !== undefined && body[key] !== '') body[key] = Number(body[key]); });
    return body;
}
async function loadMaster(type) {
    const rolesByType = {
        customers: ['super_admin', 'admin'],
        units: ['super_admin', 'admin'],
        drivers: ['super_admin', 'admin'],
        containers: ['super_admin', 'admin'],
    };
    if (!requireRole(rolesByType[type] || [])) return;
    $('#stats-grid').replaceChildren();
    const workspace = $('#workspace'); setLoading(workspace);
    const result = await api(`/${type}?page=${state.pageNumber}&per_page=50${state.search ? `&search=${encodeURIComponent(state.search)}` : ''}`);
    workspace.replaceChildren();
    const titles = { units: ['Armada','Truk dan status dokumen'], drivers: ['Supir','Akun dan kelayakan SIM'], containers: ['Kontainer','Kondisi dan lokasi aset'], customers: ['Customer','Data penagihan customer'] };
    const [title, description] = titles[type];
    const canManage = ['admin', 'super_admin'].includes(role);
    const wrap = el('div', 'workspace');
    const heading = pageHeading(title, description, canManage ? 'Tambah' : null, () => openMasterCreate(type));
    const toolbar = el('div', 'toolbar');
    const search = el('input', 'filter-input');
    search.placeholder = `Cari ${type === 'drivers' ? 'nama atau kode supir' : type === 'units' ? 'kode atau nomor polisi' : 'nama atau kode'}`;
    search.value = state.search;
    search.addEventListener('keydown', event => { if (event.key === 'Enter') { state.search = search.value.trim(); state.pageNumber = 1; loadPage(); } });
    toolbar.append(search, button('Cari', () => { state.search = search.value.trim(); state.pageNumber = 1; loadPage(); }));
    const statusFilter = el('select');
    [['all', 'Semua status'], ['active', 'Aktif'], ['inactive', 'Nonaktif'], ...(type === 'drivers' ? [['pending', 'Menunggu ACC']] : []), ...(type === 'units' ? [['terkunci_servis', 'Terkunci servis'], ['dalam_perjalanan', 'Dalam perjalanan']] : [])]
        .forEach(([value, label]) => statusFilter.add(new Option(label, value)));
    statusFilter.value = state.masterStatus || 'all';
    statusFilter.setAttribute('aria-label', 'Filter status');
    statusFilter.addEventListener('change', () => { state.masterStatus = statusFilter.value; state.pageNumber = 1; loadPage(); });
    toolbar.append(statusFilter);
    wrap.append(heading, toolbar);
    const visibleRows = (result?.data || []).filter(record => {
        if (!state.masterStatus || state.masterStatus === 'all') return true;
        if (type === 'units' && ['terkunci_servis', 'dalam_perjalanan'].includes(state.masterStatus)) return record.status === state.masterStatus;
        const active = type === 'units' ? record.administrative_status === 'active' : record.is_active !== false;
        return state.masterStatus === 'pending' ? record.status === 'pending' : (state.masterStatus === 'active' ? active : !active);
    });
    if (visibleRows.length) {
        const columns = type === 'units' ? ['Kode / Polisi','Ukuran','Status','Odometer','Dokumen','Aksi']
            : type === 'drivers' ? ['Supir','Kode','Telepon','SIM berlaku','Status']
            : type === 'containers' ? ['Nomor','Ukuran','Kondisi','Lokasi','Status','Aksi']
            : ['Kode','Customer','Telepon','Email','Status','Aksi'];
        if (type === 'drivers') columns.push('Aksi');
        const rows = visibleRows.map(record => {
            const actions = el('div', 'row-actions');
            const active = type === 'units' ? record.administrative_status === 'active' : record.is_active !== false;
            if (canManage) {
                actions.append(button('Ubah', () => openMasterCreate(type, record)));
                if (record.administrative_status !== 'retired' && (type !== 'containers' || record.condition_status !== 'retired')) {
                    actions.append(button(active ? 'Nonaktifkan' : 'Aktifkan', () => setMasterActive(type, record, !active), 'button-quiet'));
                }
                actions.append(button('Hapus', () => deleteMaster(type, record), 'button-danger'));
            }
            if (type === 'units') return [el('div','',`${record.code || '-'} / ${record.license_plate}`), record.supported_container_size, statusBadge(record.status, statusLabel(record.status)), `${record.odometer_km} km`, `${record.inspection_valid_until || 'KIR -'} / ${record.registration_valid_until || 'STNK -'}`, actions];
            if (type === 'drivers') {
                const identity = el('div', 'driver-identity');
                if (record.foto_profil) { const photo = el('img', 'driver-avatar'); photo.src = publicAssetUrl(record.foto_profil); photo.alt = `Foto ${record.name}`; identity.append(photo); }
                identity.append(el('strong', 'cell-strong', record.name));
                const expiry = record.masa_berlaku_sim || record.license_expires_at;
                const days = expiry ? Math.ceil((new Date(`${expiry}T00:00:00`) - new Date(new Date().toDateString())) / 86400000) : null;
                const license = expiry ? `${expiry}${days !== null && days >= 0 && days < 30 ? ' · SIM < 30 hari' : ''}` : 'Belum diisi';
                const account = statusBadge(record.status || (active ? 'active' : 'inactive'), record.status === 'pending' ? 'Menunggu ACC' : active ? 'Aktif' : 'Nonaktif');
                return [identity, record.employee_code, record.phone, license, account, actions];
            }
            if (type === 'containers') return [record.number, record.size, statusBadge(record.condition_status, record.condition_status), record.current_location || 'Belum tercatat', statusBadge(active ? 'active' : 'inactive', active ? 'Aktif' : 'Nonaktif'), actions];
            return [record.code, record.name, record.phone, record.email || '-', statusBadge(active ? 'active' : 'inactive', active ? 'Aktif' : 'Nonaktif'), actions];
        });
        wrap.append(makeTable(columns, rows, result.meta));
    } else {
        const emptyMessages = {
            customers: ['Tambahkan customer agar Delivery Order dapat dibuat.', 'Belum ada customer'],
            units: ['Tambahkan unit truk untuk penugasan dan pencatatan servis.', 'Belum ada unit'],
            drivers: ['Tambahkan data supir beserta akun dan foto profil bila tersedia.', 'Belum ada supir'],
            containers: ['Data kontainer akan tampil setelah ditambahkan.', 'Belum ada kontainer'],
        };
        const [message, title] = emptyMessages[type] || ['Tambahkan data master atau ubah pencarian.', 'Belum ada data master'];
        wrap.append(empty(message, title));
    }
    workspace.append(wrap);
}
function openMasterCreate(type, record = null) {
    const names = { customers: 'Customer', units: 'Armada', drivers: 'Supir', containers: 'Kontainer' };
    const dialog = ensureSimpleDialog(`${type}-dialog`, `${record ? 'Ubah' : 'Tambah'} ${names[type]}`, masterFields[type]);
    dialog.dataset.type = type; dialog.dataset.recordId = record?.id || '';
    const form = $(`#${type}-dialog-form`);
    form.reset();
    if (form.elements.password) form.elements.password.required = !record;
    if (record) {
        Object.entries(record).forEach(([name, value]) => {
            if (form.elements[name] && form.elements[name].type !== 'file') form.elements[name].value = value ?? '';
        });
        if (type === 'drivers') {
            form.elements.name.value = record.name ?? '';
            form.elements.email.value = record.email ?? '';
            form.elements.license_number.value = record.nomor_sim || record.license_number || '';
            form.elements.license_expires_at.value = record.masa_berlaku_sim || record.license_expires_at || '';
        }
        if (type === 'customers') form.elements.pic_name.value = record.pic_name || record.name || '';
    }
    if (type === 'drivers') {
        const fileInput = form.elements.profile_photo;
        const dropzone = fileInput.closest('label');
        dropzone.classList.add('upload-dropzone');
        dropzone.setAttribute('data-upload-hint', 'Klik atau seret foto ke area ini');
        if (!dropzone.dataset.uploadReady) {
            dropzone.dataset.uploadReady = 'true';
            dropzone.addEventListener('dragover', event => {
                event.preventDefault();
                dropzone.classList.add('is-dragging');
            });
            dropzone.addEventListener('dragleave', event => {
                if (!dropzone.contains(event.relatedTarget)) dropzone.classList.remove('is-dragging');
            });
            dropzone.addEventListener('drop', event => {
                event.preventDefault();
                dropzone.classList.remove('is-dragging');
                const file = event.dataTransfer?.files?.[0];
                if (!file) return;
                const transfer = new DataTransfer();
                transfer.items.add(file);
                fileInput.files = transfer.files;
                fileInput.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }
        let preview = form.querySelector('.upload-preview');
        if (!preview) {
            preview = el('div', 'upload-preview field-span');
            const image = el('img'); image.alt = 'Pratinjau foto profil supir';
            const copy = el('span', 'upload-preview-copy', 'Foto tampil pada profil aplikasi supir. JPG atau PNG, maksimal 2 MB. Pratinjau dipotong persegi.');
            preview.append(image, copy);
            const grid = form.querySelector('.form-grid');
            grid.insertBefore(preview, form.elements.profile_photo.closest('label'));
        }
        const image = preview.querySelector('img');
        if (image.dataset.objectUrl) URL.revokeObjectURL(image.dataset.objectUrl);
        image.dataset.objectUrl = '';
        if (record?.foto_profil) image.src = publicAssetUrl(record.foto_profil);
        else image.removeAttribute('src');
        fileInput.onchange = () => {
            const file = fileInput.files[0];
            if (!file) return;
            if (!['image/jpeg', 'image/png'].includes(file.type)) {
                fileInput.value = '';
                toast('Pilih foto JPG atau PNG.', 'error');
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                fileInput.value = '';
                toast('Ukuran foto maksimal 2 MB.', 'error');
                return;
            }
            if (image.dataset.objectUrl) URL.revokeObjectURL(image.dataset.objectUrl);
            image.dataset.objectUrl = URL.createObjectURL(file);
            image.src = image.dataset.objectUrl;
        };
    }
    dialog.showModal();
}
async function cropSquarePhoto(file) {
    if (!file) return null;
    try {
        const bitmap = await createImageBitmap(file);
        const size = Math.min(bitmap.width, bitmap.height);
        const canvas = document.createElement('canvas');
        canvas.width = 512; canvas.height = 512;
        const context = canvas.getContext('2d');
        context.drawImage(bitmap, (bitmap.width - size) / 2, (bitmap.height - size) / 2, size, size, 0, 0, 512, 512);
        bitmap.close();
        const blob = await new Promise(resolve => canvas.toBlob(resolve, file.type, .9));
        return blob ? new File([blob], file.name, { type: file.type, lastModified: Date.now() }) : file;
    } catch {
        return file;
    }
}
async function createMaster(dialog, event) {
    event.preventDefault();
    const type = dialog.dataset.type;
    const form = event.target instanceof HTMLFormElement ? event.target : dialog.querySelector('form');
    if (!form) return;
    try {
        const editing = Boolean(dialog.dataset.recordId);
        const body = normalizeMasterBody(type, form, editing);
        if (type === 'drivers' && body instanceof FormData && form.elements.profile_photo.files[0]) {
            body.set('profile_photo', await cropSquarePhoto(form.elements.profile_photo.files[0]));
        }
        const multipartUpdate = editing && body instanceof FormData;
        const result = await api(`/${type}${editing ? `/${dialog.dataset.recordId}` : ''}`, { method: multipartUpdate ? 'POST' : editing ? 'PATCH' : 'POST', body });
        dialog.close();
        toast(editing ? 'Perubahan data master tersimpan.' : 'Data master tersimpan.');
        await loadPage();
    } catch (error) { fail(error); }
}
async function setMasterActive(type, record, active) {
    const name = record.name || record.license_plate || record.number || record.code;
    if (!await confirmAction(`${active ? 'Aktifkan' : 'Nonaktifkan'} ${name}?`, 'Perubahan ini memengaruhi pilihan data pada transaksi baru.', active ? 'Aktifkan' : 'Nonaktifkan', !active)) return;
    const body = type === 'units' ? { administrative_status: active ? 'active' : 'inactive' } : { is_active: active };
    try { await api(`/${type}/${record.id}`, { method: 'PATCH', body }); toast('Status master diperbarui.'); await loadPage(); }
    catch (error) { fail(error); }
}
async function deleteMaster(type, record) {
    const name = record.name || record.license_plate || record.number || record.code;
    if (!await confirmAction(`Hapus ${name}?`, 'Data yang sudah dipakai transaksi ditolak agar histori tetap aman.', 'Hapus data', true)) return;
    try { await api(`/${type}/${record.id}`, { method: 'DELETE' }); toast('Data master dihapus.'); await loadPage(); }
    catch (error) { fail(error); }
}

async function loadMaintenances() {
    if (!requireRole(['super_admin','mekanik'])) return;
    $('#stats-grid').replaceChildren();
    const workspace = $('#workspace');
    setLoading(workspace);
    const historyOnly = state.page === 'maintenance-history';
    const status = historyOnly ? 'completed' : (state.maintenanceStatus || 'all');
    const query = new URLSearchParams({ page: String(state.pageNumber), per_page: historyOnly ? '100' : '25' });
    if (status !== 'all') query.set('status', status);
    if (historyOnly && state.maintenanceUnit && state.maintenanceUnit !== 'all') query.set('unit_id', state.maintenanceUnit);
    if (historyOnly && state.maintenanceFrom) query.set('date_from', state.maintenanceFrom);
    if (historyOnly && state.maintenanceTo) query.set('date_to', state.maintenanceTo);
    if (historyOnly && state.maintenanceCategory && state.maintenanceCategory !== 'all') query.set('category', state.maintenanceCategory);
    const [result, units] = await Promise.all([
        api(`/maintenances?${query}`),
        historyOnly ? api('/units?per_page=100') : Promise.resolve({ data: [] }),
    ]);
    workspace.replaceChildren();
    const wrap = el('div', 'workspace');
    const canManageMaintenance = ['super_admin','mekanik'].includes(role) && !historyOnly;
    wrap.append(pageHeading(historyOnly ? 'Riwayat Servis & Sparepart' : 'Transaksi Maintenance', historyOnly ? 'Catatan pekerjaan dan komponen dari servis selesai.' : 'Jadwal servis, pekerjaan aktual, dan biaya armada.', canManageMaintenance ? 'Jadwalkan servis' : null, () => openMaintenanceDialog()));
    const toolbar = el('div', 'toolbar maintenance-toolbar');
    if (!historyOnly) {
        const filter = el('select');
        [['all', 'Semua status'], ['scheduled', 'Terjadwal'], ['in_progress', 'Sedang servis'], ['completed', 'Selesai'], ['cancelled', 'Dibatalkan']].forEach(([value, label]) => filter.add(new Option(label, value)));
        filter.value = state.maintenanceStatus || 'all';
        filter.setAttribute('aria-label', 'Filter status maintenance');
        filter.addEventListener('change', () => { state.maintenanceStatus = filter.value; state.pageNumber = 1; loadPage(); });
        toolbar.append(filter);
    } else {
        const unitFilter = el('select');
        unitFilter.setAttribute('aria-label', 'Filter unit servis');
        unitFilter.add(new Option('Semua unit', 'all'));
        (units.data || []).forEach(unit => unitFilter.add(new Option(`${unit.license_plate} · ${unit.code}`, String(unit.id))));
        unitFilter.value = state.maintenanceUnit || 'all';
        unitFilter.addEventListener('change', () => { state.maintenanceUnit = unitFilter.value; state.pageNumber = 1; loadPage(); });
        const categoryFilter = el('select');
        [['all', 'Semua kategori'], ['sparepart', 'Sparepart'], ['jasa', 'Jasa']].forEach(([value, label]) => categoryFilter.add(new Option(label, value)));
        categoryFilter.value = state.maintenanceCategory || 'all';
        categoryFilter.setAttribute('aria-label', 'Filter kategori pekerjaan');
        categoryFilter.addEventListener('change', () => { state.maintenanceCategory = categoryFilter.value; state.pageNumber = 1; loadPage(); });
        const dateFrom = el('input', 'filter-input');
        dateFrom.type = 'date';
        dateFrom.value = state.maintenanceFrom || '';
        dateFrom.setAttribute('aria-label', 'Tanggal servis dari');
        dateFrom.addEventListener('change', () => {
            if (dateFrom.value && state.maintenanceTo && dateFrom.value > state.maintenanceTo) {
                toast('Tanggal dari tidak boleh melewati tanggal sampai.', 'error');
                dateFrom.value = state.maintenanceFrom || '';
                return;
            }
            state.maintenanceFrom = dateFrom.value; state.pageNumber = 1; loadPage();
        });
        const dateTo = el('input', 'filter-input');
        dateTo.type = 'date';
        dateTo.value = state.maintenanceTo || '';
        dateTo.setAttribute('aria-label', 'Tanggal servis sampai');
        dateTo.addEventListener('change', () => {
            if (dateTo.value && state.maintenanceFrom && dateTo.value < state.maintenanceFrom) {
                toast('Tanggal sampai harus sama atau setelah tanggal dari.', 'error');
                dateTo.value = state.maintenanceTo || '';
                return;
            }
            state.maintenanceTo = dateTo.value; state.pageNumber = 1; loadPage();
        });
        toolbar.append(unitFilter, dateFrom, dateTo, categoryFilter);
    }
    if (toolbar.childElementCount) wrap.append(toolbar);
    const localDate = value => value ? new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date(value)) : '';
    const visibleRecords = (result.data || []).map(record => {
        const items = record.items || [];
        const matchingItems = items.filter(item => {
            const category = item.spare_part_name ? 'sparepart' : 'jasa';
            return !historyOnly || !state.maintenanceCategory || state.maintenanceCategory === 'all' || category === state.maintenanceCategory;
        });
        const date = localDate(record.actual_end_at || record.scheduled_start_at);
        const matchesUnit = !historyOnly || !state.maintenanceUnit || state.maintenanceUnit === 'all' || String(record.unit?.id) === state.maintenanceUnit;
        const matchesFrom = !historyOnly || !state.maintenanceFrom || date >= state.maintenanceFrom;
        const matchesTo = !historyOnly || !state.maintenanceTo || date <= state.maintenanceTo;
        const matchesCategory = !historyOnly || !state.maintenanceCategory || state.maintenanceCategory === 'all' || matchingItems.length > 0;
        return { ...record, matchingItems, date, visible: matchesUnit && matchesFrom && matchesTo && matchesCategory };
    }).filter(record => record.visible);
    if (visibleRecords.length) wrap.append(makeTable(['Nomor','Truk','Pekerjaan / Sparepart','Tanggal servis','Biaya aktual','Status','Tindakan'], visibleRecords.map(record => {
        const actions = el('div','row-actions');
        if (canManageMaintenance && record.status === 'scheduled') {
            actions.append(button('Ubah jadwal', () => openMaintenanceDialog(record)));
            actions.append(button('Hapus', () => deleteMaintenance(record), 'button-danger'));
        }
        if (canManageMaintenance && record.status === 'scheduled') actions.append(button('Mulai', () => startMaintenance(record), 'button-primary'));
        if (canManageMaintenance && record.status === 'in_progress') actions.append(button('Rincian / Selesaikan', () => editMaintenanceItems(record), 'button-primary'));
        const items = record.matchingItems.map(item => item.spare_part_name ? `Sparepart: ${item.spare_part_name}` : `Jasa: ${item.work_description}`).join(' · ');
        return [record.number, record.unit?.license_plate || '-', items || record.complaint || '-', formatDate(record.actual_end_at || record.scheduled_start_at), formatMoney(record.actual_cost), statusBadge(record.status), actions];
    }), result.meta));
    else wrap.append(empty(historyOnly ? 'Ubah filter atau tunggu servis selesai untuk melihat riwayat dan rincian item.' : 'Jadwalkan maintenance saat truk perlu perawatan.', historyOnly ? 'Belum ada riwayat servis' : 'Belum ada catatan maintenance'));
    workspace.append(wrap);
}
async function loadFleetStatus() {
    if (!requireRole(['super_admin', 'mekanik'])) return;
    $('#stats-grid').replaceChildren();
    const workspace = $('#workspace'); setLoading(workspace);
    const [units, scheduled, inProgress] = await Promise.all([
        api('/units?per_page=100'),
        api('/maintenances?status=scheduled&per_page=100'),
        api('/maintenances?status=in_progress&per_page=100'),
    ]);
    workspace.replaceChildren(pageHeading('Status Armada & Kunci Unit', 'Unit servis aktif terkunci otomatis dan tidak tersedia untuk penugasan.', null, null));
    const activeMaintenance = [...scheduled.data, ...inProgress.data];
    const serviceByUnit = new Map(activeMaintenance.map(record => [Number(record.unit?.id), record]));
    const countStatus = status => units.data.filter(unit => unit.status === status).length;
    const summary = el('div', 'fleet-summary-grid');
    [
        ['Total Armada', units.data.length, 'unit terdaftar', 'total'],
        ['Tersedia', countStatus('tersedia'), 'siap ditugaskan', 'available'],
        ['Sedang Jalan', countStatus('dalam_perjalanan'), 'dalam perjalanan', 'moving'],
        ['Terkunci Servis', countStatus('terkunci_servis'), 'sedang ditangani bengkel', 'locked'],
    ].forEach(([label, value, meta, type]) => {
        const card = el('article', `fleet-summary-card fleet-summary-${type}`);
        card.append(el('span', 'fleet-summary-label', label), el('strong', 'fleet-summary-value', value), el('small', 'fleet-summary-meta', meta));
        summary.append(card);
    });

    const filters = el('div', 'fleet-status-filters');
    filters.setAttribute('role', 'group');
    filters.setAttribute('aria-label', 'Filter status armada');
    const filterOptions = [
        ['all', 'Semua', units.data.length],
        ['tersedia', 'Tersedia', countStatus('tersedia')],
        ['dalam_perjalanan', 'Sedang Jalan', countStatus('dalam_perjalanan')],
        ['terkunci_servis', 'Terkunci Servis', countStatus('terkunci_servis')],
    ];
    const grid = el('div', 'fleet-card-grid grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5');
    const renderCards = () => {
        grid.replaceChildren();
        const visibleUnits = units.data.filter(unit => state.fleetFilter === 'all' || unit.status === state.fleetFilter);
        visibleUnits.forEach(unit => {
            const record = serviceByUnit.get(Number(unit.id));
            const locked = unit.status === 'terkunci_servis';
            const card = el('article', `fleet-card bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex flex-col justify-between${locked ? ' is-locked border-l-4 border-l-rose-500 bg-rose-50 border-rose-200' : ''}`);
            const head = el('div', 'fleet-card-head');
            const unitCopy = el('div', 'fleet-unit-copy');
            unitCopy.append(
                el('strong', 'fleet-unit-code', unit.code || unit.kode_unit || 'Unit PJL'),
                el('span', 'fleet-unit-meta', `${unit.merk || 'Truk'} ${unit.tahun || ''}`.trim()),
            );
            const badge = el('span', `fleet-status-badge fleet-status-${unit.status || 'unknown'}`);
            if (locked) {
                const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                icon.setAttribute('viewBox', '0 0 24 24');
                icon.setAttribute('fill', 'none');
                icon.setAttribute('stroke', 'currentColor');
                icon.setAttribute('stroke-width', '2');
                icon.setAttribute('aria-hidden', 'true');
                const lockShape = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                lockShape.setAttribute('d', 'M7 10V7a5 5 0 0 1 10 0v3M5 10h14v11H5z');
                icon.append(lockShape);
                badge.append(icon);
            } else badge.append(el('span', 'fleet-status-dot'));
            const statusText = ({ tersedia: 'Tersedia', dalam_perjalanan: 'Sedang Jalan', terkunci_servis: 'Terkunci Servis' })[unit.status] || statusLabel(unit.status);
            badge.append(el('span', '', statusText));
            head.append(unitCopy, badge);

            const plate = el('h3', 'fleet-license-plate text-xl font-bold text-slate-900 tracking-tight', unit.nomor_polisi || unit.license_plate || 'Nomor polisi belum diisi');
            const specs = el('div', 'fleet-spec-grid');
            const odometer = el('div', 'fleet-spec');
            odometer.append(el('span', 'fleet-spec-label', 'Odometer'), el('strong', 'fleet-spec-value', `${Number(unit.odometer_km || 0).toLocaleString('id-ID')} km`));
            const container = el('div', 'fleet-spec');
            container.append(el('span', 'fleet-spec-label', 'Kapasitas kontainer'), el('strong', 'fleet-spec-value', `${unit.supported_container_size || '-'} Kontainer`));
            specs.append(odometer, container);
            card.append(head, plate, specs);

            if (record && locked) {
                const service = el('section', 'fleet-service');
                service.setAttribute('aria-label', 'Informasi servis aktif');
                service.append(
                    el('span', 'fleet-service-label', 'Servis aktif'),
                    el('strong', 'fleet-service-ticket', record.number || record.kode_servis || 'Nomor servis belum tersedia'),
                    el('p', 'fleet-service-complaint', record.complaint || 'Keluhan belum dicatat.'),
                    el('small', 'fleet-service-time', `${record.status === 'in_progress' ? 'Masuk bengkel' : 'Jadwal servis'} · ${formatDate(record.actual_start_at || record.scheduled_start_at)}`),
                );
                card.append(service);
                const action = record.status === 'in_progress'
                    ? button('Rincian / Selesaikan', () => editMaintenanceItems(record), 'button-primary')
                    : button('Mulai Servis', () => startMaintenance(record), 'button-primary');
                action.classList.add('fleet-service-action');
                card.append(action);
            } else if (locked) {
                card.append(el('p', 'fleet-service-hint', 'Unit terkunci tanpa transaksi servis aktif. Minta pemeriksaan Super Admin.'));
            }
            grid.append(card);
        });
        if (!visibleUnits.length) grid.append(empty(
            state.fleetFilter === 'all' ? 'Tambahkan unit melalui Master Unit.' : 'Tidak ada unit dengan status ini.',
            state.fleetFilter === 'all' ? 'Belum ada unit' : 'Armada tidak ditemukan',
        ));
    };
    filterOptions.forEach(([value, label, count]) => {
        const filter = el('button', `button button-small fleet-status-filter${state.fleetFilter === value ? ' is-active' : ''}`, `${label} · ${count}`);
        filter.type = 'button';
        filter.dataset.statusFilter = value;
        filter.setAttribute('aria-pressed', String(state.fleetFilter === value));
        filter.addEventListener('click', () => {
            state.fleetFilter = value;
            filters.querySelectorAll('.fleet-status-filter').forEach(item => {
                const active = item.dataset.statusFilter === value;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-pressed', String(active));
            });
            renderCards();
        });
        filters.append(filter);
    });
    renderCards();
    workspace.append(summary, filters, grid);
}
async function openMaintenanceDialog(record = null) {
    const fields = [['unit_id','Armada','unit-select'],['type','Jenis','select:preventive,corrective'],['scheduled_start_at','Mulai','datetime-local'],['scheduled_end_at','Selesai','datetime-local'],['complaint','Keluhan','text'],['estimated_cost','Estimasi biaya','number']];
    const dialog = ensureSimpleDialog('maintenance-create-dialog','Jadwalkan maintenance',fields);
    const form = $('#maintenance-create-dialog-form');
    form.reset();
    form.dataset.formType = 'maintenance-save';
    form.dataset.recordId = record?.id || '';
    form.dataset.version = record?.version || '';
    const units = await api('/units?per_page=100');
    const unitSelect = form.elements.unit_id;
    unitSelect.replaceChildren(new Option('Pilih armada', ''));
    const availableUnits = (units?.data || []).filter(unit => unit.administrative_status === 'active' && unit.status === 'tersedia');
    availableUnits
        .forEach(unit => unitSelect.add(new Option(`${unit.license_plate} · ${unit.code}`, unit.id)));
    if (!availableUnits.length) unitSelect.options[0].textContent = 'Belum ada unit tersedia';
    let availabilityHint = $('#maintenance-empty-hint', dialog);
    if (!availabilityHint) {
        availabilityHint = el('p', 'form-hint field-span alert alert-warning', 'Tambahkan unit aktif yang tersedia sebelum menjadwalkan servis.');
        availabilityHint.id = 'maintenance-empty-hint';
        form.querySelector('.form-grid').append(availabilityHint);
    }
    if (record) {
        $('#maintenance-create-dialog h2').textContent = `Ubah ${record.number}`;
        form.elements.unit_id.closest('label').hidden = true;
        form.elements.type.closest('label').hidden = true;
        form.elements.unit_id.required = false;
        Object.entries({ type: record.type, scheduled_start_at: toLocalInput(record.scheduled_start_at), scheduled_end_at: toLocalInput(record.scheduled_end_at), complaint: record.complaint, estimated_cost: record.estimated_cost }).forEach(([name, value]) => { form.elements[name].value = value ?? ''; });
    } else {
        $('#maintenance-create-dialog h2').textContent = 'Jadwalkan maintenance';
        form.elements.unit_id.closest('label').hidden = false;
        form.elements.type.closest('label').hidden = false;
        form.elements.unit_id.required = true;
        form.elements.scheduled_start_at.value = toLocalInput(new Date(Date.now()+86400000));
        form.elements.scheduled_end_at.value = toLocalInput(new Date(Date.now()+2*86400000));
        form.elements.estimated_cost.value = '0.00';
    }
    availabilityHint.hidden = Boolean(record) || availableUnits.length > 0;
    form.querySelector('[type="submit"]').disabled = !record && availableUnits.length === 0;
    dialog.showModal();
}
async function createMaintenance(form, dialog) {
    const body = Object.fromEntries(new FormData(form).entries()); body.estimated_cost ||= '0.00';
    const editing = Boolean(form.dataset.recordId);
    if (editing) body.version = Number(form.dataset.version); else body.unit_id = Number(body.unit_id);
    body.scheduled_start_at = new Date(body.scheduled_start_at).toISOString();
    body.scheduled_end_at = new Date(body.scheduled_end_at).toISOString();
    try { await api(`/maintenances${editing ? `/${form.dataset.recordId}` : ''}`,{method:editing?'PATCH':'POST',body}); dialog.close(); toast(editing ? 'Jadwal maintenance diperbarui.' : 'Jadwal maintenance tersimpan.'); await loadPage(); }
    catch(error){fail(error);}
}
async function deleteMaintenance(record) {
    if (!await confirmAction(`Hapus jadwal ${record.number}?`, 'Hanya jadwal yang belum dimulai dapat dihapus.', 'Hapus jadwal', true)) return;
    try { await api(`/maintenances/${record.id}`, { method: 'DELETE', body: { version: record.version } }); toast('Jadwal maintenance dihapus.'); await loadPage(); }
    catch (error) { fail(error); }
}
async function startMaintenance(record) {
    const result = await actionDialog({ title: `Mulai servis ${record.unit?.license_plate || ''}`, description: 'Unit akan terkunci dari penugasan sampai servis selesai.', confirmText: 'Mulai servis', fields: [{ name: 'odometer_km', label: 'Odometer masuk (km)', type: 'number', min: 0, required: true, value: record.unit?.odometer_km || 0 }] });
    if (!result) return;
    try { await api(`/maintenances/${record.id}/start`,{method:'POST',body:{version:record.version,odometer_km:Number(result.odometer_km)}}); toast('Maintenance dimulai; armada diblokir untuk penugasan.'); await loadPage(); }
    catch(error){fail(error);}
}
async function editMaintenanceItems(record) {
    const result = await actionDialog({ title: `Rincian servis ${record.number}`, description: 'Catat jasa dan sparepart sebelum unit dilepas dari bengkel.', confirmText: 'Simpan rincian', fields: [
        { name: 'work_description', label: 'Pekerjaan / jasa', required: true, maxLength: 180 },
        { name: 'spare_part_name', label: 'Nama sparepart', maxLength: 160 },
        { name: 'quantity', label: 'Jumlah sparepart', type: 'number', min: .01, step: .01, value: '1.00', required: true },
        { name: 'parts_unit_price', label: 'Harga sparepart per unit (Rp)', type: 'number', min: 0, step: .01, value: '0.00', required: true },
        { name: 'labor_cost', label: 'Biaya jasa (Rp)', type: 'number', min: 0, step: .01, value: '0.00', required: true },
    ] });
    if (!result) return;
    try {
        const items = await api(`/maintenances/${record.id}/items`,{method:'PUT',body:{version:record.version,items:[{work_description:result.work_description,spare_part_name:result.spare_part_name || null,quantity:result.quantity,parts_unit_price:result.parts_unit_price,labor_cost:result.labor_cost}]}});
        const complete = await confirmAction('Selesaikan servis?', 'Pastikan pekerjaan selesai dan unit lulus pemeriksaan sebelum dibuka kembali.', 'Tandai servis selesai');
        if (!complete) return loadPage();
        await api(`/maintenances/${record.id}/complete`,{method:'POST',body:{version:items.data.version,release_check_passed:true}});
        toast('Maintenance selesai. Armada dapat diperiksa kembali.'); await loadPage();
    } catch(error){fail(error);}
}

async function loadInvoices() {
    if (!requireRole(['super_admin','admin'])) return;
    $('#stats-grid').replaceChildren(); const workspace = $('#workspace'); setLoading(workspace);
    const result = await api(`/invoices?page=${state.pageNumber}&per_page=25`);
    workspace.replaceChildren();
    const wrap = el('div','workspace');
    const canManageInvoices = ['super_admin','admin'].includes(role);
    wrap.append(pageHeading('Invoice', 'Sumber biaya, penerbitan, pembayaran, dan piutang.', canManageInvoices ? 'Buat draft invoice' : null, openInvoiceDialog));
    if (result.data.length) wrap.append(makeTable(['Nomor','Customer / DO','Jatuh tempo','Total','Pembayaran','Status','Tindakan'],result.data.map(invoice=>{
        const actions=el('div','row-actions');
        actions.append(button('Detail', () => showInvoiceDetails(invoice)));
        if(canManageInvoices && invoice.status==='draft') {
            actions.append(button('Ubah',()=>openInvoiceEditDialog(invoice)));
            actions.append(button('Hapus',()=>deleteInvoice(invoice),'button-danger'));
            actions.append(button('Terbitkan',()=>issueInvoice(invoice),'button-primary'));
        }
        if(invoice.status==='issued'){
            if(canManageInvoices) actions.append(button('Catat pembayaran',()=>recordPayment(invoice),'button-quiet'));
            if(['super_admin','admin'].includes(role)) actions.append(button('PDF',()=>window.open(appUrl(`admin/invoices/${invoice.id}/pdf`),'_blank','noopener'),'button-quiet'));
            if(canManageInvoices) actions.append(button('Void',()=>voidInvoice(invoice),'button-danger'));
        }
        const paymentStatus = invoice.payment_status || invoice.status;
        return [invoice.number||`Draft #${invoice.id}`,`${invoice.customer.name} / ${invoice.delivery_order.number}`,invoice.due_date,formatMoney(invoice.total),`${formatMoney(invoice.paid_amount)} / sisa ${formatMoney(invoice.outstanding)}`,statusBadge(invoice.is_overdue ? 'overdue' : paymentStatus, invoice.is_overdue ? 'Terlambat' : paymentLabel(paymentStatus)),actions];
    }),result.meta));
    else wrap.append(empty('Invoice muncul setelah perjalanan selesai dan bukti POD siap.','Belum ada invoice'));
    workspace.append(wrap);
}
async function showInvoiceDetails(invoice) {
    try {
        const response = await api(`/invoices/${invoice.id}`);
        const record = response.data;
        const dialog = el('dialog', 'dialog order-detail-dialog');
        const content = el('div', 'dialog-form');
        const heading = el('div', 'dialog-heading');
        const title = el('div');
        title.append(el('p', 'eyebrow', 'KEUANGAN / RINCIAN INVOICE'), el('h2', '', record.number || `Draft #${record.id}`));
        heading.append(title, button('Tutup', () => dialog.close()));

        const facts = el('div', 'order-detail-grid');
        const factsData = [
            ['Customer', record.billing_snapshot?.customer?.name || record.customer?.name],
            ['Delivery Order', record.delivery_order?.number],
            ['Status', paymentLabel(record.payment_status || record.status)],
            ['Tanggal terbit', record.issue_date || 'Belum diterbitkan'],
            ['Jatuh tempo', record.due_date],
            ['Subtotal', formatMoney(record.subtotal)],
            ['Diskon', formatMoney(record.discount_amount)],
            ['Pajak', formatMoney(record.tax_amount)],
            ['Total', formatMoney(record.total)],
            ['Dibayar / sisa', `${formatMoney(record.paid_amount)} / ${formatMoney(record.outstanding)}`],
        ];
        facts.replaceChildren(...factsData.map(([label, value]) => {
            const fact = el('div', 'order-detail-fact');
            fact.append(el('span', '', label), el('strong', '', value || '-'));
            return fact;
        }));

        const itemsPanel = el('section', 'order-detail-items');
        itemsPanel.append(el('h3', '', 'Rincian tagihan'));
        const itemList = el('div', 'order-item-list');
        (record.items || []).forEach(item => {
            const row = el('div', 'order-item-row');
            const copy = el('div');
            copy.append(el('strong', '', item.description), el('small', '', `${item.quantity} × ${formatMoney(item.unit_price)}`));
            row.append(copy, el('strong', '', formatMoney(item.line_total)));
            itemList.append(row);
        });
        if (!(record.items || []).length) itemList.append(empty('Rincian tampil setelah invoice diterbitkan.', 'Belum ada rincian'));
        itemsPanel.append(itemList);

        const paymentPanel = el('section', 'order-detail-items');
        paymentPanel.append(el('h3', '', 'Riwayat pembayaran'));
        const paymentList = el('div', 'order-item-list');
        (record.payments || []).forEach(payment => {
            const row = el('div', 'order-item-row');
            const copy = el('div');
            copy.append(el('strong', '', formatMoney(payment.amount)), el('small', '', `${formatDate(payment.paid_at)} · ${payment.method} · ${payment.reference || 'Tanpa referensi'}`));
            row.append(copy);
            paymentList.append(row);
        });
        if (!(record.payments || []).length) paymentList.append(el('p', 'notification-empty', 'Belum ada pembayaran tercatat.'));
        paymentPanel.append(paymentList);

        const actions = el('div', 'dialog-actions');
        if (record.status === 'issued') actions.append(button('Cetak PDF Invoice', () => window.open(appUrl(`admin/invoices/${record.id}/pdf`), '_blank', 'noopener'), 'button-primary'));
        content.append(heading, facts, itemsPanel, paymentPanel, actions);
        dialog.append(content);
        document.body.append(dialog);
        dialog.addEventListener('close', () => dialog.remove(), { once: true });
        dialog.showModal();
    } catch (error) { fail(error); }
}
function openInvoiceEditDialog(invoice) {
    const fields = [['version','Versi','number'],['due_date','Jatuh tempo','date'],['discount_amount','Diskon (IDR)','number'],['tax_rate_bps','Tarif pajak (basis points)','number']];
    const dialog = ensureSimpleDialog('invoice-edit-dialog', `Ubah ${invoice.number || 'draft invoice'}`, fields);
    const form = $('#invoice-edit-dialog-form');
    $('#invoice-edit-dialog h2').textContent = `Ubah ${invoice.number || 'draft invoice'}`;
    form.dataset.formType = 'invoice-edit';
    form.reset();
    Object.entries({ version: invoice.version, due_date: invoice.due_date, discount_amount: invoice.discount_amount, tax_rate_bps: invoice.tax_rate_bps }).forEach(([name, value]) => { form.elements[name].value = value ?? ''; });
    form.elements.version.min = '1';
    form.elements.discount_amount.min = '0';
    form.elements.tax_rate_bps.min = '0'; form.elements.tax_rate_bps.max = '10000';
    dialog.dataset.recordId = invoice.id;
    dialog.showModal();
}
async function saveInvoiceEdit(form, dialog) {
    const body = Object.fromEntries(new FormData(form).entries());
    body.version = Number(body.version); body.tax_rate_bps = Number(body.tax_rate_bps);
    try { await api(`/invoices/${dialog.dataset.recordId}`, { method: 'PATCH', body }); dialog.close(); toast('Draft invoice diperbarui.'); await loadPage(); }
    catch (error) { fail(error); }
}
async function deleteInvoice(invoice) {
    if (!await confirmAction(`Hapus draft invoice ${invoice.number || `#${invoice.id}`}?`, 'Hanya invoice draft yang dapat dihapus.', 'Hapus invoice', true)) return;
    try { await api(`/invoices/${invoice.id}`, { method: 'DELETE', body: { version: invoice.version } }); toast('Draft invoice dihapus.'); await loadPage(); }
    catch (error) { fail(error); }
}
async function voidInvoice(invoice) {
    const result = await actionDialog({ title: `Void invoice ${invoice.number}?`, description: 'Alasan void tersimpan pada histori keuangan.', confirmText: 'Void invoice', danger: true, fields: [{ name: 'reason', label: 'Alasan void', type: 'textarea', required: true, maxLength: 2000, full: true }] });
    if (!result?.reason || result.reason.trim().length < 3) return;
    try { await api(`/invoices/${invoice.id}/void`, { method: 'POST', body: { version: invoice.version, reason: result.reason.trim() } }); toast('Invoice di-void.'); await loadPage(); }
    catch (error) { fail(error); }
}
async function openInvoiceDialog() {
    try {
        const sources = await api('/invoices/billable-sources?per_page=100');
        if (!(sources?.data || []).length) {
            toast('Belum ada perjalanan selesai yang dapat ditagih. Selesaikan DO dan lengkapi bukti POD terlebih dahulu.', 'error');
            return;
        }
        const groups = new Map();
        sources.data.forEach(trip => {
            const order = trip.delivery_order;
            if (!groups.has(order.id)) {
                groups.set(order.id, {
                    ...order, customer: trip.customer.name, trips: [],
                    photoVerificationComplete: trip.photo_verification_complete === true,
                });
            } else {
                groups.get(order.id).photoVerificationComplete &&= trip.photo_verification_complete === true;
            }
            groups.get(order.id).trips.push(trip);
        });

        const dialog = document.createElement('dialog');
        dialog.className = 'dialog';
        dialog.id = 'invoice-create-dialog';
        dialog.innerHTML = `<form class="dialog-form" id="invoice-create-form"><div class="dialog-heading"><div><p class="eyebrow">KEUANGAN / INVOICE BARU</p><h2>Buat draft invoice</h2></div><button type="button" class="icon-button" data-close-dialog>Tutup</button></div><div class="form-grid"><label class="field-span">Delivery Order<select name="delivery_order_id" required></select></label><div class="field-span"><strong>Perjalanan yang ditagih</strong><div id="billable-trip-list" class="billable-list"></div></div><div id="invoice-photo-warning" class="alert alert-warning field-span" hidden></div><label>Jatuh tempo<input name="due_date" type="date" required></label><label>Diskon (IDR)<input name="discount_amount" value="0.00" inputmode="decimal" required></label><label>Tarif pajak (basis poin)<input name="tax_rate_bps" type="number" min="0" max="10000" value="0" required></label></div><div id="invoice-form-error" class="alert alert-danger" hidden></div><div class="dialog-actions"><button type="button" class="button button-quiet" data-close-dialog>Batal</button><button class="button button-primary" type="submit">Simpan draft</button></div></form>`;
        document.body.append(dialog);
        const form = $('#invoice-create-form', dialog);
        const select = form.elements.delivery_order_id;
        [...groups.values()].forEach(order => select.add(new Option(`${order.number} · ${order.customer} (${order.trips.length} perjalanan)`, order.id)));
        const dueDate = new Date();
        dueDate.setDate(dueDate.getDate() + 30);
        form.elements.due_date.value = new Date(dueDate.getTime() - dueDate.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        const renderTrips = () => {
            const order = groups.get(Number(select.value));
            const list = $('#billable-trip-list', dialog);
            const warning = $('#invoice-photo-warning', dialog);
            list.replaceChildren();
            warning.hidden = order?.photoVerificationComplete === true;
            warning.textContent = warning.hidden ? '' : 'Peringatan: tiga foto bukti belum terverifikasi penuh. Periksa halaman Live GPS sebelum menerbitkan invoice.';
            order?.trips.forEach(trip => {
                const label = el('label', 'billable-trip');
                const checkbox = el('input');
                checkbox.type = 'checkbox'; checkbox.name = 'trip_ids'; checkbox.value = trip.id; checkbox.checked = true;
                const copy = el('span');
                copy.append(el('strong', '', `${trip.number} · ${formatMoney(trip.amount)}`), el('small', '', trip.description));
                label.append(checkbox, copy); list.append(label);
            });
        };
        select.addEventListener('change', renderTrips);
        renderTrips();
        let retryState = null;
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const tripIds = [...form.querySelectorAll('[name="trip_ids"]:checked')].map(input => Number(input.value));
            const errorBox = $('#invoice-form-error', dialog);
            if (!tripIds.length) { errorBox.textContent = 'Pilih minimal satu perjalanan.'; errorBox.hidden = false; return; }
            const payload = {
                delivery_order_id: Number(select.value), trip_ids: tripIds,
                due_date: form.elements.due_date.value,
                discount_amount: form.elements.discount_amount.value,
                tax_rate_bps: Number(form.elements.tax_rate_bps.value),
            };
            const serializedPayload = JSON.stringify(payload);
            if (!retryState || retryState.payload !== serializedPayload) {
                retryState = { payload: serializedPayload, key: uuid() };
            }
            const submit = form.querySelector('[type="submit"]');
            submit.disabled = true;
            errorBox.hidden = true;
            try {
                await api('/invoices', { method: 'POST', key: retryState.key, body: payload });
                retryState = null;
                dialog.close(); dialog.remove(); toast('Draft invoice tersimpan. Total dihitung server.'); await loadPage();
            } catch (error) {
                if (error.status !== 0 && error.status < 500 && error.payload?.code !== 'IDEMPOTENCY_IN_PROGRESS') retryState = null;
                errorBox.textContent = error.message; errorBox.hidden = false; submit.disabled = false;
            }
        });
        dialog.addEventListener('close', () => dialog.remove(), { once: true });
        dialog.showModal();
    } catch (error) { fail(error); }
}
async function issueInvoice(invoice) {
    if(!await confirmAction(`Terbitkan invoice ${invoice.number || `#${invoice.id}`}?`, 'Snapshot tagihan menjadi tetap setelah diterbitkan.', 'Terbitkan invoice')) return;
    try{await api(`/invoices/${invoice.id}/issue`,{method:'POST',body:{version:invoice.version}});toast('Invoice diterbitkan.');await loadPage();}
    catch(error){fail(error);}
}
async function recordPayment(invoice) {
    const result = await actionDialog({ title: `Catat pembayaran ${invoice.number}`, description: `Sisa tagihan ${formatMoney(invoice.outstanding)}.`, confirmText: 'Catat pembayaran', fields: [
        { name: 'amount', label: 'Jumlah pembayaran (Rp)', type: 'number', min: .01, step: .01, required: true },
        { name: 'reference', label: 'Referensi pembayaran', maxLength: 120 },
    ] });
    if (!result?.amount) return;
    const normalizedAmount = result.amount.trim();
    const normalizedReference = (result.reference || '').trim();
    const fingerprint = JSON.stringify([invoice.id, normalizedAmount, normalizedReference]);
    let pending = pendingPaymentRetries.get(fingerprint);
    if (!pending) {
        pending = {
            key: uuid(),
            body: { amount: normalizedAmount, paid_at: new Date().toISOString(), method: 'bank_transfer', reference: normalizedReference || null },
        };
        pendingPaymentRetries.set(fingerprint, pending);
    }
    try {
        await api(`/invoices/${invoice.id}/payments`, { method: 'POST', body: pending.body, key: pending.key });
        pendingPaymentRetries.delete(fingerprint);
        toast('Pembayaran tercatat.');
        await loadPage();
    } catch (error) {
        if (error.status !== 0 && error.status < 500 && error.payload?.code !== 'IDEMPOTENCY_IN_PROGRESS') {
            pendingPaymentRetries.delete(fingerprint);
        }
        fail(error);
    }
}

async function loadReports() {
    const canViewOperations = ['super_admin', 'admin'].includes(role);
    const canViewReceivables = ['super_admin', 'admin'].includes(role);
    if (!canViewOperations && !canViewReceivables) { requireRole([]); return; }
    $('#stats-grid').replaceChildren();
    const workspace = $('#workspace');
    workspace.replaceChildren();
    const wrap = el('div', 'workspace');
    wrap.append(pageHeading('Laporan', 'Periode, operasional aktual, maintenance, dan aging piutang.', null, null));
    const filters = el('div', 'toolbar');
    const dateFrom = el('input', 'filter-input'); dateFrom.type = 'date';
    const dateTo = el('input', 'filter-input'); dateTo.type = 'date';
    const today = new Date();
    const dateInput = value => `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`;
    dateFrom.value = dateInput(new Date(today.getFullYear(), today.getMonth(), 1));
    dateTo.value = dateInput(today);
    const results = el('div', 'report-results');
    const refresh = button('Terapkan periode', async () => {
        if (!dateFrom.value || !dateTo.value || dateFrom.value > dateTo.value) {
            toast('Periode laporan tidak valid.', 'error'); return;
        }
        refresh.disabled = true;
        results.replaceChildren();
        const params = new URLSearchParams({ date_from: dateFrom.value, date_to: dateTo.value });
        const exports = el('div', 'row-actions');
        if (canViewOperations) exports.append(button('Ekspor operasional CSV', () => queueReportExport('operations', dateFrom.value, dateTo.value)));
        if (canViewReceivables) exports.append(button('Ekspor piutang CSV', () => queueReportExport('receivables', dateFrom.value, dateTo.value)));
        results.append(exports);
        try {
            const [operations, receivables] = await Promise.all([
                canViewOperations ? api(`/reports/operations?${params}`) : Promise.resolve(null),
                canViewReceivables ? api(`/reports/receivables?${params}`) : Promise.resolve(null),
            ]);
            if (operations) {
                const metrics = operations.data.metrics;
                const panel = el('section', 'panel');
                panel.append(el('h2', '', 'Operasional'), el('p', 'panel-intro', `DO aktif ${metrics.active_delivery_orders} · Trip selesai ${metrics.completed_trips}/${metrics.trip_count} · Kontainer ${metrics.required_containers} · Biaya maintenance ${formatMoney(metrics.maintenance_actual_cost)}`));
                panel.append(makeTable(['Perjalanan', 'DO / Customer', 'Rute', 'Supir / Truk', 'Status', 'Mulai rencana'], operations.data.trips.map(trip => [
                    trip.trip_number, `${trip.delivery_order} / ${trip.customer}`, `${trip.origin} - ${trip.destination}`,
                    `${trip.driver} / ${trip.truck}`, statusBadge(trip.status), formatDate(trip.planned_start_at),
                ])));
                results.append(panel);
            }
            if (receivables) {
                const panel = el('section', 'panel');
                const aging = Object.entries(receivables.data.aging).map(([bucket, total]) => `${bucket.replaceAll('_', ' ')} ${formatMoney(total)}`).join(' · ');
                panel.append(el('h2', '', 'Aging piutang'), el('p', 'panel-intro', aging));
                panel.append(makeTable(['Invoice', 'Customer / DO', 'Jatuh tempo', 'Total', 'Dibayar', 'Outstanding', 'Aging'], receivables.data.invoices.map(invoice => [
                    invoice.invoice_number, `${invoice.customer} / ${invoice.delivery_order}`, invoice.due_date,
                    formatMoney(invoice.total), formatMoney(invoice.paid_amount), formatMoney(invoice.outstanding), invoice.aging_bucket.replaceAll('_', ' '),
                ])));
                results.append(panel);
            }
        } catch (error) {
            fail(error);
        } finally {
            refresh.disabled = false;
        }
    }, 'button-primary');
    filters.append(el('label', '', 'Dari'), dateFrom, el('label', '', 'Sampai'), dateTo, refresh);
    wrap.append(filters, results);
    workspace.append(wrap);
    await refresh.click();
}

async function queueReportExport(reportType, dateFrom, dateTo) {
    const payload = { report_type: reportType, date_from: dateFrom, date_to: dateTo };
    const fingerprint = JSON.stringify(payload);
    const key = pendingExportRequests.get(fingerprint) || uuid();
    pendingExportRequests.set(fingerprint, key);
    try {
        const result = await api('/exports', { method: 'POST', body: payload, key });
        pendingExportRequests.delete(fingerprint);
        const exportId = result.data.id;
        toast('Ekspor masuk antrean. Menunggu berkas privat...');
        for (let attempt = 0; attempt < 20; attempt++) {
            await new Promise(resolve => window.setTimeout(resolve, 1500));
            const state = await api(`/exports/${exportId}`);
            if (state.data.status === 'completed') {
                window.location.assign(state.data.download_url);
                return;
            }
            if (state.data.status === 'failed') throw new ApiError(500, { message: state.data.failure_message || 'Ekspor gagal.' });
        }
        toast('Ekspor masih diproses. Buka kembali laporan untuk memeriksa status.', 'error');
    } catch (error) {
        if (error.status !== 0 && error.status < 500 && error.payload?.code !== 'IDEMPOTENCY_IN_PROGRESS') pendingExportRequests.delete(fingerprint);
        fail(error);
    }
}

async function loadChat() {
    if (!requireRole(['super_admin', 'admin'])) return;
    $('#stats-grid').replaceChildren();
    const workspace = $('#workspace');
    setLoading(workspace, 'Memuat percakapan operasional...');
    const res = await api('/chat/conversations');
    chatState.conversations = res.data || [];
    if (!chatState.selectedId && chatState.conversations.length) {
        chatState.selectedId = chatState.conversations[0].id;
    }
    renderChatWorkspace();
    if (chatState.selectedId) {
        await selectChatConversation(chatState.selectedId);
    }
}

function renderChatWorkspace() {
    const workspace = $('#workspace');
    const wrap = el('div', 'workspace');
    wrap.append(pageHeading('Chat Supir Operasional', 'Komunikasi dua arah secara real-time dengan supir di lapangan.', 'Segarkan', () => loadChat()));
    const grid = el('div', 'chat-inbox-grid');

    const sidebar = el('section', 'panel chat-sidebar-panel');
    const sideHead = el('div', 'chat-sidebar-head');
    sideHead.append(el('h2', '', `Percakapan Supir (${chatState.conversations.length})`));
    const convList = el('div', 'chat-conv-list');
    convList.id = 'chat-conv-list';
    if (!chatState.conversations.length) {
        convList.append(empty('Percakapan dengan supir akan tampil di sini.', 'Belum ada chat'));
    } else {
        chatState.conversations.forEach(conv => {
            const btn = el('button', `chat-conv-item${Number(conv.id) === Number(chatState.selectedId) ? ' is-selected' : ''}`);
            btn.type = 'button';
            btn.addEventListener('click', () => selectChatConversation(conv.id));
            const av = el('span', 'chat-conv-avatar', String(conv.driver_name || 'S').slice(0, 1).toUpperCase());
            const copy = el('span', 'chat-conv-copy');
            const top = el('span', 'chat-conv-top');
            top.append(el('strong', '', conv.driver_name || 'Supir'));
            if (Number(conv.unread_count) > 0) top.append(el('span', 'chat-unread-pill', String(conv.unread_count)));
            copy.append(top, el('small', '', `${conv.delivery_order_number || 'Tanpa DO'} · ${conv.plate_number || '-'}`), el('small', '', conv.last_message || 'Belum ada pesan'));
            btn.append(av, copy);
            convList.append(btn);
        });
    }
    sidebar.append(sideHead, convList);

    const thread = el('section', 'panel chat-thread-panel');
    thread.id = 'chat-thread-panel';
    thread.append(empty('Pilih supir di sisi kiri untuk membuka riwayat percakapan.', 'Pilih percakapan'));
    grid.append(sidebar, thread);
    wrap.append(grid);
    workspace.replaceChildren(wrap);
}

async function selectChatConversation(conversationId) {
    chatState.selectedId = Number(conversationId);
    document.querySelectorAll('.chat-conv-item').forEach((node, idx) => {
        node.classList.toggle('is-selected', Number(chatState.conversations[idx]?.id) === chatState.selectedId);
    });
    const panel = $('#chat-thread-panel');
    if (!panel) return;
    setLoading(panel, 'Memuat pesan...');
    const res = await api(`/chat/conversations/${conversationId}/messages`);
    const conv = res.data.conversation;
    chatState.messages = res.data.messages || [];
    api(`/chat/conversations/${conversationId}/read`, { method: 'POST' }).catch(() => {});
    const targetConv = chatState.conversations.find(c => Number(c.id) === chatState.selectedId);
    if (targetConv) targetConv.unread_count = 0;

    panel.replaceChildren();
    const head = el('div', 'chat-thread-head');
    const info = el('div');
    info.append(el('strong', '', conv.driver_name), el('small', '', `${conv.delivery_order_number || 'Standby'} · ${conv.plate_number || '-'} · ${conv.driver_phone || '-'}`));
    head.append(info, statusBadge('active', 'Pemantauan Aktif'));

    const box = el('div', 'chat-messages-box');
    box.id = 'chat-messages-box';
    chatState.messages.forEach(msg => box.append(renderChatBubble(msg)));

    const form = el('form', 'chat-composer');
    const input = el('input');
    input.type = 'text';
    input.placeholder = 'Tulis balasan ke supir...';
    input.required = true;
    const sendBtn = el('button', 'button button-primary', 'Kirim');
    sendBtn.type = 'submit';
    form.append(input, sendBtn);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const body = input.value.trim();
        if (!body) return;
        sendBtn.disabled = true;
        try {
            const sent = await api(`/chat/conversations/${chatState.selectedId}/messages`, { method: 'POST', body: { body } });
            input.value = '';
            appendChatMessageIfNew(sent.data);
        } catch (error) { fail(error); }
        finally { sendBtn.disabled = false; input.focus(); }
    });

    panel.append(head, box, form);
    box.scrollTop = box.scrollHeight;
}

function renderChatBubble(msg) {
    const isAdmin = msg.sender_role === 'admin';
    const row = el('div', `chat-bubble-row ${isAdmin ? 'is-admin' : 'is-driver'}`);
    const bubble = el('div', 'chat-bubble');
    if (msg.attachment_url) {
        const img = el('img', 'chat-bubble-img');
        img.src = publicAssetUrl(msg.attachment_url);
        img.alt = 'Lampiran chat';
        img.addEventListener('click', () => openPhotoPreview(img.src, msg.sender_name || 'Lampiran'));
        bubble.append(img);
    }
    if (msg.body) bubble.append(el('div', '', msg.body));
    row.append(bubble, el('span', 'chat-bubble-meta', `${msg.sender_name || msg.sender_role} · ${formatDate(msg.created_at)}`));
    return row;
}

function appendChatMessageIfNew(msg) {
    if (!msg) return;
    if (chatState.messages.some(m => Number(m.id) === Number(msg.id))) return;
    chatState.messages.push(msg);
    const box = $('#chat-messages-box');
    if (box) {
        box.append(renderChatBubble(msg));
        box.scrollTop = box.scrollHeight;
    }
}

function receiveChatEvent(payload) {
    if (!payload) return;
    if (state.page === 'chat') {
        if (Number(payload.conversation_id) === Number(chatState.selectedId)) {
            appendChatMessageIfNew(payload);
        } else {
            loadChat();
        }
    } else if (payload.sender_role === 'driver') {
        toast(`Pesan baru dari ${payload.sender_name || 'Supir'}: ${(payload.body || '').slice(0, 60)}`, 'success');
    }
}

async function appendUnitIssuesSection(container) {
    try {
        const res = await api('/unit-issues');
        const issues = res.data || [];
        const panel = el('section', 'panel');
        panel.append(el('h2', '', `Laporan Kendala Unit dari Supir (${issues.length})`), el('p', 'panel-intro', 'Tiket laporan kendala lapangan real-time. Mekanik dapat mengaktifkan Auto-Lock unit langsung dari sini.'));
        if (!issues.length) {
            panel.append(empty('Belum ada laporan kendala unit dari supir.', 'Semua armada normal'));
        } else {
            const list = el('div', 'issue-card-list');
            issues.forEach(issue => {
                const card = el('div', `issue-card is-${issue.severity}`);
                const copy = el('div');
                copy.append(
                    el('strong', 'cell-strong', `${issue.unit_plate || 'Unit'} (${issue.unit_merk || '-'}) · ${issue.category}`),
                    el('small', 'cell-muted', `Pelapor: ${issue.driver_name} · Urgensi: ${String(issue.severity || '').toUpperCase()} · ${formatDate(issue.created_at)}`),
                    el('p', 'panel-intro', issue.description),
                );
                const actions = el('div', 'row-actions');
                actions.append(statusBadge(issue.status === 'resolved' ? 'completed' : issue.status === 'in_review' ? 'in_progress' : 'pending', issue.status === 'resolved' ? 'Selesai' : issue.status === 'in_review' ? 'Ditangani' : 'Terbuka'));
                if (['super_admin', 'mekanik'].includes(role) && issue.status !== 'resolved') {
                    actions.append(button('Kunci Unit (Auto-Lock)', async () => {
                        try {
                            await api(`/unit-issues/${issue.id}`, { method: 'PATCH', body: { status: 'in_review', trigger_auto_lock: true } });
                            toast('Unit dikunci (Auto-Lock Bengkel).');
                            loadPage();
                        } catch (error) { fail(error); }
                    }, 'button-danger'));
                    actions.append(button('Tandai Selesai', async () => {
                        try {
                            await api(`/unit-issues/${issue.id}`, { method: 'PATCH', body: { status: 'resolved' } });
                            toast('Laporan kendala ditandai selesai.');
                            loadPage();
                        } catch (error) { fail(error); }
                    }, 'button-primary'));
                }
                card.append(copy, actions);
                list.append(card);
            });
            panel.append(list);
        }
        container.append(panel);
    } catch {}
}

async function loadPage() {
    const [title, crumb] = pageTitles[state.page] || pageTitles.dashboard;
    if ($('#page-title')) $('#page-title').textContent = title;
    if ($('#breadcrumb')) $('#breadcrumb').textContent = crumb;
    if (state.page !== 'trips') destroyTrackingMap();
    if (state.page !== 'dashboard') destroyDashboardMiniMap();
    ensureTrackingChannel();
    try {
        if (['dashboard', 'workshop'].includes(state.page)) {
            await loadDashboard();
            if (state.page === 'workshop') await appendUnitIssuesSection($('#workspace'));
        }
        else if (state.page === 'delivery-orders') await loadOrders();
        else if (state.page === 'trips') await loadTrips();
        else if (state.page === 'chat') await loadChat();
        else if (['customers','units','drivers','containers'].includes(state.page)) await loadMaster(state.page);
        else if (['maintenances', 'maintenance-history'].includes(state.page)) {
            await loadMaintenances();
            if (state.page === 'maintenances') await appendUnitIssuesSection($('#workspace'));
        }
        else if (state.page === 'fleet-status') await loadFleetStatus();
        else if (state.page === 'invoices') await loadInvoices();
        else if (state.page === 'reports') await loadReports();
    } catch(error) { fail(error); }
}
function navigate(page) {
    if (!page) return;
    const targetUrl = appConfig.routes?.[page];
    if (targetUrl && page !== state.page) {
        window.location.assign(targetUrl);
        return;
    }
    state.page = page;
    state.pageNumber = 1;
    state.search = '';
    state.tripSearch = '';
    $('#sidebar')?.classList.remove('is-open');
    return loadPage();
}

document.addEventListener('change', event => {
    if(event.target.closest('#assign-form') && ['planned_start_at','planned_end_at','size'].includes(event.target.name)) refreshAvailability($('#assign-form'));
    if (event.target.matches('#do-file-input')) renderDoPreview(event.target.files?.[0] || null);
});
document.addEventListener('click', event => {
    if (event.target.closest('[data-open-delivery-order]')) {
        event.preventDefault();
        openOrderDialog();
        return;
    }
    if(event.target.closest('[data-close-dialog]')) event.target.closest('dialog')?.close();
});
document.addEventListener('submit', event => {
    const form=event.target;
    if(form.matches('#do-form')) saveOrder(event);
    else if(form.matches('#assign-form')) saveAssignment(event);
    else if(form.dataset.formType==='maintenance-save'){event.preventDefault();createMaintenance(form,form.closest('dialog'));}
    else if(form.dataset.formType==='invoice-edit'){event.preventDefault();saveInvoiceEdit(form,form.closest('dialog'));}
    else if(form.closest('dialog')?.dataset.type){event.preventDefault();createMaster(form.closest('dialog'),event);}
});
$('#global-search-form')?.addEventListener('submit', event => {
    const query = $('#global-search-input')?.value.trim() || '';
    if (state.page === 'trips') {
        event.preventDefault();
        state.tripSearch = query;
        loadTrips();
        return;
    }
    if (state.page === 'delivery-orders') {
        event.preventDefault();
        state.search = query;
        state.pageNumber = 1;
        loadPage();
        return;
    }
    // Otherwise let the form navigate natively to /admin/delivery-orders?search=...
});
window.addEventListener('pageshow', () => {
    if (typeof window.pjlApplyReverbStatusUI === 'function') {
        window.pjlApplyReverbStatusUI(window.pjlReverbState || 'disconnected');
    }
});
loadPage();
let pollInFlight = false;
window.setInterval(() => {
    if (document.visibilityState !== 'visible' || !['dashboard', 'workshop', 'trips'].includes(state.page) || pollInFlight) return;
    pollInFlight = true;
    const refresh = state.page === 'trips' ? loadTrips({ silent: true }) : loadPage();
    Promise.resolve(refresh).catch(() => {}).finally(() => { pollInFlight = false; });
}, 12000);
