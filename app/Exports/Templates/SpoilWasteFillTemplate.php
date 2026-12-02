<?php

namespace App\Exports\Templates;

use App\Services\SpoilWasteFillService;
use App\Support\Excel\CategoryDividerWriter;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template Isi Massal Spoil & Waste bulanan -- 1 file = 1 outlet + 1
 * departemen + 1 bulan (lihat SpoilWasteFillService). Sheet META
 * (tersembunyi) menyimpan outlet/departemen/bulan supaya saat diupload
 * file langsung masuk ke tempatnya sendiri.
 */
class SpoilWasteFillTemplate implements WithMultipleSheets
{
    public const FORMAT = 'SIFOBI_SPOIL_FILL_V1';

    public const GRID_SHEET = 'ISI_SPOIL';

    public const META_SHEET = HiddenMetaSheet::TITLE;

    public const FIXED_COLUMNS = 4; // Jenis | Kode | Item | Satuan

    public const PER_DATE = 3; // QTY | ALASAN | KET

    public const DATE_HEADER_ROW = 5;

    public const SUB_HEADER_ROW = 6;

    public const FIRST_DATA_ROW = 7;

    public const JENIS_ITEM = 'BAHAN';

    public const JENIS_MENU = 'MENU';

    /**
     * @param  list<array<string, mixed>>  $rows  SpoilWasteFillService::templateRows()
     */
    public function __construct(
        private readonly int $tenantId,
        private readonly int $outletId,
        private readonly string $outletName,
        private readonly int $departmentId,
        private readonly string $departmentName,
        private readonly string $month,
        private readonly array $rows,
    ) {
    }

    public function sheets(): array
    {
        return [
            new SpoilWasteFillGridSheet($this->outletName, $this->departmentName, $this->month, $this->rows),
            new SpoilWasteFillInstructionSheet($this->outletName, $this->departmentName, $this->month),
            new HiddenMetaSheet([
                ['format', self::FORMAT],
                ['tenant_id', $this->tenantId],
                ['outlet_id', $this->outletId],
                ['department_id', $this->departmentId],
                ['month', $this->month],
                ['outlet', $this->outletName],
                ['departemen', $this->departmentName],
            ]),
        ];
    }

    public static function monthLabel(string $month): string
    {
        return Carbon::createFromFormat('Y-m-d', $month.'-01')->locale('id')->translatedFormat('F Y');
    }

    public static function fileName(string $outletName, string $departmentName, string $month): string
    {
        $clean = fn (string $s) => trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-');

        return 'Spoil-'.$clean($outletName).'-'.$clean($departmentName).'-'.$month.'.xlsx';
    }
}

class SpoilWasteFillGridSheet implements FromArray, WithEvents, WithTitle
{
    /** @var list<int> */
    private array $dividerRows = [];

    private int $lastRow = SpoilWasteFillTemplate::SUB_HEADER_ROW;

    /** @var list<string> */
    private array $dates;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(
        private readonly string $outletName,
        private readonly string $departmentName,
        private readonly string $month,
        private readonly array $rows,
    ) {
        $this->dates = SpoilWasteFillService::datesInMonth($month);
    }

