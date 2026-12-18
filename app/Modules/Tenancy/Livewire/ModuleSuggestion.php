<?php

namespace App\Modules\Tenancy\Livewire;

use App\Models\User;
use App\Modules\Tenancy\Suggestions\ModuleSuggestions;
use App\Shared\Support\Features;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * Cardul de pe dashboard cu sugestia de modul (cel mult una). Se încarcă după restul paginii.
 */
#[Lazy]
class ModuleSuggestion extends Component
{
    public bool $proposed = false;

    public function placeholder(): string
    {
        return '<div></div>';
    }

    public function accept(string $module, ModuleSuggestions $suggestions)
    {
        $this->authorize('manage-company');
        $url = $suggestions->accept($this->tenant(), $this->user(), $module);
        $this->dispatch('toast', type: 'success', message: Features::MODULES[$module]['label'].' – pornit. Îl poți opri oricând din Setări firmă.');

        return $this->redirect($url, navigate: true);
    }

    public function later(string $module, ModuleSuggestions $suggestions): void
    {
        $this->authorize('manage-company');
        $suggestions->later($this->tenant(), $this->user(), $module);
        $this->dispatch('toast', type: 'success', message: 'Bine, revin peste cel puțin două săptămâni, dacă motivul mai există.');
    }

    public function decline(string $module, ModuleSuggestions $suggestions): void
    {
        $this->authorize('manage-company');
        $suggestions->decline($this->tenant(), $this->user(), $module);
        $this->dispatch('toast', type: 'success', message: 'Nu mai sugerăm acest modul. Rămâne în Setări firmă → Module opționale.');
    }

    public function propose(string $module, ModuleSuggestions $suggestions): void
    {
        $this->authorize('manage-orders');
        $suggestions->propose($this->tenant(), $this->user(), $module);
        $this->proposed = true;
    }

    private function tenant()
    {
        return app(CurrentTenant::class)->get();
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function render(ModuleSuggestions $suggestions)
    {
        $tenant = $this->tenant();

        return view('tenancy::module-suggestion', [
            'suggestion' => $tenant && ! $this->proposed ? $suggestions->current($tenant, $this->user()) : null,
            'isAdmin' => $this->user()->isAdmin(),
        ]);
    }
}
