<?php

namespace App\Http\Controllers\Reports;

use App\Exports\Reports\KartuStokDetailExport;
use App\Exports\Reports\KartuStokRingkasanExport;
use App\Exports\Reports\MutasiExport;
use App\Exports\Reports\PenerimaanExport;
use App\Exports\Reports\SpoilExport;
use App\Exports\Reports\StokMenipisExport;
use App\Exports\Reports\StokSummaryExport;
use App\Http\Controllers\Concerns\EnforcesSuperAdminScope;
use App\Http\Controllers\Concerns\HasPerPageSelector;
use App\Http\Controllers\Concerns\ResolvesTableSort;
use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Stock\Models\StockMutation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    use EnforcesSuperAdminScope;
    use HasPerPageSelector;
    use ResolvesTableSort;

    public function index(): View
    {
        return view('laporan.index');
    }

    public function mutationReport(Request $request): View
    {
        $tenantId = $this->tenantId($request);
        $filters = $this->enforceOutletScope($request, $this->validateMutationFilters($request, $tenantId));
        [$dateFrom, $dateTo] = $this->dateRange($filters);
        [$perPage, $perPageOptions] = $this->perPageAndOptions($request, 50);
        [$sort, $direction] = $this->resolveTableSort(
            $request,
            ['sm.performed_at', 'sm.mutation_type', 'i.name', 'o.name', 'sm.qty_change'],
            'sm.performed_at',
            'desc'
        );

        $base = $this->mutationQuery($tenantId, $filters, $dateFrom, $dateTo);
        $summary = (clone $base)
            ->selectRaw('
                COALESCE(SUM(CASE WHEN sm.qty_change > 0 THEN sm.qty_change ELSE 0 END), 0) as total_in,
                COALESCE(SUM(CASE WHEN sm.qty_change < 0 AND sm.mutation_type <> ? THEN sm.qty_change ELSE 0 END), 0) as total_out,
                COALESCE(SUM(CASE WHEN sm.mutation_type = ? THEN sm.qty_change ELSE 0 END), 0) as total_spoil,
                COALESCE(SUM(sm.qty_change), 0) as net_qty
            ', [StockMutation::TYPE_SPOIL_WASTE, StockMutation::TYPE_SPOIL_WASTE])
            ->first();

        $mutations = $base
            ->select([
                'sm.performed_at',
                'sm.mutation_type',
                'sm.stock_target',
                'sm.qty_change',
                'sm.balance_after',
                'sm.reference_type',
                'sm.reference_id',
                'sm.notes',
                'i.name as item_name',
                'i.canonical_sku',
                'o.name as outlet_name',
                'u.abbreviation as unit',
            ])
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        return view('laporan.mutasi', [
            'mutations' => $mutations,
            'summary' => $summary,
            'outlets' => $this->outlets($tenantId),
            'items' => $this->items($tenantId),
            'mutationTypes' => $this->mutationTypes(),
            'filters' => $filters,
            'sort' => $sort,
            'direction' => $direction,
            'perPage' => $perPage,
            'perPageOptions' => $perPageOptions,
        ]);
    }

    public function spoilReport(Request $request): View
    {
        $tenantId = $this->tenantId($request);
        $filters = $this->enforceSpoilScope($request, $this->validateSpoilFilters($request, $tenantId));
        [$dateFrom, $dateTo] = $this->dateRange($filters);
        [$perPage, $perPageOptions] = $this->perPageAndOptions($request, 50);
        [$sort, $direction] = $this->resolveTableSort(
            $request,
            ['sw.recorded_at', 'i.name', 'o.name', 'd.name', 'sw.qty_in_base_unit', 'sw.reason_category', 'sw.status'],
            'sw.recorded_at',
            'desc'
        );

        $base = $this->spoilQuery($tenantId, $filters, $dateFrom, $dateTo);
        $summary = (clone $base)
            ->selectRaw('
                COUNT(sw.id) as total_rows,
                COALESCE(SUM(sw.qty_in_base_unit), 0) as total_qty_base,
                COALESCE(SUM(CASE WHEN sw.is_duplicate_photo = 1 THEN 1 ELSE 0 END), 0) as duplicate_photos
            ')
            ->first();

        $spoils = $base
            ->select([
                'sw.recorded_at',
                'sw.qty',
                'sw.qty_in_base_unit',
                'sw.reason_category',
                'sw.status',
                'sw.approval_status',
                'sw.photo',
                'sw.photo_path',
                'sw.is_duplicate_photo',
                'sw.menu_id',
                DB::raw('COALESCE(i.name, m.name) as item_name'),
                DB::raw('COALESCE(i.canonical_sku, m.code) as canonical_sku'),
                'o.name as outlet_name',
                'd.name as department_name',
                'u.abbreviation as unit',
            ])
            ->when(
                $sort === 'i.name',
                fn ($query) => $query->orderByRaw('COALESCE(i.name, m.name) '.($direction === 'asc' ? 'asc' : 'desc')),
                fn ($query) => $query->orderBy($sort, $direction),
            )
            ->paginate($perPage)
            ->withQueryString();

        $isSuperAdmin = $this->isSuperAdmin($request);

        return view('laporan.spoil', [
            'spoils' => $spoils,
            'summary' => $summary,
            'outlets' => $isSuperAdmin ? $this->outlets($tenantId) : collect(),
            'canFilterOutlet' => $isSuperAdmin,
            'canFilterDepartment' => $isSuperAdmin,
            'departments' => $isSuperAdmin ? Department::query()->where('tenant_id', $tenantId)->orderBy('name')->get() : collect(),
            'filters' => $filters,
            'sort' => $sort,
            'direction' => $direction,
            'perPage' => $perPage,
            'perPageOptions' => $perPageOptions,
        ]);
    }

    public function receivingReport(Request $request): View
    {
        $tenantId = $this->tenantId($request);
        $filters = $this->enforceOutletScope($request, $this->validateReceivingFilters($request, $tenantId));
        [$dateFrom, $dateTo] = $this->dateRange($filters);
        [$perPage, $perPageOptions] = $this->perPageAndOptions($request, 50);
        [$sort, $direction] = $this->resolveTableSort(
            $request,
            ['gr.code', 'gr.receipt_date', 'gr.source', 'o.name', 'i.name', 'gri.qty_received', 'gr.status'],
            'gr.receipt_date',
            'desc'
        );

        $base = $this->receivingQuery($tenantId, $filters, $dateFrom, $dateTo);
        $summary = (clone $base)
            ->selectRaw('
                COUNT(DISTINCT gr.id) as total_receipts,
                COUNT(gri.id) as total_items,
                COALESCE(SUM(gri.total_value), 0) as total_value
            ')
            ->first();

        $receivings = $base
            ->select([
                'gr.code',
                'gr.receipt_date',
                'gr.source',
                'gr.supplier_name',
                'gr.vendor_name',
                'gr.doc_number',
                'gr.status',
                'o.name as outlet_name',
                'i.name as item_name',
                'i.canonical_sku',
                'u.abbreviation as unit',
                'gri.qty_received',
                'gri.qty_in_base_unit',
                'gri.unit_price',
                'gri.total_value',
            ])
            ->orderBy($sort, $direction)
            ->when($sort === 'gr.receipt_date', fn ($q) => $q->orderByDesc('gr.id'))
            ->paginate($perPage)
            ->withQueryString();

        return view('laporan.penerimaan', [
            'receivings' => $receivings,
            'summary' => $summary,
            'outlets' => $this->outlets($tenantId),
            'sources' => $this->receivingSources(),
            'filters' => $filters,
            'sort' => $sort,
            'direction' => $direction,
            'perPage' => $perPage,
            'perPageOptions' => $perPageOptions,
        ]);
    }

    public function stockSummary(Request $request): View|RedirectResponse
    {
        if (! $request->user()->can('view_all_reports')) {
            return redirect()->route('stock.balance.index');
        }

        $tenantId = $this->tenantId($request);
        $filters = $request->validate([
            'brand_id' => ['nullable', 'integer'],
            'outlet_id' => [
                'nullable',
                'integer',
                Rule::exists('outlets', 'id')->where('tenant_id', $tenantId),
            ],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('item_categories', 'id')->where('tenant_id', $tenantId),
            ],
        ]);

        $outlets = DB::table('outlets')
            ->where('tenant_id', $tenantId)
            ->where('status', 'ACTIVE')
            ->when($filters['brand_id'] ?? null, fn ($query, $brandId) => $query->where('brand_id', $brandId))
            ->when($filters['outlet_id'] ?? null, fn ($query, $outletId) => $query->where('id', $outletId))
            ->orderBy('name')
            ->get(['id', 'name', 'brand_id']);

        $outletIds = $outlets->pluck('id')->all();

        $outletCards = DB::table('stock_balances as sb')
            ->join('outlets as o', 'o.id', '=', 'sb.outlet_id')
            ->where('sb.tenant_id', $tenantId)
            ->whereIn('sb.outlet_id', $outletIds)
            ->selectRaw('
                o.id as outlet_id,
                o.name as outlet_name,
                COUNT(DISTINCT sb.item_id) as total_items,
                COALESCE(SUM(sb.total_value), 0) as total_value,
                COALESCE(SUM(CASE WHEN sb.qty_on_hand <= 0 THEN 1 ELSE 0 END), 0) as empty_items
            ')
            ->groupBy('o.id', 'o.name')
            ->orderBy('o.name')
            ->get()
            ->keyBy('outlet_id');

        $breakdown = DB::table('stock_balances as sb')
            ->join('items as i', 'i.id', '=', 'sb.item_id')
            ->join('outlets as o', 'o.id', '=', 'sb.outlet_id')
            ->leftJoin('item_categories as ic', 'ic.id', '=', 'i.item_category_id')
            ->where('sb.tenant_id', $tenantId)
            ->whereIn('sb.outlet_id', $outletIds)
            ->where('sb.qty_on_hand', '>', 0)
            ->when($filters['category_id'] ?? null, fn ($query, $categoryId) => $query->where('i.item_category_id', $categoryId))
            ->selectRaw('
                o.id as outlet_id,
                o.name as outlet_name,
                COALESCE(ic.name, \'Tanpa Kategori\') as category,
                COUNT(DISTINCT sb.item_id) as total_items,
                COALESCE(SUM(sb.total_value), 0) as total_value
            ')
            ->groupBy('o.id', 'o.name', 'ic.id', 'ic.name')
            ->orderBy('category')
            ->orderBy('o.name')
            ->get();

        return view('laporan.stok-summary', [
            'outlets' => $outlets,
            'outletCards' => $outletCards,
            'breakdown' => $breakdown,
            'categories' => ItemCategory::query()->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('name')->get(),
            'brands' => DB::table('brands')->where('tenant_id', $tenantId)->where('status', 'ACTIVE')->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function stokMenipis(Request $request): View
    {
        $tenantId = $this->tenantId($request);

        $filters = $this->enforceOutletScope($request, $request->validate([
            'outlet_id'   => ['nullable', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'category_id' => ['nullable', 'integer', Rule::exists('item_categories', 'id')->where('tenant_id', $tenantId)],
        ]));

        // Saldo item bisa tersebar di lebih dari 1 stock_target (OUTLET_DAILY
        // dari Opname/Spoil/POS, OUTLET_WAREHOUSE dari Penerimaan Barang) --
        // HARUS dijumlahkan dulu per item+outlet SEBELUM dibandingkan ke
        // min_stock, bukan dibandingkan per baris stock_target. Sebelumnya
        // tiap baris dibandingkan sendiri-sendiri, bisa membuat 1 item
        // muncul dobel dengan angka beda, atau salah dianggap menipis
        // padahal gabungannya masih cukup (pola yang sama seperti perbaikan
        // DashboardController's $balanceTotals di bawah ini).
        $balanceTotals = DB::table('stock_balances')
            ->where('tenant_id', $tenantId)
            ->select(['tenant_id', 'outlet_id', 'item_id'])
            ->selectRaw('SUM(qty_on_hand) as qty_on_hand')
            ->groupBy('tenant_id', 'outlet_id', 'item_id');

        [$sort, $direction] = $this->resolveTableSort($request, ['item_name', 'outlet_name', 'qty_on_hand', 'min_stock'], 'kekurangan');

        $lowStockItems = DB::query()
            ->fromSub($balanceTotals, 'sb')
            ->join('items as i', 'i.id', '=', 'sb.item_id')
            ->join('outlets as o', 'o.id', '=', 'sb.outlet_id')
            ->leftJoin('units as u', 'u.id', '=', 'i.inventory_unit_id')
            ->leftJoin('item_categories as ic', 'ic.id', '=', 'i.item_category_id')
            ->where('i.is_active', true)
            ->where('i.min_stock', '>', 0)
            ->whereRaw('sb.qty_on_hand < i.min_stock')
            ->when($filters['outlet_id'] ?? null, fn ($q, $id) => $q->where('sb.outlet_id', $id))
            ->when($filters['outlet_ids'] ?? null, fn ($q, $ids) => $q->whereIn('sb.outlet_id', $ids))
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('i.item_category_id', $id))
            ->selectRaw('
                i.canonical_sku,
                i.name as item_name,
                i.min_stock,
                sb.qty_on_hand,
                o.name as outlet_name,
                COALESCE(u.abbreviation, \'pcs\') as unit,
                COALESCE(ic.name, \'Tanpa Kategori\') as category,
                ROUND(i.min_stock - sb.qty_on_hand, 6) as kekurangan
            ')
            ->when($sort === 'item_name', fn ($q) => $q->orderBy('i.name', $direction))
            ->when($sort === 'outlet_name', fn ($q) => $q->orderBy('o.name', $direction))
            ->when($sort === 'qty_on_hand', fn ($q) => $q->orderBy('sb.qty_on_hand', $direction))
            ->when($sort === 'min_stock', fn ($q) => $q->orderBy('i.min_stock', $direction))
            ->when($sort === 'kekurangan', fn ($q) => $q->orderByRaw('(i.min_stock - sb.qty_on_hand) '.$direction)->orderBy('o.name'))
            ->get();

        return view('laporan.stok-menipis', [
            'lowStockItems' => $lowStockItems,
            'outlets'       => $this->outlets($tenantId),
            'categories'    => ItemCategory::query()->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('name')->get(),
            'filters'       => $filters,
            'sort'          => $sort,
            'direction'     => $direction,
        ]);
    }

    /**
     * Kartu Stok — ringkasan semua item (saldo awal, masuk, keluar, saldo
     * akhir) per outlet dalam 1 rentang tanggal. Beda dari Laporan Mutasi
     * (daftar mentah kronologis SEMUA item tercampur): ini per-item,
     * langsung menjawab "barang apa saja yang habis" tanpa harus scroll
     * ratusan baris mutasi. Saldo dihitung dari SUM(qty_change) mentah
     * berdasarkan performed_at — BUKAN dari kolom balance_after yang
     * tersimpan (yang cuma akurat mengikuti urutan INSERT, bukan urutan
     * kronologis — jadi bisa salah kalau ada entri backdated/historis).
     */
    public function kartuStokRingkasan(Request $request): View
    {
        $tenantId = $this->tenantId($request);
        $filters = $this->validateKartuStokFilters($request, $tenantId, withSearch: true);
        [$filters, $brands, $outlets, $outletIds] = $this->resolveKartuStokScope($request, $tenantId, $filters);
        [$dateFrom, $dateTo] = $this->dateRange($filters);

        $rows = $outletIds === []
            ? collect()
            : $this->kartuStokSummaryQuery($tenantId, $outletIds, $dateFrom, $dateTo, $filters['q'] ?? null);

        return view('laporan.kartu-stok-ringkasan', [
            'rows' => $rows,
            'brands' => $brands,
            'outlets' => $outlets,
            'filters' => $filters,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
        ]);
    }

    public function exportKartuStokRingkasan(Request $request): BinaryFileResponse
    {
        $tenantId = $this->tenantId($request);
        $filters = $this->validateKartuStokFilters($request, $tenantId, withSearch: true);
        [$filters, , , $outletIds] = $this->resolveKartuStokScope($request, $tenantId, $filters);
        [$dateFrom, $dateTo] = $this->dateRange($filters);

        $rows = $outletIds === []
            ? collect()
            : $this->kartuStokSummaryQuery($tenantId, $outletIds, $dateFrom, $dateTo, $filters['q'] ?? null);

        return Excel::download(new KartuStokRingkasanExport($rows, $dateFrom, $dateTo), 'KartuStokRingkasan.xlsx');
    }

    /**
     * Laporan Opname 1 outlet untuk 1 tanggal -- 1 sheet per departemen,
     * layout identik form kertas (lihat OpnameOutletReportExport). Beda dari
     * laporan lain di controller ini: outlet_id WAJIB tepat 1 (bukan
     * "gabungan semua outlet milik user" seperti enforceOutletScope()),
     * karena bentuknya memang 1 workbook per outlet, sama seperti form
     * kertas aslinya.
     */
    public function opnamePerOutlet(Request $request): View
    {
        $tenantId = $this->tenantId($request);
        $outlets = $this->kartuStokOutlets($request, $tenantId);

        $outletId = $request->integer('outlet_id') ?: $outlets->first()?->id;
        $this->assertOutletViewable($request, $tenantId, $outletId);

        $date = $request->filled('date') ? $request->string('date')->toString() : now()->toDateString();

        return view('laporan.opname-per-outlet', [
            'outlets' => $outlets,
            'outletId' => $outletId,
            'date' => $date,
        ]);
    }

    public function exportOpnamePerOutlet(Request $request): BinaryFileResponse
    {
        $tenantId = $this->tenantId($request);
        $validated = $request->validate([
            'outlet_id' => ['required', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'date' => ['required', 'date'],
        ]);
        $this->assertOutletViewable($request, $tenantId, (int) $validated['outlet_id']);

        $outletName = Outlet::query()->where('tenant_id', $tenantId)->findOrFail($validated['outlet_id'])->name;

        return Excel::download(
            new \App\Exports\Reports\OpnameOutletReportExport($tenantId, (int) $validated['outlet_id'], $validated['date'], $outletName),
            "Laporan-Opname-{$validated['date']}.xlsx"
        );
    }

    /**
     * Laporan Spoil & Waste 1 outlet untuk 1 rentang tanggal -- 1 sheet per
     * departemen, layout identik form kertas (lihat SpoilOutletReportExport).
     */
    public function spoilPerOutlet(Request $request): View
    {
        $tenantId = $this->tenantId($request);
        $outlets = $this->kartuStokOutlets($request, $tenantId);

        $outletId = $request->integer('outlet_id') ?: $outlets->first()?->id;
        $this->assertOutletViewable($request, $tenantId, $outletId);

        [$dateFrom, $dateTo] = $this->dateRange($request->only(['date_from', 'date_to']));

        return view('laporan.spoil-per-outlet', [
            'outlets' => $outlets,
            'outletId' => $outletId,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
        ]);
    }

    public function exportSpoilPerOutlet(Request $request): BinaryFileResponse
    {
        $tenantId = $this->tenantId($request);
        $validated = $request->validate([
            'outlet_id' => ['required', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'date_from' => ['nullable', 'date'],
            'date_to'   => ['nullable', 'date'],
        ]);
        $this->assertOutletViewable($request, $tenantId, (int) $validated['outlet_id']);

        [$dateFrom, $dateTo] = $this->dateRange($validated);
        $outletName = Outlet::query()->where('tenant_id', $tenantId)->findOrFail($validated['outlet_id'])->name;

        return Excel::download(
            new \App\Exports\Reports\SpoilOutletReportExport($tenantId, (int) $validated['outlet_id'], $dateFrom->toDateString(), $dateTo->toDateString(), $outletName),
            "Laporan-Spoil-{$dateFrom->toDateString()}_{$dateTo->toDateString()}.xlsx"
        );
    }

    /**
     * Guard khusus laporan per-outlet (bentuknya 1 workbook per outlet,
     * bukan "gabungan" seperti laporan lain) -- user dengan view_all_reports
     * boleh outlet mana pun di tenant, selain itu WAJIB salah satu dari
     * accessibleOutletIds() miliknya sendiri.
     */
    private function assertOutletViewable(Request $request, int $tenantId, ?int $outletId): void
    {
        abort_unless($outletId, 404, 'Outlet tidak ditemukan.');

        $user = $request->user();

        if ($user?->can('view_all_reports')) {
            return;
        }

        $outletIds = $user?->accessibleOutletIds() ?? [];
        abort_unless($outletIds === [] || in_array($outletId, $outletIds, true), 403, 'Anda tidak berwenang melihat laporan outlet ini.');
    }

    /**
     * Kartu Stok — kartu 1 item: saldo awal, daftar mutasi kronologis
     * (bukan terbalik seperti Laporan Mutasi), saldo berjalan dihitung di
     * PHP (bukan pakai balance_after tersimpan), lalu saldo akhir.
     */
    public function kartuStokDetail(Request $request, Item $item): View
    {
        $tenantId = $this->tenantId($request);
        abort_unless((int) $item->tenant_id === $tenantId, 403);

        $filters = $this->validateKartuStokFilters($request, $tenantId, withSearch: false);
        [$filters, $brands, $outlets, $outletIds] = $this->resolveKartuStokScope($request, $tenantId, $filters);
        [$dateFrom, $dateTo] = $this->dateRange($filters);

        $card = $this->kartuStokCard($tenantId, $outletIds, $item->id, $dateFrom, $dateTo);

        return view('laporan.kartu-stok-detail', array_merge($card, [
            'item' => $item,
            'brands' => $brands,
            'outlets' => $outlets,
            'filters' => $filters,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
        ]));
    }

    public function exportKartuStokDetail(Request $request, Item $item): BinaryFileResponse
    {
        $tenantId = $this->tenantId($request);
        abort_unless((int) $item->tenant_id === $tenantId, 403);

        $filters = $this->validateKartuStokFilters($request, $tenantId, withSearch: false);
        [$filters, , , $outletIds] = $this->resolveKartuStokScope($request, $tenantId, $filters);
        [$dateFrom, $dateTo] = $this->dateRange($filters);

        $card = $this->kartuStokCard($tenantId, $outletIds, $item->id, $dateFrom, $dateTo);

        return Excel::download(new KartuStokDetailExport($item, $card, $dateFrom, $dateTo), 'KartuStok-'.$item->canonical_sku.'.xlsx');
    }

    public function exportMutasi(Request $request): BinaryFileResponse
    {
        $tenantId = $this->tenantId($request);
        $filters = $this->enforceOutletScope($request, $this->validateMutationFilters($request, $tenantId));

        return Excel::download(new MutasiExport($tenantId, $filters), 'LaporanMutasiStok.xlsx');
    }

    public function exportSpoil(Request $request): BinaryFileResponse
    {
        $tenantId = $this->tenantId($request);
        $filters = $this->enforceSpoilScope($request, $this->validateSpoilFilters($request, $tenantId));

        return Excel::download(new SpoilExport($tenantId, $filters), 'LaporanSpoilWaste.xlsx');
    }

    public function exportPenerimaan(Request $request): BinaryFileResponse
    {
        $tenantId = $this->tenantId($request);
        $filters = $this->enforceOutletScope($request, $this->validateReceivingFilters($request, $tenantId));

        return Excel::download(
            new PenerimaanExport($tenantId, $filters, $request->user()->can('view_stock_value')),
            'LaporanPenerimaanBarang.xlsx'
        );
    }

    public function exportStokSummary(Request $request): BinaryFileResponse
    {
        abort_unless($request->user()->can('view_all_reports'), 403);

        $tenantId = $this->tenantId($request);
        $filters = $request->validate([
            'brand_id'    => ['nullable', 'integer'],
            'outlet_id'   => ['nullable', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'category_id' => ['nullable', 'integer', Rule::exists('item_categories', 'id')->where('tenant_id', $tenantId)],
        ]);

        return Excel::download(new StokSummaryExport($tenantId, $filters), 'RingkasanStokSemuaOutlet.xlsx');
    }

    public function exportStokMenipis(Request $request): BinaryFileResponse
    {
        $tenantId = $this->tenantId($request);
        $filters = $this->enforceOutletScope($request, $request->validate([
            'outlet_id'   => ['nullable', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'category_id' => ['nullable', 'integer', Rule::exists('item_categories', 'id')->where('tenant_id', $tenantId)],
        ]));

        return Excel::download(new StokMenipisExport($tenantId, $filters), 'LaporanStokMenipis.xlsx');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function mutationQuery(int $tenantId, array $filters, Carbon $dateFrom, Carbon $dateTo): \Illuminate\Database\Query\Builder
    {
        return DB::table('stock_mutations as sm')
            ->join('items as i', 'i.id', '=', 'sm.item_id')
            ->join('outlets as o', 'o.id', '=', 'sm.outlet_id')
            ->join('units as u', 'u.id', '=', 'sm.unit_id')
            ->where('sm.tenant_id', $tenantId)
            ->whereBetween('sm.performed_at', [$dateFrom, $dateTo])
            ->when($filters['outlet_id'] ?? null, fn ($query, $outletId) => $query->where('sm.outlet_id', $outletId))
            ->when($filters['outlet_ids'] ?? null, fn ($query, $ids) => $query->whereIn('sm.outlet_id', $ids))
            ->when($filters['item_id'] ?? null, fn ($query, $itemId) => $query->where('sm.item_id', $itemId))
            ->when($filters['mutation_type'] ?? null, fn ($query, $type) => $query->where('sm.mutation_type', $type))
            ->when($filters['q'] ?? null, function ($query, $search): void {
                $like = "%{$search}%";
                $query->where(function ($inner) use ($like): void {
                    $inner->where('i.name', 'like', $like)
                        ->orWhere('i.canonical_sku', 'like', $like);
                });
            });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function spoilQuery(int $tenantId, array $filters, Carbon $dateFrom, Carbon $dateTo): \Illuminate\Database\Query\Builder
    {
        // LEFT JOIN items/menus/units -- spoil bisa untuk bahan baku
        // (item_id) ATAU menu (menu_id); INNER JOIN ke items dulu diam-diam
        // membuang semua baris spoil menu dari laporan & total.
        return DB::table('spoil_wastes as sw')
            ->leftJoin('items as i', 'i.id', '=', 'sw.item_id')
            ->leftJoin('menus as m', 'm.id', '=', 'sw.menu_id')
            ->join('outlets as o', 'o.id', '=', 'sw.outlet_id')
            ->leftJoin('departments as d', 'd.id', '=', 'sw.department_id')
            ->leftJoin('units as u', 'u.id', '=', 'sw.unit_id')
            ->where('sw.tenant_id', $tenantId)
            ->whereBetween('sw.recorded_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->when($filters['outlet_id'] ?? null, fn ($query, $outletId) => $query->where('sw.outlet_id', $outletId))
            ->when($filters['department_id'] ?? null, fn ($query, $departmentId) => $query->where('sw.department_id', $departmentId));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function receivingQuery(int $tenantId, array $filters, Carbon $dateFrom, Carbon $dateTo): \Illuminate\Database\Query\Builder
    {
        return DB::table('goods_receipts as gr')
            ->join('goods_receipt_items as gri', 'gri.goods_receipt_id', '=', 'gr.id')
            ->join('items as i', 'i.id', '=', 'gri.item_id')
            ->join('outlets as o', 'o.id', '=', 'gr.outlet_id')
            ->join('units as u', 'u.id', '=', 'gri.unit_id')
            ->where('gr.tenant_id', $tenantId)
            ->whereBetween('gr.receipt_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->when($filters['outlet_id'] ?? null, fn ($query, $outletId) => $query->where('gr.outlet_id', $outletId))
            ->when($filters['outlet_ids'] ?? null, fn ($query, $ids) => $query->whereIn('gr.outlet_id', $ids))
            ->when($filters['source'] ?? null, fn ($query, $source) => $query->where('gr.source', $source));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateMutationFilters(Request $request, int $tenantId): array
    {
        return $request->validate([
            'outlet_id' => ['nullable', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('tenant_id', $tenantId)],
            'mutation_type' => ['nullable', 'string', Rule::in(array_keys($this->mutationTypes()))],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSpoilFilters(Request $request, int $tenantId): array
    {
        return $request->validate([
            'outlet_id' => ['nullable', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenantId)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateReceivingFilters(Request $request, int $tenantId): array
    {
        return $request->validate([
            'outlet_id' => ['nullable', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'source' => ['nullable', 'string', Rule::in(array_keys($this->receivingSources()))],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    private function dateRange(array $filters): array
    {
        $dateFrom = isset($filters['date_from'])
            ? Carbon::parse($filters['date_from'])->startOfDay()
            : Carbon::now()->startOfMonth();

        $dateTo = isset($filters['date_to'])
            ? Carbon::parse($filters['date_to'])->endOfDay()
            : Carbon::now()->endOfDay();

        return [$dateFrom, $dateTo];
    }

    private function tenantId(Request $request): int
    {
        $tenantId = $request->user()?->tenant_id;
        abort_unless($tenantId, 403);

        return (int) $tenantId;
    }

    /**
     * Laporan Mutasi/Spoil/Penerimaan/Stok Menipis dulu cuma memfilter
     * tenant_id — outlet_id diperlakukan murni sebagai dropdown pilihan
     * bebas, jadi siapapun yang punya view_reports (bukan cuma
     * view_all_reports) bisa lihat/export data outlet MANAPUN di tenant
     * itu lewat query string, bukan cuma outlet sendiri. Paksa outlet_id
     * ke outlet user kalau user terikat 1 outlet dan tidak punya
     * view_all_reports — menimpa apapun yang dikirim di request, bukan
     * cuma default saat kosong.
     *
     * Lanjutan akses multi-outlet (lihat commit c95ac47 untuk Opname):
     * user yang punya BANYAK outlet (lewat accessibleOutletIds()) TIDAK
     * dipaksa ke 1 outlet seperti user single-outlet -- laporan beda
     * kebutuhan UX dari PO/Opname (biasanya mau lihat GABUNGAN semua
     * outlet miliknya sekaligus, bukan pilih 1), jadi query string
     * outlet_id yang di luar daftar miliknya DIABAIKAN (bukan 403 --
     * ini laporan baca-saja) dan filter jatuh ke outlet_ids (whereIn)
     * supaya hasilnya tetap gabungan outlet-outlet miliknya sendiri,
     * bukan 1 outlet asal/pertama atau seluruh tenant.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function enforceOutletScope(Request $request, array $filters): array
    {
        $user = $request->user();

        if (! $user || $user->can('view_all_reports')) {
            return $filters;
        }

        $outletIds = $user->accessibleOutletIds();

        if ($outletIds === []) {
            return $filters;
        }

        if (count($outletIds) === 1) {
            $filters['outlet_id'] = $outletIds[0];

            return $filters;
        }

        $requestedOutletId = $filters['outlet_id'] ?? null;

        if ($requestedOutletId && in_array((int) $requestedOutletId, $outletIds, true)) {
            return $filters;
        }

        unset($filters['outlet_id']);
        $filters['outlet_ids'] = $outletIds;

        return $filters;
    }

    /**
     * Khusus laporan Spoil & Waste -- menggantikan enforceOutletScope() di
     * 2 method ini (bukan ditumpuk), supaya outlet DAN departemen tunduk ke
     * aturan yang sama: HANYA SUPER_ADMIN (role resmi) boleh lintas
     * outlet/departemen. STAFF_SERVICE/STAFF_GUDANG punya permission
     * `view_reports` (beda dari STAFF_BAR/KITCHEN), jadi bisa mencapai
     * halaman ini -- dan PIC_OUTLET/MANAGER_AREA yang tidak terikat
     * departemen (department_id null) sekarang fail closed juga (bukan
     * lagi "lihat semua departemen di outletnya"), konsisten dengan
     * SpoilWasteController. Filter dari query string DIABAIKAN untuk
     * non-superadmin, apa pun yang dikirim.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function enforceSpoilScope(Request $request, array $filters): array
    {
        if ($this->isSuperAdmin($request)) {
            return $filters;
        }

        // hasValidSpoilScope() bukan cuma cek outlet_id/department_id
        // tidak null -- juga memverifikasi outlet & departemen itu benar
        // nyata ada dan milik tenant yang sama dengan user (lihat
        // EnforcesSuperAdminScope). spoilQuery()/spoilReport()/exportSpoil()
        // SELALU memfilter tenant_id dari $this->tenantId($request) duluan
        // juga -- jadi laporan ini tidak bisa lintas tenant sekalipun
        // outlet_id/department_id di bawah ini dipalsukan.
        if (! $this->hasValidSpoilScope($request)) {
            // fail closed -- tidak ada scope yang sah, jangan tampilkan
            // apa pun (bukan 403 di sini karena ini laporan, bukan aksi
            // langsung ke 1 record -- biarkan halaman render dengan 0 baris).
            $filters['outlet_id'] = -1;
            $filters['department_id'] = -1;

            return $filters;
        }

        $user = $request->user();
        $filters['outlet_id'] = (int) $this->effectiveSpoilOutletId($request);
        $filters['department_id'] = (int) $user->department_id;

        return $filters;
    }

    /**
     * Agregat per item dari SATU ATAU BANYAK outlet sekaligus: memilih
     * brand tanpa memilih outlet berarti $outletIds berisi seluruh
     * outlet brand itu yang boleh diakses user, dan saldo/masuk/keluar/
     * spoil/grid harian adalah gabungan semuanya (bukan outlet pertama
     * saja dan bukan kosong).
     *
     * @param  list<int>  $outletIds
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function kartuStokSummaryQuery(int $tenantId, array $outletIds, Carbon $dateFrom, Carbon $dateTo, ?string $search): \Illuminate\Support\Collection
    {
        $rows = DB::table('items as i')
            ->leftJoin('units as u', 'u.id', '=', 'i.inventory_unit_id')
            ->leftJoin('item_categories as ic', 'ic.id', '=', 'i.item_category_id')
            ->leftJoin('stock_mutations as sm', function ($join) use ($tenantId, $outletIds): void {
                $join->on('sm.item_id', '=', 'i.id')
                    ->where('sm.tenant_id', $tenantId)
                    ->whereIn('sm.outlet_id', $outletIds);
            })
            ->where('i.tenant_id', $tenantId)
            ->where('i.is_active', true)
            ->when($search, fn ($q) => $q->where(function ($q) use ($search): void {
                $q->where('i.name', 'like', "%{$search}%")->orWhere('i.canonical_sku', 'like', "%{$search}%");
            }))
            ->selectRaw('
                i.id as item_id,
                i.name as item_name,
                i.canonical_sku,
                u.abbreviation as unit,
                COALESCE(ic.name, \'Tanpa Kategori\') as category_name,
                COALESCE(SUM(CASE WHEN sm.performed_at < ? THEN sm.qty_change ELSE 0 END), 0) as saldo_awal,
                COALESCE(SUM(CASE WHEN sm.performed_at BETWEEN ? AND ? AND sm.qty_change > 0 THEN sm.qty_change ELSE 0 END), 0) as total_masuk,
                COALESCE(SUM(CASE WHEN sm.performed_at BETWEEN ? AND ? AND sm.qty_change < 0 AND sm.mutation_type <> ? THEN sm.qty_change ELSE 0 END), 0) as total_keluar,
                COALESCE(SUM(CASE WHEN sm.performed_at BETWEEN ? AND ? AND sm.mutation_type = ? THEN sm.qty_change ELSE 0 END), 0) as total_spoil,
                COUNT(CASE WHEN sm.performed_at BETWEEN ? AND ? THEN sm.id END) as jumlah_transaksi
            ', [
                $dateFrom,
                $dateFrom, $dateTo,
                $dateFrom, $dateTo, StockMutation::TYPE_SPOIL_WASTE,
                $dateFrom, $dateTo, StockMutation::TYPE_SPOIL_WASTE,
                $dateFrom, $dateTo,
            ])
            ->groupBy('i.id', 'i.name', 'i.canonical_sku', 'u.abbreviation', 'ic.name')
            ->havingRaw('saldo_awal <> 0 OR total_masuk <> 0 OR total_keluar <> 0 OR total_spoil <> 0')
            ->orderBy('i.name')
            ->get();

        if ($rows->isEmpty()) {
            return $rows;
        }

        // Rincian harian per item (grid IN/OUT/SPOIL/BAL per tanggal di
        // halaman Ringkasan) -- query terpisah dari agregat di atas supaya
        // total_masuk/total_keluar/total_spoil/saldo_akhir (dipakai mobile
        // card + stat cards + export) tetap dihitung dari query yang sudah
        // lama terbukti benar, tidak ikut berubah.
        $dailyByItem = DB::table('stock_mutations as sm')
            ->where('sm.tenant_id', $tenantId)
            ->whereIn('sm.outlet_id', $outletIds)
            ->whereIn('sm.item_id', $rows->pluck('item_id')->all())
            ->whereBetween('sm.performed_at', [$dateFrom, $dateTo])
            ->selectRaw('
                sm.item_id,
                DATE(sm.performed_at) as d,
                COALESCE(SUM(CASE WHEN sm.qty_change > 0 THEN sm.qty_change ELSE 0 END), 0) as day_in,
                COALESCE(SUM(CASE WHEN sm.qty_change < 0 AND sm.mutation_type <> ? THEN sm.qty_change ELSE 0 END), 0) as day_out,
                COALESCE(SUM(CASE WHEN sm.mutation_type = ? THEN sm.qty_change ELSE 0 END), 0) as day_spoil
            ', [StockMutation::TYPE_SPOIL_WASTE, StockMutation::TYPE_SPOIL_WASTE])
            ->groupBy('sm.item_id', 'd')
            ->get()
            ->groupBy('item_id');

        $dateList = [];
        for ($d = $dateFrom->copy()->startOfDay(); $d->lte($dateTo); $d->addDay()) {
            $dateList[] = $d->copy();
        }

        return $rows->map(function ($row) use ($dailyByItem, $dateList) {
            $row->saldo_akhir = bcadd(bcadd(bcadd((string) $row->saldo_awal, (string) $row->total_masuk, 6), (string) $row->total_keluar, 6), (string) $row->total_spoil, 6);

            $byDate = ($dailyByItem->get($row->item_id) ?? collect())->keyBy('d');
            $running = (string) $row->saldo_awal;
            $row->days = [];

            foreach ($dateList as $date) {
                $key = $date->toDateString();
                $dayRow = $byDate->get($key);

                $in = $dayRow ? (string) $dayRow->day_in : '0';
                $out = $dayRow ? (string) $dayRow->day_out : '0';
                $spoil = $dayRow ? (string) $dayRow->day_spoil : '0';

                $running = bcadd(bcadd(bcadd($running, $in, 6), $out, 6), $spoil, 6);

                $row->days[] = [
                    'date' => $key,
                    'label' => $date->translatedFormat('D, d/m'),
                    'in' => $in,
                    'out' => $out,
                    'spoil' => $spoil,
                    'bal' => $running,
                ];
            }

            return $row;
        });
    }

    /**
     * Kartu 1 item dari satu atau banyak outlet (gabungan satu brand
     * bila brand dipilih tanpa outlet); tiap mutasi membawa nama
     * outletnya supaya asal datanya tetap jelas.
     *
     * @param  list<int>  $outletIds
     * @return array{saldo_awal: string, saldo_akhir: string, mutations: \Illuminate\Support\Collection<int, object>}
     */
    private function kartuStokCard(int $tenantId, array $outletIds, int $itemId, Carbon $dateFrom, Carbon $dateTo): array
    {
        $saldoAwal = (string) (DB::table('stock_mutations')
            ->where('tenant_id', $tenantId)
            ->whereIn('outlet_id', $outletIds)
            ->where('item_id', $itemId)
            ->where('performed_at', '<', $dateFrom)
            ->sum('qty_change') ?: '0.000000');

        $mutations = DB::table('stock_mutations as sm')
            ->leftJoin('outlets as o', 'o.id', '=', 'sm.outlet_id')
            ->where('sm.tenant_id', $tenantId)
            ->whereIn('sm.outlet_id', $outletIds)
            ->where('sm.item_id', $itemId)
            ->whereBetween('sm.performed_at', [$dateFrom, $dateTo])
            ->orderBy('sm.performed_at')
            ->orderBy('sm.id')
            ->select(['sm.performed_at', 'sm.mutation_type', 'sm.stock_target', 'sm.qty_change', 'sm.reference_type', 'sm.reference_id', 'sm.notes', 'o.name as outlet_name'])
            ->get();

        $running = $saldoAwal;
        $mutations = $mutations->map(function ($row) use (&$running) {
            $running = bcadd($running, (string) $row->qty_change, 6);
            $row->saldo_berjalan = $running;
            $row->mutation_type_label = $this->allMutationTypeLabels()[$row->mutation_type] ?? $row->mutation_type;

            return $row;
        });

        $totalSpoil = $mutations->where('mutation_type', StockMutation::TYPE_SPOIL_WASTE)->sum('qty_change');

        return [
            'saldo_awal' => $saldoAwal,
            'saldo_akhir' => $running,
            'total_spoil' => (string) $totalSpoil,
            'mutations' => $mutations,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function allMutationTypeLabels(): array
    {
        return $this->mutationTypes() + [
            StockMutation::TYPE_TRANSFER_OUT => 'Transfer Keluar',
            StockMutation::TYPE_TRANSFER_IN => 'Transfer Masuk',
            StockMutation::TYPE_POS_SALE => 'Penjualan POS',
        ];
    }

    private function outlets(int $tenantId): \Illuminate\Database\Eloquent\Collection
    {
        return Outlet::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'ACTIVE')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateKartuStokFilters(Request $request, int $tenantId, bool $withSearch): array
    {
        $rules = [
            'brand_id'  => ['nullable', 'integer', Rule::exists('brands', 'id')->where('tenant_id', $tenantId)],
            'outlet_id' => ['nullable', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'date_from' => ['nullable', 'date'],
            'date_to'   => ['nullable', 'date'],
        ];

        if ($withSearch) {
            $rules['q'] = ['nullable', 'string', 'max:255'];
        }

        return $request->validate($rules);
    }

    /**
     * Resolusi filter Brand + Outlet Kartu Stok (ringkasan, detail, dan
     * kedua export-nya memakai resolusi yang sama persis):
     *
     * - Brand saja, tanpa outlet: gabungan SELURUH outlet brand itu
     *   yang boleh diakses user -- bukan kosong, bukan outlet pertama.
     * - Brand + outlet di dalam brand itu: outlet itu saja.
     * - Brand + outlet di luar brand itu: outlet direset (dropdown
     *   kembali ke "Semua outlet") dan datanya gabungan brand terpilih,
     *   tidak diam-diam menampilkan outlet yang salah.
     * - Tanpa brand dan tanpa outlet: perilaku lama, outlet pertama
     *   yang boleh diakses user.
     * - Brand di luar akses user (tidak ada outlet miliknya di brand
     *   itu) diabaikan aman: filter brand direset, data tidak bocor.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: array<string, mixed>, 1: \Illuminate\Support\Collection<int, object>, 2: \Illuminate\Database\Eloquent\Collection<int, Outlet>, 3: list<int>}
     */
    private function resolveKartuStokScope(Request $request, int $tenantId, array $filters): array
    {
        $accessibleOutlets = $this->kartuStokOutlets($request, $tenantId);

        $brands = DB::table('brands')
            ->where('tenant_id', $tenantId)
            ->where('status', 'ACTIVE')
            ->whereIn('id', $accessibleOutlets->pluck('brand_id')->filter()->unique()->all())
            ->orderBy('name')
            ->get(['id', 'name']);

        $brandId = isset($filters['brand_id']) ? (int) $filters['brand_id'] : null;

        if ($brandId !== null && ! $brands->contains('id', $brandId)) {
            $brandId = null;
            unset($filters['brand_id']);
        }

        $outlets = $brandId === null
            ? $accessibleOutlets
            : $accessibleOutlets->where('brand_id', $brandId)->values();

        $requestedOutletId = isset($filters['outlet_id']) ? (int) $filters['outlet_id'] : null;

        if ($requestedOutletId !== null && $outlets->contains('id', $requestedOutletId)) {
            $filters['outlet_id'] = $requestedOutletId;
            $outletIds = [$requestedOutletId];
        } elseif ($brandId !== null) {
            // Brand tanpa outlet (atau outlet kiriman di luar brand):
            // gabungan seluruh outlet brand ini.
            $filters['outlet_id'] = null;
            $outletIds = $outlets->pluck('id')->map(fn ($id): int => (int) $id)->all();
        } else {
            $filters['outlet_id'] = $outlets->first()?->id;
            $outletIds = $filters['outlet_id'] ? [(int) $filters['outlet_id']] : [];
        }

        return [$filters, $brands, $outlets, $outletIds];
    }

    /**
     * Khusus Kartu Stok (Ringkasan & Detail) -- beda dari outlets() biasa,
     * method ini dipakai sebagai SUMBER fallback outlet_id default (bukan
     * cuma isi dropdown), jadi HARUS dibatasi ke outlet milik user kalau
     * dia bukan view_all_reports -- kalau tidak, user multi-outlet bisa
     * jatuh ke outlet TENANT PERTAMA (bukan miliknya) saat belum pilih
     * outlet_id eksplisit. Daftar ini juga sumber brand yang boleh
     * dipilih di filter Kartu Stok dan batas gabungan outlet satu
     * brand (lihat resolveKartuStokScope()).
     */
    private function kartuStokOutlets(Request $request, int $tenantId): \Illuminate\Database\Eloquent\Collection
    {
        $user = $request->user();

        if ($user?->can('view_all_reports')) {
            return $this->outlets($tenantId);
        }

        $outletIds = $user?->accessibleOutletIds() ?? [];

        if ($outletIds === []) {
            return $this->outlets($tenantId);
        }

        return Outlet::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'ACTIVE')
            ->whereIn('id', $outletIds)
            ->orderBy('name')
            ->get();
    }

    private function items(int $tenantId): \Illuminate\Database\Eloquent\Collection
    {
        return Item::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'canonical_sku', 'name']);
    }

    /**
     * @return array<string, string>
     */
    private function mutationTypes(): array
    {
        return [
            StockMutation::TYPE_OPEN_STOCK => 'Open Stock',
            StockMutation::TYPE_GOODS_RECEIVE => 'Goods Receive',
            StockMutation::TYPE_PO_RECEIVE => 'PO Receive',
            StockMutation::TYPE_SPOIL_WASTE => 'Spoil Waste',
            StockMutation::TYPE_DAILY_OPNAME_ADJ => 'Daily Opname Adj',
            StockMutation::TYPE_MONTHLY_OPNAME_ADJ => 'Monthly Opname Adj',
            StockMutation::TYPE_VOID_REVERSAL => 'Void Reversal',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function receivingSources(): array
    {
        return [
            'OCIA_PO' => 'Kopi OCIA',
            'WIP_CENTRAL_KITCHEN' => 'WIP Central Kitchen',
            'PURCHASING_DRYGOOD' => 'Drygood Purchasing',
            'SUPPLIER_LUAR' => 'Supplier Luar',
            'PENYESUAIAN_HISTORIS' => 'Penyesuaian Historis',
        ];
    }
}
