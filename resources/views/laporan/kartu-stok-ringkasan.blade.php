@extends('layouts.app')

@section('title', 'Kartu Stok')

@section('content')
<x-sf.page-header title="Kartu Stok" subtitle="Saldo awal, masuk, keluar, saldo akhir per item">
    <x-slot:actions>
        @if(($filters['outlet_id'] ?? null) || ($filters['brand_id'] ?? null))
            <a href="{{ route('laporan.kartu-stok.export', request()->query()) }}" class="sf-btn-secondary min-h-11 px-3 text-xs">Export</a>
        @endif
    </x-slot:actions>
</x-sf.page-header>

<div
    x-data="kartuStokTable(@js($rows->values()))"
    class="px-4 py-5 lg:px-6 lg:py-6 max-w-7xl mx-auto w-full space-y-4"
>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-[var(--shadow-card)] p-4">
        <form method="GET" action="{{ route('laporan.kartu-stok') }}" class="flex flex-wrap lg:flex-nowrap items-center gap-2">
            <select name="brand_id" onchange="this.form.outlet_id.value=''; this.form.submit()" class="sf-input text-base min-h-11 flex-1 min-w-[160px]" aria-label="Brand">
                <option value="">Semua Brand</option>
                @foreach($brands as $brand)
                    <option value="{{ $brand->id }}" @selected((string) ($filters['brand_id'] ?? '') === (string) $brand->id)>{{ $brand->name }}</option>
                @endforeach
            </select>

            <select name="outlet_id" onchange="this.form.submit()" class="sf-input text-base min-h-11 flex-1 min-w-[160px]" @required(!($filters['brand_id'] ?? null)) @disabled($outlets->count() <= 1 && !($filters['brand_id'] ?? null)) aria-label="Outlet">
                @if($filters['brand_id'] ?? null)
                    <option value="" @selected(!($filters['outlet_id'] ?? null))>Semua outlet</option>
                @endif
                @foreach($outlets as $outlet)
                    <option value="{{ $outlet->id }}" @selected((string) ($filters['outlet_id'] ?? '') === (string) $outlet->id)>{{ $outlet->name }}</option>
                @endforeach
            </select>

            <div class="shrink-0 w-56">
                <x-sf.date-range-picker name="date" :from="$filters['date_from'] ?? $dateFrom->toDateString()" :to="$filters['date_to'] ?? $dateTo->toDateString()" />
            </div>

            <select x-model="categoryFilter" class="sf-input text-base min-h-11 flex-1 min-w-[140px]">
                <option value="">Semua kategori</option>
                <template x-for="cat in categories" :key="cat">
                    <option :value="cat" x-text="cat"></option>
                </template>
            </select>

            <div class="relative flex-1 min-w-[160px]">
                <i class="ti ti-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" aria-hidden="true"></i>
                <input type="search" x-model="search" placeholder="Cari item/SKU..." class="sf-input text-base min-h-11 w-full pl-9">
            </div>
        </form>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <x-sf.stat label="Total Item Bergerak" :value="$rows->count()" />
        <x-sf.stat label="Item Habis (Saldo 0)" :value="$rows->where('saldo_akhir', '<=', 0)->count()" />
        <x-sf.stat label="Periode" :value="$dateFrom->format('d M').' - '.$dateTo->format('d M Y')" />
    </div>

    <div class="lg:hidden space-y-3">
        <template x-for="row in filteredRows" :key="row.item_id">
            <a :href="detailUrl(row.item_id)" class="block">
                <x-sf.card>
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold text-gray-900" x-text="row.item_name"></p>
                            <p class="text-xs text-gray-500" x-text="row.canonical_sku + ' · ' + row.category_name"></p>
                        </div>
                        <span class="badge-void" x-show="parseFloat(row.saldo_akhir) <= 0">Habis</span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 mt-3 text-sm">
                        <div><span class="text-gray-500">Saldo Awal</span><br><span x-text="formatQty(row.saldo_awal) + ' ' + row.unit"></span></div>
                        <div class="text-right"><span class="text-gray-500">Saldo Akhir</span><br><span class="font-bold" :class="parseFloat(row.saldo_akhir) <= 0 ? 'text-red-600' : 'text-gray-900'" x-text="formatQty(row.saldo_akhir) + ' ' + row.unit"></span></div>
                        <div class="text-green-700" x-text="'Masuk: +' + formatQty(row.total_masuk)"></div>
                        <div class="text-right text-red-600" x-text="'Keluar: ' + formatQty(row.total_keluar)"></div>
                        <div class="text-amber-600" x-text="'Spoil: ' + formatQty(row.total_spoil ?? 0)"></div>
                    </div>
                </x-sf.card>
            </a>
        </template>
        <x-sf.empty-state x-show="filteredRows.length === 0" title="Tidak ada pergerakan" description="Coba ubah pencarian/filter kategori, atau pilih brand, outlet, dan rentang tanggal lain." />
    </div>

    @php
        $gridDays = [];
        for ($d = $dateFrom->copy()->startOfDay(); $d->lte($dateTo); $d->addDay()) {
            $gridDays[] = $d->copy();
        }
        $gridTableWidth = 180 + 100 + count($gridDays) * (4 * 56);
    @endphp

    <div class="hidden lg:block">
        <x-sf.card padding="false">
            <p class="px-4 pt-3 text-xs text-gray-500">Klik header Item untuk urutkan A-Z/Z-A. Geser tabel ke samping untuk lihat tanggal lain.</p>
            <div class="overflow-x-auto max-h-[75vh] overflow-y-auto mt-2">
                <table class="text-xs border-collapse table-fixed" style="width: {{ $gridTableWidth }}px">
                    <thead>
                        <tr class="bg-gray-50">
                            <th rowspan="2" class="sticky top-0 left-0 z-30 bg-gray-50 px-3 py-2 text-left font-semibold text-gray-600 w-[180px] align-bottom cursor-pointer select-none" @click="sortBy('item_name')">
                                <span class="inline-flex items-center gap-1">Item <i class="ti" :class="sortIconClass('item_name')" aria-hidden="true"></i></span>
                            </th>
                            <th rowspan="2" class="sticky top-0 left-[180px] z-30 bg-gray-50 px-2 py-2 text-right font-semibold text-gray-600 w-[100px] align-bottom cursor-pointer select-none" @click="sortBy('saldo_awal')">
                                <span class="inline-flex items-center gap-1">Saldo Awal <i class="ti" :class="sortIconClass('saldo_awal')" aria-hidden="true"></i></span>
                            </th>
                            @foreach($gridDays as $gd)
                                <th colspan="4" class="sticky top-0 z-20 bg-gray-50 h-9 px-2 text-center font-semibold text-gray-600 border-l border-gray-200 whitespace-nowrap leading-9">{{ $gd->translatedFormat('D, d/m') }}</th>
                            @endforeach
                        </tr>
                        <tr class="bg-gray-50">
                            @foreach($gridDays as $gd)
                                <th class="sticky top-9 z-20 bg-gray-50 px-1 py-1.5 text-center font-medium text-gray-500 border-l border-gray-200 w-[56px]">IN</th>
                                <th class="sticky top-9 z-20 bg-gray-50 px-1 py-1.5 text-center font-medium text-gray-500 w-[56px]">OUT</th>
                                <th class="sticky top-9 z-20 bg-gray-50 px-1 py-1.5 text-center font-medium text-gray-500 w-[56px]">SPOIL</th>
                                <th class="sticky top-9 z-20 bg-gray-50 px-1 py-1.5 text-center font-medium text-gray-500 w-[56px]">BAL</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="row in filteredRows" :key="row.item_id">
                            <tr class="border-t border-gray-100" :class="parseFloat(row.saldo_akhir) <= 0 ? 'bg-red-50/40' : ''">
                                <td class="sticky left-0 z-10 bg-white px-3 py-2 align-top w-[180px]" :class="parseFloat(row.saldo_akhir) <= 0 ? 'bg-red-50/40' : ''">
                                    <p class="font-semibold text-gray-900" x-text="row.item_name"></p>
                                    <p class="text-[11px] text-gray-500" x-text="row.canonical_sku + ' · ' + row.category_name"></p>
                                    <a :href="detailUrl(row.item_id)" class="text-primary-700 underline text-[11px]">Lihat Kartu</a>
                                </td>
                                <td class="sticky left-[180px] z-10 bg-white px-2 py-2 align-top text-right text-gray-700" :class="parseFloat(row.saldo_akhir) <= 0 ? 'bg-red-50/40' : ''" x-text="formatQty(row.saldo_awal)"></td>
                                <template x-for="day in row.days" :key="row.item_id + '-' + day.date">
                                    <td class="px-1 py-2 border-l border-gray-100 text-center align-top">
                                        <div class="text-green-700" x-text="parseFloat(day.in) > 0 ? '+' + formatQty(day.in) : '-'"></div>
                                        <div class="text-red-600" x-text="parseFloat(day.out) < 0 ? formatQty(day.out) : '-'"></div>
                                        <div class="text-amber-600" x-text="parseFloat(day.spoil) < 0 ? formatQty(day.spoil) : '-'"></div>
                                        <div class="font-semibold" :class="parseFloat(day.bal) <= 0 ? 'text-red-600' : 'text-gray-900'" x-text="formatQty(day.bal)"></div>
                                    </td>
                                </template>
                            </tr>
                        </template>
                        <tr x-show="filteredRows.length === 0">
                            <td colspan="{{ 2 + count($gridDays) * 4 }}" class="px-4 py-10 text-center text-gray-500">Tidak ada pergerakan yang cocok dengan pencarian/filter.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </x-sf.card>
    </div>
