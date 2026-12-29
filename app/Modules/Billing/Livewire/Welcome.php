<?php

namespace App\Modules\Billing\Livewire;

use App\Modules\Sites\Enums\SiteStatus;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Primul ecran după înscriere, în doi pași (se poate sări oricând):
 *  1. „Cum se numește primul tău șantier?”
 *  2. necesarul din Excel, o comandă de test trimisă pe emailul tău sau prima comandă adevărată.
 */
#[Layout('layouts.app')]
#[Title('Bun venit')]
class Welcome extends Component
{
    public int $step = 1;

    public string $siteName = '';

    public string $city = '';

    public ?int $siteId = null;

    public function mount(): void
    {
        // dacă firma are deja un șantier, sare direct la pasul 2
        if ($site = Site::query()->orderBy('id')->first()) {
            $this->siteId = $site->id;
            $this->step = 2;
        }
    }

    public function createSite(): void
    {
        $this->validate(
            ['siteName' => 'required|string|max:255', 'city' => 'nullable|string|max:100'],
            [],
            ['siteName' => 'denumirea șantierului', 'city' => 'localitatea'],
        );

        $site = Site::create([
            'name' => trim($this->siteName),
            'city' => trim($this->city) ?: null,
            'status' => SiteStatus::Active,
        ]);

        $this->siteId = $site->id;
        $this->step = 2;
    }

    /** Furnizor „de test” cu emailul utilizatorului: comanda trimisă ajunge la el, ca să vadă ce primește un furnizor. */
    public function testOrder(): void
    {
        abort_unless($this->siteId && Auth::user()?->can('manage-orders'), 403);

        $email = (string) Auth::user()->email;
        $supplier = Supplier::query()->where('email', $email)->where('name', 'Furnizor de test (tu)')->first()
            ?? Supplier::create([
                'name' => 'Furnizor de test (tu)',
                'email' => $email,
                'notes' => 'Creat la pornire: comenzile trimise aici ajung la tine, ca să vezi ce primește un furnizor. Îl poți șterge oricând.',
            ]);

        $this->redirect(route('orders.create', ['site' => $this->siteId, 'supplier' => $supplier->id]));
    }

    public function skip(): void
    {
        app(CurrentTenant::class)->get()?->putSetting('onboarding.welcome_done', now()->toDateTimeString());
        $this->redirect(route('dashboard'));
    }

    public function render()
    {
        return view('billing::welcome', [
            'site' => $this->siteId ? Site::query()->find($this->siteId) : null,
            'canOrder' => (bool) Auth::user()?->can('manage-orders'),
        ]);
    }
}
