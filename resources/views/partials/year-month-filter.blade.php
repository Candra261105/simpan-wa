{{-- Filter periode: tahun + bulan (sama dengan Dashboard / Statistik Layanan) --}}
<div class="flex flex-wrap gap-3 items-end">
    <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Tahun</label>
        <select x-model="year" @change="{{ $onChange ?? 'onPeriodChange()' }}" class="input text-sm w-28">
            @for ($y = date('Y'); $y >= date('Y') - 3; $y--)
                <option value="{{ $y }}">{{ $y }}</option>
            @endfor
        </select>
    </div>
    <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Bulan</label>
        <select x-model="month" @change="{{ $onChange ?? 'onPeriodChange()' }}" class="input text-sm w-36">
            <option value="">Semua Bulan</option>
            @foreach(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $i => $m)
                <option value="{{ $i + 1 }}">{{ $m }}</option>
            @endforeach
        </select>
    </div>
    @if (!empty($showReload))
    <button type="button" @click="{{ $onChange ?? 'onPeriodChange()' }}" class="btn btn-outline btn-sm">Muat Data</button>
    @endif
</div>
