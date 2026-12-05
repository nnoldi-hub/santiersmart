<?php

namespace App\Modules\Deliveries\Http;

use App\Models\User;
use App\Modules\Deliveries\Jobs\ProcessDeliveryDraft;
use App\Modules\Deliveries\Models\DeliveryDraft;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Sites\Enums\SiteStatus;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Ocr\DocumentExtractor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recepție din poză: ecranul de fotografiere și încărcarea avizului.
 * Încărcarea e un endpoint simplu (nu Livewire), ca să poată fi apelat și de coada offline din telefon.
 */
class DeliveryDraftController
{
    public function create(Request $request, DocumentExtractor $extractor): View
    {
        /** @var User $user */
        $user = Auth::user();

        $sites = Site::query()->visibleTo($user)->where('status', SiteStatus::Active)->orderBy('name')->get(['id', 'name']);

        $suppliers = Supplier::query()
            ->whereHas('orders', fn ($q) => $q->whereIn('site_id', $sites->pluck('id'))->whereIn('status', OrderStatus::open()))
            ->orderBy('name')
            ->get(['id', 'name']);

        $drafts = DeliveryDraft::query()->visibleTo($user)->open()
            ->with('site:id,name')
            ->latest('id')->limit(10)->get();

        return view('deliveries::capture', [
            'sites' => $sites,
            'suppliers' => $suppliers,
            'drafts' => $drafts,
            'selectedSite' => (string) $request->query('site', $sites->count() === 1 ? (string) $sites->first()->id : ''),
            'ocrName' => $extractor->name(),
            'ocrEnabled' => $extractor->isEnabled(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $data = $request->validate([
            'site_id' => ['required', Rule::in(Site::query()->visibleTo($user)->pluck('id')->all())],
            'supplier_id' => ['nullable', Rule::in(Supplier::query()->pluck('id')->all())],
            'photo' => ['required', 'file', 'max:15360', 'mimes:jpg,jpeg,png,webp,heic,heif,pdf'],
        ], [
            'photo.required' => 'Fotografiază avizul sau alege un fișier.',
            'photo.mimes' => 'Fișierul trebuie să fie o poză (JPG, PNG, HEIC) sau un PDF.',
        ], ['site_id' => 'șantier']);

        $file = $request->file('photo');
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');

        $path = $file->storeAs(
            'deliveries/'.$user->tenant_id.'/'.now()->format('Y/m'),
            'aviz-'.Str::uuid().'.'.$extension,
            'local'
        );

        $draft = DeliveryDraft::create([
            'site_id' => (int) $data['site_id'],
            'supplier_id' => ! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null,
            'user_id' => $user->id,
            'status' => DeliveryDraft::QUEUED,
            'file_path' => $path,
            'file_name' => $file->getClientOriginalName(),
        ]);

        // local (QUEUE_CONNECTION=sync) se procesează imediat; în producție, în coadă
        ProcessDeliveryDraft::dispatch($draft->id);

        $url = route('deliveries.drafts.show', $draft->id);

        if ($request->expectsJson()) {
            return response()->json(['id' => $draft->id, 'url' => $url], 201);
        }

        return redirect($url);
    }

    /** Poza / PDF-ul ciornei, doar pentru cine are acces la șantier. */
    public function file(int $draft): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $model = DeliveryDraft::query()->visibleTo($user)->findOrFail($draft);

        abort_unless(Storage::disk('local')->exists($model->file_path), 404);

        return Storage::disk('local')->response($model->file_path, $model->file_name);
    }
}
