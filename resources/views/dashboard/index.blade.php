@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
<div x-data="dashboard()" x-init="init()">

    {{-- ── Header & Period Filter ──────────────────────────────── --}}
    <div class="page-header">
        <div class="page-header-left">
            <h1>Dashboard Layanan PST</h1>
            <p>Monitoring real-time operasional dan analitik kecerdasan buatan.</p>
        </div>
        <div class="flex items-center gap-3 flex-wrap justify-end">
            <div class="text-[11px] font-semibold text-ink-subtle bg-white/70 border border-border rounded-xl px-3 py-2">
                Update: <span x-text="lastUpdated || '-'"></span>
                <span class="ml-2" :class="queueOnline ? 'text-green-600' : 'text-amber-600'" x-text="queueOnline ? 'Queue aktif' : 'Queue belum terdeteksi'"></span>
            </div>
            <button @click="regenerateSummary()" class="btn btn-outline btn-sm" :disabled="summaryRefreshing">
                <span x-show="!summaryRefreshing">Regenerate Ringkasan</span>
                <span x-show="summaryRefreshing">Memproses...</span>
            </button>
        <div class="period-tabs">
            <button @click="changePeriod('harian')"
                    :class="period === 'harian' ? 'active' : ''"
                    class="period-tab">Hari Ini</button>
            <button @click="changePeriod('mingguan')"
                    :class="period === 'mingguan' ? 'active' : ''"
                    class="period-tab">Minggu Ini</button>
            <button @click="changePeriod('bulanan')"
                    :class="period === 'bulanan' ? 'active' : ''"
                    class="period-tab">Bulan Ini</button>
            <button @click="changePeriod('tahunan')"
                    :class="period === 'tahunan' ? 'active' : ''"
                    class="period-tab">Tahun Ini</button>
        </div>
        </div>
    </div>

    {{-- ── Stat Cards — Pesan & Kontak --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-5 mb-4 sm:mb-6">

        {{-- Total Pesan --}}
        <div class="stat-card">
            <div class="flex items-start justify-between mb-4">
                <div class="w-12 h-12 rounded-2xl bg-blue-500/10 flex items-center justify-center text-blue-600">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                    </svg>
                </div>
                <span class="text-[10px] font-bold px-2.5 py-1 rounded-lg shadow-sm"
                      :class="diffClass(stats.current.messages, stats.previous.messages)">
                    <span x-text="diffLabel(stats.current.messages, stats.previous.messages)"></span>
                </span>
            </div>
            <div x-show="!loading">
                <div class="text-3xl font-bold text-ink tracking-tight" x-text="fmtNum(stats.current.messages)">—</div>
                <div class="text-xs font-bold text-ink-muted mt-1 uppercase tracking-wider">Pesan Masuk</div>
                <div class="text-[10px] font-medium text-ink-subtle mt-2 flex items-center gap-1.5">
                    <span x-text="stats.compareLabel"></span>
                    <span class="px-1.5 py-0.5 rounded bg-bps-soft text-bps font-bold" x-text="fmtNum(stats.previous.messages)">—</span>
                </div>
            </div>
            <div x-show="loading" class="space-y-2 mt-2">
                <div class="skeleton skeleton-text" style="width:5rem;height:2rem"></div>
                <div class="skeleton skeleton-text" style="width:6rem"></div>
            </div>
        </div>

        {{-- Total Kontak --}}
        <div class="stat-card">
            <div class="flex items-start justify-between mb-4">
                <div class="w-12 h-12 rounded-2xl bg-green-500/10 flex items-center justify-center text-green-600">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </div>
                <span class="text-[10px] font-bold px-2.5 py-1 rounded-lg shadow-sm"
                      :class="diffClass(stats.current.contacts, stats.previous.contacts)">
                    <span x-text="diffLabel(stats.current.contacts, stats.previous.contacts)"></span>
                </span>
            </div>
            <div x-show="!loading">
                <div class="text-3xl font-bold text-ink tracking-tight" x-text="fmtNum(stats.current.contacts)">—</div>
                <div class="text-xs font-bold text-ink-muted mt-1 uppercase tracking-wider">Kontak Baru</div>
                <div class="text-[10px] font-medium text-ink-subtle mt-2 flex items-center gap-1.5">
                    <span x-text="stats.compareLabel"></span>
                    <span class="px-1.5 py-0.5 rounded bg-bps-soft text-bps font-bold" x-text="fmtNum(stats.previous.contacts)">—</span>
                </div>
            </div>
            <div x-show="loading" class="space-y-2 mt-2">
                <div class="skeleton skeleton-text" style="width:5rem;height:2rem"></div>
                <div class="skeleton skeleton-text" style="width:6rem"></div>
            </div>
        </div>

    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 mb-4 sm:mb-6">
        {{-- -- Grafik Volume --}}
        <div class="card p-4 sm:p-6">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h3 class="font-bold text-ink tracking-tight text-base">Grafik Volume Layanan</h3>
                    <p class="text-[11px] font-medium text-ink-subtle mt-1 uppercase tracking-wider" x-text="'Periode: ' + period"></p>
                </div>
            </div>
            <div class="relative" style="height:280px">
                <div id="volumeChart" class="cortex-chart-host"
                     x-bind:class="chartLoading ? 'opacity-0' : 'opacity-100'"
                     style="transition: opacity 0.2s;min-height:240px">
                </div>
                <div x-show="chartLoading" class="absolute inset-0 skeleton rounded-xl"></div>
                <div x-show="!chartLoading && !hasVolumeData"
                     class="absolute inset-0 flex flex-col items-center justify-center"
                     style="opacity:.4">
                    <div class="text-3xl mb-2">Chart</div>
                    <p class="text-sm text-ink-subtle">Belum ada data untuk periode ini</p>
                </div>
            </div>
        </div>

        {{-- -- Distribusi Sentimen --}}
        <div class="card p-4 sm:p-6 flex flex-col">
            <h3 class="font-bold text-ink tracking-tight text-sm sm:text-base mb-3 sm:mb-4">Distribusi Sentimen</h3>
            <div class="flex items-center justify-center" style="height:190px;position:relative">
                <div id="sentimentChart" class="cortex-chart-host" style="width:190px;height:190px;flex-shrink:0;display:block"></div>
                <div x-show="!hasSentimentData && !loading" class="absolute inset-0 flex flex-col items-center justify-center" style="opacity:.4">
                <svg viewBox="0 0 80 80" width="80" height="80">
                    <circle cx="40" cy="40" r="28" fill="none" stroke="#e2e8f0" stroke-width="14"/>
                </svg>
                    <p class="text-xs text-ink-subtle mt-2">Belum ada data</p>
                </div>
            </div>
            <div id="sentiment-legend" class="mt-3 mb-4"></div>
            <div class="grid grid-cols-3 gap-3 border-t border-hairline pt-4 mt-auto">
                <div class="text-center"><div class="text-2xl font-bold text-success" x-text="fmtNum(stats.sentiments.positif)">0</div><div class="text-[10px] font-bold text-ink-subtle uppercase tracking-wider mt-1">Positif</div></div>
                <div class="text-center"><div class="text-2xl font-bold text-ink-subtle" x-text="fmtNum(stats.sentiments.netral)">0</div><div class="text-[10px] font-bold text-ink-subtle uppercase tracking-wider mt-1">Netral</div></div>
                <div class="text-center"><div class="text-2xl font-bold text-danger" x-text="fmtNum(stats.sentiments.negatif)">0</div><div class="text-[10px] font-bold text-ink-subtle uppercase tracking-wider mt-1">Negatif</div></div>
            </div>
        </div>
    </div>

    {{-- ── Trending Topik & Evaluasi AI ──────────────────── --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6">

        {{-- Trending Topik --}}
        <div class="card p-6">
            <div class="flex items-center justify-between mb-5 pb-4 border-b border-hairline">
                <div>
                    <h3 class="font-bold text-ink tracking-tight text-base">Trending Topik</h3>
                    <p class="text-[11px] font-medium text-ink-subtle mt-1 uppercase tracking-wider">Klaster Pertanyaan Masyarakat</p>
                </div>
                <div class="flex items-center gap-2">
                    {{-- Tombol refresh data --}}
                    <button @click="loadTrending()"
                            :disabled="trendingLoading"
                            title="Refresh data topik"
                            class="btn btn-white btn-sm px-2.5">
                        <svg :class="trendingLoading ? 'animate-spin' : ''"
                             class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                    </button>
                    {{-- Tombol analisis AI --}}
                    <button @click="runTrendingAnalysis()"
                            :disabled="analyzingTrending"
                            class="btn btn-primary btn-sm">
                        <span x-show="!analyzingTrending" class="flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                            Analisis AI
                        </span>
                        <span x-show="analyzingTrending" class="flex items-center gap-2">
                            <span class="spinner spinner-sm"
                                  style="border-color:rgba(255,255,255,.25);border-top-color:#fff"></span>
                            Menganalisis...
                        </span>
                    </button>
                </div>
            </div>

            {{-- Skeleton loading --}}
            <div x-show="trendingLoading" class="space-y-3">
                <div class="skeleton" style="height:60px;border-radius:12px"></div>
                <div class="skeleton" style="height:60px;border-radius:12px"></div>
                <div class="skeleton" style="height:60px;border-radius:12px"></div>
            </div>

            <div x-show="!trendingLoading" class="space-y-3 max-h-80 overflow-y-auto pr-1 custom-scrollbar">
                <template x-if="trending.length === 0">
                    <div class="text-center py-16" style="opacity:.45">
                        <div class="text-4xl mb-3">🗂️</div>
                        <p class="text-sm font-bold text-ink">Belum ada topik</p>
                        <p class="text-xs text-ink-subtle mt-1">Klik "Analisis AI" untuk memulai.</p>
                    </div>
                </template>
                <template x-for="(cluster, idx) in trending.slice(0, 6)" :key="cluster.id || idx">
                    <div class="p-4 rounded-xl border border-border transition-all"
                         style="background:var(--surface-2)"
                         onmouseover="this.style.borderColor='var(--brand)'"
                         onmouseout="this.style.borderColor='var(--border)'">
                        <div class="flex items-start justify-between gap-3 mb-2">
                            <span class="font-semibold text-ink text-xs leading-snug" x-text="cluster.question_cluster"></span>
                            <span class="badge badge-brand flex-shrink-0" x-text="cluster.frequency + 'x'"></span>
                        </div>
                        <template x-if="cluster.sample_questions && cluster.sample_questions.length">
                            <ul class="space-y-1 mt-1">
                                <template x-for="q in cluster.sample_questions.slice(0, 2)" :key="q">
                                    <li class="text-[11px] text-ink-muted flex items-start gap-1.5 italic">
                                        <span style="color:var(--brand)" class="font-bold mt-0.5 flex-shrink-0">•</span>
                                        <span x-text="q"></span>
                                    </li>
                                </template>
                            </ul>
                        </template>
                    </div>
                </template>
            </div>
        </div>

        {{-- Evaluasi AI --}}
        <div class="card p-6 flex flex-col">
            <div class="flex items-center justify-between mb-5 pb-4 border-b border-hairline">
                <div>
                    <h3 class="font-bold text-ink tracking-tight text-base">Evaluasi AI</h3>
                    <p class="text-[11px] font-medium text-ink-subtle mt-1 uppercase tracking-wider">Analisis Kualitas Layanan</p>
                </div>
                <button @click="loadAiAnalysis(true)"
                        :disabled="aiLoading"
                        class="btn btn-outline btn-sm">
                    <span x-show="!aiLoading" class="flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                        </svg>
                        Evaluasi Baru
                    </span>
                    <span x-show="aiLoading" class="flex items-center gap-2">
                        <span class="spinner spinner-sm"></span>
                        Memproses...
                    </span>
                </button>
            </div>

            {{-- Skeleton loading --}}
            <div x-show="aiLoading" class="space-y-2.5 flex-1">
                <div class="skeleton skeleton-text" style="width:100%"></div>
                <div class="skeleton skeleton-text" style="width:85%"></div>
                <div class="skeleton skeleton-text" style="width:92%"></div>
                <div class="skeleton skeleton-text" style="width:78%"></div>
                <div class="skeleton skeleton-text" style="width:95%"></div>
                <div class="skeleton skeleton-text" style="width:70%"></div>
            </div>

            <div x-show="!aiLoading" class="flex-1 overflow-y-auto max-h-80 pr-1 custom-scrollbar">
                <div class="rounded-xl p-4 text-xs leading-relaxed"
                     style="background:var(--surface-2);border:1px solid var(--border-light)"
                     x-html="renderMarkdown(aiSummary)">
                </div>
            </div>
        </div>
    </div>

</div>{{-- end x-data dashboard() --}}
@endsection

@push('scripts')
<script>
function dashboard() {
    let isReloading = false;

    // ── Cache key helpers ──────────────────────────────────────
    const CACHE_KEY = (k, p) => `dash_${k}_${p}`;
    const cacheGet  = k => { try { const v = sessionStorage.getItem(k); return v ? JSON.parse(v) : null; } catch(e){ return null; } };
    const cacheSet  = (k, v) => { try { sessionStorage.setItem(k, JSON.stringify(v)); } catch(e){} };

    return {
        loading: true,
        chartLoading: false,
        aiLoading: false,
        trendingLoading: false,
        analyzingTrending: false,
        hasVolumeData: false,
        hasSentimentData: false,
        summaryRefreshing: false,
        queueOnline: false,
        lastUpdated: '',
        
        period: 'bulanan',
        userWilayah: '{{ auth()->user()->wilayah }}',
        userLevel:   '{{ auth()->user()->level }}',
        selectedWilayah: 'Semua Wilayah',

        stats: {
            period: 'bulanan',
            compareLabel: 'Bulan Lalu',
            current: { messages:0, contacts:0 },
            previous: { messages:0, contacts:0 },
            sentiments: { positif:0, netral:0, negatif:0 },
            regions: []
        },

        trending:  [],
        aiSummary: '',
        get maxRegion() {
            if (!this.stats.regions?.length) return 1;
            return Math.max(...this.stats.regions.map(r => r.count), 1);
        },

        async init() {
            // ── Stale-while-revalidate: tampilkan cache dulu, lalu refresh ──
            this.loadFromCache();

            // Background fresh load
            this.parallelLoad();
            this.checkQueueStatus();

        },

        // Tampilkan data tersimpan (cache) langsung tanpa loading
        loadFromCache() {
            const cached = cacheGet(CACHE_KEY('stats', this.period));
            if (cached) {
                this.stats   = cached;
                this.loading = false;
                this.$nextTick(() => requestAnimationFrame(() => this.renderSentimentChart()));
            }
            const cachedTrending = cacheGet('dash_trending');
            if (cachedTrending) {
                this.trending          = cachedTrending;
                this.trendingLoading   = false;
            }
            const cachedAI = cacheGet('dash_ai_v2_' + this.period + '_' + this.selectedWilayah);
            if (cachedAI) {
                this.aiSummary = cachedAI;
                this.aiLoading = false;
            }
            const cachedChart = cacheGet(CACHE_KEY('chart', this.period));
            if (cachedChart) {
                this.chartLoading = false;
                this.$nextTick(() => requestAnimationFrame(() => this.renderVolumeChart(cachedChart)));
            }
        },

        async apiFetchTimeout(url, options = {}) {
            const controller = new AbortController();
            const id = setTimeout(() => controller.abort(), 20000);
            try {
                return await apiFetch(url, { ...options, signal: controller.signal });
            } finally {
                clearTimeout(id);
            }
        },

        async parallelLoad() {
            if (isReloading) return;
            isReloading = true;
            try {
                await Promise.allSettled([
                    this.loadStats(),
                    this.loadChart(),
                    this.loadTrending(),
                    this.loadAiAnalysis(),
                ]);
            } finally {
                isReloading = false;
            }
        },

        async loadStats() {
            // Tampilkan cached dulu (sudah dilakukan di loadFromCache)
            this.loading = true;
            try {
                const r    = await this.apiFetchTimeout(`/api/dashboard/stats?period=${this.period}`);
                const data = await r.json();
                this.stats = data;
                this.lastUpdated = new Date().toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
                cacheSet(CACHE_KEY('stats', this.period), data);
            } catch (e) {
                if (e.name !== 'AbortError') toast('Gagal memuat statistik', 'error');
            } finally {
                this.loading = false;
                await window.whenChartReady?.();
                this.$nextTick(() => requestAnimationFrame(() => this.renderSentimentChart()));
            }
        },

        async loadChart() {
            this.chartLoading = true;
            try {
                const r    = await this.apiFetchTimeout(`/api/dashboard/chart?period=${this.period}`);
                const data = await r.json();
                const rows = Array.isArray(data) ? data : [];
                cacheSet(CACHE_KEY('chart', this.period), rows);
                await window.whenChartReady?.();
                this.$nextTick(() => requestAnimationFrame(() => this.renderVolumeChart(rows)));
            } catch (e) {
                if (e.name !== 'AbortError') toast('Gagal memuat grafik', 'error');
            } finally {
                this.chartLoading = false;
            }
        },

        async loadTrending() {
            this.trendingLoading = true;
            try {
                const r = await this.apiFetchTimeout('/api/analisis/faq');
                const d = await r.json();
                const list = Array.isArray(d) ? d : (d.clusters || d.data || []);
                this.trending = list;
                cacheSet('dash_trending', list);
            } catch (e) {
                if (e.name !== 'AbortError') toast('Gagal memuat trending topik', 'error');
            } finally {
                this.trendingLoading = false;
            }
        },

        async runTrendingAnalysis() {
            this.analyzingTrending = true;
            try {
                const r = await this.apiFetchTimeout('/api/analisis/faq/cluster', { method: 'POST' });
                const d = await r.json();
                if (d.success) {
                    toast(`Analisis selesai: ${d.saved_count || d.count || 0} cluster ditemukan`, 'success');
                    await this.loadTrending();
                } else {
                    toast(d.error || 'Gagal menjalankan analisis AI', 'error', 8000);
                }
            } catch (e) {
                if (e.name !== 'AbortError') toast('Gagal memproses AI Agent', 'error');
            } finally {
                this.analyzingTrending = false;
            }
        },

        async checkQueueStatus() {
            try {
                const r = await this.apiFetchTimeout('/api/system/queue-status');
                const d = await r.json();
                this.queueOnline = !!d.queue_ready;
            } catch (e) { this.queueOnline = false; }
        },

        async regenerateSummary() {
            this.summaryRefreshing = true;
            try {
                await this.apiFetchTimeout('/api/system/refresh-daily-stats', { method: 'POST' });
                await this.parallelLoad();
                toast('Ringkasan harian diperbarui', 'success');
            } catch (e) {
                toast('Gagal regenerate ringkasan', 'error');
            } finally {
                this.summaryRefreshing = false;
            }
        },

        async loadAiAnalysis(regenerate = false) {
            const cachedKey = 'dash_ai_v2_' + this.period + '_' + this.selectedWilayah;
            const hasCache = !!cacheGet(cachedKey);
            if (!hasCache || regenerate) {
                this.aiLoading = true;
            }
            try {
                const r = await this.apiFetchTimeout('/api/dashboard/ai-analysis', {
                    method: 'POST',
                    body: JSON.stringify({ period: this.period, regenerate, wilayah: this.selectedWilayah })
                });
                const d = await r.json();
                if (d && typeof d.analysis === 'string' && d.analysis.trim()) {
                    this.aiSummary = d.analysis;
                    if (!regenerate) cacheSet(cachedKey, d.analysis);
                } else if (d && d.analysis) {
                    this.aiSummary = d.analysis;
                } else if (d && d.message) {
                    toast(d.message, 'warning');
                    if (hasCache) {
                        this.aiSummary = cacheGet(cachedKey);
                    }
                }
            } catch (e) {
                if (e.name !== 'AbortError') {
                    toast('Gagal memuat evaluasi AI, coba lagi', 'warning');
                }
            } finally {
                this.aiLoading = false;
            }
        },

        // ── Charts ─────────────────────────────────────────────────
        renderVolumeChart(data) {
            const charts = window.cortexCharts;
            if (!charts) { console.warn('[dashboard] cortexCharts not ready yet'); return; }
            this.hasVolumeData = Array.isArray(data) && data.length > 0;
            if (!this.hasVolumeData) { charts.destroy('volumeChart'); return; }
            const el = document.getElementById('volumeChart');
            if (!el || el.offsetParent === null) {
                console.warn('[dashboard] volumeChart element hidden or missing, retrying...');
                this.$nextTick(() => requestAnimationFrame(() => this.renderVolumeChart(data)));
                return;
            }
            charts.barChart('volumeChart', {
                labels: data.map(d => d.label),
                values: data.map(d => Number(d.messages) || 0),
                color: '#3c50e0', height: 208,
            });
        },

        renderSentimentChart() {
            const charts = window.cortexCharts;
            if (!charts) { console.warn('[dashboard] cortexCharts not ready yet'); return; }

            const positif = Number(this.stats.sentiments?.positif) || 0;
            const netral  = Number(this.stats.sentiments?.netral)  || 0;
            const negatif = Number(this.stats.sentiments?.negatif) || 0;
            const total   = positif + netral + negatif;

            this.hasSentimentData = total > 0;

            const el = document.getElementById('sentimentChart');
            if (!el) return;

            if (!this.hasSentimentData) {
                // Tampilkan placeholder cincin kosong
                el.innerHTML = `<svg viewBox="0 0 160 160" width="160" height="160">
                    <circle cx="80" cy="80" r="56" fill="none" stroke="#e2e8f0" stroke-width="22"/>
                    <text x="80" y="86" text-anchor="middle" font-size="11" fill="#94a3b8">Belum ada data</text>
                </svg>`;
                return;
            }

            charts.doughnutChart('sentimentChart', {
                height: 180,
                segments: [
                    { label: 'Positif', value: positif, color: '#22c55e' },
                    { label: 'Netral',  value: netral,  color: '#94a3b8' },
                    { label: 'Negatif', value: negatif, color: '#ef4444' },
                ],
            });

            // Tambahkan legend warna di bawah chart
            this.$nextTick(() => {
                const legend = document.getElementById('sentiment-legend');
                if (legend) {
                    const pct = v => total > 0 ? Math.round(v / total * 100) : 0;
                    legend.innerHTML = `
                        <div class="flex justify-center gap-4 mt-2 flex-wrap">
                            <span class="flex items-center gap-1.5 text-xs font-semibold" style="color:#22c55e">
                                <span style="width:10px;height:10px;border-radius:50%;background:#22c55e;display:inline-block"></span>
                                Positif ${pct(positif)}%
                            </span>
                            <span class="flex items-center gap-1.5 text-xs font-semibold" style="color:#64748b">
                                <span style="width:10px;height:10px;border-radius:50%;background:#94a3b8;display:inline-block"></span>
                                Netral ${pct(netral)}%
                            </span>
                            <span class="flex items-center gap-1.5 text-xs font-semibold" style="color:#ef4444">
                                <span style="width:10px;height:10px;border-radius:50%;background:#ef4444;display:inline-block"></span>
                                Negatif ${pct(negatif)}%
                            </span>
                        </div>`;
                }
            });
        },

        changePeriod(p) {
            this.period = p;
            this.loadFromCache();
            this.parallelLoad();
        },

        diffClass(current, previous) {
            if (current > previous) return 'bg-green-100 text-green-700';
            if (current < previous) return 'bg-red-100 text-red-600';
            return 'bg-slate-100 text-slate-500';
        },

        diffLabel(current, previous) {
            const diff = current - previous;
            if (diff === 0) return '= 0';
            return diff > 0 ? `▲ ${diff}` : `▼ ${Math.abs(diff)}`;
        },

        renderMarkdown(md) {
            if (!md) return '<p style="color:#94a3b8;font-size:13px">Klik "Evaluasi Baru" untuk menghasilkan ringkasan kualitas interaksi.</p>';

            var iconMap = {
                'Ringkasan Layanan': '📊',
                'Analisis Sentimen': '😊',
                'Pertanyaan Terbanyak': '❓',
                'Percakapan Terbaru': '💬',
                'Status Provider AI': '🤖',
                'Rekomendasi Layanan': '✅'
            };

            var html = md
                .replace(/^### (.*)$/gm, function(match, title) {
                    var icon = iconMap[title] || '';
                    return '<h4 style="font-weight:700;font-size:13px;color:#1c2434;background:#f1f4f9;margin:14px 0 8px;padding:6px 10px;border-radius:6px">' + icon + ' ' + title + '</h4>';
                })
                .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');

            html = html.replace(/((?:^- .*(?:\n|$)){1,})/gm, function(m) {
                var items = m.replace(/^- (.*)$/gm, '<li style="font-size:12px;color:#475569;margin-bottom:3px;line-height:1.5">$1</li>');
                return '<ul style="margin:4px 0 8px;padding-left:20px">' + items + '</ul>';
            });

            html = html.replace(/\n{2,}/g, '<br>');
            html = html.replace(/\n/g, '');

            return html;
        },

        fmtNum: n => window.fmtNum(n)
    };
}
</script>
@endpush
