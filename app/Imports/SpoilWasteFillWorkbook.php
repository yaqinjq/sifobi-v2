<?php

namespace App\Imports;

use App\Exports\Templates\SpoilWasteFillTemplate;
use App\Support\Decimal;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Throwable;

/**
 * Pembaca file Isi Massal Spoil (SpoilWasteFillTemplate). Outlet,
 * departemen & bulan dibaca dari sheet tersembunyi META -- file "tahu
 * sendiri" miliknya siapa, jadi banyak file bisa diupload sekaligus tanpa
 * memilih outlet/departemen satu per satu. Dibaca langsung lewat
 * PhpSpreadsheet (bukan Maatwebsite) supaya sheet tersembunyi & batas
 * kolom/baris bisa dikontrol (file Excel kadang punya ribuan kolom kosong
 * "hantu" yang bikin memori habis -- lihat MenuImport).
 */
class SpoilWasteFillWorkbook
{
    private const MAX_ROWS = 5000;

    /** @var array{format: ?string, tenant_id: ?int, outlet_id: ?int, department_id: ?int, month: ?string} */
    public array $meta = ['format' => null, 'tenant_id' => null, 'outlet_id' => null, 'department_id' => null, 'month' => null];

    /** @var list<array{type: string, code: string, name: string, satuan: string, cells: array<string, array{qty: string, reason_label: string, note: ?string, day: int}>}> */
    public array $rows = [];

    /** @var list<string> masalah per sel/baris (file tetap diproses) */
    public array $errors = [];

    /** Pesan kalau file sama sekali bukan template Isi Massal versi ini. */
    public ?string $formatError = null;

    public static function read(string $path): self
    {
        $workbook = new self();

        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $maxColumn = SpoilWasteFillTemplate::FIXED_COLUMNS + 31 * SpoilWasteFillTemplate::PER_DATE;
            $reader->setReadFilter(new class($maxColumn, self::MAX_ROWS) implements IReadFilter
            {
                public function __construct(private readonly int $maxColumn, private readonly int $maxRow) {}

                public function readCell($columnAddress, $row, $worksheetName = '')
                {
                    return $row <= $this->maxRow && Coordinate::columnIndexFromString($columnAddress) <= $this->maxColumn;
                }
            });
            $spreadsheet = $reader->load($path);
        } catch (Throwable) {
            $workbook->formatError = 'File tidak bisa dibaca. Pastikan file Excel (.xlsx) dari tombol Download Template.';

            return $workbook;
        }

        $metaSheet = $spreadsheet->getSheetByName(SpoilWasteFillTemplate::META_SHEET);
        $grid = $spreadsheet->getSheetByName(SpoilWasteFillTemplate::GRID_SHEET);

        if (! $metaSheet || ! $grid) {
            $workbook->formatError = 'Bukan template Isi Massal Spoil versi bulanan. Download template baru dari halaman Isi Massal.';

            return $workbook;
        }

        foreach ($metaSheet->toArray(null, false, false, false) as $metaRow) {
            $key = trim((string) ($metaRow[0] ?? ''));
            $value = trim((string) ($metaRow[1] ?? ''));

            if (array_key_exists($key, $workbook->meta) && $value !== '') {
                $workbook->meta[$key] = in_array($key, ['tenant_id', 'outlet_id', 'department_id'], true) ? (int) $value : $value;
            }
        }

        if ($workbook->meta['format'] !== SpoilWasteFillTemplate::FORMAT
            || ! $workbook->meta['outlet_id'] || ! $workbook->meta['department_id']
            || preg_match('/^\d{4}-\d{2}$/', (string) $workbook->meta['month']) !== 1) {
            $workbook->formatError = 'Informasi outlet/departemen/bulan di file rusak. Download ulang template.';

            return $workbook;
        }

        $data = $grid->toArray(null, false, false, false);
        $subHeader = $data[SpoilWasteFillTemplate::SUB_HEADER_ROW - 1] ?? [];

        if (strtoupper(trim((string) ($subHeader[SpoilWasteFillTemplate::FIXED_COLUMNS] ?? ''))) !== 'QTY') {
            $workbook->formatError = 'Susunan kolom berubah (kolom QTY tanggal 1 tidak ditemukan). Jangan sisipkan/hapus kolom; download ulang template.';

            return $workbook;
        }

        $dates = \App\Services\SpoilWasteFillService::datesInMonth($workbook->meta['month']);

        foreach (array_slice($data, SpoilWasteFillTemplate::FIRST_DATA_ROW - 1) as $row) {
            $jenis = strtoupper(trim((string) ($row[0] ?? '')));

            if (! in_array($jenis, [SpoilWasteFillTemplate::JENIS_ITEM, SpoilWasteFillTemplate::JENIS_MENU], true)) {
                continue; // baris pemisah kategori / kosong
            }

            $name = trim((string) ($row[2] ?? ''));
            $cells = [];

            foreach ($dates as $index => $date) {
                $qtyCol = SpoilWasteFillTemplate::FIXED_COLUMNS + $index * SpoilWasteFillTemplate::PER_DATE;
                $raw = trim(str_replace(',', '.', (string) ($row[$qtyCol] ?? '')));

                if ($raw === '') {
                    continue;
                }

                if (! is_numeric($raw) || (float) $raw < 0) {
                    $workbook->errors[] = "{$name} tgl ".($index + 1).": QTY \"{$raw}\" bukan angka.";

                    continue;
                }

                if ((float) $raw == 0.0) {
                    continue;
                }

                $note = trim((string) ($row[$qtyCol + 2] ?? ''));
                $cells[$date] = [
                    'qty' => Decimal::toFixed($raw, 6),
                    'reason_label' => trim((string) ($row[$qtyCol + 1] ?? '')),
                    'note' => $note !== '' ? $note : null,
                    'day' => $index + 1,
                ];
            }

            if ($cells === []) {
                continue;
            }

            $workbook->rows[] = [
                'type' => $jenis === SpoilWasteFillTemplate::JENIS_MENU ? 'menu' : 'item',
                'code' => trim((string) ($row[1] ?? '')),
                'name' => $name,
                'satuan' => trim((string) ($row[3] ?? '')),
                'cells' => $cells,
            ];
        }

        $spreadsheet->disconnectWorksheets();

        return $workbook;
    }

    /**
     * @return array{rows: list<array<string, mixed>>, errors: list<string>}
     */
    public function parsed(): array
    {
        return ['rows' => $this->rows, 'errors' => $this->errors];
    }
}
