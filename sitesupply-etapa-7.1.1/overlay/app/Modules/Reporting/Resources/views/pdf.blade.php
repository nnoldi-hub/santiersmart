@use('App\Shared\Support\Format')
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <title>{{ $docs[0]['title'] ?? 'Raport' }}</title>
    <style>
        @page { margin: 18mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #1f2937; }
        h1 { font-size: 15pt; margin: 0 0 2px; }
        h2 { font-size: 11pt; margin: 16px 0 6px; }
        .muted { color: #6b7280; }
        .head { border-bottom: 2px solid #ea580c; padding-bottom: 6px; margin-bottom: 10px; }
        .kpis { width: 100%; border-collapse: separate; border-spacing: 6px; margin: 0 -6px; }
        .kpis td { border: 1px solid #e5e7eb; border-radius: 6px; padding: 6px 8px; width: 25%; }
        .kpis .v { font-size: 12pt; font-weight: bold; }
        table.t { width: 100%; border-collapse: collapse; }
        table.t th { background: #f3f4f6; text-align: left; font-size: 8pt; text-transform: uppercase; color: #4b5563; padding: 5px 6px; }
        table.t td { border-bottom: 1px solid #e5e7eb; padding: 4px 6px; }
        .r { text-align: right; white-space: nowrap; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
@foreach ($docs as $n => $doc)
    <div class="{{ $n > 0 ? 'page-break' : '' }}">
        <div class="head">
            <div class="muted">{{ $company }} · generat {{ now()->format('d.m.Y H:i') }}</div>
            <h1>{{ $doc['title'] }}</h1>
            <div class="muted">{{ $doc['subtitle'] ?? '' }}</div>
        </div>

        @if (! empty($doc['kpis']))
            <table class="kpis"><tr>
                @foreach ($doc['kpis'] as $kpi)
                    <td><div class="muted">{{ $kpi[0] }}</div><div class="v">{{ $kpi[1] }}</div>@if (! empty($kpi[2]))<div class="muted">{{ $kpi[2] }}</div>@endif</td>
                @endforeach
            </tr></table>
        @endif

        @foreach ($doc['tables'] ?? [] as $table)
            @continue(empty($table['rows']))
            <h2>{{ $table['title'] }}</h2>
            <table class="t">
                <thead><tr>@foreach ($table['headers'] as $i => $h)<th class="{{ $i > 0 ? 'r' : '' }}">{{ $h }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($table['rows'] as $row)
                        <tr>
                            @foreach ($row as $i => $value)
                                <td class="{{ $i > 0 ? 'r' : '' }}">
                                    @if ($value === null || $value === '') —
                                    @elseif (in_array($i, $table['money'] ?? [], true)) {{ Format::money($value) }}
                                    @elseif (in_array($i, $table['qty'] ?? [], true) || is_float($value)) {{ Format::qty($value) }}
                                    @else {{ $value }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        @if (! empty($doc['note']))<p class="muted" style="margin-top:12px">{{ $doc['note'] }}</p>@endif
    </div>
@endforeach
</body>
</html>
