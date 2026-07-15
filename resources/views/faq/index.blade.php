@extends('layouts.app')
@section('title', 'Pertanyaan Berulang')

@section('content')
<div x-data="faqPage()" x-init="init()">

    <div class="doc-top-bar">
        <h1>❓ Pertanyaan Berulang (FAQ)</h1>
        <p class="text-sm text-slate-500">Topik yang sering ditanyakan — dari template terpakai & analisis AI</p>
        <div class="doc-filter-row mt-3">
            <button type="button" @click="runClustering()" :disabled="clustering" class="btn btn-primary">
                <span x-show="!clustering">🤖 Jalankan Analisis AI</span>
                <span x-show="clustering">Menganalisis...</span>
            </button>
            <button type="button" @click="load()" class="btn btn-outline">🔄 Refresh</button>
        </div>
    </div>

    <div class="ai-badge-panel">
        <span class="text-2xl">🤖</span>
        <div>
            <strong>Deteksi Pertanyaan Berulang</strong>
            <small>Menggabungkan hit template auto-reply dan cluster AI dari pesan masuk terbaru</small>
        </div>
    </div>

    <div class="faq-stat-grid" x-show="!loading">
        <div class="faq-stat-box">
            <div class="faq-stat-number" x-text="stats.total_faq">0</div>
            <div class="faq-stat-label">Total FAQ Terdeteksi</div>
        </div>
        <div class="faq-stat-box">
            <div class="faq-stat-number" x-text="fmtNum(stats.total_similar)">0</div>
            <div class="faq-stat-label">Total Frekuensi / Hit</div>
        </div>
        <div class="faq-stat-box">
            <div class="faq-stat-number" x-text="stats.accuracy_percent + '%'">0%</div>
            <div class="faq-stat-label">Template Terpakai</div>
        </div>
    </div>

    <div class="doc-chat-list">
        <template x-if="loading">
            <div class="py-12 text-center"><div class="spinner mx-auto"></div></div>
        </template>

        <template x-if="!loading && items.length === 0">
            <div class="py-14 text-center text-slate-500">
                <p class="font-medium">Belum ada data FAQ</p>
                <p class="text-sm mt-1">Jalankan analisis AI atau gunakan auto-reply agar hit_count terisi</p>
            </div>
        </template>

        <template x-for="item in items" :key="item.id + item.source">
            <div class="faq-item-card">
                <div class="faq-item-header">
                    <div class="font-semibold text-slate-800 text-base leading-snug" x-text="item.question"></div>
                    <div class="faq-frequency" x-text="'🔥 ' + item.frequency + ' kali'"></div>
                </div>
                <div class="faq-answer-box">
                    <strong>Jawaban:</strong>
                    <span x-text="' ' + item.answer"></span>
                </div>
                <div class="doc-tags">
                    <span class="doc-tag doc-tag-category" x-text="item.category"></span>
                    <span class="doc-tag doc-tag-ai" x-text="item.source === 'template' ? '📋 Dari Template' : '🤖 AI Grouped'"></span>
                    <span class="doc-tag doc-tag-manual" x-text="'📅 ' + (item.period || '-')"></span>
                </div>
                <div class="flex flex-wrap gap-2 mt-3">
                    <button type="button" class="btn btn-primary btn-sm" @click="useAsTemplate(item)">
                        Gunakan sebagai Template Respon
                    </button>
                    <button type="button" class="btn btn-outline btn-sm" @click="viewVariations(item)">
                        Lihat Variasi Pertanyaan
                    </button>
                </div>
            </div>
        </template>
    </div>
</div>
@endsection

@push('scripts')
<script>
function faqPage() {
    return {
        loading: true,
        clustering: false,
        items: [],
        stats: { total_faq: 0, total_similar: 0, accuracy_percent: 0 },

        async init() {
            await this.load();
        },

        async load() {
            this.loading = true;
            try {
                const r = await apiFetch('/api/faq');
                const d = await r.json();
                this.items = d.items || [];
                this.stats = {
                    total_faq: d.total_faq || 0,
                    total_similar: d.total_similar || 0,
                    accuracy_percent: d.accuracy_percent || 0,
                };
            } catch (e) {
                toast('Gagal memuat FAQ', 'error');
            } finally {
                this.loading = false;
            }
        },

        async runClustering() {
            this.clustering = true;
            try {
                const r = await apiFetch('/api/analisis/faq/cluster', { method: 'POST' });
                const d = await r.json();
                if (d.success) {
                    toast('Analisis AI selesai — ' + (d.count || 0) + ' cluster', 'success');
                    await this.load();
                } else {
                    toast(d.error || 'Analisis gagal', 'error');
                }
            } catch (e) {
                toast('Gagal menjalankan analisis', 'error');
            } finally {
                this.clustering = false;
            }
        },

        useAsTemplate(item) {
            const q = encodeURIComponent(item.question);
            const a = encodeURIComponent(item.answer);
            // Arahkan ke halaman analisis tab berulang (auto-reply route tidak ada)
            window.location.href = '/analisis?tab=berulang&prefill_q=' + q + '&prefill_a=' + a;
        },

        async viewVariations(item) {
            try {
                const r = await apiFetch(`/api/faq/${item.id}/variations?source=${item.source}`);
                const d = await r.json();
                const list = (d.samples || []).map((s, i) => (i + 1) + '. ' + s).join('\n');
                alert('Variasi pertanyaan:\n\n' + (list || '(belum ada sampel)'));
            } catch (e) {
                toast('Gagal memuat variasi', 'error');
            }
        },

        fmtNum: n => window.fmtNum(n),
    };
}
</script>
@endpush
