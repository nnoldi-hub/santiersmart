<?php

namespace App\Modules\Tenancy\Suggestions;

use App\Models\User;
use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Inventory\Actions\StockService;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Quotes\Models\QuoteRequest;
use App\Modules\Sites\Actions\SiteMaterialSummary;
use App\Modules\Sites\Enums\SiteStatus;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\ModuleSuggestionEvent;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Notifications\AccountActivity;
use App\Shared\Support\Features;
use App\Shared\Support\Format;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sugestii de module legate de momente din folosire, nu de o listă din setări:
 *
 *   stoc            → s-a recepționat peste necesar pe un șantier, sau firma are deja multe recepții
 *   oferte          → același material comandat de mai multe ori, de la un singur furnizor, cu valoare mare
 *   transferuri     → un șantier are pe stoc ce altul mai are de comandat (cere „stoc” pornit)
 *   retur_inventar  → șantier finalizat cu marfă pe stoc, sau final de lună cu consum (cere „stoc” pornit)
 *
 * Reguli ca să nu devină sâcâitor:
 *   - o singură sugestie odată, doar după ce firma a trecut de „Primii pași” (prima recepție)
 *   - dacă sunt mai multe motive, câștigă cel cu termen apropiat, apoi cel cu valoarea mai mare (în lei)
 *   - după orice răspuns, nicio sugestie nouă 7 zile; după o pornire, 14 zile (să apuce să folosească modulul)
 *   - surplusul și stocul din aplicație sunt calculate, nu numărate: mesajele spun „par să fi rămas” și cer confirmare
 *   - potrivirea între șantiere: același material din catalog și aceeași unitate, fără denumiri generice
 *   - măsurăm folosirea, nu doar apăsarea: a făcut un bon / o mutare / o cerere de ofertă în 14 zile? (usage())
 *   - „Mai târziu” o readuce cel mai devreme peste 14 zile, și doar dacă motivul există încă
 *   - „Nu mă interesează” o oprește de tot (modulul rămâne în Setări firmă)
 *   - decide administratorul; aprovizionarea o poate doar propune administratorului; ceilalți nu o văd
 *   - firma poate opri toate sugestiile din Setări firmă; instalarea întreagă, din .env
 *
 * Starea stă în tenants.settings[suggestions], jurnalul în module_suggestion_events.
 */
class ModuleSuggestions
{
    /** Ordinea în care se verifică declanșatoarele (prima potrivită se afișează). */
    public const ORDER = ['stoc', 'oferte', 'transferuri', 'retur_inventar'];

    public const QUIET_DAYS = 7;

    /** După o pornire: pauză mai lungă, ca firma să apuce să folosească modulul nou (și să vedem dacă îl folosește). */
    public const QUIET_AFTER_ACCEPT_DAYS = 14;

    /** Fereastra în care măsurăm dacă modulul pornit a fost și folosit. */
    public const USAGE_WINDOW_DAYS = 14;

    public const LATER_DAYS = 14;

    /** Pragurile declanșatoarelor (ajustabile din config/sitesupply.php → module_suggestions). */
    private function threshold(string $key, int|float $default): int|float
    {
        return config('sitesupply.module_suggestions.'.$key, $default);
    }

    public static function enabledFor(?Tenant $tenant): bool
    {
        return $tenant !== null
            && (bool) config('sitesupply.module_suggestions.enabled', true)
            && ! $tenant->setting('suggestions.off', false);
    }

    /**
     * Sugestia de arătat acum utilizatorului, sau null.
     *
     * @return array{module: string, label: string, title: string, message: string, cta: string, url: string, details: array<string, mixed>, proposed_by: ?string}|null
     */
    public function current(Tenant $tenant, User $user): ?array
    {
        if (! self::enabledFor($tenant) || ! in_array($user->role, [Role::Admin, Role::Procurement], true)) {
            return null;
        }

        // nu peste „Primii pași”: întâi prima recepție
        if (! $tenant->setting('onboarding.hidden') && ! DeliveryNote::query()->exists()) {
            return null;
        }

        $quietUntil = $tenant->setting('suggestions.quiet_until');
        if ($quietUntil && Carbon::parse($quietUntil)->isFuture()) {
            return null;
        }

        $suggestion = $this->detect($tenant);
        // rezultatul e din cache: verifică din nou că modulul n-a fost între timp pornit, amânat sau refuzat
        if (! $suggestion || ! $this->eligible($tenant, $suggestion['module'])) {
            return null;
        }

        if ($user->role === Role::Procurement && $this->proposedRecently($tenant, $suggestion['module'])) {
            return null;   // a propus deja; acum decide administratorul
        }

        $this->markShown($tenant, $user, $suggestion);
        $suggestion['proposed_by'] = $tenant->setting('suggestions.modules.'.$suggestion['module'].'.proposed_by_name');

        return $suggestion;
    }

