@props([
    'empty' => false,          // true când nu există rânduri
    'emptyTitle' => 'Nimic de afișat',
    'emptyText' => null,
    'paginator' => null,
])

{{--
    Tabel responsive:
      - telefon (< md): slotul "cards" – câte un card pe rând
      - tabletă / desktop (>= md): tabel clasic cu "head" și "slot" (rândurile <tr>)
    Utilizare:
      <x-data-table :empty="$items->isEmpty()" :paginator="$items">
          <x-slot:head><th>…</th></x-slot:head>
          @foreach ($items as $item) <tr>…</tr> @endforeach
          <x-slot:cards> @foreach ($items as $item) <div>…</div> @endforeach </x-slot:cards>
      </x-data-table>
--}}

<div {{ $attributes->merge(['class' => 'rounded-xl border border-line bg-surface shadow-xs']) }}>
    @isset($toolbar)
        <div class="flex flex-col gap-3 border-b border-line p-3 sm:flex-row sm:items-center sm:p-4">
            {{ $toolbar }}
        </div>
    @endisset

    @if ($empty)
        <x-empty-state :title="$emptyTitle" :text="$emptyText" />
    @else
        {{-- Tabletă și desktop --}}
        <div class="hidden overflow-x-auto md:block">
            <table class="min-w-full divide-y divide-line text-sm">
                <thead class="bg-gray-50/80 text-left text-xs font-medium uppercase tracking-wide text-ink-muted">
                    <tr class="[&>th]:px-4 [&>th]:py-3 [&>th]:font-medium">{{ $head }}</tr>
                </thead>
                <tbody class="divide-y divide-line [&_td]:px-4 [&_td]:py-3">
                    {{ $slot }}
                </tbody>
            </table>
        </div>

        {{-- Telefon --}}
        <div class="divide-y divide-line md:hidden">
            {{ $cards ?? '' }}
        </div>
    @endif

    @if ($paginator && $paginator->hasPages())
        <div class="border-t border-line px-3 py-3 sm:px-4">
            {{ $paginator->links() }}
        </div>
    @endif
</div>
