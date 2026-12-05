@php
    $fmtQty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
    $fmtMoney = fn ($n) => number_format((float) $n, 2, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <title>Comanda {{ $order->number }}</title>
    <style>
        @page { margin: 28px 32px; }
        * { font-family: 'DejaVu Sans', sans-serif; }
        body { font-size: 10px; color: #111827; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        .muted { color: #6b7280; }
        .header { border-bottom: 2px solid #ea580c; padding-bottom: 8px; margin-bottom: 14px; }
        .parties { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .parties td { width: 50%; vertical-align: top; padding: 8px 10px; border: 1px solid #e5e7eb; }
        .label { font-size: 8px; text-transform: uppercase; letter-spacing: .5px; color: #6b7280; margin-bottom: 3px; }
        table.lines { width: 100%; border-collapse: collapse; }
        table.lines th { background: #fff7ed; text-align: left; font-size: 8.5px; text-transform: uppercase; padding: 6px 5px; border-bottom: 1px solid #fdba74; }
        table.lines td { padding: 6px 5px; border-bottom: 1px solid #e5e7eb; }
        .r { text-align: right; }
        .c { text-align: center; }
        .total td { font-weight: bold; border-top: 2px solid #111827; border-bottom: none; }
        .notes { margin-top: 14px; padding: 8px 10px; background: #f9fafb; border: 1px solid #e5e7eb; }
        .sign { width: 100%; margin-top: 40px; }
        .sign td { width: 50%; padding-top: 30px; }
        .footer { position: fixed; bottom: -10px; left: 0; right: 0; font-size: 8px; color: #9ca3af; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <table style="width:100%">
            <tr>
                <td>
                    <h1>COMANDĂ {{ $order->number }}</h1>
                    <span class="muted">din {{ $order->order_date->format('d.m.Y') }}@if ($order->supplier_reference) · ref. ofertă {{ $order->supplier_reference }}@endif</span>
                </td>
                <td class="r">
                    <strong>{{ $tenant?->name }}</strong><br>
                    <span class="muted">
                        @if ($tenant?->cui)CUI {{ $tenant->cui }}@endif
                        @if ($tenant?->reg_com) · {{ $tenant->reg_com }}@endif
                        @if ($tenant?->address)<br>{{ collect([$tenant->address, $tenant->city])->filter()->implode(', ') }}@endif
                        @if ($tenant?->phone || $tenant?->email)<br>{{ collect([$tenant->phone, $tenant->email])->filter()->implode(' · ') }}@endif
                    </span>
                </td>
            </tr>
        </table>
    </div>

    <table class="parties">
        <tr>
            <td>
                <div class="label">Furnizor</div>
                <strong>{{ $order->supplier?->name }}</strong><br>
                @if ($order->supplier?->cui)CUI {{ $order->supplier->cui }}<br>@endif
                @if ($order->supplier?->contact_person){{ $order->supplier->contact_person }}<br>@endif
                {{ collect([$order->supplier?->phone, $order->supplier?->email])->filter()->implode(' · ') }}
            </td>
            <td>
                <div class="label">Livrare la</div>
                <strong>{{ $order->site?->name }}</strong><br>
                {{ collect([$order->site?->address, $order->site?->city, $order->site?->county])->filter()->implode(', ') }}<br>
                @if ($order->creator)Contact: {{ $order->creator->name }}@if ($order->creator->phone) · {{ $order->creator->phone }}@endif @endif
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th class="c" style="width:22px">Nr.</th>
                <th style="width:60px">Cod</th>
                <th>Denumire</th>
                <th class="r" style="width:60px">Cantitate</th>
                <th style="width:38px">UM</th>
                @if ($hasPrices)
                    <th class="r" style="width:62px">Preț unitar</th>
                    <th class="r" style="width:70px">Valoare</th>
                @endif
                <th style="width:62px">Necesar până la</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->lines as $i => $line)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $line->product?->code }}</td>
                    <td>{{ $line->product?->name }}@if ($line->notes)<br><span class="muted">{{ $line->notes }}</span>@endif</td>
                    <td class="r">{{ $fmtQty($line->quantity) }}</td>
                    <td>{{ $line->unit->label() }}</td>
                    @if ($hasPrices)
                        <td class="r">{{ $line->unit_price !== null ? $fmtMoney($line->unit_price) : '' }}</td>
                        <td class="r">{{ $line->lineTotal() !== null ? $fmtMoney($line->lineTotal()) : '' }}</td>
                    @endif
                    <td>{{ $line->needed_by?->format('d.m.Y') }}</td>
                </tr>
            @endforeach
            @if ($hasPrices)
                <tr class="total">
                    <td colspan="6" class="r">TOTAL (fără TVA)</td>
                    <td class="r">{{ $fmtMoney($total) }} lei</td>
                    <td></td>
                </tr>
            @endif
        </tbody>
    </table>

    @if ($order->notes)
        <div class="notes"><div class="label">Observații</div>{!! nl2br(e($order->notes)) !!}</div>
    @endif

    <p class="muted" style="margin-top:14px">Vă rugăm să confirmați comanda și termenul de livrare, menționând numărul comenzii {{ $order->number }} pe aviz și pe factură.</p>

    <table class="sign">
        <tr>
            <td>Întocmit,<br><strong>{{ $order->creator?->name }}</strong></td>
            <td class="r">Confirmare furnizor,<br><br>....................................</td>
        </tr>
    </table>

    <div class="footer">Comanda {{ $order->number }} · generată cu {{ config('app.name') }} la {{ now()->format('d.m.Y H:i') }}</div>
</body>
</html>
