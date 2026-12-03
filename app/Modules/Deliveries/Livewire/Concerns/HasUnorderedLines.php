<?php

namespace App\Modules\Deliveries\Livewire\Concerns;

use App\Modules\Catalog\Enums\Unit;
use App\Shared\Support\NumberParser;

/**
 * „Marfă fără comandă” pe ecranele de recepție: rânduri libere (cod, denumire, UM, cantitate).
 */
trait HasUnorderedLines
{
    /** @var array<int, array{code: string, name: string, unit: string, quantity: string}> */
    public array $extra = [];

    public function addExtra(string $code = '', string $name = '', string $unit = 'buc', string $quantity = ''): void
    {
        $this->extra[] = ['code' => $code, 'name' => $name, 'unit' => Unit::fromText($unit)?->value ?? 'buc', 'quantity' => $quantity];
    }

    public function removeExtra(int $index): void
    {
        unset($this->extra[$index]);
        $this->extra = array_values($this->extra);
    }

    /** Rândurile completate (cantitate > 0); null dacă există erori. @return array<int, array{code: ?string, name: string, unit: string, quantity: float}>|null */
    protected function parsedExtra(): ?array
    {
        $items = [];
        $ok = true;

        foreach ($this->extra as $i => $row) {
            $name = trim($row['name'] ?? '');
            $code = trim($row['code'] ?? '');
            $raw = trim((string) ($row['quantity'] ?? ''));

            if ($name === '' && $code === '' && $raw === '') {
                continue;
            }

            $quantity = NumberParser::parse($raw);
            if ($quantity === null || $quantity <= 0) {
                $this->addError("extra.$i.quantity", 'Cantitate invalidă.');
                $ok = false;
            }
            if ($name === '') {
                $this->addError("extra.$i.name", 'Scrie denumirea materialului.');
                $ok = false;
            }

            if ($ok) {
                $items[$i] = [
                    'code' => $code !== '' ? $code : null,
                    'name' => $name,
                    'unit' => Unit::tryFrom($row['unit'] ?? '')?->value ?? 'buc',
                    'quantity' => (float) $quantity,
                ];
            }
        }

        return $ok ? $items : null;
    }

    protected function extraCount(): int
    {
        return collect($this->extra)->filter(fn ($r) => (NumberParser::parse($r['quantity'] ?? '') ?? 0) > 0)->count();
    }
}
