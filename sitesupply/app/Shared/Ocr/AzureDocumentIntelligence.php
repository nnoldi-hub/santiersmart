<?php

namespace App\Shared\Ocr;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Azure AI Document Intelligence (REST, v4.0 GA – api-version 2024-11-30).
 *
 * Folosește implicit modelul „prebuilt-invoice”, care recunoaște și avizele de însoțire:
 * furnizor, număr, dată și tabelul de articole (cod, descriere, cantitate, UM).
 * Analiza e asincronă: POST → header Operation-Location → GET până la status „succeeded”.
 */
class AzureDocumentIntelligence implements DocumentExtractor
{
    public function __construct(
        private readonly string $endpoint,
        private readonly string $key,
        private readonly string $model = 'prebuilt-invoice',
        private readonly string $apiVersion = '2024-11-30',
        private readonly int $pollSeconds = 2,
        private readonly int $timeoutSeconds = 90,
    ) {}

    public function name(): string
    {
        return 'Azure Document Intelligence';
    }

    public function isEnabled(): bool
    {
        return $this->endpoint !== '' && $this->key !== '';
    }

    public function extract(string $path, array $context = []): ExtractedDocument
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('Azure Document Intelligence nu este configurat (endpoint / cheie).');
        }

        $url = rtrim($this->endpoint, '/')."/documentintelligence/documentModels/{$this->model}:analyze?api-version={$this->apiVersion}&locale=ro-RO";

        $response = Http::withHeaders(['Ocp-Apim-Subscription-Key' => $this->key])
            ->timeout(60)
            ->withBody((string) file_get_contents($path), $this->mimeType($path))
            ->post($url);

        if ($response->status() !== 202) {
            throw new RuntimeException('Azure a refuzat documentul ('.$response->status().'): '.mb_substr($response->body(), 0, 300));
        }

        $operation = $response->header('Operation-Location');
        if (! $operation) {
            throw new RuntimeException('Azure nu a returnat Operation-Location.');
        }

        $deadline = time() + $this->timeoutSeconds;

        do {
            if ($this->pollSeconds > 0) {
                sleep($this->pollSeconds);
            }

            $result = Http::withHeaders(['Ocp-Apim-Subscription-Key' => $this->key])->timeout(30)->get($operation);
            $status = $result->json('status');

            if ($status === 'succeeded') {
                return $this->parse($result->json('analyzeResult') ?? []);
            }

            if ($status === 'failed') {
                throw new RuntimeException('Analiza Azure a eșuat: '.json_encode($result->json('error'), JSON_UNESCAPED_UNICODE));
            }
        } while (time() < $deadline);

        throw new RuntimeException('Analiza Azure nu s-a terminat în '.$this->timeoutSeconds.' secunde.');
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function parse(array $result): ExtractedDocument
    {
        $fields = data_get($result, 'documents.0.fields', []);

        $items = [];
        foreach (data_get($fields, 'Items.valueArray', []) as $item) {
            $obj = $item['valueObject'] ?? [];

            $quantity = data_get($obj, 'Quantity.valueNumber');
            if ($quantity === null && ($q = data_get($obj, 'Quantity.content')) !== null) {
                $quantity = \App\Shared\Support\NumberParser::parse($q);
            }

            $items[] = [
                'code' => $this->text($obj, 'ProductCode'),
                'description' => $this->text($obj, 'Description'),
                'quantity' => $quantity !== null ? (float) $quantity : null,
                'unit' => $this->text($obj, 'Unit'),
                'confidence' => (float) ($item['confidence'] ?? data_get($obj, 'Quantity.confidence', 0)),
            ];
        }

        return new ExtractedDocument(
            supplierName: $this->text($fields, 'VendorName'),
            supplierTaxId: $this->text($fields, 'VendorTaxId'),
            number: $this->text($fields, 'InvoiceId') ?? $this->text($fields, 'PurchaseOrder'),
            date: data_get($fields, 'InvoiceDate.valueDate') ?? data_get($fields, 'ServiceStartDate.valueDate'),
            items: $items,
            pages: max(1, count(data_get($result, 'pages', []))),
            fieldConfidence: array_filter([
                'number' => data_get($fields, 'InvoiceId.confidence'),
                'date' => data_get($fields, 'InvoiceDate.confidence'),
                'supplier' => data_get($fields, 'VendorName.confidence'),
            ], fn ($v) => $v !== null),
            driver: 'azure',
        );
    }

    private function text(array $fields, string $name): ?string
    {
        $value = data_get($fields, "$name.valueString") ?? data_get($fields, "$name.content");
        $value = is_string($value) ? trim(preg_replace('/\s+/', ' ', $value) ?? '') : null;

        return $value === '' ? null : $value;
    }

    private function mimeType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'heic', 'heif' => 'image/heif',
            'webp' => 'image/webp',
            'tif', 'tiff' => 'image/tiff',
            default => 'image/jpeg',
        };
    }
}
