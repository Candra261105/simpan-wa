@extends('layouts.app')
@section('title', 'Monitoring')

@section('content')
<div x-data="monitoringPage()" x-init="init()">

    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 sm:gap-0 mb-4 sm:mb-5">
        <p class="text-[11px] sm:text-sm text-slate-500">Pantau operasional PST — dari volume chat hingga status login</p>
        <button @click="load()" class="btn btn-outline btn-sm text-xs">
            <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" :class="{ 'animate-spin': loading }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
            </svg>
            Refresh
        </button>
    </div>

    <div class="card p-3 sm:p-4 mb-4 sm:mb-5">
        <div class="flex flex-wrap gap-2 sm:gap-3 items-end justify-between">
            <div class="flex flex-wrap items-end gap-2 sm:gap-3 flex-1 min-w-0">
                <div class="flex-1 min-w-0">
                    @include('partials.year-month-filter', ['onChange' => 'load()', 'showReload' => true])
                </div>

                @if(auth()->user()->isProvinsi())
                <div class="min-w-[140px] sm:min-w-[180px]">
                    <label class="block text-[9px] sm:text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5 sm:mb-1">Wilayah</label>
                    <select x-model="wilayah" @change="load()" class="select select-sm w-full bg-white border-slate-200 text-xs">
                        <option value="">🌍 Semua Wilayah</option>
                        @foreach(\App\Support\WilayahCatalog::all() as $w)
                            <option value="{{ $w }}">{{ $w }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
            </div>

            <button type="button" @click="showExport = !showExport" class="btn btn-primary btn-sm text-xs shrink-0">
                Export PDF
            </button>
        </div>

        <div x-show="showExport" x-collapse class="mt-4 pt-4 border-t border-slate-200 bg-white p-4 rounded-lg shadow-md" style="background-color: #ffffff !important;">
            <p class="text-sm font-semibold text-slate-700 mb-2">Bagian yang disertakan di PDF</p>
            <div class="flex flex-wrap gap-3 mb-4">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="summary" x-model="exportSections"> Ringkasan</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="top_messages" x-model="exportSections"> Riwayat Pesan</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="units" x-model="exportSections"> Detail per User</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="top_contacts" x-model="exportSections"> Kontak Aktif</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="recent_logins" x-model="exportSections"> Riwayat Login</label>
                <label class="flex items-center gap-2 text-sm" x-show="busiestWilayah.length">
                    <input type="checkbox" value="busiest_wilayah" x-model="exportSections"> Wilayah Tersibuk
                </label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="response_time" x-model="exportSections"> Waktu Respon</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="sla_distribution" x-model="exportSections"> Distribusi SLA</label>
            </div>
            <a :href="pdfUrl" target="_blank" class="btn btn-primary btn-sm inline-flex"
               @click="if(!exportSections.length){ $event.preventDefault(); toast('Pilih minimal 1 bagian','warning'); }">
                Unduh PDF
            </a>
        </div>
    </div>

    <div x-show="loading" class="flex justify-center py-16"><div class="spinner"></div></div>

    <template x-if="!loading && overview">
        <div>
            {{-- Ringkasan besar --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-4 mb-4 sm:mb-5">
                <div class="stat-card text-center py-3 sm:py-4">
                    <div class="text-xl sm:text-2xl font-bold font-display" style="color: var(--brand)" x-text="fmtNum(overview.chats_period)">0</div>
                    <div class="text-[10px] sm:text-xs text-slate-500 mt-0.5 sm:mt-1">Pesan Masuk (periode)</div>
                </div>
                <div class="stat-card text-center py-3 sm:py-4">
                    <div class="text-xl sm:text-2xl font-bold text-green-600 font-display" x-text="fmtNum(overview.unique_contacts)">0</div>
                    <div class="text-[10px] sm:text-xs text-slate-500 mt-0.5 sm:mt-1">Kontak Unik</div>
                </div>
                <div class="stat-card text-center py-3 sm:py-4">
                    <div class="text-xl sm:text-2xl font-bold text-amber-500 font-display" x-text="fmtNum(overview.chats_today)">0</div>
                    <div class="text-[10px] sm:text-xs text-slate-500 mt-0.5 sm:mt-1">Pesan Hari Ini</div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4 mb-4 sm:mb-5">
                <div class="card p-2 sm:p-3 text-center">
                    <div class="text-base sm:text-lg font-bold text-slate-800" x-text="overview.active_users">0</div>
                    <div class="text-[9px] sm:text-[10px] text-slate-500 uppercase tracking-wide">User Aktif</div>
                </div>
                <div class="card p-2 sm:p-3 text-center">
                    <div class="text-base sm:text-lg font-bold text-green-600" x-text="overview.wa_connected">0</div>
                    <div class="text-[9px] sm:text-[10px] text-slate-500 uppercase tracking-wide">WA Terhubung</div>
                </div>
                <div class="card p-2 sm:p-3 text-center">
                    <div class="text-base sm:text-lg font-bold text-red-500" x-text="overview.wa_disconnected">0</div>
                    <div class="text-[9px] sm:text-[10px] text-slate-500 uppercase tracking-wide">WA Terputus</div>
                </div>
                <div class="card p-2 sm:p-3 text-center">
                    <div class="text-base sm:text-lg font-bold text-orange-500" x-text="overview.pending_reply">0</div>
                    <div class="text-[9px] sm:text-[10px] text-slate-500 uppercase tracking-wide">Belum Dibalas</div>
                </div>
            </div>

            <div class="card p-5 mb-5" x-show="recommendations.length">
                <h3 class="font-bold text-slate-800 font-display mb-3">Rekomendasi Tindakan</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <template x-for="item in recommendations" :key="item.title">
                        <div class="p-3 rounded-xl border" :class="{
                            'bg-red-50 border-red-200 text-red-700': item.level === 'danger',
                            'bg-amber-50 border-amber-200 text-amber-700': item.level === 'warning',
                            'bg-green-50 border-green-200 text-green-700': item.level === 'success',
                            'bg-blue-50 border-blue-200 text-blue-700': item.level === 'info'
                        }">
                            <div class="font-bold text-sm" x-text="item.title"></div>
                            <div class="text-xs mt-1" x-text="item.detail"></div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="space-y-4 sm:space-y-5 mb-5">
                {{-- Top Questions/Messages --}}
                <div class="card p-3 sm:p-5 w-full">
                    <div class="flex items-center justify-between mb-3 sm:mb-4">
                        <h3 class="font-bold text-slate-800 font-display flex items-center gap-2 text-sm sm:text-base">
                            <span>💬 Riwayat Pesan</span>
                        </h3>
                        <span class="badge badge-primary text-[9px] sm:text-[10px]" x-text="'Periode ' + (month ? fmtMonth(month) : '') + ' ' + year"></span>
                    </div>
                    <div class="max-h-[250px] sm:max-h-[315px] overflow-y-auto pr-1 custom-scrollbar">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th class="text-left text-[10px] sm:text-xs whitespace-nowrap">Nomor WA</th>
                                    <th class="text-left text-[10px] sm:text-xs whitespace-nowrap">Wilayah</th>
                                    <th class="text-left text-[10px] sm:text-xs">Pertanyaan</th>
                                    <th class="text-left text-[10px] sm:text-xs">Jawaban</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-if="topMessages.length === 0">
                                    <tr><td colspan="4" class="text-center py-4 sm:py-6 text-slate-400 text-xs sm:text-sm">Belum ada data pesan</td></tr>
                                </template>
                                <template x-for="(m, idx) in topMessages" :key="idx">
                                    <tr>
                                        <td class="font-mono text-[10px] sm:text-xs text-slate-600 whitespace-nowrap" x-text="m.contact_number"></td>
                                        <td>
                                            <span class="px-1.5 sm:px-2 py-0.5 rounded-md bg-slate-100 text-[9px] sm:text-[10px] font-bold text-slate-600 uppercase" x-text="m.wilayah || 'Tidak Diketahui'"></span>
                                        </td>
                                        <td class="text-xs sm:text-sm text-slate-700 max-w-[100px] sm:max-w-[180px] truncate" x-text="m.message" :title="m.message"></td>
                                        <td class="text-xs sm:text-sm text-slate-700 max-w-[100px] sm:max-w-[180px] truncate" x-text="m.answer || '(Belum ada balasan)'" :title="m.answer"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-5">
                {{-- Top kontak --}}
                <div class="card p-3 sm:p-5">
                    <h3 class="font-bold text-slate-700 font-display mb-2 sm:mb-3 text-xs sm:text-sm">Kontak Paling Aktif</h3>
                    <template x-if="topContacts.length === 0">
                        <p class="text-xs sm:text-sm text-slate-400">Belum ada data</p>
                    </template>
                    <ul class="space-y-1.5 sm:space-y-2 max-h-[250px] sm:max-h-[315px] overflow-y-auto pr-1 custom-scrollbar">
                        <template x-for="(c, i) in topContacts" :key="c.contact_number">
                            <li class="border-b border-slate-50 pb-1.5 sm:pb-2">
                                    <div class="flex justify-between text-xs sm:text-sm items-start">
                                        <span class="truncate pr-2">
                                            <span class="text-slate-400" x-text="(i+1) + '.'"></span>
                                            <span x-text="c.contact_name || c.contact_number"></span>
                                        </span>
                                        <div class="text-right shrink-0">
                                            <div class="font-bold" style="color: var(--brand)" x-text="c.message_count"></div>
                                            <div class="text-[8px] sm:text-[9px] text-slate-400 uppercase tracking-wide">chat masuk</div>
                                        </div>
                                    </div>
                                    <div class="text-[9px] sm:text-[10px] text-slate-400 uppercase font-bold mt-0.5" x-text="c.wilayah || 'Pusat'"></div>
                            </li>
                        </template>
                    </ul>
                </div>

                {{-- Login terakhir --}}
                <div class="card p-3 sm:p-5">
                    <h3 class="font-bold text-slate-700 font-display mb-2 sm:mb-3 text-xs sm:text-sm">Riwayat Login Terbaru</h3>
                    <template x-if="recentLogins.length === 0">
                        <p class="text-xs sm:text-sm text-slate-400">Belum ada log login</p>
                    </template>
                    <ul class="space-y-1.5 sm:space-y-2 max-h-[250px] sm:max-h-[315px] overflow-y-auto pr-1 custom-scrollbar">
                        <template x-for="log in recentLogins" :key="log.created_at + log.user_id">
                            <li class="text-[10px] sm:text-xs border-b border-slate-50 pb-1.5 sm:pb-2">
                                <div class="font-semibold text-slate-700" x-text="log.nama"></div>
                                <div class="text-slate-400" x-text="log.wilayah"></div>
                                <div class="text-slate-500 mt-0.5" x-text="fmtDate(log.created_at)"></div>
                            </li>
                        </template>
                    </ul>
                </div>

                {{-- Wilayah tersibuk (provinsi) --}}
                <div class="card p-3 sm:p-5" x-show="busiestWilayah.length">
                    <h3 class="font-bold text-slate-700 font-display mb-3 text-sm">Wilayah Tersibuk</h3>
                    <ul class="space-y-2 max-h-[315px] overflow-y-auto pr-1 custom-scrollbar">
                        <template x-for="w in busiestWilayah" :key="w.wilayah">
                            <li class="flex justify-between text-sm items-start">
                                <span class="text-slate-600 truncate pr-2" x-text="w.wilayah"></span>
                                <div class="text-right shrink-0">
                                    <div class="font-bold" style="color: var(--brand)" x-text="w.total"></div>
                                    <div class="text-[8px] sm:text-[9px] text-slate-400 uppercase tracking-wide">chat masuk</div>
                                </div>
                            </li>
                        </template>
                    </ul>
                </div>
            </div>

            {{-- Response Time Performance --}}
            <div class="card p-3 sm:p-5 mb-4 sm:mb-5">
                <h3 class="font-bold text-slate-800 font-display mb-3 sm:mb-4 text-sm sm:text-base">⏱️ Monitoring Response Time</h3>
                
                {{-- Overall Summary --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 sm:gap-4 mb-4 sm:mb-6">
                    <div class="text-center p-3 sm:p-4 bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl border border-blue-200">
                        <div class="text-[10px] sm:text-xs text-blue-600 font-semibold uppercase mb-1">Rata-rata</div>
                        <div class="text-xl sm:text-3xl font-bold text-blue-700" x-text="responseTime.average_minutes + ' menit'">-</div>
                        <div class="text-[10px] sm:text-xs text-blue-500 mt-0.5 sm:mt-1" x-text="responseTime.average_seconds + ' detik'">-</div>
                    </div>
                    <div class="text-center p-3 sm:p-4 bg-gradient-to-br from-green-50 to-green-100 rounded-xl border border-green-200">
                        <div class="text-[10px] sm:text-xs text-green-600 font-semibold uppercase mb-1">Tercepat</div>
                        <div class="text-xl sm:text-3xl font-bold text-green-700" x-text="responseTime.fastest_minutes + ' menit'">-</div>
                        <div class="text-[10px] sm:text-xs text-green-500 mt-0.5 sm:mt-1" x-text="responseTime.fastest_seconds + ' detik'">-</div>
                    </div>
                    <div class="text-center p-3 sm:p-4 bg-gradient-to-br from-amber-50 to-amber-100 rounded-xl border border-amber-200">
                        <div class="text-[10px] sm:text-xs text-amber-600 font-semibold uppercase mb-1">Terlama</div>
                        <div class="text-xl sm:text-3xl font-bold text-amber-700" x-text="responseTime.slowest_minutes + ' menit'">-</div>
                        <div class="text-[10px] sm:text-xs text-amber-500 mt-0.5 sm:mt-1" x-text="responseTime.slowest_seconds + ' detik'">-</div>
                    </div>
                </div>
                <p class="text-[10px] sm:text-xs text-slate-500 mt-2 sm:mt-3 text-center">
                    Total <span class="font-bold" x-text="responseTime.total_measured">0</span> pesan terukur dari periode ini
                </p>
            </div>

            {{-- SLA Distribution --}}
            <div class="card p-3 sm:p-5 mb-4 sm:mb-5">
                <h3 class="font-bold text-slate-800 font-display mb-3 sm:mb-4 text-sm sm:text-base">📊 Distribusi SLA (Service Level Agreement)</h3>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 sm:gap-4">
                    <div class="p-3 sm:p-4 bg-green-50 rounded-xl border border-green-200">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs sm:text-sm font-semibold text-green-700">< 1 Menit</span>
                            <span class="text-sm sm:text-lg font-bold text-green-600" x-text="slaDistribution.under_1min.percentage + '%'">0%</span>
                        </div>
                        <div class="w-full bg-green-200 rounded-full h-1.5 sm:h-2">
                            <div class="bg-green-600 h-1.5 sm:h-2 rounded-full transition-all duration-500" 
                                 :style="'width: ' + slaDistribution.under_1min.percentage + '%'"></div>
                        </div>
                        <p class="text-[10px] sm:text-xs text-green-600 mt-1 sm:mt-2" x-text="slaDistribution.under_1min.count + ' pesan'">0 pesan</p>
                    </div>
                    <div class="p-3 sm:p-4 bg-amber-50 rounded-xl border border-amber-200">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs sm:text-sm font-semibold text-amber-700">1-5 Menit</span>
                            <span class="text-sm sm:text-lg font-bold text-amber-600" x-text="slaDistribution.between_1_5min.percentage + '%'">0%</span>
                        </div>
                        <div class="w-full bg-amber-200 rounded-full h-1.5 sm:h-2">
                            <div class="bg-amber-600 h-1.5 sm:h-2 rounded-full transition-all duration-500" 
                                 :style="'width: ' + slaDistribution.between_1_5min.percentage + '%'"></div>
                        </div>
                        <p class="text-[10px] sm:text-xs text-amber-600 mt-1 sm:mt-2" x-text="slaDistribution.between_1_5min.count + ' pesan'">0 pesan</p>
                    </div>
                    <div class="p-3 sm:p-4 bg-red-50 rounded-xl border border-red-200">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs sm:text-sm font-semibold text-red-700">> 5 Menit</span>
                            <span class="text-sm sm:text-lg font-bold text-red-600" x-text="slaDistribution.over_5min.percentage + '%'">0%</span>
                        </div>
                        <div class="w-full bg-red-200 rounded-full h-1.5 sm:h-2">
                            <div class="bg-red-600 h-1.5 sm:h-2 rounded-full transition-all duration-500" 
                                 :style="'width: ' + slaDistribution.over_5min.percentage + '%'"></div>
                        </div>
                        <p class="text-[10px] sm:text-xs text-red-600 mt-1 sm:mt-2" x-text="slaDistribution.over_5min.count + ' pesan'">0 pesan</p>
                    </div>
                </div>
            </div>

            {{-- Detail per unit --}}
            <div class="card overflow-hidden">
                <div class="px-3 sm:px-5 py-2 sm:py-3 border-b border-slate-100">
                    <h3 class="font-bold text-slate-800 font-display text-xs sm:text-sm">Detail per User / Unit</h3>
                </div>
                <div class="overflow-x-auto -mx-3 sm:mx-0">
                    <table class="data-table min-w-[700px] sm:min-w-full">
                        <thead>
                            <tr>
                                <th class="text-[10px] sm:text-xs whitespace-nowrap">Wilayah & Petugas</th>
                                <th class="text-[10px] sm:text-xs">WA</th>
                                <th class="text-[10px] sm:text-xs text-center">Pesan</th>
                                <th class="text-[10px] sm:text-xs text-center">Hari Ini</th>
                                <th class="text-[10px] sm:text-xs text-center">Kontak</th>
                                <th class="text-[10px] sm:text-xs text-center">Blm Baca</th>
                                <th class="text-[10px] sm:text-xs text-center">Respon</th>
                                <th class="text-[10px] sm:text-xs whitespace-nowrap">Login</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-if="units.length === 0">
                                <tr><td colspan="8" class="text-center py-6 sm:py-10 text-slate-400 text-xs sm:text-sm">Tidak ada unit</td></tr>
                            </template>
                            <template x-for="u in units" :key="u.id">
                                <tr>
                                    <td>
                                        <div class="font-semibold text-xs sm:text-sm text-slate-800" x-text="u.wilayah"></div>
                                        <div class="text-[10px] sm:text-xs text-slate-600" x-text="u.nama"></div>
                                        <div class="text-[8px] sm:text-[10px] text-slate-400 capitalize" x-text="u.role.replace(/_/g,' ')"></div>
                                    </td>
                                    <td>
                                        <span :class="u.wa_connected ? 'badge-green' : 'badge-red'" class="badge text-[9px] sm:text-xs">
                                            <span x-text="u.wa_connected ? 'Online' : 'Offline'"></span>
                                        </span>
                                        <div class="text-[8px] sm:text-[10px] font-mono text-slate-400 mt-0.5 sm:mt-1" x-text="u.wa_number || '—'"></div>
                                    </td>
                                    <td class="font-bold text-center text-xs sm:text-sm" x-text="u.messages_period"></td>
                                    <td class="text-center text-xs sm:text-sm" x-text="u.messages_today"></td>
                                    <td class="text-center text-xs sm:text-sm" x-text="u.unique_contacts"></td>
                                    <td class="text-center text-xs sm:text-sm" :class="u.unread > 0 ? 'text-orange-600 font-bold' : ''" x-text="u.unread"></td>
                                    <td class="text-center text-blue-600 text-xs sm:text-sm" x-text="u.avg_response_time_minutes ? u.avg_response_time_minutes.toFixed(1) : '—'"></td>
                                    <td class="text-[10px] sm:text-xs text-slate-500 whitespace-nowrap" x-text="u.last_login ? fmtDate(u.last_login) : '—'"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection

@push('scripts')
<script>
function monitoringPage() {
    return {
        loading: true,
        showExport: false,
        year: '{{ date("Y") }}',
        month: '{{ date("n") }}',
        wilayah: '',
        exportSections: ['summary', 'units', 'top_contacts', 'recent_logins'],
        overview: null,
        responseTime: {
            average_seconds: 0,
            average_minutes: 0,
            fastest_seconds: 0,
            fastest_minutes: 0,
            slowest_seconds: 0,
            slowest_minutes: 0,
            total_measured: 0,
        },
        slaDistribution: {
            under_1min: { count: 0, percentage: 0 },
            between_1_5min: { count: 0, percentage: 0 },
            over_5min: { count: 0, percentage: 0 },
        },
        units: [],
        topContacts: [],
        recentLogins: [],
        busiestWilayah: [],
        topMessages: [],
        recommendations: [],

        get pdfUrl() {
            const p = new URLSearchParams({ year: this.year });
            if (this.month) p.append('month', this.month);
            if (this.wilayah) p.append('wilayah', this.wilayah);
            p.append('sections', this.exportSections.join(','));
            return `/api/monitoring/pdf?${p}`;
        },

        async init() { await this.load(); },

        async load() {
            this.loading = true;
            try {
                const p = new URLSearchParams({ year: this.year });
                if (this.month) p.set('month', this.month);
                if (this.wilayah) p.set('wilayah', this.wilayah);
                
                // Main monitoring endpoint
                const r = await apiFetch(`/api/monitoring?${p}`);
                const d = await r.json();
                this.overview         = d.overview || {};
                this.responseTime     = d.response_time || this.responseTime;
                this.slaDistribution  = d.sla_distribution || this.slaDistribution;
                this.units            = d.units || [];
                this.topContacts      = d.top_contacts || [];
                this.recentLogins     = d.recent_logins || [];
                this.busiestWilayah   = d.busiest_wilayah || [];
                this.topMessages      = d.top_messages || [];
                this.recommendations  = d.recommendations || [];
            } catch (e) { toast('Gagal memuat monitoring', 'error'); }
            finally { this.loading = false; }
        },

        fmtDate: d => window.fmtDate(d),
        fmtNum:  n => window.fmtNum(n),
        fmtMonth: m => {
            const months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
            return months[m-1] || '';
        }
    };
}
</script>
@endpush
