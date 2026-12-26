@extends('layouts.app')
@section('title', 'Basis Pengetahuan / FAQ')
@section('content')
<div x-data="knowledgeReview()" x-init="load()" class="space-y-4">
    <div class="page-header">
        <div class="page-header-left">
            <h1>Basis pengetahuan dan FAQ</h1>
            <p>Siapkan jawaban, tinjau isinya, lalu terbitkan untuk digunakan dalam layanan.</p>
        </div>
    </div>
    <div class="card p-5">
        <p class="text-sm"><strong>Sebelum diterbitkan:</strong> periksa kebenaran jawaban dan hapus nama, nomor telepon, serta informasi pribadi.</p>
        <div class="faq-toolbar">
            <div><label class="input-label" for="faq-status">Status</label>
            <select id="faq-status" x-model="status" @change="load()" class="input" aria-label="Status versi FAQ">
                <option value="">Semua status</option><option value="draft">Draf</option>
                <option value="review">Menunggu review</option><option value="published">Diterbitkan</option><option value="archived">Diarsipkan</option>
            </select></div>
            <div><label class="input-label" for="faq-search">Pencarian</label>
            <input id="faq-search" type="search" x-model="search" @input.debounce.400ms="load()" class="input" placeholder="Pertanyaan atau jawaban" aria-label="Cari FAQ"></div>
            <button @click="editId=null; form={question:'',answer:'',confidence:0.75};showForm=true" class="btn btn-primary">Tambah Draf</button>
            <a href="{{ route('settings.templates') }}" class="btn btn-outline">Template Balasan</a>
        </div>
    </div>
    <form x-show="showForm" @submit.prevent="save()" class="card p-5 space-y-3" x-cloak>
        <label class="block">Pertanyaan <input required maxlength="500" x-model="form.question" class="input w-full"></label>
        <label class="block">Jawaban <textarea required x-model="form.answer" rows="6" class="input w-full"></textarea></label>
        <label class="block">Keyakinan (0–1, minimal 0,75 untuk bot otomatis)
            <input type="number" min="0" max="1" step="0.01" x-model.number="form.confidence" class="input">
        </label>
        <div class="flex gap-2"><button class="btn btn-primary" :disabled="busy">Simpan Draf</button>
            <button type="button" @click="showForm=false" class="btn btn-outline">Batal</button></div>
    </form>
    <p x-show="loading" role="status">Memuat versi FAQ…</p>
    <p x-show="!loading && !items.length" class="card p-5">Belum ada versi FAQ sesuai filter.</p>
    <template x-for="item in items" :key="item.id">
        <article class="card faq-version p-5 space-y-3">
            <div class="flex flex-wrap justify-between gap-2">
                <h2 class="font-bold" x-text="item.question"></h2>
                <span class="badge" :data-status="item.status" x-text="labels[item.status] + ' · v' + item.version"></span>
            </div>
            <p class="whitespace-pre-wrap text-sm" x-text="item.answer"></p>
            <p class="text-xs" x-text="(item.wilayah || 'Umum') + ' · Keyakinan: ' + (item.confidence ?? 'belum dinilai')"></p>
            <div class="flex flex-wrap gap-2">
                <button x-show="item.status === 'draft'" @click="edit(item)" class="btn btn-outline btn-sm">Sunting</button>
                <button x-show="item.status === 'draft'" @click="action(item,'submit-review')" class="btn btn-primary btn-sm" :disabled="busy">Ajukan Review</button>
                <button x-show="item.status === 'review'" @click="action(item,'publish')" class="btn btn-success btn-sm" :disabled="busy">Setujui &amp; Terbitkan</button>
                <button x-show="item.status !== 'archived'" @click="action(item,'archive')" class="btn btn-outline btn-sm" :disabled="busy">Arsipkan</button>
            </div>
        </article>
    </template>
</div>
@endsection
@push('scripts')
<script>
function knowledgeReview() {
    return {
        items: [], loading: true, busy: false, status: '', search: '', showForm: false, editId: null,
        form: { question: '', answer: '', confidence: 0.75 },
        labels: { draft: 'Draf', review: 'Review', published: 'Diterbitkan', archived: 'Diarsipkan' },
        async load() {
            this.loading = true;
            try {
                const r = await apiFetch('/api/faq-versions?' + new URLSearchParams({ status: this.status, search: this.search, limit: 100 }));
                const data = await r.json();
                if (!r.ok) throw new Error();
                this.items = data.data || [];
            } catch { toast('Gagal memuat versi FAQ', 'error'); }
            finally { this.loading = false; }
        },
        edit(item) {
            this.editId = item.id;
            this.form = { question: item.question, answer: item.answer, confidence: item.confidence ?? 0.75 };
            this.showForm = true;
        },
        async save() {
            this.busy = true;
            try {
                const r = await apiFetch('/api/faq-versions' + (this.editId ? '/' + this.editId : ''), {
                    method: this.editId ? 'PUT' : 'POST', body: JSON.stringify(this.form)
                });
                if (!r.ok) throw new Error();
                this.showForm = false; await this.load(); toast('Draf disimpan', 'success');
            } catch { toast('Draf gagal disimpan; periksa isian.', 'error'); }
            finally { this.busy = false; }
        },
        async action(item, action) {
            if (action === 'publish' && !confirm('Jawaban sudah benar, disetujui, dan bebas data pribadi?')) return;
            if (action === 'archive' && !confirm('Arsipkan versi ini?')) return;
            this.busy = true;
            try {
                const r = await apiFetch(`/api/faq-versions/${item.id}/${action}`, { method: 'POST' });
                if (!r.ok) throw new Error();
                await this.load(); toast('Status FAQ diperbarui', 'success');
            } catch { toast('Perubahan status gagal', 'error'); }
            finally { this.busy = false; }
        }
    };
}
</script>
@endpush