    /**
     * Sugestia cu motivul cel mai puternic acum. Toate declanșatoarele sunt verificate; câștigă întâi cea cu termen
     * apropiat (necesar în următoarele 14 zile), apoi cea cu valoarea concretă cea mai mare.
     * Rezultatul se ține în cache o oră (calculul trece prin stocuri și situații).
     *
     * @return array{module: string, label: string, title: string, message: string, cta: string, url: string, value: float, due: ?string, details: array<string, mixed>}|null
     */
    public function detect(Tenant $tenant): ?array
    {
        return Cache::remember($this->cacheKey($tenant), now()->addHour(), function () use ($tenant) {
            $candidates = collect(self::ORDER)
                ->filter(fn (string $module) => $this->eligible($tenant, $module))
                ->map(fn (string $module) => ($found = match ($module) {
                    'stoc' => $this->detectStock(),
                    'oferte' => $this->detectQuotes(),
                    'transferuri' => $this->detectTransfers(),
                    'retur_inventar' => $this->detectReturns(),
                    default => null,
                }) ? ['module' => $module, 'label' => Features::MODULES[$module]['label']] + $found + ['value' => 0.0, 'due' => null] : null)
                ->filter()
                ->values();

            return self::rank($candidates)->first();
        });
    }

    /**
     * Ordinea între sugestii: întâi cele cu termen în următoarele 14 zile (cel mai apropiat primul), apoi după valoare.
     *
     * @param  Collection<int, array<string, mixed>>  $candidates
     * @return Collection<int, array<string, mixed>>
     */
    public static function rank($candidates)
    {
        $soon = today()->addDays(14)->toDateString();

        return $candidates->sort(function ($a, $b) use ($soon) {
            $aUrgent = $a['due'] !== null && $a['due'] <= $soon;
            $bUrgent = $b['due'] !== null && $b['due'] <= $soon;
            if ($aUrgent !== $bUrgent) {
                return $aUrgent ? -1 : 1;
            }
            if ($aUrgent && $a['due'] !== $b['due']) {
                return strcmp($a['due'], $b['due']);
            }

            return $b['value'] <=> $a['value'];
        })->values();
    }

    /** Modulul poate fi sugerat: nu e pornit, nu e refuzat, nu e amânat, iar modulul de care depinde e pornit. */
    public function eligible(Tenant $tenant, string $module): bool
    {
        if (! array_key_exists($module, Features::MODULES) || $tenant->setting('modules.'.$module, false)) {
            return false;
        }

        $requires = Features::MODULES[$module]['requires'] ?? null;
        if ($requires && ! $tenant->setting('modules.'.$requires, false)) {
            return false;
        }

        $state = (array) $tenant->setting('suggestions.modules.'.$module, []);

        return match ($state['status'] ?? null) {
            'refuzat', 'pornit' => false,
            'mai_tarziu' => isset($state['until']) && Carbon::parse($state['until'])->isPast(),
            default => true,
        };
    }

    // ───────────────────────── declanșatoarele ─────────────────────────

