<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Orders\Models\Order;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Support\ExcelExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportul unei comenzi către furnizor: Excel (.xlsx) sau PDF.
 */
class ExportOrder
{
    public function excel(Order $order): StreamedResponse
    {
        $order->loadMissing(['site', 'supplier', 'creator', 'lines.product']);
        $tenant = Tenant::find($order->tenant_id);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Comanda');

        $sheet->setCellValue('A1', 'COMANDĂ '.$order->number);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);

        $info = [
            ['Data', $order->order_date->format('d.m.Y')],
            ['Beneficiar', trim($tenant?->name.' '.($tenant?->cui ? '· CUI '.$tenant->cui : ''))],
            ['Furnizor', trim($order->supplier?->name.' '.($order->supplier?->cui ? '· CUI '.$order->supplier->cui : ''))],
            ['Șantier / livrare la', trim($order->site?->name.' – '.collect([$order->site?->address, $order->site?->city, $order->site?->county])->filter()->implode(', '), ' –')],
            ['Persoană de contact', $order->creator?->name.($order->creator?->phone ? ' · '.$order->creator->phone : '')],
        ];
        if ($order->supplier_reference) {
            $info[] = ['Ref. ofertă furnizor', $order->supplier_reference];
        }

        $row = 3;
        foreach ($info as [$label, $value]) {
            $sheet->setCellValue("A$row", $label);
            $sheet->setCellValue("B$row", $value);
            $sheet->getStyle("A$row")->getFont()->setBold(true);
            $row++;
        }

        $row++;
        $headerRow = $row;
        $sheet->fromArray(['Nr.', 'Cod', 'Denumire', 'Cantitate', 'UM', 'Preț unitar (lei)', 'Valoare (lei)', 'Necesar până la', 'Observații'], null, "A$headerRow");

        $first = $headerRow + 1;
        foreach ($order->lines as $i => $line) {
            $r = $first + $i;
            $sheet->fromArray([
                $i + 1,
                $line->product?->code,
                $line->product?->name,
                (float) $line->quantity,
                $line->unit->label(),
                $line->unit_price !== null ? (float) $line->unit_price : null,
                null,
                $line->needed_by?->format('d.m.Y'),
                $line->notes,
            ], null, "A$r");

            if ($line->unit_price !== null) {
                $sheet->setCellValue("G$r", "=D$r*F$r");
            }
        }

        $last = max($first, $first + $order->lines->count() - 1);
        $totalRow = $last + 1;
        $sheet->setCellValue("F$totalRow", 'TOTAL (fără TVA)');
        $sheet->setCellValue("G$totalRow", "=SUM(G$first:G$last)");
        $sheet->getStyle("F$totalRow:G$totalRow")->getFont()->setBold(true);

        $sheet->getStyle("D$first:D$last")->getNumberFormat()->setFormatCode('#,##0.###');
        $sheet->getStyle("F$first:G$totalRow")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
        $sheet->getStyle("A$first:A$last")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        ExcelExport::styleTable($sheet, $headerRow, 9, $last, autoFilter: false);   // fără filtre într-un document de trimis
        $sheet->getColumnDimension('A')->setAutoSize(false)->setWidth(22);
        $sheet->getColumnDimension('B')->setAutoSize(false)->setWidth(14);

        if ($order->notes) {
            $sheet->setCellValue('A'.($totalRow + 2), 'Observații:');
            $sheet->getStyle('A'.($totalRow + 2))->getFont()->setBold(true);
            $sheet->setCellValue('B'.($totalRow + 2), $order->notes);
        }

        return ExcelExport::stream($spreadsheet, 'comanda-'.$order->number.'.xlsx');
    }

    public function pdf(Order $order): Response
    {
        return $this->pdfDocument($order)->download('comanda-'.$order->number.'.pdf');
    }

    /** Conținutul PDF-ului (pentru atașare la email). */
    public function pdfContent(Order $order): string
    {
        return $this->pdfDocument($order)->output();
    }

    private function pdfDocument(Order $order): \Barryvdh\DomPDF\PDF
    {
        $order->loadMissing(['site', 'supplier', 'creator', 'lines.product']);

        return Pdf::loadView('orders::pdf', [
            'order' => $order,
            'tenant' => Tenant::find($order->tenant_id),
            'total' => $order->lines->sum(fn ($l) => $l->lineTotal() ?? 0),
            'hasPrices' => $order->lines->contains(fn ($l) => $l->unit_price !== null),
        ])->setPaper('a4')->setOption('enable_font_subsetting', true);   // doar literele folosite: PDF de ~10x mai mic
    }
}
