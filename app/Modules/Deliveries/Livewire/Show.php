<?php

namespace App\Modules\Deliveries\Livewire;

use App\Models\User;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Deliveries\Models\DeliveryNote;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class Show extends Component
{
    #[Locked]
    public int $noteId;

    public function mount(int $note): void
    {
        $this->noteId = $this->findNote($note)->id;
    }

    private function findNote(int $id): DeliveryNote
    {
        /** @var User $user */
        $user = Auth::user();

        return DeliveryNote::query()
            ->visibleTo($user)
            ->with(['site:id,name', 'supplier:id,name', 'receiver:id,name', 'lines.orderLine' => fn ($q) => $q->with(['product:id,code,name', 'order:id,number'])])
            ->findOrFail($id);
    }

    /** Ștergerea unei recepții greșite (doar aprovizionare / administrator). */
    public function delete(RecordDelivery $action): void
    {
        $this->authorize('manage-orders');

        $note = $this->findNote($this->noteId);
        $siteId = $note->site_id;
        $action->delete($note);

        session()->flash('success', 'Recepția avizului '.$note->number.' a fost ștearsă, iar situația a fost recalculată.');
        $this->redirect(route('sites.show', $siteId), navigate: true);
    }

    public function render()
    {
        $note = $this->findNote($this->noteId);

        return view('deliveries::show', ['note' => $note])->title('Aviz '.$note->number);
    }
}
