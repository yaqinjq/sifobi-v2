<?php

namespace App\Exports\Templates;

use App\Support\Excel\CategoryDividerWriter;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template Excel Opname Bulanan: baris = item, kolom = 4 sub-kolom
 * (IN|OUT|SPOIL|BAL) per tanggal di bulan terpilih -- persis form kertas
 * harian yang dipakai outlet (lihat OpnameMonthlyImport untuk makna tiap
 * sub-kolom). Konteks outlet/departemen/bulan ditulis di sel A1, sheet
 * PETUNJUK & sheet META tersembunyi (dicocokkan saat upload, 2026-12).
 *
 * HANYA BALANCE yang menyentuh ledger stok (lewat OpnameService::updateItem()
 * di processDate()) -- IN/OUT/SPOIL murni arsip laporan outlet
 * (opname_items.reported_in_qty/out_qty/spoil_qty), tidak pernah membentuk
 * mutasi stok apa pun (lihat Context di dokumen plan untuk alasannya: makna
 * "OUT" beda-beda tergantung baris lokasi, akan ambigu kalau dipaksa jadi 1
 * jenis mutasi).
 *
 * Urutan baris memakai Item::formSortKey() -- SAMA PERSIS dengan urutan
 * "Sesuai Form" di tampilan Opname harian. Kategori sebagai baris pemisah.
 */
class OpnameMonthlyImportTemplate implements WithMultipleSheets
{
    /**
     * @param  Collection<int, \App\Modules\Inventory\Models\Item>  $items
     * @param  list<string>  $dates  Y-m-d
     * @param  array<string, array{in: ?float, out: ?float, spoil: ?float, balance_whole: ?float, balance_loose: ?float}>  $prefill  key "{item_id}|{date}"
     */
    /**
     * @param  array{outlet_id: int, outlet: string, department_id: int, department: string, month: string}|null  $context
     *     (2026-12) outlet/departemen/bulan ditulis di file + sheet META
     *     tersembunyi; saat upload dicocokkan dengan pilihan di form supaya
     *     file outlet A tidak bisa masuk ke outlet B karena salah pilih.
     */
    public function __construct(
        private readonly Collection $items,
        private readonly array $dates,
        private readonly ?int $departmentId,
        private readonly array $prefill = [],
        private readonly ?array $context = null,
    ) {
    }

    public function sheets(): array
    {
        $sheets = [
            new OpnameMonthlyTemplateSheet($this->items, $this->dates, $this->departmentId, $this->prefill, $this->contextLabel()),
            new OpnameMonthlyInstructionSheet($this->contextLabel()),
        ];

        if ($this->context !== null) {
            $sheets[] = new HiddenMetaSheet([
                ['format', 'SIFOBI_OPNAME_MONTHLY'],
                ['outlet_id', $this->context['outlet_id']],
                ['department_id', $this->context['department_id']],
                ['month', $this->context['month']],
                ['outlet', $this->context['outlet']],
                ['departemen', $this->context['department']],
            ]);
        }

        return $sheets;
    }

    private function contextLabel(): ?string
    {
        if ($this->context === null) {
            return null;
        }

        $month = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $this->context['month'].'-01')->locale('id')->translatedFormat('F Y');

        return "{$this->context['outlet']} / {$this->context['department']} / {$month}";
    }
}

class OpnameMonthlyTemplateSheet implements FromArray, ShouldAutoSize, WithEvents, WithStyles, WithTitle
{
    /**
     * BAL dipecah UTUH | ECER (2026-11-28): dulu 1 kolom BAL ditafsirkan
     * pakai "Satuan Hitung" baris itu, dan tim operasional sering salah
     * mengisi angka ecer di kolom utuh (atau sebaliknya). Sekarang tiap
     * satuan punya kolomnya sendiri + nama satuannya tertulis di baris item.
     */
    private const SUB_LABELS = ['IN', 'OUT', 'SPOIL', 'BAL UTUH', 'BAL ECER'];

    private const FIXED_LABELS = ['Item', 'SKU', 'Satuan Utuh', 'Satuan Ecer'];

    /** @var list<int> baris (1-indexed) tempat kategori ditulis -- diisi array(), dibaca registerEvents() */
    private array $categoryRows = [];

