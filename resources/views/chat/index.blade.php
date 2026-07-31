@extends('layouts.app')
@section('title', 'Dokumentasi Chat')

@section('content')
<div x-data="chatDoc()" x-init="init()" id="doc-root" class="h-[calc(100vh-140px)] min-h-[600px]">

    <div class="card h-full flex overflow-hidden p-0 border-none shadow-2xl">

        {{-- ── Panel Kiri: Contact List ─────────────────────────── --}}
        <div class="w-64 sm:w-72 md:w-80 xl:w-96 flex flex-col border-r border-hairline bg-white/40 backdrop-blur-md">
            
            {{-- Header --}}
            <div class="p-3 sm:p-4 md:p-5" style="background:var(--brand);color:#fff">
                <h1 class="text-sm sm:text-base font-bold tracking-tight">Dokumentasi Chat</h1>
                <p class="text-[9px] sm:text-[10px] font-bold uppercase tracking-widest mt-0.5" style="opacity:.65">Arsip Percakapan WhatsApp</p>
            </div>

            {{-- Filter Bar --}}
            <div class="p-2 sm:p-3 space-y-1.5 sm:space-y-2 border-b border-hairline bg-white">
                {{-- Baris 1: Tahun + Bulan --}}
                <div class="grid grid-cols-2 gap-1.5 sm:gap-2">
                    <div>
                        <label class="text-[10px] font-semibold text-ink-subtle uppercase tracking-wider block mb-1">Tahun</label>
                        <select x-model="year" @change="load(1)"
                                class="input text-xs py-1.5 px-2 w-full" style="border-radius:8px">
                            @for ($y = date('Y'); $y >= date('Y') - 3; $y--)
                                <option value="{{ $y }}">{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <div>
                        <label class="text-[10px] font-semibold text-ink-subtle uppercase tracking-wider block mb-1">Bulan</label>
                        <select x-model="month" @change="load(1)"
                                class="input text-xs py-1.5 px-2 w-full" style="border-radius:8px">
                            <option value="">Semua</option>
                            @foreach(['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Ags','Sep','Okt','Nov','Des'] as $i => $m)
                                <option value="{{ $i + 1 }}">{{ $m }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                {{-- Baris 2: Sentimen --}}
                <select x-model="sentiment" @change="load(1)"
                        class="input text-xs py-1.5 px-2 w-full" style="border-radius:8px">
                    <option value="all">Semua Sentimen</option>
                    <option value="positif">😊 Positif</option>
                    <option value="netral">😐 Netral</option>
                    <option value="negatif">😤 Negatif</option>
                </select>
                {{-- Baris 3: Search --}}
                <div class="relative">
                    <input type="text" x-model.debounce.400ms="search"
                           placeholder="Cari kontak atau pesan..."
                           class="input w-full pl-8 text-xs py-1.5" style="border-radius:8px">
                    <svg class="w-3.5 h-3.5 absolute left-2.5 top-2.5 text-ink-subtle" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
            </div>

            {{-- List --}}
            <div class="flex-1 overflow-y-auto custom-scrollbar">
                {{-- Loading --}}
                <template x-if="loading">
                    <div class="p-4 space-y-4">
                        <template x-for="i in 6" :key="i">
                            <div class="animate-pulse flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-bps-soft"></div>
                                <div class="flex-1 space-y-2">
                                    <div class="h-2 w-24 bg-bps-soft rounded"></div>
                                    <div class="h-2 w-full bg-bps-soft rounded"></div>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- Empty --}}
                <template x-if="!loading && conversations.length === 0">
                    <div class="p-12 text-center opacity-40">
                        <div class="text-4xl mb-3">📭</div>
                        <p class="text-xs font-bold text-ink uppercase tracking-wider">Tidak ada data</p>
                    </div>
                </template>

                {{-- Items --}}
                <template x-for="item in conversations" :key="item.contact_number">
                    <div @click="openContact(item)"
                         :class="activeContact === item.contact_number ? 'bg-bps/5 border-l-4 border-bps' : 'hover:bg-white/30 border-l-4 border-transparent'"
                         class="p-4 cursor-pointer border-b border-hairline transition-all duration-200 group">
                        
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-xs font-bold text-ink truncate group-hover:text-bps transition-colors" x-text="item.contact_name || item.contact_number"></span>
                            <span class="text-[9px] font-bold text-ink-subtle uppercase" x-text="item.timestamp_label"></span>
                        </div>
                        
                        <p class="text-[11px] text-ink-muted truncate mb-2" x-text="item.preview"></p>
                        
                        <div class="flex items-center gap-2">
                            <span class="px-1.5 py-0.5 rounded bg-bps-soft text-bps text-[8px] font-bold uppercase tracking-wider" x-text="item.message_count + ' Pesan'"></span>
                            <template x-if="item.sentiment === 'positif'">
                                <span class="px-1.5 py-0.5 rounded bg-success/10 text-success text-[8px] font-bold uppercase tracking-wider">Positif</span>
                            </template>
                            <template x-if="item.sentiment === 'negatif'">
                                <span class="px-1.5 py-0.5 rounded bg-danger/10 text-danger text-[8px] font-bold uppercase tracking-wider">Negatif</span>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Pagination --}}
            <div class="p-3 border-t border-hairline bg-white/30 flex items-center justify-between" x-show="meta.total > 0">
                <span class="text-[10px] font-bold text-ink-subtle uppercase" x-text="meta.total + ' Kontak'"></span>
                <div class="flex items-center gap-2">
                    <button @click="load(meta.current_page - 1)" :disabled="meta.current_page <= 1" class="btn btn-ghost p-1">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path d="M15 19l-7-7 7-7" stroke-width="2"/></svg>
                    </button>
                    <span class="text-[10px] font-bold text-ink" x-text="meta.current_page + '/' + meta.last_page"></span>
                    <button @click="load(meta.current_page + 1)" :disabled="meta.current_page >= meta.last_page" class="btn btn-ghost p-1">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path d="M9 5l7 7-7 7" stroke-width="2"/></svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- ── Panel Kanan: Message Thread ──────────────────────── --}}
        <div class="flex-1 flex flex-col bg-canvas/40">
            
            <template x-if="!activeContact">
                <div class="flex-1 flex flex-col items-center justify-center opacity-30">
                    <div class="text-6xl mb-6">💬</div>
                    <h2 class="text-lg font-bold text-ink uppercase tracking-widest">Pilih Percakapan</h2>
                    <p class="text-xs font-medium mt-2">Klik kontak di sebelah kiri untuk melihat detail</p>
                </div>
            </template>

            <template x-if="activeContact">
                <div class="flex flex-col h-full overflow-hidden">
                    
                    {{-- Header --}}
                    <div class="px-5 py-4 bg-white border-b border-hairline flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl text-white flex items-center justify-center font-bold text-sm flex-shrink-0"
                                 style="background:linear-gradient(135deg,var(--brand),var(--brand-light))"
                                 x-text="(activeInfo.contact_name || activeInfo.contact_number || '?').charAt(0).toUpperCase()">
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-ink" x-text="activeInfo.contact_name || activeInfo.contact_number"></h3>
                                <p class="text-[10px] font-medium text-ink-subtle" x-text="activeInfo.contact_number"></p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <a :href="exportTextUrl" target="_blank"
                               class="btn btn-white btn-sm text-[11px]">Ekspor</a>

                            <a :href="exportPdfUrl" target="_blank"
                               class="btn btn-primary btn-sm text-[11px]">Unduh PDF</a>
                        </div>
                    </div>

                    {{-- Thread --}}
                    <div class="flex-1 overflow-y-auto p-6 space-y-4 custom-scrollbar" id="thread-scroll-area">
                        <div id="thread-content" class="space-y-4">
                            <template x-for="(msg, idx) in thread" :key="msg.id">
                                <div class="flex flex-col" :class="msg.direction === 'outbound' ? 'items-end' : 'items-start'">
                                    
                                    {{-- Date Divider --}}
                                    <template x-if="shouldShowDate(idx)">
                                        <div class="w-full flex items-center gap-4 my-6">
                                            <div class="flex-1 h-px bg-hairline"></div>
                                            <span class="text-[10px] font-bold text-ink-subtle uppercase tracking-widest px-3 py-1 bg-white/50 rounded-full border border-hairline" x-text="getDateLabel(msg.timestamp)"></span>
                                            <div class="flex-1 h-px bg-hairline"></div>
                                        </div>
                                    </template>

                                    {{-- Bubble --}}
                                    <div class="max-w-[80%] rounded-2xl p-4 shadow-sm transition-all duration-300"
                                         :class="msg.direction === 'outbound' ? 'rounded-tr-none' : 'bg-white border border-border text-ink rounded-tl-none'"
                                         :style="msg.direction === 'outbound' ? 'background:var(--brand);color:#ffffff' : ''">
                                        
                                        {{-- Audio --}}
                                        <template x-if="msg.message_type === 'audio'">
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center">
                                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3z"/></svg>
                                                </div>
                                                <div class="flex-1">
                                                    <p class="text-[10px] font-bold uppercase tracking-wider opacity-70">Voice Message</p>
                                                    <template x-if="msg.media_url">
                                                        <audio controls class="w-full mt-2" style="height: 28px;">
                                                            <source :src="msg.media_url" type="audio/ogg">
                                                        </audio>
                                                    </template>
                                                    <template x-if="msg.transcription">
                                                        <p class="text-xs italic mt-1 border-t border-white/20 pt-1" x-text="msg.transcription"></p>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>

                                        {{-- Image --}}
                                        <template x-if="msg.message_type === 'image'">
                                            <div>
                                                <template x-if="msg.media_url">
                                                    <div class="overflow-hidden rounded-xl border max-w-[280px]"
                                                         :class="msg.direction === 'outbound' ? 'border-white/20' : 'border-slate-200'">
                                                        <img :src="msg.media_url"
                                                             :alt="'Foto dari ' + (msg.direction === 'inbound' ? (activeInfo.contact_name || 'Masyarakat') : 'Petugas')"
                                                             class="w-full h-auto cursor-pointer hover:opacity-90 transition block"
                                                             @click="window.open(msg.media_url, '_blank')"
                                                             loading="lazy">
                                                    </div>
                                                </template>
                                                <template x-if="!msg.media_url">
                                                    <div class="flex items-center gap-2 py-2">
                                                        <span class="text-lg">🖼️</span>
                                                        <span class="text-xs opacity-70">Foto</span>
                                                    </div>
                                                </template>
                                                <template x-if="msg.message && msg.message !== '[Foto]'">
                                                    <p class="text-xs leading-relaxed whitespace-pre-wrap mt-2" x-text="msg.message"></p>
                                                </template>
                                            </div>
                                        </template>

                                        {{-- Document --}}
                                        <template x-if="msg.message_type === 'document'">
                                            <div>
                                                <template x-if="msg.media_url">
                                                    <div class="flex items-center gap-2 p-2 rounded-lg mt-1"
                                                         :class="msg.direction === 'outbound' ? 'bg-white/10' : 'bg-slate-100'">
                                                        <svg class="w-7 h-7 shrink-0" :class="msg.direction === 'outbound' ? 'text-white' : 'text-red-500'" fill="currentColor" viewBox="0 0 20 20">
                                                            <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                                                        </svg>
                                                        <div class="flex-1 min-w-0">
                                                            <a :href="msg.media_url" target="_blank" download
                                                               class="text-xs font-medium hover:underline block truncate"
                                                               :class="msg.direction === 'outbound' ? 'text-white' : 'text-slate-700'"
                                                               x-text="msg.media_url.split('/').pop()">
                                                            </a>
                                                            <p class="text-[9px] opacity-60">Klik untuk download</p>
                                                        </div>
                                                    </div>
                                                </template>
                                                <template x-if="msg.message && !msg.message.includes('[Dokumen')">
                                                    <p class="text-xs leading-relaxed whitespace-pre-wrap mt-2" x-text="msg.message"></p>
                                                </template>
                                            </div>
                                        </template>

                                        {{-- Video --}}
                                        <template x-if="msg.message_type === 'video'">
                                            <div>
                                                <template x-if="msg.media_url">
                                                    <video controls class="max-w-[260px] rounded-lg shadow-md mt-1">
                                                        <source :src="msg.media_url" type="video/mp4">
                                                    </video>
                                                </template>
                                                <template x-if="msg.message && msg.message !== '[Video]'">
                                                    <p class="text-xs leading-relaxed whitespace-pre-wrap mt-2" x-text="msg.message"></p>
                                                </template>
                                            </div>
                                        </template>

                                        {{-- Sticker --}}
                                        <template x-if="msg.message_type === 'sticker'">
                                            <div>
                                                <template x-if="msg.media_url">
                                                    <img :src="msg.media_url" alt="Stiker" class="w-24 h-24 object-contain">
                                                </template>
                                                <template x-if="!msg.media_url">
                                                    <p class="text-lg">🎭 [Stiker]</p>
                                                </template>
                                            </div>
                                        </template>

                                        {{-- Text (fallback) --}}
                                        <template x-if="!msg.message_type || msg.message_type === 'text'">
                                            <div x-data="{ expanded: false, longText: (msg.message || '').length > 300 }">
                                                <p class="text-xs leading-relaxed whitespace-pre-wrap" 
                                                   :class="longText && !expanded ? 'line-clamp-[10]' : ''"
                                                   x-text="msg.message"></p>
                                                <template x-if="longText">
                                                    <button @click="expanded = !expanded" 
                                                            class="text-[10px] font-bold mt-2 underline uppercase tracking-tight opacity-80 hover:opacity-100 transition-opacity"
                                                            x-text="expanded ? 'Lihat Lebih Sedikit' : 'Lihat Lebih Banyak'"></button>
                                                </template>
                                            </div>
                                        </template>

                                        <div class="flex items-center justify-end gap-2 mt-2 opacity-60">
                                            <template x-if="msg.direction === 'inbound' && !msg.is_auto_replied">
                                                <button @click="getAiSuggestion(msg)" 
                                                        class="px-2 py-0.5 rounded bg-white/20 text-[8px] font-bold uppercase hover:bg-white/40 transition-colors mr-auto">
                                                    🤖 Saran AI
                                                </button>
                                            </template>
                                            <span class="text-[9px] font-bold uppercase tracking-tighter" x-text="fmtTime(msg.timestamp)"></span>
                                            <template x-if="msg.is_auto_replied">
                                                <span class="px-1 py-0.5 rounded bg-white/20 text-[8px] font-bold uppercase">AI</span>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- AI Suggestion Area --}}
                    <div x-show="aiSuggestion" x-transition class="p-4 bg-bps-soft border-t border-bps/10">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-[10px] font-bold text-bps uppercase tracking-wider">🤖 Rekomendasi Jawaban AI</p>
                            <button @click="aiSuggestion = null" class="text-bps hover:text-bps-dark">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path d="M6 18L18 6M6 6l12 12" stroke-width="2"/></svg>
                            </button>
                        </div>
                        <div class="bg-white rounded-xl p-3 border border-bps/20 shadow-sm mb-3">
                            <p class="text-xs text-ink leading-relaxed" x-text="aiSuggestion"></p>
                        </div>
                        <div class="flex gap-2">
                            <button @click="useSuggestion()" class="btn btn-primary btn-sm flex-1 text-[11px]">Gunakan Teks Ini</button>
                            <button @click="sendSuggestion()" class="btn btn-bps btn-sm flex-1 text-[11px]" :disabled="sending">Kirim Langsung</button>
                        </div>
                    </div>

                    {{-- Template Panel --}}
                    <div class="border-t border-hairline">
                        <button @click="showTemplatePanel = !showTemplatePanel; if(showTemplatePanel && !templates.length) loadTemplates()"
                                class="w-full px-4 py-2 flex items-center gap-2 text-[10px] font-bold text-slate-500 uppercase tracking-wider hover:bg-slate-50 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            <span x-text="showTemplatePanel ? 'Tutup Template' : 'Gunakan Template'"></span>
                            <span class="ml-auto text-[9px] text-slate-400" x-text="templates.length + ' template'"></span>
                        </button>
                        <div x-show="showTemplatePanel" x-collapse class="px-4 pb-3">
                            <input type="text" x-model="searchTpl" @input.debounce.300ms="loadTemplates()"
                                   placeholder="Cari template..."
                                   class="input w-full text-xs mb-2 py-1.5">
                            <div class="max-h-48 overflow-y-auto space-y-1 custom-scrollbar">
                                <template x-if="loadingTpl">
                                    <p class="text-[10px] text-slate-400 text-center py-3">Memuat template...</p>
                                </template>
                                <template x-for="tpl in templates" :key="tpl.id">
                                    <button @click="useTemplate(tpl)"
                                            class="w-full text-left px-3 py-2 rounded-lg text-xs hover:bg-bps-soft transition-colors border border-transparent hover:border-bps/20">
                                        <div class="font-medium text-slate-700" x-text="tpl.title"></div>
                                        <div class="text-[10px] text-slate-400 truncate mt-0.5" x-text="tpl.content"></div>
                                        <template x-if="tpl.category">
                                            <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[8px] font-bold bg-blue-100 text-blue-600" x-text="tpl.category"></span>
                                        </template>
                                    </button>
                                </template>
                                <template x-if="!loadingTpl && templates.length === 0">
                                    <p class="text-[10px] text-slate-400 text-center py-3">Tidak ada template</p>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Quick Reply Input --}}
                    <div class="p-4 bg-white border-t border-hairline flex items-end gap-3">
                        <div class="flex-1">
                            <textarea x-model="replyText" 
                                      rows="1" 
                                      @input="autoResize($event)"
                                      class="input w-full text-xs py-2.5 px-4 resize-none min-h-[40px] max-h-32 custom-scrollbar" 
                                      style="border-radius:12px"
                                      placeholder="Tulis balasan manual..."></textarea>
                        </div>
                        <button @click="sendManualReply()" 
                                :disabled="!replyText.trim() || sending"
                                class="w-10 h-10 rounded-xl bg-bps text-white flex items-center justify-center flex-shrink-0 hover:bg-bps-dark transition-colors disabled:opacity-50">
                            <template x-if="!sending">
                                <svg class="w-5 h-5 rotate-90" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                </svg>
                            </template>
                            <template x-if="sending">
                                <span class="spinner spinner-xs border-white/30 border-top-white"></span>
                            </template>
                        </button>
                    </div>

                </div>
            </template>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
