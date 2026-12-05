<?php

namespace App\Modules\Catalog\Enums;

use Illuminate\Support\Str;

/**
 * Unități de măsură. În Etapa 2 se adaugă conversiile (ex. 1 palet = 40 saci) per furnizor.
 */
enum Unit: string
{
    case Piece = 'buc';
    case Bag = 'sac';
    case Kg = 'kg';
    case Ton = 't';
    case Meter = 'm';
    case SquareMeter = 'mp';
    case CubicMeter = 'mc';
    case Liter = 'l';
    case Pallet = 'palet';
    case Set = 'set';
    case Roll = 'rola';
    case Board = 'placa';
    case Box = 'cutie';
    case Pack = 'pachet';

    public function label(): string
    {
        return match ($this) {
            self::Piece => 'buc',
            self::Bag => 'sac',
            self::Kg => 'kg',
            self::Ton => 't',
            self::Meter => 'm',
            self::SquareMeter => 'm²',
            self::CubicMeter => 'm³',
            self::Liter => 'l',
            self::Pallet => 'palet',
            self::Set => 'set',
            self::Roll => 'rolă',
            self::Board => 'placă',
            self::Box => 'cutie',
            self::Pack => 'pachet',
        };
    }

    /**
     * Recunoaște unitatea din textul unui Excel (BUC, buc., Saci, M2, ml …).
     */
    public static function fromText(?string $text): ?self
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $t = Str::of(Str::ascii($text))->lower()->replaceMatches('/[^a-z0-9]/', '')->toString();

        $aliases = [
            'buc' => ['buc', 'bucata', 'bucati', 'pcs', 'pc', 'b', 'bc', 'unit', 'u'],
            'sac' => ['sac', 'saci'],
            'kg' => ['kg', 'kilogram', 'kilograme'],
            't' => ['t', 'to', 'tona', 'tone', 'tonne'],
            'm' => ['m', 'ml', 'metru', 'metri', 'mliniar'],
            'mp' => ['mp', 'm2', 'metripatrati', 'sqm'],
            'mc' => ['mc', 'm3', 'metricubi'],
            'l' => ['l', 'litru', 'litri', 'ltr', 'lt'],
            'palet' => ['palet', 'paleti', 'pal'],
            'set' => ['set', 'seturi'],
            'rola' => ['rola', 'role', 'rol'],
            'placa' => ['placa', 'placi', 'pl'],
            'cutie' => ['cutie', 'cutii', 'cut', 'box'],
            'pachet' => ['pachet', 'pachete', 'pac', 'pach', 'pack'],
        ];

        foreach ($aliases as $value => $list) {
            if (in_array($t, $list, true)) {
                return self::from($value);
            }
        }

        return null;
    }

    /**
     * Unitatea din codul UN/ECE Rec. 20 folosit în facturile e-Factura (UBL).
     */
    public static function fromUnece(?string $code): ?self
    {
        return match (strtoupper(trim((string) $code))) {
            'H87', 'C62', 'EA', 'PCE', 'NAR', 'XPP' => self::Piece,
            'BG', 'XBG', 'XSA' => self::Bag,
            'KGM' => self::Kg,
            'TNE' => self::Ton,
            'MTR', 'LM' => self::Meter,
            'MTK' => self::SquareMeter,
            'MTQ' => self::CubicMeter,
            'LTR' => self::Liter,
            'XPX', 'PF', 'XPF' => self::Pallet,
            'SET' => self::Set,
            'XRO', 'RO' => self::Roll,
            'XPG', 'XST' => self::Board,
            'BX', 'XBX' => self::Box,
            'PK', 'XPK', 'PA', 'XPA' => self::Pack,
            default => null,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
