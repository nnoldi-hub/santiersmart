<?php

namespace App\Modules\Reporting\Models;

use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Etapă / tip de lucrări: Fundație, Acoperiș, Instalații electrice, Canalizare, Exterior …
 * Se leagă de comenzi (și liniile lor), necesar și consum, pentru rapoarte pe etape.
 */
class WorkPhase extends Model
{
    use Auditable;
    use BelongsToTenant;

    public const DEFAULTS = [
        'Organizare șantier', 'Fundație / structură', 'Zidărie', 'Acoperiș', 'Instalații electrice', 'Instalații sanitare',
        'Canalizare', 'Termice / încălzire', 'Ventilație', 'Izolații / fațadă', 'Finisaje', 'Exterior / amenajări', 'Altele',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Lista firmei (creează lista implicită la prima folosire). @return Collection<int, WorkPhase> */
    public static function forTenant(bool $onlyActive = true): Collection
    {
        if (! static::query()->exists()) {
            foreach (self::DEFAULTS as $i => $name) {
                static::create(['name' => $name, 'position' => $i]);
            }
        }

        return static::query()->when($onlyActive, fn ($q) => $q->active())->orderBy('position')->orderBy('name')->get();
    }

    /** @return array<int, string> [id => nume] */
    public static function options(): array
    {
        return static::forTenant()->pluck('name', 'id')->all();
    }

    /**
     * Găsește etapa după un text (titlu de secțiune din Excel, categorie): „ELECTRICE” → „Instalații electrice”.
     *
     * @param  Collection<int, WorkPhase>|null  $phases
     */
    public static function match(?string $text, ?Collection $phases = null): ?self
    {
        $needle = self::normalize((string) $text);
        if ($needle === '') {
            return null;
        }

        $phases ??= static::forTenant();
        $aliases = [
            'electric' => 'electric', 'sanitar' => 'sanitar', 'canaliz' => 'canaliz', 'acoperis' => 'acoperis', 'tigla' => 'acoperis',
            'fundat' => 'fundat', 'structur' => 'structur', 'beton' => 'structur', 'armatur' => 'structur', 'zidar' => 'zidar', 'bca' => 'zidar',
            'termic' => 'termic', 'incalz' => 'termic', 'centrala' => 'termic', 'ventila' => 'ventila', 'izola' => 'izola', 'fatad' => 'fatad',
            'finisa' => 'finisa', 'glet' => 'finisa', 'vopsea' => 'finisa', 'gresie' => 'finisa', 'exterior' => 'exterior', 'amenaj' => 'amenaj',
            'organiz' => 'organiz',
        ];

        foreach ($phases as $phase) {
            if (self::normalize($phase->name) === $needle) {
                return $phase;
            }
        }

        foreach ($aliases as $alias => $root) {
            if (str_contains($needle, $alias)) {
                $found = $phases->first(fn ($p) => str_contains(self::normalize($p->name), $root));
                if ($found) {
                    return $found;
                }
            }
        }

        return null;
    }

    private static function normalize(string $text): string
    {
        return Str::of(Str::ascii($text))->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString();
    }
}
