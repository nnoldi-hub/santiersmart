<?php

namespace App\Modules\Inventory\Livewire;

use App\Models\User;
use App\Modules\Inventory\Models\Tool;
use App\Modules\Inventory\Models\ToolAssignment;
use App\Modules\Sites\Models\Site;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Scule și echipamente: cine are ce, pe ce șantier, de când.
 */
#[Layout('layouts.app')]
#[Title('Scule și echipamente')]
class Tools extends Component
{
    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';   // '' | liber | folosinta

    // sculă
    public bool $showTool = false;

    public ?int $editingId = null;

    /** @var array<string, string> */
    public array $tool = ['name' => '', 'code' => '', 'category' => '', 'notes' => ''];

    // dare în folosință
    public ?int $assignToolId = null;

    /** @var array<string, string> */
    public array $assign = ['holder' => '', 'site_id' => '', 'given_on' => '', 'notes' => ''];

    public function newTool(): void
    {
        $this->authorize('manage-orders');
        $this->resetValidation();
        $this->editingId = null;
        $this->tool = ['name' => '', 'code' => '', 'category' => '', 'notes' => ''];
        $this->showTool = true;
    }

    public function editTool(int $id): void
    {
        $this->authorize('manage-orders');
        $t = Tool::findOrFail($id);
        $this->resetValidation();
        $this->editingId = $t->id;
        $this->tool = ['name' => $t->name, 'code' => (string) $t->code, 'category' => (string) $t->category, 'notes' => (string) $t->notes];
        $this->showTool = true;
    }

    public function saveTool(): void
    {
        $this->authorize('manage-orders');
        $data = $this->validate([
            'tool.name' => ['required', 'string', 'max:160'],
            'tool.code' => ['nullable', 'string', 'max:60'],
            'tool.category' => ['nullable', 'string', 'max:80'],
            'tool.notes' => ['nullable', 'string', 'max:500'],
        ], [], ['tool.name' => 'denumire'])['tool'];

        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);
        $this->editingId ? Tool::findOrFail($this->editingId)->update($data) : Tool::create($data + ['is_active' => true]);

        $this->showTool = false;
        $this->dispatch('toast', type: 'success', message: 'Scula a fost salvată.');
    }

    public function deleteTool(int $id): void
    {
        $this->authorize('manage-orders');
        Tool::findOrFail($id)->update(['is_active' => false]);
        $this->showTool = false;
        $this->dispatch('toast', type: 'success', message: 'Scula a fost scoasă din evidență.');
    }

    public function openAssign(int $toolId): void
    {
        $this->authorize('manage-orders');
        $this->resetValidation();
        $this->assignToolId = Tool::findOrFail($toolId)->id;
        $this->assign = ['holder' => '', 'site_id' => '', 'given_on' => today()->toDateString(), 'notes' => ''];
    }

    public function saveAssign(): void
    {
        $this->authorize('manage-orders');
        /** @var User $user */
        $user = Auth::user();

        $data = $this->validate([
            'assign.holder' => ['required', 'string', 'max:120'],
            'assign.site_id' => ['nullable', Rule::in(Site::query()->visibleTo($user)->pluck('id')->all())],
            'assign.given_on' => ['required', 'date', 'before_or_equal:today'],
            'assign.notes' => ['nullable', 'string', 'max:500'],
        ], [], ['assign.holder' => 'cine a preluat', 'assign.given_on' => 'data'])['assign'];

        $tool = Tool::with('current')->findOrFail($this->assignToolId);
        $tool->current?->update(['returned_on' => $data['given_on']]);   // trecere directă de la cineva la altcineva

        ToolAssignment::create([
            'tool_id' => $tool->id,
            'holder' => $data['holder'],
            'site_id' => $data['site_id'] !== '' ? (int) $data['site_id'] : null,
            'given_on' => $data['given_on'],
            'notes' => $data['notes'] ?: null,
            'user_id' => $user->id,
        ]);

        $this->assignToolId = null;
        $this->dispatch('toast', type: 'success', message: $tool->name.' a fost dată în folosință.');
    }

    public function returnTool(int $toolId): void
    {
        $this->authorize('manage-orders');
        Tool::with('current')->findOrFail($toolId)->current?->update(['returned_on' => today()]);
        $this->dispatch('toast', type: 'success', message: 'Scula a fost returnată.');
    }

    public function boot(): void
    {
        abort_unless(\App\Shared\Support\Features::enabled('scule'), 404);
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        $tools = Tool::query()->where('is_active', true)
            ->with(['current.site:id,name', 'assignments' => fn ($q) => $q->with('site:id,name')->limit(5)])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('code', 'like', '%'.$this->search.'%')->orWhere('category', 'like', '%'.$this->search.'%')))
            ->orderBy('name')->get()
            ->when($this->status === 'liber', fn ($c) => $c->filter(fn ($t) => ! $t->current))
            ->when($this->status === 'folosinta', fn ($c) => $c->filter(fn ($t) => (bool) $t->current));

        return view('inventory::tools', [
            'tools' => $tools,
            'sites' => Site::query()->visibleTo($user)->active()->orderBy('name')->pluck('name', 'id'),
            'canEdit' => $user->can('manage-orders'),
            'assignTool' => $this->assignToolId ? Tool::find($this->assignToolId) : null,
        ]);
    }
}
