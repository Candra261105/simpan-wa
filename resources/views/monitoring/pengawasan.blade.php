@extends('layouts.app')
@section('title', 'Pengawasan')

@section('content')
<div x-data="pengawasanPage()" x-init="init()">

    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 sm:gap-0 mb-4 sm:mb-5">
        <div>
            <h1 class="text-lg font-bold text-slate-800">Pengawasan</h1>
            <p class="text-[11px] sm:text-sm text-slate-500">Pantau chat 24/7 dengan label jam layanan</p>
        </div>
        <div class="flex gap-2">
            <div class="relative" x-data="{ exportOpen: false }">
                <button @click="exportOpen = !exportOpen" class="btn btn-primary btn-sm text-xs">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Export
                </button>
                <div x-show="exportOpen" @click.outside="exportOpen = false"
                     class="absolute right-0 mt-1 bg-white border border-slate-200 rounded-lg shadow-lg z-50 min-w-[180px]">
                    <div class="px-3 py-2 border-b border-slate-100">
                        <select x-model="exportType" class="select select-xs w-full bg-white border-slate-200 text-xs">
                            <option value="warning">Warning ISO</option>
                            <option value="selesai">Monitoring Selesai</option>
                        </select>
                    </div>
                    <a :href="'/api/monitoring/pengawasan/pdf?type=' + exportType + '&start_date=' + konsultStart + '&end_date=' + konsultEnd"
                       class="block px-3 py-2 text-xs text-slate-700 hover:bg-slate-50 flex items-center gap-2" target="_blank">
                        <span class="text-red-500">PDF</span>
                    </a>
                    <a :href="'/api/monitoring/pengawasan/csv?type=' + exportType + '&start_date=' + konsultStart + '&end_date=' + konsultEnd"
                       class="block px-3 py-2 text-xs text-slate-700 hover:bg-slate-50 flex items-center gap-2">
                        <span class="text-green-600">CSV</span>
                    </a>
                    <a :href="'/api/monitoring/pengawasan/excel?type=' + exportType + '&start_date=' + konsultStart + '&end_date=' + konsultEnd"
                       class="block px-3 py-2 text-xs text-slate-700 hover:bg-slate-50 flex items-center gap-2">
                        <span class="text-emerald-600">Excel (XLSX)</span>
                    </a>
                </div>
            </div>
            <button @click="load()" class="btn btn-outline btn-sm text-xs">
                <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" :class="{ 'animate-spin': loading }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                Refresh
            </button>
        </div>
    </div>

    <div class="card p-3 sm:p-4 mb-4 sm:mb-5">
        <div class="flex flex-wrap gap-2 sm:gap-3 items-end justify-between">
            <div class="flex flex-wrap items-end gap-2 sm:gap-3 flex-1 min-w-0">
                <div>
                    <label class="block text-[9px] sm:text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5 sm:mb-1">Dari</label>
                    <input type="date" x-model="startDate" @change="load()"
                           class="select select-sm w-[140px] sm:w-[160px] bg-white border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-[9px] sm:text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5 sm:mb-1">Sampai</label>
                    <input type="date" x-model="endDate" @change="load()"
                           class="select select-sm w-[140px] sm:w-[160px] bg-white border-slate-200 text-xs">
                </div>

                @if(auth()->user()->isProvinsi())
                <div class="min-w-[140px] sm:min-w-[180px]">
                    <label class="block text-[9px] sm:text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5 sm:mb-1">Wilayah</label>
                    <select x-model="wilayah" @change="load()" class="select select-sm w-full bg-white border-slate-200 text-xs">
                        <option value="">Semua</option>
                        @foreach(\App\Support\WilayahCatalog::all() as $w)
                            <option value="{{ $w }}">{{ $w }}</option>
                        @endforeach
                    </select>
                </div>
                @endif

                <div class="min-w-[180px] sm:min-w-[220px]">
                    <label class="block text-[9px] sm:text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5 sm:mb-1">Cari</label>
                    <input type="text" x-model="search" @input.debounce.500ms="load()"
                           placeholder="No. telepon atau pesan..."
                           class="select select-sm w-full bg-white border-slate-200 text-xs">
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 mt-3 pt-3 border-t border-slate-100">
            <span class="text-[9px] sm:text-[10px] font-bold text-slate-400 uppercase tracking-wider mr-1">Durasi:</span>
            <template x-for="opt in pendingOptions" :key="opt.value">
                <button @click="pendingFilter = opt.value; load()"
                        class="px-2.5 py-1 rounded text-[10px] sm:text-xs font-medium transition-colors"
                        :class="pendingFilter === opt.value
                            ? 'bg-blue-600 text-white shadow-sm'
                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        x-text="opt.label">
                </button>
            </template>
        </div>
    </div>

    <template x-if="summary">
        <div class="grid grid-cols-3 gap-2 sm:gap-3 mb-4 sm:mb-5">
            <div class="card p-3 text-center">
                <div class="text-lg sm:text-2xl font-bold text-slate-800" x-text="summary.total"></div>
                <div class="text-[10px] sm:text-xs text-slate-500">Total Chat</div>
            </div>
            <div class="card p-3 text-center">
                <div class="text-lg sm:text-2xl font-bold text-red-600" x-text="summary.off_hours_count"></div>
                <div class="text-[10px] sm:text-xs text-slate-500">Di Luar Jam</div>
            </div>
            <div class="card p-3 text-center">
                <div class="text-lg sm:text-2xl font-bold text-orange-600" x-text="summary.pending_count"></div>
                <div class="text-[10px] sm:text-xs text-slate-500">Belum Dibalas</div>
            </div>
        </div>
    </template>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="table table-sm w-full text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-2 py-2 text-left">Kontak</th>
                        <th class="px-2 py-2 text-left">Pesan</th>
                        <th class="px-2 py-2 text-left">Tanggal</th>
                        <th class="px-2 py-2 text-left">Hari</th>
                        <th class="px-2 py-2 text-left">Jam</th>
                        <th class="px-2 py-2 text-left">Arah</th>
                        <th class="px-2 py-2 text-left">Durasi</th>
                        <th class="px-2 py-2 text-right">Jam</th>
                        <th class="px-2 py-2 text-left">Status</th>
                        <th class="px-2 py-2 text-left">Operator</th>
                        <th class="px-2 py-2 text-center">Pengawasan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="(row, i) in rows" :key="row.id">
                        <tr :class="row.is_off_hours ? 'bg-red-50' : 'hover:bg-slate-50'">
                            <td class="px-2 py-1.5">
                                <div class="font-medium text-slate-700" x-text="row.contact_name"></div>
                                <div class="text-[9px] text-slate-400 font-mono" x-text="row.contact_number"></div>
                            </td>
                            <td class="px-2 py-1.5 max-w-[240px]">
                                <div class="text-[10px] sm:text-xs text-slate-600 truncate" x-text="row.message" :title="row.message"></div>
                            </td>
                            <td class="px-2 py-1.5 whitespace-nowrap text-slate-600" x-text="row.timestamp"></td>
                            <td class="px-2 py-1.5 whitespace-nowrap">
                                <span :class="row.is_weekend ? 'text-red-600 font-bold' : 'text-slate-600'" x-text="row.hari"></span>
                            </td>
                            <td class="px-2 py-1.5 whitespace-nowrap">
                                <span :class="row.is_after_hours ? 'text-orange-600 font-medium' : 'text-slate-600'" x-text="row.jam"></span>
                            </td>
                            <td class="px-2 py-1.5 whitespace-nowrap">
                                <span :class="row.direction === 'inbound' ? 'text-blue-600' : 'text-green-600'" x-text="row.direction"></span>
                            </td>
                            <td class="px-2 py-1.5 whitespace-nowrap text-slate-600" x-text="row.durasi_label"></td>
                            <td class="px-2 py-1.5 whitespace-nowrap text-right font-mono text-slate-600" x-text="row.durasi_jam"></td>
                            <td class="px-2 py-1.5 whitespace-nowrap">
                                <span :class="row.status === 'replied' ? 'text-green-600' : row.status === 'unread' ? 'text-red-600' : 'text-slate-500'" x-text="row.status"></span>
                            </td>
                            <td class="px-2 py-1.5 whitespace-nowrap text-slate-600" x-text="row.operator"></td>
                            <td class="px-2 py-1.5 text-center">
                                <template x-if="row.is_off_hours">
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-bold"
                                          :class="row.is_weekend ? 'bg-red-100 text-red-700' : 'bg-orange-100 text-orange-700'">
                                        <span x-text="row.is_weekend ? 'AKHIR PEKAN' : 'AFTER HOURS'"></span>
                                    </span>
                                </template>
                                <template x-if="!row.is_off_hours">
                                    <span class="text-[9px] text-green-600 font-medium">OK</span>
                                </template>
                            </td>
                        </tr>
                    </template>
                    <template x-if="!rows.length">
                        <tr>
                            <td colspan="11" class="px-2 py-8 text-center text-slate-400">
                                <template x-if="loading"><span>Memuat data...</span></template>
                                <template x-if="!loading"><span>Tidak ada data untuk periode ini</span></template>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <template x-if="lastPage > 1">
            <div class="flex items-center justify-between px-3 py-2 border-t border-slate-100">
                <div class="text-[10px] text-slate-400">
                    Halaman <span x-text="currentPage"></span> dari <span x-text="lastPage"></span>
                </div>
                <div class="flex gap-1">
                    <button @click="goTo(currentPage - 1)" :disabled="currentPage <= 1"
                            class="btn btn-outline btn-xs" :class="currentPage <= 1 ? 'opacity-40' : ''">Sebelumnya</button>
                    <button @click="goTo(currentPage + 1)" :disabled="currentPage >= lastPage"
                            class="btn btn-outline btn-xs" :class="currentPage >= lastPage ? 'opacity-40' : ''">Selanjutnya</button>
                </div>
            </div>
        </template>
    </div>

    {{-- Daftar Konsultasi --}}
    <div class="mt-6 sm:mt-8">
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 mb-3">
            <h2 class="text-base font-bold text-slate-800">Daftar Konsultasi</h2>
        </div>

        {{-- Tabel 1: Warning Sasaran Mutu ISO --}}
        <div class="card p-3 sm:p-4 mb-4">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-semibold text-orange-700">Warning Sasaran Mutu ISO</h3>
                <span class="text-[10px] text-slate-400">Belum direspon</span>
            </div>

            <template x-if="konsultWarning.summary">
                <div class="text-xs text-slate-500 mb-3 bg-orange-50 border border-orange-200 rounded px-3 py-2">
                    Jumlah seluruh transaksi (k) <span class="font-bold text-orange-700" x-text="konsultWarning.summary.total_all.toLocaleString()"></span>
                    dari rentang tgl permintaan <span class="font-semibold" x-text="konsultStart"></span> dan <span class="font-semibold" x-text="konsultEnd"></span>
                    = <span class="font-bold text-orange-700" x-text="konsultWarning.summary.total.toLocaleString()"></span>
                </div>
            </template>

            <div class="overflow-x-auto">
                <table class="table table-sm w-full text-[10px]">
                    <thead class="bg-orange-50 text-[9px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-2 py-2 text-left">ID Transaksi</th>
                            <th class="px-2 py-2 text-left">Durasi Layanan</th>
                            <th class="px-2 py-2 text-right">Durasi (Jam)</th>
                            <th class="px-2 py-2 text-left">Operator</th>
                            <th class="px-2 py-2 text-left">Judul Konsultasi</th>
                            <th class="px-2 py-2 text-left">Tanggal Transaksi</th>
                            <th class="px-2 py-2 text-left">Jenis Konsumen</th>
                            <th class="px-2 py-2 text-left">Waktu Delegasi Terakhir</th>
                            <th class="px-2 py-2 text-left">Waktu Respon</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(row, i) in konsultWarning.rows" :key="row.contact_number || row.id_transaksi">
                            <tr @click="openChatDocumentation(row)" class="hover:bg-orange-50/50 cursor-pointer" title="Klik untuk membuka Dokumentasi Chat">
                                <td class="px-2 py-1.5 font-mono text-[9px]" x-text="row.id_transaksi.substring(0, 8) + '...'"></td>
                                <td class="px-2 py-1.5 whitespace-nowrap" x-text="row.durasi_layanan"></td>
                                <td class="px-2 py-1.5 text-right font-mono" x-text="row.durasi_jam"></td>
                                <td class="px-2 py-1.5" x-text="row.operator"></td>
                                <td class="px-2 py-1.5 max-w-[200px] truncate" x-text="row.judul_konsultasi" :title="row.judul_konsultasi"></td>
                                <td class="px-2 py-1.5 whitespace-nowrap" x-text="row.tanggal_transaksi"></td>
                                <td class="px-2 py-1.5" x-text="row.jenis_konsumen"></td>
                                <td class="px-2 py-1.5 whitespace-nowrap" x-text="row.waktu_delegasi_terakhir"></td>
                                <td class="px-2 py-1.5 whitespace-nowrap" x-text="row.waktu_respon"></td>
                            </tr>
                        </template>
                        <template x-if="!konsultWarning.rows.length">
                            <tr>
                                <td colspan="9" class="px-2 py-6 text-center text-slate-400">
                                    <template x-if="konsultWarning.loading"><span>Memuat data...</span></template>
                                    <template x-if="!konsultWarning.loading"><span>Tidak ada data warning untuk periode ini</span></template>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <template x-if="konsultWarning.lastPage > 1">
                <div class="flex items-center justify-between px-1 py-2 border-t border-slate-100 mt-2">
                    <div class="text-[10px] text-slate-400">
                        Halaman <span x-text="konsultWarning.currentPage"></span> dari <span x-text="konsultWarning.lastPage"></span>
                    </div>
                    <div class="flex gap-1">
                        <button @click="konsultWarningGoTo(konsultWarning.currentPage - 1)" :disabled="konsultWarning.currentPage <= 1"
                                class="btn btn-outline btn-xs" :class="konsultWarning.currentPage <= 1 ? 'opacity-40' : ''">Sebelumnya</button>
                        <button @click="konsultWarningGoTo(konsultWarning.currentPage + 1)" :disabled="konsultWarning.currentPage >= konsultWarning.lastPage"
                                class="btn btn-outline btn-xs" :class="konsultWarning.currentPage >= konsultWarning.lastPage ? 'opacity-40' : ''">Selanjutnya</button>
                    </div>
                </div>
            </template>
        </div>

        {{-- Tabel 2: Monitoring Sasaran Mutu (Status Selesai) --}}
        <div class="card p-3 sm:p-4 mb-4">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-semibold text-green-700">Monitoring Sasaran Mutu (Status Selesai)</h3>
                <span class="text-[10px] text-slate-400">Sudah direspon</span>
            </div>

            <template x-if="konsultSelesai.summary">
                <div class="text-xs text-slate-500 mb-3 bg-green-50 border border-green-200 rounded px-3 py-2">
                    Jumlah seluruh transaksi (k) <span class="font-bold text-green-700" x-text="konsultSelesai.summary.total_all.toLocaleString()"></span>
                    dari rentang tgl permintaan <span class="font-semibold" x-text="konsultStart"></span> dan <span class="font-semibold" x-text="konsultEnd"></span>
                    = <span class="font-bold text-green-700" x-text="konsultSelesai.summary.total.toLocaleString()"></span>
                </div>
            </template>

            <div class="overflow-x-auto">
                <table class="table table-sm w-full text-[10px]">
                    <thead class="bg-green-50 text-[9px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-2 py-2 text-left">ID Transaksi</th>
                            <th class="px-2 py-2 text-left">Durasi Layanan</th>
                            <th class="px-2 py-2 text-right">Durasi (Jam)</th>
                            <th class="px-2 py-2 text-left">Operator</th>
                            <th class="px-2 py-2 text-left">Judul Konsultasi</th>
                            <th class="px-2 py-2 text-left">Tanggal Transaksi</th>
                            <th class="px-2 py-2 text-left">Jenis Konsumen</th>
                            <th class="px-2 py-2 text-left">Waktu Delegasi Terakhir</th>
                            <th class="px-2 py-2 text-left">Waktu Respon</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(row, i) in konsultSelesai.rows" :key="row.contact_number || row.id_transaksi">
                            <tr @click="openChatDocumentation(row)" class="hover:bg-green-50/50 cursor-pointer" title="Klik untuk membuka Dokumentasi Chat">
                                <td class="px-2 py-1.5 font-mono text-[9px]" x-text="row.id_transaksi.substring(0, 8) + '...'"></td>
                                <td class="px-2 py-1.5 whitespace-nowrap" x-text="row.durasi_layanan"></td>
                                <td class="px-2 py-1.5 text-right font-mono" x-text="row.durasi_jam"></td>
                                <td class="px-2 py-1.5" x-text="row.operator"></td>
                                <td class="px-2 py-1.5 max-w-[200px] truncate" x-text="row.judul_konsultasi" :title="row.judul_konsultasi"></td>
                                <td class="px-2 py-1.5 whitespace-nowrap" x-text="row.tanggal_transaksi"></td>
                                <td class="px-2 py-1.5" x-text="row.jenis_konsumen"></td>
                                <td class="px-2 py-1.5 whitespace-nowrap" x-text="row.waktu_delegasi_terakhir"></td>
                                <td class="px-2 py-1.5 whitespace-nowrap" x-text="row.waktu_respon"></td>
                            </tr>
                        </template>
                        <template x-if="!konsultSelesai.rows.length">
                            <tr>
                                <td colspan="9" class="px-2 py-6 text-center text-slate-400">
                                    <template x-if="konsultSelesai.loading"><span>Memuat data...</span></template>
                                    <template x-if="!konsultSelesai.loading"><span>Tidak ada data selesai untuk periode ini</span></template>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <template x-if="konsultSelesai.lastPage > 1">
                <div class="flex items-center justify-between px-1 py-2 border-t border-slate-100 mt-2">
                    <div class="text-[10px] text-slate-400">
                        Halaman <span x-text="konsultSelesai.currentPage"></span> dari <span x-text="konsultSelesai.lastPage"></span>
                    </div>
                    <div class="flex gap-1">
                        <button @click="konsultSelesaiGoTo(konsultSelesai.currentPage - 1)" :disabled="konsultSelesai.currentPage <= 1"
                                class="btn btn-outline btn-xs" :class="konsultSelesai.currentPage <= 1 ? 'opacity-40' : ''">Sebelumnya</button>
                        <button @click="konsultSelesaiGoTo(konsultSelesai.currentPage + 1)" :disabled="konsultSelesai.currentPage >= konsultSelesai.lastPage"
                                class="btn btn-outline btn-xs" :class="konsultSelesai.currentPage >= konsultSelesai.lastPage ? 'opacity-40' : ''">Selanjutnya</button>
                    </div>
                </div>
            </template>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
