import './bootstrap.js';
import Alpine from 'alpinejs';
import Collapse from '@alpinejs/collapse';
import { cortexCharts } from './cortex-charts.js';

window.cortexCharts = cortexCharts;

Alpine.plugin(Collapse);

// Pertahankan navigasi keyboard di dalam dialog yang sedang terbuka.
document.addEventListener('keydown', event => {
    if (event.key !== 'Tab') return;
    const dialog = [...document.querySelectorAll('[role="dialog"][aria-modal="true"]')]
        .find(el => el.getClientRects().length);
    if (!dialog) return;
    const targets = [...dialog.querySelectorAll('button, a[href], input, select, textarea, [tabindex="0"]')]
        .filter(el => !el.disabled && el.getClientRects().length);
    const first = targets[0], last = targets[targets.length - 1];
    if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
        event.preventDefault(); last?.focus();
    } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
        event.preventDefault(); first?.focus();
    }
});

// ── Global Toast ───────────────────────────────────────────────
window.toast = function (message, type = 'info', duration = 3500) {
    const icons = {
        success: '<svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>',
        error:   '<svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>',
        warning: '<svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>',
        info:    '<svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
    };

    const container = document.getElementById('toast-container');
    if (!container) return;

    const el = document.createElement('div');
    el.className = `toast toast-${type}`;
    el.innerHTML = `${icons[type] || icons.info}<span class="flex-1 toast-message"></span>
        <button onclick="this.parentElement.remove()" class="opacity-60 hover:opacity-100 ml-2">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>`;

    el.querySelector('.toast-message').textContent = String(message);
    container.appendChild(el);
    setTimeout(() => el.remove(), duration);
};

// ── Global CSRF Fetch ──────────────────────────────────────────
window.apiFetch = async function (url, options = {}) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const defaults = {
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept':       'application/json',
            'X-CSRF-TOKEN': token || '',
            'X-Requested-With': 'XMLHttpRequest',
        },
    };
    const merged = { ...defaults, ...options };
    if (options.headers) {
        merged.headers = { ...defaults.headers, ...options.headers };
    }

    let res;
    try {
        res = await fetch(url, merged);
    } catch (e) {
        // Gagal network — tampilkan pesan singkat tanpa instruksi teknis
        toast('Koneksi ke server gagal. Periksa jaringan dan coba lagi.', 'error', 4000);
        throw e;
    }

    if (res.status === 401) {
        window.location.href = '/login';
        throw new Error('Unauthenticated');
    }
    return res;
};

// ── Smart Navigation & Asset Prefetching ──────────────────────
document.addEventListener('DOMContentLoaded', () => {
    // 1. Prefetch links on hover to make page transitions feel instant
    const navLinks = document.querySelectorAll('aside a[href^="/"], header a[href^="/"]');
    navLinks.forEach(link => {
        link.addEventListener('mouseenter', () => {
            const url = link.getAttribute('href');
            if (url && url !== window.location.pathname) {
                const prefetchLink = document.createElement('link');
                prefetchLink.rel = 'prefetch';
                prefetchLink.href = url;
                document.head.appendChild(prefetchLink);
            }
        }, { once: true });
    });

    // 1.5 Quick Link Prefetch (using fetch to warm up server cache)
    navLinks.forEach(link => {
        link.addEventListener('mousedown', () => {
            const url = link.getAttribute('href');
            if (url && url !== window.location.pathname) {
                fetch(url, { priority: 'high' });
            }
        });
    });

    // 2. Global Loading Bar for feature switching
    window.addEventListener('beforeunload', () => {
        const bar = document.createElement('div');
        bar.style.position = 'fixed';
        bar.style.top = '0';
        bar.style.left = '0';
        bar.style.height = '3px';
        bar.style.width = '0%';
        bar.style.backgroundColor = 'var(--brand)';
        bar.style.zIndex = '9999';
        bar.style.transition = 'width 0.2s ease-out'; // Faster bar
        bar.id = 'global-loader';
        document.body.appendChild(bar);
        
        // Instant feedback
        requestAnimationFrame(() => {
            bar.style.width = '40%';
            setTimeout(() => bar.style.width = '90%', 150);
        });
    });
});

// 3. CSS Optimization: Force GPU acceleration for page transitions
document.addEventListener('DOMContentLoaded', () => {
    const main = document.getElementById('main-content');
    if (main) {
        main.style.willChange = 'transform, opacity';
    }
});

// Optimization: Pre-fetch assets for hover menu to make it feel faster
document.addEventListener('DOMContentLoaded', () => {
    const menuLinks = document.querySelectorAll('#sidebar a[href]');
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                // Future optimization: can add prefetch logic here if needed
            }
        });
    });
    menuLinks.forEach(link => observer.observe(link));
});

// ── Notification Polling Logic ─────────────────────────────────
let pollInterval = null;
window.startNotifPolling = function() {
    if (pollInterval) clearInterval(pollInterval);
    
    // Increased interval to 30s to reduce server load, but checks immediately on start
    const fetchNotif = async () => {
        try {
            const res = await window.apiFetch('/api/notifications/unread-count');
            const data = await res.json();
            // Update UI with data.count...
        } catch (e) {
            console.warn('Silent polling failure');
            // We don't toast here to avoid annoying 'Connection Failed' messages
            // during background tasks.
        }
    };
    
    fetchNotif();
    pollInterval = setInterval(fetchNotif, 30000); 
};

