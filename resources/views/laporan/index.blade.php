@extends('layouts.app')
@section('title', 'Laporan')

@section('content')
<div x-data="laporanPage()" x-init="init()">

    <div class="card p-4 mb-5">
        <div class="flex flex-wrap gap-3 items-end">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Tahun</label>
                <select x-model="year" @change="load()" class="input text-sm w-28">
                    @for ($y = date('Y'); $y >= date('Y') - 3; $y--)
                        <option value="{{ $y }}">{{ $y }}</option>
                    @endfor
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Bulan</label>
                <select x-model="month" @change="load()" class="input text-sm w-36">
                    <option value="">Semua Bulan</option>
                    @foreach(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $i => $m)
                        <option value="{{ $i + 1 }}">{{ $m }}</option>
                    @endforeach
                </select>
            </div>
            <button @click="load()" class="btn btn-outline btn-sm">Muat Data</button>
            <button @click="showExport = !showExport" class="btn btn-primary btn-sm ml-auto">
                Export PDF
            </button>
        </div>

        <div x-show="showExport" x-collapse class="mt-4 pt-4 border-t border-slate-200">
            <p class="text-sm font-semibold text-slate-700 mb-2">Bagian yang disertakan di PDF</p>
            <div class="flex flex-wrap gap-3 mb-4">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="summary" x-model="exportSections"> Ringkasan</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="volume" x-model="exportSections"> Grafik Volume</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="sentiment" x-model="exportSections"> Sentimen</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="contacts" x-model="exportSections"> Top Kontak</label>
            </div>

            <p class="text-sm font-semibold text-slate-700 mb-2">Isi unduhan</p>
            <div class="flex flex-wrap gap-4 mb-3">
                <label class="flex items-center gap-2 text-sm">
                    <input type="radio" value="summary" x-model="exportScope" @change="loadRows()"> Ringkasan saja
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="radio" value="messages" x-model="exportScope" @change="loadRows()"> Semua pesan masuk
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="radio" value="contacts" x-model="exportScope" @change="loadRows()"> Semua kontak
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="radio" value="selected" x-model="exportScope" @change="loadRows()"> Pilih baris
                </label>
            </div>

            <div x-show="exportScope === 'selected'" class="mb-3">
                <div class="flex gap-2 mb-2">
                    <button type="button" @click="rowType = 'messages'; loadRows()" class="btn btn-sm"
                            :class="rowType === 'messages' ? 'btn-primary' : 'btn-outline'">Pesan</button>
                    <button type="button" @click="rowType = 'contacts'; loadRows()" class="btn btn-sm"
                            :class="rowType === 'contacts' ? 'btn-primary' : 'btn-outline'">Kontak</button>
                    <button type="button" @click="selectAllRows()" class="btn btn-outline btn-sm">Pilih semua</button>
                    <button type="button" @click="selectedIds = []" class="btn btn-outline btn-sm">Kosongkan</button>
                </div>
                <div class="max-h-48 overflow-y-auto border border-slate-200 rounded-xl p-2 space-y-1">
                    <template x-if="rowsLoading"><p class="text-sm text-slate-400 p-2">Memuat...</p></template>
                    <template x-for="row in exportRows" :key="row.id">
                        <label class="flex items-start gap-2 text-sm p-1 hover:bg-slate-50 rounded cursor-pointer">
                            <input type="checkbox" :value="row.id" x-model="selectedIds" class="mt-0.5">
                            <span x-text="row.label"></span>
                        </label>
                    </template>
                </div>
                <p class="text-xs text-slate-400 mt-1" x-text="selectedIds.length + ' baris dipilih'"></p>
            </div>

            <a :href="pdfUrl" target="_blank" class="btn btn-primary btn-sm inline-flex"
               @click="if(exportScope==='selected' && !selectedIds.length){ $event.preventDefault(); toast('Pilih minimal 1 baris','warning'); }">
                Unduh PDF
            </a>
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-4 mb-4 sm:mb-5">
        <template x-for="i in 4" :key="i">
            <div x-show="loading" class="stat-card flex flex-col items-center justify-center h-20 sm:h-24">
                <div class="skeleton skeleton-text w-12 sm:w-16 h-6 sm:h-8 mb-1 sm:mb-2"></div>
                <div class="skeleton skeleton-text w-16 sm:w-24"></div>
            </div>
        </template>
        
        <div x-show="!loading" class="stat-card text-center py-3 sm:py-4">
            <div class="text-xl sm:text-3xl font-bold font-display" style="color:var(--brand)" x-text="fmtNum(summary.total_messages)">—</div>
            <div class="text-[10px] sm:text-xs text-slate-500 mt-0.5 sm:mt-1">Total Pesan Masuk</div>
        </div>
        <div x-show="!loading" class="stat-card text-center py-3 sm:py-4">
            <div class="text-xl sm:text-3xl font-bold text-green-600 font-display" x-text="fmtNum(summary.total_contacts)">—</div>
            <div class="text-[10px] sm:text-xs text-slate-500 mt-0.5 sm:mt-1">Total Kontak Unik</div>
        </div>
        <div x-show="!loading" class="stat-card text-center py-3 sm:py-4">
            <div class="text-xl sm:text-3xl font-bold text-yellow-500 font-display" x-text="fmtNum(summary.auto_replied)">—</div>
            <div class="text-[10px] sm:text-xs text-slate-500 mt-0.5 sm:mt-1">Pesan Dibalas Otomatis</div>
        </div>
        <div x-show="!loading" class="stat-card text-center py-3 sm:py-4">
            <div class="text-xl sm:text-3xl font-bold text-purple-500 font-display" x-text="autoRate">—</div>
            <div class="text-[10px] sm:text-xs text-slate-500 mt-0.5 sm:mt-1">Tingkat Auto Reply</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 sm:gap-5 mb-4 sm:mb-5">
        <div class="card p-3 sm:p-5">
            <h3 class="font-bold text-slate-700 font-display mb-3 sm:mb-4 text-sm sm:text-base">Volume Pesan</h3>
            <div class="relative h-40 sm:h-52">
                <div id="laporanChart" class="cortex-chart-host" x-show="!loading"></div>
                <div x-show="loading" class="absolute inset-0 skeleton skeleton-chart"></div>
                <div x-show="!loading && series.length === 0" class="absolute inset-0 flex items-center justify-center text-slate-400 text-xs sm:text-sm">
                    Belum ada data grafik
                </div>
            </div>
        </div>

        <div class="card p-3 sm:p-5">
            <h3 class="font-bold text-slate-700 font-display mb-3 sm:mb-4 text-sm sm:text-base">Distribusi Sentimen</h3>
            <div class="relative h-36 sm:h-44 flex items-center justify-center">
                <div id="sentChart" class="cortex-chart-host" x-show="!loading"></div>
                <div x-show="loading" class="absolute inset-0 skeleton skeleton-chart" style="height: 144px; sm:height: 176px;"></div>
            </div>
            <div class="grid grid-cols-3 gap-1.5 sm:gap-2 mt-3 sm:mt-4">
                <div class="text-center p-1.5 sm:p-2 bg-green-50 rounded-lg sm:rounded-xl">
                    <div class="text-base sm:text-xl font-bold text-green-600" x-text="fmtNum(summary.positif)">0</div>
                    <div class="text-[10px] sm:text-xs text-green-600 font-medium">Positif</div>
                </div>
                <div class="text-center p-1.5 sm:p-2 bg-slate-50 rounded-lg sm:rounded-xl">
                    <div class="text-base sm:text-xl font-bold text-slate-500" x-text="fmtNum(summary.netral)">0</div>
                    <div class="text-[10px] sm:text-xs text-slate-500 font-medium">Netral</div>
                </div>
                <div class="text-center p-1.5 sm:p-2 bg-red-50 rounded-lg sm:rounded-xl">
                    <div class="text-base sm:text-xl font-bold text-red-500" x-text="fmtNum(summary.negatif)">0</div>
                    <div class="text-[10px] sm:text-xs text-red-500 font-medium">Negatif</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card p-3 sm:p-5">
        <h3 class="font-bold text-slate-700 font-display mb-3 sm:mb-4 text-sm sm:text-base">Top 10 Kontak Terbanyak</h3>
        <div x-show="loading" class="space-y-3 py-2">
            <template x-for="i in 5" :key="i">
                <div class="flex items-center gap-3">
                    <div class="w-6 skeleton skeleton-text h-4"></div>
                    <div class="flex-1">
                        <div class="skeleton skeleton-text w-1/2 mb-1"></div>
                        <div class="skeleton skeleton-text w-1/4"></div>
                    </div>
                    <div class="w-8 skeleton skeleton-text h-6"></div>
                </div>
            </template>
        </div>
        <div x-show="!loading">
            <template x-if="topContacts.length === 0">
                <p class="text-center text-slate-400 text-sm py-6">Belum ada data untuk periode ini</p>
            </template>
            <div class="space-y-2">
                <template x-for="(c, i) in topContacts" :key="c.contact_number">
                    <div class="flex items-center gap-3">
                        <span class="w-6 text-xs font-bold text-slate-400 text-right" x-text="i + 1 + '.'"></span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-slate-800 truncate" x-text="c.contact_name || c.contact_number"></p>
                            <p class="text-xs text-slate-400" x-text="c.contact_number"></p>
                        </div>
                        <span class="text-sm font-bold" style="color:var(--brand)" x-text="c.count"></span>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function laporanPage() {
    return {
        loading: true,
        showExport: false,
        year: '{{ date("Y") }}', month: '',
        summary: { total_messages: 0, total_contacts: 0, auto_replied: 0, positif: 0, netral: 0, negatif: 0 },
        series: [], topContacts: [],
        exportSections: ['summary', 'volume', 'sentiment', 'contacts'],
        exportScope: 'summary',
        rowType: 'messages',
        exportRows: [],
        selectedIds: [],
        rowsLoading: false,

        get autoRate() {
            const t = Number(this.summary.total_messages) || 0;
            const a = Number(this.summary.auto_replied) || 0;
            return t > 0 ? Math.round(a / t * 100) + '%' : '0%';
        },

        get pdfUrl() {
            const p = new URLSearchParams({ year: this.year, scope: this.exportScope });
            if (this.month) p.append('month', this.month);
            p.append('sections', this.exportSections.join(','));
            if (this.exportScope === 'selected' && this.selectedIds.length) {
                p.append('ids', this.selectedIds.join(','));
                p.append('row_type', this.rowType);
            }
            return `/api/laporan/pdf?${p}`;
        },

        async init() {
            await this.load();
            if (this.exportScope === 'selected') await this.loadRows();
        },

        normalizeSummary(raw) {
            return {
                total_messages: Number(raw?.total_messages ?? 0),
                total_contacts: Number(raw?.total_contacts ?? 0),
                auto_replied:   Number(raw?.auto_replied ?? 0),
                positif:        Number(raw?.positif ?? 0),
                netral:         Number(raw?.netral ?? 0),
                negatif:        Number(raw?.negatif ?? 0),
            };
        },

        async load() {
            this.loading = true;
            try {
                const p = new URLSearchParams({ year: this.year });
                if (this.month) p.append('month', this.month);
                const r = await apiFetch(`/api/laporan/data?${p}`);
                const data = await r.json();
                this.summary = this.normalizeSummary(data.summary);
                this.series = Array.isArray(data.series) ? data.series : [];
                this.topContacts = data.top_contacts || [];
                await window.whenChartReady?.();
                this.$nextTick(() => requestAnimationFrame(() => { this.renderLine(); this.renderSent(); }));
            } catch (e) { toast('Gagal memuat data laporan', 'error'); }
            finally { this.loading = false; }
        },

        async loadRows() {
            if (this.exportScope !== 'selected') return;
            this.rowsLoading = true;
            try {
                const p = new URLSearchParams({ year: this.year, type: this.rowType });
                if (this.month) p.append('month', this.month);
                const r = await apiFetch(`/api/laporan/rows?${p}`);
                const d = await r.json();
                this.exportRows = d.rows || [];
            } catch (e) { toast('Gagal memuat daftar baris', 'error'); }
            finally { this.rowsLoading = false; }
        },

        selectAllRows() {
            this.selectedIds = this.exportRows.map(r => r.id);
        },

        renderLine() {
            const charts = window.cortexCharts;
            if (!charts) return;
            if (!this.series.length) {
                charts.destroy('laporanChart');
                return;
            }
            charts.lineChart('laporanChart', {
                labels: this.series.map(d => d.period),
                series: [{
                    name:   'Pesan',
                    values: this.series.map(d => Number(d.count) || 0),
                    color:  '#003087',
                }],
                height: 208,
            });
        },

        renderSent() {
            const charts = window.cortexCharts;
            if (!charts) return;
            const p = Number(this.summary.positif) || 0;
            const n = Number(this.summary.netral) || 0;
            const neg = Number(this.summary.negatif) || 0;
            if (p + n + neg === 0) {
                charts.destroy('sentChart');
                return;
            }
            charts.doughnutChart('sentChart', {
                height: 176,
                segments: [
                    { label: 'Positif', value: p, color: '#22c55e' },
                    { label: 'Netral',  value: n, color: '#94a3b8' },
                    { label: 'Negatif', value: neg, color: '#ef4444' },
                ],
            });
        },

        fmtNum: n => window.fmtNum(n),
    };
}
</script>
@endpush
