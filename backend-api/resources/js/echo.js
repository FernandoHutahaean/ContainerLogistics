import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;
const config = window.pjlConfig || {};
const realtime = config.reverb || {};
const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

const isHttps = window.location.protocol === 'https:';
const realtimeKey = realtime.key || import.meta.env.VITE_REVERB_APP_KEY || '';
const realtimeHost = window.location.hostname || realtime.host || import.meta.env.VITE_REVERB_HOST || '';
const configuredPort = Number(realtime.port || import.meta.env.VITE_REVERB_PORT || (isHttps ? 443 : 8081));
const realtimePort = isHttps && configuredPort === 8081 ? 443 : configuredPort;

window.pjlReverbState = 'disconnected';

export function applyReverbStatusUI(rawState) {
    const normalized = rawState === 'connected'
        ? 'connected'
        : (rawState === 'connecting' || rawState === 'initialized' ? 'connecting' : 'disconnected');
    window.pjlReverbState = normalized;

    const topChip = document.getElementById('sync-chip');
    const topLabel = document.getElementById('sync-status');
    const sideStatus = document.getElementById('reverb-sidebar-card');
    const sideTitle = document.getElementById('reverb-sidebar-title');
    const dashPill = document.getElementById('dashboard-reverb-pill');

    const copy = {
        connected: {
            chip: 'Pemantauan Aktif',
            sidebar: 'Sistem Terhubung',
            cls: 'is-connected',
        },
        connecting: {
            chip: 'Menghubungkan...',
            sidebar: 'Menghubungkan...',
            cls: 'is-connecting',
        },
        disconnected: {
            chip: 'Koneksi Terputus',
            sidebar: 'Koneksi Terputus',
            cls: 'is-disconnected',
        },
    }[normalized];

    [topChip, sideStatus, dashPill].forEach(node => {
        if (!node) return;
        node.classList.remove('is-connected', 'is-connecting', 'is-disconnected');
        node.classList.add(copy.cls);
    });

    if (topLabel) topLabel.textContent = copy.chip;
    if (sideTitle) sideTitle.textContent = copy.sidebar;
    if (dashPill) dashPill.textContent = copy.chip;

    window.dispatchEvent(new CustomEvent('pjl:reverb-state', { detail: { state: normalized } }));
}

window.pjlApplyReverbStatusUI = applyReverbStatusUI;

if (realtimeKey && realtimeHost && !window.Echo) {
    try {
        applyReverbStatusUI('connecting');
        window.Echo = new Echo({
            broadcaster: 'reverb',
            key: realtimeKey,
            wsHost: realtimeHost,
            wsPort: realtimePort,
            wssPort: realtimePort,
            forceTLS: isHttps,
            enabledTransports: ['ws', 'wss'],
            authEndpoint: `${(config.baseUrl || '').replace(/\/+$/, '')}/broadcasting/auth`,
            auth: { headers: { 'X-CSRF-TOKEN': csrf } },
        });

        const connection = window.Echo.connector?.pusher?.connection;
        if (connection) {
            connection.bind('state_change', ({ current }) => applyReverbStatusUI(current));
            connection.bind('connected', () => applyReverbStatusUI('connected'));
            connection.bind('disconnected', () => applyReverbStatusUI('disconnected'));
            connection.bind('unavailable', () => applyReverbStatusUI('disconnected'));
            connection.bind('failed', () => applyReverbStatusUI('disconnected'));
            connection.bind('error', () => applyReverbStatusUI('disconnected'));
        }
    } catch {
        applyReverbStatusUI('disconnected');
    }
} else {
    applyReverbStatusUI('disconnected');
}
