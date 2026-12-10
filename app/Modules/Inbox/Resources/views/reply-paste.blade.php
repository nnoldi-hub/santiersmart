<div>
    <a href="{{ $back }}" wire:navigate class="mb-2 inline-block text-sm text-ink-muted hover:text-ink">← Înapoi</a>
    <x-page-header title="Răspunsul furnizorului" :subtitle="'Pentru '.$label.($supplier ? ' · '.$supplier : '')" />

    @unless ($enabled)
        <x-card class="mb-5 border-amber-200 bg-amber-50/50">
            <p class="text-sm text-amber-900">Citirea automată nu e configurată (cheia Claude, ANTHROPIC_API_KEY, în .env pe server).</p>
        </x-card>
    @endunless

    <x-card>
        <form wire:submit="read" class="space-y-4">
            <div>
                <label for="reply-text" class="mb-1 block text-sm font-medium text-ink">Lipește aici ce a scris furnizorul (email, WhatsApp, SMS)</label>
                <textarea id="reply-text" wire:model="text" rows="10" class="form-control" placeholder="ex. Preț ciment 50 lei sac, livrare imediată. Plasa sudată 100 lei, livrare în 2 zile. Transport 50 lei."></textarea>
                @error('text') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <p class="text-sm text-ink-muted">Aplicația pune răspunsul pe liniile documentului (preț, termen, disponibilitate) și ți-l arată spre verificare. Nu se salvează nimic până nu apeși „Aplică”.</p>
            <div class="flex justify-end">
                <x-button type="submit" icon="check-circle" wire:loading.attr="disabled" wire:target="read">
                    <span wire:loading.remove wire:target="read">Citește răspunsul</span>
                    <span wire:loading wire:target="read">Citesc…</span>
                </x-button>
            </div>
        </form>
    </x-card>
</div>
