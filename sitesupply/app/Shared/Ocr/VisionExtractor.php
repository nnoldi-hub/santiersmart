<?php

namespace App\Shared\Ocr;

use RuntimeException;

/**
 * Citire cu un model AI cu vedere (Claude, Gemini): primește poza / PDF-ul avizului și întoarce direct
 * datele structurate. Spre deosebire de OCR-ul clasic, înțelege și corecturile scrise de mână
 * (cantitate tăiată și rescrisă, „LIPSĂ”), cerute explicit în instrucțiuni.
 */
abstract class VisionExtractor implements DocumentExtractor
{
    public const PROMPT = <<<'TXT'
Ești un asistent care citește avize de însoțire a mărfii / procese-verbale de predare-primire de pe șantiere din România.
Citește documentul și completează câmpurile cerute. Reguli:
- supplier_name / supplier_tax_id: furnizorul (emitentul), nu clientul. CUI fără „RO”.
- number: numărul avizului / procesului verbal / documentului; date: data documentului, format AAAA-LL-ZZ.
- items: fiecare rând de marfă, în ordinea din document. code = codul produsului de pe document (dacă există), description = denumirea exact ca pe document, unit = UM de pe document (buc, sac, kg, m, mp, mc, rol, set, l, to …).
- quantity = cantitatea EFECTIV PRIMITĂ: dacă pe rând e o corectură scrisă de mână (cantitate tăiată și alta scrisă alături), folosește cantitatea scrisă de mână și pune în note „corectat de mână: X în loc de Y”. Dacă rândul e marcat de mână „LIPSĂ”/„lipsa”/„0”/tăiat complet, quantity = 0 și note = „LIPSĂ”. O simplă bifă (✓) înseamnă primit integral, la cantitatea tipărită.
- Numerele românești: virgula e separator zecimal (1.500,00 = 1500). Nu inventa rânduri; ignoră totalurile și greutățile.
- confidence: 0–1, cât de sigur ești de cantitatea și denumirea rândului (scade-l pentru scris greu lizibil).
TXT;

    /** Schema JSON a răspunsului (comună). */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'supplier_name' => ['type' => 'string', 'description' => 'Furnizorul / emitentul'],
                'supplier_tax_id' => ['type' => 'string', 'description' => 'CUI furnizor, fără RO'],
                'number' => ['type' => 'string', 'description' => 'Număr aviz / document'],
                'date' => ['type' => 'string', 'description' => 'Data documentului, AAAA-LL-ZZ'],
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'code' => ['type' => 'string'],
                            'description' => ['type' => 'string'],
                            'quantity' => ['type' => 'number'],
                            'unit' => ['type' => 'string'],
                            'note' => ['type' => 'string'],
                            'confidence' => ['type' => 'number'],
                        ],
                        'required' => ['description', 'quantity'],
                    ],
                ],
            ],
            'required' => ['items'],
        ];
    }

    public function __construct(
        protected readonly string $key,
        protected readonly string $model,
    ) {}

    public function isEnabled(): bool
    {
        return $this->key !== '';
    }

    /** Trimite documentul la serviciu și întoarce datele (structura din schema()). @return array<string, mixed> */
    abstract protected function request(string $data, string $mime): array;

    public function extract(string $path, array $context = []): ExtractedDocument
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException($this->name().' nu este configurat (lipsește cheia API).');
        }

        [$data, $mime] = $this->prepare($path);
        $result = $this->request($data, $mime);

        $items = [];
        foreach ((array) ($result['items'] ?? []) as $row) {
            if (! is_array($row) || trim((string) ($row['description'] ?? $row['code'] ?? '')) === '') {
                continue;
            }
            $note = trim((string) ($row['note'] ?? ''));
            $items[] = [
                'code' => ($c = trim((string) ($row['code'] ?? ''))) !== '' ? $c : null,
                'description' => trim((string) ($row['description'] ?? '')).($note !== '' ? ' ['.$note.']' : ''),
                'quantity' => isset($row['quantity']) && is_numeric($row['quantity']) ? (float) $row['quantity'] : null,
                'unit' => ($u = trim((string) ($row['unit'] ?? ''))) !== '' ? $u : null,
                // corecturile de mână se verifică obligatoriu
                'confidence' => $note !== '' ? min(0.6, (float) ($row['confidence'] ?? 0.6)) : max(0.0, min(1.0, (float) ($row['confidence'] ?? 0.9))),
            ];
        }

        $date = (string) ($result['date'] ?? '');

        return new ExtractedDocument(
            supplierName: ($result['supplier_name'] ?? '') ?: null,
            supplierTaxId: ($tax = preg_replace('/\D/', '', (string) ($result['supplier_tax_id'] ?? ''))) !== '' ? $tax : null,
            number: ($result['number'] ?? '') ?: null,
            date: preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
            items: $items,
            pages: 1,
            fieldConfidence: ['number' => 0.9, 'date' => 0.9, 'supplier' => 0.9],
            driver: $this->driverKey(),
        );
    }

    abstract protected function driverKey(): string;

    /**
     * Pozele mari se micșorează (max. 2000 px pe latura lungă, JPEG): costă mai puțin și se trimit mai repede.
     *
     * @return array{0: string, 1: string}  [conținut binar, tip MIME]
     */
    protected function prepare(string $path): array
    {
        $raw = (string) file_get_contents($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($raw) ?: 'application/octet-stream';

        if ($mime === 'application/pdf') {
            return [$raw, $mime];
        }

        if (! str_starts_with($mime, 'image/')) {
            throw new RuntimeException('Tip de fișier necunoscut pentru citire: '.$mime);
        }

        if (in_array($mime, ['image/heic', 'image/heif'], true)) {
            throw new RuntimeException('Pozele HEIC (iPhone) nu pot fi citite automat. În iPhone: Setări → Cameră → Formate → „Cel mai compatibil”.');
        }

        if (! function_exists('imagecreatefromstring') || ! ($image = @imagecreatefromstring($raw))) {
            return [$raw, $mime];
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 2000 / max($width, $height));

        if ($scale < 1 || $mime !== 'image/jpeg') {
            $resized = imagescale($image, (int) round($width * $scale), (int) round($height * $scale));
            ob_start();
            imagejpeg($resized ?: $image, null, 85);
            $raw = (string) ob_get_clean();
            $mime = 'image/jpeg';
        }

        return [$raw, $mime];
    }
}
