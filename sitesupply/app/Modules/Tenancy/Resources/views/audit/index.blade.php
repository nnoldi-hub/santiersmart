<div>
    <x-page-header title="Jurnal de activitate" subtitle="Toate modificările importante din contul firmei, cu autorul și data." />

    @php
        $badge = ['created' => 'green', 'updated' => 'blue', 'deleted' => 'red', 'restored' => 'amber'];
        $fmt = function ($v) {
            if (is_array($v)) return json_encode($v, JSON_UNESCAPED_UNICODE);
            if (is_bool($v)) return $v ? 'da' : 'nu';
            if ($v === null || $v === '') return '—';
            return \Illuminate\Support\Str::limit((string) $v, 60);
        };
    @endphp

    <x-data-table :empty="$logs->isEmpty()" :paginator="$logs" empty-title="Nicio activitate încă">
        <x-slot:toolbar>
            <select wire:model.live="event" class="form-control sm:w-56">
                <option value="">Toate acțiunile</option>
                <option value="created">Creat</option>
                <option value="updated">Modificat</option>
                <option value="deleted">Șters</option>
                <option value="restored">Restaurat</option>
            </select>
        </x-slot:toolbar>

        <x-slot:head>
            <th>Data</th>
            <th>Utilizator</th>
            <th>Acțiune</th>
            <th>Element</th>
            <th>Modificări</th>
        </x-slot:head>

        @foreach ($logs as $log)
            <tr wire:key="log-{{ $log->id }}" class="align-top">
                <td class="whitespace-nowrap text-ink-muted">{{ $log->created_at?->format('d.m.Y H:i') }}</td>
                <td class="whitespace-nowrap">{{ $log->user?->name ?? 'Sistem' }}</td>
                <td><x-status-badge :color="$badge[$log->event] ?? 'gray'">{{ $log->eventLabel() }}</x-status-badge></td>
                <td class="whitespace-nowrap">{{ $log->subjectLabel() }}</td>
                <td class="text-xs text-ink-muted">
                    @foreach (($log->new_values ?? []) as $field => $value)
                        <div><span class="font-medium text-ink">{{ $field }}</span>:
                            @if ($log->event === 'updated') {{ $fmt($log->old_values[$field] ?? null) }} → @endif
                            {{ $fmt($value) }}
                        </div>
                    @endforeach
                </td>
            </tr>
        @endforeach

        <x-slot:cards>
            @foreach ($logs as $log)
                <div wire:key="log-c-{{ $log->id }}" class="space-y-1 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <x-status-badge :color="$badge[$log->event] ?? 'gray'">{{ $log->eventLabel() }}</x-status-badge>
                        <span class="text-xs text-ink-muted">{{ $log->created_at?->format('d.m.Y H:i') }}</span>
                    </div>
                    <p class="text-sm font-medium">{{ $log->subjectLabel() }}</p>
                    <p class="text-xs text-ink-muted">de {{ $log->user?->name ?? 'Sistem' }}</p>
                    @if ($log->new_values)
                        <p class="text-xs text-ink-muted">Câmpuri: {{ implode(', ', array_keys($log->new_values)) }}</p>
                    @endif
                </div>
            @endforeach
        </x-slot:cards>
    </x-data-table>
</div>