function pengawasanPage() {
    return {
        loading: false,
        rows: [],
        summary: null,
        currentPage: 1,
        lastPage: 1,
        startDate: '{{ now()->subDays(30)->format("Y-m-d") }}',
        endDate: '{{ now()->format("Y-m-d") }}',
        search: '',
        wilayah: '',
        pendingFilter: '',
        pendingOptions: [
            { value: '', label: 'Semua' },
            { value: '1', label: '1 hari' },
            { value: '2', label: '2 hari' },
            { value: '3', label: '3 hari' },
            { value: '4', label: '4 hari' },
            { value: '5', label: '5 hari' },
            { value: 'more', label: '>5 hari' },
        ],

        // ── Export ──
        exportType: 'warning',

        // ── Konsultasi Warning ──
        konsultStart: '2026-01-01',
        konsultEnd: '2026-12-31',
        konsultWarning: {
            loading: false,
            rows: [],
            summary: null,
            currentPage: 1,
            lastPage: 1,
        },
        konsultSelesai: {
            loading: false,
            rows: [],
            summary: null,
            currentPage: 1,
            lastPage: 1,
        },

        async init() {
            this.startDate = localStorage.getItem('pengawasan_start') || this.startDate;
            this.endDate = localStorage.getItem('pengawasan_end') || this.endDate;
            await Promise.all([this.load(), this.loadKonsultWarning(), this.loadKonsultSelesai()]);
        },

        async load() {
            this.loading = true;
            localStorage.setItem('pengawasan_start', this.startDate);
            localStorage.setItem('pengawasan_end', this.endDate);
            try {
                const params = new URLSearchParams({
                    start_date: this.startDate,
                    end_date: this.endDate,
                    page: this.currentPage,
                    per_page: 50
                });
                if (this.search) params.set('search', this.search);
                if (this.wilayah) params.set('wilayah', this.wilayah);
                if (this.pendingFilter) params.set('pending_filter', this.pendingFilter);
                const r = await apiFetch('/api/monitoring/pengawasan?' + params.toString());
                const d = await r.json();
                if (d.success) {
                    this.rows = d.data;
                    this.summary = d.meta.summary;
                    this.currentPage = d.meta.current_page;
                    this.lastPage = d.meta.last_page;
                }
            } catch (e) {
                console.error('Pengawasan load error:', e);
            } finally {
                this.loading = false;
            }
        },

        goTo(page) {
            if (page < 1 || page > this.lastPage) return;
            this.currentPage = page;
            this.load();
        },

        // ── Konsultasi Warning ──
        async loadKonsultWarning() {
            this.konsultWarning.loading = true;
            try {
                const params = new URLSearchParams({
                    start_date: this.konsultStart,
                    end_date: this.konsultEnd,
                    page: this.konsultWarning.currentPage,
                    per_page: 50
                });
                if (this.wilayah) params.set('wilayah', this.wilayah);
                const r = await apiFetch('/api/monitoring/pengawasan/konsultasi-warning?' + params.toString());
                const d = await r.json();
                if (d.success) {
                    this.konsultWarning.rows = d.data;
                    this.konsultWarning.summary = d.meta;
                    this.konsultWarning.currentPage = d.meta.current_page;
                    this.konsultWarning.lastPage = d.meta.last_page;
                }
            } catch (e) {
                console.error('Konsultasi warning error:', e);
            } finally {
                this.konsultWarning.loading = false;
            }
        },

        konsultWarningGoTo(page) {
            if (page < 1 || page > this.konsultWarning.lastPage) return;
            this.konsultWarning.currentPage = page;
            this.loadKonsultWarning();
        },

        // ── Konsultasi Selesai ──
        async loadKonsultSelesai() {
            this.konsultSelesai.loading = true;
            try {
                const params = new URLSearchParams({
                    start_date: this.konsultStart,
                    end_date: this.konsultEnd,
                    page: this.konsultSelesai.currentPage,
                    per_page: 50
                });
                if (this.wilayah) params.set('wilayah', this.wilayah);
                const r = await apiFetch('/api/monitoring/pengawasan/konsultasi-selesai?' + params.toString());
                const d = await r.json();
                if (d.success) {
                    this.konsultSelesai.rows = d.data;
                    this.konsultSelesai.summary = d.meta;
                    this.konsultSelesai.currentPage = d.meta.current_page;
                    this.konsultSelesai.lastPage = d.meta.last_page;
                }
            } catch (e) {
                console.error('Konsultasi selesai error:', e);
            } finally {
                this.konsultSelesai.loading = false;
            }
        },

        konsultSelesaiGoTo(page) {
            if (page < 1 || page > this.konsultSelesai.lastPage) return;
            this.konsultSelesai.currentPage = page;
            this.loadKonsultSelesai();
        },

        openChatDocumentation(row) {
            if (!row.contact_number) return;
            window.location.href = '/chat?contact=' + encodeURIComponent(row.contact_number);
        },
    };
}
</script>
@endpush
