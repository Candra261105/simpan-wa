@extends('layouts.app')
@section('title', 'WhatsApp Wilayah')

@section('content')
<div x-data="waPage()" class="max-w-xl mx-auto space-y-4">

    {{-- Info Wilayah --}}
    <div class="card p-4 mb-4 flex items-center gap-3" style="background: var(--brand-soft); border-color: #c7d2fe;">
        <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0" style="background: var(--brand-soft);">
            <svg class="w-5 h-5" style="color: var(--brand)" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
        </div>
        <div>
            <p class="text-xs font-medium uppercase tracking-wide" style="color: var(--brand)">Session WA Wilayah</p>
            <p class="font-bold text-sm" style="color: var(--brand-dark)">{{ auth()->user()->wilayah }}</p>
            <p class="text-xs mt-0.5" style="color: var(--brand-light)">Nomor WA ini digunakan bersama oleh seluruh petugas di wilayah ini</p>
        </div>
    </div>

    {{-- Status Card --}}
    <div class="card p-6">
        <div class="flex items-center gap-4 mb-6">
            <div class="w-14 h-14 rounded-2xl flex items-center justify-center"
                 :class="status.connected ? 'bg-green-100' : 'bg-red-50'">
                <svg class="w-8 h-8" :class="status.connected ? 'text-green-600' : 'text-red-400'"
                     viewBox="0 0 24 24" fill="currentColor">
                    <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/>
                    <path d="M12 0C5.373 0 0 5.373 0 12c0 2.127.558 4.122 1.532 5.859L.073 23.927l6.232-1.631A11.935 11.935 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.818a9.788 9.788 0 01-5.122-1.444l-.367-.217-3.8.997 1.015-3.698-.24-.38A9.818 9.818 0 012.182 12C2.182 6.58 6.58 2.182 12 2.182S21.818 6.58 21.818 12 17.42 21.818 12 21.818z"/>
                </svg>
            </div>
            <div class="flex-1">
                <h2 class="font-bold text-slate-800 font-display text-lg">Koneksi WhatsApp</h2>
                <div class="flex items-center gap-2 mt-1">
                    <span class="w-2.5 h-2.5 rounded-full"
                          :class="status.connected ? 'bg-green-500 pulse-dot' : 'bg-red-400'"></span>
                    <p class="text-sm font-semibold"
                       :class="status.connected ? 'text-green-600' : 'text-red-500'"
                       x-text="status.connected ? 'Terhubung' : (qrCode ? 'Menunggu Scan QR...' : 'Tidak Terhubung')">
                    </p>
                </div>
            </div>
            {{-- Refresh --}}
            <button @click="checkStatus()" :disabled="loading" class="btn btn-ghost btn-icon" title="Refresh status">
                <svg class="w-4 h-4" :class="{'animate-spin': loading}" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
            </button>
        </div>

        <div x-show="loading && !status.connected && !qrCode && !waitingQr" class="flex justify-center py-6">
            <div class="spinner"></div>
        </div>

        {{-- Menunggu QR dari sidecar (Chromium boot) --}}
        <div x-show="waitingQr && !qrCode && !status.connected" class="text-center py-8">
            <div class="spinner mx-auto mb-4"></div>
            <p class="text-slate-700 font-semibold text-sm">Menunggu QR Code...</p>
            <p class="text-slate-500 text-xs mt-2 max-w-xs mx-auto leading-relaxed">
                Chromium sedang memuat WhatsApp Web (biasanya 30–90 detik).
                Halaman ini akan memperbarui otomatis.
            </p>
            <p class="text-xs text-slate-400 mt-3 font-mono" x-text="'Status: ' + (waStatus || 'initializing')"></p>
        </div>

        {{-- Connected State --}}
        <div x-show="status.connected" class="space-y-4">
            <div class="p-4 bg-green-50 border border-green-200 rounded-xl space-y-2.5">
                <div class="flex justify-between text-sm border-b border-green-100 pb-2">
                    <span class="text-slate-500">Nomor WhatsApp</span>
                    <span class="font-semibold text-slate-800" x-text="status.wa_number || '-'"></span>
                </div>
                <div class="flex justify-between text-sm border-b border-green-100 pb-2">
                    <span class="text-slate-500">Nama Akun</span>
                    <span class="font-semibold text-slate-800" x-text="status.wa_name || '-'"></span>
                </div>
                <div class="flex justify-between text-sm border-b border-green-100 pb-2">
                    <span class="text-slate-500">Wilayah</span>
                    <span class="font-semibold text-slate-800" x-text="status.wilayah || '-'"></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-slate-500">Status</span>
                    <span class="font-semibold text-green-600 flex items-center gap-1">
                        <span class="w-2 h-2 bg-green-500 rounded-full pulse-dot"></span>
                        Siap menerima pesan
                    </span>
                </div>
                <div class="flex justify-between text-sm" x-show="lastStatusEvent">
                    <span class="text-slate-500">Peristiwa terakhir</span>
                    <span class="font-mono text-[11px] text-slate-600" x-text="lastStatusEvent + (lastStatusAt ? ' • ' + new Date(lastStatusAt).toLocaleTimeString('id-ID') : '')"></span>
                </div>
            </div>

            {{-- Tombol disconnect/logout hanya untuk admin --}}
            @if(auth()->user()->isAdmin())
            <div class="grid grid-cols-2 gap-3">
                <button @click="disconnect()" :disabled="actioning"
                        class="btn btn-outline btn-sm justify-center py-2.5">
                    <span x-show="!actioning">Putuskan Koneksi</span>
                    <span x-show="actioning" class="flex items-center gap-2">
                        <span class="spinner spinner-sm"></span> Memutuskan...
                    </span>
                </button>
                <button @click="logout()" :disabled="actioning"
                        class="btn btn-danger btn-sm justify-center py-2.5">
                    <span x-show="!actioning">Logout Permanen</span>
                    <span x-show="actioning" class="flex items-center gap-2">
                        <span class="spinner spinner-sm"></span> Logout...
                    </span>
                </button>
            </div>
            <p class="text-xs text-slate-400 text-center">
                <strong>Putuskan</strong> untuk reconnect cepat (tanpa scan QR).
                <strong>Logout</strong> untuk ganti nomor (harus scan QR baru).
            </p>
            @else
            <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-center">
                <p class="text-xs text-slate-500">
                    Untuk memutuskan atau logout WhatsApp wilayah, hubungi Administrator.
                </p>
            </div>
            @endif
        </div>

        {{-- Disconnected: No QR --}}
        <div x-show="!status.connected && !qrCode && !waitingQr" class="text-center py-4">
            <div class="inline-flex items-center gap-2 px-4 py-2 bg-red-50 rounded-full text-red-600 font-semibold text-sm mb-6">
                <span class="w-2.5 h-2.5 bg-red-400 rounded-full"></span>
                Tidak Terhubung
            </div>
            <p class="text-slate-500 text-sm mb-6 leading-relaxed max-w-xs mx-auto">
                Klik tombol di bawah untuk mendapatkan QR Code, lalu scan dengan WhatsApp di HP wilayah.
            </p>
            <button @click="connect()" :disabled="actioning"
                    class="btn btn-success w-full justify-center py-3 text-base mb-3">
                <span x-show="!actioning">
                    <svg class="w-5 h-5 inline mr-2 -mt-0.5" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/>
                        <path d="M12 0C5.373 0 0 5.373 0 12c0 2.127.558 4.122 1.532 5.859L.073 23.927l6.232-1.631A11.935 11.935 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.818a9.788 9.788 0 01-5.122-1.444l-.367-.217-3.8.997 1.015-3.698-.24-.38A9.818 9.818 0 012.182 12C2.182 6.58 6.58 2.182 12 2.182S21.818 6.58 21.818 12 17.42 21.818 12 21.818z"/>
                    </svg>
                    Hubungkan WhatsApp Wilayah
                </span>
                <span x-show="actioning" class="flex items-center gap-2">
                    <span class="spinner spinner-sm"></span> Memuat QR Code...
                </span>
            </button>
            
            @if(auth()->user()->isAdmin())
            <button @click="resetSession()" :disabled="actioning"
                    class="btn btn-outline btn-sm w-full justify-center py-2.5">
                <span x-show="!actioning" class="flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    Reset Session (Hapus Data Corrupt)
                </span>
                <span x-show="actioning" class="flex items-center gap-2">
                    <span class="spinner spinner-sm"></span> Reset...
                </span>
            </button>
            <p class="text-xs text-slate-400 mt-2">
                Gunakan tombol Reset jika koneksi error atau tidak bisa scan QR
            </p>
            @endif
        </div>

        {{-- QR Code Display --}}
        <div x-show="qrCode && !status.connected" class="text-center">
            <p class="text-slate-600 text-sm mb-3 font-medium">Scan QR Code dengan WhatsApp HP wilayah</p>
            <div class="inline-block p-4 bg-white border-2 rounded-2xl shadow-lg mb-3" style="border-color: var(--brand-soft);">
                <img :src="`data:image/png;base64,${qrCode}`" :key="qrKey" alt="QR Code"
                     class="w-56 h-56 object-contain mx-auto">
            </div>
            <div class="mb-4">
                <p class="text-xs text-slate-400 mb-1">QR Code berlaku 60 detik — diperbarui otomatis</p>
                <div class="h-1 bg-slate-100 rounded-full overflow-hidden max-w-xs mx-auto">
                    <div class="h-full rounded-full" :key="'bar-' + qrKey" style="background: var(--brand); animation: qrCountdown 60s linear forwards" id="qr-progress"></div>
                </div>
            </div>
            <p class="text-xs text-slate-400 mb-4">Status &amp; QR dicek otomatis setiap 5 detik</p>
            <button @click="connect()" class="btn btn-outline w-full justify-center">
                🔄 Refresh QR Code
            </button>
        </div>
    </div>

    {{-- Error Banner --}}
    <div x-show="errorMsg" x-transition
         class="connection-alert card p-4 bg-red-50 border border-red-200 flex items-start gap-3" role="alert">
        <svg class="w-5 h-5 text-red-500 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
        </svg>
        <div class="flex-1 min-w-0">
            <p class="text-sm font-semibold text-red-800">Koneksi Gagal</p>
            <p class="text-sm text-red-700 mt-0.5">Koneksi WhatsApp belum tersedia. Periksa layanan wilayah atau hubungi administrator.</p>
            <details class="text-xs text-red-700 mt-2">
                <summary class="cursor-pointer">Detail teknis</summary>
                <p class="mt-2 break-all" x-text="errorMsg"></p>
            </details>
            @if(auth()->user()->isAdmin())
            <button @click="resetSession()" :disabled="actioning"
                    class="mt-3 btn btn-outline btn-sm text-red-600 border-red-300 hover:bg-red-100">
                <span x-show="!actioning">Reset sesi dan coba lagi</span>
                <span x-show="actioning" class="flex items-center gap-2">
                    <span class="spinner spinner-sm"></span> Reset...
                </span>
            </button>
            @endif
        </div>
        <button @click="errorMsg=null" class="ml-auto text-red-400 hover:text-red-600 shrink-0" aria-label="Tutup pemberitahuan koneksi">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    </div>

    {{-- Petunjuk --}}
    <div class="card p-5">
        <h3 class="font-bold text-slate-700 font-display mb-3 text-sm">Cara Menghubungkan WhatsApp Wilayah</h3>
        <ol class="space-y-3">
            @foreach([
                'Pastikan WA Sidecar (Node.js) berjalan di server',
                'Klik tombol "Hubungkan WhatsApp Wilayah" di atas',
                'Gunakan HP yang akan dijadikan nomor WA wilayah ini',
                'Buka WhatsApp di HP → Titik Tiga → Perangkat Tertaut',
                'Pilih "Tautkan Perangkat" lalu scan QR Code',
                'Tunggu status berubah menjadi Terhubung ✅',
            ] as $i => $step)
            <li class="flex gap-3 text-sm text-slate-600">
                <span class="w-6 h-6 rounded-full font-bold text-xs flex items-center justify-center flex-shrink-0 mt-0.5"
                      style="background: var(--brand-soft); color: var(--brand)">
                    {{ $i + 1 }}
                </span>
                {{ $step }}
            </li>
            @endforeach
        </ol>
    </div>

    {{-- Catatan penting --}}
    <div class="card p-4 bg-blue-50 border border-blue-200">
        <h4 class="font-semibold text-blue-900 text-sm mb-2 flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            Penting — Arsitektur Session per Wilayah
        </h4>
        <ul class="text-xs text-blue-800 space-y-1 list-disc list-inside">
            <li>Session WA ini <strong>bukan milik akun Anda pribadi</strong> — milik wilayah {{ auth()->user()->wilayah }}</li>
            <li>Login/logout dari aplikasi web <strong>tidak mempengaruhi</strong> status WhatsApp sama sekali</li>
            <li>Petugas dan koordinator dapat mengakses nomor WA sesuai dengan yang ditautkan</li>
            <li>Session otomatis dipulihkan saat server restart — tidak perlu scan ulang</li>
            <li>Untuk disconnect/logout, hanya Admin yang dapat melakukannya</li>
        </ul>
    </div>