    /**
     * @param  Collection<int, \App\Modules\Inventory\Models\Item>  $items
     * @param  list<string>  $dates
     * @param  array<string, array{in: ?float, out: ?float, spoil: ?float, balance_whole: ?float, balance_loose: ?float}>  $prefill
     */
    public function __construct(
        private readonly Collection $items,
        private readonly array $dates,
        private readonly ?int $departmentId,
        private readonly array $prefill = [],
        private readonly ?string $contextLabel = null,
    ) {
    }

    public function array(): array
    {
        $sorted = $this->items->sortBy(fn ($item) => $item->formSortKey($this->departmentId));
        $grouped = $sorted->groupBy(fn ($item) => $item->categoryForDepartment($this->departmentId)?->name ?: 'Lainnya');

        // Row 1: label tanggal (ditulis sama persis ke 4 sub-kolomnya --
        // akan di-merge horizontal di registerEvents() -- supaya importer
        // tetap bisa baca tanggalnya biarpun visual sudah merged).
        // Row 2: label sub-kolom IN/OUT/SPOIL/BAL, diulang per tanggal.
        $headerRow1 = [];
        $headerRow2 = [];

        foreach (self::FIXED_LABELS as $label) {
            $headerRow1[] = $label;
            $headerRow2[] = $label;
        }

        foreach ($this->dates as $date) {
            foreach (self::SUB_LABELS as $subLabel) {
                $headerRow1[] = $date;
                $headerRow2[] = $subLabel;
            }
        }

        // Konteks file (outlet / departemen / bulan) ditulis di A1 -- importer
        // tidak membaca kolom tetap baris 1, jadi aman.
        if ($this->contextLabel !== null) {
            $headerRow1[0] = "Item -- {$this->contextLabel}";
        }

        $rows = [$headerRow1, $headerRow2];
        $width = count(self::FIXED_LABELS) + count($this->dates) * count(self::SUB_LABELS);

        foreach ($grouped as $category => $itemsInCategory) {
            $this->categoryRows[] = count($rows) + 1;
            $rows[] = array_merge([$category], array_fill(0, $width - 1, ''));

            foreach ($itemsInCategory as $item) {
                // Item yang satuan inventory-nya = satuan dasar tidak punya
                // "utuh" tersendiri -> "-" supaya jelas isi BAL ECER saja.
                $hasWholeUnit = $item->inventoryUnit && (int) $item->inventory_unit_id !== (int) $item->base_unit_id;

                $row = [
                    $item->name,
                    $item->canonical_sku,
                    $hasWholeUnit ? $item->inventoryUnit->abbreviation : '-',
                    $item->baseUnit?->abbreviation ?: '-',
                ];

                foreach ($this->dates as $date) {
                    $data = $this->prefill["{$item->id}|{$date}"] ?? null;
                    $row[] = $data['in'] ?? '';
                    $row[] = $data['out'] ?? '';
                    $row[] = $data['spoil'] ?? '';
                    $row[] = $data['balance_whole'] ?? '';
                    $row[] = $data['balance_loose'] ?? '';
                }

                $rows[] = $row;
            }
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $fixed = count(self::FIXED_LABELS);
                $perDate = count(self::SUB_LABELS);
                $lastCol = Coordinate::stringFromColumnIndex($fixed + count($this->dates) * $perDate);

                $sheet->freezePane(Coordinate::stringFromColumnIndex($fixed + 1).'3');

                // CATATAN: kolom Item/SKU/Satuan Hitung SENGAJA TIDAK
                // di-mergeCells() vertikal -- PhpSpreadsheet::mergeCells()
                // MENGHAPUS value cell non-top-left (bukan cuma efek visual),
                // importer baca header dari BARIS 1 (bukan WithHeadingRow,
                // lihat OpnameMonthlyImport::parseGrid()) jadi aman asal
                // row 1 tidak kosong -- tapi dibiarkan 2 baris sama persis
                // (ditulis di array()) supaya tetap konsisten visual dengan
                // header tanggal di sebelahnya yang memang 2 baris.

                // Merge horizontal sub-kolom per tanggal di baris 1.
                $col = $fixed + 1;
                foreach ($this->dates as $date) {
                    $fromCol = Coordinate::stringFromColumnIndex($col);
                    $toCol = Coordinate::stringFromColumnIndex($col + $perDate - 1);
                    $sheet->mergeCells("{$fromCol}1:{$toCol}1");
                    $col += $perDate;
                }

                $sheet->getStyle("A1:{$lastCol}2")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1B4332']],
                    'alignment' => ['horizontal' => 'center'],
                ]);

