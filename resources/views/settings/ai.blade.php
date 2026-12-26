@extends('layouts.app')
@section('title', 'Pengaturan AI')

@push('head')
<style>
    .provider-card {
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        contain: layout style; /* Performance: CSS Containment */
    }
    .provider-card:hover {
        border-color: var(--brand);
    }
    .provider-card.disabled {
        opacity: 0.6;
        filter: grayscale(0.5);
    }
    .pulse-dot {
        animation: pulse-dot 2s infinite;
    }
    @keyframes pulse-dot {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.5; }
    }
    .provider-icon {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
    }
    .use-case-row {
        transition: all 0.2s;
    }
    .use-case-row:hover {
        background: rgba(59, 130, 246, 0.05);
    }
    .status-badge {
        transition: all 0.3s;
    }
    .config-panel {
        max-height: 0;
        overflow: hidden;
        transition: max-height 0.4s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.3s, padding 0.3s;
        opacity: 0;
    }
    .config-panel.open {
        max-height: 600px;
        opacity: 1;
        padding-top: 1rem;
    }
    .provider-select {
        appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%236b7280'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 0.75rem center;
        background-size: 1rem;
        padding-right: 2.5rem;
    }
    .smart-key-panel {
        position: relative;
        overflow: hidden;
        background: var(--surface);
        border-color: var(--border);
        border-radius: var(--radius-lg);
        box-shadow: none;
    }
    .smart-key-panel::before {
        content: none;
        position: absolute;
        inset: -80px auto auto -80px;
        width: 220px;
        height: 220px;
        border-radius: 999px;
        background: radial-gradient(circle, rgba(0,48,135,.16), transparent 66%);
        pointer-events: none;
    }
    .smart-key-orb {
        background: #075985;
        box-shadow: none;
    }
    @keyframes smartFloat {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-8px); }
    }
</style>
@endpush

