<?php

namespace App\Modules\Reporting\Actions;

use App\Shared\Support\ExcelExport;
use App\Shared\Tenancy\CurrentTenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Rapoartele (structura din ReportBuilder) în Excel și PDF. */
class ReportExporter
{
    /** @param array<string, mixed> $doc */
    public function excel(array $doc): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rezumat');
        $sheet->setCellValue('A1', $doc['title']);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', $doc['subtitle'] ?? '');
        $r = 4;
        foreach ($doc['kpis'] ?? [] as $kpi) {
            $sheet->fromArray([$kpi[0], $kpi[1], $kpi[2] ?? ''], null, 'A'.$r++);
        }
        if (! empty($doc['note'])) {
            $sheet->setCellValue('A'.($r + 1), $doc['note']);
        }
        $sheet->getColumnDimension('A')->setAutoSize(true);
        $sheet->getColumnDimension('B')->setAutoSize(true);

        foreach ($doc['tables'] ?? [] as $table) {
            if (empty($table['rows'])) {
                continue;
            }
            $ws = new Worksheet($spreadsheet, Str::limit(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $table['title']), 28, ''));
            $spreadsheet->addSheet($ws);
            $ws->fromArray($table['headers'], null, 'A1');
            $row = 2;
            foreach ($table['rows'] as $values) {
                $ws->fromArray(array_values($values), null, 'A'.$row++);
            }
            foreach ($table['money'] ?? [] as $col) {
                $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col + 1);
                $ws->getStyle("{$letter}2:{$letter}{$row}")->getNumberFormat()->setFormatCode('#,##0.00 "lei"');
            }
            foreach ($table['qty'] ?? [] as $col) {
                $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col + 1);
                $ws->getStyle("{$letter}2:{$letter}{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_00);
            }
            ExcelExport::styleTable($ws, 1, count($table['headers']), $row - 1);
        }

        return ExcelExport::stream($spreadsheet, Str::slug($doc['title']).'-'.now()->format('Y-m-d').'.xlsx');
    }

    /** @param array<int, array<string, mixed>> $docs */
    public function pdf(array $docs): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('reporting::pdf', [
            'docs' => $docs,
            'company' => app(CurrentTenant::class)->get()?->name ?? config('app.name'),
        ])->setPaper('a4', 'portrait')->setOption('enable_font_subsetting', true);
    }
}
