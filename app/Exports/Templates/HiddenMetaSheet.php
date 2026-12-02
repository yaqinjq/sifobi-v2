<?php

namespace App\Exports\Templates;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet "META" tersembunyi (very hidden -- tidak bisa di-unhide dari menu
 * Excel biasa) berisi pasangan kunci/nilai, mis. outlet_id, department_id,
 * month. Dipakai template supaya file "tahu sendiri" miliknya siapa saat
 * diupload kembali.
 */
class HiddenMetaSheet implements FromArray, WithEvents, WithTitle
{
    public const TITLE = 'META';

    /**
     * @param  list<array{0: string, 1: mixed}>  $pairs
     */
    public function __construct(private readonly array $pairs)
    {
    }

    public function array(): array
    {
        return $this->pairs;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $event->sheet->getDelegate()->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
            },
        ];
    }

    public function title(): string
    {
        return self::TITLE;
    }
}
