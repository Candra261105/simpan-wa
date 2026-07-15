@extends('layouts.app')
@section('title', 'System Health')

@section('content')
<div x-data="healthMonitoring()" x-init="init()">

    <div class="flex items-center justify-between mb-5">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">🏥 System Health Monitor</h1>
            <p class="text-sm text-slate-500">Pantau kesehatan sistem secara real-time</p>
        </div>
        <button @click="refresh()" class="btn btn-outline btn-sm" :disabled="loading">
            <svg class="w-4 h-4" :class="{ 'animate-spin': loading }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
            </svg>
            <span x-text="loading ? 'Checking...' : 'Refresh'"></span>
        </button>
    </div>

    <!-- Overall Status Badge -->
    <div class="card p-6 mb-5 text-center" :class="{
        'bg-green-50 border-green-200': overallStatus === 'healthy',
        'bg-yellow-50 border-yellow-200': overallStatus === 'degraded',
        'bg-red-50 border-red-200': overallStatus === 'unhealthy'
    }">
        <div class="text-5xl mb-3" x-text="statusEmoji"></div>
        <div class="text-2xl font-bold mb-2" :class="{
            'text-green-600': overallStatus === 'healthy',
            'text-yellow-600': overallStatus === 'degraded',
            'text-red-600': overallStatus === 'unhealthy'
        }" x-text="statusLabel"></div>
        <div class="text-sm text-slate-600">
            Last checked: <span x-text="lastChecked"></span>
        </div>
        <div class="text-xs text-slate-500 mt-1">
            Response time: <span x-text="responseTime"></span> ms
        </div>
    </div>

    <!-- Health Checks Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-5">
        
        <!-- Database Check -->
        <div class="card p-5">
            <div class="flex items-start justify-between mb-3">
                <div class="flex items-center gap-2">
                    <span class="text-2xl">💾</span>
                    <h3 class="font-bold text-slate-700">Database</h3>
                </div>
                <span class="badge" :class="getBadgeClass(checks.database?.status)" x-text="checks.database?.status || 'checking'"></span>
            </div>
            <div class="text-sm space-y-1">
                <div class="flex justify-between">
                    <span class="text-slate-500">Connection:</span>
                    <span class="font-semibold" x-text="checks.database?.message || '-'"></span>
                </div>
                <div class="flex justify-between" x-show="checks.database?.version">
                    <span class="text-slate-500">Version:</span>
                    <span class="text-xs font-mono" x-text="checks.database?.version"></span>
                </div>
                <div class="flex justify-between" x-show="checks.database?.response_time">
                    <span class="text-slate-500">Response:</span>
                    <span class="text-xs" x-text="checks.database?.response_time + ' ms'"></span>
                </div>
            </div>
        </div>

        <!-- Cache Check -->
        <div class="card p-5">
            <div class="flex items-start justify-between mb-3">
                <div class="flex items-center gap-2">
                    <span class="text-2xl">⚡</span>
                    <h3 class="font-bold text-slate-700">Cache</h3>
                </div>
                <span class="badge" :class="getBadgeClass(checks.cache?.status)" x-text="checks.cache?.status || 'checking'"></span>
            </div>
            <div class="text-sm space-y-1">
                <div class="flex justify-between">
                    <span class="text-slate-500">Status:</span>
                    <span class="font-semibold" x-text="checks.cache?.message || '-'"></span>
                </div>
                <div class="flex justify-between" x-show="checks.cache?.driver">
                    <span class="text-slate-500">Driver:</span>
                    <span class="text-xs font-mono" x-text="checks.cache?.driver"></span>
                </div>
            </div>
        </div>

        <!-- WhatsApp Sidecar Check -->
        <div class="card p-5">
            <div class="flex items-start justify-between mb-3">
                <div class="flex items-center gap-2">
                    <span class="text-2xl">📱</span>
                    <h3 class="font-bold text-slate-700">WhatsApp</h3>
                </div>
                <span class="badge" :class="getBadgeClass(checks.whatsapp_sidecar?.status)" x-text="checks.whatsapp_sidecar?.status || 'checking'"></span>
            </div>
            <div class="text-sm space-y-1">
                <div class="flex justify-between">
                    <span class="text-slate-500">Sidecar:</span>
                    <span class="font-semibold" x-text="checks.whatsapp_sidecar?.message || '-'"></span>
                </div>
                <div class="flex justify-between" x-show="checks.whatsapp_sidecar?.url">
                    <span class="text-slate-500">URL:</span>
                    <span class="text-xs font-mono truncate" x-text="checks.whatsapp_sidecar?.url"></span>
                </div>
            </div>
        </div>

        <!-- Storage Check -->
        <div class="card p-5">
            <div class="flex items-start justify-between mb-3">
                <div class="flex items-center gap-2">
                    <span class="text-2xl">💿</span>
                    <h3 class="font-bold text-slate-700">Storage</h3>
                </div>
                <span class="badge" :class="getBadgeClass(checks.storage?.status)" x-text="checks.storage?.status || 'checking'"></span>
            </div>
            <div class="text-sm space-y-1">
                <div class="flex justify-between">
                    <span class="text-slate-500">Usage:</span>
                    <span class="font-semibold" x-text="checks.storage?.used_percent + '%' || '-'"></span>
                </div>
                <div class="flex justify-between" x-show="checks.storage?.free_space">
                    <span class="text-slate-500">Free:</span>
                    <span class="text-xs" x-text="checks.storage?.free_space"></span>
                </div>
                <div class="w-full bg-slate-200 rounded-full h-2 mt-2" x-show="checks.storage?.used_percent">
                    <div class="h-2 rounded-full transition-all" 
                         :class="{
                             'bg-green-500': checks.storage?.used_percent < 70,
                             'bg-yellow-500': checks.storage?.used_percent >= 70 && checks.storage?.used_percent < 90,
                             'bg-red-500': checks.storage?.used_percent >= 90
                         }"
                         :style="'width: ' + checks.storage?.used_percent + '%'"></div>
                </div>
            </div>
        </div>

        <!-- Queue Check -->
        <div class="card p-5">
            <div class="flex items-start justify-between mb-3">
                <div class="flex items-center gap-2">
                    <span class="text-2xl">📋</span>
                    <h3 class="font-bold text-slate-700">Queue</h3>
                </div>
                <span class="badge" :class="getBadgeClass(checks.queue?.status)" x-text="checks.queue?.status || 'checking'"></span>
            </div>
            <div class="text-sm space-y-1">
                <div class="flex justify-between">
                    <span class="text-slate-500">Driver:</span>
                    <span class="font-mono text-xs" x-text="checks.queue?.driver || '-'"></span>
                </div>
                <div class="text-xs text-slate-500 mt-2" x-text="checks.queue?.message"></div>
            </div>
        </div>

        <!-- System Info -->
        <div class="card p-5">
            <div class="flex items-start justify-between mb-3">
                <div class="flex items-center gap-2">
                    <span class="text-2xl">🖥️</span>
                    <h3 class="font-bold text-slate-700">System</h3>
                </div>
                <span class="badge badge-info">info</span>
            </div>
            <div class="text-sm space-y-1">
                <div class="flex justify-between">
                    <span class="text-slate-500">PHP:</span>
                    <span class="font-mono text-xs" x-text="system?.php_version || '-'"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Laravel:</span>
                    <span class="font-mono text-xs" x-text="system?.laravel_version || '-'"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Environment:</span>
                    <span class="font-mono text-xs uppercase" x-text="system?.environment || '-'"></span>
                </div>
            </div>
        </div>

    </div>

    <!-- Database Statistics -->
    <div class="card p-5" x-show="dbStats">
        <h3 class="font-bold text-slate-700 mb-4">📊 Database Statistics</h3>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
            <div class="text-center p-3 bg-slate-50 rounded-lg">
                <div class="text-2xl font-bold text-blue-600" x-text="fmtNum(dbStats?.total_chats)">0</div>
                <div class="text-xs text-slate-500 mt-1">Total Chats</div>
            </div>
            <div class="text-center p-3 bg-slate-50 rounded-lg">
                <div class="text-2xl font-bold text-green-600" x-text="fmtNum(dbStats?.total_users)">0</div>
                <div class="text-xs text-slate-500 mt-1">Active Users</div>
            </div>
            <div class="text-center p-3 bg-slate-50 rounded-lg">
                <div class="text-2xl font-bold text-purple-600" x-text="fmtNum(dbStats?.active_sessions)">0</div>
                <div class="text-xs text-slate-500 mt-1">WA Sessions</div>
            </div>
            <div class="text-center p-3 bg-slate-50 rounded-lg">
                <div class="text-2xl font-bold text-amber-600" x-text="fmtNum(dbStats?.today_messages)">0</div>
                <div class="text-xs text-slate-500 mt-1">Today Messages</div>
            </div>
            <div class="text-center p-3 bg-slate-50 rounded-lg">
                <div class="text-2xl font-bold text-red-600" x-text="fmtNum(dbStats?.unread_messages)">0</div>
                <div class="text-xs text-slate-500 mt-1">Unread</div>
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
function healthMonitoring() {
    return {
        loading: false,
        overallStatus: 'checking',
        responseTime: 0,
        lastChecked: '—',
        checks: {},
        system: {},
        dbStats: null,

        get statusEmoji() {
            return {
                'healthy': '✅',
                'degraded': '⚠️',
                'unhealthy': '❌',
                'checking': '⏳'
            }[this.overallStatus] || '❓';
        },

        get statusLabel() {
            return {
                'healthy': 'All Systems Operational',
                'degraded': 'Degraded Performance',
                'unhealthy': 'System Issues Detected',
                'checking': 'Checking...'
            }[this.overallStatus] || 'Unknown';
        },

        async init() {
            await this.refresh();
            // Auto refresh setiap 30 detik
            setInterval(() => this.refresh(), 30000);
        },

        async refresh() {
            this.loading = true;
            try {
                // Health check
                const healthRes = await apiFetch('/api/health');
                const health = await healthRes.json();
                
                this.overallStatus = health.status;
                this.responseTime = health.response_time_ms;
                this.checks = health.checks || {};
                this.system = health.system || {};
                this.lastChecked = new Date().toLocaleTimeString('id-ID');

                // Database stats
                const statsRes = await apiFetch('/api/health/stats');
                const stats = await statsRes.json();
                this.dbStats = stats.database || null;

            } catch (e) {
                console.error('Health check failed:', e);
                this.overallStatus = 'unhealthy';
                toast('Gagal memeriksa status sistem', 'error');
            } finally {
                this.loading = false;
            }
        },

        getBadgeClass(status) {
            return {
                'ok': 'badge-success',
                'warning': 'badge-warning',
                'error': 'badge-error',
                'info': 'badge-info'
            }[status] || 'badge-neutral';
        },

        fmtNum: n => window.fmtNum(n)
    };
}
</script>
@endpush
