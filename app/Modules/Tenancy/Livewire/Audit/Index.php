<?php

namespace App\Modules\Tenancy\Livewire\Audit;

use App\Shared\Audit\AuditLog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Jurnal de activitate')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $event = '';

    public function updatedEvent(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $logs = AuditLog::query()
            ->with('user:id,name')
            ->when($this->event !== '', fn ($q) => $q->where('event', $this->event))
            ->latest('created_at')
            ->latest('id')
            ->paginate(config('sitesupply.per_page'));

        return view('tenancy::audit.index', ['logs' => $logs]);
    }
}
