<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use Illuminate\Support\Str;

/**
 * Catalogul de pornire: materiale uzuale de construcții, fără prețuri și fără coduri,
 * ca o firmă nouă să poată face prima comandă din primul minut.
 * Denumiri generice (fără mărci); fiecare firmă le modifică / șterge după nevoie.
 * Adăugarea e sigură de repetat: materialele cu aceeași denumire nu se dublează.
 */
final class StarterCatalog
{
    /** @return array<string, list<array{0: string, 1: string}>> categorie => [denumire, unitate] */
    public static function items(): array
    {
        return [
            'Lianți și mortare' => [
                ['Ciment CEM II/A-LL 42,5R, sac 40 kg', 'sac'],
                ['Ciment CEM II/B-M 32,5R, sac 40 kg', 'sac'],
                ['Ciment CEM I 52,5R, sac 40 kg', 'sac'],
                ['Ciment vrac', 't'],
                ['Var hidratat, sac 20 kg', 'sac'],
                ['Mortar zidărie M5, sac 40 kg', 'sac'],
                ['Mortar zidărie M10, sac 40 kg', 'sac'],
                ['Tencuială var-ciment mașină, sac 40 kg', 'sac'],
                ['Tencuială decorativă siliconică', 'kg'],
                ['Glet de ciment, sac 20 kg', 'sac'],
                ['Glet de ipsos, sac 20 kg', 'sac'],
                ['Ipsos de construcții, sac 25 kg', 'sac'],
                ['Șapă autonivelantă, sac 25 kg', 'sac'],
                ['Șapă ciment, sac 40 kg', 'sac'],
                ['Mortar reparații beton, sac 25 kg', 'sac'],
                ['Mortar de montaj BCA, sac 25 kg', 'sac'],
            ],
            'Betoane și agregate' => [
                ['Beton C8/10', 'mc'],
                ['Beton C12/15', 'mc'],
                ['Beton C16/20', 'mc'],
                ['Beton C20/25', 'mc'],
                ['Beton C25/30', 'mc'],
                ['Beton C30/37', 'mc'],
                ['Pompă beton (ore)', 'buc'],
                ['Nisip 0-4 mm', 't'],
                ['Nisip fin 0-1 mm', 't'],
                ['Pietriș 4-8 mm', 't'],
                ['Pietriș 8-16 mm', 't'],
                ['Pietriș 16-31 mm', 't'],
                ['Balast', 't'],
                ['Piatră spartă 0-63 mm', 't'],
                ['Criblură 4-8 mm', 't'],
                ['Pământ vegetal', 'mc'],
                ['Aditiv beton (plastifiant)', 'l'],
                ['Aditiv antiîngheț', 'l'],
            ],
            'Oțel-beton și armături' => [
                ['Oțel-beton PC52 Ø8', 'kg'],
                ['Oțel-beton PC52 Ø10', 'kg'],
                ['Oțel-beton PC52 Ø12', 'kg'],
                ['Oțel-beton PC52 Ø14', 'kg'],
                ['Oțel-beton PC52 Ø16', 'kg'],
                ['Oțel-beton PC52 Ø18', 'kg'],
                ['Oțel-beton PC52 Ø20', 'kg'],
                ['Oțel-beton PC52 Ø22', 'kg'],
                ['Oțel-beton PC52 Ø25', 'kg'],
                ['Oțel-beton OB37 Ø6', 'kg'],
                ['Plasă sudată Ø4 100x100 mm', 'buc'],
                ['Plasă sudată Ø5 100x100 mm', 'buc'],
                ['Plasă sudată Ø6 150x150 mm', 'buc'],
                ['Plasă sudată Ø8 200x200 mm', 'buc'],
                ['Sârmă neagră de legat', 'kg'],
                ['Distanțieri armătură', 'buc'],
                ['Etrieri fasonați', 'kg'],
                ['Armătură fasonată', 'kg'],
            ],
            'Zidărie' => [
                ['BCA 600x250x100 mm', 'mc'],
                ['BCA 600x250x150 mm', 'mc'],
                ['BCA 600x250x200 mm', 'mc'],
                ['BCA 600x250x250 mm', 'mc'],
                ['BCA 600x250x300 mm', 'mc'],
                ['Bloc ceramic 25 cm', 'buc'],
                ['Bloc ceramic 30 cm', 'buc'],
                ['Bloc ceramic 38 cm', 'buc'],
                ['Bloc ceramic compartimentare 11,5 cm', 'buc'],
                ['Cărămidă plină', 'buc'],
                ['Bolțar beton 20 cm', 'buc'],
                ['Bloc cofraj 25 cm', 'buc'],
                ['Buiandrug prefabricat', 'buc'],
                ['Plasă rost zidărie', 'm'],
            ],
            'Lemn și cofraje' => [
                ['Cherestea rășinoase 50x100 mm', 'mc'],
                ['Cherestea rășinoase 50x150 mm', 'mc'],
                ['Cherestea rășinoase 100x100 mm', 'mc'],
                ['Scândură 25 mm', 'mc'],
                ['Dulap 50 mm', 'mc'],
                ['Șipcă 30x50 mm', 'm'],
                ['Placă OSB 12 mm', 'placa'],
                ['Placă OSB 18 mm', 'placa'],
                ['Placaj filmat 18 mm', 'placa'],
                ['Panou cofraj', 'buc'],
                ['Popi metalici reglabili', 'buc'],
                ['Grinzi cofraj H20', 'm'],
                ['Decofrol', 'l'],
                ['Tije și piulițe cofraj', 'set'],
            ],
            'Termoizolații' => [
                ['Polistiren expandat EPS 80, 5 cm', 'mp'],
                ['Polistiren expandat EPS 80, 10 cm', 'mp'],
                ['Polistiren expandat EPS 100, 10 cm', 'mp'],
                ['Polistiren grafitat 10 cm', 'mp'],
                ['Polistiren grafitat 15 cm', 'mp'],
                ['Polistiren extrudat XPS 5 cm', 'mp'],
                ['Polistiren extrudat XPS 10 cm', 'mp'],
                ['Vată minerală bazaltică fațadă 10 cm', 'mp'],
                ['Vată minerală bazaltică 5 cm', 'mp'],
                ['Vată minerală sticlă rolă 10 cm', 'mp'],
                ['Vată minerală sticlă rolă 15 cm', 'mp'],
                ['Adeziv polistiren, sac 25 kg', 'sac'],
                ['Adeziv vată minerală, sac 25 kg', 'sac'],
                ['Plasă fibră de sticlă 160 g/mp', 'mp'],
                ['Dibluri termoizolație', 'buc'],
                ['Profil soclu', 'm'],
                ['Profil colț cu plasă', 'm'],
                ['Profil picurător', 'm'],
                ['Amorsă tencuială decorativă', 'l'],
            ],
            'Hidroizolații' => [
                ['Membrană bituminoasă 4 mm', 'mp'],
                ['Membrană bituminoasă ardezie', 'mp'],
                ['Amorsă bituminoasă', 'l'],
                ['Hidroizolație bicomponentă flexibilă', 'kg'],
                ['Hidroizolație lichidă', 'kg'],
                ['Folie PE 0,2 mm', 'mp'],
                ['Membrană anticondens', 'mp'],
                ['Membrană difuzie acoperiș', 'mp'],
                ['Membrană cu crampoane (fundație)', 'mp'],
                ['Bandă etanșare', 'm'],
                ['Geotextil', 'mp'],
            ],
            'Acoperiș' => [
                ['Țiglă metalică', 'mp'],
                ['Tablă cutată', 'mp'],
                ['Țiglă ceramică', 'buc'],
                ['Țiglă beton', 'buc'],
                ['Coamă', 'buc'],
                ['Jgheab', 'm'],
                ['Burlan', 'm'],
                ['Cârlige jgheab', 'buc'],
                ['Șuruburi autoforante tablă', 'buc'],
                ['Bandă coamă ventilată', 'm'],
                ['Opritori zăpadă', 'm'],
            ],
            'Gips-carton și compartimentări' => [
                ['Placă gips-carton standard 12,5 mm', 'placa'],
                ['Placă gips-carton rezistentă la umezeală 12,5 mm', 'placa'],
                ['Placă gips-carton rezistentă la foc 12,5 mm', 'placa'],
                ['Profil CW 50', 'buc'],
                ['Profil CW 75', 'buc'],
                ['Profil CW 100', 'buc'],
                ['Profil UW 50', 'buc'],
                ['Profil UW 75', 'buc'],
                ['Profil UW 100', 'buc'],
                ['Profil CD 60', 'buc'],
                ['Profil UD 30', 'buc'],
                ['Suspensie tavan', 'buc'],
                ['Brăț prelungitor CD', 'buc'],
                ['Șuruburi gips-carton 25 mm', 'buc'],
                ['Bandă rost hârtie', 'rola'],
                ['Bandă rost fibră', 'rola'],
                ['Bandă separație', 'rola'],
                ['Chit de rosturi, sac 25 kg', 'sac'],
                ['Profil colț protecție', 'm'],
            ],
            'Finisaje' => [
                ['Amorsă universală', 'l'],
                ['Vopsea lavabilă interior albă', 'l'],
                ['Vopsea lavabilă exterior', 'l'],
                ['Adeziv gresie și faianță C1', 'sac'],
                ['Adeziv gresie și faianță flexibil C2', 'sac'],
                ['Chit rosturi gresie', 'kg'],
                ['Gresie', 'mp'],
                ['Faianță', 'mp'],
                ['Parchet laminat', 'mp'],
                ['Folie parchet', 'mp'],
                ['Plintă', 'm'],
                ['Silicon sanitar', 'buc'],
                ['Spumă poliuretanică', 'buc'],
                ['Acril de rosturi', 'buc'],
                ['Profil terminație gresie', 'm'],
            ],
            'Instalații sanitare' => [
                ['Țeavă PPR 20 mm', 'm'],
                ['Țeavă PPR 25 mm', 'm'],
                ['Țeavă PPR 32 mm', 'm'],
                ['Țeavă PEX-AL-PEX 16 mm', 'm'],
                ['Țeavă PEX-AL-PEX 20 mm', 'm'],
                ['Țeavă PVC canalizare 50 mm', 'm'],
                ['Țeavă PVC canalizare 110 mm', 'm'],
                ['Țeavă PVC canalizare exterior 125 mm', 'm'],
                ['Țeavă PVC canalizare exterior 160 mm', 'm'],
                ['Țeavă PEHD apă 32 mm', 'm'],
                ['Fitinguri PPR', 'buc'],
                ['Fitinguri PVC', 'buc'],
                ['Robinet sferic 1/2"', 'buc'],
                ['Robinet sferic 3/4"', 'buc'],
                ['Cămin de vizitare', 'buc'],
                ['Izolație țeavă', 'm'],
            ],
            'Instalații electrice' => [
                ['Cablu CYY-F 3x1,5', 'm'],
                ['Cablu CYY-F 3x2,5', 'm'],
                ['Cablu CYY-F 5x2,5', 'm'],
                ['Cablu CYY-F 5x6', 'm'],
                ['Conductor FY 1,5', 'm'],
                ['Conductor FY 2,5', 'm'],
                ['Tub flexibil 16 mm', 'm'],
                ['Tub flexibil 20 mm', 'm'],
                ['Tub flexibil 25 mm', 'm'],
                ['Doză aparat', 'buc'],
                ['Doză derivație', 'buc'],
                ['Tablou electric', 'buc'],
                ['Siguranță automată', 'buc'],
                ['Priză', 'buc'],
                ['Întrerupător', 'buc'],
                ['Platbandă împământare', 'm'],
                ['Țăruș împământare', 'buc'],
            ],
            'Prinderi și consumabile' => [
                ['Cuie construcții', 'kg'],
                ['Șuruburi lemn', 'cutie'],
                ['Dibluri plastic 8 mm', 'cutie'],
                ['Ancore chimice', 'buc'],
                ['Tije filetate M10', 'buc'],
                ['Discuri flex tăiere', 'buc'],
                ['Burghie beton', 'buc'],
                ['Bandă adezivă', 'rola'],
                ['Saci moloz', 'buc'],
                ['Folie protecție', 'mp'],
                ['Cutter și lame', 'set'],
            ],
            'Echipamente de protecție' => [
                ['Cască de protecție', 'buc'],
                ['Vestă reflectorizantă', 'buc'],
                ['Mănuși de protecție', 'pachet'],
                ['Ochelari de protecție', 'buc'],
                ['Bocanci de protecție', 'buc'],
                ['Ham de siguranță', 'buc'],
                ['Bandă avertizare', 'rola'],
                ['Plasă de protecție schelă', 'mp'],
            ],
            'Utilaje și servicii' => [
                ['Container moloz', 'buc'],
                ['Transport', 'buc'],
                ['Închiriere schelă', 'mp'],
                ['Închiriere buldoexcavator (ore)', 'buc'],
                ['Închiriere macara (ore)', 'buc'],
                ['Toaletă ecologică', 'buc'],
            ],
        ];
    }

    public static function count(): int
    {
        return array_sum(array_map('count', self::items()));
    }

    /** Adaugă în firma curentă materialele care lipsesc. Întoarce câte s-au adăugat. */
    public static function install(): int
    {
        $existing = Product::withTrashed()->pluck('name')
            ->map(fn ($n) => self::key((string) $n))->flip();

        $added = 0;
        foreach (self::items() as $category => $rows) {
            foreach ($rows as [$name, $unit]) {
                if ($existing->has(self::key($name))) {
                    continue;
                }
                Product::create([
                    'name' => $name,
                    'category' => $category,
                    'unit' => Unit::from($unit),
                    'is_active' => true,
                ]);
                $existing->put(self::key($name), true);
                $added++;
            }
        }

        return $added;
    }

    private static function key(string $name): string
    {
        return Str::of(Str::ascii($name))->lower()->squish()->toString();
    }
}
