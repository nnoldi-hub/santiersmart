@props(['products'])

{{-- Lista de materiale pentru x-product-picker (o singură dată pe pagină) --}}
<script>window.__ssProducts = @js(collect($products)->map(fn ($p) => $p->toPickerArray())->values());</script>
