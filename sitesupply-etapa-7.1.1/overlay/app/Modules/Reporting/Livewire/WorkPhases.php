<?php

namespace App\Modules\Reporting\Livewire;

use App\Modules\Reporting\Models\WorkPhase;
use Livewire\Component;

/**
 * Lista de etape / tipuri de lucrări a firmei (în Setări firmă).
 */
class WorkPhases extends Component
{
    public string $newName = '';

    /** @var array<int, string> */
    public array $names = [];

    public function mount(): void
    {
        $this->authorize('manage-company');
        $this->load();
    }

    private function load(): void
    {
        $this->names = WorkPhase::forTenant(false)->pluck('name', 'id')->all();
    }

    public function add(): void
    {
        $this->authorize('manage-company');
        $this->validate(['newName' => ['required', 'string', 'max:80']], [], ['newName' => 'denumire']);
        WorkPhase::create(['name' => trim($this->newName), 'position' => (int) WorkPhase::query()->max('position') + 1]);
        $this->newName = '';
        $this->load();
    }

    public function rename(int $id): void
    {
        $this->authorize('manage-company');
        $name = trim((string) ($this->names[$id] ?? ''));
        if ($name === '') {
            $this->addError("names.$id", 'Denumirea nu poate fi goală.');

            return;
        }
        WorkPhase::findOrFail($id)->update(['name' => mb_substr($name, 0, 80)]);
        $this->dispatch('toast', type: 'success', message: 'Etapa a fost redenumită.');
    }

    public function toggle(int $id): void
    {
        $this->authorize('manage-company');
        $phase = WorkPhase::findOrFail($id);
        $phase->update(['is_active' => ! $phase->is_active]);
    }

    public function move(int $id, int $direction): void
    {
        $this->authorize('manage-company');
        $list = WorkPhase::forTenant(false)->values();
        $index = $list->search(fn ($p) => $p->id === $id);
        $swap = $list->get($index + $direction);
        if ($index === false || ! $swap) {
            return;
        }
        $list->each(fn ($p, $i) => $p->position !== $i && $p->update(['position' => $i]));
        $list[$index]->update(['position' => $index + $direction]);
        $swap->update(['position' => $index]);
        $this->load();
    }

    public function render()
    {
        return view('reporting::work-phases', ['phases' => WorkPhase::forTenant(false)]);
    }
}
