@extends('layouts.app')

@section('title', 'Bot Chat AI')

@section('content')
<div x-data="enterpriseBotChat()" x-init="init()" class="flex gap-4 h-[calc(100vh-140px)] min-h-[500px]">

    {{-- Sidebar sesi --}}
    <aside class="hidden lg:flex flex-col w-72 flex-shrink-0 glass-panel rounded-2xl overflow-hidden animate-fade-in">
        <div class="p-4 border-b border-white/20">
            <button @click="newSession()" class="btn btn-primary w-full text-sm">
                + Percakapan Baru
            </button>
            <input type="search" x-model="searchQuery" @input.debounce.300ms="loadSessions()"
                   placeholder="Cari percakapan..."
                   class="input mt-3 text-sm w-full">
        </div>
        <div class="flex-1 overflow-y-auto p-2 space-y-1">
            <template x-for="s in sessions" :key="s.id">
                <div @click="selectSession(s.id)"
                     :class="activeSession === s.id ? 'bg-bps-600/20 border-bps-500' : 'hover:bg-white/10 border-transparent'"
                     class="group p-3 rounded-xl border cursor-pointer transition-all">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-medium text-slate-800 truncate" x-text="s.title"></span>
                        <div class="opacity-0 group-hover:opacity-100 flex gap-1">
                            <button @click.stop="renameSession(s)" class="text-xs text-slate-400 hover:text-bps-600">✎</button>
                            <button @click.stop="deleteSession(s.id)" class="text-xs text-red-400">×</button>
                        </div>
                    </div>
                    <p class="text-xs text-slate-400 mt-1" x-text="formatDate(s.last_message_at)"></p>
                </div>
            </template>
            <div x-show="sessions.length === 0" class="p-4 text-center text-sm text-slate-400">
                Belum ada percakapan
            </div>
        </div>
    </aside>

    {{-- Area chat utama --}}
    <div class="flex-1 flex flex-col glass-panel rounded-xl sm:rounded-2xl overflow-hidden min-w-0 animate-slide-up">
        {{-- Header dengan provider selector --}}
        <div class="px-3 sm:px-5 py-3 sm:py-4 border-b border-white/30 flex items-center justify-between flex-wrap gap-2 sm:gap-3">
            <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl sm:rounded-2xl bg-gradient-to-br from-purple-500 to-bps-600 flex items-center justify-center shadow-glow flex-shrink-0">
                    <svg class="w-5 h-5 sm:w-6 sm:h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <h2 class="font-bold text-slate-800 text-sm sm:text-base">Bot Chat AI</h2>
                    <p class="text-[10px] sm:text-xs text-slate-500 flex flex-wrap items-center gap-x-1 sm:gap-x-2">
                        <span>Asisten internal</span>
                        <span class="inline-flex items-center gap-1" x-show="aiReady">
                            ·
                            <span class="text-bps-600 font-medium truncate max-w-[80px] sm:max-w-none" x-text="activeProviderLabel"></span>
                        </span>
                    </p>
                </div>
            </div>

            {{-- Provider selector --}}
            <div class="flex items-center gap-1.5 sm:gap-3 flex-wrap">
                <!-- Select Provider -->
                <div class="relative" @click.outside="openProviderSelect = false">
                    <button @click="openProviderSelect = !openProviderSelect"
                            class="flex items-center gap-2 px-3 py-1.5 text-xs font-medium rounded-xl border border-slate-200 hover:border-bps-400 bg-white/70 hover:bg-white transition-all">
                        <span class="w-2 h-2 rounded-full"
                              :class="selectedProviderStatusClass"></span>
                        <span x-text="activeProviderLabel"></span>
                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="openProviderSelect"
                         x-cloak
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         class="absolute right-0 mt-2 w-64 bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden z-50">
                        <div class="p-2 text-xs text-slate-400 font-medium border-b border-slate-100 px-3 py-2">
                            Pilih Provider AI
                        </div>
                        <div class="py-1 max-h-64 overflow-y-auto">
                            {{-- Auto option --}}
                            <button @click="selectProvider('auto')"
                                    class="w-full text-left px-3 py-2.5 text-sm hover:bg-slate-50 flex items-center justify-between transition-colors"
                                    :class="selectedProvider === 'auto' ? 'bg-bps-50 text-bps-700' : 'text-slate-700'">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-7 h-7 rounded-lg bg-gradient-to-br from-purple-400 to-bps-500 flex items-center justify-center">
                                        <svg class="w-4 h-4 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                        </svg>
                                    </div>
                                    <div>
                                        <div class="font-medium">Otomatis</div>
                                        <div class="text-xs text-slate-400">Biarkan sistem memilih</div>
                                    </div>
                                </div>
                                <svg x-show="selectedProvider === 'auto'" class="w-4 h-4 text-bps-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                            </button>
                            <div class="mx-3 my-1 border-t border-slate-100"></div>
                            {{-- Provider options --}}
                            <template x-for="(p, name) in providers" :key="name">
                                <button @click="selectProvider(name)"
                                        class="w-full text-left px-3 py-2.5 text-sm hover:bg-slate-50 flex items-center justify-between transition-colors"
                                        :class="selectedProvider === name ? 'bg-bps-50 text-bps-700' : 'text-slate-700'">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold text-white"
                                             :class="statusColor(name, p)">
                                            <span x-text="name.charAt(0).toUpperCase()"></span>
                                        </div>
                                        <div>
                                            <div class="font-medium" x-text="providerLabel(name)"></div>
                                                    <div class="flex items-center gap-1.5 mt-0.5">
                                                        <span class="inline-block w-1.5 h-1.5 rounded-full"
                                                              :class="p.status === 'ok' ? 'bg-green-500' : p.status === 'disabled' ? 'bg-slate-300' : 'bg-red-400'"></span>
                                                        <span class="text-xs"
                                                              :class="p.status === 'ok' ? 'text-green-600' : p.status === 'disabled' ? 'text-slate-400' : 'text-red-500'"
                                                              x-text="p.status === 'ok' ? 'Online' : p.status === 'disabled' ? 'Nonaktif' : 'Error'"></span>
                                                        <span x-show="p.error" class="text-[10px] text-red-400 truncate max-w-[120px]" :title="p.error" x-text="p.error"></span>
                                                    </div>
                                        </div>
                                    </div>
                                    <svg x-show="selectedProvider === name" class="w-4 h-4 text-bps-600 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                    </svg>
                                </button>
                            </template>
                        </div>
                        <div x-show="saving" class="px-3 py-2 bg-slate-50 text-xs text-slate-500 text-center border-t border-slate-100">
                            Menyimpan...
                        </div>
                    </div>
                </div>

                <label class="flex items-center gap-1.5 sm:gap-2 text-[10px] sm:text-xs text-slate-500 cursor-pointer">
                    <input type="checkbox" x-model="useDbContext" class="rounded border-slate-300 w-3 h-3 sm:w-4 sm:h-4">
                    <span class="hidden sm:inline">Konteks DB</span>
                </label>
                <div :class="aiReady ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-600'"
                     class="px-2 sm:px-3 py-0.5 sm:py-1 rounded-full text-[9px] sm:text-xs font-semibold flex items-center gap-1 sm:gap-2">
                    <span :class="aiReady ? 'bg-green-500 pulse-dot' : 'bg-red-500'" class="w-1.5 h-1.5 sm:w-2 sm:h-2 rounded-full"></span>
                    <span class="hidden sm:inline" x-text="aiReady ? 'AI Ready' : 'Offline'"></span>
                </div>
            </div>
        </div>

        <div id="chat-scroll" class="flex-1 overflow-y-auto p-3 sm:p-5 space-y-3 sm:space-y-4">
            <template x-if="messages.length === 0 && !loading">
                <div class="h-full flex flex-col items-center justify-center text-center py-12">
                    <div class="w-24 h-24 rounded-3xl bg-gradient-to-br from-bps-100 to-purple-100 flex items-center justify-center mb-6">
                        <svg class="w-12 h-12 text-bps-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
                        </svg>
                    </div>
                    <h3 class="text-xl font-bold text-slate-700 font-display">Asisten Admin PST</h3>
                    <p class="text-slate-500 mt-2 max-w-md text-sm">Tanyakan analisis data, ringkasan chat, atau saran jawaban — AI berbicara kepada Anda, bukan membalas WhatsApp pelanggan.</p>
                </div>
            </template>

            <template x-for="(msg, i) in messages" :key="msg.id || i">
                <div :class="msg.role === 'user' ? 'flex justify-end' : 'flex justify-start'" class="animate-fade-in">
                    <div :class="msg.role === 'user' ? 'max-w-[90%] sm:max-w-[80%]' : 'max-w-[95%] sm:max-w-[85%]'" class="group">
                        <div :class="msg.role === 'user'
                                ? 'bg-gradient-to-br from-bps-600 to-bps-700 text-white rounded-br-md'
                                : 'bg-white/80 text-slate-800 rounded-bl-md border border-slate-100 shadow-sm'"
                             class="px-3 sm:px-4 py-2 sm:py-3 rounded-xl sm:rounded-2xl text-xs sm:text-sm leading-relaxed">
                            <div x-show="msg.role === 'assistant'" class="prose prose-xs sm:prose-sm max-w-none [&_table]:text-[10px] sm:[&_table]:text-sm [&_pre]:text-[10px] sm:[&_pre]:text-sm [&_pre]:overflow-x-auto" x-html="renderMarkdown(msg.content)"></div>
                            <div x-show="msg.role === 'user'" class="whitespace-pre-wrap break-words" x-text="msg.content"></div>
                        </div>
                        <button x-show="msg.role === 'assistant'" @click="copyText(msg.content)"
                                class="mt-0.5 sm:mt-1 text-[10px] sm:text-xs text-slate-400 opacity-0 group-hover:opacity-100 hover:text-bps-600 transition">
                            Salin
                        </button>
                    </div>
                </div>
            </template>

            <div x-show="thinking" class="flex justify-start">
                <div class="bg-white/80 px-4 py-3 rounded-2xl rounded-bl-md border border-slate-100">
                    <span class="typing-dots"><span></span><span></span><span></span></span>
                </div>
            </div>
        </div>

        <div class="border-t border-white/30 p-3 sm:p-4 bg-white/40">
            <div class="flex gap-2 sm:gap-3 items-end">
                <textarea x-model="input" rows="1" placeholder="Ketik pesan... (Enter kirim)"
                          class="input flex-1 resize-none min-h-[40px] sm:min-h-[48px] max-h-32 sm:max-h-40 bg-white/90 text-sm sm:text-base"
                          @keydown.enter.prevent="!$event.shiftKey && send()"
                          @input="autoResize($el)" :disabled="thinking"></textarea>
                <button @click="send()" :disabled="!input.trim() || thinking" class="btn btn-primary px-3 sm:px-5">
                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                    </svg>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function enterpriseBotChat() {
    return {
        sessions: [],
        messages: [],
        activeSession: localStorage.getItem('ai_active_session') || null,
        input: '',
        thinking: false,
        loading: false,
        aiReady: false,
        ollamaModel: '{{ config("services.ollama.model") }}',
        searchQuery: '',
        useDbContext: true,

        // ── Multi-provider state ──
        providers: {},
        selectedProvider: 'auto',
        openProviderSelect: false,
        saving: false,

        async init() {
            await this.checkAi();
            await this.loadSessions();
            if (this.activeSession) {
                await this.loadHistory(this.activeSession);
            } else if (this.sessions.length) {
                await this.selectSession(this.sessions[0].id);
            }
            window.addEventListener('beforeunload', () => {
                if (this.activeSession) {
                    localStorage.setItem('ai_active_session', this.activeSession);
                }
            });
        },

        get activeProviderLabel() {
            if (this.selectedProvider === 'auto') {
                // Find the first online provider
                for (const [name, p] of Object.entries(this.providers)) {
                    if (p.status === 'ok') return this.providerLabel(name);
                }
                return 'Otomatis';
            }
            return this.providerLabel(this.selectedProvider);
        },

        get selectedProviderStatusClass() {
            if (this.selectedProvider === 'auto') {
                for (const [, p] of Object.entries(this.providers)) {
                    if (p.status === 'ok') return 'bg-green-500';
                }
                return 'bg-slate-300';
            }
            const p = this.providers[this.selectedProvider];
            if (!p) return 'bg-slate-300';
            if (p.status === 'ok') return 'bg-green-500';
            if (p.status === 'disabled') return 'bg-slate-300';
            return 'bg-red-400';
        },

        providerLabel(name) {
            const labels = {
                ollama: 'Ollama (Local)',
                groq: 'Groq',
                gemini: 'Google Gemini',
                openrouter: 'OpenRouter',
                deepseek: 'DeepSeek',
                nvidia: 'NVIDIA'
            };
            return labels[name] || name.charAt(0).toUpperCase() + name.slice(1);
        },

        statusColor(name, p) {
            if (p.status === 'ok') return 'bg-gradient-to-br from-green-500 to-emerald-600';
            if (p.status === 'disabled') return 'bg-slate-400';
            return 'bg-gradient-to-br from-red-400 to-rose-500';
        },

        async checkAi() {
            try {
                const r = await apiFetch('/api/ai/status');
                const d = await r.json();
                const data = d.data || {};
                this.providers = data;

                // Determine overall readiness
                let anyOnline = false;
                for (const [, p] of Object.entries(data)) {
                    if (p.status === 'ok') { anyOnline = true; break; }
                }
                this.aiReady = anyOnline;

                // Check saved preference from localStorage
                const saved = localStorage.getItem('ai_chat_provider');
                if (saved && (saved === 'auto' || data[saved])) {
                    this.selectedProvider = saved;
                }
            } catch (e) {
                this.aiReady = false;
                this.providers = {};
            }
        },

        async selectProvider(name) {
            this.selectedProvider = name;
            this.openProviderSelect = false;
            this.saving = true;

            // Save preference to localStorage for this session's chat provider
            localStorage.setItem('ai_chat_provider', name);

            // Save to server via PUT /api/ai/config
            try {
                const useCase = { chatbot: name };
                await apiFetch('/api/ai/config', {
                    method: 'PUT',
                    body: JSON.stringify({ use_case: useCase })
                });
                toast('Provider diubah ke ' + this.providerLabel(name), 'success');
            } catch (e) {
                toast('Gagal menyimpan konfigurasi provider', 'error');
            } finally {
                this.saving = false;
            }
        },

        async loadSessions() {
            const q = this.searchQuery ? '?search=' + encodeURIComponent(this.searchQuery) : '';
            const r = await apiFetch('/ai/sessions' + q);
            const d = await r.json();
            this.sessions = d.sessions || [];
        },

        async newSession() {
            const r = await apiFetch('/ai/sessions', { method: 'POST', body: '{}' });
            const d = await r.json();
            await this.loadSessions();
            await this.selectSession(d.session.id);
        },

        async selectSession(id) {
            this.activeSession = id;
            localStorage.setItem('ai_active_session', id);
            await this.loadHistory(id);
        },

        async loadHistory(id) {
            this.loading = true;
            try {
                const r = await apiFetch('/ai/history/' + id);
                const d = await r.json();
                this.messages = (d.messages || []).map(m => ({
                    id: m.id || Math.random(),
                    role: m.role,
                    content: m.content
                }));
            } catch (e) {
                console.error(e);
            } finally {
                this.loading = false;
                this.$nextTick(() => this.scrollBottom());
            }
        },

        async send() {
            const text = this.input.trim();
            if (!text || this.thinking) return;

            if (!this.activeSession) {
                await this.newSession();
            }

            // Simpan salinan pesan untuk ditampilkan
            const userMsg = { role: 'user', content: text, id: Date.now() };
            this.messages.push(userMsg);
            
            this.input = '';
            this.thinking = true;
            
            // Auto resize kembali ke normal
            const textarea = document.querySelector('textarea');
            if (textarea) textarea.style.height = '48px';

            this.$nextTick(() => this.scrollBottom());

            try {
                const r = await apiFetch('/ai/chat', {
                    method: 'POST',
                    body: JSON.stringify({
                        message: text,
                        session_id: this.activeSession,
                        use_db: this.useDbContext
                    })
                });
                const d = await r.json();
                if (d.success) {
                    // Pastikan pesan user tidak hilang jika terjadi re-render atau fetch lambat
                    // Kita mencari pesan user yang tadi di push, jika tidak ada (misal di-clear), push ulang
                    const exists = this.messages.find(m => m.id === userMsg.id);
                    if (!exists) {
                        this.messages.push(userMsg);
                    }
                    
                    this.messages.push({ role: 'assistant', content: d.reply, id: Date.now() + 1 });
                    this.activeSession = d.session_id;
                    localStorage.setItem('ai_active_session', d.session_id);
                    await this.loadSessions();
                } else {
                    this.messages.push({ role: 'assistant', content: '⚠️ ' + (d.error || 'Gagal') });
                }
            } catch (e) {
                this.messages.push({ role: 'assistant', content: '⚠️ AI tidak dapat dijangkau.' });
            } finally {
                this.thinking = false;
                this.$nextTick(() => this.scrollBottom());
            }
        },

        async renameSession(s) {
            const title = prompt('Nama percakapan:', s.title);
            if (!title) return;
            await apiFetch('/ai/sessions/' + s.id, {
                method: 'PATCH',
                body: JSON.stringify({ title })
            });
            await this.loadSessions();
        },

        async deleteSession(id) {
            if (!confirm('Hapus percakapan ini?')) return;
            await apiFetch('/ai/sessions/' + id, { method: 'DELETE' });
            if (this.activeSession === id) {
                this.activeSession = null;
                this.messages = [];
                localStorage.removeItem('ai_active_session');
            }
            await this.loadSessions();
        },

        copyText(t) {
            navigator.clipboard.writeText(t);
            toast('Disalin ke clipboard', 'success');
        },

        renderMarkdown(text) {
            if (!text) return '';
            let h = text
                .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
                .replace(/```([\s\S]*?)```/g,'<pre class="code-block"><code>$1</code></pre>')
                .replace(/`([^`]+)`/g,'<code class="inline-code">$1</code>')
                .replace(/\*\*(.+?)\*\*/g,'<strong>$1</strong>')
                .replace(/\n/g,'<br>');
            return h;
        },

        formatDate(d) {
            if (!d) return '';
            return new Date(d).toLocaleDateString('id-ID', { day:'numeric', month:'short' });
        },

        scrollBottom() {
            const el = document.getElementById('chat-scroll');
            if (el) el.scrollTop = el.scrollHeight;
        },

        autoResize(el) {
            el.style.height = 'auto';
            el.style.height = Math.min(el.scrollHeight, 160) + 'px';
        }
    };
}
</script>
@endpush
