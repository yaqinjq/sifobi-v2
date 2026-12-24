@php
    $isEdit = $item->exists;
    $selectedOutletIds = collect(old('outlet_ids', $isEdit ? $item->outlets->pluck('id')->all() : []))
        ->map(fn ($id) => (int) $id)->all();
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data"
      class="px-4 py-5 lg:px-6 lg:py-6 max-w-4xl mx-auto w-full space-y-5">
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif

    @if($errors->any())
        <div class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <p class="font-semibold mb-1">Barang belum tersimpan — perbaiki dulu:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-gray-100 p-5 space-y-4">
        <h2 class="text-sm font-bold text-gray-800">Identitas Barang Utensil</h2>
        <p class="text-xs text-gray-500">Detail sama seperti master bahan baku, tanpa konversi satuan. Barang yang berbeda antar brand/outlet dibuat sebagai barang tersendiri.</p>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="space-y-3">
                @if($item->photo_url)
                    <img src="{{ $item->photo_url }}" alt="{{ $item->name }}" class="w-full aspect-square rounded-2xl object-cover border border-gray-100">
                @else
                    <div class="w-full aspect-square rounded-2xl border-2 border-dashed border-gray-200 bg-gray-50 flex items-center justify-center text-center">
                        <div class="px-4">
                            <div class="text-sm font-bold text-gray-500 mb-2">FOTO</div>
                            <p class="text-xs text-gray-500">Belum ada foto</p>
                        </div>
                    </div>
                @endif
                <label class="sf-label" for="photo">Foto barang (JPG/PNG, maks 3MB)</label>
                <input id="photo" type="file" name="photo" accept="image/jpeg,image/png" class="sf-input text-sm w-full">
            </div>

            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="sf-label" for="canonical_sku">Kode barang *</label>
                    <input id="canonical_sku" type="text" name="canonical_sku" required maxlength="50"
                           value="{{ old('canonical_sku', $item->canonical_sku) }}" class="sf-input text-sm w-full"
                           placeholder="mis. UTN-GELAS-500">
                </div>
                <div>
                    <label class="sf-label" for="name">Nama barang *</label>
                    <input id="name" type="text" name="name" required maxlength="255"
                           value="{{ old('name', $item->name) }}" class="sf-input text-sm w-full">
                </div>
                <div class="md:col-span-2">
                    <label class="sf-label" for="description">Spesifikasi</label>
                    <textarea id="description" name="description" rows="2" maxlength="2000"
                              class="sf-input text-sm w-full">{{ old('description', $item->description) }}</textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="sf-label" for="keterangan_pembeda">Keterangan pembeda</label>
                    <input id="keterangan_pembeda" type="text" name="keterangan_pembeda" maxlength="255"
                           value="{{ old('keterangan_pembeda', $item->keterangan_pembeda) }}" class="sf-input text-sm w-full"
                           placeholder="mis. logo brand A, tutup hitam">
                </div>
                <div>
                    <label class="sf-label" for="brand_id">Brand pemilik *</label>
                    <select id="brand_id" name="brand_id" required class="sf-input text-sm w-full">
                        <option value="">Pilih brand</option>
                        @foreach($brands as $brand)
                            <option value="{{ $brand->id }}" @selected((string) old('brand_id', $item->brand_id) === (string) $brand->id)>{{ $brand->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="sf-label" for="unit_id">Satuan order *</label>
                    <select id="unit_id" name="unit_id" class="sf-input text-sm w-full">
                        <option value="">Pilih satuan</option>
                        @foreach($units as $unit)
                            <option value="{{ $unit->id }}" @selected((string) old('unit_id', $item->base_unit_id) === (string) $unit->id)>{{ $unit->name }} ({{ $unit->code }})</option>
                        @endforeach
                    </select>
                    <input type="text" name="unit_name" maxlength="50" value="{{ old('unit_name') }}"
                           placeholder="atau tulis satuan baru" class="sf-input text-sm w-full mt-1">
                    <p class="text-[11px] text-gray-400 mt-1">Satu satuan saja, tidak ada konversi. Satuan tulisan baru otomatis masuk master satuan.</p>
                </div>
                <div>
                    <label class="sf-label" for="primary_department_id">Departemen *</label>
                    <select id="primary_department_id" name="primary_department_id" required class="sf-input text-sm w-full">
                        <option value="">Pilih departemen</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}" @selected((string) old('primary_department_id', $item->primary_department_id) === (string) $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="sf-label" for="special_category">Kategori khusus</label>
                    <select id="special_category" name="special_category" class="sf-input text-sm w-full">
                        <option value="">—</option>
                        @foreach($specialCategories as $code => $label)
                            <option value="{{ $code }}" @selected(old('special_category', $item->special_category) === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="sf-label" for="item_category_id">Kategori barang</label>
                    <select id="item_category_id" name="item_category_id" class="sf-input text-sm w-full">
                        <option value="">—</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('item_category_id', $item->item_category_id) === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="sf-label" for="item_jenis_id">Jenis barang</label>
                    <select id="item_jenis_id" name="item_jenis_id" class="sf-input text-sm w-full">
                        <option value="">—</option>
                        @foreach($jenises as $jenis)
                            <option value="{{ $jenis->id }}" @selected((string) old('item_jenis_id', $item->item_jenis_id) === (string) $jenis->id)>{{ $jenis->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 p-5 space-y-3">
        <h2 class="text-sm font-bold text-gray-800">Outlet yang Memakai Barang Ini *</h2>
        <p class="text-xs text-gray-500">Hanya outlet brand pemilik yang bisa dipilih. Katalog tab Utensil/Project hanya menampilkan barang ini di outlet yang dicentang, dengan harga outlet itu.</p>
        <div id="utensil-outlet-list" class="grid grid-cols-1 md:grid-cols-2 gap-2">
            @foreach($outlets as $outlet)
                <label class="flex items-center gap-2 rounded-xl border border-gray-100 px-3 py-2 text-sm text-gray-700"
                       data-brand-id="{{ $outlet->brand_id }}">
                    <input type="checkbox" name="outlet_ids[]" value="{{ $outlet->id }}"
                           @checked(in_array((int) $outlet->id, $selectedOutletIds, true))>
                    <span>{{ $outlet->name }} <span class="text-gray-400">· {{ $outlet->brand?->name }}</span></span>
                </label>
            @endforeach
        </div>
        <p id="utensil-outlet-empty" class="text-xs text-amber-700 hidden">Pilih brand dulu, atau brand ini belum punya outlet yang bisa Anda akses.</p>
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 p-5 flex items-center justify-between gap-4">
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $item->is_active ?? true))>
            Barang aktif dan tampil di katalog
        </label>
        <div class="flex gap-2">
            <a href="{{ route('master-data.utensil-items.index') }}" class="sf-btn-secondary text-sm px-4 py-2">Batal</a>
            <button type="submit" class="sf-btn-primary text-sm px-4 py-2">{{ $isEdit ? 'Simpan Perubahan' : 'Tambah Barang' }}</button>
        </div>
    </div>
</form>

<script>
    (function () {
        var brandSelect = document.getElementById('brand_id');
        var rows = document.querySelectorAll('#utensil-outlet-list [data-brand-id]');
        var emptyNote = document.getElementById('utensil-outlet-empty');
        function syncOutlets() {
            var brandId = brandSelect.value;
            var visible = 0;
            rows.forEach(function (row) {
                var show = brandId !== '' && row.getAttribute('data-brand-id') === brandId;
                row.style.display = show ? '' : 'none';
                if (!show) {
                    var box = row.querySelector('input[type="checkbox"]');
                    if (box) box.checked = false;
                } else {
                    visible++;
                }
            });
            emptyNote.classList.toggle('hidden', visible > 0);
        }
        brandSelect.addEventListener('change', syncOutlets);
        syncOutlets();
    })();
</script>
