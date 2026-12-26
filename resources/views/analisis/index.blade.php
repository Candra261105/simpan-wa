@extends('layouts.app')
@section('title', 'Analisis Pertanyaan')

@push('head')
<link rel="stylesheet" href="{{ asset('css/analisis.css') }}">
@endpush

@section('content')
<div x-data="analisisPage()">

    {{-- Filter Period --}}
    <div class="card p-4 mb-5">
        <div class="flex flex-wrap items-end gap-4">
            <div class="flex-1">
                @include('partials.year-month-filter', ['onChange' => 'onPeriodChange()', 'showReload' => true])
            </div>
            
            @if(auth()->user()->isProvinsi())
            <div class="min-w-[200px]">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Filter Wilayah</label>
                <select x-model="wilayah" @change="onPeriodChange()" class="select select-sm w-full">
                    <option value="">Semua Wilayah</option>
                    @foreach(\App\Support\WilayahCatalog::all() as $w)
                        <option value="{{ $w }}">{{ $w }}</option>
                    @endforeach
                </select>
            </div>
            @endif
        </div>
    </div>

    {{-- Tab Bar --}}
    <div class="analisis-tabs flex items-center justify-between border-b border-slate-200 mb-5">
        <div class="analysis-tab-list" role="group" aria-label="Bagian analisis">
            <button @click="activeTab = 'sentimen'; loadSentimen()"
                    :class="activeTab === 'sentimen' ? 'active' : ''"
                    :aria-pressed="(activeTab === 'sentimen').toString()" class="analisis-tab">Sentimen</button>
            <button @click="switchTab('berulang')"
                    :class="activeTab === 'berulang' ? 'active' : ''"
                    :aria-pressed="(activeTab === 'berulang').toString()" class="analisis-tab">Pertanyaan Berulang</button>
            <button @click="switchTab('faq')"
                    :class="activeTab === 'faq' ? 'active' : ''"
                    :aria-pressed="(activeTab === 'faq').toString()" class="analisis-tab">Kelompok FAQ</button>
        </div>
        
        <div class="flex items-center gap-2 pb-2 pr-2">
            <div class="relative" x-data="{ open: false }">
                <button @click="open = !open" class="btn btn-primary btn-sm flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    Unduh Laporan PDF
                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="open" @click.outside="open = false" 
                     class="absolute right-0 mt-2 w-64 bg-white rounded-xl shadow-2xl border border-slate-200 z-[100] p-4"
                     style="background-color: #ffffff !important; opacity: 1 !important;">
                    <p class="text-[10px] font-bold text-slate-400 uppercase mb-3">Pilih Bagian Laporan</p>
                    <div class="space-y-3">
                        <label class="flex items-center gap-3 cursor-pointer group">
                            <input type="checkbox" value="sentiment" x-model="pdfSections" class="checkbox checkbox-sm checkbox-primary">
                            <span class="text-sm text-slate-600 group-hover:text-bps-600">Analisis Sentimen</span>
                        </label>
                        <label class="flex items-center gap-3 cursor-pointer group">
                            <input type="checkbox" value="faq" x-model="pdfSections" class="checkbox checkbox-sm checkbox-primary">
                            <span class="text-sm text-slate-600 group-hover:text-bps-600">Pertanyaan Berulang</span>
                        </label>
                        <label class="flex items-center gap-3 cursor-pointer group">
                            <input type="checkbox" value="clusters" x-model="pdfSections" class="checkbox checkbox-sm checkbox-primary">
                            <span class="text-sm text-slate-600 group-hover:text-bps-600">Kelompok FAQ</span>
                        </label>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100">
                        <a :href="downloadCombinedPdfUrl" target="_blank" @click="open = false" 
                           class="btn btn-primary btn-sm w-full"
                           :class="!pdfSections.length ? 'opacity-50 pointer-events-none' : ''">
                            Generate PDF
                        </a>
                    </div>
                </div>
            </div>
            <button @click="onPeriodChange()" class="btn btn-outline btn-sm">Perbarui</button>
        </div>
    </div>

    {{-- ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    {{-- Tab: Sentimen ????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    {{-- ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    <div x-show="activeTab === 'sentimen'">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="card p-5 lg:col-span-2">
                <h3 class="font-bold text-slate-700 font-display mb-4">Tren Sentimen Harian</h3>
                <div class="relative h-56">
                    <div id="sentTrendChart" class="cortex-chart-host"></div>
                    <div x-show="sentLoading" class="absolute inset-0 flex items-center justify-center bg-white/80">
                        <div class="spinner"></div>
                    </div>
                    <div x-show="!sentLoading && !hasSentTrend"
                         class="absolute inset-0 flex items-center justify-center text-sm text-slate-400">
                        Data sentimen belum tersedia untuk periode ini
                    </div>
                </div>
            </div>
            <div class="card p-5">
                <h3 class="font-bold text-slate-700 font-display mb-4">Distribusi</h3>
                <div class="relative h-40">
                    <div id="sentDistChart" class="cortex-chart-host"></div>
                    <div x-show="!sentLoading && !hasSentDist"
                         class="absolute inset-0 flex items-center justify-center text-sm text-slate-400">
                        Belum ada distribusi sentimen
                    </div>
                </div>
                <div class="space-y-2 mt-4">
                    <div class="flex justify-between text-sm items-center">
                        <span class="text-green-600 font-semibold flex items-center gap-1">
                            <span class="w-2.5 h-2.5 rounded-full bg-green-500 inline-block"></span> Positif
                        </span>
                        <span class="font-bold" x-text="sentTotals.positif"></span>
                    </div>
                    <div class="flex justify-between text-sm items-center">
                        <span class="text-slate-500 font-semibold flex items-center gap-1">
                            <span class="w-2.5 h-2.5 rounded-full bg-slate-400 inline-block"></span> Netral
                        </span>
                        <span class="font-bold" x-text="sentTotals.netral"></span>
                    </div>
                    <div class="flex justify-between text-sm items-center">
                        <span class="text-red-500 font-semibold flex items-center gap-1">
                            <span class="w-2.5 h-2.5 rounded-full bg-red-500 inline-block"></span> Negatif
                        </span>
                        <span class="font-bold" x-text="sentTotals.negatif"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    {{-- Tab: Pertanyaan Berulang ???????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    {{-- ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    <div x-show="activeTab === 'berulang'">

        {{-- AI Info Badge --}}
        <div class="ai-info-badge">
            <span class="text-2xl">🤖</span>
            <div>
                <strong>Analisis Pertanyaan Berulang</strong> —
                Sistem mengelompokkan pertanyaan berdasarkan kesamaan jawaban & konteks topik,
                serta menghitung frekuensi kemunculan sebagai bahan evaluasi dan penyusunan FAQ PST.
            </div>
        </div>

        {{-- Action Bar --}}
        <div class="faq-action-bar">
            <span class="text-sm text-slate-500">
                Menampilkan pertanyaan dengan minimal 2 kemunculan
            </span>
            <div class="flex gap-2 ml-auto">
                <button @click="loadBerulang(true)" class="btn btn-outline btn-sm">🔄 Refresh</button>
            </div>
        </div>

        {{-- Stat Cards --}}
        <div class="faq-stat-grid" x-show="!berulangLoading">
            <div class="faq-stat-card">
                <div class="faq-stat-num text-bps-600" x-text="berulangStats.total_faq"></div>
                <div class="faq-stat-label">Topik Terdeteksi</div>
            </div>
            <div class="faq-stat-card">
                <div class="faq-stat-num text-purple-600" x-text="fmtNum(berulangStats.total_similar)"></div>
                <div class="faq-stat-label">Total Frekuensi</div>
            </div>
        </div>

        {{-- Frekuensi Bar Chart (Top 10) --}}
        <div class="card p-5 mb-5" x-show="!berulangLoading && berulangItems.length > 0">
            <h3 class="font-bold text-slate-700 font-display mb-4 text-sm">
                📊 Grafik Frekuensi Top 10 Pertanyaan
            </h3>
            <div class="space-y-2">
                <template x-for="(item, idx) in berulangItems.slice(0, 10)" :key="idx">
                    <div class="trend-bar-wrap">
                        <div class="trend-bar-label" :title="item.question" x-text="item.question"></div>
                        <div class="trend-bar-bg">
                            <div class="trend-bar-fill"
                                 :style="'width:' + Math.round((item.frequency / maxFreq) * 100) + '%'"></div>
                        </div>
                        <div class="trend-bar-count" x-text="item.frequency + 'x'"></div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Loading --}}
        <div x-show="berulangLoading" class="space-y-3">
            <template x-for="i in 5" :key="i">
                <div class="faq-card p-4">
                    <div class="shimmer h-4 w-3/4 mb-3"></div>
                    <div class="shimmer h-3 w-full mb-2"></div>
                    <div class="shimmer h-3 w-2/3"></div>
                </div>
            </template>
        </div>

        {{-- FAQ List --}}
        <div x-show="!berulangLoading">
            <template x-if="berulangItems.length === 0">
                <div class="card p-12 text-center">
                    <div class="text-5xl mb-4">🔍</div>
                    <p class="text-slate-600 font-semibold">Belum ada pertanyaan berulang terdeteksi</p>
                    <p class="text-slate-400 text-sm mt-2">
                        Muncul saat minimal 2 percakapan memiliki jawaban sama atau konteks pertanyaan serupa
                    </p>
                </div>
            </template>

            <template x-for="(item, idx) in berulangItems" :key="item.id + item.source + item.group_type">
                <div class="faq-card" :id="'faq-item-' + idx">

                    {{-- Header --}}
                    <div class="faq-card-header">
                        <div class="faq-rank"
                             :class="{ 'top-1': idx === 0, 'top-2': idx === 1, 'top-3': idx === 2 }"
                             x-text="idx + 1"></div>
                        <div class="faq-question" x-text="item.question"></div>
                        <div class="faq-freq-badge">
                            🔥 <span x-text="item.frequency + 'x'"></span>
                        </div>
                    </div>

                    {{-- Frekuensi Bar --}}
                    <div class="faq-freq-bar">
                        <div class="faq-freq-bar-fill"
                             :style="'width:' + Math.min(100, Math.round((item.frequency / maxFreq) * 100)) + '%'">
                        </div>
                    </div>

                    {{-- Body --}}
                    <div class="faq-card-body">
                        <div class="faq-answer">
                            <span class="text-xs font-semibold text-slate-400 block mb-1">💬 Jawaban:</span>
                            <span x-text="item.answer"></span>
                        </div>
                        <div class="faq-tags">
                            <span class="faq-tag faq-tag-cat" x-text="item.category"></span>
                            <span class="faq-tag faq-tag-type"
                                  x-text="item.group_type === 'same_answer' ? '✓ Jawaban Sama' : (item.group_type === 'multi_contact' ? '👥 Multi Kontak' : '≈ Konteks Sama')"></span>
                            <span class="faq-tag faq-tag-src"
                                  x-text="item.source === 'template' ? '📋 Template' : (item.source === 'recorded' ? '🎙️ Rekaman' : '💾 Database')"></span>
                            <template x-if="item.contact_count > 1">
                                <span class="faq-tag" style="background:#f0fdf4;color:#16a34a"
                                      x-text="item.contact_count + ' kontak berbeda'"></span>
                            </template>
                        </div>
                    </div>

                    {{-- Actions --}}
                    <div class="faq-card-actions">
                        <button class="btn btn-outline btn-sm"
                                @click="toggleVariations(idx, item)"
                                x-text="openVariations === idx ? '🔼 Sembunyikan Variasi' : '🔽 Lihat Variasi (' + (item.samples?.length || 0) + ')'">
                        </button>
                        <template x-if="item.source === 'recorded'">
                            <button class="btn btn-ghost btn-sm text-red-500 hover:bg-red-50" 
                                    @click="deleteBerulang(item)">
                                🗑️ Hapus
                            </button>
                        </template>
                        <template x-if="item.source !== 'recorded'">
                             <button class="btn btn-ghost btn-sm text-slate-400 hover:text-red-500" 
                                    @click="deleteBerulang(item)">
                                🗑️
                            </button>
                        </template>
                        <span class="text-xs text-slate-400 ml-auto" x-text="'📅 ' + (item.period || '—')"></span>
                    </div>

                    {{-- Variasi Panel --}}
                    <div :id="'var-panel-' + idx" class="faq-variations" :class="{ 'show': openVariations === idx }">
                        <div x-show="variationsLoading && openVariations === idx" class="flex items-center gap-2 py-2">
                            <div class="spinner spinner-sm"></div>
                            <span class="text-sm text-slate-400">Memuat variasi...</span>
                        </div>
                        <div x-show="!variationsLoading || openVariations !== idx">
                            <p class="text-xs font-semibold text-slate-500 mb-2">
                                Variasi pertanyaan serupa yang pernah diajukan:
                            </p>
                            <ul>
                                <template x-for="(s, si) in (currentVariations || [])" :key="si">
                                    <li x-text="s"></li>
                                </template>
                                <template x-if="!currentVariations || currentVariations.length === 0">
                                    <li class="italic text-slate-400">Belum ada variasi tersimpan untuk pertanyaan ini</li>
                                </template>
                            </ul>
                        </div>
                    </div>
                </div>
            </template>
        </div>

    </div>

    {{-- Edit FAQ Modal - Perfect Fixed Center, Lock Scroll (Moved Outside Main Container) --}}
    <template x-teleport="body">
        <div x-show="showEditModal" 
             x-cloak
             class="modal-overlay-root"
             style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 99999; transform: none;"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @keydown.escape.window="showEditModal = false"
             x-init="
                 $watch('showEditModal', value => {
                     if (value) {
                         const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
                         document.body.style.paddingRight = scrollbarWidth + 'px';
                         document.body.style.overflow = 'hidden';
                         document.body.style.position = 'fixed';
                         document.body.style.width = '100%';
                         document.body.style.top = `-${window.scrollY}px`;
                         document.body.dataset.scrollY = window.scrollY;
                     } else {
                         const scrollY = document.body.dataset.scrollY || 0;
                         document.body.style.paddingRight = '';
                         document.body.style.overflow = '';
                         document.body.style.position = '';
                         document.body.style.width = '';
                         document.body.style.top = '';
                         window.scrollTo(0, parseInt(scrollY));
                         delete document.body.dataset.scrollY;
                     }
                 });
             ">
            
            <!-- Backdrop - Darker, No Scroll -->
            <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(15, 23, 42, 0.75); backdrop-filter: blur(4px);"
                 @click="showEditModal = false"></div>
            
            <!-- Modal Container - Absolute Center, Lock Position -->
            <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; display: flex; align-items: center; justify-content: center; padding: 1rem; pointer-events: none; overflow: hidden;">
                
                <!-- Modal Dialog - Pure White, Solid, Lock Center -->
                <div class="relative bg-white rounded-2xl w-full max-w-2xl"
                     style="box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.6); max-height: 90vh; display: flex; flex-direction: column; pointer-events: auto;"
                     @click.stop
                     x-transition:enter="transition ease-out duration-300 delay-75"
                     x-transition:enter-start="opacity-0 scale-90 translate-y-8"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-200"
                     x-transition:leave-start="opacity-100 scale-100"
                     x-transition:leave-end="opacity-0 scale-95">
                    
                    <!-- Header - Solid White -->
                    <div class="flex-shrink-0 px-8 py-6 border-b border-slate-200 bg-white rounded-t-2xl">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex-1">
                                <div class="flex items-center gap-3 mb-2">
                                    <div class="w-11 h-11 rounded-xl bg-blue-600 flex items-center justify-center flex-shrink-0 shadow-lg shadow-blue-600/30">
                                        <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </div>
                                    <div>
                                        <h3 class="text-xl font-bold text-slate-900">Personalisasi Label Pertanyaan</h3>
                                        <p class="text-xs text-slate-500 mt-0.5 font-medium">
                                            Pilih variasi terbaik untuk ditampilkan di dashboard
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <button @click="showEditModal = false" 
                                    class="w-10 h-10 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 hover:text-slate-700 transition-all flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Body - Scrollable, Pure White Background -->
                    <div class="flex-1 overflow-y-auto p-8 bg-white custom-scrollbar">
                        <!-- Loading State -->
                        <div x-show="variationsLoading" class="flex flex-col items-center justify-center py-20 text-slate-400">
                            <div class="spinner mb-4"></div>
                            <span class="text-sm font-medium">Memuat daftar variasi...</span>
                        </div>
                        
                        <!-- Empty State -->
                        <template x-if="!variationsLoading && currentVariations.length === 0">
                            <div class="text-center py-20">
                                <div class="w-24 h-24 mx-auto mb-5 rounded-2xl bg-slate-100 flex items-center justify-center">
                                    <svg class="w-12 h-12 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                    </svg>
                                </div>
                                <p class="text-slate-700 font-bold text-lg mb-2">Tidak ada variasi pertanyaan lain</p>
                                <p class="text-sm text-slate-500">Belum ada variasi kalimat yang tersimpan untuk pertanyaan ini</p>
                            </div>
                        </template>
                        
                        <!-- Variations List -->
                        <div class="space-y-3" x-show="!variationsLoading && currentVariations.length > 0">
                            <p class="text-sm font-semibold text-slate-600 mb-4">Pilih salah satu variasi:</p>
                            <template x-for="(v, vi) in currentVariations" :key="vi">
                                <label class="relative flex items-start gap-4 p-5 rounded-xl border-2 transition-all cursor-pointer group bg-white"
                                       :class="editingItem.question === v ? 'border-blue-600 bg-blue-50 shadow-lg shadow-blue-100' : 'border-slate-200 hover:border-blue-400 hover:bg-slate-50 hover:shadow-md'">
                                    <input type="radio" 
                                           x-model="editingItem.question" 
                                           :value="v" 
                                           class="mt-1 w-5 h-5 text-blue-600 focus:ring-2 focus:ring-blue-600 focus:ring-offset-2 cursor-pointer">
                                    <div class="flex-1 min-w-0">
                                        <span class="text-sm text-slate-800 leading-relaxed block font-medium" x-text="v"></span>
                                        <div x-show="editingItem.question === v" 
                                             class="mt-3 pt-3 border-t border-blue-200"
                                             x-transition>
                                            <span class="text-xs text-blue-700 font-bold flex items-center gap-1.5 bg-blue-100 px-3 py-1.5 rounded-lg inline-flex">
                                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                                </svg>
                                                Dipilih sebagai label utama
                                            </span>
                                        </div>
                                    </div>
                                </label>
                            </template>
                        </div>
                    </div>
                    
                    <!-- Footer - Solid White -->
                    <div class="flex-shrink-0 px-8 py-5 bg-white border-t border-slate-200 flex items-center justify-end gap-3 rounded-b-2xl">
                        <button @click="showEditModal = false" 
                                class="px-6 py-3 rounded-xl border-2 border-slate-300 bg-white text-slate-700 font-bold text-sm hover:bg-slate-50 hover:border-slate-400 transition-all">
                            Batal
                        </button>
                        <button @click="saveEdit()" 
                                :disabled="savingEdit || variationsLoading || !editingItem.question"
                                class="px-8 py-3 rounded-xl bg-blue-600 text-white font-bold text-sm hover:bg-blue-700 disabled:bg-slate-300 disabled:cursor-not-allowed transition-all shadow-lg hover:shadow-xl disabled:shadow-none"
                                :class="(savingEdit || variationsLoading || !editingItem.question) ? 'opacity-60' : ''">
                            <span x-show="!savingEdit" class="flex items-center gap-2">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                                Simpan Pilihan
                            </span>
                            <span x-show="savingEdit" class="flex items-center gap-2">
                                <span class="spinner spinner-xs" style="border-color: rgba(255,255,255,0.3); border-top-color: white;"></span>
                                Menyimpan...
                            </span>
                        </button>
                    </div>
                </div>
                
            </div>
        </div>
    </template>
    {{-- End Edit FAQ Modal --}}

    {{-- ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    {{-- Tab: Cluster FAQ AI ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    {{-- ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    <div x-show="activeTab === 'faq'">

        <div class="ai-info-badge">
            <span class="text-2xl">🤖</span>
            <div>
                <strong>Cluster Topik FAQ (AI Agent)</strong> —
                AI menganalisis isi percakapan dan mengelompokkan ke dalam topik-topik utama
                secara otomatis. Klik <em>"Jalankan Analisis AI"</em> untuk memperbarui hasil clustering.
            </div>
        </div>

        <div class="faq-action-bar">
            <span class="text-sm text-slate-500" x-text="faqClusters.length ? faqClusters.length + ' cluster ditemukan' : 'Belum ada cluster'"></span>
            <div class="flex gap-2 ml-auto">
                <button @click="runClustering()" :disabled="clustering" class="btn btn-primary btn-sm flex items-center gap-1.5">
                    <template x-if="!clustering">
                        <span>🚀 Jalankan Analisis AI</span>
                    </template>
                    <template x-if="clustering">
                        <span class="flex items-center gap-2">
                            <span class="spinner spinner-sm"></span> Menganalisis...
                        </span>
                    </template>
                </button>
            </div>
        </div>

        <div x-show="faqLoading" class="flex justify-center py-16"><div class="spinner"></div></div>

        <div x-show="!faqLoading">
            {{-- Word Cloud & Topics --}}
            <div class="card p-5 mb-5 bg-gradient-to-br from-slate-800 to-slate-900 text-white border-0">
                <h3 class="font-bold font-display mb-4 text-sm flex items-center gap-2">
                    <span>☁️ Topik Utama (Word Cloud)</span>
                </h3>
                <div class="flex flex-wrap gap-2">
                    <template x-for="word in wordCloud" :key="word.text">
                        <span class="px-3 py-1.5 rounded-lg font-medium transition-all hover:scale-110"
                              :style="`font-size: ${Math.max(12, Math.min(24, 10 + (word.weight * 2)))}px; background: rgba(255,255,255,${Math.max(0.1, Math.min(0.4, word.weight / (wordCloud[0]?.weight || 1)))})`"
                              x-text="word.text"></span>
                    </template>
                </div>
            </div>

            <template x-if="faqClusters.length === 0">
                <div class="card p-12 text-center">
                    <div class="text-5xl mb-4">🤖💭</div>
                    <p class="text-slate-600 font-semibold">Belum ada cluster FAQ</p>
                    <p class="text-slate-400 text-sm mt-2 mb-5">Klik "Jalankan Analisis AI" untuk memulai</p>
                    <p class="text-xs text-slate-300">Membutuhkan Ollama aktif dan minimal 10 pesan masuk</p>
                </div>
            </template>

            {{-- Cluster chart - horizontal bars --}}
            <div class="card p-5 mb-5" x-show="faqClusters.length > 0">
                <h3 class="font-bold text-slate-700 font-display mb-4 text-sm">📊 Sebaran Topik</h3>
                <div class="space-y-2">
                    <template x-for="(cl, ci) in faqClusters.slice(0, 8)" :key="cl.id">
                        <div class="trend-bar-wrap">
                            <div class="trend-bar-label" x-text="cl.question_cluster"></div>
                            <div class="trend-bar-bg">
                                <div class="trend-bar-fill"
                                     :style="'width:' + Math.round((cl.frequency / (faqClusters[0]?.frequency || 1)) * 100) + '%'">
                                </div>
                            </div>
                            <div class="trend-bar-count" x-text="cl.frequency + 'x'"></div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="cluster-grid">
                <template x-for="(cluster, ci) in faqClusters" :key="cluster.id">
                    <div class="cluster-card">
                        <div class="flex items-start justify-between gap-2 mb-2">
                            <div class="cluster-name" x-text="cluster.question_cluster"></div>
                            <div class="cluster-freq">
                                🔥 <span x-text="cluster.frequency + 'x'"></span>
                            </div>
                        </div>
                        <template x-if="cluster.sample_questions && cluster.sample_questions.length">
                            <ul class="cluster-samples">
                                <template x-for="(q, qi) in cluster.sample_questions" :key="qi">
                                    <li class="group">
                                        <span class="flex-1" x-text="q"></span>
                                        <button @click="removeSample(cluster, qi)" class="opacity-0 group-hover:opacity-100 text-slate-300 hover:text-red-500 transition-opacity">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                            </svg>
                                        </button>
                                    </li>
                                </template>
                            </ul>
                        </template>
                        <p class="text-xs text-slate-400 mt-3" x-text="'Diperbarui: ' + fmtDate(cluster.last_updated)"></p>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}
    {{-- ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????? --}}

</div>
@endsection

@push('scripts')
<script>
function analisisPage() {
    const urlTab = new URLSearchParams(window.location.search).get('tab');

    return {
        activeTab: urlTab === 'berulang' ? 'berulang' : (urlTab || 'sentimen'),

        // Period
        year: '{{ date("Y") }}', month: '{{ date("n") }}', wilayah: '',

        // Sentimen
        sentLoading: true,
        hasSentTrend: false, hasSentDist: false,
        sentData: [], sentTotals: { positif: 0, netral: 0, negatif: 0 },

        // Berulang
        berulangLoading: false,
        berulangItems: [], berulangLoaded: false,
        berulangStats: { total_faq: 0, total_similar: 0, from_database: 0, from_template: 0, from_recorded: 0 },

        // Variasi
        openVariations: null,
        variationsLoading: false,
        currentVariations: [],

        // FAQ Cluster (AI)
        faqLoading: false, faqClusters: [], wordCloud: [], clustering: false,
        
        // PDF Export
        pdfSections: ['sentiment', 'faq', 'clusters'],

        // Edit Mode
        showEditModal: false,
        editingItem: { id: null, question: '', answer: '' },
        savingEdit: false,


        // ── Computed ──────────────────────────────────────────────────────────────────────────────────────────────────────────────────
        get maxFreq() {
            return Math.max(1, ...this.berulangItems.map(i => i.frequency || 0));
        },

        get downloadCombinedPdfUrl() {
            const p = new URLSearchParams({ 
                year: this.year,
                sections: this.pdfSections.join(',')
            });
            if (this.month) p.set('month', this.month);
            if (this.wilayah) p.set('wilayah', this.wilayah);
            return `/api/faq/pdf?${p}`;
        },

        // ?????? Init ??????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????
        init() {
            if (this.activeTab === 'berulang') {
                this.loadBerulang();
            } else {
                this.loadSentimen();
            }
        },

        switchTab(tab) {
            this.activeTab = tab;
            if (tab === 'berulang') this.loadBerulang();
            else if (tab === 'faq') this.loadFaq();

        },

        // ?????? Period Change ???????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????
        async onPeriodChange() {
            this.berulangLoaded = false;
            this.faqClusters    = [];
            if (this.activeTab === 'berulang')  await this.loadBerulang(true);
            else if (this.activeTab === 'faq')  await this.loadFaq(true);
            else await this.loadSentimen();
        },

        periodParams() {
            const p = new URLSearchParams({ year: this.year });
            if (this.month) p.set('month', this.month);
            if (this.wilayah) p.set('wilayah', this.wilayah);
            return p;
        },

        // ?????? Sentimen ??????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????
        async loadSentimen() {
            this.sentLoading = true;
            try {
                const r = await apiFetch(`/api/analisis/sentiment?${this.periodParams()}`);
                this.sentData = await r.json();
                await window.whenChartReady?.();
                this.$nextTick(() => requestAnimationFrame(() => this.renderSentCharts()));
            } catch (e) { toast('Gagal memuat data sentimen', 'error'); }
            finally { this.sentLoading = false; }
        },

        renderSentCharts() {
            const charts = window.cortexCharts;
            if (!charts) return;

            const totals = { positif: 0, netral: 0, negatif: 0 };
            (this.sentData || []).forEach(d => {
                totals[d.sentiment] = (totals[d.sentiment] || 0) + Number(d.count || 0);
            });
            this.sentTotals = totals;
            this.hasSentDist = (totals.positif + totals.netral + totals.negatif) > 0;

            const dateMap = {};
            (this.sentData || []).forEach(d => {
                if (!dateMap[d.date]) dateMap[d.date] = { positif: 0, netral: 0, negatif: 0 };
                dateMap[d.date][d.sentiment] = Number(d.count || 0);
            });
            const dates = Object.keys(dateMap).sort().slice(-30);
            this.hasSentTrend = dates.length > 0;

            if (this.hasSentTrend) {
                const labels = dates.map(d => new Date(d).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' }));
                charts.lineChart('sentTrendChart', {
                    labels,
                    series: [
                        { name: 'Positif', values: dates.map(d => dateMap[d]?.positif || 0), color: '#22c55e' },
                        { name: 'Netral',  values: dates.map(d => dateMap[d]?.netral  || 0), color: '#94a3b8' },
                        { name: 'Negatif', values: dates.map(d => dateMap[d]?.negatif || 0), color: '#ef4444' },
                    ],
                    height: 224,
                });
            } else {
                charts.destroy?.('sentTrendChart');
            }

            if (this.hasSentDist) {
                charts.doughnutChart('sentDistChart', {
                    height: 160,
                    segments: [
                        { label: 'Positif', value: totals.positif, color: '#22c55e' },
                        { label: 'Netral',  value: totals.netral,  color: '#94a3b8' },
                        { label: 'Negatif', value: totals.negatif, color: '#ef4444' },
                    ],
                });
            } else {
                charts.destroy?.('sentDistChart');
            }
        },

        // ?????? Pertanyaan Berulang ?????????????????????????????????????????????????????????????????????????????????????????????????????????????????????
        async loadBerulang(force = false) {
            if (this.berulangLoaded && !force) return;
            this.berulangLoading = true;
            this.openVariations  = null;
            try {
                const r = await apiFetch(`/api/analisis/repeated-questions?${this.periodParams()}`);
                const d = await r.json();
                this.berulangItems = d.items || [];
                this.berulangStats = {
                    total_faq:     d.total_faq || 0,
                    total_similar: d.total_similar || 0,
                    from_database: d.from_database || 0,
                    from_template: d.from_template || 0,
                    from_recorded: d.from_recorded || 0,
                };
                this.berulangLoaded = true;
            } catch (e) { toast('Gagal memuat pertanyaan berulang', 'error'); }
            finally { this.berulangLoading = false; }
        },

        useAsTemplate(item) {
            const q = encodeURIComponent(item.question);
            const a = encodeURIComponent(item.answer);
            window.location.href = '{{ '/analisis?tab=berulang' }}?prefill_q=' + q + '&prefill_a=' + a;
        },

        async toggleVariations(idx, item, forEdit = false) {
            if (!forEdit && this.openVariations === idx) {
                this.openVariations = null;
                return;
            }

            if (!forEdit) this.openVariations = idx;
            this.currentVariations = item.samples || [];

            if (item.samples && item.samples.length > 0) return;

            this.variationsLoading = true;
            try {
                let url = `/api/faq/${item.id}/variations?source=${item.source}`;
                if (item.source === 'database') {
                    url += '&question=' + encodeURIComponent(item.question)
                         + '&answer='   + encodeURIComponent(item.answer);
                }
                const r = await apiFetch(url);
                const d = await r.json();
                this.currentVariations = d.samples || [];
                // Update the item itself so next time it's instant
                item.samples = this.currentVariations;
            } catch (e) {
                toast('Gagal memuat variasi', 'error');
            } finally {
                this.variationsLoading = false;
            }
        },

        async deleteBerulang(item) {
            if (!confirm('Hapus data statistik untuk pertanyaan ini?')) return;
            
            try {
                let url = `/api/faq/${item.id}`;
                const params = new URLSearchParams();
                
                // Selalu kirim question dan answer untuk identifikasi
                if (item.question) params.set('question', item.question);
                if (item.answer) params.set('answer', item.answer);
                if (item.source) params.set('source', item.source);
                
                if (params.toString()) {
                    url += `?${params.toString()}`;
                }

                const r = await apiFetch(url, { method: 'DELETE' });
                
                if (!r.ok) {
                    const errorText = await r.text();
                    throw new Error(`Server error: ${r.status} - ${errorText}`);
                }
                
                const d = await r.json();
                
                if (d.success) {
                    toast('Data berhasil dihapus ✓', 'success');
                    
                    // Remove dari array lokal IMMEDIATELY
                    this.berulangItems = this.berulangItems.filter(i => {
                        // Match by ID atau by question+answer
                        if (i.id === item.id) return false;
                        if (i.question === item.question && i.answer === item.answer) return false;
                        return true;
                    });
                    
                    // Update stats
                    this.berulangStats.total_faq = Math.max(0, this.berulangStats.total_faq - 1);
                    this.berulangStats.total_similar = Math.max(0, this.berulangStats.total_similar - (item.frequency || 1));
                } else {
                    toast(d.error || 'Gagal menghapus data', 'error');
                }
            } catch (e) {
                console.error('Delete error:', e);
                toast('Gagal menghapus: ' + e.message, 'error');
            }
        },

        async editBerulang(item, isCluster = false) {
            this.editingItem = { 
                id: item.id, 
                question: item.question || item.question_cluster, 
                answer: item.answer || '???',
                source: isCluster ? 'database' : (item.source || 'recorded'),
                original_question: item.question || item.question_cluster,
                original_answer: item.answer || '???',
                is_cluster: isCluster
            };
            this.showEditModal = true;
            
            // Load variations immediately if not already present
            if (isCluster) {
                this.currentVariations = item.sample_questions || [];
            } else if (!item.samples || item.samples.length === 0) {
                await this.toggleVariations(null, item, true);
            } else {
                this.currentVariations = item.samples;
            }
        },

        async saveEdit() {
            if (!this.editingItem.question) {
                toast('Harap pilih salah satu pertanyaan', 'warning');
                return;
            }

            this.savingEdit = true;
            try {
                let url = '';
                let body = { 
                    question: this.editingItem.question,
                    source: this.editingItem.source,
                    original_question: this.editingItem.original_question,
                    original_answer: this.editingItem.original_answer
                };

                // Deteksi ID UUID vs Numeric
                const isUuid = String(this.editingItem.id).includes('-');
                const isNewOrDynamic = !this.editingItem.id || isUuid || this.editingItem.source === 'database';

                if (this.editingItem.is_cluster || isNewOrDynamic) {
                    url = '/api/faq/' + (this.editingItem.id || 'new');
                    body = { 
                        question: this.editingItem.question,
                        original_question: this.editingItem.original_question,
                        original_answer: this.editingItem.original_answer,
                        source: 'database'
                    };
                } else {
                    url = '/api/faq/' + this.editingItem.id;
                }

                const r = await apiFetch(url, {
                    method: 'PUT',
                    body: JSON.stringify(body)
                });
                
                const d = await r.json();
                if (d.success) {
                    toast('Berhasil diperbarui! ✓', 'success');
                    
                    // Update item di array lokal IMMEDIATELY
                    const idx = this.berulangItems.findIndex(item => 
                        item.id === this.editingItem.id || 
                        (item.question === this.editingItem.original_question && 
                         item.answer === this.editingItem.original_answer)
                    );
                    
                    if (idx !== -1) {
                        this.berulangItems[idx].question = this.editingItem.question;
                    }
                    
                    // Update cluster jika ada
                    const clusterIdx = this.faqClusters.findIndex(c => c.id === this.editingItem.id);
                    if (clusterIdx !== -1) {
                        this.faqClusters[clusterIdx].question_cluster = this.editingItem.question;
                    }
                    
                    this.showEditModal = false;
                    
                    // Reload di background (optional)
                    setTimeout(() => {
                        this.loadBerulang(true);
                        this.loadFaq(true);
                    }, 500);
                } else {
                    toast(d.error || 'Gagal menyimpan', 'error');
                }
            } catch (e) {
                console.error('Save edit error:', e);
                toast('Error: ' + e.message, 'error');
            } finally {
                this.savingEdit = false;
            }
        },

        async runClustering() {
            if (this.clustering) return;
            if (!confirm('Jalankan analisis AI sekarang? Proses ini mungkin memakan waktu beberapa saat.')) return;

            this.clustering = true;
            try {
                const r = await apiFetch(`/api/analisis/faq/cluster?${this.periodParams()}`, { method: 'POST' });
                const d = await r.json();
                if (d.success) {
                    toast('Analisis AI selesai', 'success');
                    this.loadFaq(true);
                } else {
                    toast(d.error || 'Gagal menjalankan analisis', 'error');
                }
            } catch (e) {
                toast('Gagal menghubungi server', 'error');
            } finally {
                this.clustering = false;
            }
        },

        async loadFaq(force = false) {
            if (this.faqClusters.length && !force) return;
            this.faqLoading = true;
            try {
                const r = await apiFetch(`/api/analisis/faq?${this.periodParams()}`);
                const d = await r.json();
                this.faqClusters = d.clusters || [];
                this.wordCloud = d.word_cloud || [];
            } catch (e) { toast('Gagal memuat cluster FAQ', 'error'); }
            finally { this.faqLoading = false; }
        },

        async deleteCluster(cluster) {
            if (!confirm(`Hapus cluster "${cluster.question_cluster}"?`)) return;

            try {
                const r = await apiFetch(`/api/faq/cluster/${cluster.id}`, { method: 'DELETE' });
                const d = await r.json();
                if (d.success) {
                    toast('Cluster berhasil dihapus', 'success');
                    this.faqClusters = this.faqClusters.filter(c => c.id !== cluster.id);
                }
            } catch (e) { toast('Gagal menghapus cluster', 'error'); }
        },

        async removeSample(cluster, index) {
            if (!confirm('Hapus pertanyaan ini dari cluster?')) return;

            const newSamples = [...cluster.sample_questions];
            newSamples.splice(index, 1);

            try {
                const r = await apiFetch(`/api/faq/cluster/${cluster.id}/samples`, {
                    method: 'PUT',
                    body: JSON.stringify({ samples: newSamples })
                });
                const d = await r.json();
                if (d.success) {
                    cluster.sample_questions = newSamples;
                    toast('Pertanyaan dihapus dari cluster', 'success');
                }
            } catch (e) { toast('Gagal memperbarui sampel', 'error'); }
        },

        // ?????? Helpers ?????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????????
        fmtDate: d => window.fmtDate(d),
        fmtNum:  n => window.fmtNum(n),
    };
}
</script>
@endpush