</div>

<style>
@keyframes qrCountdown {
    from { width: 100%; }
    to   { width: 0%; }
}
</style>
@endsection

@push('scripts')
<script>
function waPage() {
    return {
        loading: true, actioning: false, errorMsg: null,
        status: { connected: false, wa_number: null, wa_name: null, wilayah: null },
        qrCode: null, waitingQr: false, waStatus: null,
        qrKey: 0, qrFetchedAt: 0, qrRefreshing: false,
        wasConnected: false,
        lastStatusEvent: null, lastStatusAt: null,
        pollTimer: null, qrPollTimer: null, qrPollAttempts: 0,

        async init() {
            await this.checkStatus();
            // PERBAIKAN: Jangan auto-polling QR jika status disconnected
            // Biarkan user klik tombol "Hubungkan" terlebih dahulu
            // if (this.qrCode && !this.status.connected) {
            //     this.startQrPolling();
            // }
        },

        pickQr(data) {
            return data.qrCode || data.qr_code || null;
        },

        async checkStatus() {
            this.loading = true;
            try {
                const r    = await apiFetch('/api/whatsapp/status');
                const data = await r.json();
                this.status          = data;
                this.waStatus        = data.status || null;
                this.lastStatusEvent = data.last_status_event || this.lastStatusEvent;
                this.lastStatusAt    = data.last_status_at || this.lastStatusAt;
                if (data.error) this.errorMsg = data.error;
                if (['error', 'auth_failed'].includes(this.waStatus)) this.waitingQr = false;

                if (data.connected) {
                    if (!this.wasConnected) {
                        toast('WhatsApp wilayah terhubung!', 'success');
                    }
                    this.wasConnected = true;
                    this.stopPolling();
                    this.qrCode    = null;
                    this.waitingQr = false;
                    this.errorMsg  = null;
                    // Muat ulang ringan agar info nomor/nama terbaru tampil
                    if (!this.status.wa_number && data.wa_number) this.status = data;
                } else {
                    this.wasConnected = false;

                    // QR dari status event (C6): tampilkan/refresh otomatis bila berubah
                    const qr = this.pickQr(data);
                    if (qr && this.qrCode && qr !== this.qrCode) {
                        this.qrCode = qr;
                        this.qrKey++;
                        this.qrFetchedAt = Date.now();
                        toast('QR Code diperbarui', 'info', 2500);
                    }

                    // Lanjutkan polling status selama menunggu QR / proses koneksi
                    const waitingStates = ['qr', 'initializing', 'connecting', 'starting', 'waiting_qr'];
                    if (this.qrCode || this.waitingQr || waitingStates.includes(this.waStatus)) {
                        this.scheduleStatusPoll();
                    }

                    // Refresh QR sebelum kedaluwarsa (60 detik)
                    if (this.qrCode && !this.qrRefreshing && Date.now() - this.qrFetchedAt > 45000) {
                        await this.refreshQr();
                    }
                }
            } catch (e) {
                this.errorMsg = 'Tidak dapat menghubungi server. Pastikan Laravel & WA Sidecar berjalan.';
            } finally {
                this.loading = false;
            }
        },

        async refreshQr() {
            this.qrRefreshing = true;
            try {
                const r = await apiFetch('/api/whatsapp/qr');
                const data = await r.json();
                if (data.connected) {
                    await this.checkStatus();
                    return;
                }
                const qr = this.pickQr(data);
                if (qr && qr !== this.qrCode) {
                    this.qrCode = qr;
                    this.qrKey++;
                    this.qrFetchedAt = Date.now();
                }
            } catch (e) {
            } finally {
                this.qrRefreshing = false;
            }
        },

        scheduleStatusPoll() {
            clearTimeout(this.pollTimer);
            this.pollTimer = setTimeout(() => this.checkStatus(), 5000);
        },

        stopPolling() {
            clearTimeout(this.pollTimer);
            clearInterval(this.qrPollTimer);
            this.qrPollTimer = null;
        },

        startQrPolling() {
            clearInterval(this.qrPollTimer);
            this.qrPollAttempts = 0;
            this.qrPollTimer = setInterval(() => this.pollQr(), 2500);
            this.pollQr();
        },

        async pollQr() {
            if (this.status.connected || this.qrCode) {
                this.waitingQr = false;
                clearInterval(this.qrPollTimer);
                return;
            }
            this.qrPollAttempts++;
            if (this.qrPollAttempts > 48) {
                this.waitingQr = false;
                clearInterval(this.qrPollTimer);
                this.errorMsg = 'QR tidak muncul setelah 2 menit. Restart WA Sidecar atau set PUPPETEER_EXECUTABLE_PATH ke Chrome di wa-sidecar/.env';
                return;
            }
            try {
                const r    = await apiFetch('/api/whatsapp/qr');
                const data = await r.json();
                this.waStatus = data.status || this.waStatus;
                if (data.error || this.waStatus === 'error' || this.waStatus === 'auth_failed') {
                    this.errorMsg  = data.error || 'Browser WhatsApp gagal. Cek PUPPETEER_EXECUTABLE_PATH di wa-sidecar/.env lalu klik Hubungkan lagi.';
                    this.waitingQr = false;
                    clearInterval(this.qrPollTimer);
                    return;
                }
                if (data.connected) {
                    await this.checkStatus();
                    return;
                }
                const qr = this.pickQr(data);
                if (qr) {
                    this.qrCode    = qr;
                    this.qrKey++;
                    this.qrFetchedAt = Date.now();
                    this.waitingQr = false;
                    this.errorMsg  = null;
                    clearInterval(this.qrPollTimer);
                    toast('QR Code siap — silakan scan!', 'success', 6000);
                    this.scheduleStatusPoll();
                }
            } catch (e) {}
        },

        async connect() {
            this.actioning = true;
            this.qrCode    = null;
            this.errorMsg  = null;
            this.waitingQr = true;
            this.stopPolling();
            try {
                const r    = await apiFetch('/api/whatsapp/connect', { method: 'POST' });
                const data = await r.json();
                this.waStatus = data.status || 'initializing';

                const qr = this.pickQr(data);
                if (qr) {
                    this.qrCode    = qr;
                    this.qrKey++;
                    this.qrFetchedAt = Date.now();
                    this.waitingQr = false;
                    toast('QR Code siap, silakan scan!', 'success', 6000);
                    this.scheduleStatusPoll();
                } else if (data.connected) {
                    this.status.connected = true;
                    this.waitingQr = false;
                    toast('WhatsApp wilayah terhubung!', 'success');
                } else {
                    toast('Memuat QR... tunggu sebentar', 'info', 4000);
                    this.startQrPolling();
                    this.scheduleStatusPoll();
                }
                if (data.success === false && data.error && !data.polling) {
                    this.errorMsg  = data.error;
                    this.waitingQr = false;
                } else if (data.polling || data.warning) {
                    this.startQrPolling();
                    this.scheduleStatusPoll();
                }
            } catch (e) {
                this.errorMsg  = 'Gagal menghubungkan WhatsApp. Pastikan WA Sidecar berjalan (npm start di folder wa-sidecar).';
                this.waitingQr = false;
            } finally {
                this.actioning = false;
            }
        },

        async disconnect() {
            if (!confirm('Putuskan koneksi WhatsApp wilayah ini? Semua petugas tidak bisa kirim/terima pesan WA sampai reconnect.')) return;
            this.actioning = true;
            try {
                await apiFetch('/api/whatsapp/disconnect', { method: 'POST' });
                this.status.connected = false;
                this.status.wa_number = null;
                this.status.wa_name   = null;
                this.qrCode = null;
                this.waitingQr = false;
                this.stopPolling();
                toast('WhatsApp wilayah diputuskan', 'success');
            } catch (e) {
                toast('Gagal memutuskan koneksi', 'error');
            } finally {
                this.actioning = false;
            }
        },

        async logout() {
            if (!confirm('LOGOUT PERMANEN? Seluruh petugas wilayah ini harus menunggu Admin scan QR baru untuk koneksi kembali.')) return;
            this.actioning = true;
            try {
                await apiFetch('/api/whatsapp/logout', { method: 'POST' });
                this.status.connected = false;
                this.status.wa_number = null;
                this.status.wa_name   = null;
                this.qrCode = null;
                this.waitingQr = false;
                this.stopPolling();
                toast('Logout berhasil. Hubungi Admin untuk scan QR baru.', 'success');
            } catch (e) {
                toast('Gagal logout', 'error');
            } finally {
                this.actioning = false;
            }
        },

        async resetSession() {
            if (!confirm('Reset session WhatsApp? Ini akan menghapus data session yang corrupt dan memungkinkan scan QR baru.\n\nGunakan ini jika:\n• Error "Target closed" atau browser crash\n• QR code tidak muncul\n• Session tidak bisa connect\n\nLanjutkan?')) return;
            this.actioning = true;
            this.errorMsg = null;
            try {
                const r = await apiFetch('/api/whatsapp/reset', { method: 'POST' });
                const data = await r.json();
                
                if (data.success) {
                    this.status.connected = false;
                    this.status.wa_number = null;
                    this.status.wa_name   = null;
                    this.qrCode = null;
                    this.waitingQr = false;
                    this.stopPolling();
                    toast('Session berhasil direset. Klik "Hubungkan WhatsApp" untuk scan QR baru.', 'success', 5000);
                } else {
                    this.errorMsg = data.error || 'Gagal reset session';
                    toast('Gagal reset session', 'error');
                }
            } catch (e) {
                this.errorMsg = 'Gagal reset session. Pastikan WA Sidecar berjalan.';
                toast('Gagal reset session', 'error');
            } finally {
                this.actioning = false;
            }
        },
    };
}
</script>
@endpush
