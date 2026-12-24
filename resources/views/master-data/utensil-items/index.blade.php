@extends('layouts.app')

@section('title', 'Master Barang Utensil')

@section('content')
<x-sf.page-header title="Master Barang Utensil" subtitle="Utensil/Project per brand & outlet, tanpa konversi satuan">
    <x-slot:actions>
        @can('manage_items')
            <a href="{{ route('master-data.utensil-items.create') }}" class="sf-btn-primary text-xs px-3 py-2 min-h-11">
                + Tambah Barang Utensil
            </a>
        @endcan
    </x-slot:actions>
</x-sf.page-header>

<div class="p-4 lg:p-6 pb-24 w-full space-y-4">
    @if(session('success'))
        <div class="rounded-2xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif

    <form method="GET" action="{{ route('master-data.utensil-items.index') }}"
          class="flex flex-wrap gap-3 items-center border border-gray-100 bg-white p-3 rounded-2xl">
        <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama, kode, spesifikasi"
               class="sf-input text-sm flex-1 min-w-48">
        <select name="brand_id" class="sf-input text-sm">
            <option value="">Semua brand</option>
            @foreach($brands as $brand)
                <option value="{{ $brand->id }}" @selected((string) $brandFilter === (string) $brand->id)>{{ $brand->name }}</option>
            @endforeach
        </select>
        <select name="outlet_id" class="sf-input text-sm">
            <option value="">Semua outlet</option>
            @foreach($outlets as $outlet)
                <option value="{{ $outlet->id }}" @selected((string) $outletFilter === (string) $outlet->id)>{{ $outlet->name }}</option>
            @endforeach
        </select>
        <select name="dept_id" class="sf-input text-sm">
            <option value="">Semua departemen</option>
            @foreach($departments as $department)
                <option value="{{ $department->id }}" @selected((string) $deptFilter === (string) $department->id)>{{ $department->name }}</option>
            @endforeach
        </select>
        <select name="special_category" class="sf-input text-sm">
            <option value="">Semua kategori khusus</option>
            @foreach($specialCategories as $code => $label)
                <option value="{{ $code }}" @selected($specialFilter === $code)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="status" class="sf-input text-sm">
            <option value="">Aktif & nonaktif</option>
            <option value="active" @selected($statusFilter === 'active')>Aktif</option>
            <option value="inactive" @selected($statusFilter === 'inactive')>Nonaktif</option>
            <option value="incomplete" @selected($statusFilter === 'incomplete')>Belum lengkap</option>
        </select>
        <button type="submit" class="sf-btn-primary text-sm px-4 py-2">Filter</button>
    </form>

    <div class="bg-white rounded-2xl border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                    <th class="px-4 py-3">Barang</th>
                    <th class="px-4 py-3">Brand</th>
                    <th class="px-4 py-3">Outlet</th>
                    <th class="px-4 py-3">Departemen</th>
                    <th class="px-4 py-3">Satuan</th>
                    <th class="px-4 py-3">Harga per outlet</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($items as $item)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <div class="h-11 w-11 rounded-xl bg-gray-100 overflow-hidden shrink-0 flex items-center justify-center text-xs font-semibold text-gray-400">
                                    @if($item->photo_url)
                                        <img src="{{ $item->photo_url }}" alt="{{ $item->name }}" loading="lazy" class="h-full w-full object-cover">
                                    @else
                                        <span aria-hidden="true">IMG</span>
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <a href="{{ route('master-data.utensil-items.show', $item) }}" class="font-semibold text-gray-800 hover:text-primary-700">{{ $item->name }}</a>
                                    <p class="text-[11px] text-gray-400">{{ $item->canonical_sku }}{{ $item->specification ? ' · '.$item->specification : '' }}</p>
                                    @if($item->isMasterIncomplete())
                                        <span class="text-[10px] font-semibold bg-red-50 text-red-700 px-1.5 py-0.5 rounded-full">Belum lengkap — lengkapi detail</span>
                                    @endif
                                    @if($item->special_category)
                                        <span class="text-[10px] font-semibold bg-amber-50 text-amber-700 px-1.5 py-0.5 rounded-full">{{ $specialCategories[$item->special_category] ?? $item->special_category }}</span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $item->brand?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $item->outlets->pluck('name')->join(', ') ?: '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $item->department_label ?? $item->primaryDepartment?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $item->baseUnit?->code ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">
                            @forelse($item->utensilOutletPrices as $price)
                                <div class="whitespace-nowrap">{{ $price->outlet?->name }}: Rp {{ number_format((float) $price->price, 0, ',', '.') }}</div>
                            @empty
                                <span class="text-gray-400">Belum diisi</span>
                            @endforelse
                        </td>
                        <td class="px-4 py-3">
                            @if($item->is_active)
                                <span class="text-[11px] font-semibold bg-green-50 text-green-700 px-2 py-0.5 rounded-full">Aktif</span>
                            @else
                                <span class="text-[11px] font-semibold bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full">Nonaktif</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-gray-500">
                            Belum ada barang utensil. Tambahkan barang per brand/outlet supaya katalog tab Utensil/Project terisi.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $items->links() }}
</div>
@endsection