    /**
     * Stoc: s-a recepționat peste necesar pe un șantier (cel mai valoros caz), altfel firma are deja multe recepții.
     * Surplusul e doar dedus (poate s-a consumat deja, poate necesarul a fost subestimat), deci mesajul spune „par să fi rămas”,
     * iar primul pas cere numărarea pe teren.
     */
    private function detectStock(): ?array
    {
        $prices = $this->prices();
        $best = null;

        foreach ($this->activeSites() as $site) {
            foreach (app(SiteMaterialSummary::class)->forSite($site) as $r) {
                $extra = $r['required'] !== null ? round($r['delivered'] - $r['required'], 3) : 0.0;
                if ($extra <= 0.0005 || $this->isGeneric($r['name'])) {
                    continue;
                }
                $value = round($extra * ($prices[$r['key']] ?? 0), 2);
                if (! $best || $value > $best['value']) {
                    $best = compact('site', 'r', 'extra', 'value');
                }
            }
        }

        if ($best) {
            ['site' => $site, 'r' => $r, 'extra' => $extra, 'value' => $value] = $best;

            return [
                'title' => 'Vrei să știi ce a rămas pe fiecare șantier?',
                'message' => "Pe {$site->name} s-au recepționat ".Format::qty($extra)." {$r['unit']->value} de {$r['name']} peste necesar"
                    .($value > 0 ? ' (cam '.Format::money($value).')' : '').', deci par să fi rămas pe șantier. '
                    .'Poate s-au și consumat sau necesarul a fost mai mare: cu stocul pe șantier numeri ce e pe teren, treci consumul și nu mai comanzi ce ai deja.',
                'cta' => 'Pornește stocul',
                'url' => route('sites.show', ['site' => $site->id, 'tab' => 'stoc']),
                'value' => $value,
                'details' => ['motiv' => 'peste_necesar', 'santier' => $site->name, 'material' => $r['name'], 'cantitate' => $extra, 'valoare' => $value],
            ];
        }

        $min = (int) $this->threshold('stock_min_deliveries', 10);
        $deliveries = DeliveryNote::query()->count();
        if ($deliveries < $min) {
            return null;
        }

        $sites = DeliveryNote::query()->distinct()->count('site_id');
        $busiest = DeliveryNote::query()->select('site_id', DB::raw('COUNT(*) as n'))->groupBy('site_id')->orderByDesc('n')->value('site_id');

        return [
            'title' => 'Vrei să știi ce a rămas pe fiecare șantier?',
            'message' => "Ați recepționat deja {$deliveries} avize pe {$sites} ".($sites === 1 ? 'șantier' : 'șantiere').'. '
                .'Cu stocul pe șantier treci consumul pe lucrări și vezi oricând ce a rămas.',
            'cta' => 'Pornește stocul',
            'url' => $busiest ? route('sites.show', ['site' => $busiest, 'tab' => 'stoc']) : route('stock.index'),
            'details' => ['motiv' => 'receptii', 'avize' => $deliveries, 'santiere' => $sites],
        ];
    }

    /** Cereri de ofertă: același material comandat de mai multe ori, doar de la un furnizor, cu valoare mare. */
    private function detectQuotes(): ?array
    {
        $days = (int) $this->threshold('quotes_days', 60);
        $minOrders = (int) $this->threshold('quotes_min_orders', 3);
        $minValue = (float) $this->threshold('quotes_min_value', 3000);

        $row = DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->join('products', 'products.id', '=', 'order_lines.product_id')
            ->where('orders.tenant_id', app(CurrentTenant::class)->id())
            ->whereNull('orders.deleted_at')
            ->whereNotIn('orders.status', [OrderStatus::Draft->value, OrderStatus::Cancelled->value])
            ->where('orders.order_date', '>=', today()->subDays($days)->toDateString())
            ->groupBy('order_lines.product_id', 'products.name')
            ->havingRaw('COUNT(DISTINCT orders.id) >= '.$minOrders)   // literal: SQLite compară altfel un parametru text
            ->havingRaw('COUNT(DISTINCT orders.supplier_id) = 1')
            ->havingRaw('COALESCE(SUM(order_lines.quantity * order_lines.unit_price), 0) >= '.sprintf('%.2F', $minValue))
            ->selectRaw('order_lines.product_id, products.name, COUNT(DISTINCT orders.id) as orders_count, MIN(orders.supplier_id) as supplier_id, '
                .'SUM(order_lines.quantity * order_lines.unit_price) as total, MIN(orders.order_date) as first_date')
            ->orderByDesc('total')
            ->get()
            ->first(fn ($r) => ! $this->isGeneric($r->name));

        if (! $row) {
            return null;
        }

        $supplier = Supplier::query()->withTrashed()->find($row->supplier_id)?->name ?? 'același furnizor';
        $weeks = max(1, (int) round(Carbon::parse($row->first_date)->diffInDays(today()) / 7));
        // valoarea comparabilă cu celelalte sugestii: cât se poate economisi realist la următoarele comenzi (~5%)
        $value = round((float) $row->total * 0.05, 2);

        return [
            'title' => 'Vrei să ceri prețuri de la mai mulți furnizori înainte de comandă?',
            'message' => "Ai comandat {$row->name} de {$row->orders_count} ori în ultimele {$weeks} ".($weeks === 1 ? 'săptămână' : 'săptămâni')
                .", doar de la {$supplier}, în total ".Format::money($row->total).'. '
                .'Data viitoare trimiți cererea la 2–3 furnizori (primesc un link, fără cont) și alegi oferta cea mai bună.',
            'cta' => 'Pornește cererile de ofertă',
            'url' => route('quotes.create'),
            'value' => $value,
            'details' => ['material' => $row->name, 'comenzi' => (int) $row->orders_count, 'furnizor' => $supplier, 'valoare' => round((float) $row->total, 2)],
        ];
    }

