@extends('layouts.app')
@section('title', 'Detail Percakapan')

@section('content')
<div x-data="chatShow('{{ $chatId }}')" x-init="init()">

    {{-- ── Header --}}
    <div class="flex items-center gap-3 mb-5">
        <a href="{{ route('chat') }}" class="btn btn-ghost btn-icon">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
        </a>
        <div>
            <h2 class="font-bold font-display text-lg" x-text="chat.contact_name || chat.contact_number || 'Memuat...'">Memuat...</h2>
            <p class="text-xs text-subtle mono-tech" x-text="chat.contact_number"></p>
        </div>
        <div class="ml-auto flex items-center gap-2">
            <span class="badge text-sm"
                  :class="{
                      'badge-green': chat.sentiment === 'positif',
                      'badge-gray':  chat.sentiment === 'netral',
                      'badge-red':   chat.sentiment === 'negatif',
                  }"
                  x-text="{ positif:'😊 Positif', netral:'😐 Netral', negatif:'😤 Negatif' }[chat.sentiment]">
            </span>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        {{-- ── Thread Percakapan --}}
        <div class="lg:col-span-2 card p-5 flex flex-col" style="height: 70vh">

            {{-- Thread messages --}}
            <div class="flex-1 overflow-y-auto space-y-3 pr-1" id="thread-scroll">
                <div x-show="loading" class="flex justify-center pt-10">
                    <div class="spinner"></div>
                </div>

                <template x-for="msg in thread" :key="msg.id">
                    <div :class="msg.direction === 'outbound' ? 'flex justify-end' : 'flex justify-start'">
                        <div :class="msg.direction === 'outbound'
                            ? 'text-white rounded-2xl rounded-tr-sm max-w-sm'
                            : 'bg-white border border-slate-200 text-slate-800 rounded-2xl rounded-tl-sm max-w-sm shadow-sm'"
                            :style="msg.direction === 'outbound' ? 'background: var(--brand)' : ''"
                            class="px-4 py-3">

                            {{-- Audio message --}}
                            {{-- Audio message --}}
                            <template x-if="msg.message_type === 'audio'">
                                <div>
                                    <div class="flex items-center gap-2 mb-2">
                                        <span class="text-lg">🎙️</span>
                                        <span class="text-xs font-semibold opacity-80">Pesan Suara</span>
                                    </div>
                                    <template x-if="msg.media_path">
                                        <audio controls class="w-full max-w-sm mt-2" style="height: 32px;">
                                            <source :src="`/storage/${msg.media_path}`" type="audio/ogg">
                                            Browser tidak support audio.
                                        </audio>
                                    </template>
                                    <div x-show="msg.transcription" class="text-xs opacity-75 italic border-t border-white/20 pt-2 mt-2">
                                        📝 <span x-text="msg.transcription"></span>
                                    </div>
                                </div>
                            </template>

                            {{-- Image message --}}
                            <template x-if="msg.message_type === 'image'">
                                <div>
                                    <div class="flex items-center gap-2 mb-2">
                                        <span class="text-lg">🖼️</span>
                                        <span class="text-xs font-semibold opacity-80">Foto</span>
                                    </div>
                                    <template x-if="msg.media_path">
                                        <img :src="`/storage/${msg.media_path}`" 
                                             :alt="`Foto dari ${msg.direction === 'inbound' ? chat.contact_name : 'Admin'}`"
                                             class="max-w-xs rounded-lg shadow-md cursor-pointer hover:opacity-90 transition mt-2"
                                             @click="window.open(`/storage/${msg.media_path}`, '_blank')">
                                    </template>
                                    <template x-if="msg.message && msg.message !== '[Foto]'">
                                        <p class="text-sm leading-relaxed whitespace-pre-wrap mt-2" x-text="msg.message"></p>
                                    </template>
                                </div>
                            </template>

                            {{-- Document message --}}
                            <template x-if="msg.message_type === 'document'">
                                <div>
                                    <div class="flex items-center gap-2 mb-2">
                                        <span class="text-lg">📄</span>
                                        <span class="text-xs font-semibold opacity-80">Dokumen</span>
                                    </div>
                                    <template x-if="msg.media_path">
                                        <div class="flex items-center gap-2 p-2 bg-white/10 rounded mt-2">
                                            <svg class="w-8 h-8 text-red-400" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                                            </svg>
                                            <div class="flex-1 min-w-0">
                                                <a :href="`/storage/${msg.media_path}`" 
                                                   target="_blank"
                                                   download
                                                   class="text-sm font-medium hover:underline block truncate">
                                                    <span x-text="msg.media_path ? msg.media_path.split('/').pop() : 'Download'"></span>
                                                </a>
                                                <p class="text-xs opacity-60">Klik untuk download</p>
                                            </div>
                                        </div>
                                    </template>
                                    <template x-if="msg.message && !msg.message.includes('[Dokumen')">
                                        <p class="text-sm leading-relaxed whitespace-pre-wrap mt-2" x-text="msg.message"></p>
                                    </template>
                                </div>
                            </template>

                            {{-- Video message --}}
                            <template x-if="msg.message_type === 'video'">
                                <div>
                                    <div class="flex items-center gap-2 mb-2">
                                        <span class="text-lg">🎬</span>
                                        <span class="text-xs font-semibold opacity-80">Video</span>
                                    </div>
                                    <template x-if="msg.media_path">
                                        <video controls class="max-w-md rounded-lg shadow-md mt-2">
                                            <source :src="`/storage/${msg.media_path}`" type="video/mp4">
                                            Browser tidak support video.
                                        </video>
                                    </template>
                                    <template x-if="msg.message && msg.message !== '[Video]'">
                                        <p class="text-sm leading-relaxed whitespace-pre-wrap mt-2" x-text="msg.message"></p>
                                    </template>
                                </div>
                            </template>

                            {{-- Sticker message --}}
                            <template x-if="msg.message_type === 'sticker'">
                                <div>
                                    <template x-if="msg.media_path">
                                        <img :src="`/storage/${msg.media_path}`" 
                                             alt="Stiker"
                                             class="w-32 h-32 object-contain">
                                    </template>
                                    <template x-if="!msg.media_path">
                                        <p class="text-2xl">🎭 [Stiker]</p>
                                    </template>
                                </div>
                            </template>

                            {{-- Text message --}}
                            <template x-if="msg.message_type === 'text' || !msg.message_type">
                                <p class="text-sm leading-relaxed whitespace-pre-wrap" x-text="msg.message"></p>
                            </template>

                            <div class="flex items-center justify-between gap-3 mt-2">
                                <span class="text-xs opacity-60 mono-tech" x-text="fmtDate(msg.timestamp)"></span>
                                <span x-show="msg.is_auto_replied" class="text-xs opacity-60">🤖 Auto</span>
                            </div>
                        </div>
                    </div>
                </template>

                <div x-show="!loading && thread.length === 0" class="text-center py-10 text-slate-400 text-sm">
                    Belum ada percakapan
                </div>
            </div>

            {{-- ── Reply Form --}}
            <div class="border-t border-slate-100 pt-4 mt-4">
                <div class="flex gap-2">
                    <textarea x-model="replyText"
                              @keydown.ctrl.enter="sendReply()"
                              placeholder="Ketik balasan... (Ctrl+Enter untuk kirim)"
                              rows="2"
                              class="input flex-1 resize-none text-sm"
                              :disabled="sending"></textarea>
                    <div class="flex flex-col gap-2">
                        <button @click="sendReply()"
                                :disabled="!replyText.trim() || sending"
                                class="btn btn-primary btn-icon h-full px-4">
                            <svg x-show="!sending" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                            </svg>
                            <span x-show="sending" class="spinner spinner-sm"></span>
                        </button>
                    </div>
                </div>
                <p class="text-xs text-slate-400 mt-1">Ctrl+Enter untuk kirim cepat</p>
            </div>
        </div>

        {{-- ── Info Panel --}}
        <div class="space-y-4">

            {{-- Info kontak --}}
            <div class="card p-5">
                <h3 class="font-bold text-slate-700 font-display mb-3 text-sm">Info Kontak</h3>
                <div class="space-y-2.5">
                    <div>
                        <p class="text-xs text-subtle">Nama</p>
                        <p class="text-sm font-semibold text-ink" x-text="chat.contact_name || '—'"></p>
                    </div>
                    <div>
                        <p class="text-xs text-subtle">Nomor</p>
                        <p class="text-sm mono-tech" x-text="chat.contact_number || '—'"></p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-400">Status</p>
                        <span class="badge text-xs mt-0.5"
                              :class="{
                                  'badge-red':    chat.status === 'unread',
                                  'badge-blue':   chat.status === 'read',
                                  'badge-green':  chat.status === 'replied',
                                  'badge-yellow': chat.status === 'forwarded',
                              }"
                              x-text="{ unread:'Belum Dibaca', read:'Dibaca', replied:'Dibalas', forwarded:'Diteruskan' }[chat.status]">
                        </span>
                    </div>
                    <div>
                        <p class="text-xs text-subtle">Total Pesan</p>
                        <p class="text-sm font-semibold text-ink" x-text="fmtNum(thread.length)"></p>
                    </div>
                </div>
            </div>

            {{-- AI Summary (untuk audio) --}}
            <div class="card p-5" x-show="chat.ai_summary">
                <h3 class="font-bold text-ink font-display mb-2 text-sm">🤖 Ringkasan AI</h3>
                <p class="text-sm text-muted leading-relaxed" x-text="chat.ai_summary"></p>
            </div>

        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function chatShow(chatId) {
    return {
        chatId,
        loading:   true,
        sending:   false,
        chat:      {},
        thread:    [],
        replyText: '',

        async init() {
            await this.load();
            this.$nextTick(() => this.scrollBottom());
        },

        async load() {
            this.loading = true;
            try {
                const r    = await apiFetch(`/api/chats/${this.chatId}`);
                const data = await r.json();
                this.chat   = data.chat;
                this.thread = data.thread;
            } catch (e) {
                toast('Gagal memuat percakapan', 'error');
            } finally {
                this.loading = false;
                this.$nextTick(() => this.scrollBottom());
            }
        },

        async sendReply() {
            const text = this.replyText.trim();
            if (!text) return;

            this.sending = true;
            try {
                const r = await apiFetch('/api/chats/reply', {
                    method: 'POST',
                    body:   JSON.stringify({ chat_id: this.chatId, message: text }),
                });
                const data = await r.json();

                if (!r.ok) {
                    toast(data.error || 'Gagal mengirim pesan', 'error');
                    return;
                }

                this.replyText = '';
                this.thread.push(data.chat);
                this.chat.status = 'replied';
                toast('Pesan terkirim', 'success');
                this.$nextTick(() => this.scrollBottom());
            } catch (e) {
                toast('Gagal mengirim pesan', 'error');
            } finally {
                this.sending = false;
            }
        },

        scrollBottom() {
            const el = document.getElementById('thread-scroll');
            if (el) el.scrollTop = el.scrollHeight;
        },

        fmtNum: n => window.fmtNum(n),
        fmtDate: d => window.fmtDate(d),
    };
}
</script>
@endpush
