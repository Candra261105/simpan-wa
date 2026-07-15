@extends('layouts.app')
@section('title', 'Text-to-Speech')

@section('content')
<div x-data="ttsPage()" x-init="init()" class="max-w-5xl mx-auto space-y-5">

    {{-- ═══ Balas Pesan Audio WA ═══════════════════════════════════════ --}}
    <div class="card p-5">
        <div class="flex items-center justify-between gap-3 mb-4 flex-wrap">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-orange-100 flex items-center justify-center">
                    <span class="text-2xl">🎙️</span>
                </div>
                <div>
                    <h2 class="font-bold text-slate-800 font-display">Balas Pesan Audio WhatsApp</h2>
                    <p class="text-sm text-slate-500">Baca transkrip → cocokkan template / pertanyaan berulang → AI → kirim teks + suara ke pelanggan</p>
                </div>
            </div>
            <button type="button" @click="loadAudios(true)" class="btn btn-outline btn-sm" :disabled="audioLoading">
                🔄 Refresh
            </button>
        </div>

        <div x-show="!serverTtsReady" class="bg-amber-50 border border-amber-200 rounded-xl p-3 mb-4 text-sm text-amber-800">
            ⚠️ TTS server (edge-tts) belum terpasang — balasan <strong>teks ke WA</strong> tetap bisa. Transkripsi audio memakai <strong>API Groq/OpenAI</strong> (lihat <code>.env</code>), bukan Whisper lokal.
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-5 gap-4 min-h-[320px]">
            {{-- Daftar audio masuk --}}
            <div class="lg:col-span-2 border border-slate-200 rounded-xl overflow-hidden flex flex-col max-h-[480px]">
                <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                    Pesan Audio Masuk
                </div>
                <div class="flex-1 overflow-y-auto" x-show="audioLoading">
                    <div class="py-10 text-center"><div class="spinner mx-auto"></div></div>
                </div>
                <div class="flex-1 overflow-y-auto" x-show="!audioLoading">
                    <template x-if="audioList.length === 0">
                        <p class="text-sm text-slate-400 text-center py-10 px-3">Belum ada pesan audio</p>
                    </template>
                    <template x-for="item in audioList" :key="item.id">
                        <button type="button"
                                @click="selectAudio(item)"
                                class="w-full text-left px-3 py-3 border-b border-slate-100 hover:bg-teal-50 transition"
                                :class="selected?.id === item.id ? 'bg-teal-50 border-l-4 border-l-teal-500' : ''">
                            <div class="font-semibold text-sm text-slate-800 truncate" x-text="item.contact"></div>
                            <div class="text-xs text-slate-500 mt-0.5 truncate"
                                 x-text="item.transcription || '(belum ada transkrip)'"></div>
                            <div class="text-xs text-slate-400 mt-1" x-text="fmtDate(item.timestamp)"></div>
                        </button>
                    </template>
                </div>
            </div>

            {{-- Detail + transkrip + balas --}}
            <div class="lg:col-span-3 border border-slate-200 rounded-xl p-4 flex flex-col">
                <template x-if="!selected">
                    <div class="flex-1 flex items-center justify-center text-slate-400 text-sm text-center py-16">
                        Pilih pesan audio di kiri untuk melihat transkrip dan membalas
                    </div>
                </template>

                <template x-if="selected">
                    <div class="space-y-4 flex-1 flex flex-col">
                        <div>
                            <p class="text-xs text-slate-500">Pengirim</p>
                            <p class="font-bold text-slate-800" x-text="selected.contact"></p>
                            <p class="text-xs font-mono text-slate-500 mt-0.5" x-text="selected.contact_number"></p>
                        </div>

                        <template x-if="selected.media_url">
                            <div>
                                <p class="text-xs font-semibold text-slate-600 mb-1">Audio asli</p>
                                <audio :src="selected.media_url" controls class="w-full max-h-12"></audio>
                            </div>
                        </template>

                        <div class="bg-slate-50 rounded-xl p-3 border border-slate-200">
                            <p class="text-xs font-semibold text-slate-600 mb-1">📝 Transkrip</p>
                            <p class="text-sm text-slate-800 leading-relaxed whitespace-pre-wrap"
                               x-text="selected.transcription || 'Transkrip belum tersedia. Isi balasan manual di bawah.'"></p>
                        </div>

                        <template x-if="selected.summary">
                            <div class="bg-blue-50 rounded-xl p-3 border border-blue-100">
                                <p class="text-xs font-semibold text-blue-700 mb-1">🤖 Ringkasan AI</p>
                                <p class="text-sm text-blue-900" x-text="selected.summary"></p>
                            </div>
                        </template>

                        <template x-if="selected.answer_source">
                            <div class="bg-teal-50 rounded-xl p-3 border border-teal-100 text-xs text-teal-800">
                                <span class="font-semibold">Sumber jawaban:</span>
                                <span x-text="sourceLabel(selected.answer_source)"></span>
                                <span x-show="insightLoading" class="ml-2 text-slate-500">memuat…</span>
                            </div>
                        </template>

                        <div class="flex-1">
                            <label class="block text-sm font-semibold text-slate-700 mb-1.5">Teks balasan</label>
                            <textarea x-model="replyText" rows="4" class="input resize-none w-full"
                                      placeholder="Tulis jawaban untuk dikirim ke WhatsApp pengirim audio..."></textarea>
                        </div>

                        {{-- Preview Audio TTS --}}
                        <div x-show="previewAudioUrl" class="bg-teal-50 border border-teal-200 rounded-lg p-3">
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <p class="text-xs font-semibold text-teal-700">🎧 Preview Audio TTS</p>
                                <button @click="previewAudioUrl = null; if (previewAudioElement) previewAudioElement.pause()" 
                                        class="text-teal-600 hover:text-teal-800 text-xs">
                                    ✕ Tutup
                                </button>
                            </div>
                            <audio :src="previewAudioUrl" controls class="w-full max-h-10 mb-2" x-ref="previewAudio"></audio>
                            <div class="flex gap-2">
                                <a :href="previewAudioUrl" :download="`tts-${Date.now()}.mp3`" 
                                   class="btn btn-sm btn-success flex-1 justify-center">
                                    💾 Download MP3
                                </a>
                                <button @click="playPreview()" class="btn btn-sm btn-outline px-3">
                                    ▶️ Play
                                </button>
                            </div>
                        </div>

                        {{-- Convert to Audio Button --}}
                        <div class="flex flex-wrap gap-2 pt-1">
                            <button type="button"
                                    @click="convertToAudio()"
                                    :disabled="!replyText.trim() || converting || !serverTtsReady"
                                    class="btn btn-info flex-1 min-w-[140px] justify-center">
                                <span x-show="!converting">🎵 Convert ke Audio</span>
                                <span x-show="converting">Mengonversi...</span>
                            </button>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button type="button"
                                    @click="sendReply('text')"
                                    :disabled="!replyText.trim() || sending"
                                    class="btn btn-primary w-full justify-center">
                                <span x-show="!sending">💬 Kirim Teks ke WA</span>
                                <span x-show="sending">Mengirim...</span>
                            </button>
                        </div>
                        <p class="text-xs text-slate-400">
                            Balasan dikirim ke <span class="font-mono" x-text="selected.contact_number"></span> via sesi WhatsApp Anda.
                        </p>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <div>
        @include('ai_chats.table')
    </div>


    </div>