// ── Sidebar collapse state (persisted) + Mobile support ───────
window.sidebarCollapsed = function () {
    return {
        collapsed: localStorage.getItem('sidebar_collapsed') === '1',
        mobileOpen: false,
        mobileViewport: window.innerWidth < 768,

        init() {
            // Navigasi ponsel memakai overlay, tidak mendorong konten keluar layar.
            this.$watch('mobileOpen', open => {
                const main = document.getElementById('main-content');
                if (main) main.inert = open;
                document.body.style.overflow = open ? 'hidden' : '';
                this.$nextTick(() => {
                    if (open) {
                        document.querySelector('#sidebar .sidebar-close')?.focus();
                    } else {
                        document.getElementById('mobile-menu-toggle')?.focus();
                    }
                });
            });
            document.getElementById('sidebar')?.addEventListener('keydown', event => {
                if (!this.mobileOpen || event.key !== 'Tab') return;
                const targets = [...document.querySelectorAll('#sidebar a[href], #sidebar button')]
                    .filter(el => el.getClientRects().length && !el.disabled);
                const first = targets[0], last = targets[targets.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault(); last?.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault(); first?.focus();
                }
            });
            // Watch collapsed state for desktop
            this.$watch('collapsed', val => {
                localStorage.setItem('sidebar_collapsed', val ? '1' : '0');
                const sidebar = document.getElementById('sidebar');
                const content = document.getElementById('main-content');
                if (val) {
                    sidebar?.classList.add('collapsed');
                    content?.classList.add('collapsed');
                } else {
                    sidebar?.classList.remove('collapsed');
                    content?.classList.remove('collapsed');
                }
            });

            // Close mobile menu on window resize to desktop
            window.addEventListener('resize', () => {
                this.mobileViewport = window.innerWidth < 768;
                if (window.innerWidth >= 768) {
                    this.mobileOpen = false;
                }
            });

            // Close mobile menu on route change
            document.addEventListener('alpine:init', () => {
                this.mobileOpen = false;
            });

            // Apply stored state on page load
            if (this.collapsed) {
                document.getElementById('sidebar')?.classList.add('collapsed');
                document.getElementById('main-content')?.classList.add('collapsed');
            }
        },

        toggle() { this.collapsed = !this.collapsed; },
    };
};

// ── Notification Polling ───────────────────────────────────────
window.startNotifPolling = function (intervalSeconds = 10) {
    let timer = null;
    let active = true;

    const poll = async () => {
        if (!active) return;
        try {
            const res = await apiFetch('/api/notif/poll');
            if (!res.ok) return;

            const data = await res.json();

            if (data.chat) {
                const name  = data.chat.contact_name || data.chat.contact_number;
                toast(`💬 Pesan baru dari ${name}`, 'info', 5000);
                document.dispatchEvent(new CustomEvent('new-chat', { detail: data.chat }));
                playNotifSound();
            }
        } catch (e) {
            // Gagal poll — tidak perlu error ke user, coba lagi nanti
        }

        if (active) {
            timer = setTimeout(poll, intervalSeconds * 1000);
        }
    };

    // Mulai polling setelah 4 detik (lebih lambat agar tidak mengganggu rendering awal)
    timer = setTimeout(poll, 4000);

    // Bersihkan saat navigasi
    window.addEventListener('beforeunload', () => {
        active = false;
        if (timer) clearTimeout(timer);
    });

    return () => {
        active = false;
        if (timer) clearTimeout(timer);
    };
};

// ── Notification Sound ─────────────────────────────────────────
function playNotifSound() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const o   = ctx.createOscillator();
        const g   = ctx.createGain();
        o.connect(g);
        g.connect(ctx.destination);
        o.frequency.setValueAtTime(880, ctx.currentTime);
        o.frequency.setValueAtTime(660, ctx.currentTime + 0.1);
        g.gain.setValueAtTime(0.12, ctx.currentTime);
        g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
        o.start(ctx.currentTime);
        o.stop(ctx.currentTime + 0.4);
    } catch (e) { /* browser restrictions */ }
}

// ── Mobile Sidebar ─────────────────────────────────────────────
window.toggleMobileSidebar = function () {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('mobile-overlay');
    sidebar?.classList.toggle('mobile-open');
    overlay?.classList.toggle('show');
};

// ── Format tanggal lokal ───────────────────────────────────────
window.fmtDate = function (iso) {
    if (!iso) return '-';
    return new Date(iso).toLocaleString('id-ID', {
        day: '2-digit', month: 'short', year: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
};

// ── Format angka ──────────────────────────────────────────────
const _fmtNum = new Intl.NumberFormat('id-ID');
window.fmtNum = n => _fmtNum.format(n || 0);

// Tunggu modul grafik siap (setelah Vite bundle)
window.whenChartReady = function () {
    return Promise.resolve(window.cortexCharts);
};

// ── Page enter animation ───────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('page-content')?.classList.add('page-enter');
});

const themeStore = {
    dark: localStorage.getItem('simpan-theme') === 'dark',
    toggle() {
        this.dark = !this.dark;
        localStorage.setItem('simpan-theme', this.dark ? 'dark' : 'light');
        document.documentElement.classList.toggle('dark', this.dark);
    },
};
Alpine.store('theme', themeStore);
document.documentElement.classList.toggle('dark', themeStore.dark);
window.Alpine = Alpine;
Alpine.start();
