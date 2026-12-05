<?php

namespace App\Modules\Suppliers\Matching;

use App\Modules\Suppliers\Models\SupplierProduct;

/**
 * Rezultatul potrivirii unui rând de pe un document de furnizor cu un produs din catalog.
 */
final class MatchResult
{
    public const EAN = 'ean';

    public const SUPPLIER_CODE = 'cod_furnizor';

    public const INTERNAL_CODE = 'cod_intern';

    public const NAME = 'denumire';

    public const SIMILAR = 'similar';

    /**
     * @param  array<int, array{product_id: int, name: string, score: float}>  $candidates
     */
    public function __construct(
        public readonly ?int $productId,
        public readonly ?string $method,
        public readonly float $score,
        public readonly ?SupplierProduct $supplierProduct = null,
        public readonly array $candidates = [],
    ) {}

    public static function none(array $candidates = []): self
    {
        return new self(null, null, 0.0, null, $candidates);
    }

    public function found(): bool
    {
        return $this->productId !== null;
    }

    /** Potrivirile exacte nu mai cer verificare; cele după denumire asemănătoare da. */
    public function isCertain(): bool
    {
        return $this->found() && $this->method !== self::SIMILAR;
    }

    public static function methodLabel(?string $method): string
    {
        return match ($method) {
            self::EAN => 'EAN',
            self::SUPPLIER_CODE => 'cod furnizor',
            self::INTERNAL_CODE => 'cod intern',
            self::NAME => 'denumire',
            self::SIMILAR => 'denumire asemănătoare',
            'manual' => 'ales manual',
            default => '—',
        };
    }
}