function chatDoc() {
    return {
        // State list
        loading: true,
        conversations: [],
        year: '{{ date("Y") }}',
        month: '',
        sentiment: 'all',
        search: '',
        meta: { current_page: 1, last_page: 1, total: 0 },
        initialContact: new URLSearchParams(window.location.search).get('contact'),

        // State thread
        activeContact: null,
        activeInfo: {},
        thread: [],
        threadLoading: false,

        // Reply & AI Suggestion
        replyText: '',
        sending: false,
        aiSuggestion: null,
        suggestedMsgId: null,
        fromTemplate: false,

        // Templates
        showTemplatePanel: false,
        templates: [],
        searchTpl: '',
        loadingTpl: false,

        // ── Init ──────────────────────────────────────────────────────
        init() {
            this.load(1);
            this.$watch('search', () => this.load(1));
            document.addEventListener('new-chat', () =>
                setTimeout(() => this.load(this.meta.current_page), 600));
        },
        
        // ── AI Suggestions ────────────────────────────────────────────
        async getAiSuggestion(msg) {
            this.aiSuggestion = null;
            this.suggestedMsgId = msg.id;
            toast('🤖 Menyiapkan saran AI...', 'info');
            try {
                const r = await apiFetch(`/api/chats/documentation/suggestion/${msg.id}`);
                const d = await r.json();
                if (d.success && d.suggestion) {
                    this.aiSuggestion = d.suggestion;
                } else {
                    toast('AI belum memiliki saran untuk pesan ini', 'warning');
                }
            } catch (e) {
                toast('Gagal mendapatkan saran AI', 'error');
            }
        },

        useSuggestion() {
            this.replyText = this.aiSuggestion;
            this.aiSuggestion = null;
            this.$nextTick(() => {
                const textarea = document.querySelector('textarea[x-model="replyText"]');
                if (textarea) this.autoResize({ target: textarea });
            });
        },

        async sendSuggestion() {
            const oldText = this.replyText;
            this.replyText = this.aiSuggestion;
            await this.sendManualReply();
            if (this.aiSuggestion) { // Jika gagal
                this.replyText = oldText;
            } else {
                this.aiSuggestion = null;
            }
        },

        async loadTemplates() {
            this.loadingTpl = true;
            try {
                const params = new URLSearchParams();
                if (this.searchTpl) params.set('search', this.searchTpl);
                const r = await apiFetch('/api/templates?' + params.toString());
                const d = await r.json();
                if (d.success) this.templates = d.data;
            } catch (e) {
                console.error('Load templates error:', e);
            } finally {
                this.loadingTpl = false;
            }
        },

        async useTemplate(tpl) {
            this.replyText = tpl.content;
            this.fromTemplate = true;
            this.showTemplatePanel = false;
            this.$nextTick(() => {
                const textarea = document.querySelector('textarea[x-model="replyText"]');
                if (textarea) this.autoResize({ target: textarea });
            });
            toast('Template "' + tpl.title + '" siap diedit', 'success');
        },

        async sendManualReply() {
            if (!this.activeContact || !this.replyText.trim()) return;
            
            // Find the last inbound message id if suggestedMsgId is null
            let chatId = this.suggestedMsgId;
            if (!chatId) {
                const lastInbound = [...this.thread].reverse().find(m => m.direction === 'inbound');
                if (lastInbound) chatId = lastInbound.id;
            }

            if (!chatId) {
                toast('Pilih pesan yang ingin dibalas', 'warning');
                return;
            }

            this.sending = true;
            try {
                const r = await apiFetch('/api/chats/reply', {
                    method: 'POST',
                    body: JSON.stringify({
                        chat_id: chatId,
                        message: this.replyText.trim(),
                        from_template: this.fromTemplate
                    })
                });
                const d = await r.json();
                if (d.success) {
                    toast('Balasan terkirim!', 'success');
                    this.replyText = '';
                    this.aiSuggestion = null;
                    this.suggestedMsgId = null;
                    this.fromTemplate = false;
                    
                    // Update thread
                    if (d.chat) {
                        this.thread.push(d.chat);
                        this.$nextTick(() => {
                            const el = document.getElementById('thread-scroll-area');
                            if (el) el.scrollTop = el.scrollHeight;
                        });
                    }
                } else {
                    toast(d.error || 'Gagal membalas', 'error');
                }
            } catch (e) {
                toast('Koneksi bermasalah', 'error');
            } finally {
                this.sending = false;
            }
        },

        autoResize(e) {
            const el = e.target;
            el.style.height = 'auto';
            el.style.height = (el.scrollHeight) + 'px';
        },

        // ── Daftar Kontak ─────────────────────────────────────────────
        async load(page = 1) {
            this.loading = true;
            try {
                const p = new URLSearchParams({ page, year: this.year, search: this.search, sentiment: this.sentiment });
                if (this.month) p.set('month', this.month);
                const r  = await apiFetch(`/api/chats/documentation/list?${p}`);
                const d  = await r.json();
                this.conversations = d.data || [];
                this.meta = { current_page: d.current_page || 1, last_page: d.last_page || 1, total: d.total || 0 };
                if (this.initialContact) {
                    const target = this.conversations.find(item => item.contact_number === this.initialContact)
                        || { contact_number: this.initialContact, contact_name: this.initialContact };
                    this.initialContact = null;
                    this.openContact(target);
                }
            } catch (e) {
                toast('Gagal memuat daftar percakapan', 'error');
            } finally {
                this.loading = false;
            }
        },

        // ── Buka Thread ───────────────────────────────────────────────
        async openContact(item) {
            this.activeContact   = item.contact_number;
            this.activeInfo      = item;
            this.thread          = [];
            this.threadLoading   = true;

            try {
                const p   = new URLSearchParams({ year: this.year });
                if (this.month) p.set('month', this.month);
                const enc = encodeURIComponent(item.contact_number);
                const r   = await apiFetch(`/api/chats/documentation/thread/${enc}?${p}`);
                const d   = await r.json();
                this.thread        = d.messages || [];
                this.activeInfo    = { ...item, ...{ contact_name: d.contact_name || item.contact_name } };
            } catch (e) {
                toast('Gagal memuat thread percakapan', 'error');
            } finally {
                this.threadLoading = false;
                this.$nextTick(() => {
                    const el = document.getElementById('thread-scroll-area');
                    if (el) el.scrollTop = el.scrollHeight;
                });
            }
        },

        // ── Ekspor Teks URL ───────────────────────────────────────────
        get exportTextUrl() {
            if (!this.activeContact) return '#';
            const p = new URLSearchParams({ year: this.year });
            if (this.month) p.set('month', this.month);
            return `/api/chats/documentation/export-text/${encodeURIComponent(this.activeContact)}?${p}`;
        },

        // ── Ekspor PDF URL ───────────────────────────────────────────
        get exportPdfUrl() {
            if (!this.activeContact) return '#';
            const p = new URLSearchParams({ year: this.year });
            if (this.month) p.set('month', this.month);
            return `/api/chats/documentation/pdf/${encodeURIComponent(this.activeContact)}?${p}`;
        },

        // ── Helpers ───────────────────────────────────────────────────
        shouldShowDate(idx) {
            if (idx === 0) return true;
            const cur  = new Date(this.thread[idx].timestamp);
            const prev = new Date(this.thread[idx - 1].timestamp);
            return cur.toDateString() !== prev.toDateString();
        },

        getDateLabel(ts) {
            if (!ts) return '—';
            const d     = new Date(ts);
            const today = new Date();
            const diff  = Math.floor((today - d) / 86400000);
            if (diff === 0) return 'Hari Ini';
            if (diff === 1) return 'Kemarin';
            return d.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        },

        fmtTime(ts) {
            if (!ts) return '—';
            return new Date(ts).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        },
    };
}
</script>
@endpush
