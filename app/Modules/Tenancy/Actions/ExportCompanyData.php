<?php

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * „Descarcă toate datele firmei”: un fișier Excel cu câte o foaie pe tip de date
 * (șantiere, furnizori, materiale, comenzi, recepții, facturi …), doar ale firmei curente.
 * Fără parole, tokenuri sau setări interne.
 */
class ExportCompanyData
{
    /** tabel => denumirea foii (ordinea din fișier) */
    public const TABLES = [
        'sites' => 'Șantiere',
        'site_requirements' => 'Necesar',
        'suppliers' => 'Furnizori',
        'products' => 'Materiale',
        'supplier_products' => 'Coduri furnizori',
        'unit_conversions' => 'Conversii unități',
        'orders' => 'Comenzi',
        'order_lines' => 'Linii comenzi',
        'confirmations' => 'Confirmări',
        'confirmation_lines' => 'Linii confirmări',
        'delivery_notes' => 'Recepții',
        'delivery_lines' => 'Linii recepții',
        'invoices' => 'Facturi',
        'invoice_lines' => 'Linii facturi',
        'quote_requests' => 'Cereri de ofertă',
        'quote_request_lines' => 'Linii cereri ofertă',
        'quote_responses' => 'Oferte primite',
        'stock_movements' => 'Mișcări stoc',
        'tools' => 'Scule',
        'tool_assignments' => 'Scule date',
        'work_phases' => 'Etape lucrări',
        'site_phases' => 'Etape pe șantiere',
        'reminders' => 'Mementouri',
        'users' => 'Utilizatori',
        'audit_logs' => 'Jurnal modificări',
    ];

    private const HIDDEN = '/(password|remember_token|token|secret|^settings$|two_factor)/i';

    /** @return string calea fișierului temporar */
    public function handle(Tenant $tenant): string
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        $book->getProperties()->setTitle('Datele firmei '.$tenant->name)->setCreator(config('app.name'));

        $this->sheet($book, 'Firma', [collect($tenant->getAttributes())->except(['settings'])->all()]);

        foreach (self::TABLES as $table => $title) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tenant_id')) {
                continue;
            }
            $rows = DB::table($table)->where('tenant_id', $tenant->id)->orderBy('id')->get()
                ->map(fn ($r) => collect((array) $r)->reject(fn ($v, $k) => preg_match(self::HIDDEN, (string) $k) || $k === 'tenant_id')->all())
                ->all();
            if ($rows !== []) {
                $this->sheet($book, $title, $rows);
            }
        }

        $path = sys_get_temp_dir().'/date-firma-'.Str::slug($tenant->name).'-'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }

    /** @param list<array<string, mixed>> $rows */
    private function sheet(Spreadsheet $book, string $title, array $rows): void
    {
        $sheet = $book->createSheet();
        $sheet->setTitle(mb_substr($title, 0, 31));
        $headers = array_keys($rows[0]);
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('1:1')->getFont()->setBold(true);
        foreach (array_values($rows) as $i => $row) {
            foreach ($headers as $c => $h) {
                $value = $row[$h] ?? null;
                if ($value === null) {
                    continue;
                }
                $value = is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);
                $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c + 1).($i + 2);
                // textele care încep cu = + - @ rămân text (nu devin formule când se deschide fișierul)
                if (is_string($value) && ! is_numeric($value) && preg_match('/^[=+\-@]/', $value)) {
                    $sheet->setCellValueExplicit($cell, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cell, $value);
                }
            }
        }
        $sheet->freezePane('A2');
        foreach (range(1, min(count($headers), 40)) as $col) {
            $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
        }
    }
}