@section('content')
<div x-data="aiSettings()" class="max-w-5xl mx-auto space-y-6">

    {{-- Header --}}
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 font-display">Pengaturan AI</h1>
            <p class="text-sm text-slate-500">Kelola penyedia kecerdasan buatan dan konfigurasi model untuk setiap fitur.</p>
        </div>
        <button @click="refreshAll()" :disabled="refreshing"
                class="btn btn-secondary text-sm flex items-center gap-2">
            <svg :class="refreshing ? 'animate-spin' : ''" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
            </svg>
            <span x-text="refreshing ? 'Memuat...' : 'Refresh Status'"></span>
        </button>
    </div>

    {{-- Smart Auto-Detect API Key --}}
    <div class="smart-key-panel rounded-2xl border border-blue-100 shadow-sm p-5 md:p-6">
        <div class="relative z-10 grid grid-cols-1 lg:grid-cols-[1fr_auto] gap-5 items-center">
            <div class="flex items-start gap-4">
                <div class="smart-key-orb w-12 h-12 rounded-2xl flex items-center justify-center text-2xl shadow-glow"
                     style="color: white;">
                    @include('partials.icons.shield')
                </div>
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold text-slate-800">Tambahkan penyedia AI</h2>
                    <p class="text-sm text-slate-500 mt-1">Masukkan kunci API untuk mendeteksi penyedia, memeriksa model, dan menyimpan kunci secara terenkripsi.</p>
                    <div class="mt-4 grid grid-cols-1 md:grid-cols-[1fr_auto] gap-3">
                        <input x-model="smartKey"
                               @keydown.enter.prevent="detectApiKey()"
                               :disabled="smartLoading"
                               type="password"
                               class="input bg-white/90"
                                placeholder="Tempel kunci API di sini…" aria-label="Kunci API penyedia"
                               autocomplete="off">
                        <div class="flex gap-2">
                            <button @click="detectApiKey()"
                                    :disabled="smartLoading || !smartKey.trim()"
                                    class="btn btn-primary justify-center flex-1 md:min-w-[180px]">
                                <svg x-show="smartLoading" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                </svg>
                                <span x-text="smartLoading ? 'Memeriksa…' : 'Deteksi & Tambahkan'"></span>
                            </button>
                            <button @click="showManualForm = !showManualForm"
                                    class="btn btn-secondary px-3"
                                    title="Konfigurasi manual" aria-label="Buka konfigurasi manual">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    {{-- Manual Configuration Form --}}
                    <div x-show="showManualForm" 
                         x-transition:enter="transition ease-out duration-300"
                         x-transition:enter-start="opacity-0 transform -translate-y-4"
                         x-transition:enter-end="opacity-100 transform translate-y-0"
                         class="mt-6 p-5 bg-white/50 border border-blue-100 rounded-xl space-y-4 shadow-inner">
                        <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                            <span>Konfigurasi Manual</span>
                            <span class="text-[10px] font-normal text-slate-500 bg-blue-50 px-2 py-0.5 rounded-full">Anthropic-Compatible</span>
                        </h3>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Nama <span class="text-red-500">*</span></label>
                                <input x-model="manual.label" type="text" class="input text-sm bg-white" placeholder="e.g. My Custom Provider">
                                <p class="text-[10px] text-slate-400">A friendly label for this node.</p>
                            </div>
                            <div class="space-y-1">
                                <label class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Prefix <span class="text-red-500">*</span></label>
                                <input x-model="manual.prefix" type="text" class="input text-sm bg-white" placeholder="e.g. custom">
                                <p class="text-[10px] text-slate-400">Used as the provider prefix for model IDs.</p>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Base URL <span class="text-red-500">*</span></label>
                            <input x-model="manual.base_url" type="text" class="input text-sm bg-white" placeholder="https://api.example.com/v1">
                            <p class="text-[10px] text-slate-400">Use the base URL (ending in /v1) for your Anthropic-compatible API. The system will append /messages.</p>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">API Key <span class="text-red-500">*</span></label>
                                <input x-model="manual.api_key" type="password" class="input text-sm bg-white" placeholder="your-api-key">
                                <p class="text-[10px] text-slate-400">Your secret API Key.</p>
                            </div>
                            <div class="space-y-1">
                                <label class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Model ID (optional)</label>
                                <input x-model="manual.model_id" type="text" class="input text-sm bg-white" placeholder="e.g. claude-3-haiku">
                                <p class="text-[10px] text-slate-400">If provider lacks /models endpoint, enter a model ID to validate.</p>
                            </div>
                        </div>

                        <div class="flex justify-end pt-2">
                            <button @click="saveManualProvider()"
                                    :disabled="manualLoading || !manual.label || !manual.prefix || !manual.base_url || !manual.api_key"
                                    class="btn btn-primary btn-sm px-6">
                                <svg x-show="manualLoading" class="w-3 h-3 animate-spin mr-2" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                </svg>
                                <span x-text="manualLoading ? 'Validating...' : 'Simpan Konfigurasi'"></span>
                            </button>
                        </div>
                    </div>
                    <div x-show="smartLoading" class="mt-3 text-sm text-blue-700 font-medium">
                        Detecting provider and validating key...
                    </div>
                    <div x-show="smartError" x-text="smartError" class="mt-3 bg-red-50 border border-red-200 text-red-700 rounded-lg px-3 py-2 text-sm"></div>
                </div>
            </div>
            <div class="hidden lg:block text-right text-xs text-slate-500 space-y-1">
                <div class="font-semibold text-slate-700">Didukung</div>
                <div>OpenRouter • Groq • Anthropic</div>
                <div>OpenAI • DeepSeek • NVIDIA</div>
            </div>
        </div>
    </div>

    {{-- Saved API Keys List --}}
    <div x-show="savedKeys.length > 0" class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
            <div>
                <h3 class="font-bold text-slate-800 text-sm">🔑 API Key Tersimpan</h3>
                <p class="text-[10px] text-slate-500 mt-0.5">Daftar kredensial yang berhasil dideteksi dan dihubungkan.</p>
            </div>
            <span class="text-[10px] font-mono text-slate-400 bg-white px-2 py-1 rounded-md border border-slate-100" x-text="savedKeys.length + ' keys stored'"></span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 text-slate-500 uppercase tracking-wider font-semibold">
                        <th class="px-5 py-3 border-b border-slate-100">Provider & Label</th>
                        <th class="px-5 py-3 border-b border-slate-100">Status</th>
                        <th class="px-5 py-3 border-b border-slate-100">Models</th>
                        <th class="px-5 py-3 border-b border-slate-100">Model Aktif</th>
                        <th class="px-5 py-3 border-b border-slate-100">Kecepatan</th>
                        <th class="px-5 py-3 border-b border-slate-100">Token</th>
                        <th class="px-5 py-3 border-b border-slate-100">Last Checked</th>
                        <th class="px-5 py-3 border-b border-slate-100 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <template x-for="key in savedKeys" :key="key.id">
                        <tr class="hover:bg-slate-50/50 transition">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-2">
                                    <div class="w-6 h-6 rounded-md flex items-center justify-center text-xs" 
                                         :style="`background: ${providerMeta[key.ai_provider_slug]?.gradient || '#94a3b8'}; color: white;`"
                                         x-text="providerMeta[key.ai_provider_slug]?.emoji || '🤖'"></div>
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-700 truncate" x-text="key.label"></div>
                                        <div class="text-[10px] text-slate-400 uppercase" x-text="key.ai_provider_slug"></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                <span :class="statusClass(key.computed_status || key.status)" 
                                      class="px-2 py-0.5 rounded-full font-semibold border text-[11px] whitespace-nowrap inline-flex items-center gap-1"
                                      x-html="statusBadge(key.computed_status || key.status)"></span>
                                <div x-show="key.status_message" class="text-[10px] text-slate-400 mt-0.5 max-w-[140px] truncate" x-text="key.status_message"></div>
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono bg-slate-100 px-1.5 py-0.5 rounded text-slate-600" x-text="key.models_count"></span>
                                    <span class="text-slate-400">models</span>
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                <input x-model="key.preferred_model" @change="updateApiKey(key)" class="input text-xs min-w-[220px]" placeholder="Model aktif">
                            </td>
                            <td class="px-5 py-3">
                                <template x-if="key.response_time_ms">
                                    <div class="flex items-center gap-1">
                                        <span class="font-mono text-xs font-semibold" 
                                              :class="key.response_time_ms < 500 ? 'text-green-600' : key.response_time_ms < 2000 ? 'text-yellow-600' : 'text-red-600'"
                                              x-text="key.response_time_ms + 'ms'"></span>
                                        <span class="text-[10px] text-slate-400">respons</span>
                                    </div>
                                </template>
                                <template x-if="!key.response_time_ms">
                                    <span class="text-[10px] text-slate-300">—</span>
                                </template>
                            </td>
                            <td class="px-5 py-3">
                                <div class="w-28 bg-slate-100 rounded-full h-2 overflow-hidden">
                                    <div class="h-2" :class="key.token_percent > 80 ? 'bg-red-500' : key.token_percent > 50 ? 'bg-yellow-500' : 'bg-green-500'" :style="`width:${key.token_percent || 0}%`"></div>
                                </div>
                                <div class="text-[10px] text-slate-400 mt-1" x-text="(key.tokens_used || 0) + ' / ' + (key.monthly_token_limit || '∞')"></div>
                            </td>
                            <td class="px-5 py-3 text-slate-400 font-mono" x-text="fmtDate(key.last_checked_at)"></td>
                            <td class="px-5 py-3 text-right flex items-center justify-end gap-1">
                                <button @click="toggleKeyActive(key)" 
                                        :title="key.is_active ? 'Nonaktifkan' : 'Aktifkan'"
                                        class="p-2 rounded-lg transition"
                                        :class="key.is_active ? 'text-slate-400 hover:text-yellow-600 hover:bg-yellow-50' : 'text-slate-300 hover:text-green-600 hover:bg-green-50'">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                    </svg>
                                </button>
                                <button @click="deleteApiKey(key.id)" 
                                        class="p-2 text-slate-400 hover:text-red-500 hover:bg-red-50 rounded-lg transition"
                                        title="Hapus API Key">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Konfigurasi Per Use-Case --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-lg font-bold text-slate-800">Penyedia untuk setiap fitur</h2>
                <p class="text-xs text-slate-500">Pilih provider yang berbeda untuk setiap jenis tugas AI.</p>
            </div>
            <span class="text-xs text-slate-400 bg-slate-100 px-2 py-1 rounded-full">{{ count(config('ai.use_cases', [])) }} fitur</span>
        </div>

        <div class="space-y-2">
            <template x-for="(value, useCase) in useCases" :key="useCase">
                <div class="use-case-row flex items-center justify-between p-3 rounded-xl">
                    <div>
                        <div class="text-sm font-medium text-slate-700" x-text="useCaseLabels[useCase] || useCase"></div>
                        <div class="text-xs text-slate-400" x-text="useCaseDescriptions[useCase] || ''"></div>
                    </div>
                    <select x-model="useCases[useCase]"
                            @change="saveUseCase(useCase, $event.target.value)"
                            class="provider-select text-sm border border-slate-200 rounded-lg px-3 py-2 bg-white min-w-[140px]">
                        <option value="auto">Otomatis (bawaan)</option>
                        <template x-for="(p, name) in providers" :key="name">
                            <option :value="name"
                                    :disabled="!p.available"
                                    x-text="`${p.emoji} ${p.label}`"></option>
                        </template>
                    </select>
                </div>
            </template>
        </div>
    </div>

    {{-- Informasi Sistem --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
        <h2 class="text-lg font-bold text-slate-800 mb-4">Informasi Sistem</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="space-y-2">
                <div class="flex justify-between text-sm">
                    <span class="text-slate-500">Default Provider</span>
                    <span class="font-semibold" x-text="systemInfo.default_provider || 'auto'"></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-slate-500">Fallback Chain</span>
                    <span class="text-xs text-slate-600" x-text="fallbackChainLabel"></span>
                </div>
            </div>
            <div class="space-y-2">
                <div class="flex justify-between text-sm">
                    <span class="text-slate-500">Fallback Enabled</span>
                    <span :class="systemInfo.fallback_enabled ? 'text-green-600' : 'text-red-500'"
                          class="font-semibold" x-text="systemInfo.fallback_enabled ? 'Ya' : 'Tidak'"></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-slate-500">Provider Terkoneksi</span>
                    <span class="font-semibold" style="color: var(--brand)" x-text="connectedCount + ' / ' + totalCount"></span>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function aiSettings() {
    return {
        providers: {},
        useCases: {},
        systemInfo: {},
        get fallbackChainLabel() {
            const priorities = this.systemInfo.fallback_priority;
            if (!priorities || typeof priorities !== 'object') return 'Belum diatur';
            const names = Array.isArray(priorities) ? priorities
                : Object.entries(priorities).sort((a, b) => Number(a[1]) - Number(b[1])).map(([name]) => name);
            return names.join(' → ') || 'Belum diatur';
        },
        openConfig: null,
        refreshing: false,
        smartKey: '',
        smartLoading: false,
        smartError: '',
        savedKeys: [],
        showManualForm: false,
        manualLoading: false,
        manual: {
            label: '',
            prefix: '',
            base_url: '',
            api_key: '',
            model_id: ''
        },

        useCaseLabels: {
            'chatbot': 'Asisten petugas',
            // 'customer_reply': '📨 Auto Reply WA', // REMOVED - No longer used
            'analysis': 'Analisis dashboard',
            'faq_clustering': 'Pengelompokan FAQ',
            'sentiment': 'Analisis sentimen',
            'transcription': 'Transkripsi audio',
            // 'template_select': '📝 Pemilihan Template', // REMOVED - No longer used
        },

        useCaseDescriptions: {
            'chatbot': 'Menjawab chat admin di halaman Bot Chat AI',
            // 'customer_reply': 'Membalas otomatis pesan WhatsApp pelanggan', // REMOVED
            'analysis': 'Generate insight dan analisis data dashboard',
            'faq_clustering': 'Mengelompokkan pertanyaan berulang',
            'sentiment': 'Analisis sentimen pesan pelanggan',
            'transcription': 'Transkripsi voice note ke teks',
            // 'template_select': 'Memilih template jawaban terbaik', // REMOVED
        },

        get connectedCount() {
            return Object.values(this.providers).filter(p => p.available).length;
        },

        get totalCount() {
            return Object.keys(this.providers).length;
        },

        providerMeta: {
            ollama: { emoji: '🦙', gradient: 'linear-gradient(135deg, #f97316, #ef4444)', label: 'Ollama (Local)' },
            groq: { emoji: '⚡', gradient: 'linear-gradient(135deg, #8b5cf6, #6366f1)', label: 'Groq' },
            gemini: { emoji: '🔮', gradient: 'linear-gradient(135deg, #4285f4, #34a853)', label: 'Google Gemini' },
            openrouter: { emoji: '🛤️', gradient: 'linear-gradient(135deg, #ec4899, #f59e0b)', label: 'OpenRouter' },
            deepseek: { emoji: '🧠', gradient: 'linear-gradient(135deg, #14b8a6, #0d9488)', label: 'DeepSeek' },
            nvidia: { emoji: '💚', gradient: 'linear-gradient(135deg, #76b900, #5a9400)', label: 'NVIDIA' },
        },

        async init() {
            await this.loadConfig();
            await this.loadStatus();
            await this.loadSavedKeys();
        },

        async loadSavedKeys() {
            try {
                const r = await apiFetch('/api/ai/smart-api-key');
                const d = await r.json();
                if (d.success) {
                    this.savedKeys = d.data;
                }
            } catch (e) {
                console.error('Gagal memuat API Keys:', e);
            }
        },

        async loadConfig() {
            try {
                const r = await apiFetch('/api/ai/config');
                const d = await r.json();
                if (d.success) {
                    this.systemInfo = d.data;
                    this.useCases = { ...d.data.use_cases };
                }
            } catch (e) {
                toast('Gagal memuat konfigurasi AI', 'error');
            }
        },

        async loadStatus() {
            try {
                const r = await apiFetch('/api/ai/status');
                const d = await r.json();
                if (d.success) {
                    const statusData = d.data;
                    Object.entries(statusData).forEach(([name, data]) => {
                        const meta = this.providerMeta[name] || { emoji: '🤖', gradient: 'linear-gradient(135deg, #94a3b8, #64748b)', label: name };
                        this.providers[name] = {
                            ...data,
                            ...meta,
                            status_text: data.status === 'ok' ? 'Sehat' : (data.status === 'disabled' ? 'Dinonaktifkan' : 'Error'),
                            available: data.available && data.status === 'ok',
                            response_time: data.response_time
                        };
                    });
                }
            } catch (e) {
                toast('Gagal memuat status AI', 'error');
            }
        },

        async refreshAll() {
            this.refreshing = true;
            await Promise.all([this.loadConfig(), this.loadStatus(), this.loadSavedKeys()]);
            this.refreshing = false;
            toast('Status diperbarui', 'success');
        },

        toggleConfig(name) {
            this.openConfig = this.openConfig === name ? null : name;
        },

        async saveUseCase(useCase, provider) {
            try {
                // Simpan ke session agar konsisten selama sesi berlangsung
                const r = await apiFetch('/api/ai/config', {
                    method: 'PUT',
                    body: JSON.stringify({ use_case: { [useCase]: provider } })
                });
                const d = await r.json();
                if (d.success) {
                    toast(`Routing ${this.useCaseLabels[useCase] || useCase} → ${provider}`, 'success');
                } else {
                    toast('Gagal menyimpan konfigurasi', 'error');
                }
            } catch (e) {
                toast('Gagal menyimpan: ' + e.message, 'error');
            }
        },

        async detectApiKey() {
            if (!this.smartKey.trim()) return;

            this.smartLoading = true;
            this.smartError = '';

            try {
                const r = await apiFetch('/api/ai/smart-api-key', {
                    method: 'POST',
                    body: JSON.stringify({ api_key: this.smartKey.trim() })
                });
                const d = await r.json();

                if (!r.ok || !d.success) {
                    throw new Error(d.error || 'Invalid API Key. Validation failed.');
                }

                toast(`Successfully connected to ${d.provider_label}! ${d.models_count} models loaded.`, 'success');
                this.smartKey = '';
                await this.refreshAll();
            } catch (e) {
                this.smartError = 'Invalid API Key. Validation failed.';
                toast(e.message || this.smartError, 'error');
            } finally {
                this.smartLoading = false;
            }
        },

        async updateApiKey(key) {
            try {
                const r = await apiFetch(`/api/ai/smart-api-key/${key.id}`, {
                    method: 'PUT',
                    body: JSON.stringify({ preferred_model: key.preferred_model })
                });
                const d = await r.json();
                if (d.success) toast('Model aktif diperbarui', 'success');
                else toast(d.error || 'Gagal memperbarui API key', 'error');
            } catch (e) {
                toast('Error: ' + e.message, 'error');
            }
        },

        async deleteApiKey(id) {
            if (!confirm('Hapus API Key ini? Semua model terkait juga akan dihapus.')) return;

            try {
                const r = await apiFetch(`/api/ai/smart-api-key/${id}`, {
                    method: 'DELETE'
                });
                const d = await r.json();
                if (d.success) {
                    toast('API Key berhasil dihapus', 'success');
                    await this.refreshAll();
                } else {
                    toast(d.error || 'Gagal menghapus API Key', 'error');
                }
            } catch (e) {
                toast('Error: ' + e.message, 'error');
            }
        },

        async saveManualProvider() {
            this.manualLoading = true;
            try {
                const r = await apiFetch('/api/ai/manual-provider', {
                    method: 'POST',
                    body: JSON.stringify(this.manual)
                });
                const d = await r.json();
                if (d.success) {
                    toast('Konfigurasi manual berhasil disimpan', 'success');
                    this.showManualForm = false;
                    this.manual = { label: '', prefix: '', base_url: '', api_key: '', model_id: '' };
                    await this.refreshAll();
                } else {
                    toast(d.error || 'Gagal menyimpan konfigurasi', 'error');
                }
            } catch (e) {
                toast('Error: ' + e.message, 'error');
            } finally {
                this.manualLoading = false;
            }
        },

        statusClass(status) {
            const map = {
                'valid': 'bg-green-50 text-green-600 border-green-200',
                'active': 'bg-green-50 text-green-600 border-green-200',
                'exhausted': 'bg-red-50 text-red-600 border-red-200',
                'error': 'bg-red-50 text-red-600 border-red-200',
                'disabled': 'bg-slate-100 text-slate-500 border-slate-200',
                'pending': 'bg-yellow-50 text-yellow-600 border-yellow-200',
                'rate_limited': 'bg-orange-50 text-orange-600 border-orange-200',
            };
            return map[status] || 'bg-slate-50 text-slate-500 border-slate-200';
        },

        statusBadge(status) {
            const icons = {
                'valid': '✅',
                'active': '✅',
                'exhausted': '🔴',
                'error': '❌',
                'disabled': '⏸️',
                'pending': '⏳',
                'rate_limited': '⏱️',
            };
            const labels = {
                'valid': 'Aktif',
                'active': 'Aktif',
                'exhausted': 'Habis',
                'error': 'Error',
                'disabled': 'Nonaktif',
                'pending': 'Pending',
                'rate_limited': 'Rate Limit',
            };
            const icon = icons[status] || '❓';
            const label = labels[status] || status;
            return `${icon} ${label}`;
        },

        async toggleKeyActive(key) {
            const newState = !key.is_active;
            const action = newState ? 'Aktifkan' : 'Nonaktifkan';
            if (!confirm(`${action} API Key "${key.label}"?`)) return;

            try {
                const r = await apiFetch(`/api/ai/smart-api-key/${key.id}/toggle-active`, {
                    method: 'PUT',
                    body: JSON.stringify({ is_active: newState })
                });
                const d = await r.json();
                if (d.success) {
                    key.is_active = newState;
                    toast(d.message || `${action} berhasil`, 'success');
                } else {
                    toast(d.error || 'Gagal', 'error');
                }
            } catch (e) {
                toast('Error: ' + e.message, 'error');
            }
        },
    };
}
</script>
@endpush
