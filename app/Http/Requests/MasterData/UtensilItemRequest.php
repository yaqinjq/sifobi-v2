<?php

namespace App\Http\Requests\MasterData;

use App\Modules\Core\Models\Outlet;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Master barang Utensil/Project. Detailnya mengikuti master bahan baku
 * (kode, nama, spesifikasi, foto, satuan, departemen, kategori), tetapi
 * TANPA konversi satuan: satu satuan order saja. Barang dimiliki satu
 * brand dan hanya tampil di outlet-outlet brand itu yang dipilih.
 */
class UtensilItemRequest extends FormRequest
{
    public const SPECIAL_CATEGORIES = [
        'lnb' => 'L&B',
        'elektronik' => 'Elektronik',
        'seragam' => 'Seragam',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('manage_items') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'canonical_sku' => strtoupper(trim((string) $this->input('canonical_sku'))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = (int) $this->user()->tenant_id;
        $item = $this->route('item');

        return [
            'canonical_sku' => [
                'required',
                'string',
                'max:50',
                // Melengkapi master cepat: kode sementara harus diganti
                // kode final supaya statusnya bisa menjadi lengkap.
                function (string $attribute, mixed $value, Closure $fail) use ($item): void {
                    if ($item?->isMasterIncomplete()
                        && str_starts_with(strtoupper(trim((string) $value)), 'UT-DRAFT-')) {
                        $fail('Ganti kode sementara UT-DRAFT- dengan kode barang final untuk melengkapi master ini.');
                    }
                },
                Rule::unique('items', 'canonical_sku')
                    ->where('tenant_id', $tenantId)
                    ->ignore($item?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'keterangan_pembeda' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:3072'],
            'brand_id' => [
                'required',
                'integer',
                Rule::exists('brands', 'id')->where('tenant_id', $tenantId)->where('status', 'ACTIVE'),
            ],
            'unit_id' => [
                'nullable',
                'required_without:unit_name',
                'integer',
                Rule::exists('units', 'id')->where('tenant_id', $tenantId),
            ],
            // Satuan belum ada di master boleh ditulis; otomatis masuk
            // master satuan bertanda perlu diverifikasi.
            'unit_name' => ['nullable', 'required_without:unit_id', 'string', 'max:50'],
            'primary_department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId)->where('status', 'ACTIVE'),
            ],
            'item_category_id' => [
                'nullable',
                'integer',
                Rule::exists('item_categories', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'item_jenis_id' => [
                'nullable',
                'integer',
                Rule::exists('item_jenises', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'special_category' => ['nullable', Rule::in(array_keys(self::SPECIAL_CATEGORIES))],
            'outlet_ids' => ['required', 'array', 'min:1'],
            'outlet_ids.*' => [
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($tenantId): void {
                    // Outlet harus milik brand pemilik barang dan termasuk
                    // outlet yang boleh diakses pengguna, supaya master satu
                    // brand/outlet tidak bisa diubah dari akun outlet lain.
                    $outlet = Outlet::query()
                        ->where('tenant_id', $tenantId)
                        ->where('status', 'ACTIVE')
                        ->find((int) $value);

                    if (! $outlet) {
                        $fail('Outlet tidak ditemukan atau tidak aktif.');

                        return;
                    }

                    if ((int) $outlet->brand_id !== $this->integer('brand_id')) {
                        $fail("Outlet {$outlet->name} bukan milik brand yang dipilih.");

                        return;
                    }

                    $accessible = array_map('intval', $this->user()->accessibleOutletIds());
                    if ($accessible !== [] && ! in_array((int) $outlet->id, $accessible, true)) {
                        $fail("Outlet {$outlet->name} di luar akses akun Anda.");
                    }
                },
            ],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $unitId = $this->integer('unit_id');

        return [
            'tenant_id' => (int) $this->user()->tenant_id,
            'brand_id' => $this->integer('brand_id'),
            'canonical_sku' => $this->string('canonical_sku')->toString(),
            'name' => $this->string('name')->toString(),
            'description' => $this->input('description'),
            'keterangan_pembeda' => $this->input('keterangan_pembeda'),
            // Bukan bahan baku dan tidak ikut opname bahan: utensil hanya
            // tampil di tab Utensil/Project.
            'item_type' => 'NON_BAHAN_BAKU',
            'item_jenis_id' => $this->filled('item_jenis_id') ? $this->integer('item_jenis_id') : null,
            'item_category_id' => $this->filled('item_category_id') ? $this->integer('item_category_id') : null,
            // Satu satuan saja, tanpa konversi: base/inventory/purchase
            // menunjuk satuan yang sama dan rasio selalu 1.
            'base_unit_id' => $unitId,
            'inventory_unit_id' => $unitId,
            'purchase_unit_id' => $unitId,
            'inventory_ratio' => '1.000000',
            'purchase_ratio' => '1.000000',
            'primary_department_id' => $this->integer('primary_department_id'),
            'special_category' => $this->input('special_category') ?: null,
            'po_destinations' => ['UTENSIL_PROJECT'],
            'item_source' => 'UTENSIL_MASTER',
            'track_stock' => false,
            'track_expiry' => false,
            'is_active' => $this->boolean('is_active'),
            // Master yang disimpan lewat form ini detailnya lengkap.
            'master_status' => 'COMPLETE',
        ];
    }
}
