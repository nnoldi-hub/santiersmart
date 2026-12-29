<?php

namespace App\Modules\Suppliers\Actions;

use App\Modules\Orders\Models\Order;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Support\Facades\DB;

/**
 * Datele de test de la „Bun venit”: furnizorii marcați `test` și comenzile lor.
 * Comenzile cu recepții sau facturi rămân – și atunci rămâne și furnizorul lor (cu eticheta TEST),
 * ca nicio comandă să nu ajungă fără furnizor.
 */
class DeleteTestData
{
    /** Furnizorii de test care au comenzi pe șantier (null = oriunde). */
    public static function suppliersFor(?int $siteId = null)
    {
        return Supplier::query()->get()->filter(fn (Supplier $s) => (bool) $s->setting('test'))
            ->when($siteId, fn ($c) => $c->filter(fn (Supplier $s) => Order::query()->where('supplier_id', $s->id)->where('site_id', $siteId)->exists()))
            ->values();
    }

    /** @return array{deleted: int, kept: int, supplierDeleted: bool} */
    public function handle(Supplier $supplier): array
    {
        abort_unless($supplier->setting('test'), 403);

        $deleted = $kept = 0;
        foreach (Order::query()->where('supplier_id', $supplier->id)->with('lines')->get() as $order) {
            $used = $order->lines->contains(fn ($line) => $line->deliveryLines()->exists())
                || DB::table('invoices')->where('order_id', $order->id)->exists();
            if ($used) {
                $kept++;

                continue;
            }
            $order->lines()->delete();
            $order->delete();
            $deleted++;
        }

        if ($kept === 0) {
            $supplier->delete();
        }

        return ['deleted' => $deleted, 'kept' => $kept, 'supplierDeleted' => $kept === 0];
    }

    public static function message(array $result): string
    {
        return $result['kept'] === 0
            ? 'Datele de test au fost șterse.'
            : 'Comenzile de test fără recepții au fost șterse. '.$result['kept'].' cu recepții sau facturi au rămas, împreună cu furnizorul de test.';
    }
}
