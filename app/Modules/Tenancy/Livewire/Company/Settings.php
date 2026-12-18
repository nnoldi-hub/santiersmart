<?php

namespace App\Modules\Tenancy\Livewire\Company;

use App\Modules\Deliveries\Models\DeliveryDraft;
use App\Shared\Ocr\DocumentExtractor;
use App\Shared\Tenancy\CurrentTenant;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Setări firmă')]
class Settings extends Component
{
    public string $name = '';

    public string $cui = '';

    public string $reg_com = '';

    public string $address = '';

    public string $city = '';

    public string $county = '';

    public string $email = '';

    public string $phone = '';

    /** Module opționale pornite pentru firmă. @var array<string, bool> */
    public array $modules = [];

    /** Sugestii de module pe dashboard (pornite implicit; oprite = „Fără sugestii de module”). */
    public bool $suggestions = true;

    public string $remindDays = '2';

    public string $remindMax = '2';

    public bool $remindEmail = false;

    public bool $procurementSeesAll = false;

    public function mount(CurrentTenant $current): void
    {
        $tenant = $current->get();
        $this->modules = collect(\App\Shared\Support\Features::MODULES)
            ->mapWithKeys(fn ($m, $key) => [$key => (bool) $tenant->setting('modules.'.$key, false)])->all();
        $this->suggestions = ! $tenant->setting('suggestions.off', false);
        $this->remindDays = (string) $tenant->setting('reminders.after_days', 2);
        $this->remindMax = (string) $tenant->setting('reminders.max', 2);
        $this->remindEmail = (bool) $tenant->setting('reminders.email_supplier', false);
        $this->procurementSeesAll = (bool) $tenant->setting('procurement.see_all', false);

        $this->fill([
            'name' => $tenant->name,
            'cui' => (string) $tenant->cui,
            'reg_com' => (string) $tenant->reg_com,
            'address' => (string) $tenant->address,
            'city' => (string) $tenant->city,
            'county' => (string) $tenant->county,
            'email' => (string) $tenant->email,
            'phone' => (string) $tenant->phone,
        ]);
    }

    public function updatedProcurementSeesAll(): void
    {
        $this->authorize('manage-company');
        app(CurrentTenant::class)->get()->putSetting('procurement.see_all', $this->procurementSeesAll);
        $this->dispatch('toast', type: 'success', message: $this->procurementSeesAll
            ? 'Aprovizionarea vede acum toate șantierele.'
            : 'Fiecare om de la aprovizionare vede doar șantierele lui.');
    }

    public function saveReminders(): void
    {
        $this->authorize('manage-company');
        $this->validate([
            'remindDays' => ['required', 'integer', 'min:1', 'max:30'],
            'remindMax' => ['required', 'integer', 'min:1', 'max:10'],
        ], [], ['remindDays' => 'zile', 'remindMax' => 'număr de reamintiri']);

        $tenant = app(CurrentTenant::class)->get();
        $tenant->putSetting('reminders.after_days', (int) $this->remindDays);
        $tenant->putSetting('reminders.max', (int) $this->remindMax);
        $tenant->putSetting('reminders.email_supplier', $this->remindEmail);
        $this->dispatch('toast', type: 'success', message: 'Reamintirile au fost salvate.');
    }

    public function updatedSuggestions(): void
    {
        $this->authorize('manage-company');
        app(CurrentTenant::class)->get()->putSetting('suggestions.off', ! $this->suggestions);
        $this->dispatch('toast', type: 'success', message: $this->suggestions
            ? 'Sugestiile de module apar din nou pe dashboard, când e cazul.'
            : 'Nu mai apar sugestii de module. Modulele se pornesc de aici, de mai sus.');
    }

    public function updatedModules(mixed $value, string $key): void
    {
        $this->authorize('manage-company');
        abort_unless(array_key_exists($key, \App\Shared\Support\Features::MODULES), 404);

        app(CurrentTenant::class)->get()->putSetting('modules.'.$key, (bool) $value);
        $label = \App\Shared\Support\Features::MODULES[$key]['label'];
        $this->dispatch('toast', type: 'success', message: $label.($value ? ' – pornit.' : ' – oprit. Datele rămân și reapar dacă îl pornești din nou.'));
    }

    /** Completează datele firmei de la ANAF, după CUI (nu salvează – utilizatorul verifică și apasă „Salvează”). */
    public function fillFromAnaf(): void
    {
        $this->authorize('manage-company');
        $company = \App\Shared\Anaf\AnafLookup::run($this, 'cui', $this->cui);
        if (! $company) {
            return;
        }
        $this->name = $this->name !== '' ? $this->name : $company['name'];
        foreach (['reg_com', 'address', 'city', 'county'] as $field) {
            $this->{$field} = $company[$field] !== '' ? $company[$field] : $this->{$field};
        }
        $this->phone = $this->phone !== '' ? $this->phone : $company['phone'];
        $this->dispatch('toast', type: 'success', message: 'Am completat datele de la ANAF ('.$company['name'].'). Verifică-le și apasă „Salvează”.');
    }

    public function save(CurrentTenant $current): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:190'],
            'cui' => ['nullable', 'string', 'max:20', 'regex:/^(RO)?\s?\d{2,10}$/i'],
            'reg_com' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:190'],
            'city' => ['nullable', 'string', 'max:100'],
            'county' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
        ], [
            'cui.regex' => 'Codul fiscal trebuie să conțină doar cifre, opțional cu prefixul RO.',
        ]);

        $current->get()->update(array_map(fn ($v) => $v === '' ? null : $v, $data));

        $this->dispatch('toast', type: 'success', message: 'Datele firmei au fost salvate.');
    }

    public function render()
    {
        $extractor = app(DocumentExtractor::class);

        return view('tenancy::company.settings', [
            'ocrName' => $extractor->name(),
            'ocrPagesMonth' => (int) DeliveryDraft::query()->where('created_at', '>=', now()->startOfMonth())
                ->whereNotIn('ocr_driver', ['none', 'demo'])->sum('pages'),
            'ocrDocsMonth' => DeliveryDraft::query()->where('created_at', '>=', now()->startOfMonth())->count(),
            'spvConfigured' => \App\Modules\Invoices\Spv\SpvClient::configured(),
            'currentTenant' => app(CurrentTenant::class)->get(),
            'suggestionsAvailable' => (bool) config('sitesupply.module_suggestions.enabled', true),
            'suggestionHistory' => \App\Modules\Tenancy\Models\ModuleSuggestionEvent::query()
                ->selectRaw('module, event, COUNT(*) as n, MAX(created_at) as last_at')
                ->groupBy('module', 'event')->get()->groupBy('module'),
            'suggestionUsage' => app(\App\Modules\Tenancy\Suggestions\ModuleSuggestions::class)->usage()->groupBy('module'),
            'spv' => \App\Modules\Invoices\Spv\SpvConnection::query()->first(),
            'spvImported' => \App\Modules\Invoices\Spv\SpvMessage::query()->where('status', 'importat')->count(),
            'spvProblems' => \App\Modules\Invoices\Spv\SpvMessage::query()->where('status', 'eroare')->latest('updated_at')->limit(3)->get(['anaf_id', 'note']),
        ]);
    }
}
