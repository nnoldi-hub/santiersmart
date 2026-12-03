<?php

namespace App\Modules\Suppliers\Matching;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Suppliers\Models\SupplierProduct;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Motorul de potrivire, în trepte:
 *   1. EAN exact (catalogul furnizorului)
 *   2. cod furnizor exact (catalogul furnizorului)
 *   3. cod intern exact (catalogul nostru)
 *   4. denumire exactă (la furnizor sau la noi), după normalizare
 *   5. denumire asemănătoare (scor ≥ prag) → necesită confirmare
 *
 * Fiecare alegere manuală se salvează cu learn(), deci următorul document se potrivește singur.
 */
class ProductMatcher
{
    public const SIMILAR_THRESHOLD = 0.72;

    public const CANDIDATE_THRESHOLD = 0.35;

    /** @var array<int, Collection<int, SupplierProduct>> */
    private array $supplierCatalog = [];

    /** @var Collection<int, Product>|null */
    private ?Collection $products = null;

    /**
     * @param  array<int, int>|null  $restrictTo  doar aceste produse (ex. cele de pe comandă)
     */
    public function match(Supplier $supplier, ?string $code, ?string $ean, ?string $name, ?array $restrictTo = null): MatchResult
    {
        $code = $this->clean($code);
        $ean = $this->cleanEan($ean);
        $name = $this->clean($name);
        $allowed = fn (?int $productId) => $productId !== null && ($restrictTo === null || in_array($productId, $restrictTo, true));

        $catalog = $this->catalogFor($supplier);
        $products = $this->products();

        if ($ean) {
            $sp = $catalog->first(fn (SupplierProduct $s) => $s->ean && $this->cleanEan($s->ean) === $ean);
            if ($sp && $allowed((int) $sp->product_id)) {
                return new MatchResult((int) $sp->product_id, MatchResult::EAN, 1.0, $sp);
            }
        }

        if ($code) {
            $key = mb_strtolower($code);

            $sp = $catalog->first(fn (SupplierProduct $s) => $s->supplier_code && mb_strtolower(trim($s->supplier_code)) === $key);
            if ($sp && $allowed((int) $sp->product_id)) {
                return new MatchResult((int) $sp->product_id, MatchResult::SUPPLIER_CODE, 1.0, $sp);
            }

            $product = $products->first(fn (Product $p) => $p->code && mb_strtolower(trim($p->code)) === $key);
            if ($product && $allowed($product->id)) {
                return new MatchResult($product->id, MatchResult::INTERNAL_CODE, 1.0, $catalog->firstWhere('product_id', $product->id));
            }
        }

        if ($name) {
            $normalized = self::normalize($name);

            $sp = $catalog->first(fn (SupplierProduct $s) => $s->supplier_name && self::normalize($s->supplier_name) === $normalized);
            if ($sp && $allowed((int) $sp->product_id)) {
                return new MatchResult((int) $sp->product_id, MatchResult::NAME, 1.0, $sp);
            }

            $product = $products->first(fn (Product $p) => self::normalize($p->name) === $normalized);
            if ($product && $allowed($product->id)) {
                return new MatchResult($product->id, MatchResult::NAME, 1.0, $catalog->firstWhere('product_id', $product->id));
            }

            // denumiri asemănătoare
            $pool = $restrictTo === null ? $products : $products->whereIn('id', $restrictTo);
            $candidates = $pool
                ->map(function (Product $p) use ($normalized, $catalog) {
                    $names = array_filter([$p->name, ...$catalog->where('product_id', $p->id)->pluck('supplier_name')->all()]);
                    $score = max(array_map(fn ($n) => self::similarity($normalized, self::normalize($n)), $names));

                    return ['product_id' => $p->id, 'name' => $p->name, 'score' => round($score, 3)];
                })
                ->filter(fn ($c) => $c['score'] >= self::CANDIDATE_THRESHOLD)
                ->sortByDesc('score')
                ->take(3)
                ->values()
                ->all();

            if ($candidates !== [] && $candidates[0]['score'] >= self::SIMILAR_THRESHOLD
                && (! isset($candidates[1]) || $candidates[0]['score'] - $candidates[1]['score'] >= 0.08)) {
                return new MatchResult($candidates[0]['product_id'], MatchResult::SIMILAR, $candidates[0]['score'],
                    $catalog->firstWhere('product_id', $candidates[0]['product_id']), $candidates);
            }

            return MatchResult::none($candidates);
        }

        return MatchResult::none();
    }

    /**
     * Reține echivalența (după o potrivire manuală sau după denumire), ca data viitoare să fie automată.
     */
    public function learn(Supplier $supplier, int $productId, ?string $code, ?string $ean, ?string $name, ?Unit $unit = null): SupplierProduct
    {
        $code = $this->clean($code);
        $ean = $this->cleanEan($ean);
        $name = $this->clean($name);

        $existing = SupplierProduct::query()
            ->where('supplier_id', $supplier->id)
            ->where(function ($q) use ($code, $ean, $name, $productId) {
                $q->where('product_id', $productId);
                if ($code) {
                    $q->orWhere('supplier_code', $code);
                }
                if ($ean) {
                    $q->orWhere('ean', $ean);
                }
                if ($name) {
                    $q->orWhere('supplier_name', $name);
                }
            })
            ->orderByRaw('CASE WHEN product_id = ? THEN 0 ELSE 1 END', [$productId])
            ->first();

        $attributes = array_filter([
            'product_id' => $productId,
            'supplier_code' => $code,
            'ean' => $ean,
            'supplier_name' => $name ? Str::limit($name, 250, '') : null,
            'supplier_unit' => $unit,
        ], fn ($v) => $v !== null);

        if ($existing) {
            // nu suprascriem datele existente cu valori goale
            $existing->fill($attributes)->save();
            $sp = $existing;
        } else {
            $sp = SupplierProduct::create($attributes + ['supplier_id' => $supplier->id, 'source' => 'invatat', 'conversion_factor' => 1]);
        }

        unset($this->supplierCatalog[$supplier->id]);

        return $sp;
    }

    /** @return Collection<int, SupplierProduct> */
    private function catalogFor(Supplier $supplier): Collection
    {
        return $this->supplierCatalog[$supplier->id] ??= SupplierProduct::query()->where('supplier_id', $supplier->id)->get();
    }

    /** @return Collection<int, Product> */
    private function products(): Collection
    {
        return $this->products ??= Product::query()->get(['id', 'code', 'name', 'unit']);
    }

    public static function normalize(string $text): string
    {
        $t = Str::of(Str::ascii($text))->lower()
            ->replaceMatches('/(\d),(\d)/', '$1.$2')      // 12,5 → 12.5
            ->replaceMatches('/[^a-z0-9.]+/', ' ')
            ->replaceMatches('/\s+(\d)/', ' $1')
            ->replaceMatches('/(\d)\s+(kg|mm|cm|m|l|buc)\b/', '$1$2')   // 40 kg → 40kg
            ->squish()
            ->toString();

        return $t;
    }

    /** Scor 0..1: maximul dintre similaritatea pe caractere și suprapunerea de cuvinte. */
    public static function similarity(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }

        similar_text($a, $b, $percent);

        $ta = array_unique(explode(' ', $a));
        $tb = array_unique(explode(' ', $b));
        $intersection = count(array_intersect($ta, $tb));
        $union = count(array_unique(array_merge($ta, $tb)));
        $jaccard = $union ? $intersection / $union : 0;

        return max($percent / 100, $jaccard);
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function cleanEan(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';

        return strlen($digits) >= 8 ? $digits : null;
    }
}