                foreach ($this->categoryRows as $row) {
                    $category = (string) $sheet->getCell("A{$row}")->getValue();
                    $sheet->setCellValue("A{$row}", '');
                    CategoryDividerWriter::write($sheet, $row, 'A', $lastCol, $category);
                }
            },
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [];
    }

    public function title(): string
    {
        return 'OPNAME_BULANAN';
    }
}

class OpnameMonthlyInstructionSheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    public function __construct(private readonly ?string $contextLabel = null)
    {
    }

    public function array(): array
    {
        return [
            ['Kolom', 'Keterangan', 'Wajib?'],
            ...($this->contextLabel !== null ? [['FILE INI UNTUK', $this->contextLabel.' -- saat upload, pilih outlet/departemen/bulan yang SAMA. Kalau beda, file ditolak.', '']] : []),
            ['(baris abu-abu)', 'Nama kategori sebagai baris pemisah -- cuma informasi, tidak perlu diubah', 'Tidak'],
            ['Item', 'Nama item, cuma informasi -- tidak perlu diubah', 'Tidak'],
            ['SKU', 'SKU item, cuma informasi -- tidak perlu diubah', 'Tidak'],
            ['Satuan Utuh', 'Satuan kemasan/utuh item (mis. pack, dus, botol) -- dipakai kolom BAL UTUH. "-" = item ini tidak punya satuan utuh, isi BAL ECER saja', 'Tidak'],
            ['Satuan Ecer', 'Satuan dasar/ecer item (mis. gr, ml, pcs) -- dipakai kolom BAL ECER', 'Tidak'],
            ['<tanggal> - IN', 'Jumlah barang masuk yang dilaporkan outlet pada tanggal itu -- CUMA ARSIP, tidak mempengaruhi stok sistem', 'Tidak'],
            ['<tanggal> - OUT', 'Jumlah barang keluar yang dilaporkan outlet -- CUMA ARSIP, tidak mempengaruhi stok sistem', 'Tidak'],
            ['<tanggal> - SPOIL', 'Jumlah rusak/kadaluarsa yang dilaporkan outlet -- CUMA ARSIP, tidak mempengaruhi stok sistem', 'Tidak'],
            ['<tanggal> - BAL UTUH', 'Hasil hitung fisik dalam satuan UTUH (kolom "Satuan Utuh"), mis. 3 pack', 'Isi sesuai kebutuhan'],
            ['<tanggal> - BAL ECER', 'Hasil hitung fisik dalam satuan ECER (kolom "Satuan Ecer"), mis. 250 gr sisa pack yang sudah dibuka. Total stok = UTUH x isi per utuh + ECER', 'Isi sesuai kebutuhan'],
            [],
            ['CATATAN PENTING:'],
            ['1. BAL UTUH dan BAL ECER dua-duanya kosong = tidak dihitung tanggal itu, BUKAN dianggap nol. Kalau salah satu diisi, yang kosong dianggap 0. Sel IN/OUT/SPOIL kosong = tidak dilaporkan, masing-masing independen.'],
            ['   Contoh: 3 pack utuh + 250 gr sisa -> BAL UTUH = 3, BAL ECER = 250. Hanya 250 gr (tanpa pack utuh) -> BAL UTUH kosong/0, BAL ECER = 250.'],
            ['2. Setelah diupload, akan ada halaman preview per minggu untuk dicek dulu sebelum benar-benar disimpan.'],
            ['3. Begitu 1 tanggal dicentang & diproses, sesi opname tanggal itu LANGSUNG disetujui (approved) dan saldo stok langsung disesuaikan berdasarkan BAL -- tidak ada langkah approve manual terpisah sesudahnya.'],
            ['4. Proses penyimpanan berjalan di belakang layar (butuh waktu, tidak langsung selesai saat diklik) -- halaman preview akan menunjukkan progressnya.'],
            ['5. Tanggal yang sudah berstatus Processed: kolom BAL TIDAK bisa diubah lagi lewat import ini (stok sudah final), TAPI kolom IN/OUT/SPOIL tetap bisa dikoreksi/diupdate kapan pun lewat upload ulang -- download template baru dulu supaya angka yang sudah ada ikut terisi otomatis.'],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1B4332']],
            ],
        ];
    }

    public function title(): string
    {
        return 'PETUNJUK';
    }
}
