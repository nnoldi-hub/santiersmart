<?php

namespace App\Modules\Orders\Import;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Generează un model Excel de comandă, cu coloanele recunoscute automat la import.
 */
class TemplateExporter
{
    public function download(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Comanda');

        $rows = [
            ['Cod', 'Denumire', 'Cantitate', 'UM', 'Pret unitar', 'Data necesara', 'Observatii'],
            ['123', 'Ciment 40kg', 100, 'sac', 28.5, today()->addDays(5)->format('d.m.Y'), ''],
            ['456', 'Rigips 12,5mm', 200, 'placa', 32, today()->addDays(10)->format('d.m.Y'), ''],
            ['789', 'Adeziv gresie 25kg', 50, 'sac', 41.9, '', 'flexibil'],
        ];

        $sheet->fromArray($rows, null, 'A1');
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);

        foreach (range('A', 'G') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            'model-comanda-sitesupply.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }
}
