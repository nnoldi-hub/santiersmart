<?php

use App\Models\User;
use App\Modules\Reporting\Actions\ReportBuilder;
use App\Modules\Reporting\Actions\ReportExporter;
use App\Modules\Reporting\Livewire\Dashboard;
use App\Modules\Reporting\Livewire\Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');
    Route::get('/rapoarte', Reports::class)->name('reports.index');

    Route::get('/rapoarte/export', function (Request $request, ReportBuilder $builder, ReportExporter $exporter) {
        abort_unless(Auth::user()?->can('view-reports'), 403);
        /** @var User $user */
        $user = Auth::user();
        $report = array_key_exists((string) $request->query('raport'), ReportBuilder::REPORTS) ? (string) $request->query('raport') : 'achizitii';
        $doc = $builder->build($report, $request->only(['from', 'to', 'site', 'phase', 'supplier']), $user);

        return $request->query('format') === 'pdf'
            ? $exporter->pdf([$doc])->stream(Str::slug($doc['title']).'.pdf')
            : $exporter->excel($doc);
    })->name('reports.export');
});