    public function array(): array
    {
        $monthLabel = SpoilWasteFillTemplate::monthLabel($this->month);
        $width = SpoilWasteFillTemplate::FIXED_COLUMNS + count($this->dates) * SpoilWasteFillTemplate::PER_DATE;

        $fixed = ['Jenis', 'Kode', 'Item', 'Satuan'];
        $dateHeader = $fixed;
        $subHeader = $fixed;

        foreach ($this->dates as $date) {
            $label = Carbon::parse($date)->locale('id')->translatedFormat('d M (D)');
            array_push($dateHeader, $label, $label, $label);
            array_push($subHeader, 'QTY', 'ALASAN', 'KET');
        }

        $out = [
            ['ISI MASSAL SPOIL & WASTE'],
            ["Outlet: {$this->outletName}     Departemen: {$this->departmentName}     Bulan: {$monthLabel}"],
            ['Isi QTY di kolom tanggal kejadian (kosong = tidak ada spoil). ALASAN pilih dari daftar (kosong = Lainnya). KET = keterangan bebas.'],
            ['Upload ulang file ini TIDAK membuat data dobel: yang sama dilewati, yang berubah diperbarui. Jangan sisipkan/hapus kolom. Baca sheet PETUNJUK.'],
            $dateHeader,
            $subHeader,
        ];

        $currentSection = null;

        foreach ($this->rows as $row) {
            if ($row['section'] !== $currentSection) {
                $currentSection = $row['section'];
                $this->dividerRows[] = count($out) + 1;
                $out[] = [$currentSection];
            }

            $line = array_fill(0, $width, null);
            $line[0] = $row['type'] === SpoilWasteFillService::TYPE_MENU ? SpoilWasteFillTemplate::JENIS_MENU : SpoilWasteFillTemplate::JENIS_ITEM;
            $line[1] = $row['code'];
            $line[2] = $row['name'];
            $line[3] = $row['satuan'];

            foreach ($this->dates as $index => $date) {
                if (! isset($row['cells'][$date])) {
                    continue;
                }

                $col = SpoilWasteFillTemplate::FIXED_COLUMNS + $index * SpoilWasteFillTemplate::PER_DATE;
                $cell = $row['cells'][$date];
                $line[$col] = (float) $cell['qty'];
                $line[$col + 1] = $cell['reason_label'];
                $line[$col + 2] = $cell['note'];
            }

            $out[] = $line;
        }

        $this->lastRow = count($out);

        return $out;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $per = SpoilWasteFillTemplate::PER_DATE;
                $dateRow = SpoilWasteFillTemplate::DATE_HEADER_ROW;
                $subRow = SpoilWasteFillTemplate::SUB_HEADER_ROW;
                $firstData = SpoilWasteFillTemplate::FIRST_DATA_ROW;
                $lastCol = Coordinate::stringFromColumnIndex(SpoilWasteFillTemplate::FIXED_COLUMNS + count($this->dates) * $per);

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12);
                $sheet->getStyle('A3:A4')->getFont()->setItalic(true)->getColor()->setRGB('92400E');

                $sheet->getColumnDimension('A')->setWidth(8);
                $sheet->getColumnDimension('B')->setWidth(16);
                $sheet->getColumnDimension('C')->setWidth(36);
                $sheet->getColumnDimension('D')->setWidth(9);

                $sheet->getStyle("A{$dateRow}:{$lastCol}{$subRow}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0E1F18']],
                    'alignment' => ['horizontal' => 'center'],
                ]);

                $reasonList = '"'.implode(',', SpoilWasteFillService::reasonLabels()).'"';
                $col = SpoilWasteFillTemplate::FIXED_COLUMNS + 1;

                foreach ($this->dates as $index => $date) {
                    $qtyCol = Coordinate::stringFromColumnIndex($col);
                    $reasonCol = Coordinate::stringFromColumnIndex($col + 1);
                    $noteCol = Coordinate::stringFromColumnIndex($col + 2);

                    $sheet->mergeCells("{$qtyCol}{$dateRow}:{$noteCol}{$dateRow}");
                    $sheet->getColumnDimension($qtyCol)->setWidth(7);
                    $sheet->getColumnDimension($reasonCol)->setWidth(15);
                    $sheet->getColumnDimension($noteCol)->setWidth(15);

                    // Selang-seling warna header per tanggal biar tidak salah kolom.
                    if ($index % 2 === 1) {
                        $sheet->getStyle("{$qtyCol}{$dateRow}:{$noteCol}{$subRow}")->getFill()
                            ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('306952');
                    }

                    if ($this->lastRow >= $firstData) {
                        $sheet->getStyle("{$qtyCol}{$firstData}:{$qtyCol}{$this->lastRow}")->getFill()
                            ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F9F5');

                        $validation = new DataValidation();
                        $validation->setType(DataValidation::TYPE_LIST)
                            ->setAllowBlank(true)
                            ->setShowDropDown(true)
                            ->setShowErrorMessage(true)
                            ->setErrorTitle('Alasan tidak dikenali')
                            ->setError('Pilih salah satu alasan dari daftar.')
                            ->setFormula1($reasonList)
                            ->setSqref("{$reasonCol}{$firstData}:{$reasonCol}{$this->lastRow}");
                        $sheet->setDataValidation("{$reasonCol}{$firstData}", $validation);
                    }

                    $col += $per;
                }

                foreach ($this->dividerRows as $row) {
                    $label = (string) $sheet->getCell("A{$row}")->getValue();
                    $sheet->setCellValue("A{$row}", '');
                    CategoryDividerWriter::write($sheet, $row, 'A', 'D', $label);
                }

                $sheet->freezePane('E'.$firstData);
            },
        ];
    }

    public function title(): string
    {
        return SpoilWasteFillTemplate::GRID_SHEET;
    }
}

