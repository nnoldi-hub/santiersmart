<?php

namespace App\Shared\SupplierSheet;

use App\Modules\Orders\Models\Order;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Shared\Support\DateParser;
use App\Shared\Support\ExcelExport;
use App\Shared\Support\NumberParser;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Fișa Excel pe care furnizorul o completează și o trimite înapoi (în loc de text liber):
 *  - la o comandă: cantitate confirmată, preț, termen de livrare, observații
 *  - la o cerere de ofertă: am / nu am, preț, livrare în zile, observații + transport și valabilitate
 * Foaia ascunsă „_sitesupply” spune ce document e; coloana A (ascunsă) are ID-ul fiecărei linii,
 * deci la întoarcere fiecare rând se potrivește exact, fără ghicit după denumire.
 */
class SupplierSheet
{
    private const MARK = '_sitesupply';

    private const FILL = 'FFF7D6';   // galben deschis = de completat

    public function forOrder(Order $order): string
    {
        $order->loadMissing(['site', 'supplier', 'lines.product']);
        [$book, $sheet] = $this->book('Confirmare', 'CONFIRMARE COMANDĂ '.$order->number, [
            ['Furnizor', $order->supplier?->name],
            ['Livrare la', $order->site?->name],
            ['Completați coloanele galbene și trimiteți fișierul înapoi (răspuns la email).', ''],
        ]);

        $header = ['ID', 'Nr.', 'Cod', 'Denumire', 'Cantitate comandată', 'UM', 'Necesar până la',
            'Cantitate confirmată', 'Preț unitar (lei, fără TVA)', 'Termen de livrare (zz.ll.aaaa)', 'Observații'];
        $rows = $order->lines->values()->map(fn ($l, $i) => [
            $l->id, $i + 1, $l->product?->code, $l->product?->name, (float) $l->quantity, $l->unit->label(),
            $l->needed_by?->format('d.m.Y'), (float) $l->quantity, $l->unit_price !== null ? (float) $l->unit_price : null, null, null,
        ])->all();

        $this->table($sheet, 6, $header, $rows, fillFrom: 'H');
        $this->mark($book, ['order', $order->id, $order->number, $order->tenant_id]);

        return $this->binary($book);
    }

    public function forQuote(QuoteInvitation $invitation): string
    {
        $invitation->loadMissing(['supplier', 'request.site', 'request.lines.product']);
        $request = $invitation->request;
        [$book, $sheet] = $this->book('Oferta', 'CERERE DE OFERTĂ '.$request->number, [
            ['Pentru', $invitation->supplier?->name],
            ['Șantier', $request->site?->name.($request->respond_by ? ' · răspuns până pe '.$request->respond_by->format('d.m.Y') : '')],
            ['Completați coloanele galbene și trimiteți fișierul înapoi (răspuns la email) sau încărcați-l pe pagina ofertei.', ''],
        ]);

        $header = ['ID', 'Nr.', 'Cod', 'Denumire', 'Cantitate', 'UM', 'Necesar până la',
            'Am (DA/NU)', 'Preț unitar (lei, fără TVA)', 'Livrare în (zile)', 'Observații'];
        $responses = $invitation->responses()->get()->keyBy('quote_request_line_id');
        $rows = $request->lines->values()->map(function ($l, $i) use ($responses) {
            $r = $responses->get($l->id);

            return [$l->id, $i + 1, $l->product?->code, $l->product?->name, (float) $l->quantity, $l->unit->label(),
                $l->needed_by?->format('d.m.Y'), $r && ! $r->available ? 'NU' : 'DA',
                $r?->unit_price !== null ? (float) $r->unit_price : null, $r?->delivery_days, $r?->notes];
        })->all();

        $last = $this->table($sheet, 6, $header, $rows, fillFrom: 'H');

        $sheet->getStyle('J7:J'.$last)->getNumberFormat()->setFormatCode('0');
        for ($r = 7; $r <= $last; $r++) {
            $sheet->getCell("H$r")->getDataValidation()
                ->setType(DataValidation::TYPE_LIST)->setFormula1('"DA,NU"')->setShowDropDown(true)->setAllowBlank(true);
        }

        $sheet->setCellValue('D'.($last + 2), 'Transport (lei, total)');
        $sheet->setCellValue('I'.($last + 2), $invitation->transport_cost !== null ? (float) $invitation->transport_cost : null);
        $sheet->setCellValue('D'.($last + 3), 'Oferta e valabilă până la (zz.ll.aaaa)');
        $sheet->setCellValue('I'.($last + 3), $invitation->valid_until?->format('d.m.Y'));
        foreach ([$last + 2, $last + 3] as $r) {
            $sheet->getStyle("D$r")->getFont()->setBold(true);
            $sheet->getStyle("I$r")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::FILL);
        }

        $this->mark($book, ['quote', $invitation->id, $invitation->token, $invitation->tenant_id]);

