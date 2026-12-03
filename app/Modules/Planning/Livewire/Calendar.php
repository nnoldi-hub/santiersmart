<?php

namespace App\Modules\Planning\Livewire;

use App\Models\User;
use App\Modules\Planning\Actions\PlanningService;
use App\Modules\Planning\Models\Reminder;
use App\Modules\Sites\Models\Site;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Calendarul aprovizionării: ce trebuie comandat și până când, livrările așteptate,
 * necesarul pe șantier și mementourile. Vizualizare lunară sau agendă.
 */
#[Layout('layouts.app')]
#[Title('Planificare')]
class Calendar extends Component
{
    /** agenda | luna */
    #[Url(as: 'view', except: 'agenda')]
    public string $mode = 'agenda';

    /** Luna afișată, format Y-m */
    #[Url(except: '')]
    public string $month = '';

    #[Url(except: '')]
    public string $site = '';

    /** @var array<int, string> */
    #[Url(except: ['comanda', 'livrare', 'necesar', 'memento'])]
    public array $types = ['comanda', 'livrare', 'necesar', 'memento'];

    public ?string $selectedDay = null;

    // Memento
    public bool $showReminder = false;

    public ?int $editingReminderId = null;

    /** @var array<string, string> */
    public array $reminder = [];

    public function mount(): void
    {
        $this->month = $this->month ?: today()->format('Y-m');
        $this->resetReminder();
    }

    private function currentMonth(): Carbon
    {
        try {
            return Carbon::createFromFormat('!Y-m', $this->month) ?: today()->startOfMonth();
        } catch (\Throwable) {
            return today()->startOfMonth();
        }
    }

    public function previousMonth(): void
    {
        $this->month = $this->currentMonth()->subMonth()->format('Y-m');
        $this->selectedDay = null;
    }

    public function nextMonth(): void
    {
        $this->month = $this->currentMonth()->addMonth()->format('Y-m');
        $this->selectedDay = null;
    }

    public function goToday(): void
    {
        $this->month = today()->format('Y-m');
        $this->selectedDay = today()->toDateString();
    }

    public function selectDay(string $date): void
    {
        $this->selectedDay = $this->selectedDay === $date ? null : $date;
    }

    // ---------------- Mementouri ----------------

    public function newReminder(?string $date = null): void
    {
        $this->resetReminder();
        $this->reminder['due_on'] = $date ?: ($this->selectedDay ?: today()->toDateString());
        $this->reminder['site_id'] = $this->site;
        $this->showReminder = true;
    }

    public function editReminder(int $id): void
    {
        /** @var User $user */
        $user = Auth::user();
        $r = Reminder::query()->visibleTo($user)->findOrFail($id);

        $this->resetReminder();
        $this->editingReminderId = $r->id;
        $this->reminder = [
            'title' => $r->title,
            'due_on' => $r->due_on->toDateString(),
            'site_id' => (string) ($r->site_id ?? ''),
            'assigned_to' => (string) ($r->assigned_to ?? ''),
            'notes' => (string) $r->notes,
        ];
        $this->showReminder = true;
    }

    public function saveReminder(): void
    {
        /** @var User $user */
        $user = Auth::user();

        $data = $this->validate([
            'reminder.title' => ['required', 'string', 'max:190'],
            'reminder.due_on' => ['required', 'date'],
            'reminder.site_id' => ['nullable', Rule::in(Site::query()->visibleTo($user)->pluck('id')->all())],
            'reminder.assigned_to' => ['nullable', Rule::in(User::query()->where('is_active', true)->pluck('id')->all())],
            'reminder.notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['reminder.title' => 'titlu', 'reminder.due_on' => 'data'])['reminder'];

        $attributes = array_map(fn ($v) => $v === '' ? null : $v, $data);

        $model = $this->editingReminderId
            ? Reminder::query()->visibleTo($user)->findOrFail($this->editingReminderId)
            : new Reminder(['created_by' => $user->id]);

        $model->fill($attributes)->save();

        $this->showReminder = false;
        $this->dispatch('toast', type: 'success', message: 'Mementoul a fost salvat.');
    }

    public function completeReminder(int $id): void
    {
        /** @var User $user */
        $user = Auth::user();
        Reminder::query()->visibleTo($user)->findOrFail($id)->update(['done_at' => now()]);
        $this->showReminder = false;
        $this->dispatch('toast', type: 'success', message: 'Memento bifat ca rezolvat.');
    }

    public function deleteReminder(int $id): void
    {
        /** @var User $user */
        $user = Auth::user();
        Reminder::query()->visibleTo($user)->findOrFail($id)->delete();
        $this->showReminder = false;
    }

    private function resetReminder(): void
    {
        $this->resetValidation();
        $this->editingReminderId = null;
        $this->reminder = ['title' => '', 'due_on' => today()->toDateString(), 'site_id' => '', 'assigned_to' => '', 'notes' => ''];
    }

    public function render()
    {
        $planning = app(PlanningService::class);
        /** @var User $user */
        $user = Auth::user();
        $siteId = $this->site !== '' ? (int) $this->site : null;
        $types = array_values(array_intersect($this->types, array_keys(PlanningService::TYPES)));

        $month = $this->currentMonth();
        $gridStart = $month->copy()->startOfMonth()->startOfWeek();
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek();

        $data = ['agenda' => [], 'weeks' => [], 'byDay' => collect(), 'dayEvents' => collect()];

        if ($this->mode === 'luna') {
            $events = $planning->events($user, $gridStart, $gridEnd, $siteId, $types)
                ->filter(fn ($e) => $e['date']->between($gridStart, $gridEnd));
            $data['byDay'] = $events->groupBy(fn ($e) => $e['date']->toDateString());

            $weeks = [];
            for ($day = $gridStart->copy(); $day->lte($gridEnd); $day->addDay()) {
                $weeks[intdiv($gridStart->diffInDays($day), 7)][] = $day->copy();
            }
            $data['weeks'] = $weeks;
            $data['dayEvents'] = $this->selectedDay ? ($data['byDay'][$this->selectedDay] ?? collect()) : collect();
        } else {
            $data['agenda'] = $planning->agenda($user, $siteId, $types);
        }

        return view('planning::calendar', $data + [
            'monthDate' => $month,
            'sites' => Site::query()->visibleTo($user)->active()->orderBy('name')->pluck('name', 'id'),
            'users' => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'typeLabels' => PlanningService::TYPES,
        ]);
    }
}