    /**
     * Mutări: un șantier are pe stoc un material pe care alt șantier activ îl mai are de comandat.
     * Potrivirea e strictă: același material din catalog ȘI aceeași unitate de măsură (cheia product_id|unit),
     * fără materiale generice („Diverse”, „Transport” …) și doar peste o valoare minimă.
     * Stocul din aplicație e calculat (recepționat − ieșiri), nu numărat: mesajul cere confirmarea de pe teren.
     */
    private function detectTransfers(): ?array
    {
        $sites = $this->activeSites();
        if ($sites->count() < 2) {
            return null;
        }

        $prices = $this->prices();
        $minValue = (float) $this->threshold('transfer_min_value', 300);
        $stocks = $sites->mapWithKeys(fn (Site $s) => [$s->id => app(StockService::class)->forSite($s)->filter(fn ($r) => $r['stock'] > 0.0005)]);
        $best = null;

        foreach ($sites as $needing) {
            foreach (app(SiteMaterialSummary::class)->forSite($needing) as $need) {
                if ($need['to_order'] <= 0.0005 || $this->isGeneric($need['name'])) {
                    continue;
                }
                foreach ($sites as $source) {
                    $have = $source->id === $needing->id ? null : $stocks[$source->id]->get($need['key']);
                    if (! $have) {
                        continue;
                    }
                    $movable = min($have['stock'], $need['to_order']);
                    $value = round($movable * ($prices[$need['key']] ?? 0), 2);
                    $due = $need['required_by']?->toDateString();
                    $candidate = ['value' => $value, 'due' => $due] + compact('source', 'needing', 'need', 'have', 'movable');
                    $known = isset($prices[$need['key']]);   // fără preț nu știm valoarea: o lăsăm, dar cu prioritate mică
                    if (($value >= $minValue || ! $known) && (! $best || self::rank(collect([$candidate, $best]))->first() === $candidate)) {
                        $best = $candidate;
                    }
                }
            }
        }

        if (! $best) {
            return null;
        }

        ['source' => $source, 'needing' => $needing, 'need' => $need, 'have' => $have] = $best;
        $unit = $need['unit']->value;

        return [
            'title' => 'Vrei să muți surplusul între șantiere, cu document?',
            'message' => "După aplicație, pe {$source->name} ar mai fi ".Format::qty($have['stock'])." {$unit} de {$need['name']}, "
                ."iar {$needing->name} mai are de comandat ".Format::qty($need['to_order'])." {$unit}"
                .($best['due'] ? ' până pe '.Carbon::parse($best['due'])->format('d.m') : '').'. '
                .'Confirmă întâi cu șantierul cât e de fapt pe teren; apoi mutarea scade de pe unul, adună pe celălalt și face documentul.',
            'cta' => 'Pornește mutările',
            'url' => route('sites.show', ['site' => $source->id, 'tab' => 'stoc']),
            'value' => $best['value'],
            'due' => $best['due'],
            'details' => ['de_la' => $source->name, 'la' => $needing->name, 'material' => $need['name'],
                'pe_stoc' => $have['stock'], 'de_comandat' => $need['to_order'], 'valoare' => $best['value']],
        ];
    }

