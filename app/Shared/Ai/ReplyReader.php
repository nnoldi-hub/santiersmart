<?php

namespace App\Shared\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Citește răspunsul liber al unui furnizor („ciment 50 lei sac livrare imediată, plasa 100 lei în 2 zile, transport 50”)
 * și îl pune pe liniile noastre: disponibil, cantitate, preț, termen. Folosește Claude (cheia de la citirea avizelor).
 * Rezultatul e doar o propunere: omul o verifică și o aplică.
 */
class ReplyReader
{
    private const PROMPT = <<<'TXT'
Ești asistentul departamentului de aprovizionare al unei firme de construcții din România.
Mai jos e lista de materiale pe care am trimis-o furnizorului (comandă sau cerere de ofertă) și răspunsul lui, scris liber
(email, text, PDF sau Excel în alt format decât al nostru). Pune răspunsul pe liniile noastre. Reguli:
- line = numărul liniei din lista noastră. Potrivește după denumire, cod, sinonime și abrevieri („plasa”, „plasă sudată 5” …).
  Nu pune pe o linie ce nu i se potrivește; ce nu se potrivește cu nimic pune în unmatched.
- available = false doar dacă furnizorul spune clar că nu are / nu poate livra materialul.
- quantity = cantitatea pe care o confirmă furnizorul, în UM-ul nostru; dacă nu spune altă cantitate, lasă gol.
- unit_price = prețul unitar în lei FĂRĂ TVA, pentru UM-ul nostru. Dacă scrie că prețul e cu TVA, împarte la 1,21 și scrie în note.
  Dacă prețul e pe altă unitate (ex. pe palet, pe tonă) și nu se poate converti sigur, lasă gol și explică în note.
  Numerele românești: virgula e separator zecimal (1.234,50 = 1234.5).
- delivery_date = data livrării, AAAA-LL-ZZ. „Imediat”, „azi”, „din stoc” = data răspunsului; „mâine” = +1 zi; „în N zile” = +N zile
  (zile calendaristice) față de data răspunsului. Dacă nu se poate afla o dată, lasă gol.
- transport_cost = costul transportului în lei (total), dacă e menționat; „transport gratuit / inclus” = 0.
- summary = o propoziție scurtă cu ce a răspuns furnizorul. confidence pe linie: 0–1.
TXT;

    public function enabled(): bool
    {
        return (string) config('sitesupply.ocr.claude.key') !== '';
    }

    /**
     * @param  array<int, array{line: int, name: string, code: ?string, quantity: float, unit: string, needed_by: ?string}>  $lines
     * @param  array{data: string, mime: string, name: string}|null  $attachment  PDF (trimis ca document) sau text (Excel convertit)
     * @return array{lines: array<int, array<string, mixed>>, transport_cost: ?float, summary: ?string, unmatched: array<int, string>}
     */
    public function read(string $reply, array $lines, string $receivedOn, string $documentLabel, ?array $attachment = null): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('Citirea automată nu e configurată (lipsește ANTHROPIC_API_KEY în .env).');
        }

        $list = collect($lines)->map(fn ($l) => $l['line'].'. '.$l['name'].($l['code'] ? ' (cod '.$l['code'].')' : '')
            .' – '.rtrim(rtrim(number_format($l['quantity'], 3, '.', ''), '0'), '.').' '.$l['unit']
            .($l['needed_by'] ? ', necesar până pe '.$l['needed_by'] : ''))->implode("\n");

        $content = [];
        if ($attachment && $attachment['mime'] === 'application/pdf') {
            $content[] = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($attachment['data'])]];
        }
        $content[] = ['type' => 'text', 'text' => self::PROMPT
            ."\n\nDocumentul nostru: {$documentLabel}. Data răspunsului: {$receivedOn}.\n\nLista noastră:\n{$list}"
            ."\n\nRăspunsul furnizorului:\n".($reply !== '' ? $reply : '(fără text – vezi atașamentul)')
            .($attachment && $attachment['mime'] !== 'application/pdf' ? "\n\nAtașament „{$attachment['name']}” (convertit în text):\n".mb_substr($attachment['data'], 0, 20000) : '')];

        $response = Http::withHeaders([
            'x-api-key' => (string) config('sitesupply.ocr.claude.key'),
            'anthropic-version' => '2023-06-01',
        ])->timeout(90)->post('https://api.anthropic.com/v1/messages', [
            'model' => (string) config('sitesupply.ocr.claude.model', 'claude-haiku-5-5'),
            'max_tokens' => 4096,
            'tools' => [['name' => 'raspuns', 'description' => 'Răspunsul furnizorului pus pe liniile noastre', 'input_schema' => self::schema()]],
            'tool_choice' => ['type' => 'tool', 'name' => 'raspuns'],
            'messages' => [['role' => 'user', 'content' => $content]],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Claude a refuzat cererea ('.$response->status().'): '.mb_substr((string) $response->json('error.message', $response->body()), 0, 300));
        }

        foreach ((array) $response->json('content', []) as $part) {
            if (($part['type'] ?? '') === 'tool_use') {
                return $this->normalize((array) ($part['input'] ?? []), count($lines));
            }
        }

        throw new RuntimeException('Claude nu a întors date structurate.');
    }

    /** @return array{lines: array<int, array<string, mixed>>, transport_cost: ?float, summary: ?string, unmatched: array<int, string>} */
    public function normalize(array $data, int $lineCount): array
    {
        $lines = [];
        foreach ((array) ($data['lines'] ?? []) as $row) {
            $n = (int) ($row['line'] ?? 0);
            if ($n < 1 || $n > $lineCount) {
                continue;
            }
            $date = (string) ($row['delivery_date'] ?? '');
            $lines[$n] = [
                'available' => ($row['available'] ?? true) !== false,
                'quantity' => is_numeric($row['quantity'] ?? null) ? round((float) $row['quantity'], 3) : null,
                'unit_price' => is_numeric($row['unit_price'] ?? null) && $row['unit_price'] >= 0 ? round((float) $row['unit_price'], 4) : null,
                'delivery_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
                'note' => mb_substr(trim((string) ($row['note'] ?? '')), 0, 190) ?: null,
                'confidence' => is_numeric($row['confidence'] ?? null) ? max(0.0, min(1.0, (float) $row['confidence'])) : null,
            ];
        }

        return [
            'lines' => $lines,
            'transport_cost' => is_numeric($data['transport_cost'] ?? null) ? round((float) $data['transport_cost'], 2) : null,
            'summary' => mb_substr(trim((string) ($data['summary'] ?? '')), 0, 500) ?: null,
            'unmatched' => array_values(array_filter(array_map(fn ($t) => mb_substr(trim((string) $t), 0, 190), (array) ($data['unmatched'] ?? [])))),
        ];
    }

    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'lines' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'line' => ['type' => 'integer', 'description' => 'Numărul liniei din lista noastră'],
                    'available' => ['type' => 'boolean'],
                    'quantity' => ['type' => 'number'],
                    'unit_price' => ['type' => 'number', 'description' => 'Lei fără TVA, pe UM-ul nostru'],
                    'delivery_date' => ['type' => 'string', 'description' => 'AAAA-LL-ZZ'],
                    'note' => ['type' => 'string'],
                    'confidence' => ['type' => 'number'],
                ], 'required' => ['line']]],
                'transport_cost' => ['type' => 'number'],
                'summary' => ['type' => 'string'],
                'unmatched' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['lines'],
        ];
    }
}