</div>
@endsection

@push('scripts')
<script>
function kartuStokTable(rows) {
    return {
        rows: rows,
        search: '',
        categoryFilter: '',
        sortKey: 'item_name',
        sortDir: 'asc',
        get categories() {
            return [...new Set(this.rows.map((r) => r.category_name))].sort();
        },
        get filteredRows() {
            let list = this.rows;

            if (this.search.trim() !== '') {
                const needle = this.search.trim().toLowerCase();
                list = list.filter((r) => r.item_name.toLowerCase().includes(needle) || r.canonical_sku.toLowerCase().includes(needle));
            }

            if (this.categoryFilter !== '') {
                list = list.filter((r) => r.category_name === this.categoryFilter);
            }

            const key = this.sortKey;
            const dir = this.sortDir === 'asc' ? 1 : -1;
            const numericKeys = ['saldo_awal', 'total_masuk', 'total_keluar', 'total_spoil', 'saldo_akhir', 'jumlah_transaksi'];

            return [...list].sort((a, b) => {
                let av = a[key];
                let bv = b[key];

                if (numericKeys.includes(key)) {
                    av = parseFloat(av);
                    bv = parseFloat(bv);
                } else {
                    av = String(av).toLowerCase();
                    bv = String(bv).toLowerCase();
                }

                if (av < bv) return -1 * dir;
                if (av > bv) return 1 * dir;

                return 0;
            });
        },
        sortBy(key) {
            if (this.sortKey === key) {
                this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                this.sortKey = key;
                this.sortDir = 'asc';
            }
        },
        sortIconClass(key) {
            if (this.sortKey !== key) {
                return 'ti-arrows-sort text-gray-300';
            }

            return this.sortDir === 'asc' ? 'ti-sort-ascending text-primary-700' : 'ti-sort-descending text-primary-700';
        },
        formatQty(value) {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(parseFloat(value));
        },
        detailUrl(itemId) {
            const params = new URLSearchParams(window.location.search);

            return '{{ url('/laporan/kartu-stok') }}/' + itemId + '?' + params.toString();
        },
    };
}
</script>
@endpush