</div>
@endsection

@push('scripts')
<script>
function ttsPage() {
    return {
        audioList: [], audioLoading: true, selected: null,
        replyText: '', sending: false, sendMode: 'text',
        serverTtsReady: false, insightLoading: false,
        converting: false, previewAudioUrl: null, previewAudioElement: null,

        async init() {
            await this.loadAudios();
        },

        async loadAudios(force = false) {
            this.audioLoading = true;
            try {
                const r = await apiFetch('/api/tts/pending-audios');
                const d = await r.json();
                this.audioList = d.items || [];
                this.serverTtsReady = !!d.server_tts_ready;
                if (this.selected) {
                    const fresh = this.audioList.find(i => i.id === this.selected.id);
                    if (fresh) this.selected = fresh;
                }
            } catch (e) {
                toast('Gagal memuat pesan audio', 'error');
            } finally {
                this.audioLoading = false;
            }
        },

        async selectAudio(item) {
            this.selected = item;
            this.replyText = '';
            this.previewAudioUrl = null;
            this.insightLoading = true;
            try {
                const r = await apiFetch(`/api/tts/chats/${item.id}`);
                const d = await r.json();
                if (d.chat) {
                    this.selected = d.chat;
                    this.replyText = d.chat.suggested_answer
                        || d.chat.tts_text
                        || d.chat.summary
                        || d.chat.transcription
                        || '';
                }
            } catch (e) {
                toast('Gagal memuat transkrip / saran jawaban', 'error');
                this.replyText = item.transcription || '';
            } finally {
                this.insightLoading = false;
            }
        },

        sourceLabel(src) {
            const map = {
                template: 'Template respon otomatis',
                repeated_stat: 'Pertanyaan berulang (database)',
                repeated_template: 'Template sering dipakai',
                knowledge_ai: 'Knowledge Base AI',
                ai: 'AI (Groq/Ollama)',
            };
            return map[src] || src || '-';
        },

        async convertToAudio() {
            if (!this.replyText.trim() || !this.serverTtsReady) return;
            
            this.converting = true;
            try {
                const r = await apiFetch('/api/tts/convert', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        text: this.replyText.trim(),
                    }),
                });
                
                if (!r.ok) {
                    const err = await r.json();
                    throw new Error(err.error || 'Gagal convert ke audio');
                }
                
                // Get audio file as blob
                const blob = await r.blob();
                this.previewAudioUrl = URL.createObjectURL(blob);
                
                toast('Audio berhasil digenerate! Klik download untuk menyimpan.', 'success');
                
                // Auto scroll to preview
                setTimeout(() => {
                    this.$refs.previewAudio?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }, 100);
            } catch (e) {
                toast(e.message || 'Gagal convert ke audio', 'error');
            } finally {
                this.converting = false;
            }
        },

        playPreview() {
            if (this.$refs.previewAudio) {
                this.$refs.previewAudio.play();
            }
        },

        async sendReply(mode) {
            if (!this.selected?.id || !this.replyText.trim()) return;
            this.sending = true;
            this.sendMode = mode;
            try {
                const r = await apiFetch('/api/tts/reply', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        chat_id: this.selected.id,
                        message: this.replyText.trim(),
                        mode: mode,
                    }),
                });
                const d = await r.json();
                if (d.success) {
                    let msg = 'Balasan teks terkirim';
                    if (mode === 'voice') msg = 'Balasan suara terkirim';
                    if (mode === 'both') msg = 'Teks & Suara terkirim';
                    toast(msg, 'success');
                    this.selected = null;
                    this.replyText = '';
                    this.previewAudioUrl = null;
                    await this.loadAudios(true);
                } else {
                    toast(d.error || 'Gagal mengirim', 'error');
                }
            } catch (e) {
                toast('Gagal mengirim balasan', 'error');
            } finally {
                this.sending = false;
            }
        },

        fmtDate: d => window.fmtDate(d),
    };
}
</script>
@endpush