        return $this->binary($book);
    }

    /**
     * Citește o fișă completată. Null = nu e o fișă SiteSupply (alt Excel).
     *
     * @return array{type: string, id: int, ref: string, tenant: int, rows: array<int, array<string, mixed>>, transport: ?float, valid_until: ?string}|null
     */
    public function read(string $path): ?array
    {
        try {
            $book = IOFactory::load($path);
        } catch (\Throwable) {
            return null;
        }
        $mark = $book->getSheetByName(self::MARK);
        if (! $mark || ! in_array($mark->getCell('A1')->getValue(), ['order', 'quote'], true)) {
            return null;
        }

        $type = (string) $mark->getCell('A1')->getValue();
        $sheet = $book->getSheet(0);
        $rows = [];
        $transport = null;
        $validUntil = null;
        $highest = $sheet->getHighestDataRow();

        for ($r = 7; $r <= $highest; $r++) {
            $id = $sheet->getCell("A$r")->getCalculatedValue();
            $label = mb_strtolower(trim((string) $sheet->getCell("D$r")->getValue()));

            if (is_numeric($id)) {
                $h = $sheet->getCell("H$r")->getCalculatedValue();
                $rows[(int) $id] = $type === 'order'
                    ? [
                        'quantity' => NumberParser::parse($h),
                        'unit_price' => NumberParser::parse($sheet->getCell("I$r")->getCalculatedValue()),
                        'delivery_date' => $this->date($sheet, "J$r"),
                        'notes' => trim((string) $sheet->getCell("K$r")->getValue()) ?: null,
                    ]
                    : [
                        'available' => ! in_array(mb_strtolower(trim((string) $h)), ['nu', 'n', 'no', '0'], true),
                        'unit_price' => NumberParser::parse($sheet->getCell("I$r")->getCalculatedValue()),
                        'delivery_days' => is_numeric($d = $sheet->getCell("J$r")->getCalculatedValue()) ? (int) $d : null,
                        'notes' => trim((string) $sheet->getCell("K$r")->getValue()) ?: null,
                    ];
            } elseif (str_starts_with($label, 'transport')) {
                $transport = NumberParser::parse($sheet->getCell("I$r")->getCalculatedValue());
            } elseif (str_starts_with($label, 'oferta e valabil')) {
                $validUntil = $this->date($sheet, "I$r");
            }
        }

        return [
            'type' => $type,
            'id' => (int) $mark->getCell('A2')->getValue(),
            'ref' => (string) $mark->getCell('A3')->getValue(),
            'tenant' => (int) $mark->getCell('A4')->getValue(),
            'rows' => $rows,
            'transport' => $transport,
            'valid_until' => $validUntil,
        ];
    }

    private function date(Worksheet $sheet, string $cell): ?string
    {
        $value = $sheet->getCell($cell)->getValue();
        if (is_numeric($value) && (float) $value > 30000) {   // dată Excel (număr de zile)
            return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        return DateParser::parse($value);
    }

    /** @return array{0: Spreadsheet, 1: Worksheet} */
    private function book(string $title, string $heading, array $info): array
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle($title);
        $sheet->setCellValue('B1', $heading);
        $sheet->getStyle('B1')->getFont()->setBold(true)->setSize(15);
        foreach ($info as $i => [$label, $value]) {
            $sheet->setCellValue('B'.($i + 2), $label);
            $sheet->setCellValue('D'.($i + 2), $value);
            $sheet->getStyle('B'.($i + 2))->getFont()->setBold($value !== '');
        }

        return [$book, $sheet];
    }

    private function table(Worksheet $sheet, int $headerRow, array $header, array $rows, string $fillFrom): int
    {
        $sheet->fromArray($header, null, "A$headerRow");
        $first = $headerRow + 1;
        foreach ($rows as $i => $row) {
            $sheet->fromArray($row, null, 'A'.($first + $i), true);
        }
        $last = max($first, $first + count($rows) - 1);

        ExcelExport::styleTable($sheet, $headerRow, count($header), $last, autoFilter: false);
        $sheet->getStyle("{$fillFrom}{$first}:K{$last}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::FILL);

        // lățimi fixe (titlul și instrucțiunile de sus nu mai lățesc coloana „Nr.”); antetul pe două rânduri
        $widths = ['A' => 6, 'B' => 5, 'C' => 12, 'D' => 42, 'E' => 12, 'F' => 7, 'G' => 13, 'H' => 13, 'I' => 15, 'J' => 16, 'K' => 32];
        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setAutoSize(false)->setWidth($width);
        }
        $sheet->getColumnDimension('A')->setVisible(false);
        $sheet->getStyle("A{$headerRow}:K{$headerRow}")->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension($headerRow)->setRowHeight(32);
        $sheet->getStyle("B{$first}:B{$last}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("J{$first}:J{$last}")->getNumberFormat()->setFormatCode('dd.mm.yyyy');
        $sheet->freezePane('A'.$first);

        return $last;
    }

    private function mark(Spreadsheet $book, array $values): void
    {
        $mark = $book->createSheet()->setTitle(self::MARK);
        foreach (array_values($values) as $i => $v) {
            $mark->setCellValueExplicit('A'.($i + 1), (string) $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $mark->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
        $book->setActiveSheetIndex(0);
    }

    private function binary(Spreadsheet $book): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ss');
        IOFactory::createWriter($book, 'Xlsx')->save($tmp);
        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $content;
    }
}
