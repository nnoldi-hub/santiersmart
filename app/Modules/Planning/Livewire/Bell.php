<?php

namespace App\Modules\Planning\Livewire;

use App\Models\User;
use App\Modules\Planning\Notifications\PlanningAlert;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Clopoțelul de atenționări din meniu.
 */
class Bell extends Component
{
    /** left | right – în ce parte se deschide lista */
    public string $align = 'left';

    public function open(string $id): void
    {
        $notification = $this->user()->notifications()->whereKey($id)->first();

        if ($notification) {
            $notification->markAsRead();
            $this->redirect($notification->data['url'] ?? route('planning.index'), navigate: true);
        }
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
        $query = $this->user()->notifications()->whereIn('type', [PlanningAlert::class, \App\Modules\Tenancy\Notifications\AccountActivity::class]);

        return view('planning::bell', [
            'unread' => (clone $query)->whereNull('read_at')->count(),
            'items' => $query->latest()->limit(8)->get(),
        ]);
    }
}
