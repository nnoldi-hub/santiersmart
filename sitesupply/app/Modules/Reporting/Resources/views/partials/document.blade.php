@use('App\Shared\Support\Format')
{{-- Afișarea unui raport (structura din ReportBuilder) --}}
@php
    $cell = function ($value, int $i, array $table) {
        if ($value === null || $value === '') return '—';
        if (in_array($i, $table['money'] ?? [], true)) return Format::money($value);
        if (in_array($i, $table['qty'] ?? [], true)) return Format::qty($value);
        return is_float($value) ? Format::qty($value) : $value;
    };
@endphp
<div class="space-y-5">
    @if (! empty($doc['kpis']))
        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            @foreach ($doc['kpis'] as $kpi)
                <div class="min-w-0 overflow-hidden rounded-xl border border-line bg-surface p-3 shadow-xs sm:p-4">
                    <p class="truncate text-sm text-ink-muted">{{ $kpi[0] }}</p>
                    <p class="truncate text-xl font-semibold tabular-nums text-ink sm:text-2xl" title="{{ $kpi[1] }}">{{ $kpi[1] }}</p>
                    @if (! empty($kpi[2]))<p class="truncate text-xs text-ink-muted">{{ $kpi[2] }}</p>@endif
                </div>
            @endforeach
        </div>
    @endif

    @php $charts = collect($doc['charts'] ?? [])->filter(fn ($c) => count($c['items']) > 0); @endphp
    @if ($charts->isNotEmpty())
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            @foreach ($charts as $chart)
                @php $max = max(1, collect($chart['items'])->max(fn ($i) => (float) $i[1])); @endphp
                <x-card :title="$chart['title']">
                    <div class="space-y-2.5">
                        @foreach ($chart['items'] as $item)
                            <div>
                                <div class="mb-1 flex justify-between gap-3 text-sm">
                                    <span class="min-w-0 truncate text-ink">{{ $item[0] }}</span>
                                    <span class="shrink-0 tabular-nums text-ink-muted">{{ ! empty($chart['money']) ? Format::money($item[1]) : (! empty($chart['percent']) ? $item[1].'%' : Format::qty($item[1])) }}</span>
                                </div>
                                <div class="h-2.5 overflow-hidden rounded-full bg-gray-100">
                                    <div class="h-full rounded-full {{ ! empty($chart['percent']) && $item[1] < 80 ? 'bg-amber-500' : 'bg-brand-500' }}" style="width: {{ max(1, round((float) $item[1] / (! empty($chart['percent']) ? 100 : $max) * 100)) }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-card>
            @endforeach
        </div>
    @endif

    @foreach ($doc['tables'] ?? [] as $table)
        @continue(empty($table['rows']))
        <x-card :title="$table['title']" :padding="false">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-ink-muted">
                        <tr>
                            @foreach ($table['headers'] as $i => $h)
                                <th @class(['whitespace-nowrap px-4 py-2.5', 'text-right' => $i > 0])>{{ $h }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($table['rows'] as $row)
                            <tr>
                                @foreach ($row as $i => $value)
                                    <td @class(['px-4 py-2', 'max-w-72 truncate font-medium text-ink' => $i === 0, 'whitespace-nowrap text-right tabular-nums' => $i > 0])>{{ $cell($value, $i, $table) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endforeach

    @if (collect($doc['tables'] ?? [])->every(fn ($t) => empty($t['rows'])) && empty($doc['needs_site']))
        <x-card :padding="false"><x-empty-state icon="inbox" title="Nimic în această perioadă" text="Schimbă perioada sau filtrele." /></x-card>
    @endif

    @if (! empty($doc['note']))<p class="text-xs text-ink-muted">{{ $doc['note'] }}</p>@endif
</div>
