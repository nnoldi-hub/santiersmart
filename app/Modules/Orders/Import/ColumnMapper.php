<?php

namespace App\Modules\Orders\Import;

use Illuminate\Support\Str;

/**
 * Ghicește ce coloană din Excel corespunde fiecărui câmp al liniei de comandă.
 * Utilizatorul poate corecta maparea; ea se salvează per furnizor.
 */
class ColumnMapper
{
    /** Câmpurile pe care le poate importa o linie de comandă. */
    public const FIELDS = [
        'code' => 'Cod produs',
        'name' => 'Denumire produs',
        'quantity' => 'Cantitate',
        'unit' => 'Unitate de măsură',
        'unit_price' => 'Preț unitar',
        'needed_by' => 'Data necesară',
        'notes' => 'Observații',
    ];

    /** Ordinea contează: câmpurile mai specifice se mapează primele. */
    private const KEYWORDS = [
        'quantity' => ['cantitate', 'cant', 'qty', 'cantit', 'buc comandate', 'nr buc'],
        'unit' => ['um', 'u m', 'u/m', 'unitate', 'unit', 'unitate masura'],
        'unit_price' => ['pret unitar', 'pret', 'pu', 'price', 'pret fara tva'],
        'code' => ['cod produs', 'cod articol', 'cod intern', 'cod', 'code', 'sku', 'ean'],
        'name' => ['denumire', 'produs', 'descriere', 'material', 'articol', 'name', 'denumire produs'],
        'needed_by' => ['data necesara', 'necesar', 'termen', 'data livrare', 'data'],
        'notes' => ['observatii', 'obs', 'mentiuni', 'note', 'comentarii'],
    ];

    /** Câmpurile unei confirmări de la furnizor. */
    public const CONFIRMATION_FIELDS = [
        'code' => 'Cod produs (furnizor)',
        'ean' => 'EAN / cod de bare',
        'name' => 'Denumire produs',
        'quantity' => 'Cantitate confirmată',
        'unit' => 'Unitate de măsură',
        'delivery_date' => 'Termen de livrare',
    ];

    public const CONFIRMATION_KEYWORDS = [
        'ean' => ['ean', 'cod bare', 'cod de bare', 'barcode', 'gtin'],
        'quantity' => ['cantitate confirmata', 'cant confirmata', 'confirmat', 'cantitate', 'cant', 'qty'],
        'unit' => ['um', 'u m', 'u/m', 'unitate', 'unit'],
        'delivery_date' => ['termen livrare', 'termen', 'data livrare', 'livrare', 'data'],
        'code' => ['cod furnizor', 'cod articol', 'cod produs', 'cod', 'sku', 'articol nr', 'code'],
        'name' => ['denumire', 'produs', 'descriere', 'articol', 'material', 'name'],
    ];

    /**
     * @param  array<int, string>  $headers
     * @param  array<string, array<int, string>>|null  $keywordSet  implicit: câmpurile unei comenzi
     * @return array<string, int|null>
     */
    public function guess(array $headers, ?array $keywordSet = null): array
    {
        $keywordSet ??= self::KEYWORDS;
        $normalized = array_map([self::class, 'normalize'], $headers);
        $mapping = array_fill_keys(array_keys($keywordSet), null);
        $used = [];

        foreach ($keywordSet as $field => $keywords) {
            // 1) potrivire exactă   2) cuvânt conținut
            foreach ([true, false] as $exact) {
                if ($mapping[$field] !== null) {
                    break;
                }
                foreach ($keywords as $keyword) {
                    foreach ($normalized as $index => $header) {
                        if (in_array($index, $used, true)) {
                            continue;
                        }
                        $match = $exact
                            ? $header === $keyword
                            : (bool) preg_match('/(^|\s)'.preg_quote($keyword, '/').'(\s|$)/', $header);

                        if ($match) {
                            $mapping[$field] = $index;
                            $used[] = $index;
                            break 2;
                        }
                    }
                }
            }
        }

        return $mapping;
    }

    public static function normalize(string $text): string
    {
        return Str::of(Str::ascii($text))
            ->lower()
            ->replaceMatches('/[^a-z0-9\/]+/', ' ')
            ->squish()
            ->toString();
    }
}
