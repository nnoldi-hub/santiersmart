<?php

namespace App\Modules\Sites\Livewire;

use App\Models\User;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Sites\Models\Delegation;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Înlocuitor pe perioada concediului / bolii: cineva lucrează temporar pe șantierele mele.
 * În Profil fiecare își gestionează înlocuirile; administratorul (all=true) le vede și le creează pentru oricine.
 */
class Delegations extends Component
{
    public bool $all = false;

    public bool $showForm = false;

    public string $owner_id = '';

    public string $delegate_id = '';

    public string $starts_on = '';

    public string $ends_on = '';

    public string $note = '';

    public function mount(bool $all = false): void
    {
        $this->all = $all && Auth::user()->isAdmin();
    }

    public function open(): void
    {
        $this->resetValidation();
        $this->owner_id = $this->all ? '' : (string) Auth::id();
        $this->delegate_id = '';
        $this->starts_on = today()->toDateString();
        $this->ends_on = today()->addDays(7)->toDateString();
        $this->note = '';
        $this->showForm = true;
    }

    public function save(): void
    {
        /** @var User $user */
        $user = Auth::user();
        $people = $this->people()->pluck('id')->all();

        $data = $this->validate([
            'owner_id' => ['required', Rule::in($this->all ? $people : [$user->id])],
            'delegate_id' => ['required', 'different:owner_id', Rule::in($people)],
            'starts_on' => ['required', 'date', 'after_or_equal:today'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'before_or_equal:'.today()->addYear()->toDateString()],
            'note' => ['nullable', 'string', 'max:190'],
        ], [
            'delegate_id.different' => 'Alege altă persoană decât cea înlocuită.',
        ], ['owner_id' => 'cine pleacă', 'delegate_id' => 'înlocuitor', 'starts_on' => 'de la', 'ends_on' => 'până la']);

        $delegation = Delegation::create($data + ['created_by' => $user->id]);
        $delegation->load('owner:id,name', 'delegate:id,name');

        $period = $delegation->starts_on->format('d.m').' – '.$delegation->ends_on->format('d.m.Y');
        $delegation->delegate->notify(new PlanningAlert([
            'key' => 'inlocuire|'.$delegation->id,
            'type' => 'inlocuire',
            'title' => 'Îl înlocuiești pe '.$delegation->owner->name,
            'body' => $period.' – vezi și lucrezi pe șantierele lui'.($data['note'] ? ' · '.$data['note'] : ''),
            'url' => route('sites.index'),
            'color' => 'blue',
        ]));
        if ((int) $data['owner_id'] !== $user->id) {
            $delegation->owner->notify(new PlanningAlert([
                'key' => 'inlocuit|'.$delegation->id,
                'type' => 'inlocuire',
                'title' => $delegation->delegate->name.' te înlocuiește',
                'body' => $period.' (setat de '.$user->name.')',
                'url' => route('profile'),
                'color' => 'blue',
            ]));
        }

        $this->showForm = false;
        $this->dispatch('toast', type: 'success', message: $delegation->delegate->name.' te înlocuiește '.$period.'.');
    }

    public function stop(int $id): void
    {
        $user = Auth::user();
        $delegation = Delegation::query()->findOrFail($id);
        abort_unless($user->isAdmin() || in_array($user->id, [$delegation->owner_id, $delegation->delegate_id], true), 403);

        $delegation->update(['stopped_at' => now()]);
        $this->dispatch('toast', type: 'success', message: 'Înlocuirea a fost oprită.');
    }

    /** Cine poate înlocui / fi înlocuit: oamenii activi de la aprovizionare (administratorul vede oricum tot). */
    private function people()
    {
        return User::query()->where('is_active', true)
            ->where('role', Role::Procurement->value)->orderBy('name')->get(['id', 'name', 'role']);
    }

    public function render()
    {
        $user = Auth::user();

        return view('sites::delegations', [
            'items' => Delegation::query()->with('owner:id,name', 'delegate:id,name')
                ->when(! $this->all, fn ($q) => $q->where(fn ($w) => $w->where('owner_id', $user->id)->orWhere('delegate_id', $user->id)))
                ->where(fn ($q) => $q->whereNull('stopped_at')->whereDate('ends_on', '>=', today()->subDays(30))
                    ->orWhere('stopped_at', '>=', now()->subDays(30)))
                ->orderByDesc('starts_on')->limit(30)->get(),
            'people' => $this->people(),
        ]);
    }
}
