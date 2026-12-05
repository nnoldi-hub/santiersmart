<?php

namespace App\Shared\Ocr;

/**
 * Ce s-a citit de pe un document (aviz, factură), indiferent de serviciul OCR folosit.
 */
final class ExtractedDocument
{
    /**
     * @param  array<int, array{code: ?string, description: ?string, quantity: ?float, unit: ?string, confidence: float}>  $items
     * @param  array<string, float>  $fieldConfidence  încrederea pe câmpurile de antet (number, date, supplier)
     */
    public function __construct(
        public readonly ?string $supplierName = null,
        public readonly ?string $supplierTaxId = null,
        public readonly ?string $number = null,
        public readonly ?string $date = null,
        public readonly array $items = [],
        public readonly int $pages = 1,
        public readonly array $fieldConfidence = [],
        public readonly string $driver = 'none',
    ) {}

    /**
     * @param  array<string, mixed>  $data  rezultatul toArray()
     */
    public static function fromArray(array $data): self
    {
        return new self(
            supplierName: $data['supplier_name'] ?? null,
            supplierTaxId: $data['supplier_tax_id'] ?? null,
            number: $data['number'] ?? null,
            date: $data['date'] ?? null,
            items: $data['items'] ?? [],
            pages: (int) ($data['pages'] ?? 0),
            fieldConfidence: $data['field_confidence'] ?? [],
            driver: $data['driver'] ?? 'none',
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'supplier_name' => $this->supplierName,
            'supplier_tax_id' => $this->supplierTaxId,
            'number' => $this->number,
            'date' => $this->date,
            'items' => $this->items,
            'pages' => $this->pages,
            'field_confidence' => $this->fieldConfidence,
            'driver' => $this->driver,
        ];
    }
}
