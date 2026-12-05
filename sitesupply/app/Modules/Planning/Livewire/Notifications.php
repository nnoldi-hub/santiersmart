<?php

namespace App\Modules\Planning\Livewire;

use App\Models\User;
use App\Modules\Planning\Notifications\PlanningAlert;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Atenționări')]
class Notifications extends Component
{
    use WithPagination;

    public bool $onlyUnread = false;

    public function markRead(string $id): void
    {
        $this->user()->notifications()->whereKey($id)->first()?->markAsRead();
    }

    public function markAllRead(): void
    {
        $this->user()->unreadNotifications()->whereIn('type', [PlanningAlert::class, \App\Modules\Tenancy\Notifications\AccountActivity::class])->update(['read_at' => now()]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function render()
    {
        return view('planning::notifications', [
            'items' => $this->user()->notifications()->whereIn('type', [PlanningAlert::class, \App\Modules\Tenancy\Notifications\AccountActivity::class])
                ->when($this->onlyUnread, fn ($q) => $q->whereNull('read_at'))
                ->latest()->paginate(30),
        ]);
    }
}
