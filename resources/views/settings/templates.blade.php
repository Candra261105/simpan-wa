@extends('layouts.app')
@section('title', 'Pengaturan Template')

@section('content')
<div x-data="templatePage()" x-init="init()">

    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 sm:gap-0 mb-4 sm:mb-5">
        <div>
            <h1 class="text-lg font-bold text-slate-800">Template Balasan</h1>
            <p class="text-[11px] sm:text-sm text-slate-500">Kelola template balasan cepat untuk dokumentasi chat</p>
        </div>
        <button @click="openForm()" class="btn btn-primary btn-sm text-xs">
            + Tambah Template
        </button>
    </div>

    <div class="card p-3 sm:p-4 mb-4">
        <div class="flex flex-wrap gap-2 sm:gap-3 items-end">
            <div class="min-w-[200px] sm:min-w-[280px]">
                <label class="block text-[9px] sm:text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5 sm:mb-1">Cari</label>
                <input type="text" x-model="search" @input.debounce.300ms="load()"
                       placeholder="Cari template..."
                       class="select select-sm w-full bg-white border-slate-200 text-xs">
            </div>
            <div class="min-w-[140px]">
                <label class="block text-[9px] sm:text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5 sm:mb-1">Kategori</label>
                <select x-model="filterCategory" @change="load()" class="select select-sm w-full bg-white border-slate-200 text-xs">
                    <option value="">Semua</option>
                    <template x-for="cat in categories" :key="cat">
                        <option :value="cat" x-text="cat"></option>
                    </template>
                </select>
            </div>
        </div>
    </div>

    <template x-if="!loading && templates.length === 0">
        <div class="card p-8 text-center">
            <p class="text-sm text-slate-400">Belum ada template. Klik "Tambah Template" untuk membuat.</p>
        </div>
    </template>

    <div class="grid gap-3">
        <template x-for="(tpl, i) in templates" :key="tpl.id">
            <div class="card p-4 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <h3 class="text-sm font-bold text-slate-800" x-text="tpl.title"></h3>
                            <template x-if="tpl.category">
                                <span class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-blue-100 text-blue-700" x-text="tpl.category"></span>
                            </template>
                            <template x-if="tpl.type === 'buttons'">
                                <span class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-amber-100 text-amber-700">Pilihan Bernomor</span>
                            </template>
                            <template x-if="tpl.source === 'faq_cluster'">
                                <span class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-emerald-100 text-emerald-700">Auto FAQ</span>
                            </template>
                        </div>
                        <div class="text-xs text-slate-600 leading-relaxed whitespace-pre-wrap line-clamp-3" x-text="tpl.content"></div>
                        <template x-if="tpl.keywords && tpl.keywords.length">
                            <div class="flex flex-wrap gap-1 mt-2">
                                <template x-for="kw in tpl.keywords" :key="kw">
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-mono bg-slate-100 text-slate-500" x-text="kw"></span>
                                </template>
                            </div>
                        </template>
                    </div>
                    <div class="flex gap-1 shrink-0">
                        <button x-show="!tpl.is_active" @click="publish(tpl)" class="btn btn-primary btn-xs">Review &amp; Terbitkan</button>
                        <button @click="openForm(tpl)" class="btn btn-outline btn-xs" title="Edit">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        </button>
                        <button @click="hapus(tpl)" class="btn btn-outline btn-xs text-red-500" title="Hapus">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>

    {{-- Modal Form --}}
    <template x-teleport="body">
        <div x-show="showForm" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60"
             @click.self="showForm = false" x-cloak>
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto" style="background-color: white !important;">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between" style="background-color: white !important;">
                    <h2 class="text-base font-bold text-slate-800" x-text="editing ? 'Edit Template' : 'Tambah Template'"></h2>
                    <button @click="showForm = false" class="text-slate-400 hover:text-slate-600">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="p-5 space-y-4" style="background-color: white !important;">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Judul</label>
                        <input type="text" x-model="form.title" placeholder="Nama template..."
                               class="input w-full text-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Kategori</label>
                        <input type="text" x-model="form.category" placeholder="Misal: Konsultasi, Data, Umum..."
                               class="input w-full text-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Kata Kunci</label>
                        <div class="flex flex-wrap gap-1 mb-2">
                            <template x-for="(kw, ki) in form.keywords" :key="ki">
                                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs bg-blue-100 text-blue-700">
                                    <span x-text="kw"></span>
                                    <button @click="form.keywords.splice(ki, 1)" class="hover:text-red-500">&times;</button>
                                </span>
                            </template>
                        </div>
                        <div class="flex gap-2">
                            <input type="text" x-model="keywordInput" @keydown.enter.prevent="addKeyword"
                                   placeholder="Tambah kata kunci lalu Enter..."
                                   class="input flex-1 text-xs">
                            <button @click="addKeyword" class="btn btn-outline btn-xs">Tambah</button>
                        </div>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Konten Template</label>
                        <textarea x-model="form.content" rows="6"
                                  placeholder="Tulis template balasan di sini... Gunakan @{{nama}} untuk variabel."
                                  class="input w-full text-sm resize-y"></textarea>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Tipe Template</label>
                            <select x-model="form.type" class="input w-full text-sm">
                                <option value="text">Teks biasa</option>
                                <option value="buttons">Pilihan bernomor (tombol)</option>
                                <option value="quick_reply">Balasan cepat</option>
                            </select>
                        </div>
                        <div x-show="form.type === 'buttons'">
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Pilihan Tombol (maks 3, satu per baris)</label>
                            <textarea x-model="form.buttonsText" rows="3"
                                      placeholder="Contoh:&#10;Minta data statistik&#10;Konsultasi metodologi&#10;Hubungi petugas"
                                      class="input w-full text-xs resize-y"></textarea>
                        </div>
                    </div>
                </div>
                <div class="p-5 border-t border-slate-100 flex justify-end gap-2" style="background-color: white !important;">
                    <button @click="showForm = false" class="btn btn-outline btn-sm">Batal</button>
                    <button @click="save()" :disabled="saving" class="btn btn-primary btn-sm">
                        <template x-if="!saving"><span>Simpan</span></template>
                        <template x-if="saving"><span>Menyimpan...</span></template>
                    </button>
                </div>
            </div>
        </div>
    </template>

