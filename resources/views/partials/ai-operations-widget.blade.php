<div x-data="aiOpsWidget()" x-init="init()" class="card p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-bold text-slate-800 font-display text-sm">Riwayat Operasi AI</h3>
        <span class="text-[10px] text-slate-400">
            <span x-text="pendingCount" x-show="pendingCount > 0" class="text-amber-600 font-bold"></span>
            <span x-text="pendingCount > 0 ? 'pending' : ''"></span>
        </span>
    </div>

    <div x-show="loading" class="flex items-center gap-2 text-xs text-slate-400 py-3">
        <div class="spinner w-3 h-3"></div>
        Memuat...
    </div>

    <template x-if="!loading && operations.length === 0">
        <p class="text-xs text-slate-400 py-3 text-center">Belum ada operasi AI</p>
    </template>

    <div class="space-y-1.5 max-h-[300px] overflow-y-auto custom-scrollbar -mx-1 px-1">
        <template x-for="op in operations" :key="op.id">
            <div class="flex items-start gap-2 p-1.5 rounded-lg text-xs hover:bg-slate-50 transition-colors">
                {{-- Status dot --}}
                <span class="mt-0.5 shrink-0 w-2 h-2 rounded-full"
                      :class="{
                          'bg-green-500': op.status === 'completed',
                          'bg-red-400': op.status === 'failed',
                          'bg-amber-400 animate-pulse': op.status === 'running' || op.status === 'pending',
                          'bg-slate-300': op.status === 'cancelled'
                      }">
                </span>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-1.5">
                        <span class="font-semibold text-slate-700 capitalize" x-text="op.type"></span>
                        <span class="text-[9px] px-1 py-0.5 rounded"
                              :class="{
                                  'bg-green-100 text-green-700': op.status === 'completed',
                                  'bg-red-100 text-red-600': op.status === 'failed',
                                  'bg-amber-100 text-amber-700': op.status === 'running' || op.status === 'pending',
                              }"
                              x-text="op.status">
                        </span>
                        <span x-show="op.progress && op.progress > 0 && op.progress < 100"
                              class="text-[9px] text-slate-400" x-text="op.progress + '%'">
                        </span>
                    </div>
                    <div x-show="op.source" class="text-[9px] text-slate-400 truncate" x-text="op.source"></div>
                    <div x-show="op.error_message" class="text-[9px] text-red-400 truncate mt-0.5" x-text="op.error_message"></div>
                    <div x-show="op.started_at" class="text-[9px] text-slate-400 mt-0.5" x-text="fmtTime(op.started_at)"></div>
                </div>
            </div>
        </template>
    </div>
</div>

@once
@push('scripts')
<script>
function aiOpsWidget() {
    return {
        loading: true,
        operations: [],
        pendingCount: 0,
        async init() {
            await this.load();
            setInterval(() => this.load(), 15000);
        },
        async load() {
            try {
                const r = await fetch('/api/ai/operations');
                const d = await r.json();
                if (d.success) {
                    this.operations = d.operations;
                    this.pendingCount = d.operations.filter(o => o.status === 'pending' || o.status === 'running').length;
                }
            } catch (e) {}
            finally { this.loading = false; }
        },
        fmtTime(ts) {
            if (!ts) return '';
            const d = new Date(ts);
            return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        }
    };
}
</script>
@endpush
@endonce
