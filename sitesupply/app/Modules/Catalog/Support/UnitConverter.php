<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\UnitConversion;

/**
 * Conversii de unități: cele generale (t ↔ kg, mc ↔ l) plus cele trecute pe material
 * (palet ↔ sac, sac ↔ kg, rolă ↔ m …). Încearcă și drumul invers și un pas intermediar.
 */
class UnitConverter
{
    /** @var array<string, float> „from>to” => factor */
    public const GENERAL = [
        't>kg' => 1000,
        'mc>l' => 1000,
    ];

    /** @var array<int, array<string, float>> */
    private array $cache = [];

    /** Cantitatea convertită sau null dacă nu se știe conversia. */
    public function convert(float $quantity, Unit|string|null $from, Unit|string|null $to, ?int $productId = null): ?float
    {
        $factor = $this->factor($from, $to, $productId);

        return $factor === null ? null : round($quantity * $factor, 4);
    }

    public function factor(Unit|string|null $from, Unit|string|null $to, ?int $productId = null): ?float
    {
        $from = $from instanceof Unit ? $from->value : $from;
        $to = $to instanceof Unit ? $to->value : $to;

        if (! $from || ! $to) {
            return null;
        }
        if ($from === $to) {
            return 1.0;
        }

        $table = $this->table($productId);

        if (isset($table["$from>$to"])) {
            return $table["$from>$to"];
        }

        // un pas intermediar: palet → sac → kg
        foreach ($table as $key => $f) {
            [$a, $b] = explode('>', $key);
            if ($a === $from && isset($table["$b>$to"])) {
                return $f * $table["$b>$to"];
            }
        }

        return null;
    }

    /** @return array<string, float> inclusiv inversele */
    private function table(?int $productId): array
    {
        $key = $productId ?? 0;

        if (! isset($this->cache[$key])) {
            $pairs = self::GENERAL;

            if ($productId) {
                foreach (UnitConversion::query()->where('product_id', $productId)->get() as $c) {
                    if ($c->factor > 0) {
                        $pairs[$c->from_unit.'>'.$c->to_unit] = $c->factor;
                    }
                }
            }

            $table = [];
            foreach ($pairs as $k => $f) {
                [$a, $b] = explode('>', $k);
                $table["$a>$b"] = (float) $f;
                $table["$b>$a"] ??= 1 / (float) $f;
            }
            $this->cache[$key] = $table;
        }

        return $this->cache[$key];
    }

    public function forget(): void
    {
        $this->cache = [];
    }
}
