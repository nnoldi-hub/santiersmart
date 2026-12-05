<?php

namespace App\Modules\Reporting\Livewire;

use App\Models\User;
use App\Modules\Reporting\Actions\ReportBuilder;
use App\Modules\Reporting\Models\SitePhase;
use App\Modules\Reporting\Models\WorkPhase;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Support\NumberParser;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Rapoarte')]
class Reports extends Component
{
    #[Url(except: 'achizitii')]
    public string $tab = 'achizitii';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $site = '';

    #[Url(except: '')]
    public string $phase = '';

    #[Url(except: '')]
    public string $supplier = '';

    /** Planificarea etapelor pe șantierul ales. @var array<int, array{starts_on: string, ends_on: string, budget: string}> */
    public array $plan = [];

    public bool $showPlan = false;

    public function mount(): void
    {
        $this->authorize('view-reports');
        $this->from = $this->from ?: today()->startOfMonth()->toDateString();
        $this->to = $this->to ?: today()->toDateString();
        if (! array_key_exists($this->tab, ReportBuilder::REPORTS)) {
            $this->tab = 'achizitii';
        }
    }

    public function preset(string $preset): void
    {
        [$from, $to] = match ($preset) {
            'luna_trecuta' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'trimestru' => [today()->startOfQuarter(), today()],
            'an' => [today()->startOfYear(), today()],
            'tot' => [today()->subYears(10), today()],
            default => [today()->startOfMonth(), today()],
        };
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    public function openPlan(): void
    {
        $this->authorize('manage-sites');
        abort_if($this->site === '', 400);

        $existing = SitePhase::query()->where('site_id', (int) $this->site)->get()->keyBy('work_phase_id');
        $this->plan = [];
        foreach (WorkPhase::forTenant() as $p) {
            $sp = $existing->get($p->id);
            $this->plan[$p->id] = [
                'starts_on' => $sp?->starts_on?->toDateString() ?? '',
                'ends_on' => $sp?->ends_on?->toDateString() ?? '',
                'budget' => $sp?->budget !== null ? rtrim(rtrim((string) $sp->budget, '0'), '.') : '',
            ];
        }
        $this->showPlan = true;
    }

    public function savePlan(): void
    {
        $this->authorize('manage-sites');
        /** @var User $user */
        $user = Auth::user();
        $site = Site::query()->visibleTo($user)->findOrFail((int) $this->site);
        $phaseIds = WorkPhase::forTenant()->pluck('id')->all();

        foreach ($this->plan as $phaseId => $row) {
            if (! in_array((int) $phaseId, $phaseIds, true)) {
                continue;
            }
            $start = $row['starts_on'] ?: null;
            $end = $row['ends_on'] ?: null;
            $budget = trim((string) $row['budget']) !== '' ? NumberParser::parse($row['budget']) : null;

            if ($start && $end && $end < $start) {
                $this->addError("plan.$phaseId.ends_on", 'Sfârșitul e înainte de început.');

                return;
            }

            if (! $start && ! $end && $budget === null) {
                SitePhase::query()->where('site_id', $site->id)->where('work_phase_id', $phaseId)->delete();

                continue;
            }

            SitePhase::query()->updateOrCreate(
                ['site_id' => $site->id, 'work_phase_id' => (int) $phaseId],
                ['starts_on' => $start, 'ends_on' => $end, 'budget' => $budget],
            );
        }

        $this->showPlan = false;
        $this->dispatch('toast', type: 'success', message: 'Planificarea etapelor a fost salvată.');
    }

    /** @return array<string, string> */
    private function filters(): array
    {
        return array_filter(['from' => $this->from, 'to' => $this->to, 'site' => $this->site, 'phase' => $this->phase, 'supplier' => $this->supplier]);
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        return view('reporting::reports', [
            'doc' => app(ReportBuilder::class)->build($this->tab, $this->filters(), $user),
            'reports' => ReportBuilder::REPORTS,
            'sites' => Site::query()->visibleTo($user)->orderBy('name')->pluck('name', 'id'),
            'phases' => WorkPhase::options(),
            'suppliers' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
            'exportQuery' => $this->filters() + ['raport' => $this->tab],
            'canPlan' => $user->can('manage-sites'),
        ]);
    }
}
