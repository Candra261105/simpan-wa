{{-- Sidebar partial — TailAdmin style --}}
@php
    $role    = auth()->user()->role;
    $wilayah = auth()->user()->wilayah;
    $nama    = auth()->user()->nama;
    $current = request()->route()?->getName() ?? '';
    $activeRoute = $current === 'faq' ? 'analisis' : $current;

    $allMenus = [
        [
            'group' => 'MENU UTAMA',
            'items' => [
                ['route' => 'dashboard', 'label' => 'Dashboard',       'icon' => 'grid',  'roles' => null],
                ['route' => 'chat',      'label' => 'Inbox WhatsApp', 'icon' => 'chat',  'roles' => null],
                ['route' => 'knowledge', 'label' => 'Knowledge Base / FAQ', 'icon' => 'search', 'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'laporan', 'label' => 'Laporan', 'icon' => 'chart-pie', 'roles' => null],
                ['route' => 'tts',       'label' => 'Balas Suara (TTS)', 'icon' => 'microphone', 'roles' => ['admin_provinsi','admin_kabkota','petugas']],
                ['route' => 'whatsapp',  'label' => 'WhatsApp',         'icon' => 'wa',    'roles' => null],
            ],
        ],
        [
            'group' => 'ANALITIK',
            'items' => [
                ['route' => 'analisis',     'label' => 'Analisis Lanjutan', 'icon' => 'eye',       'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'monitoring',      'label' => 'Monitoring',        'icon' => 'chart-pie', 'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'monitoring.pengawasan', 'label' => 'Pengawasan', 'icon' => 'eye', 'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'data-explorer',   'label' => 'Data Explorer',    'icon' => 'search',    'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'bot-chat',      'label' => 'Bot Chat AI',      'icon' => 'bot',       'roles' => null],
            ],
        ],
        [
            'group' => 'PENGATURAN',
            'items' => [
                ['route' => 'ai-settings',       'label' => 'Pengaturan AI',  'icon' => 'bot',     'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'settings.templates', 'label' => 'Template',       'icon' => 'chat',    'roles' => ['admin_provinsi','koordinator_provinsi','admin_kabkota','koordinator_kabkota']],
                ['route' => 'users',       'label' => 'Manajemen User', 'icon' => 'users',   'roles' => ['admin_provinsi','admin_kabkota']],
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
            <span>BPS Bangka Belitung</span>
        </div>
    </div>

    {{-- ── Navigation ──────────────────────────────────── --}}
    <nav class="sidebar-nav">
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
    <div class="px-3 pb-3" x-data="sidebarStatus()" x-init="poll()">
        <div class="sidebar-status-row">
            <span class="sidebar-status-dot" :style="aiOn ? 'background:#219653;box-shadow:0 0 8px #21965366' : 'background:#d34053;box-shadow:0 0 8px #d3405366'"></span>
            <span class="sidebar-status-label" x-text="aiOn ? 'AI ONLINE' : 'AI OFFLINE'"></span>
        </div>
        <div class="sidebar-status-row">
            <span class="sidebar-status-dot" :style="waOn ? 'background:#219653;box-shadow:0 0 8px #21965366' : 'background:#f5a623;box-shadow:0 0 8px #f5a62366'"></span>
            <span class="sidebar-status-label" x-text="waOn ? 'WA TERHUBUNG' : 'WA TERPUTUS'"></span>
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
                <span style="
                    display: inline-flex;
                    align-items: center;
                    gap: 3px;
                    margin-top: 3px;
                    background: rgba(60,80,224,0.12);
                    color: var(--brand, #3c50e0);
                    border: 1px solid rgba(60,80,224,0.2);
                    border-radius: 5px;
                    padding: 1px 6px;
                    font-size: 10px;
                    font-weight: 700;
                    letter-spacing: 0.04em;
                    font-family: monospace;
                ">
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
        aiOn: false, waOn: false,
        async poll() {
            try {
                const ai = await apiFetch('/api/ai/status');
                const aiData = await ai.json();
                this.aiOn = aiData.success && Object.values(aiData.data || {}).some(p => p.available);

                if (window.isWaLivePage?.()) {
                    const wa = await apiFetch('/api/whatsapp/status');
                    this.waOn = (await wa.json()).connected;
                }
            } catch (e) {}
            setTimeout(() => this.poll(), 30000);
        }
    };
}
</script>
@endpush
@endonce
