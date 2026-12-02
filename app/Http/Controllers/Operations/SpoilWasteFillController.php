<?php

namespace App\Http\Controllers\Operations;

use App\Exports\Templates\SpoilWasteFillTemplate;
use App\Http\Controllers\Concerns\EnforcesSuperAdminScope;
use App\Http\Controllers\Controller;
use App\Imports\SpoilWasteFillWorkbook;
use App\Modules\Core\Models\Brand;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Services\SpoilWasteFillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Isi Massal Spoil & Waste versi bulanan (lihat SpoilWasteFillService).
 *
 * Lingkup per akun:
 * - Super Admin: semua outlet & departemen tenant.
 * - Role atas (izin view_all_spoil): outlet yang ditugaskan ke akunnya
 *   (akses global kalau tidak ada outlet sama sekali), departemen mana pun.
 * - Staff: outlet yang ditugaskan, departemen akunnya sendiri.
 * Outlet/departemen sebuah file dibaca dari file itu sendiri saat upload,
 * lalu dicek lagi terhadap lingkup ini -- jadi tidak bergantung pada
 * "outlet aktif" di session (tidak ada lagi lompatan ke Pilih Outlet).
 */
class SpoilWasteFillController extends Controller
{
    use EnforcesSuperAdminScope;

    public function __construct(private readonly SpoilWasteFillService $fillService)
    {
    }

    public function page(Request $request): View
    {
        $tenantId = $this->tenantId($request);
        $outlets = $this->allowedOutlets($request, $tenantId);
        $departments = $this->allowedDepartments($request, $tenantId);

        abort_if($outlets->isEmpty(), 403, 'Akun Anda belum ditetapkan ke outlet, jadi belum bisa mencatat spoil. Hubungi Super Admin.');
        abort_if($departments->isEmpty(), 403, 'Akun Anda belum punya Departemen, jadi belum bisa mencatat spoil. Minta Super Admin mengisi Departemen akun Anda di Manajemen User.');

        $brands = $this->isUpperRole($request)
            ? Brand::query()->where('tenant_id', $tenantId)
                ->whereIn('id', $outlets->pluck('brand_id')->filter()->unique())
                ->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('operations.spoil-wastes.fill', [
            'outlets' => $outlets,
            'departments' => $departments,
            'brands' => $brands,
            'autoApprove' => $this->autoApprove($request),
        ]);
    }

    public function template(Request $request): BinaryFileResponse
    {
        $tenantId = $this->tenantId($request);
        $validated = $request->validate([
            'outlet_id' => ['required', 'integer'],
            'department_id' => ['required', 'integer'],
            'month' => ['required', 'date_format:Y-m'],
        ]);

        [$outlet, $department] = $this->resolveScope($request, $tenantId, (int) $validated['outlet_id'], (int) $validated['department_id']);

        return Excel::download(
            $this->buildTemplate($tenantId, $outlet, $department, $validated['month']),
            SpoilWasteFillTemplate::fileName($outlet->name, $department->name, $validated['month'])
        );
    }