</div>
@endsection

@push('scripts')
<script>
function templatePage() {
    return {
        templates: [],
        categories: [],
        search: '',
        filterCategory: '',
        loading: false,
        saving: false,
        showForm: false,
        editing: null,
        keywordInput: '',
        form: { title: '', category: '', content: '', keywords: [], type: 'text', buttonsText: '' },

        async init() {
            await this.loadCategories();
            await this.load();
        },

        async load() {
            this.loading = true;
            try {
                const params = new URLSearchParams();
                params.set('drafts', '1');
                if (this.search) params.set('search', this.search);
                if (this.filterCategory) params.set('category', this.filterCategory);
                const r = await apiFetch('/api/templates?' + params.toString());
                const d = await r.json();
                if (d.success) this.templates = d.data;
            } catch (e) {
                toast('Gagal memuat template', 'error');
            } finally {
                this.loading = false;
            }
        },

        async loadCategories() {
            try {
                const r = await apiFetch('/api/templates/categories');
                const d = await r.json();
                if (d.success) this.categories = d.data;
            } catch (e) {}
        },

        openForm(tpl) {
            if (tpl) {
                this.editing = tpl.id;
                this.form = {
                    title: tpl.title,
                    category: tpl.category || '',
                    content: tpl.content,
                    keywords: tpl.keywords || [],
                    type: tpl.type || 'text',
                    buttonsText: (tpl.buttons || []).map(b => typeof b === 'string' ? b : (b.label || b.text || '')).filter(Boolean).join('\n'),
                };
            } else {
                this.editing = null;
                this.form = { title: '', category: '', content: '', keywords: [], type: 'text', buttonsText: '' };
            }
            this.showForm = true;
        },

        addKeyword() {
            const kw = this.keywordInput.trim().toLowerCase();
            if (kw && !this.form.keywords.includes(kw)) {
                this.form.keywords.push(kw);
            }
            this.keywordInput = '';
        },

        async save() {
            if (!this.form.title.trim() || !this.form.content.trim()) {
                toast('Judul dan konten harus diisi', 'warning');
                return;
            }
            this.saving = true;
            try {
                const url = this.editing ? `/api/templates/${this.editing}` : '/api/templates';
                const method = this.editing ? 'PUT' : 'POST';

                const buttons = this.form.type === 'buttons'
                    ? this.form.buttonsText.split('\n').map(x => x.trim()).filter(Boolean).slice(0, 3).map(label => ({ label }))
                    : null;
                const body = {
                    title: this.form.title.trim(),
                    content: this.form.content.trim(),
                    category: this.form.category.trim() || null,
                    keywords: this.form.keywords,
                    type: this.form.type || 'text',
                    buttons,
                };

                const r = await apiFetch(url, { method, body: JSON.stringify(body) });
                const d = await r.json();

                if (d.success) {
                    toast(d.message, 'success');
                    this.showForm = false;
                    await this.load();
                    await this.loadCategories();
                } else {
                    toast(d.message || 'Gagal menyimpan', 'error');
                }
            } catch (e) {
                toast('Koneksi bermasalah', 'error');
            } finally {
                this.saving = false;
            }
        },

        async publish(tpl) {
            if (!confirm('Sudah memeriksa isi jawaban ini? Terbitkan untuk digunakan petugas?')) return;
            const r = await apiFetch(`/api/templates/${tpl.id}`, {
                method: 'PUT', body: JSON.stringify({ is_active: true })
            });
            if (r.ok) { toast('Template diterbitkan', 'success'); await this.load(); }
        },

        async hapus(tpl) {
            if (!confirm(`Hapus template "${tpl.title}"?`)) return;
            try {
                const r = await apiFetch(`/api/templates/${tpl.id}`, { method: 'DELETE' });
                const d = await r.json();
                if (d.success) {
                    toast(d.message, 'success');
                    await this.load();
                }
            } catch (e) {
                toast('Gagal menghapus', 'error');
            }
        },
    };
}
</script>
@endpush