    /** Retur și inventar: șantier finalizat cu marfă pe stoc; altfel, final de lună cu consum în ultimele 30 de zile. */
    private function detectReturns(): ?array
    {
        $prices = $this->prices();
        $finished = Site::query()->where('status', SiteStatus::Finished)->latest('updated_at')->limit(20)->get();
        foreach ($finished as $site) {
            $left = app(StockService::class)->forSite($site)->filter(fn ($r) => $r['stock'] > 0.0005);
            if ($left->isNotEmpty()) {
                $value = round($left->sum(fn ($r) => $r['stock'] * ($prices[$r['key']] ?? 0)), 2);

                return [
                    'title' => 'Vrei să faci inventar și retur la furnizor?',
                    'message' => "{$site->name} e finalizat, iar în aplicație apar încă pe stoc {$left->count()} ".($left->count() === 1 ? 'material' : 'materiale')
                        .($value > 0 ? ' (cam '.Format::money($value).')' : '').'. '
                        .'Cu inventarul numeri ce e de fapt pe teren și corectezi stocul; ce nu mai trebuie returnezi furnizorului.',
                    'cta' => 'Pornește retur și inventar',
                    'url' => route('sites.show', ['site' => $site->id, 'tab' => 'stoc']),
                    'value' => $value,
                    'details' => ['motiv' => 'santier_finalizat', 'santier' => $site->name, 'materiale' => $left->count(), 'valoare' => $value],
                ];
            }
        }

        $day = (int) today()->day;
        $monthEnd = $day >= 26 || $day <= 3;
        if ($monthEnd && StockMovement::query()->where('type', StockMovement::CONSUM)->where('moved_on', '>=', today()->subDays(30))->exists()) {
            return [
                'title' => 'Vrei inventar de final de lună și retur la furnizor?',
                'message' => 'Ați trecut consum pe șantiere luna aceasta. La final de lună poți număra ce e pe teren, '
                    .'corecta stocul din aplicație și returna furnizorului ce n-a mai fost nevoie.',
                'cta' => 'Pornește retur și inventar',
                'url' => route('stock.index'),
                'details' => ['motiv' => 'final_de_luna'],
            ];
        }

        return null;
    }

