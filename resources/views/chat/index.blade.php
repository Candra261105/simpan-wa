@extends('layouts.app')
@section('title', 'Inbox WhatsApp')

@section('content')
<div x-data="chatDoc()" id="doc-root" class="inbox-workspace" :class="{ 'contact-open': mobileThreadOpen }">

    <div class="inbox-layout">

        {{-- ── Panel Kiri: Contact List ─────────────────────────── --}}
        <section class="inbox-contacts" aria-label="Daftar percakapan">
            
            {{-- Header --}}
            <div class="inbox-list-heading">
                <h1>Inbox WhatsApp</h1>
                <p>Percakapan dan tindak lanjut pelayanan</p>
            </div>

            {{-- Filter Bar --}}
            <div class="p-2 sm:p-3 space-y-1.5 sm:space-y-2 border-b border-hairline bg-white">
                {{-- Baris 1: Tahun + Bulan --}}
                <div class="grid grid-cols-2 gap-1.5 sm:gap-2">
                    <div>
                        <label for="inbox-year" class="text-[10px] font-semibold text-ink-subtle block mb-1">Tahun</label>
                        <select id="inbox-year" x-model="year" @change="load(1)"
                                class="input text-xs py-1.5 px-2 w-full" style="border-radius:8px">
                            @for ($y = date('Y'); $y >= date('Y') - 3; $y--)
                                <option value="{{ $y }}">{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <div>
                        <label for="inbox-month" class="text-[10px] font-semibold text-ink-subtle block mb-1">Bulan</label>
                        <select id="inbox-month" x-model="month" @change="load(1)"
                                class="input text-xs py-1.5 px-2 w-full" style="border-radius:8px">
                            <option value="">Semua</option>
                            @foreach(['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Ags','Sep','Okt','Nov','Des'] as $i => $m)
                                <option value="{{ $i + 1 }}">{{ $m }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                {{-- Baris 2: Sentimen & Prioritas --}}
                <div class="grid grid-cols-2 gap-1.5 sm:gap-2">
                    <select x-model="sentiment" @change="load(1)" aria-label="Filter sentimen"
                            class="input text-xs py-1.5 px-2 w-full" style="border-radius:8px">
                        <option value="all">Semua Sentimen</option>
                        <option value="positif">Positif</option>
                        <option value="netral">Netral</option>
                        <option value="negatif">Negatif</option>
                    </select>
                    <select x-model="priority" @change="load(1)" aria-label="Filter prioritas"
                            class="input text-xs py-1.5 px-2 w-full" style="border-radius:8px">
                        <option value="all">Semua Prioritas</option>
                        <option value="urgent">Mendesak</option>
                        <option value="high">Tinggi</option>
                        <option value="normal">Normal</option>
                        <option value="low">Rendah</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-1.5 sm:gap-2">
                    <button @click="needsHuman = !needsHuman; load(1)" :aria-pressed="needsHuman.toString()"
                            :class="needsHuman ? 'bg-danger text-white border-danger' : 'bg-white text-ink-subtle border-border'"
                            class="text-[10px] font-bold py-1.5 px-2 rounded-lg border transition-colors">
                        Perlu Petugas
                    </button>
                    <button @click="mine = !mine; load(1)" :aria-pressed="mine.toString()"
                            :class="mine ? 'bg-bps text-white border-bps' : 'bg-white text-ink-subtle border-border'"
                            class="text-[10px] font-bold py-1.5 px-2 rounded-lg border transition-colors">
                        Tugas Saya
                    </button>
                </div>
                {{-- Baris 3: Search --}}
                <div class="relative">
                    <input type="search" x-model.debounce.400ms="search" aria-label="Cari kontak atau pesan"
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
                        <p class="text-xs font-bold text-ink uppercase tracking-wider">Tidak ada data</p>
                        <p class="text-xs mt-2">Coba ubah filter atau kata pencarian.</p>
                    </div>
                </template>

                {{-- Items --}}
                <template x-for="item in conversations" :key="item.contact_number">
                    <button type="button" @click="openContact(item)" :aria-pressed="(activeContact === item.contact_number).toString()"
                         :class="{ 'is-active': activeContact === item.contact_number }"
                         class="contact-row group">
                        
                        <div class="flex items-center justify-between mb-1">
                            <span class="contact-name text-ink truncate" x-text="item.contact_name || item.contact_number"></span>
                            <span class="contact-date text-ink-subtle" x-text="item.timestamp_label"></span>
                        </div>
                        
                        <p class="contact-preview text-ink-muted truncate" x-text="item.preview"></p>
                        
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-1.5 py-0.5 rounded bg-bps-soft text-bps text-[8px] font-bold uppercase tracking-wider" x-text="item.message_count + ' Pesan'"></span>
                            <template x-if="item.sentiment === 'positif'">
                                <span class="px-1.5 py-0.5 rounded bg-success/10 text-success text-[8px] font-bold uppercase tracking-wider">Positif</span>
                            </template>
                            <template x-if="item.sentiment === 'negatif'">
                                <span class="px-1.5 py-0.5 rounded bg-danger/10 text-danger text-[8px] font-bold uppercase tracking-wider">Negatif</span>
                            </template>
                            <template x-if="item.needs_human">
                                <span class="px-1.5 py-0.5 rounded bg-danger text-white text-[8px] font-bold uppercase tracking-wider">Perlu Petugas</span>
                            </template>
                            <template x-if="item.priority && item.priority !== 'normal'">
                                <span class="px-1.5 py-0.5 rounded text-[8px] font-bold uppercase tracking-wider"
                                      :class="item.priority === 'urgent' ? 'bg-danger/20 text-danger' : (item.priority === 'high' ? 'bg-warning/20 text-warning' : 'bg-slate-100 text-slate-500')"
                                      x-text="priorityLabel(item.priority)"></span>
                            </template>
                        </div>
                    </button>
                </template>
            </div>

            {{-- Pagination --}}
            <div class="inbox-pagination p-3 border-t border-hairline flex items-center justify-between" x-show="meta.total > 0">
                <span class="text-[10px] font-bold text-ink-subtle uppercase" x-text="meta.total + ' Kontak'"></span>
                <div class="flex items-center gap-2">
                    <button @click="load(meta.current_page - 1)" :disabled="meta.current_page <= 1" class="btn btn-ghost p-1" aria-label="Halaman sebelumnya">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path d="M15 19l-7-7 7-7" stroke-width="2"/></svg>
                    </button>
                    <span class="text-[10px] font-bold text-ink" x-text="meta.current_page + '/' + meta.last_page"></span>
                    <button @click="load(meta.current_page + 1)" :disabled="meta.current_page >= meta.last_page" class="btn btn-ghost p-1" aria-label="Halaman berikutnya">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path d="M9 5l7 7-7 7" stroke-width="2"/></svg>
                    </button>
                </div>
            </div>
        </section>

        {{-- ── Panel Kanan: Message Thread ──────────────────────── --}}
        <section class="inbox-thread" aria-label="Isi percakapan">
            
            <template x-if="!activeContact">
                <div class="inbox-empty">
                    <svg width="42" height="42" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8A8.5 8.5 0 0 1 12.5 20a8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8A8.5 8.5 0 0 1 8.7 3.9a8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/></svg>
                    <h2>Pilih percakapan</h2>
                    <p>Buka kontak untuk membaca pesan dan melanjutkan penanganan.</p>
                </div>
            </template>

            <template x-if="activeContact">
                <div class="flex flex-col h-full overflow-hidden">
                    
                    {{-- Header --}}
                    <div class="inbox-thread-header">
                        <button type="button" @click="backToContacts()" class="btn btn-ghost btn-sm inbox-back mb-2">
                            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                            Daftar percakapan
                        </button>
                        <div class="flex items-center gap-3 min-w-0">
                             <div class="inbox-avatar w-10 h-10 rounded-xl text-white flex items-center justify-center font-bold text-sm flex-shrink-0"
                                 x-text="(activeInfo.contact_name || activeInfo.contact_number || '?').charAt(0).toUpperCase()">
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm font-bold text-ink truncate" x-text="activeInfo.contact_name || activeInfo.contact_number"></h3>
                                <p class="text-[10px] font-medium text-ink-subtle" x-text="activeInfo.contact_number"></p>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                    <template x-if="activeInfo.needs_human">
                                        <span class="px-1.5 py-0.5 rounded bg-danger text-white text-[8px] font-bold uppercase tracking-wider">Perlu Petugas</span>
                                    </template>
                                    <template x-if="activeInfo.priority && activeInfo.priority !== 'normal'">
                                        <span class="px-1.5 py-0.5 rounded text-[8px] font-bold uppercase tracking-wider"
                                              :class="activeInfo.priority === 'urgent' ? 'bg-danger/20 text-danger' : (activeInfo.priority === 'high' ? 'bg-warning/20 text-warning' : 'bg-slate-100 text-slate-500')"
                                              x-text="'Prioritas ' + priorityLabel(activeInfo.priority)"></span>
                                    </template>
                                    <template x-if="activeInfo.assigned_to">
                                        <span class="px-1.5 py-0.5 rounded bg-bps-soft text-bps text-[8px] font-bold uppercase tracking-wider"
                                              x-text="activeInfo.assigned_to === currentUserId ? 'Ditugaskan ke Anda' : 'Sudah ditugaskan'"></span>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <div class="inbox-actions">
                            <button @click="assignToMe()" :disabled="actioning"
                                    class="btn btn-white btn-sm text-[11px]"
                                    x-text="activeInfo.assigned_to === currentUserId ? 'Ditugaskan ke Anda' : 'Tugaskan ke saya'"></button>
                            <select :value="activeInfo.priority || 'normal'"
                                    @change="setPriority($event.target.value)"
                                    class="input text-[11px] py-1.5 px-2" aria-label="Prioritas percakapan">
                                <option value="low">Prioritas Rendah</option>
                                <option value="normal">Prioritas Normal</option>
                                <option value="high">Prioritas Tinggi</option>
                                <option value="urgent">Prioritas Mendesak</option>
                            </select>
                            <button @click="toggleEscalation()" :disabled="actioning"
                                    class="btn btn-sm text-[11px]"
                                    :class="activeInfo.needs_human ? 'btn-success' : 'btn-danger'"
                                    x-text="activeInfo.needs_human ? 'Selesaikan Eskalasi' : 'Eskalasi'"></button>
                            <a :href="exportTextUrl" target="_blank"
                               class="btn btn-white btn-sm text-[11px]">Ekspor</a>

                            <button @click="queuePdf()" :disabled="exporting"
                                    class="btn btn-white btn-sm text-[11px]"
                                    x-text="exporting ? 'Menyiapkan PDF…' : 'Unduh PDF'"></button>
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
                                            <span class="inbox-date text-[10px] px-3 py-1 rounded border border-hairline" x-text="getDateLabel(msg.timestamp)"></span>
                                            <div class="flex-1 h-px bg-hairline"></div>
                                        </div>
                                    </template>

                                    {{-- Bubble --}}
                                     <div class="message-bubble"
                                          :class="msg.direction === 'outbound' ? 'outgoing' : 'bg-white border border-border text-ink'">
                                        
                                        {{-- Audio --}}
                                        <template x-if="msg.message_type === 'audio'">
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center">
                                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3z"/></svg>
                                                </div>
                                                <div class="flex-1">
                                                    <p class="text-[10px] font-bold opacity-70">Pesan suara</p>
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
                                                        <svg class="w-7 h-7 shrink-0 text-bps" fill="currentColor" viewBox="0 0 20 20">
                                                            <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                                                        </svg>
                                                        <div class="flex-1 min-w-0">
                                                            <a :href="msg.media_url" target="_blank" download
                                                               class="text-xs font-medium hover:underline block truncate"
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
                                                    Saran AI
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
                            <p class="text-[10px] font-bold text-bps">Saran jawaban AI · Periksa sebelum dikirim</p>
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

                    {{-- Ringkasan & Catatan Internal (F6/G) --}}
                     <div class="inbox-tools">
                     <div class="border-t border-hairline bg-white">
                        <div class="flex">
                            <button @click="toggleSummary()" :aria-expanded="showSummary.toString()"
                                    class="flex-1 px-4 py-2 text-[10px] font-bold text-slate-500 uppercase tracking-wider hover:bg-slate-50 transition-colors"
                                    x-text="showSummary ? 'Tutup Ringkasan' : 'Ringkasan Percakapan'"></button>
                            <button @click="toggleNotes()" :aria-expanded="showNotes.toString()"
                                    class="flex-1 px-4 py-2 text-[10px] font-bold text-slate-500 uppercase tracking-wider hover:bg-slate-50 transition-colors border-l border-hairline"
                                    x-text="(showNotes ? 'Tutup Catatan' : 'Catatan Internal') + ' (' + notes.length + ')'"></button>
                        </div>

                        <div x-show="showSummary" x-collapse class="px-4 pb-3">
                            <template x-if="summaryLoading">
                                <p class="text-[10px] text-slate-400">Memuat ringkasan...</p>
                            </template>
                            <template x-if="!summaryLoading && !summary">
                                <p class="text-[10px] text-slate-400">Belum ada ringkasan otomatis untuk percakapan ini.</p>
                            </template>
                            <template x-if="!summaryLoading && summary">
                                <div class="rounded-xl border border-hairline bg-canvas/40 p-3 space-y-1.5">
                                    <p class="text-xs text-ink leading-relaxed whitespace-pre-wrap" x-text="summary.summary"></p>
                                    <div class="flex flex-wrap gap-3 text-[9px] text-ink-subtle">
                                        <span x-text="'Jumlah pesan: ' + (summary.message_count ?? 0)"></span>
                                        <template x-if="summary.sentiment">
                                            <span x-text="'Sentimen: ' + summary.sentiment"></span>
                                        </template>
                                        <template x-if="summary.generated_at">
                                            <span x-text="'Diperbarui: ' + new Date(summary.generated_at).toLocaleString('id-ID')"></span>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div x-show="showNotes" x-collapse class="px-4 pb-3 space-y-2">
                            <div class="flex gap-2">
                                <input type="text" x-model="noteText" @keydown.enter.prevent="addNote()"
                                       placeholder="Catatan internal, tidak dikirim ke pemohon…" aria-label="Catatan internal baru"
                                       class="input flex-1 text-xs py-1.5">
                                <button @click="addNote()" :disabled="!noteText.trim() || savingNote"
                                        class="btn btn-primary btn-sm text-[11px]">Simpan</button>
                            </div>
                            <div class="max-h-40 overflow-y-auto space-y-1.5 custom-scrollbar">
                                <template x-if="notes.length === 0">
                                    <p class="text-[10px] text-slate-400">Belum ada catatan internal.</p>
                                </template>
                                <template x-for="note in notes" :key="note.id">
                                    <div class="rounded-lg border border-hairline bg-canvas/40 p-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-[10px] font-bold text-ink" x-text="(note.user && note.user.nama) || 'Petugas'"></span>
                                            <div class="flex items-center gap-2">
                                                <span class="text-[9px] text-ink-subtle" x-text="note.created_at ? new Date(note.created_at).toLocaleString('id-ID') : ''"></span>
                                                <button @click="deleteNote(note)" class="text-[10px] text-danger hover:underline">Hapus</button>
                                            </div>
                                        </div>
                                        <p class="text-xs text-ink-muted mt-1 whitespace-pre-wrap" x-text="note.body"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Template Panel --}}
                    <div class="border-t border-hairline">
                        <button @click="showTemplatePanel = !showTemplatePanel; if(showTemplatePanel && !templates.length) loadTemplates()" :aria-expanded="showTemplatePanel.toString()"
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
                                        <div class="flex flex-wrap items-center gap-1 mt-1">
                                            <template x-if="tpl.category">
                                                <span class="inline-block px-1.5 py-0.5 rounded text-[8px] font-bold bg-blue-100 text-blue-600" x-text="tpl.category"></span>
                                            </template>
                                            <template x-if="tpl.type === 'buttons'">
                                                <span class="inline-block px-1.5 py-0.5 rounded text-[8px] font-bold bg-amber-100 text-amber-700">Pilihan Bernomor</span>
                                            </template>
                                            <template x-if="tpl.source === 'faq_cluster'">
                                                <span class="inline-block px-1.5 py-0.5 rounded text-[8px] font-bold bg-emerald-100 text-emerald-700">FAQ</span>
                                            </template>
                                        </div>
                                    </button>
                                </template>
                                <template x-if="!loadingTpl && templates.length === 0">
                                    <p class="text-[10px] text-slate-400 text-center py-3">Tidak ada template</p>
                                </template>
                            </div>
                        </div>
                    </div>
                    </div>

                     {{-- Quick Reply Input --}}
                     <div class="inbox-composer p-4 border-t border-hairline flex items-end gap-3">
                        <div class="flex-1">
                            <textarea x-model="replyText" 
                                      rows="1" 
                                      @input="autoResize($event)"
                                      @input.debounce.500ms="claimConversation()"
                                      class="input w-full text-xs py-2.5 px-4 resize-none min-h-[40px] max-h-32 custom-scrollbar" 
                                      style="border-radius:12px"
                                       placeholder="Tulis balasan untuk pemohon…" aria-label="Balasan untuk pemohon"></textarea>
                        </div>
                        <button @click="sendManualReply()" 
                                 :disabled="!replyText.trim() || sending" aria-label="Kirim balasan"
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
                    <p class="inbox-privacy-note">Balasan dikirim ke WhatsApp pemohon. Periksa isi dan penerima sebelum mengirim.</p>

                </div>
            </template>
        </section>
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
        priority: 'all',
        needsHuman: false,
        mine: false,
        search: '',
        currentUserId: @json(auth()->id()),
        meta: { current_page: 1, last_page: 1, total: 0 },
        initialContact: new URLSearchParams(window.location.search).get('contact'),

        // State thread
        activeContact: null,
        mobileThreadOpen: false,
        activeInfo: {},
        thread: [],
        threadLoading: false,
        lastKnownInboundId: null,

        // Reply & AI Suggestion
        replyText: '',
        sending: false,
        aiSuggestion: null,
        suggestedMsgId: null,
        fromTemplate: false,
        selectedTemplateId: null,
        templateVars: {},
        actioning: false,
        lastClaimAt: 0,
        exporting: false,

        // Catatan internal & ringkasan
        notes: [],
        noteText: '',
        savingNote: false,
        showNotes: false,
        showSummary: false,
        summary: null,
        summaryLoading: false,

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
            const vars = {};
            const needed = tpl.variables || [];
            for (const name of needed) {
                const value = window.prompt('Isi variabel ' + name + ':', '');
                if (value === null) return;
                vars[name] = value;
            }

            let rendered = tpl.content;
            try {
                const r = await apiFetch(`/api/templates/${tpl.id}/render`, {
                    method: 'POST',
                    body: JSON.stringify({ variables: vars })
                });
                const d = await r.json();
                if (d.success && d.data) {
                    rendered = d.data.rendered_wa || d.data.rendered || rendered;
                }
            } catch (e) {
                // fallback: isi mentah template
            }

            this.replyText = rendered;
            this.fromTemplate = true;
            this.selectedTemplateId = tpl.id;
            this.templateVars = vars;
            this.suggestedMsgId = null;
            this.showTemplatePanel = false;
            this.$nextTick(() => {
                const textarea = document.querySelector('textarea[x-model="replyText"]');
                if (textarea) this.autoResize({ target: textarea });
            });
            toast('Template "' + tpl.title + '" siap diedit', 'success');
        },

        // ── Alur kerja inbox (G/F4/F5/F6) ─────────────────────────────
        priorityLabel(p) {
            return { urgent: 'Mendesak', high: 'Tinggi', normal: 'Normal', low: 'Rendah' }[p] || p;
        },

        async workflowAction(path, method, body) {
            if (!this.activeInfo.id || this.actioning) return null;
            this.actioning = true;
            try {
                const r = await apiFetch(path, { method, body: body ? JSON.stringify(body) : undefined });
                const d = await r.json();
                if (!r.ok || d.error) {
                    toast(d.error || 'Aksi gagal', 'error');
                    return null;
                }
                return d;
            } catch (e) {
                toast('Koneksi bermasalah', 'error');
                return null;
            } finally {
                this.actioning = false;
            }
        },

        async assignToMe() {
            const d = await this.workflowAction(`/api/chats/${this.activeInfo.id}/assign`, 'POST', { user_id: 'me' });
            if (d && d.success) {
                this.activeInfo = { ...this.activeInfo, assigned_to: d.assigned_to };
                this.patchConversation({ assigned_to: d.assigned_to });
                toast('Percakapan ditugaskan ke Anda', 'success');
            }
        },

        async setPriority(priority) {
            const d = await this.workflowAction(`/api/chats/${this.activeInfo.id}/priority`, 'PUT', { priority });
            if (d && d.success) {
                this.activeInfo = { ...this.activeInfo, priority: d.priority };
                this.patchConversation({ priority: d.priority });
                toast('Prioritas diperbarui: ' + this.priorityLabel(d.priority), 'success');
            }
        },

        async toggleEscalation() {
            const next = !this.activeInfo.needs_human;
            if (next && !confirm('Eskalasi percakapan ini ke petugas manusia?')) return;
            const d = await this.workflowAction(`/api/chats/${this.activeInfo.id}/escalate`, 'POST', {
                needs_human: next,
                priority: next ? 'high' : 'normal',
                assign_to_me: next,
            });
            if (d && d.success) {
                this.activeInfo = {
                    ...this.activeInfo,
                    needs_human: d.needs_human,
                    priority: d.priority,
                    assigned_to: next ? this.currentUserId : this.activeInfo.assigned_to,
                };
                this.patchConversation({ needs_human: d.needs_human, priority: d.priority });
                toast(d.message || 'Status eskalasi diperbarui', 'success');
            }
        },

        patchConversation(patch) {
            const idx = this.conversations.findIndex(c => c.contact_number === this.activeContact);
            if (idx >= 0) {
                this.conversations[idx] = { ...this.conversations[idx], ...patch };
            }
        },

        async toggleNotes() {
            this.showNotes = !this.showNotes;
            if (this.showNotes) await this.loadNotes();
        },

        async loadNotes() {
            if (!this.activeInfo.id) return;
            try {
                const r = await apiFetch(`/api/chats/${this.activeInfo.id}/notes`);
                const d = await r.json();
                if (d.success) this.notes = d.data || [];
            } catch (e) {}
        },

        async addNote() {
            const body = this.noteText.trim();
            if (!body || !this.activeInfo.id) return;
            this.savingNote = true;
            try {
                const r = await apiFetch(`/api/chats/${this.activeInfo.id}/notes`, {
                    method: 'POST',
                    body: JSON.stringify({ body })
                });
                const d = await r.json();
                if (d.success) {
                    this.notes.unshift(d.data);
                    this.noteText = '';
                    toast('Catatan internal disimpan', 'success');
                } else {
                    toast(d.error || 'Gagal menyimpan catatan', 'error');
                }
            } catch (e) {
                toast('Koneksi bermasalah', 'error');
            } finally {
                this.savingNote = false;
            }
        },

        async deleteNote(note) {
            if (!confirm('Hapus catatan internal ini?')) return;
            try {
                const r = await apiFetch(`/api/chats/notes/${note.id}`, { method: 'DELETE' });
                const d = await r.json();
                if (d.success) {
                    this.notes = this.notes.filter(n => n.id !== note.id);
                    toast('Catatan dihapus', 'success');
                } else {
                    toast(d.error || 'Gagal menghapus catatan', 'error');
                }
            } catch (e) {}
        },

        async toggleSummary() {
            this.showSummary = !this.showSummary;
            if (this.showSummary) await this.loadSummary();
        },

        async loadSummary() {
            if (!this.activeInfo.id) return;
            this.summaryLoading = true;
            try {
                const r = await apiFetch(`/api/chats/${this.activeInfo.id}/summary`);
                const d = await r.json();
                this.summary = d.success ? d.data : null;
            } catch (e) {
                this.summary = null;
            } finally {
                this.summaryLoading = false;
            }
        },

        // Collision detection: deteksi pesan masuk baru sebelum mengirim balasan
        async hasNewInbound() {
            if (!this.activeContact || !this.lastKnownInboundId) return false;
            try {
                const p = new URLSearchParams({ year: this.year });
                if (this.month) p.set('month', this.month);
                const enc = encodeURIComponent(this.activeContact);
                const r = await apiFetch(`/api/chats/documentation/thread/${enc}?${p}`);
                const d = await r.json();
                const messages = d.messages || [];
                const latestInbound = [...messages].reverse().find(m => m.direction === 'inbound');
                if (latestInbound && latestInbound.id !== this.lastKnownInboundId) {
                    this.thread = messages;
                    this.lastKnownInboundId = latestInbound.id;
                    this.suggestedMsgId = null;
                    return true;
                }
            } catch (e) {}
            return false;
        },

        async sendManualReply() {
            if (this.sending || !this.activeContact || !this.replyText.trim()) return;
            this.sending = true;
            if (!await this.claimConversation(true)) { this.sending = false; return; }

            // Collision detection — cegah balasan ganda saat petugas lain/ pelanggan baru saja mengirim
            if (await this.hasNewInbound()) {
                if (!confirm('Ada pesan baru dari pelanggan sejak terakhir dibuka. Tetap kirim balasan ini?')) {
                    this.sending = false;
                    return;
                }
            }
            
            // Find the last inbound message id if suggestedMsgId is null
            let chatId = this.suggestedMsgId;
            if (!chatId) {
                const lastInbound = [...this.thread].reverse().find(m => m.direction === 'inbound');
                if (lastInbound) chatId = lastInbound.id;
            }

            if (!chatId) {
                toast('Pilih pesan yang ingin dibalas', 'warning');
                this.sending = false;
                return;
            }

            this.sending = true;
            try {
                const payload = {
                    chat_id: chatId,
                    message: this.replyText.trim(),
                    from_template: this.fromTemplate
                };
                if (this.selectedTemplateId) {
                    payload.template_id = this.selectedTemplateId;
                    payload.variables = this.templateVars || {};
                }
                const r = await apiFetch('/api/chats/reply', {
                    method: 'POST',
                    body: JSON.stringify(payload)
                });
                const d = await r.json();
                if (d.success) {
                    toast('Balasan terkirim!', 'success');
                    this.replyText = '';
                    this.aiSuggestion = null;
                    this.suggestedMsgId = null;
                    this.fromTemplate = false;
                    this.selectedTemplateId = null;
                    this.templateVars = {};
                    this.lastKnownInboundId = chatId;
                    this.patchConversation({ needs_human: false, assigned_to: this.currentUserId });
                    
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

        async claimConversation(force = false) {
            if (!this.activeInfo.id) return true;
            if (!force && Date.now() - this.lastClaimAt < 25000) return true;
            const r = await apiFetch(`/api/chats/${this.activeInfo.id}/claim`, { method: 'POST' });
            if (r.status === 409) {
                toast('Petugas lain sedang menyusun balasan untuk kontak ini.', 'warning');
                return false;
            }
            if (!r.ok) return false;
            this.lastClaimAt = Date.now();
            return true;
        },

        async queuePdf() {
            if (this.exporting || !this.activeInfo.id) return;
            this.exporting = true;
            try {
                const r = await apiFetch(`/api/chats/${this.activeInfo.id}/exports`, { method: 'POST' });
                if (!r.ok) throw new Error('Permintaan ekspor ditolak');
                const { id } = await r.json();
                toast('PDF masuk antrean. Anda dapat tetap membaca percakapan.', 'info');
                for (let n = 0; n < 60; n++) {
                    await new Promise(resolve => setTimeout(resolve, 2000));
                    const status = await apiFetch(`/api/chat-exports/${id}`);
                    const data = await status.json();
                    if (data.status === 'failed') throw new Error(data.message);
                    if (data.status === 'ready') {
                        window.location.assign(`/api/chat-exports/${id}/download`);
                        return;
                    }
                }
                toast('PDF belum selesai. Coba lagi beberapa saat atau hubungi administrator.', 'warning');
            } catch (e) {
                toast(e.message || 'Ekspor PDF gagal', 'error');
            } finally {
                this.exporting = false;
            }
        },

        // ── Daftar Kontak ─────────────────────────────────────────────
        async load(page = 1) {
            this.loading = true;
            try {
                const p = new URLSearchParams({ page, year: this.year, search: this.search, sentiment: this.sentiment });
                if (this.month) p.set('month', this.month);
                if (this.priority && this.priority !== 'all') p.set('priority', this.priority);
                if (this.needsHuman) p.set('needs_human', '1');
                if (this.mine) p.set('mine', '1');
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
        backToContacts() {
            this.mobileThreadOpen = false;
            this.$nextTick(() => document.querySelector('.contact-row.is-active')?.focus());
        },
        async openContact(item) {
            this.mobileThreadOpen = true;
            this.activeContact   = item.contact_number;
            this.activeInfo      = item;
            this.thread          = [];
            this.threadLoading   = true;
            this.notes           = [];
            this.noteText        = '';
            this.summary         = null;
            this.showNotes       = false;
            this.showSummary     = false;
            this.selectedTemplateId = null;
            this.templateVars    = {};
            this.fromTemplate    = false;
            this.lastKnownInboundId = null;
            this.lastClaimAt = 0;
            this.replyText = '';
            this.aiSuggestion = null;
            this.suggestedMsgId = null;

            try {
                const p   = new URLSearchParams({ year: this.year });
                if (this.month) p.set('month', this.month);
                const enc = encodeURIComponent(item.contact_number);
                const r   = await apiFetch(`/api/chats/documentation/thread/${enc}?${p}`);
                const d   = await r.json();
                this.thread        = d.messages || [];
                this.activeInfo    = { ...item, ...{ contact_name: d.contact_name || item.contact_name } };
                const latestInbound = [...this.thread].reverse().find(m => m.direction === 'inbound');
                this.lastKnownInboundId = latestInbound ? latestInbound.id : null;
                this.loadNotes();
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
