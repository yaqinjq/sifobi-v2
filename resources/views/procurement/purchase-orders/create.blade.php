@extends('layouts.app')

@section('title', 'Buat Purchase Order')

@section('topbar')
<x-sf.page-header
    title="Buat Purchase Order"
    subtitle="{{ $outlet?->name ?? 'Pilih outlet' }}"
    back="{{ route('procurement.purchase-orders.index') }}"
/>
@endsection

@section('content')
<div class="px-4 pt-4 pb-44 lg:px-6 lg:pb-4 max-w-3xl mx-auto w-full"
     x-data="poForm()"
     x-init="init()">

    {{-- Info header (read-only, kecuali Outlet kalau user punya >1 outlet) --}}
    <div class="rounded-xl bg-gray-50 border border-gray-100 px-4 py-3 mb-4 space-y-1.5">
        <div class="flex items-center gap-2 text-sm">
            <span class="text-gray-400 w-28 shrink-0">Outlet</span>
            @if($canChangeOutlet)
                <select x-model="outletId" x-on:change="onOutletChange()" class="sf-input text-sm py-1 px-2 h-auto flex-1" required>
                    <option value="">Pilih outlet</option>
                    @foreach($outlets as $outletOption)
                        <option value="{{ $outletOption->id }}">{{ $outletOption->name }}</option>
                    @endforeach
                </select>
            @else
                <span class="font-semibold text-gray-800">{{ $outlet?->name ?? '—' }}</span>
            @endif
        </div>
        <div class="flex items-center gap-2 text-sm">
            <span class="text-gray-400 w-28 shrink-0">Departemen</span>
            <span class="font-semibold text-gray-800">{{ $department?->name ?? '—' }}</span>
        </div>
        <div class="flex items-center gap-2 text-sm">
            <span class="text-gray-400 w-28 shrink-0">Tanggal Order</span>
            <div class="flex-1">
                <input type="date"
                       x-model="date"
                       min="{{ $today }}"
                       class="sf-input text-sm py-1 px-2 h-auto"
                       x-on:change="onDateChange()" />
            </div>
        </div>
        <div x-show="isPlanned" x-cloak
             class="mt-1 rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-700">
            PO ini adalah <strong>plan order</strong> — akan otomatis diajukan ke PIC pada tanggal yang dipilih.
        </div>
    </div>

    {{-- Catatan --}}
    <div class="mb-4">
        <textarea x-model="notes"
                  rows="2"
                  placeholder="Catatan tambahan (opsional)..."
                  class="sf-input text-sm resize-none w-full"></textarea>
    </div>

    {{-- Tabs tujuan PO --}}
    <div class="space-y-4">

        {{-- Tab headers --}}
        <div class="flex gap-1 bg-gray-100 rounded-xl p-1">
            <template x-for="tab in tabs" :key="tab.type">
                <button type="button"
                        x-on:click="activeTab = tab.type"
                        :class="activeTab === tab.type
                            ? 'bg-white shadow-sm text-gray-900 font-semibold'
                            : 'text-gray-500'"
                        class="flex-1 rounded-lg py-2 text-sm transition-all flex items-center justify-center gap-1.5 min-w-0">
                    <span class="truncate" x-text="tab.label"></span>
                    <span x-show="tab.items.length > 0"
                          x-text="tab.items.length"
                          class="shrink-0 bg-primary-600 text-white text-[10px] font-bold rounded-full w-4 h-4 flex items-center justify-center"></span>
                </button>
            </template>
        </div>

        {{-- Tab content — satu div per tab, show/hide tanpa x-for ganda --}}
        <template x-for="tab in tabs" :key="tab.type">
            <div x-show="activeTab === tab.type" x-cloak>

                {{-- ========== CK & OCIA: Marketplace katalog ========== --}}
                <div x-show="usesCatalogMode(tab.type)">

                    {{-- Loading state --}}
                    <div x-show="tab.catalogLoading" class="text-center py-10 text-gray-400 text-sm">
                        <svg class="w-6 h-6 mx-auto mb-2 animate-spin text-primary-400" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                        </svg>
                        <span x-text="'Memuat katalog ' + tab.label + '…'"></span>
                    </div>

                    {{-- Kosong / belum disinkron (Utensil ditangani di bawah
                         supaya filter departemen & pencarian tetap tampil) --}}
                    <div x-show="!tab.catalogLoading && tab.catalogEmpty && tab.type !== 'UTENSIL_PROJECT'" class="text-center py-10">
                        <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                        <p class="text-sm text-gray-500 font-medium mb-1" x-text="'Katalog ' + tab.label + ' belum tersedia'"></p>
                        <p class="text-xs text-gray-400"
                           x-text="tab.type === 'CENTRAL_KITCHEN' ? 'Admin perlu mengimport katalog terlebih dahulu.' : 'Admin perlu menyinkronkan katalog produk di menu Integrasi terlebih dahulu.'"></p>
                    </div>

                    {{-- Katalog sudah ada; khusus Utensil blok ini tetap tampil
                         saat kosong agar filter departemen & pencarian tidak
                         hilang tanpa penjelasan --}}
                    <div x-show="!tab.catalogLoading && (!tab.catalogEmpty || tab.type === 'UTENSIL_PROJECT')" class="space-y-3">

                        {{-- Departemen utensil otomatis dari PIC/staff: terkunci,
                             tidak perlu memilih. Pengguna tanpa departemen
                             tetap memakai filter/pilihan label. --}}
                        @if($utensilDepartmentLabel)
                            <div x-show="tab.type === 'UTENSIL_PROJECT'" class="flex items-center gap-2 bg-primary-50 border border-primary-100 rounded-xl px-3 py-2">
                                <span class="text-xs text-gray-500">Departemen Anda</span>
                                <span class="text-xs font-semibold text-primary-700">{{ $utensilDepartmentLabel }}</span>
                                <span class="text-[11px] text-gray-400">katalog khusus departemen ini</span>
                            </div>
                        @else
                        <div x-show="tab.type === 'UTENSIL_PROJECT'" class="flex gap-1 bg-gray-100 rounded-xl p-1">
                            <template x-for="dept in ['Semua', 'Bar', 'Kitchen', 'Service']" :key="dept">
                                <button type="button"
                                        x-on:click="tab.departmentFilter = dept"
                                        :class="tab.departmentFilter === dept ? 'bg-white shadow-sm text-gray-900 font-semibold' : 'text-gray-500'"
                                        class="flex-1 rounded-lg py-1.5 text-xs transition-all"
                                        x-text="dept"></button>
                            </template>
                        </div>
                        @endif

                        {{-- Filter bar --}}
                        <div class="relative">
                            <div class="absolute inset-y-0 left-3 flex items-center pointer-events-none">
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0"/>
                                </svg>
                            </div>
                            <input type="text"
                                   x-model="tab.catalogFilter"
                                   placeholder="Filter nama produk…"
                                   class="sf-input pl-9 text-sm w-full"
                                   autocomplete="off" />
                        </div>

                        {{-- Katalog utensil kosong: master dikelola di FBI per
                             brand/outlet, bukan sinkronisasi dari NEXA --}}
                        <div x-show="tab.type === 'UTENSIL_PROJECT' && tab.catalogEmpty" class="text-center py-8">
                            <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                            @if($utensilDepartmentLabel)
                                <p class="text-sm text-gray-500 font-medium mb-1">Belum ada barang master utensil aktif untuk brand/outlet dan departemen {{ $utensilDepartmentLabel }} ini.</p>
                            @else
                                <p class="text-sm text-gray-500 font-medium mb-1">Belum ada barang master utensil aktif untuk brand/outlet ini. Akun Anda belum punya departemen, jadi katalog tidak tersaring otomatis ke departemen Anda.</p>
                            @endif
                            <p class="text-xs text-gray-400">Isi lewat menu Master Data → Master Barang Utensil, atau ajukan barang baru lewat form di bawah agar tetap bisa order dulu.</p>
                        </div>

                        {{-- Badge ringkasan item dipilih --}}
                        <div x-show="tab.items.length > 0"
                             class="flex items-center gap-2 px-3 py-2 bg-primary-50 rounded-xl border border-primary-100">
                            <svg class="w-4 h-4 text-primary-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            <span class="text-sm text-primary-700 font-semibold"
                                  x-text="tab.items.length + ' produk dipilih'"></span>
                        </div>

                        {{-- Grup per kategori --}}
                        <template x-for="[kategori, produk] in filteredCatalog(tab)" :key="kategori">
                            <div class="rounded-xl border border-gray-100 overflow-hidden">
                                {{-- Header kategori --}}
                                <div class="bg-gray-50 px-4 py-2.5 flex items-center justify-between">
                                    <p class="text-xs font-bold text-gray-700 uppercase tracking-wide" x-text="kategori"></p>
                                    <span class="text-[10px] font-semibold bg-gray-200 text-gray-600 px-2 py-0.5 rounded-full"
                                          x-text="produk.length + ' item'"></span>
                                </div>

                                {{-- Items dalam kategori --}}
                                <div class="divide-y divide-gray-50">
                                    <template x-for="item in produk" :key="item.id">
                                        <div class="px-3 py-2.5">
                                            {{-- Baris atas: nama + tombol + --}}
                                            <div class="flex items-center gap-2">
                                                <div class="h-11 w-11 rounded-xl bg-gray-100 overflow-hidden shrink-0 flex items-center justify-center text-xs font-semibold text-gray-400">
                                                    <template x-if="item.photo_url && !item.photo_error">
                                                        <img :src="item.photo_url" :alt="item.name" loading="lazy" class="h-full w-full object-cover" x-on:error="item.photo_error = true">
                                                    </template>
                                                    <template x-if="!item.photo_url || item.photo_error">
                                                        <span aria-hidden="true">IMG</span>
                                                    </template>
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <p class="text-sm font-medium text-gray-800 leading-tight" x-text="item.name"></p>
                                                    <p class="text-[11px] text-gray-400 mt-0.5"
                                                       x-text="(item.sku ? item.sku + ' · ' : '') + (item.conversion_hint || item.unit_code)"></p>
                                                    <p x-show="item.specification" class="text-[11px] text-gray-500 mt-0.5" x-text="item.specification"></p>
                                                    <div x-show="tab.type === 'UTENSIL_PROJECT'" class="flex flex-wrap gap-1 mt-1">
                                                        <span x-show="item.department_label" class="text-[10px] font-semibold bg-primary-50 text-primary-700 px-1.5 py-0.5 rounded-full" x-text="item.department_label"></span>
                                                        <span x-show="item.outlet_price !== null && item.outlet_price !== undefined" class="text-[10px] font-semibold bg-green-50 text-green-700 px-1.5 py-0.5 rounded-full" x-text="'Rp ' + Number(item.outlet_price).toLocaleString('id-ID') + ' · harga outlet ini'"></span>
                                                        <span x-show="item.special_category" class="text-[10px] font-semibold bg-amber-50 text-amber-700 px-1.5 py-0.5 rounded-full" x-text="specialCategoryLabel(item.special_category)"></span>
                                                    </div>
                                                </div>
                                                {{-- Toggle add/remove --}}
                                                <button type="button"
                                                        x-on:click="toggleCatalogItem(tab, item)"
                                                        :class="isSelected(tab, item.id)
                                                            ? 'bg-primary-600 text-white border-primary-600'
                                                            : 'bg-white text-primary-600 border-primary-200 hover:border-primary-400'"
                                                        class="shrink-0 w-7 h-7 rounded-lg border-2 flex items-center justify-center transition-all">
                                                    <svg x-show="!isSelected(tab, item.id)" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
                                                    </svg>
                                                    <svg x-show="isSelected(tab, item.id)" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                                    </svg>
                                                </button>
                                            </div>
                                            {{-- Qty input — muncul hanya jika dipilih --}}
                                            <div x-show="isSelected(tab, item.id)"
                                                 x-transition:enter="transition ease-out duration-150"
                                                 x-transition:enter-start="opacity-0 -translate-y-1"
                                                 x-transition:enter-end="opacity-100 translate-y-0"
                                                 class="flex items-center gap-2 mt-2 pl-1">
                                                <input type="number"
                                                       :value="getItemQty(tab, item.id)"
                                                       x-on:input="setItemQty(tab, item.id, $event.target.value)"
                                                       min="0.001"
                                                       step="0.001"
                                                       placeholder="Jumlah"
                                                       class="sf-input text-sm py-1 px-2 h-auto w-28" />
                                                <span class="text-sm text-gray-600 font-semibold" x-text="item.unit_code"></span>
                                            </div>
                                            {{-- Isian wajib Utensil/Project --}}
                                            <div x-show="tab.type === 'UTENSIL_PROJECT' && isSelected(tab, item.id)" class="mt-2 pl-1 space-y-2">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <label class="text-xs text-gray-500">Sisa stok</label>
                                                    <input type="number" min="0" step="0.01" placeholder="0"
                                                           :value="getRow(tab, item.id)?.remaining_stock ?? ''"
                                                           x-on:input="setRowField(tab, item.id, 'remaining_stock', $event.target.value)"
                                                           class="sf-input text-sm py-1 px-2 h-auto w-24" />
                                                    <select :value="getRow(tab, item.id)?.reason_code ?? ''"
                                                            x-on:change="setRowField(tab, item.id, 'reason_code', $event.target.value)"
                                                            class="sf-input text-sm py-1 px-2 h-auto flex-1 min-w-36">
                                                        <option value="">Pilih alasan kebutuhan</option>
                                                        <option value="rusak">Rusak</option>
                                                        <option value="kurang">Kurang</option>
                                                        <option value="operasional">Operasional</option>
                                                        <option value="barang_baru">Barang baru</option>
                                                        <option value="lainnya">Lainnya</option>
                                                    </select>
                                                </div>
                                                <input type="text" placeholder="Keterangan (wajib bila alasan lainnya)"
                                                       :value="getRow(tab, item.id)?.notes ?? ''"
                                                       x-on:input="setRowField(tab, item.id, 'notes', $event.target.value)"
                                                       class="sf-input text-sm py-1 px-2 h-auto w-full" />
                                                <p class="text-[11px] text-gray-500" x-text="lastPurchaseText(getRow(tab, item.id))"></p>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- ========== Utensil/Project: pengajuan barang baru ========== --}}
                <div x-show="tab.type === 'UTENSIL_PROJECT'" class="mt-3 space-y-3">
                    <div class="rounded-xl border border-gray-100 bg-white px-4 py-3 space-y-2">
                        <p class="text-sm font-semibold text-gray-800">Barang belum ada di katalog?</p>
                        <p class="text-xs text-gray-500">Tetap bisa order dulu. Barang otomatis masuk master belum lengkap untuk outlet ini dan atasan/Purchasing diberi notifikasi untuk melengkapi detailnya.</p>
                        @unless($utensilDepartmentLabel)
                            <p class="text-xs text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-2.5 py-2">Departemen dipilih manual karena akun Anda belum punya departemen. PIC/staff yang akunnya berdepartemen otomatis terkunci ke departemennya dan tidak perlu memilih.</p>
                        @endunless
                        <input type="text" x-model="tab.newItem.name" placeholder="Nama barang *" class="sf-input text-sm w-full" />
                        <input type="text" x-model="tab.newItem.specification" placeholder="Spesifikasi singkat" class="sf-input text-sm w-full" />
                        {{-- items-start: kolom satuan berisi dua field bertumpuk,
                             tanpa ini dropdown Departemen ikut meregang setinggi
                             baris grid --}}
                        <div class="grid grid-cols-2 gap-2 items-start">
                            @if($utensilDepartmentLabel)
                                <div class="sf-input text-sm flex items-center gap-2 bg-gray-50 self-start">
                                    <span class="text-gray-400">Departemen</span>
                                    <span class="font-semibold text-gray-800">{{ $utensilDepartmentLabel }}</span>
                                </div>
                            @else
                                <select x-model="tab.newItem.department_label" class="sf-input text-sm w-full self-start">
                                    <option value="">Departemen *</option>
                                    <option value="Bar">Bar</option>
                                    <option value="Kitchen">Kitchen</option>
                                    <option value="Service">Service</option>
                                </select>
                            @endif
                            <div>
                                <select x-model="tab.newItem.unit_id" class="sf-input text-sm w-full">
                                    <option value="">Satuan *</option>
                                    @foreach($units as $unit)
                                        <option value="{{ $unit->id }}">{{ $unit->name }} ({{ $unit->code }})</option>
                                    @endforeach
                                </select>
                                <input type="text" x-model="tab.newItem.unit_name" maxlength="50"
                                       placeholder="atau tulis satuan baru"
                                       class="sf-input text-sm w-full mt-1" />
                            </div>
                            <input type="number" x-model="tab.newItem.qty" min="0.001" step="0.001" placeholder="Qty order *" class="sf-input text-sm" />
                            <input type="number" x-model="tab.newItem.remaining_stock" min="0" step="0.01" placeholder="Sisa stok (boleh kosong)" class="sf-input text-sm" />
                            <select x-model="tab.newItem.special_category" class="sf-input text-sm col-span-2">
                                <option value="">Kategori khusus (opsional)</option>
                                <option value="lnb">L&amp;B</option>
                                <option value="elektronik">Elektronik</option>
                                <option value="seragam">Seragam</option>
                            </select>
                        </div>
                        <input type="text" x-model="tab.newItem.notes" placeholder="Keterangan kebutuhan" class="sf-input text-sm w-full" />
                        <button type="button" x-on:click="addNewItem(tab)" class="sf-btn-secondary w-full text-sm">+ Tambah Pengajuan Barang Baru</button>
                    </div>

                    <div x-show="tab.items.filter(i => !i.item_id).length > 0" class="space-y-2">
                        <template x-for="(row, rowIdx) in tab.items" :key="row.client_key || row.item_id">
                            <div x-show="!row.item_id" class="rounded-xl border border-amber-100 bg-amber-50 px-3 py-2.5 flex items-center gap-3">
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-semibold text-gray-800 truncate" x-text="row.name"></p>
                                    <p class="text-[11px] text-gray-500" x-text="'Barang baru · ' + row.department_label + (row.specification ? ' · ' + row.specification : '')"></p>
                                    <p class="text-[11px] text-gray-500" x-text="'Qty ' + row.qty + ' ' + row.unit_code + (row.remaining_stock !== '' && row.remaining_stock !== null ? ' · Sisa ' + row.remaining_stock : '')"></p>
                                </div>
                                <button type="button" x-on:click="removeItem(tab, rowIdx)" class="shrink-0 text-red-400 hover:text-red-600 transition-colors p-1" aria-label="Hapus pengajuan">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- ========== Tab LAIN: Search autocomplete (existing) ========== --}}
                <div x-show="!usesCatalogMode(tab.type)">
                    {{-- Supplier opsional, khusus tab Drygood/Purchasing --}}
                    <div x-show="tab.type === 'DRYGOOD'" class="mb-3">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Supplier</label>
                        <select x-model="supplierId" class="sf-input text-sm w-full">
                            <option value="">— Tanpa supplier (Purchasing Internal MKO) —</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Live search (Google-style) --}}
                    <div class="relative mb-3">
                        <div class="absolute inset-y-0 left-3 flex items-center pointer-events-none">
                            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0"/>
                            </svg>
                        </div>

                        <input type="text"
                               :value="tab.search"
                               @input.debounce.350ms="tab.search = $event.target.value; doSearch(tab)"
                               x-on:focus="if (tab.search.length >= 1) doSearch(tab)"
                               x-on:keydown.escape="closeResults(tab)"
                               placeholder="Ketik nama item..."
                               class="sf-input pl-9 text-sm w-full"
                               autocomplete="off"
                               spellcheck="false" />

                        {{-- Spinner --}}
                        <div x-show="tab.loading"
                             class="absolute inset-y-0 right-3 flex items-center pointer-events-none">
                            <svg class="w-4 h-4 text-gray-400 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                            </svg>
                        </div>

                        {{-- Dropdown hasil pencarian --}}
                        <div x-show="tab.results.length > 0"
                             x-cloak
                             class="absolute z-30 left-0 right-0 top-full mt-1 bg-white rounded-xl shadow-xl border border-gray-100 overflow-hidden max-h-64 overflow-y-auto">
                            <template x-for="result in tab.results" :key="result.id">
                                <button type="button"
                                        x-on:mousedown.prevent="selectItem(tab, result)"
                                        class="w-full text-left px-4 py-2.5 hover:bg-primary-50 flex items-center gap-3 border-b border-gray-50 last:border-0 transition-colors">
                                    <div class="h-10 w-10 rounded-xl bg-gray-100 overflow-hidden shrink-0 flex items-center justify-center text-xs font-semibold text-gray-400">
                                        <template x-if="result.photo_url && !result.photo_error">
                                            <img :src="result.photo_url" :alt="result.name" loading="lazy" class="h-full w-full object-cover" x-on:error="result.photo_error = true">
                                        </template>
                                        <template x-if="!result.photo_url || result.photo_error">
                                            <span aria-hidden="true">IMG</span>
                                        </template>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-800 truncate" x-text="result.name"></p>
                                        <p class="text-xs text-gray-400 mt-0.5" x-text="result.sku"></p>
                                    </div>
                                    <span class="shrink-0 text-xs font-semibold text-primary-700 bg-primary-50 rounded px-2 py-0.5"
                                          x-text="result.unit_code"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    {{-- Daftar item yang sudah dipilih --}}
                    <div x-show="tab.items.length > 0" class="space-y-2 mb-3">
                        <template x-for="(row, rowIdx) in tab.items" :key="row.item_id">
                            <div class="rounded-xl border border-gray-100 bg-white px-3 py-2.5 flex items-center gap-3 shadow-sm">
                                <div class="h-10 w-10 rounded-xl bg-gray-100 overflow-hidden shrink-0 flex items-center justify-center text-xs font-semibold text-gray-400">
                                    <template x-if="row.photo_url && !row.photo_error">
                                        <img :src="row.photo_url" :alt="row.name" loading="lazy" class="h-full w-full object-cover" x-on:error="row.photo_error = true">
                                    </template>
                                    <template x-if="!row.photo_url || row.photo_error">
                                        <span aria-hidden="true">IMG</span>
                                    </template>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-semibold text-gray-800 truncate" x-text="row.name"></p>
                                    <div class="flex items-center gap-2 mt-1.5">
                                        <input type="number"
                                               :value="row.qty"
                                               x-on:input="row.qty = $event.target.value"
                                               min="0.001"
                                               step="0.001"
                                               placeholder="Jumlah"
                                               class="sf-input text-sm py-1 px-2 h-auto w-28" />
                                        <span class="text-sm text-gray-600 font-semibold" x-text="row.unit_code"></span>
                                    </div>
                                </div>
                                <button type="button"
                                        x-on:click="removeItem(tab, rowIdx)"
                                        class="shrink-0 text-red-400 hover:text-red-600 transition-colors p-1">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                              d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                </button>
                            </div>
                        </template>
                    </div>

                    <div x-show="tab.items.length === 0" class="text-center py-10 text-gray-400 text-sm">
                        <svg class="w-10 h-10 mx-auto mb-2 opacity-30" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                  d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0"/>
                        </svg>
                        Ketik nama item untuk mencari
                    </div>
                </div>

            </div>
        </template>

        <div x-show="submitError && !showConfirm" x-cloak class="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700" x-text="submitError"></div>

        {{-- Ringkasan per tab --}}
        <div class="rounded-xl bg-gray-50 border border-gray-100 px-4 py-3">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Ringkasan</p>
            <template x-for="tab in tabs" :key="tab.type">
                <div class="flex items-center justify-between text-sm py-0.5">
                    <span class="text-gray-600" x-text="tab.label"></span>
                    <span :class="tab.items.length > 0 ? 'font-semibold text-primary-700' : 'text-gray-400'">
                        <span x-text="tab.items.length"></span> item
                    </span>
                </div>
            </template>
        </div>

    </div>

    {{-- Simpan button --}}
    <div id="po-submit-bar" class="fixed inset-x-0 z-50 bg-white border-t border-gray-100 px-4 py-3">
        <button type="button"
                x-on:click="openConfirm()"
                :disabled="!hasItems"
                :class="hasItems ? '' : 'opacity-40 cursor-not-allowed'"
                class="sf-btn-primary w-full min-h-12 text-base font-semibold">
            Simpan PO
        </button>
    </div>
    <style>
        /* Mobile: letakkan DI ATAS bottom nav (h-16 = 4rem) + safe area iPhone */
        #po-submit-bar {
            bottom: calc(4rem + env(safe-area-inset-bottom));
        }
        /* Desktop (lg 1024px+): sticky dalam alur konten, tidak overlap sidebar */
        @media (min-width: 1024px) {
            #po-submit-bar {
                position: sticky;
                bottom: 0;
                left: auto;
                right: auto;
                margin-left: -1.5rem;
                margin-right: -1.5rem;
                padding-left: 1.5rem;
                padding-right: 1.5rem;
            }
        }
    </style>

    {{-- Konfirmasi Modal --}}
    <div x-show="showConfirm"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4 bg-black/50 backdrop-blur-sm"
         x-on:keydown.escape.window="showConfirm = false"
         x-cloak>

        <div class="bg-white rounded-t-3xl sm:rounded-2xl shadow-2xl w-full sm:max-w-md max-h-[90vh] max-h-[90dvh] flex flex-col overflow-hidden"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8"
             x-transition:enter-end="opacity-100 translate-y-0"
             @click.stop>

            {{-- Header --}}
            <div class="bg-primary-700 px-6 py-5 flex items-center gap-4 shrink-0">
                <div class="w-11 h-11 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                    </svg>
                </div>
                <div>
                    <h3 class="font-heading font-bold text-white text-base leading-tight">Konfirmasi Purchase Order</h3>
                    <p class="text-primary-200 text-xs mt-0.5">Periksa kembali sebelum dikirim</p>
                </div>
            </div>

            {{-- Body — satu-satunya bagian yang scroll, tombol di footer selalu terlihat --}}
            <div class="px-6 py-5 space-y-4 overflow-y-auto flex-1 min-h-0">

                {{-- Info Ringkas --}}
                <div class="rounded-2xl border border-gray-100 bg-gray-50 divide-y divide-gray-100">
                    @if($outlet?->name)
                    <div class="flex items-center justify-between px-4 py-3">
                        <span class="text-xs text-gray-500 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            Outlet
                        </span>
                        <span class="text-sm font-semibold text-gray-800">{{ $outlet->name }}</span>
                    </div>
                    @endif
                    @if($department?->name)
                    <div class="flex items-center justify-between px-4 py-3">
                        <span class="text-xs text-gray-500 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                            Departemen
                        </span>
                        <span class="text-sm font-semibold text-gray-800">{{ $department->name }}</span>
                    </div>
                    @endif
                    <div class="flex items-center justify-between px-4 py-3">
                        <span class="text-xs text-gray-500 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            Tanggal Order
                        </span>
                        <span class="text-sm font-semibold text-gray-800" x-text="date"></span>
                    </div>
                    <div x-show="isPlanned" class="flex items-center justify-between px-4 py-3 bg-amber-50 rounded-b-2xl">
                        <span class="text-xs text-amber-600 font-medium flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            Mode
                        </span>
                        <span class="text-sm font-bold text-amber-600">Plan Order</span>
                    </div>
                </div>

                {{-- Daftar Item per PO --}}
                <div>
                    <p class="text-[11px] font-bold text-gray-400 uppercase tracking-widest mb-2">Item yang dipesan</p>
                    <div class="space-y-2">
                        <template x-for="tab in tabs.filter(t => t.items.filter(i => parseFloat(i.qty) > 0).length > 0)" :key="tab.type">
                            <div class="rounded-2xl border border-gray-100 overflow-hidden">
                                {{-- Group label --}}
                                <div class="bg-primary-50 px-4 py-2.5 flex items-center justify-between">
                                    <p class="text-xs font-bold text-primary-800" x-text="tab.label"></p>
                                    <span class="text-[10px] font-semibold bg-primary-100 text-primary-700 px-2 py-0.5 rounded-full"
                                          x-text="tab.items.filter(i => parseFloat(i.qty) > 0).length + ' item'"></span>
                                </div>
                                {{-- Items --}}
                                <div class="divide-y divide-gray-50">
                                    <template x-for="(row, idx) in tab.items.filter(i => parseFloat(i.qty) > 0)" :key="row.client_key || row.item_id">
                                        <div class="flex items-center justify-between px-4 py-2.5 gap-3">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <span class="w-5 h-5 rounded-full bg-gray-100 text-gray-400 text-[10px] font-bold flex items-center justify-center shrink-0"
                                                      x-text="idx + 1"></span>
                                                <div class="h-8 w-8 rounded-xl bg-gray-100 overflow-hidden shrink-0 flex items-center justify-center text-xs font-semibold text-gray-400">
                                                    <template x-if="row.photo_url && !row.photo_error">
                                                        <img :src="row.photo_url" :alt="row.name" loading="lazy" class="h-full w-full object-cover" x-on:error="row.photo_error = true">
                                                    </template>
                                                    <template x-if="!row.photo_url || row.photo_error">
                                                        <span aria-hidden="true">IMG</span>
                                                    </template>
                                                </div>
                                                <span class="min-w-0">
                                                    <span class="block text-sm text-gray-800 truncate" x-text="row.name"></span>
                                                    <span x-show="tab.type === 'UTENSIL_PROJECT'" class="block text-[11px] text-gray-500"
                                                          x-text="utensilRowSummary(row)"></span>
                                                </span>
                                            </div>
                                            <div class="shrink-0 flex items-baseline gap-1">
                                                <span class="text-sm font-bold text-primary-700" x-text="row.qty"></span>
                                                <span class="text-xs text-gray-400 font-medium" x-text="row.unit_code"></span>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Error --}}
                <div x-show="submitError" x-cloak
                     class="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700 flex items-start gap-2">
                    <svg class="w-4 h-4 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span x-text="submitError"></span>
                </div>

            </div>

            {{-- Action Buttons --}}
            <div class="px-6 pb-6 pt-2 flex gap-3 shrink-0 border-t border-gray-100">
                <button type="button"
                        x-on:click="showConfirm = false"
                        :disabled="submitting"
                        class="sf-btn-secondary flex-1 min-h-12">
                    Batal
                </button>
                <button type="button"
                        x-on:click="submitBatch()"
                        :disabled="submitting"
                        class="sf-btn-primary flex-1 min-h-12 flex items-center justify-center gap-2">
                    <svg x-show="submitting" class="w-4 h-4 animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                    </svg>
                    <svg x-show="!submitting" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                    </svg>
                    <span x-text="submitting ? 'Menyimpan...' : 'Kirim PO'"></span>
                </button>
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
function poForm() {
    const typeLabels = @json($typeLabels);
    const units      = @json($units);
    const utensilDepartmentLabel = @js($utensilDepartmentLabel);
    const today      = '{{ $today }}';
    const reasonLabels = {
        rusak: 'Rusak', kurang: 'Kurang', operasional: 'Operasional',
        barang_baru: 'Barang baru', lainnya: 'Lainnya',
    };
    const specialCategoryLabels = {
        lnb: 'L&B', elektronik: 'Elektronik', seragam: 'Seragam', barang_baru: 'Barang baru',
    };

    return {
        tabs:        [],
        activeTab:   '',
        date:        today,
        notes:       '',
        outletId:    @js($outlet?->id ? (string) $outlet->id : ''),
        supplierId:  '',
        isPlanned:   false,
        showConfirm: false,
        submitting:  false,
        submitError: '',

        init() {
            this.tabs = Object.entries(typeLabels).map(([type, label]) => ({
                type,
                label,
                items:          [],
                search:         '',
                results:        [],
                loading:        false,
                // Marketplace fields (CK & OCIA tabs)
                catalog:        {},   // { kategori: [item, ...] }
                catalogFilter:  '',
                catalogLoading: false,
                catalogEmpty:   false,
                departmentFilter: utensilDepartmentLabel || 'Semua',
                newItem: {
                    name: '', specification: '', department_label: utensilDepartmentLabel || '', unit_id: '', unit_name: '',
                    qty: '', remaining_stock: '', special_category: '', notes: '',
                },
            }));
            this.activeTab = this.tabs.length > 0 ? this.tabs[0].type : '';

            // Pre-load katalog untuk semua tab yang pakai mode marketplace
            this.tabs.filter(t => this.usesCatalogMode(t.type)).forEach(t => this.loadCatalog(t));
        },

        onDateChange() {
            this.isPlanned = this.date > today;
        },

        // ── Marketplace helpers ─────────────────────────────────────────────

        usesCatalogMode(type) {
            return ['CENTRAL_KITCHEN', 'OCIA_ROASTERY', 'UTENSIL_PROJECT'].includes(type);
        },

        async loadCatalog(tab) {
            if (!this.usesCatalogMode(tab.type)) return;
            tab.catalogLoading = true;
            try {
                const params = new URLSearchParams({ po_type: tab.type });
                if (tab.type === 'UTENSIL_PROJECT' && this.outletId) params.set('outlet_id', this.outletId);
                const res = await fetch('/api/items/po-catalog?' + params.toString(), {
                    credentials: 'same-origin',
                    headers:     { Accept: 'application/json' },
                });
                if (res.ok) {
                    tab.catalog = await res.json();
                    tab.catalogEmpty = Object.keys(tab.catalog).length === 0;
                } else {
                    tab.catalogEmpty = true;
                }
            } catch {
                tab.catalogEmpty = true;
            }
            tab.catalogLoading = false;
        },

        filteredCatalog(tab) {
            const filter = tab.catalogFilter.toLowerCase().trim();
            return Object.entries(tab.catalog).map(([kat, items]) => {
                let filtered = items;
                if (tab.type === 'UTENSIL_PROJECT' && tab.departmentFilter !== 'Semua') {
                    filtered = filtered.filter(i => i.department_label === tab.departmentFilter);
                }
                if (filter) {
                    filtered = filtered.filter(i =>
                        i.name.toLowerCase().includes(filter)
                        || (i.sku || '').toLowerCase().includes(filter)
                        || (i.specification || '').toLowerCase().includes(filter)
                        || (i.department_label || '').toLowerCase().includes(filter));
                }
                return [kat, filtered];
            }).filter(([, items]) => items.length > 0);
        },

        specialCategoryLabel(code) {
            return specialCategoryLabels[code] || code || '';
        },

        getRow(tab, itemId) {
            return tab.items.find(i => i.item_id === itemId) || null;
        },

        setRowField(tab, itemId, field, val) {
            const row = this.getRow(tab, itemId);
            if (row) row[field] = val;
        },

        lastPurchaseText(row) {
            if (!row) return '';
            if (row.last_purchase_loading) return 'Memuat pembelian terakhir…';
            const last = row.last_purchase;
            if (!last) return 'Belum ada riwayat pembelian untuk outlet ini.';
            const parts = [last.source_label];
            if (last.purchased_at) parts.push(last.purchased_at);
            if (last.qty !== null && last.qty !== undefined) parts.push('qty ' + last.qty + (last.unit_code ? ' ' + last.unit_code : ''));
            if (last.price !== null && last.price !== undefined) parts.push('Rp ' + Number(last.price).toLocaleString('id-ID'));
            if (last.supplier_name) parts.push(last.supplier_name);
            if (last.po_number) parts.push(last.po_number);
            return parts.join(' · ');
        },

        async fetchLastPurchase(tab, row) {
            if (tab.type !== 'UTENSIL_PROJECT' || !row.item_id) return;
            row.last_purchase_loading = true;
            try {
                const params = new URLSearchParams({ item_id: row.item_id });
                if (this.outletId) params.set('outlet_id', this.outletId);
                const res = await fetch('/api/items/last-purchase?' + params.toString(), {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });
                const data = res.ok ? await res.json() : null;
                row.last_purchase = data?.data ?? null;
            } catch {
                row.last_purchase = null;
            }
            row.last_purchase_loading = false;
        },

        onOutletChange() {
            // Katalog utensil milik outlet pemesan: ganti outlet, muat ulang.
            this.tabs
                .filter(t => t.type === 'UTENSIL_PROJECT')
                .forEach(t => this.loadCatalog(t));
            this.refreshLastPurchases();
        },

        refreshLastPurchases() {
            this.tabs
                .filter(t => t.type === 'UTENSIL_PROJECT')
                .forEach(t => t.items.filter(i => i.item_id).forEach(row => this.fetchLastPurchase(t, row)));
        },

        addNewItem(tab) {
            const form = tab.newItem;
            const departmentLabel = utensilDepartmentLabel || form.department_label;
            const writtenUnit = String(form.unit_name || '').trim();
            if (!form.name.trim() || !departmentLabel || (!form.unit_id && !writtenUnit) || !(parseFloat(form.qty) > 0)) {
                this.submitError = 'Pengajuan barang baru wajib mengisi nama, satuan (pilih atau tulis), dan qty order.';
                return;
            }
            const unit = units.find(u => String(u.id) === String(form.unit_id));
            tab.items.push({
                client_key: 'baru-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8),
                item_id: null,
                name: form.name.trim(),
                specification: form.specification.trim() || null,
                department_label: departmentLabel,
                special_category: form.special_category || 'barang_baru',
                photo_url: null,
                unit_id: form.unit_id ? parseInt(form.unit_id) : null,
                unit_name: form.unit_id ? null : writtenUnit,
                unit_code: unit?.code ?? writtenUnit,
                qty: form.qty,
                remaining_stock: form.remaining_stock,
                reason_code: 'barang_baru',
                notes: form.notes.trim() || null,
                last_purchase: null,
            });
            tab.newItem = {
                name: '', specification: '', department_label: utensilDepartmentLabel || '', unit_id: '', unit_name: '',
                qty: '', remaining_stock: '', special_category: '', notes: '',
            };
            this.submitError = '';
        },

        utensilRowSummary(row) {
            const parts = [];
            if (row.department_label) parts.push(row.department_label);
            if (!row.item_id) parts.push('Pengajuan barang baru');
            if (row.remaining_stock !== '' && row.remaining_stock !== null && row.remaining_stock !== undefined) {
                parts.push('Sisa ' + row.remaining_stock);
            }
            if (row.reason_code) parts.push(reasonLabels[row.reason_code] || row.reason_code);
            if (row.notes) parts.push(row.notes);
            return parts.join(' · ');
        },

        toggleCatalogItem(tab, item) {
            const idx = tab.items.findIndex(i => i.item_id === item.id);
            if (idx >= 0) {
                tab.items.splice(idx, 1);
            } else {
                const row = {
                    client_key: 'item-' + item.id,
                    item_id:   item.id,
                    name:      item.name,
                    specification: item.specification ?? null,
                    department_label: item.department_label ?? null,
                    special_category: item.special_category ?? null,
                    photo_url: item.photo_url ?? null,
                    unit_id:   item.unit_id,
                    unit_code: item.unit_code,
                    qty:       '',
                    remaining_stock: '',
                    reason_code: '',
                    notes: '',
                    last_purchase: null,
                    last_purchase_loading: false,
                };
                tab.items.push(row);
                this.fetchLastPurchase(tab, row);
            }
        },

        isSelected(tab, itemId) {
            return tab.items.some(i => i.item_id === itemId);
        },

        getItemQty(tab, itemId) {
            return tab.items.find(i => i.item_id === itemId)?.qty ?? '';
        },

        setItemQty(tab, itemId, val) {
            const row = tab.items.find(i => i.item_id === itemId);
            if (row) row.qty = val;
        },

        // ── Search (non-CK tabs) ────────────────────────────────────────────

        async doSearch(tab) {
            const q = tab.search.trim();
            if (q.length < 1) {
                tab.results = [];
                return;
            }
            tab.loading = true;
            try {
                const url = `/api/items/search-for-po?q=${encodeURIComponent(q)}&po_type=${encodeURIComponent(tab.type)}`;
                const res = await fetch(url, {
                    credentials: 'same-origin',
                    headers:     { Accept: 'application/json' },
                });
                tab.results = res.ok ? await res.json() : [];
            } catch {
                tab.results = [];
            }
            tab.loading = false;
        },

        closeResults(tab) {
            tab.results = [];
        },

        selectItem(tab, result) {
            tab.results = [];
            tab.search  = '';
            if (tab.items.find(i => i.item_id === result.id)) return;
            tab.items.push({
                client_key: 'item-' + result.id,
                item_id:   result.id,
                name:      result.name,
                specification: result.specification ?? null,
                department_label: result.department_label ?? null,
                special_category: result.special_category ?? null,
                photo_url: result.photo_url ?? null,
                unit_id:   result.unit_id,
                unit_code: result.unit_code,
                qty:       '',
                remaining_stock: '',
                reason_code: '',
                notes: '',
                last_purchase: null,
            });
        },

        removeItem(tab, index) {
            tab.items.splice(index, 1);
        },

        get hasItems() {
            return this.tabs.some(t => t.items.some(i => parseFloat(i.qty) > 0));
        },

        openConfirm() {
            if (!this.hasItems) return;
            @if($canChangeOutlet)
            if (!this.outletId) {
                this.submitError = 'Pilih outlet tujuan PO ini dulu.';
                return;
            }
            @endif
            const utensilTab = this.tabs.find(t => t.type === 'UTENSIL_PROJECT');
            if (utensilTab) {
                for (const row of utensilTab.items.filter(i => parseFloat(i.qty) > 0)) {
                    if (row.item_id && (row.remaining_stock === '' || row.remaining_stock === null || parseFloat(row.remaining_stock) < 0)) {
                        this.submitError = 'Sisa stok sekarang wajib diisi untuk ' + row.name + '.';
                        return;
                    }
                    if (!row.reason_code) {
                        this.submitError = 'Alasan kebutuhan wajib dipilih untuk ' + row.name + '.';
                        return;
                    }
                    if (row.reason_code === 'lainnya' && !String(row.notes || '').trim()) {
                        this.submitError = 'Keterangan wajib diisi untuk ' + row.name + ' karena alasannya lainnya.';
                        return;
                    }
                }
            }
            this.submitError = '';
            this.showConfirm = true;
        },

        async submitBatch() {
            this.submitting  = true;
            this.submitError = '';

            const tabsPayload = {};
            this.tabs.forEach(tab => {
                const valid = tab.items.filter(i => parseFloat(i.qty) > 0);
                if (valid.length > 0) {
                    tabsPayload[tab.type] = valid.map(i => ({
                        item_id:     i.item_id,
                        unit_id:     i.unit_id,
                        unit_name:   i.unit_name || null,
                        qty_ordered: parseFloat(i.qty),
                        remaining_stock: i.remaining_stock === '' || i.remaining_stock === null || i.remaining_stock === undefined
                            ? null : parseFloat(i.remaining_stock),
                        reason_code: i.reason_code || null,
                        notes:       i.notes || null,
                        item_name:   i.item_id ? null : i.name,
                        specification: i.specification || null,
                        department_label: i.department_label || null,
                        special_category: i.special_category || null,
                    }));
                }
            });

            try {
                const res = await fetch('{{ route("procurement.purchase-orders.store-batch") }}', {
                    method:  'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        Accept:         'application/json',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        needed_at:   this.date,
                        notes:       this.notes,
                        tabs:        tabsPayload,
                        outlet_id:   this.outletId || undefined,
                        supplier_id: this.supplierId || undefined,
                    }),
                });

                const data = await res.json();

                if (!res.ok) {
                    const errors = data.errors
                        ? Object.values(data.errors).flat().join(' ')
                        : null;
                    this.submitError = errors || data.message || data.error || 'Terjadi kesalahan. Coba lagi.';
                    this.submitting  = false;
                    return;
                }

                window.location.href = data.redirect;
            } catch {
                this.submitError = 'Tidak dapat terhubung ke server. Periksa koneksi Anda.';
                this.submitting  = false;
            }
        },
    };
}
</script>
@endpush
