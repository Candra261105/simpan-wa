@extends('layouts.app')
@section('title', 'Data Explorer')

@section('content')
<div x-data="dataExplorer()" x-init="init()" class="space-y-4 sm:space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-slate-800">🔍 Data Explorer</h1>
            <p class="text-xs sm:text-sm text-slate-500">Jelajahi dan analisis data chat yang telah di-enrich oleh AI</p>
        </div>
        <div class="flex items-center gap-3">
            @include('partials.year-month-filter', ['onChange' => 'onPeriodChange()', 'showReload' => true])
            <div class="flex gap-2">
                <a :href="pdfUrl"
                   class="btn btn-sm text-xs"
                   :class="statsLoading ? 'btn-disabled' : 'btn-outline'">
                    📄 PDF
                </a>
                <button @click="activeTab = 'stats'" :class="activeTab === 'stats' ? 'btn-primary' : 'btn-outline'" class="btn btn-sm text-xs">
                    📊 Statistik
                </button>
                <button @click="activeTab = 'explore'" :class="activeTab === 'explore' ? 'btn-primary' : 'btn-outline'" class="btn btn-sm text-xs">
                    🔍 Cari
                </button>
            </div>
        </div>
    </div>

    {{-- Stats Overview --}}
    <div x-show="activeTab === 'stats'" x-cloak>
        <div x-show="!statsLoading" class="space-y-4">
            {{-- Big Numbers --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="card p-3 sm:p-4 text-center">
                    <div class="text-2xl sm:text-3xl font-bold font-display text-bps-600" x-text="fmt(stats.total_chats)">0</div>
                    <div class="text-[10px] sm:text-xs text-slate-500 mt-1">Total Chat</div>
                </div>
                <div class="card p-3 sm:p-4 text-center">
                    <div class="text-2xl sm:text-3xl font-bold font-display text-green-600" x-text="fmt(stats.with_intent)">0</div>
                    <div class="text-[10px] sm:text-xs text-slate-500 mt-1">Dengan Intent</div>
                </div>
                <div class="card p-3 sm:p-4 text-center">
                    <div class="text-2xl sm:text-3xl font-bold font-display text-amber-500" x-text="fmt(stats.with_urgency)">0</div>
                    <div class="text-[10px] sm:text-xs text-slate-500 mt-1">Dengan Urgensi</div>
                </div>
                <div class="card p-3 sm:p-4 text-center">
                    <div class="text-2xl sm:text-3xl font-bold font-display text-purple-500" x-text="fmt(stats.with_entities)">0</div>
                    <div class="text-[10px] sm:text-xs text-slate-500 mt-1">Dengan Entitas</div>
                </div>
            </div>

            {{-- Distribution Charts --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
                {{-- Intent --}}
                <div class="card p-3 sm:p-4">
                    <h3 class="font-bold text-slate-700 text-xs sm:text-sm mb-3">📋 Per Intent</h3>
                    <div class="space-y-1.5">
                        <template x-for="(count, intent) in stats.intents" :key="intent">
                            <div x-show="intent !== 'lainnya'" class="flex items-center justify-between gap-2">
                                <span class="text-[10px] sm:text-xs text-slate-600 truncate" x-text="intent.replace(/_/g, ' ')"></span>
                                <div class="flex items-center gap-2 flex-1">
                                    <div class="flex-1 h-1.5 sm:h-2 bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full bg-bps-500 rounded-full transition-all" :style="'width: ' + (count / maxIntent * 100) + '%'"></div>
                                    </div>
                                    <span class="text-[10px] sm:text-xs font-bold text-slate-700 w-8 text-right" x-text="count"></span>
                                </div>
                            </div>
                        </template>
                        <template x-if="Object.keys(stats.intents || {}).length === 0">
                            <p class="text-xs text-slate-400">Belum ada data intent</p>
                        </template>
                    </div>
                </div>

                {{-- Sentiment --}}
                <div class="card p-3 sm:p-4">
                    <h3 class="font-bold text-slate-700 text-xs sm:text-sm mb-3">😊 Per Sentimen</h3>
                    <div class="space-y-1.5">
                        <template x-for="(count, sent) in stats.sentiments" :key="sent">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] sm:text-xs" :class="sent === 'positif' ? 'text-green-600' : sent === 'negatif' ? 'text-red-500' : 'text-slate-500'" x-text="sent"></span>
                                <div class="flex items-center gap-2 flex-1">
                                    <div class="flex-1 h-1.5 sm:h-2 bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full transition-all" :class="sent === 'positif' ? 'bg-green-500' : sent === 'negatif' ? 'bg-red-500' : 'bg-slate-400'" :style="'width: ' + (count / maxSent * 100) + '%'"></div>
                                    </div>
                                    <span class="text-[10px] sm:text-xs font-bold text-slate-700 w-8 text-right" x-text="count"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Urgency --}}
                <div class="card p-3 sm:p-4">
                    <h3 class="font-bold text-slate-700 text-xs sm:text-sm mb-3">⚡ Per Urgensi</h3>
                    <div class="space-y-1.5">
                        <template x-for="(count, urg) in stats.urgencies" :key="urg">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] sm:text-xs" :class="urg === 'tinggi' ? 'text-red-600' : urg === 'sedang' ? 'text-amber-500' : 'text-slate-500'" x-text="urg"></span>
                                <span class="text-[10px] sm:text-xs font-bold text-slate-700" x-text="count"></span>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- By Wilayah --}}
                <div class="card p-3 sm:p-4 sm:col-span-2 lg:col-span-3">
                    <h3 class="font-bold text-slate-700 text-xs sm:text-sm mb-3">🌍 Per Wilayah</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2">
                        <template x-for="(count, w) in stats.by_wilayah" :key="w">
                            <div class="flex items-center justify-between p-2 bg-slate-50 rounded-lg">
                                <span class="text-[10px] sm:text-xs text-slate-700 truncate" x-text="w.replace('BPS ', '')"></span>
                                <span class="text-[10px] sm:text-xs font-bold text-bps-600" x-text="count + ' chat'"></span>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Topik per Intent --}}
                <div class="card p-3 sm:p-4 sm:col-span-2 lg:col-span-3">
                    <h3 class="font-bold text-slate-700 text-xs sm:text-sm mb-3">🎯 Topik Terpopuler per Intent</h3>
                    <div x-show="Object.keys(stats.top_tags_by_intent || {}).length > 0">
                        <template x-for="(rows, intent) in groupByIntent(stats.top_tags_by_intent || [])" :key="intent">
                            <div x-show="intent !== 'lainnya'" class="mb-3">
                                <h4 class="text-xs font-semibold text-purple-700 mb-1.5" x-text="intent.replace(/_/g, ' ')"></h4>
                                <div class="flex flex-wrap gap-1">
                                    <template x-for="(count, tag) in rows" :key="tag">
                                        <span @click="activeTab = 'explore'; filters.query = tag; filters.intent = intent; search()" class="px-2 py-0.5 rounded-full text-[9px] sm:text-[10px] font-medium bg-blue-50 text-blue-700 border border-blue-200 cursor-pointer hover:bg-blue-100 transition">
                                            <span x-text="tag"></span>
                                            <span class="ml-1 font-bold" x-text="count"></span>
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div x-show="Object.keys(stats.top_tags_by_intent || {}).length === 0">
                        <p class="text-xs text-slate-400">Belum ada data</p>
                    </div>
                </div>
            </div>
        </div>
        <div x-show="statsLoading" class="flex justify-center py-12">
            <div class="spinner"></div>
        </div>
    </div>

    {{-- Search / Explore --}}
    <div x-show="activeTab === 'explore'" x-cloak>
        {{-- Filter Bar --}}
        <div class="card p-3 sm:p-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3 mb-3">
                <div class="sm:col-span-2 lg:col-span-4">
                    <input type="text" x-model="filters.query" @input.debounce.500ms="search()"
                           placeholder="Cari kata kunci, nomor, atau nama..."
                           class="input text-sm w-full">
                </div>
                <select x-model="filters.intent" @change="search()" class="input text-xs sm:text-sm">
                    <option value="">Semua Intent</option>
                    <template x-for="i in intents" :key="i">
                        <option :value="i" x-text="i.replace(/_/g, ' ')"></option>
                    </template>
                </select>
                <select x-model="filters.sentiment" @change="search()" class="input text-xs sm:text-sm">
                    <option value="">Semua Sentimen</option>
                    <option value="positif">Positif</option>
                    <option value="netral">Netral</option>
                    <option value="negatif">Negatif</option>
                </select>
                <select x-model="filters.urgency" @change="search()" class="input text-xs sm:text-sm">
                    <option value="">Semua Urgensi</option>
                    <option value="rendah">Rendah</option>
                    <option value="sedang">Sedang</option>
                    <option value="tinggi">Tinggi</option>
                </select>
                <select x-model="filters.wilayah" @change="search()" class="input text-xs sm:text-sm">
                    <option value="">Semua Wilayah</option>
                    <template x-for="(count, w) in stats.by_wilayah" :key="w">
                        <option :value="w" x-text="w.replace('BPS ', '') + ' (' + count + ')'"></option>
                    </template>
                </select>
            </div>
                        <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-[10px] sm:text-xs text-slate-500" x-text="totalResults > 0 ? totalResults + ' hasil' : ''"></span>
                    <button @click="resetFilters()" class="text-[10px] sm:text-xs text-bps-600 hover:underline">Reset filter</button>
                </div>
                <div class="flex gap-2">
                    <button @click="enrichAll()" :disabled="enriching" class="btn btn-outline btn-sm text-xs">
                        <span x-text="enriching ? '⏳ Memproses...' : '🤖 Enrich AI'"></span>
                    </button>
                    <a :href="searchPdfUrl" class="btn btn-outline btn-sm text-xs">
                        📄 PDF
                    </a>
                    <a :href="searchExcelUrl" class="btn btn-outline btn-sm text-xs">
                        📊 Excel
                    </a>
                </div>
            </div>
        </div>

        {{-- Results --}}
        <div x-show="!searching" class="space-y-3">
            <template x-if="results.length === 0">
                <div class="card p-8 text-center">
                    <div class="text-4xl mb-3">🔍</div>
                    <p class="text-slate-500 font-medium">Gunakan filter atau kata kunci untuk mencari data</p>
                    <p class="text-xs text-slate-400 mt-1">AI telah mengelompokkan data berdasarkan intent, sentimen, urgensi, dan topik</p>
                </div>
            </template>

            <template x-for="chat in results" :key="chat.id">
                <div class="card p-3 sm:p-4 hover:shadow-md transition cursor-pointer"
                     @click="selected = selected === chat.id ? null : chat.id">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
                                <span class="text-[10px] sm:text-xs font-semibold text-bps-600" x-text="chat.contact_number"></span>
                                <span x-show="chat.contact_name" class="text-[10px] sm:text-xs text-slate-500" x-text="'(' + chat.contact_name + ')'"></span>
                                <span class="text-[9px] sm:text-[10px] text-slate-400" x-text="formatDate(chat.timestamp)"></span>
                            </div>
                            <div class="flex items-center gap-1 sm:gap-2 mt-1 flex-wrap">
                                <span class="px-1.5 sm:px-2 py-0.5 rounded text-[9px] sm:text-[10px] font-medium"
                                      :class="chat.sentiment === 'positif' ? 'bg-green-100 text-green-700' : chat.sentiment === 'negatif' ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-600'"
                                      x-text="chat.sentiment || '-'"></span>
                                <span x-show="chat.intent_category" class="px-1.5 sm:px-2 py-0.5 rounded bg-bps-50 text-bps-700 text-[9px] sm:text-[10px] font-medium"
                                      x-text="chat.intent_category.replace(/_/g, ' ')"></span>
                                <span x-show="chat.urgency_level" class="px-1.5 sm:px-2 py-0.5 rounded text-[9px] sm:text-[10px] font-medium"
                                      :class="chat.urgency_level === 'tinggi' ? 'bg-red-50 text-red-600' : chat.urgency_level === 'sedang' ? 'bg-amber-50 text-amber-600' : 'bg-slate-50 text-slate-500'"
                                      x-text="chat.urgency_level"></span>
                                <span class="text-[9px] sm:text-[10px] text-slate-400" x-text="chat.wilayah?.replace('BPS ', '')"></span>
                            </div>
                            <p class="text-xs sm:text-sm text-slate-700 mt-1.5 line-clamp-2" x-text="chat.transcription || chat.message"></p>
                        </div>
                    </div>

                    {{-- Expanded detail --}}
                    <div x-show="selected === chat.id" x-collapse class="mt-3 pt-3 border-t border-slate-100">
                        <div x-show="editingChatId !== chat.id" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <p class="text-[10px] font-semibold text-slate-400 uppercase mb-1">Intent</p>
                                <span class="text-xs font-medium text-purple-700" x-text="chat.intent_category?.replace(/_/g, ' ') || '-'"></span>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold text-slate-400 uppercase mb-1">Topik</p>
                                <div class="flex flex-wrap gap-1">
                                    <template x-for="tag in (chat.topic_tags || [])" :key="tag">
                                        <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[9px] sm:text-[10px]" x-text="tag"></span>
                                    </template>
                                    <span x-show="!(chat.topic_tags || []).length" class="text-xs text-slate-400">—</span>
                                </div>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold text-slate-400 uppercase mb-1">Tags</p>
                                <div class="flex flex-wrap gap-1">
                                    <template x-for="tag in chat.tags" :key="tag.id">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] sm:text-[10px]"
                                              :class="tag.tag_type === 'intent' ? 'bg-purple-50 text-purple-700' : tag.tag_type === 'location' ? 'bg-teal-50 text-teal-700' : 'bg-blue-50 text-blue-700'"
                                              x-text="tag.tag_value"></span>
                                    </template>
                                </div>
                            </div>
                            <div x-show="chat.extracted_entities" class="sm:col-span-2">
                                <p class="text-[10px] font-semibold text-slate-400 uppercase mb-1">Entitas</p>
                                <div class="text-xs text-slate-600" x-text="JSON.stringify(chat.extracted_entities, null, 2)"></div>
                            </div>
                        </div>

                        {{-- Edit form --}}
                        <div x-show="editingChatId === chat.id" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <p class="text-[10px] font-semibold text-slate-400 uppercase mb-1">Intent</p>
                                <select x-model="editForm.intent" class="input text-xs w-full">
                                    <option value="">—</option>
                                    <template x-for="i in intents" :key="i">
                                        <option :value="i" x-text="i.replace(/_/g, ' ')"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold text-slate-400 uppercase mb-1">Sentimen</p>
                                <select x-model="editForm.sentiment" class="input text-xs w-full">
                                    <option value="">—</option>
                                    <option value="positif">Positif</option>
                                    <option value="netral">Netral</option>
                                    <option value="negatif">Negatif</option>
                                </select>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold text-slate-400 uppercase mb-1">Urgensi</p>
                                <select x-model="editForm.urgency" class="input text-xs w-full">
                                    <option value="">—</option>
                                    <option value="rendah">Rendah</option>
                                    <option value="sedang">Sedang</option>
                                    <option value="tinggi">Tinggi</option>
                                </select>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold text-slate-400 uppercase mb-1">Topik Tags</p>
                                <input type="text" x-model="editForm.topicTags" class="input text-xs w-full" placeholder="pisahkan dengan koma">
                            </div>
                        </div>

                        <div class="mt-2 flex gap-2">
                            <template x-if="editingChatId !== chat.id">
                                <button @click.stop="startEdit(chat)" class="text-[10px] text-bps-600 hover:underline">✏️ Edit</button>
                            </template>
                            <template x-if="editingChatId === chat.id">
                                <span>
                                    <button @click.stop="saveEdit(chat.id)" :disabled="saving" class="text-[10px] text-green-600 hover:underline font-semibold" x-text="saving ? '⏳...' : '💾 Simpan'"></button>
                                    <span class="mx-1 text-slate-300">|</span>
                                    <button @click.stop="cancelEdit()" class="text-[10px] text-slate-500 hover:underline">❌ Batal</button>
                                </span>
                            </template>
                            <button @click.stop="enrichSingle(chat.id)" class="text-[10px] text-bps-600 hover:underline">🔄 Re-enrich</button>
                            <button @click.stop="copyText(chat.transcription || chat.message)" class="text-[10px] text-slate-500 hover:underline">📋 Salin</button>
                        </div>
                    </div>
                </div>
            </template>

            {{-- Pagination --}}
            <div x-show="lastPage > 1" class="flex items-center justify-between gap-3">
                <span class="text-[10px] sm:text-xs text-slate-500" x-text="'Halaman ' + page + ' dari ' + lastPage"></span>
                <div class="flex gap-1">
                    <button @click="goPage(page - 1)" :disabled="page <= 1" class="btn btn-outline btn-sm text-xs">&larr;</button>
                    <template x-for="p in visiblePages" :key="p">
                        <button @click="goPage(p)" :class="p === page ? 'btn-primary' : 'btn-outline'" class="btn btn-sm text-xs" x-text="p"></button>
                    </template>
                    <button @click="goPage(page + 1)" :disabled="page >= lastPage" class="btn btn-outline btn-sm text-xs">&rarr;</button>
                </div>
            </div>
        </div>
        <div x-show="searching" class="flex justify-center py-12">
            <div class="spinner"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function dataExplorer() {
    return {
        activeTab: 'stats',
        year: {{ date('Y') }},
        month: {{ date('n') }},
        statsLoading: true,
        searching: false,
        enriching: false,
        stats: { intents: {}, sentiments: {}, urgencies: {}, by_wilayah: {}, top_tags: {}, top_tags_by_intent: [] },
        intents: [],
        results: [],
        selected: null,
        page: 1,
        lastPage: 1,
        totalResults: 0,
        filters: { query: '', intent: '', sentiment: '', urgency: '', wilayah: '' },
        editingChatId: null,
        editForm: { intent: '', sentiment: '', urgency: '', topicTags: '' },
        saving: false,

        get maxIntent() {
            return Math.max(...Object.values(this.stats.intents || {}), 1);
        },
        get maxSent() {
            return Math.max(...Object.values(this.stats.sentiments || {}), 1);
        },
        get pdfUrl() {
            const p = new URLSearchParams({ year: this.year });
            if (this.month) p.append('month', this.month);
            return '/api/data-explorer/pdf?' + p;
        },
        get searchPdfUrl() {
            const p = new URLSearchParams();
            if (this.filters.query) p.append('query', this.filters.query);
            if (this.filters.intent) p.append('intent', this.filters.intent);
            if (this.filters.sentiment) p.append('sentiment', this.filters.sentiment);
            if (this.filters.urgency) p.append('urgency', this.filters.urgency);
            if (this.filters.wilayah) p.append('wilayah', this.filters.wilayah);
            return '/api/data-explorer/search/pdf?' + p;
        },
        get searchExcelUrl() {
            const p = new URLSearchParams();
            if (this.filters.query) p.append('query', this.filters.query);
            if (this.filters.intent) p.append('intent', this.filters.intent);
            if (this.filters.sentiment) p.append('sentiment', this.filters.sentiment);
            if (this.filters.urgency) p.append('urgency', this.filters.urgency);
            if (this.filters.wilayah) p.append('wilayah', this.filters.wilayah);
            return '/api/data-explorer/search/excel?' + p;
        },
        get visiblePages() {
            const pages = [];
            const start = Math.max(1, this.page - 2);
            const end = Math.min(this.lastPage, this.page + 2);
            for (let p = start; p <= end; p++) pages.push(p);
            return pages;
        },

        async init() {
            const now = new Date();
            this.year = now.getFullYear();
            this.month = now.getMonth() + 1;
            await this.refreshStats();
            try {
                const r = await apiFetch('/api/data-explorer/intents');
                const d = await r.json();
                this.intents = d.data || [];
            } catch (_) {}
        },

        async onPeriodChange() {
            await this.refreshStats();
        },

        async refreshStats() {
            this.statsLoading = true;
            try {
                const p = new URLSearchParams({ year: this.year });
                if (this.month) p.append('month', this.month);
                const r = await apiFetch('/api/data-explorer/stats?' + p);
                this.stats = await r.json();
            } catch (e) {
                toast('Gagal memuat statistik', 'error');
            } finally {
                this.statsLoading = false;
            }
        },

        async search() {
            this.searching = true;
            this.page = 1;
            await this._doSearch();
        },

        async goPage(p) {
            if (p < 1 || p > this.lastPage) return;
            this.page = p;
            this.searching = true;
            await this._doSearch();
        },

        async _doSearch() {
            try {
                const params = new URLSearchParams({ page: this.page, limit: 25 });
                if (this.filters.query) params.append('query', this.filters.query);
                if (this.filters.intent) params.append('intent', this.filters.intent);
                if (this.filters.sentiment) params.append('sentiment', this.filters.sentiment);
                if (this.filters.urgency) params.append('urgency', this.filters.urgency);
                if (this.filters.wilayah) params.append('wilayah', this.filters.wilayah);

                const r = await apiFetch('/api/data-explorer/search?' + params);
                const d = await r.json();
                this.results = d.data || [];
                this.lastPage = d.meta?.last_page || 1;
                this.totalResults = d.meta?.total || 0;
                this.selected = null;
            } catch (e) {
                toast('Gagal mencari data', 'error');
            } finally {
                this.searching = false;
            }
        },

        async enrichSingle(id) {
            try {
                await apiFetch('/api/data-explorer/enrich', { method: 'POST', body: JSON.stringify({ id }), headers: { 'Content-Type': 'application/json' } });
                toast('Enrich selesai', 'success');
                await this._doSearch();
            } catch (_) {
                toast('Gagal enrich', 'error');
            }
        },

        async         startEdit(chat) {
            this.editingChatId = chat.id;
            this.editForm = {
                intent: chat.intent_category || '',
                sentiment: chat.sentiment || '',
                urgency: chat.urgency_level || '',
                topicTags: (chat.topic_tags || []).join(', '),
            };
        },

        cancelEdit() {
            this.editingChatId = null;
            this.editForm = { intent: '', sentiment: '', urgency: '', topicTags: '' };
        },

        async saveEdit(id) {
            this.saving = true;
            try {
                const body = {};
                if (this.editForm.intent) body.intent_category = this.editForm.intent;
                if (this.editForm.sentiment) body.sentiment = this.editForm.sentiment;
                if (this.editForm.urgency) body.urgency_level = this.editForm.urgency;
                if (this.editForm.topicTags) {
                    body.topic_tags = this.editForm.topicTags.split(',').map(t => t.trim()).filter(t => t);
                }
                const r = await apiFetch('/api/data-explorer/chat/' + id, {
                    method: 'PUT',
                    body: JSON.stringify(body),
                    headers: { 'Content-Type': 'application/json' },
                });
                const d = await r.json();
                if (d.status === 'ok') {
                    toast('Data diperbarui', 'success');
                    const idx = this.results.findIndex(c => c.id === id);
                    if (idx !== -1) this.results[idx] = d.chat;
                    this.editingChatId = null;
                    await this.refreshStats();
                }
            } catch (_) {
                toast('Gagal menyimpan', 'error');
            } finally {
                this.saving = false;
            }
        },

        async enrichAll() {
            this.enriching = true;
            try {
                const r = await apiFetch('/api/data-explorer/enrich-batch', { method: 'POST' });
                const d = await r.json();
                toast(`Diproses: ${d.processed || 0}, gagal: ${d.failed || 0}`, 'success');
                await this.refreshStats();
                if (this.filters.query || this.filters.intent) await this._doSearch();
            } catch (_) {
                toast('Gagal enrich batch', 'error');
            } finally {
                this.enriching = false;
            }
        },

        resetFilters() {
            this.filters = { query: '', intent: '', sentiment: '', urgency: '', wilayah: '' };
            this.results = [];
            this.totalResults = 0;
        },

        formatDate(ts) {
            if (!ts) return '';
            const d = new Date(ts);
            return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
        },

        fmt(n) {
            return (n || 0).toLocaleString('id-ID');
        },

        copyText(t) {
            if (!t) return;
            navigator.clipboard?.writeText(t).then(() => toast('Disalin!', 'success')).catch(() => {});
        },

        groupByIntent(rows) {
            const grouped = {};
            rows.forEach(r => {
                const intent = r.intent_category;
                if (intent === 'lainnya') return;
                if (!grouped[intent]) grouped[intent] = {};
                grouped[intent][r.tag_value] = (grouped[intent][r.tag_value] || 0) + r.count;
            });
            return grouped;
        },
    };
}
</script>
@endpush
