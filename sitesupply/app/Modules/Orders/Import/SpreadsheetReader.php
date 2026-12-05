<?php

namespace App\Modules\Orders\Import;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;

/**
 * Citește prima foaie dintr-un fișier Excel (xlsx, xls) sau CSV și găsește rândul de antet.
 */
class SpreadsheetReader
{
    /** Cuvinte care indică un rând de antet. */
    private const HEADER_HINTS = ['cod', 'denumire', 'produs', 'cantitate', 'cant', 'um', 'pret', 'articol', 'descriere', 'qty', 'material'];

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, total: int}
     */
    public function read(string $path, int $maxRows = 1000): array
    {
        $reader = IOFactory::createReaderForFile($path);

        if ($reader instanceof Csv && method_exists(Csv::class, 'guessEncoding')) {
            $reader->setInputEncoding(Csv::guessEncoding($path));
        }

        $reader->setReadDataOnly(true);

        $data = $reader->load($path)->getActiveSheet()->toArray(null, true, false, false);

        // elimină rândurile complet goale, păstrând ordinea
        $data = array_values(array_filter($data, fn ($row) => $this->filledCells($row) > 0));

        if ($data === []) {
            return ['headers' => [], 'rows' => [], 'total' => 0];
        }

        $headerIndex = $this->detectHeaderRow($data);
        $width = max(array_map('count', $data));

        $headers = [];
        foreach (range(0, $width - 1) as $i) {
            $value = trim((string) ($data[$headerIndex][$i] ?? ''));
            $headers[$i] = $value !== '' ? $value : 'Coloana '.($i + 1);
        }

        $rows = array_slice($data, $headerIndex + 1);
        $total = count($rows);

        $rows = array_map(
            fn ($row) => array_map(fn ($i) => $row[$i] ?? null, range(0, $width - 1)),
            array_slice($rows, 0, $maxRows)
        );

        return ['headers' => $headers, 'rows' => $rows, 'total' => $total];
    }

    /**
     * @param  array<int, array<int, mixed>>  $data
     */
    private function detectHeaderRow(array $data): int
    {
        foreach (array_slice($data, 0, 15, true) as $index => $row) {
            $texts = array_filter($row, fn ($v) => is_string($v) && trim($v) !== '' && ! is_numeric(trim($v)));

            if (count($texts) < 2) {
                continue;
            }

            foreach ($texts as $text) {
                $normalized = ColumnMapper::normalize($text);
                foreach (self::HEADER_HINTS as $hint) {
                    if (preg_match('/\b'.preg_quote($hint, '/').'\b/', $normalized)) {
                        return $index;
                    }
                }
            }
        }

        return 0;
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function filledCells(array $row): int
    {
        return count(array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== ''));
    }
}
