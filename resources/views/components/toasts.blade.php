{{--
    Notificări scurte. Din Livewire:  $this->dispatch('toast', type: 'success', message: '…');
    Din controller / redirect:        ->with('success', '…') sau ->with('error', '…')
--}}
<div
    x-data="{
        items: [],
        add(t) {
            const id = Date.now() + Math.random();
            this.items.push({ id, type: t.type ?? 'success', message: t.message });
            setTimeout(() => this.remove(id), 4500);
        },
        remove(id) { this.items = this.items.filter(i => i.id !== id); },
    }"
    x-init="
        @if (session('success')) add({ type: 'success', message: @js(session('success')) }); @endif
        @if (session('error')) add({ type: 'error', message: @js(session('error')) }); @endif
    "
    x-on:toast.window="add(Array.isArray($event.detail) ? $event.detail[0] : $event.detail)"
    class="pointer-events-none fixed inset-x-0 top-3 z-[60] flex flex-col items-center gap-2 px-4 sm:inset-x-auto sm:right-4 sm:top-4 sm:items-end"
    aria-live="polite"
>
    <template x-for="item in items" :key="item.id">
        <div x-transition
             class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl border bg-white p-3.5 text-sm shadow-lg"
             :class="item.type === 'error' ? 'border-red-200' : 'border-green-200'">
            <span :class="item.type === 'error' ? 'text-red-500' : 'text-green-500'">
                <template x-if="item.type === 'error'"><x-icon name="warning" /></template>
                <template x-if="item.type !== 'error'"><x-icon name="check-circle" /></template>
            </span>
            <p class="flex-1 text-ink" x-text="item.message"></p>
            <button type="button" x-on:click="remove(item.id)" class="text-ink-muted hover:text-ink" aria-label="Închide">
                <x-icon name="x" class="size-4" />
            </button>
        </div>
    </template>
</div>