    /**
     * 1 ZIP berisi 1 file per outlet x departemen untuk 1 brand -- bukan 1
     * file banyak sheet: file per outlet tetap ringan dibuka & bisa
     * dibagikan ke masing-masing outlet.
     */
    public function brandZip(Request $request): BinaryFileResponse
    {
        abort_unless($this->isUpperRole($request), 403);

        $tenantId = $this->tenantId($request);
        $validated = $request->validate([
            'brand_id' => ['required', 'integer', Rule::exists('brands', 'id')->where('tenant_id', $tenantId)],
            'department_id' => ['nullable', 'integer'],
            'month' => ['required', 'date_format:Y-m'],
        ]);

        $outlets = $this->allowedOutlets($request, $tenantId)->where('brand_id', (int) $validated['brand_id'])->values();
        $departments = $this->allowedDepartments($request, $tenantId)
            ->when(! empty($validated['department_id']), fn ($c) => $c->where('id', (int) $validated['department_id']))
            ->values();

        abort_if($outlets->isEmpty() || $departments->isEmpty(), 422, 'Tidak ada outlet/departemen untuk brand ini.');

        @set_time_limit(600);

        $zipPath = tempnam(sys_get_temp_dir(), 'spoilzip');
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $added = 0;

        foreach ($outlets as $outlet) {
            foreach ($departments as $department) {
                // Departemen tanpa satu pun bahan baku di outlet itu dilewati.
                if ($this->fillService->eligibleItems($tenantId, (int) $outlet->id, (int) $department->id)->isEmpty()) {
                    continue;
                }

                $zip->addFromString(
                    SpoilWasteFillTemplate::fileName($outlet->name, $department->name, $validated['month']),
                    Excel::raw($this->buildTemplate($tenantId, $outlet, $department, $validated['month']), ExcelWriter::XLSX)
                );
                $added++;
            }
        }

        $zip->close();

        abort_if($added === 0, 422, 'Tidak ada bahan baku terdaftar untuk outlet/departemen brand ini.');

        $brandName = trim(preg_replace('/[^A-Za-z0-9]+/', '-', (string) Brand::query()->whereKey($validated['brand_id'])->value('name')), '-');

        return response()->download($zipPath, "Spoil-{$brandName}-{$validated['month']}.zip", ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /**
     * 1 file per request (browser mengirim file satu per satu) -- supaya
     * upload belasan file tidak kena batas waktu 1 request.
     */
    public function preview(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        $path = $validated['file']->store("tmp-imports/{$tenantId}/{$request->user()->id}", 'local');
        $workbook = SpoilWasteFillWorkbook::read(Storage::disk('local')->path($path));

        if ($workbook->formatError !== null) {
            Storage::disk('local')->delete($path);

            return response()->json(['message' => $workbook->formatError], 422);
        }

        if ((int) $workbook->meta['tenant_id'] !== $tenantId) {
            Storage::disk('local')->delete($path);

            return response()->json(['message' => 'File ini bukan milik perusahaan Anda.'], 422);
        }

        $scopeError = $this->scopeError($request, $tenantId, (int) $workbook->meta['outlet_id'], (int) $workbook->meta['department_id']);
        if ($scopeError !== null) {
            Storage::disk('local')->delete($path);

            return response()->json(['message' => $scopeError], 403);
        }

        [$outlet, $department] = $this->resolveScope($request, $tenantId, (int) $workbook->meta['outlet_id'], (int) $workbook->meta['department_id']);
        $result = $this->fillService->preview($workbook->parsed(), $tenantId, (int) $outlet->id, (int) $department->id, $workbook->meta['month']);

        $token = (string) Str::uuid();
        Cache::put("spoil-fill-upload:{$token}", [
            'tenant_id' => $tenantId,
            'user_id' => (int) $request->user()->id,
            'path' => $path,
        ], now()->addHours(2));

        return response()->json([
            'token' => $token,
            'outlet' => $outlet->name,
            'department' => $department->name,
            'month' => SpoilWasteFillTemplate::monthLabel($workbook->meta['month']),
            'counts' => $result['counts'],
            'errors' => array_slice($result['errors'], 0, 50),
            'changes' => array_values(array_map(fn ($c) => [
                'date' => $c['date'],
                'name' => $c['name'],
                'qty' => $c['qty_display'],
                'status' => $c['status'],
            ], array_slice(array_filter($result['cells'], fn ($c) => $c['status'] !== SpoilWasteFillService::STATUS_UNCHANGED), 0, 200))),
        ]);
    }

    public function apply(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $validated = $request->validate(['token' => ['required', 'string']]);

        $cacheKey = "spoil-fill-upload:{$validated['token']}";
        $stored = Cache::get($cacheKey);

        abort_if(
            ! $stored || (int) $stored['tenant_id'] !== $tenantId || (int) $stored['user_id'] !== (int) $request->user()->id,
            422,
            'Token tidak valid atau sudah kedaluwarsa -- silakan upload ulang filenya.'
        );

        Cache::forget($cacheKey);
        @set_time_limit(300);

        $fullPath = Storage::disk('local')->path($stored['path']);
        $workbook = SpoilWasteFillWorkbook::read($fullPath);
        Storage::disk('local')->delete($stored['path']);

        abort_if($workbook->formatError !== null, 422, (string) $workbook->formatError);

        // Lingkup dicek ULANG (bisa berubah sejak preview) dan isi dihitung
        // ulang dari kondisi data terkini -- browser tidak mengirim isi sel.
        [$outlet, $department] = $this->resolveScope($request, $tenantId, (int) $workbook->meta['outlet_id'], (int) $workbook->meta['department_id']);
        $preview = $this->fillService->preview($workbook->parsed(), $tenantId, (int) $outlet->id, (int) $department->id, $workbook->meta['month']);

        $autoApprove = $this->autoApprove($request);
        $result = $this->fillService->apply($preview['cells'], $tenantId, (int) $outlet->id, (int) $department->id, (int) $request->user()->id, $autoApprove);

        return response()->json($result + ['auto_approved' => $autoApprove]);
    }

    private function buildTemplate(int $tenantId, Outlet $outlet, Department $department, string $month): SpoilWasteFillTemplate
    {
        return new SpoilWasteFillTemplate(
            $tenantId,
            (int) $outlet->id,
            $outlet->name,
            (int) $department->id,
            $department->name,
            $month,
            $this->fillService->templateRows($tenantId, (int) $outlet->id, (int) $department->id, $month),
        );
    }

    /**
     * @return array{0: Outlet, 1: Department}
     */
    private function resolveScope(Request $request, int $tenantId, int $outletId, int $departmentId): array
    {
        $error = $this->scopeError($request, $tenantId, $outletId, $departmentId);
        abort_if($error !== null, 403, (string) $error);

        return [
            $this->allowedOutlets($request, $tenantId)->firstWhere('id', $outletId),
            $this->allowedDepartments($request, $tenantId)->firstWhere('id', $departmentId),
        ];
    }

    private function scopeError(Request $request, int $tenantId, int $outletId, int $departmentId): ?string
    {
        $outlet = $this->allowedOutlets($request, $tenantId)->firstWhere('id', $outletId);
        $department = $this->allowedDepartments($request, $tenantId)->firstWhere('id', $departmentId);

        if (! $outlet) {
            return 'File ini untuk outlet yang tidak ditugaskan ke akun Anda.';
        }

        if (! $department) {
            return 'File ini untuk departemen lain -- akun Anda hanya bisa mengisi departemen sendiri.';
        }

        return null;
    }

    /**
     * @return Collection<int, Outlet>
     */
    private function allowedOutlets(Request $request, int $tenantId): Collection
    {
        $user = $request->user();
        $query = Outlet::query()->where('tenant_id', $tenantId)->where('status', 'ACTIVE')->orderBy('name');

        if ($this->isSuperAdmin($request)) {
            return $query->get();
        }

        $ids = $user->accessibleOutletIds();

        if ($ids === []) {
            return $this->picksSpoilDepartment($request) ? $query->get() : collect();
        }

        return $query->whereIn('id', $ids)->get();
    }

    /**
     * @return Collection<int, Department>
     */
    private function allowedDepartments(Request $request, int $tenantId): Collection
    {
        $query = Department::query()->where('tenant_id', $tenantId)->where('status', 'ACTIVE')->orderBy('name');

        if ($this->isUpperRole($request)) {
            return $query->get();
        }

        $departmentId = $request->user()->department_id;

        return $departmentId ? $query->whereKey($departmentId)->get() : collect();
    }

    private function isUpperRole(Request $request): bool
    {
        return $this->isSuperAdmin($request) || $this->picksSpoilDepartment($request);
    }

    /**
     * Role atas yang juga berhak approve -> hasil upload langsung
     * Disetujui. Staff -> Menunggu Approve.
     */
    private function autoApprove(Request $request): bool
    {
        return $this->isSuperAdmin($request)
            || ($this->picksSpoilDepartment($request) && $request->user()->can('approve_spoil'));
    }

    private function tenantId(Request $request): int
    {
        $tenantId = $request->user()?->tenant_id;

        abort_unless($tenantId, 403, 'Tenant belum terpasang pada user.');

        return (int) $tenantId;
    }
}
