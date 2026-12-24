@extends('layouts.app')

@section('title', $item->name)

@section('content')
<x-sf.page-header
    title="{{ $item->name }}"
    subtitle="Master Barang Utensil · {{ $item->brand?->name ?? 'Tanpa brand' }}"
    back="{{ route('master-data.utensil-items.index') }}"
>
    <x-slot:actions>
        @can('manage_items')
            <a href="{{ route('master-data.utensil-items.edit', $item) }}" class="sf-btn-primary text-xs px-3 py-2 min-h-11">Edit Barang</a>
            <form method="POST" action="{{ route('master-data.utensil-items.toggle-active', $item) }}">
                @csrf
                @method('PATCH')
                <button type="submit" class="sf-btn-secondary text-xs px-3 py-2 min-h-11">
                    {{ $item->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                </button>
            </form>
        @endcan
    </x-slot:actions>
</x-sf.page-header>

<div class="p-4 lg:p-6 pb-24 w-full max-w-5xl mx-auto space-y-4">
    @if(session('success'))
        <div class="rounded-2xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-gray-100 p-5">
        <div class="flex flex-col md:flex-row gap-5">
            <div class="h-40 w-40 rounded-2xl bg-gray-100 overflow-hidden shrink-0 flex items-center justify-center text-sm font-semibold text-gray-400">
                @if($item->photo_url)
                    <img src="{{ $item->photo_url }}" alt="{{ $item->name }}" class="h-full w-full object-cover">
                @else
                    <span aria-hidden="true">IMG</span>
                @endif
            </div>
            <dl class="grid grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-3 text-sm flex-1">
                <div><dt class="text-xs text-gray-400">Kode</dt><dd class="font-semibold text-gray-800">{{ $item->canonical_sku }}</dd></div>
                <div><dt class="text-xs text-gray-400">Brand pemilik</dt><dd class="font-semibold text-gray-800">{{ $item->brand?->name ?? '—' }}</dd></div>
                <div><dt class="text-xs text-gray-400">Status</dt><dd class="font-semibold text-gray-800">{{ $item->is_active ? 'Aktif' : 'Nonaktif' }}{{ $item->isMasterIncomplete() ? ' · Master belum lengkap' : '' }}</dd></div>
                <div><dt class="text-xs text-gray-400">Departemen</dt><dd class="font-semibold text-gray-800">{{ $item->department_label ?? $item->primaryDepartment?->name ?? '—' }}</dd></div>
                <div><dt class="text-xs text-gray-400">Satuan order</dt><dd class="font-semibold text-gray-800">{{ $item->baseUnit?->name }} ({{ $item->baseUnit?->code }})</dd></div>
                <div><dt class="text-xs text-gray-400">Kategori khusus</dt><dd class="font-semibold text-gray-800">{{ $item->special_category ? ($specialCategories[$item->special_category] ?? $item->special_category) : '—' }}</dd></div>
                <div class="col-span-2 lg:col-span-3"><dt class="text-xs text-gray-400">Spesifikasi</dt><dd class="text-gray-700">{{ $item->specification ?? '—' }}</dd></div>
                <div class="col-span-2 lg:col-span-3"><dt class="text-xs text-gray-400">Outlet pemakai</dt><dd class="text-gray-700">{{ $item->outlets->pluck('name')->join(', ') ?: '—' }}</dd></div>
            </dl>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 p-5 space-y-4">
        <div>
            <h2 class="text-sm font-bold text-gray-800">Harga per Outlet</h2>
            <p class="text-xs text-gray-500">Perbarui harga untuk satu outlet saja; harga outlet lain tidak ikut berubah dan setiap pembaruan tercatat di riwayat.</p>
        </div>

        @foreach($item->outlets as $outlet)
            @php $price = $item->utensilOutletPrices->firstWhere('outlet_id', $outlet->id); @endphp
            <div class="rounded-xl border border-gray-100 px-4 py-3">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex-1 min-w-40">
                        <p class="text-sm font-semibold text-gray-800">{{ $outlet->name }}</p>
                        <p class="text-xs text-gray-500">
                            @if($price)
                                Harga berlaku Rp {{ number_format((float) $price->price, 0, ',', '.') }}
                                {{ $price->supplier_name ? '· '.$price->supplier_name : '' }}
                                · diperbarui {{ $price->updated_at?->format('d M Y H:i') }}
                                {{ $price->updatedBy ? 'oleh '.$price->updatedBy->name : '' }}
                            @else
                                Harga belum diisi untuk outlet ini.
                            @endif
                        </p>
                    </div>
                    @can('manage_items')
                        <form method="POST" action="{{ route('master-data.utensil-items.prices.update', $item) }}"
                              class="flex flex-wrap items-center gap-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
                            <input type="number" name="price" min="0" step="0.01" required
                                   value="{{ $price ? rtrim(rtrim((string) $price->price, '0'), '.') : '' }}"
                                   placeholder="Harga baru" class="sf-input text-sm py-1 px-2 h-auto w-36">
                            <input type="text" name="supplier_name" maxlength="255"
                                   value="{{ $price?->supplier_name }}" placeholder="Supplier (opsional)"
                                   class="sf-input text-sm py-1 px-2 h-auto w-44">
                            <button type="submit" class="sf-btn-primary text-sm px-3 py-1.5">Perbarui Harga</button>
                        </form>
                    @endcan
                </div>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 p-5 space-y-3">
        <h2 class="text-sm font-bold text-gray-800">Riwayat Pembaruan Harga</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                        <th class="py-2 pr-4">Waktu</th>
                        <th class="py-2 pr-4">Outlet</th>
                        <th class="py-2 pr-4">Harga lama</th>
                        <th class="py-2 pr-4">Harga baru</th>
                        <th class="py-2 pr-4">Supplier</th>
                        <th class="py-2">Diubah oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($item->utensilPriceHistories as $history)
                        <tr>
                            <td class="py-2 pr-4 text-gray-700 whitespace-nowrap">{{ $history->created_at?->format('d M Y H:i') }}</td>
                            <td class="py-2 pr-4 text-gray-700">{{ $history->outlet?->name ?? '—' }}</td>
                            <td class="py-2 pr-4 text-gray-700">{{ $history->old_price !== null ? 'Rp '.number_format((float) $history->old_price, 0, ',', '.') : '—' }}</td>
                            <td class="py-2 pr-4 font-semibold text-gray-800">Rp {{ number_format((float) $history->new_price, 0, ',', '.') }}</td>
                            <td class="py-2 pr-4 text-gray-700">{{ $history->supplier_name ?? '—' }}</td>
                            <td class="py-2 text-gray-700">{{ $history->changedBy?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-500">Belum ada pembaruan harga.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
