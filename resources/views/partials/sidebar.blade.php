{{-- Navigasi layanan; pembatasan peran tetap mengikuti otorisasi aplikasi. --}}
@php
    $role    = auth()->user()->role;
    $wilayah = auth()->user()->wilayah;
    $nama    = auth()->user()->nama;
    $current = request()->route()?->getName() ?? '';
    $activeRoute = $current === 'faq' ? 'analisis' : $current;

    $allMenus = [
        [
            'group' => 'Pelayanan',
            'items' => [
                ['route' => 'dashboard', 'label' => 'Dashboard',       'icon' => 'grid',  'roles' => null],
                ['route' => 'chat',      'label' => 'Inbox WhatsApp', 'icon' => 'chat',  'roles' => null],
                ['route' => 'knowledge', 'label' => 'Basis Pengetahuan / FAQ', 'icon' => 'search', 'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'laporan', 'label' => 'Laporan', 'icon' => 'chart-pie', 'roles' => null],
                ['route' => 'tts',       'label' => 'Balas Suara (TTS)', 'icon' => 'microphone', 'roles' => ['admin_provinsi','admin_kabkota','petugas']],
                ['route' => 'whatsapp',  'label' => 'WhatsApp',         'icon' => 'wa',    'roles' => null],
            ],
        ],
        [
            'group' => 'Pemantauan',
            'items' => [
                ['route' => 'analisis',     'label' => 'Analisis Lanjutan', 'icon' => 'eye',       'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'monitoring',      'label' => 'Pemantauan',        'icon' => 'chart-pie', 'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'monitoring.pengawasan', 'label' => 'Pengawasan', 'icon' => 'eye', 'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'data-explorer',   'label' => 'Penelusuran Data',    'icon' => 'search',    'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'bot-chat',      'label' => 'Asisten AI',      'icon' => 'bot',       'roles' => null],
            ],
        ],
        [
            'group' => 'Administrasi',
            'items' => [
                ['route' => 'ai-settings',       'label' => 'Pengaturan AI',  'icon' => 'bot',     'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'settings.templates', 'label' => 'Template',       'icon' => 'chat',    'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'users',       'label' => 'Manajemen Pengguna', 'icon' => 'users',   'roles' => ['admin_provinsi','admin_kabkota']],
            ],
        ],
    ];
@endphp

<div class="flex flex-col h-full">

    {{-- ── Brand ───────────────────────────────────────── --}}
    <div class="sidebar-header">
        <div class="sidebar-logo">
            <img src="/logo.png" alt="BPS">
        </div>
        <div class="sidebar-brand-text">
            <strong>SIMPAN WA</strong>
            <span>Pelayanan Statistik Terpadu</span>
        </div>
        <button type="button" @click="mobileOpen = false" class="sidebar-close md:hidden" aria-label="Tutup navigasi">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
        </button>
    </div>
    <div class="sidebar-institution">BPS Provinsi<br>Kepulauan Bangka Belitung</div>

    {{-- ── Navigation ──────────────────────────────────── --}}
    <nav class="sidebar-nav" aria-label="Navigasi utama">
        @php
            $userData = auth()->user();
            $role = $userData->role;
            $nama = $userData->nama;
            $region_code = $userData->region_code;
        @endphp
        @foreach ($allMenus as $group)
            @php
                $visibleItems = array_filter($group['items'], function ($item) use ($role) {
                    return $item['roles'] === null || in_array($role, $item['roles'], true);
                });
            @endphp

            @if (count($visibleItems) > 0)
                <div class="nav-group-label">{{ $group['group'] }}</div>
                @foreach ($visibleItems as $item)
                    <a href="{{ route($item['route']) }}"
                       class="nav-item {{ $activeRoute === $item['route'] || str_starts_with($activeRoute, $item['route'] . '.') ? 'active' : '' }}"
                       @if($activeRoute === $item['route'] || str_starts_with($activeRoute, $item['route'] . '.')) aria-current="page" @endif
                       title="{{ $item['label'] }}">
                        <span class="nav-icon">
                            @include('partials.icons.' . $item['icon'])
                        </span>
                        <span class="nav-label">{{ $item['label'] }}</span>
                    </a>
                @endforeach
            @endif
        @endforeach
    </nav>

    {{-- ── Status Indicators ───────────────────────────── --}}
    <div class="px-3 pb-3 sidebar-connections" x-data="sidebarStatus()" x-init="poll()" aria-label="Status layanan">
        <div class="sidebar-status-row">
            <span class="sidebar-status-dot" :style="aiOn === null ? 'background:#94a3b8' : (aiOn ? 'background:#15803d' : 'background:#b45309')"></span>
            <span class="sidebar-status-label" x-text="aiLabel" title="Status dari pemeriksaan provider, bukan jaminan setiap permintaan berhasil."></span>
        </div>
        <div class="sidebar-status-row">
            <span class="sidebar-status-dot" :style="waOn === null ? 'background:#94a3b8' : (waOn ? 'background:#15803d' : 'background:#b45309')"></span>
            <span class="sidebar-status-label" x-text="waOn === null ? 'WhatsApp: belum diperiksa' : (waOn ? 'WhatsApp: terhubung' : 'WhatsApp: terputus')"></span>
        </div>
    </div>

    {{-- ── User Profile ─────────────────────────────────── --}}
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="sidebar-user-avatar">
                {{ strtoupper(substr($nama, 0, 1)) }}
            </div>
            <div class="sidebar-user-info">
                <strong title="{{ $nama }}">{{ $nama }}</strong>
                <span>{{ str_replace('_', ' ', $role) }}</span>
                @if($region_code)
                <span class="region-chip">
                    <svg style="width:8px;height:8px;flex-shrink:0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                    {{ $region_code }}
                </span>
                @endif
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="sidebar-logout" title="Keluar">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                    </svg>
                </button>
            </form>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
function sidebarStatus() {
    return {
        aiOn: null, waOn: null, aiLabel: 'AI: memeriksa…',
        async poll() {
            try {
                const ai = await apiFetch('/api/ai/status');
                if (!ai.ok) throw new Error('Status AI tidak tersedia');
                const aiData = await ai.json();
                if (!aiData.success) throw new Error('Status AI tidak tersedia');
                const providers = Object.values(aiData.data || {});
                this.aiOn = providers.some(p => p.available);
                this.aiLabel = this.aiOn ? 'AI: tersedia' : (providers.length ? 'AI: belum siap' : 'AI: belum dikonfigurasi');
            } catch (e) {
                this.aiOn = null;
                this.aiLabel = 'AI: status tidak tersedia';
            }
            if (window.isWaLivePage?.()) {
                try {
                    const wa = await apiFetch('/api/whatsapp/status');
                    if (!wa.ok) throw new Error('Status WhatsApp tidak tersedia');
                    this.waOn = (await wa.json()).connected;
                } catch (e) { this.waOn = null; }
            }
            setTimeout(() => this.poll(), 30000);
        }
    };
}
</script>
@endpush
@endonce