class SpoilWasteFillInstructionSheet implements FromArray, WithEvents, WithTitle
{
    public function __construct(
        private readonly string $outletName,
        private readonly string $departmentName,
        private readonly string $month,
    ) {
    }

    public function array(): array
    {
        $reasons = implode(', ', SpoilWasteFillService::reasonLabels());

        return [
            ['PETUNJUK ISI MASSAL SPOIL & WASTE'],
            ["File ini KHUSUS untuk: {$this->outletName} / {$this->departmentName} / ".SpoilWasteFillTemplate::monthLabel($this->month)],
            ['Sistem membaca outlet, departemen & bulan dari file ini sendiri -- jangan dipakai untuk outlet/departemen lain, download template masing-masing.'],
            [],
            ['Kolom', 'Keterangan'],
            ['Jenis', 'BAHAN = bahan baku, MENU = menu jadi. Jangan diubah.'],
            ['Kode / Item', 'Kode & nama bahan baku/menu. Jangan diubah.'],
            ['Satuan', 'Satuan untuk semua QTY di baris itu. Bahan baku boleh diganti ke satuan ecernya (mis. pack -> gr) kalau lebih mudah. Menu selalu porsi.'],
            ['QTY', 'Jumlah spoil pada tanggal itu. Kosong / 0 = tidak ada spoil.'],
            ['ALASAN', "Pilih dari daftar: {$reasons}. Kosong = Lainnya."],
            ['KET', 'Keterangan bebas (mis. Gosong, Cair, Penyet, Salah buat).'],
            [],
            ['ATURAN PENTING'],
            ['1. Upload ulang file yang sama TIDAK membuat data dobel. Kunci 1 catatan = outlet + departemen + item/menu + tanggal.'],
            ['2. Angka yang sama dengan yang sudah tercatat dilewati; angka yang berubah memperbarui catatan lama; angka baru dibuat sebagai catatan baru.'],
            ['3. Mengosongkan sel TIDAK menghapus catatan yang sudah ada. Untuk menghapus, pakai halaman Spoil & Waste di aplikasi.'],
            ['4. Template yang didownload sudah berisi data yang tercatat bulan itu -- cukup tambahkan tanggal berikutnya lalu upload lagi.'],
            ['5. Item yang sama spoil 2x di hari yang sama: jumlahkan QTY-nya, tulis keduanya di KET (mis. "1 gosong, 1 penyet").'],
            ['6. Jangan menyisipkan/menghapus kolom atau mengganti nama sheet. Baris boleh dibiarkan kosong.'],
            ['7. Hasil upload oleh staff berstatus Menunggu Approve; oleh role atas (Super Admin dkk.) langsung Disetujui.'],
            ['8. Beberapa file (outlet/departemen berbeda) bisa diupload sekaligus di halaman Isi Massal.'],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $sheet->getColumnDimension('A')->setWidth(18);
                $sheet->getColumnDimension('B')->setWidth(110);
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A2')->getFont()->setBold(true);
                $sheet->getStyle('A13')->getFont()->setBold(true);
                $sheet->getStyle('A5:B5')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0E1F18']],
                ]);
            },
        ];
    }

    public function title(): string
    {
        return 'PETUNJUK';
    }
}
