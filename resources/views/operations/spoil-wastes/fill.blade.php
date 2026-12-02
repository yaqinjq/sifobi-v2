@extends('layouts.app')

@section('title', 'Isi Massal Spoil & Waste')

@php
    $monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $currentYear = (int) now()->format('Y');
@endphp

@section('content')
<x-sf.page-header title="Isi Massal Spoil" subtitle="Template Excel 1 bulan, bisa upload banyak file" back="{{ route('operations.spoil-wastes.index') }}" />

<div class="px-4 py-5 pb-28 lg:px-6 lg:py-6 max-w-3xl mx-auto w-full space-y-4" x-data="spoilFill()">
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 space-y-1">
        <p class="font-semibold">Cara pakai</p>
        <ol class="list-decimal pl-4 space-y-1">
            <li>Download template: 1 file = 1 outlet + 1 departemen + 1 bulan. Isinya bahan baku departemen itu, lalu <strong>menu</strong> di bagian bawah.</li>
            <li>Isi <strong>QTY</strong> di kolom tanggal kejadian, pilih <strong>ALASAN</strong>, tulis <strong>KET</strong> kalau perlu.</li>
            <li>Upload (boleh banyak file sekaligus). Outlet &amp; departemen dibaca dari file-nya sendiri.</li>
        </ol>
        <p><strong>Tidak dobel:</strong> upload ulang file yang sama hanya memperbarui angka yang berubah dan menambah yang baru. Mengosongkan sel tidak menghapus data.</p>
        <p>
            @if($autoApprove)
                Hasil upload Anda <strong>langsung Disetujui</strong>.
            @else
                Hasil upload Anda berstatus <strong>Menunggu Approve</strong>.
            @endif
        </p>
    </div>

    <x-sf.card title="1. Download Template">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="sf-label">Outlet</label>
                @if($outlets->count() > 1)
                    <select x-model="outletId" class="sf-input text-base min-h-11">
                        <option value="">Pilih outlet</option>
                        @foreach($outlets as $outlet)
                            <option value="{{ $outlet->id }}">{{ $outlet->name }}</option>
                        @endforeach
                    </select>
                @else
                    <p class="sf-input text-base min-h-11 flex items-center bg-gray-50">{{ $outlets->first()->name }}</p>
                @endif
            </div>
            <div>
                <label class="sf-label">Departemen</label>
                @if($departments->count() > 1)
                    <select x-model="departmentId" class="sf-input text-base min-h-11">
                        <option value="">Pilih departemen</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                @else
                    <p class="sf-input text-base min-h-11 flex items-center bg-gray-50">{{ $departments->first()->name }}</p>
                @endif
            </div>
            <div class="sm:col-span-2">
                <label class="sf-label">Bulan</label>
                <div class="grid grid-cols-2 gap-2">
                    <select x-model="mm" class="sf-input text-base min-h-11">
                        @foreach($monthNames as $index => $monthName)
                            <option value="{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}">{{ $monthName }}</option>
                        @endforeach
                    </select>
                    <select x-model="yy" class="sf-input text-base min-h-11">
                        @foreach(range($currentYear - 2, $currentYear + 1) as $year)
                            <option value="{{ $year }}">{{ $year }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <button type="button" @click="downloadOne()" :disabled="!outletId || !departmentId"
                class="sf-btn-secondary min-h-11 px-4 mt-4 w-full sm:w-auto disabled:opacity-50">
            <i class="ti ti-download"></i> Download Template
        </button>
        <p class="text-xs text-gray-500 mt-2">Template sudah berisi spoil yang tercatat di bulan itu, jadi bisa dipakai untuk melanjutkan atau mengoreksi.</p>

        @if($brands->isNotEmpty())
            <div class="border-t border-gray-100 mt-5 pt-4">
                <p class="font-semibold text-gray-800 text-sm">Download semua outlet dalam 1 brand (ZIP)</p>
                <p class="text-xs text-gray-500 mb-3">Berisi 1 file per outlet &amp; departemen, siap dibagikan ke masing-masing outlet. Bulan mengikuti pilihan di atas.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="sf-label">Brand</label>
                        <select x-model="brandId" class="sf-input text-base min-h-11">
                            <option value="">Pilih brand</option>
                            @foreach($brands as $brand)
                                <option value="{{ $brand->id }}">{{ $brand->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="sf-label">Departemen</label>
                        <select x-model="brandDepartmentId" class="sf-input text-base min-h-11">
                            <option value="">Semua departemen</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <button type="button" @click="downloadBrand()" :disabled="!brandId"
                        class="sf-btn-secondary min-h-11 px-4 mt-3 w-full sm:w-auto disabled:opacity-50">
                    <i class="ti ti-file-zip"></i> Download ZIP Brand
                </button>
                <p class="text-xs text-gray-500 mt-2" x-show="brandId">Bisa butuh beberapa menit untuk brand dengan banyak outlet.</p>
            </div>
        @endif
    </x-sf.card>

    <x-sf.card title="2. Upload File yang Sudah Diisi">
        <input type="file" x-ref="files" multiple accept=".xlsx,.xls" @change="pick($event)" class="sf-input text-base min-h-11">
        <p class="text-xs text-gray-500 mt-2">Boleh pilih beberapa file sekaligus (outlet/departemen berbeda). Maks 10MB per file.</p>

        <div class="flex flex-col sm:flex-row gap-2 mt-3">
            <button type="button" @click="checkAll()" :disabled="busy || files.length === 0"
                    class="sf-btn-secondary min-h-11 px-4 w-full sm:w-auto disabled:opacity-50">
                <span x-show="!busy || phase !== 'check'">Cek File</span>
                <span x-show="busy && phase === 'check'" x-cloak>Mengecek...</span>
            </button>
            <button type="button" @click="saveAll()" :disabled="busy || readyCount === 0"
                    class="sf-btn-primary min-h-11 px-4 w-full sm:w-auto disabled:opacity-50">
                <span x-show="!busy || phase !== 'save'">Simpan <span x-text="readyCount"></span> File</span>
                <span x-show="busy && phase === 'save'" x-cloak>Menyimpan...</span>
            </button>
        </div>

        <div class="mt-4 space-y-3" x-show="files.length > 0" x-cloak>
            <template x-for="(f, i) in files" :key="i">
                <div class="rounded-xl border border-gray-200 px-3 py-3 text-sm">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-900 break-all" x-text="f.file.name"></p>
                            <p class="text-xs text-gray-500" x-show="f.outlet" x-text="`${f.outlet} / ${f.department} / ${f.month}`"></p>
                        </div>
                        <span class="shrink-0" :class="statusClass(f)" x-text="statusLabel(f)"></span>
                    </div>

                    <p class="text-sm text-red-700 mt-2" x-show="f.message" x-text="f.message"></p>

                    <template x-if="f.counts">
                        <div class="flex flex-wrap gap-1.5 mt-2">
                            <span class="badge-blue" x-text="`Baru ${f.counts.create}`"></span>
                            <span class="badge-pending" x-text="`Diubah ${f.counts.update}`"></span>
                            <span class="badge-draft" x-text="`Sama ${f.counts.unchanged}`"></span>
                            <span class="badge-danger" x-show="f.counts.error > 0" x-text="`Masalah ${f.counts.error}`"></span>
                        </div>
                    </template>

                    <template x-if="f.result">
                        <p class="text-sm text-green-700 mt-2"
                           x-text="`Tersimpan: ${f.result.created} baru, ${f.result.updated} diperbarui, ${f.result.unchanged} sama` + (f.result.failed ? `, ${f.result.failed} gagal` : '') + (f.result.auto_approved ? ' (langsung disetujui)' : ' (menunggu approve)')"></p>
                    </template>

                    <template x-if="(f.changes && f.changes.length) || (f.errors && f.errors.length)">
                        <details class="mt-2">
                            <summary class="text-xs text-primary-700 cursor-pointer min-h-11 flex items-center">Lihat rincian</summary>
                            <ul class="mt-1 max-h-64 overflow-y-auto divide-y divide-gray-100 text-xs">
                                <template x-for="(err, j) in (f.errors || [])" :key="'e'+j">
                                    <li class="py-1.5 text-red-700" x-text="err"></li>
                                </template>
                                <template x-for="(c, j) in (f.changes || [])" :key="'c'+j">
                                    <li class="py-1.5 flex justify-between gap-2">
                                        <span class="min-w-0" x-text="`${c.date.slice(8)} · ${c.name}`"></span>
                                        <span class="shrink-0 whitespace-nowrap" :class="c.status === 'create' ? 'text-blue-700' : 'text-amber-700'"
                                              x-text="`${c.qty} (${c.status === 'create' ? 'baru' : 'diubah'})`"></span>
                                    </li>
                                </template>
                            </ul>
                        </details>
                    </template>
                </div>
            </template>
        </div>

        <div x-show="finished" x-cloak class="mt-4 rounded-xl border border-green-100 bg-green-50 px-4 py-3 text-sm text-green-700">
            Selesai. <a href="{{ route('operations.spoil-wastes.index') }}" class="font-semibold underline">Lihat daftar Spoil &amp; Waste</a>
        </div>
    </x-sf.card>
</div>

@push('scripts')
<script>
function spoilFill() {
    const now = new Date();

    return {
        outletId: @js($outlets->count() === 1 ? (string) $outlets->first()->id : ''),
        departmentId: @js($departments->count() === 1 ? (string) $departments->first()->id : ''),
        mm: String(now.getMonth() + 1).padStart(2, '0'),
        yy: String(now.getFullYear()),
        brandId: '',
        brandDepartmentId: '',
        files: [],
        busy: false,
        phase: '',
        finished: false,

        get month() { return `${this.yy}-${this.mm}`; },
        get readyCount() { return this.files.filter(f => f.state === 'ready').length; },

        downloadOne() {
            const p = new URLSearchParams({ outlet_id: this.outletId, department_id: this.departmentId, month: this.month });
            window.location.href = @js(route('operations.spoil-wastes.fill-template')) + '?' + p.toString();
        },
        downloadBrand() {
            const p = new URLSearchParams({ brand_id: this.brandId, month: this.month });
            if (this.brandDepartmentId) p.set('department_id', this.brandDepartmentId);
            window.location.href = @js(route('operations.spoil-wastes.fill-template-brand')) + '?' + p.toString();
        },
        pick(event) {
            this.finished = false;
            this.files = Array.from(event.target.files).map(file => ({ file, state: 'new' }));
        },
        statusLabel(f) {
            return { new: 'Belum dicek', checking: 'Mengecek...', ready: 'Siap disimpan', nothing: 'Tidak ada perubahan',
                     invalid: 'Ditolak', saving: 'Menyimpan...', saved: 'Tersimpan', failed: 'Gagal' }[f.state];
        },
        statusClass(f) {
            return { ready: 'badge-blue', saved: 'badge-approved', invalid: 'badge-danger', failed: 'badge-danger', nothing: 'badge-draft' }[f.state] || 'badge-pending';
        },
        async post(url, body) {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json' },
                body,
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg = data.message || (data.errors ? Object.values(data.errors).flat()[0] : null) || `Gagal (kode ${res.status}).`;
                throw new Error(msg);
            }
            return data;
        },
        async checkAll() {
            this.busy = true; this.phase = 'check'; this.finished = false;
            for (const f of this.files) {
                if (!['new', 'invalid', 'failed'].includes(f.state)) continue;
                f.state = 'checking'; f.message = '';
                const body = new FormData();
                body.append('file', f.file);
                try {
                    const data = await this.post(@js(route('operations.spoil-wastes.fill-preview')), body);
                    Object.assign(f, data);
                    f.state = (data.counts.create + data.counts.update) > 0 ? 'ready' : 'nothing';
                } catch (e) {
                    f.state = 'invalid'; f.message = e.message;
                }
            }
            this.busy = false;
        },
        async saveAll() {
            this.busy = true; this.phase = 'save';
            for (const f of this.files) {
                if (f.state !== 'ready') continue;
                f.state = 'saving';
                const body = new FormData();
                body.append('token', f.token);
                try {
                    f.result = await this.post(@js(route('operations.spoil-wastes.fill-apply')), body);
                    f.state = 'saved';
                    if (f.result.errors && f.result.errors.length) f.errors = (f.errors || []).concat(f.result.errors);
                } catch (e) {
                    f.state = 'failed'; f.message = e.message + ' Klik Cek File untuk mencoba lagi.';
                }
            }
            this.busy = false;
            this.finished = this.files.some(f => f.state === 'saved');
        },
    };
}
</script>
@endpush
@endsection