    /**
     * Prețul mediu plătit pe material și unitate (din comenzi), ca să compar sugestiile între ele în lei.
     *
     * @return array<string, float>
     */
    private function prices(): array
    {
        return DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->where('orders.tenant_id', app(CurrentTenant::class)->id())
            ->whereNull('orders.deleted_at')
            ->whereNotNull('order_lines.unit_price')
            ->groupBy('order_lines.product_id', 'order_lines.unit')
            ->selectRaw('order_lines.product_id, order_lines.unit, AVG(order_lines.unit_price) as price')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->product_id.'|'.$r->unit => (float) $r->price])
            ->all();
    }

    /** Denumiri generice, folosite pentru lucruri diferite: nu le potrivim între șantiere și nu le folosim în mesaje. */
    private function isGeneric(string $name): bool
    {
        return (bool) preg_match('/^\s*(diverse|divers|altele|alte materiale|materiale|transport|manopera|manoperă|servicii|consumabile)\b/iu', $name);
    }

    /** @return Collection<int, Site> */
    private function activeSites()
    {
        return Site::query()->active()->orderByDesc('updated_at')->limit((int) $this->threshold('max_sites', 30))->get();
    }

    // ───────────────────────── răspunsurile ─────────────────────────

    /** „Încearcă acum”: pornește modulul și întoarce adresa primului pas. */
    public function accept(Tenant $tenant, User $user, string $module): string
    {
        $suggestion = $this->detect($tenant);
        $this->guard($tenant, $module);

        $tenant->putSetting('modules.'.$module, true);
        $this->respond($tenant, $user, $module, ModuleSuggestionEvent::ACCEPTED, ['status' => 'pornit']);

        return ($suggestion['module'] ?? null) === $module ? $suggestion['url'] : route('company.settings');
    }

    public function later(Tenant $tenant, User $user, string $module): void
    {
        $this->guard($tenant, $module);
        $this->respond($tenant, $user, $module, ModuleSuggestionEvent::LATER,
            ['status' => 'mai_tarziu', 'until' => now()->addDays(self::LATER_DAYS)->toDateTimeString()]);
    }

    public function decline(Tenant $tenant, User $user, string $module): void
    {
        $this->guard($tenant, $module);
        $this->respond($tenant, $user, $module, ModuleSuggestionEvent::DECLINED, ['status' => 'refuzat']);
    }

    /** Aprovizionarea propune modulul: administratorii primesc la clopoțel, cu cifrele din sugestie. */
    public function propose(Tenant $tenant, User $user, string $module): void
    {
        $suggestion = $this->detect($tenant);
        $this->guard($tenant, $module);

        $tenant->putSetting('suggestions.modules.'.$module.'.proposed_at', now()->toDateTimeString());
        $tenant->putSetting('suggestions.modules.'.$module.'.proposed_by_name', $user->name);
        $this->log($tenant, $user, $module, ModuleSuggestionEvent::PROPOSED);

        $admins = User::query()->where('tenant_id', $tenant->id)->where('role', Role::Admin->value)->where('is_active', true)->get();
        foreach ($admins as $admin) {
            $admin->notify(new AccountActivity([
                'key' => 'modul-propus|'.$module.'|'.now()->timestamp,
                'type' => 'modul',
                'title' => $user->name.' propune: '.Features::MODULES[$module]['label'],
                'body' => ($suggestion['module'] ?? null) === $module ? $suggestion['message'] : 'Se pornește din Setări firmă → Module opționale.',
                'url' => route('dashboard'),
                'color' => 'blue',
            ]));
        }
    }

    public function proposedRecently(Tenant $tenant, string $module): bool
    {
        $at = $tenant->setting('suggestions.modules.'.$module.'.proposed_at');

        return $at && Carbon::parse($at)->gt(now()->subDays(self::LATER_DAYS));
    }

    /**
     * Folosirea reală după fiecare pornire din sugestie: s-a făcut documentul modulului în 14 zile?
     * Pentru fiecare pornire: 'folosit' (cu data primei folosiri), 'nefolosit' sau 'in_curs' (încă în fereastră).
     *
     * @return Collection<int, array{module: string, accepted_at: Carbon, status: string, used_at: ?Carbon}>
     */
    public function usage(): Collection
    {
        return ModuleSuggestionEvent::query()->where('event', ModuleSuggestionEvent::ACCEPTED)->orderBy('created_at')->get()
            ->map(function (ModuleSuggestionEvent $e) {
                $from = $e->created_at;
                $to = $from->copy()->addDays(self::USAGE_WINDOW_DAYS);
                $usedAt = $this->firstUse($e->module, $from, $to);

                return [
                    'module' => $e->module,
                    'accepted_at' => $from,
                    'status' => $usedAt ? 'folosit' : ($to->isFuture() ? 'in_curs' : 'nefolosit'),
                    'used_at' => $usedAt,
                ];
            });
    }

    private function firstUse(string $module, Carbon $from, Carbon $to): ?Carbon
    {
        $stock = fn (array $types) => StockMovement::query()->whereIn('type', $types)->whereBetween('created_at', [$from, $to])->min('created_at');

        $at = match ($module) {
            'stoc' => $stock([StockMovement::CONSUM, StockMovement::INVENTAR]),
            'transferuri' => $stock([StockMovement::TRANSFER_OUT]),
            'retur_inventar' => $stock([StockMovement::RETUR, StockMovement::INVENTAR]),
            'oferte' => QuoteRequest::query()->whereBetween('created_at', [$from, $to])->min('created_at'),
            default => null,
        };

        return $at ? Carbon::parse($at) : null;
    }

    public function forget(Tenant $tenant): void
    {
        Cache::forget($this->cacheKey($tenant));
    }

    /** @param  array<string, mixed>  $state */
    private function respond(Tenant $tenant, User $user, string $module, string $event, array $state): void
    {
        $quiet = $event === ModuleSuggestionEvent::ACCEPTED ? self::QUIET_AFTER_ACCEPT_DAYS : self::QUIET_DAYS;
        $tenant->putSetting('suggestions.modules.'.$module, $state + ['at' => now()->toDateTimeString(), 'by' => $user->id]);
        $tenant->putSetting('suggestions.quiet_until', now()->addDays($quiet)->toDateTimeString());
        $this->log($tenant, $user, $module, $event);
        $this->forget($tenant);
    }

    /** Prima afișare a sugestiei curente (o dată pe „rundă”, ca jurnalul să arate de câte ori a apărut). */
    private function markShown(Tenant $tenant, User $user, array $suggestion): void
    {
        $key = 'suggestions.modules.'.$suggestion['module'];
        $state = (array) $tenant->setting($key, []);
        $round = $state['at'] ?? 'prima';

        if (($state['shown_round'] ?? null) === $round) {
            return;
        }

        $tenant->putSetting($key.'.shown_round', $round);
        $tenant->putSetting($key.'.shown_at', now()->toDateTimeString());
        $this->log($tenant, $user, $suggestion['module'], ModuleSuggestionEvent::SHOWN, $suggestion['details']);
    }

    /** @param  array<string, mixed>|null  $details */
    private function log(Tenant $tenant, User $user, string $module, string $event, ?array $details = null): void
    {
        ModuleSuggestionEvent::create([
            'tenant_id' => $tenant->id,
            'module' => $module,
            'event' => $event,
            'user_id' => $user->id,
            'details' => $details,
        ]);
    }

    private function guard(Tenant $tenant, string $module): void
    {
        abort_unless(array_key_exists($module, Features::MODULES), 404);
        $requires = Features::MODULES[$module]['requires'] ?? null;
        abort_if($requires && ! $tenant->setting('modules.'.$requires, false), 422);
    }

    private function cacheKey(Tenant $tenant): string
    {
        return 'module-suggestion:'.$tenant->id;
    }
}
