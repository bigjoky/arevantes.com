<?php

namespace App\Http\Controllers;

use App\Models\CompanyProfile;
use App\Models\FiscalCalendarDeadline;
use App\Models\FiscalYear;
use App\Models\TaxRate;
use App\Services\Tax\Calendar\FiscalCalendarLoader;
use App\Services\Tax\Calendar\FiscalObligationSync;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\FiscalOverview;
use App\Services\Tax\FiscalWorkspace;
use App\Services\Tax\Model347Obligation;
use App\Services\Tax\Model347Reconciliation;
use App\Services\Tax\Model390Obligation;
use App\Services\Tax\Model390Reconciliation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FiscalWorkspaceController extends Controller
{
    /** Resumen: result, deadline and pending work of a quarter. */
    public function index(Request $request, FiscalWorkspace $workspace, FiscalOverview $overview): Response
    {
        [$company, $year, $census] = $this->context($request);
        $quarter = $request->integer('quarter') ?: FiscalOverview::defaultQuarter($year);
        $declarations = $this->declarations($workspace, $year);
        $january = today()->month === 1 && $year === today()->year && ! $request->filled('quarter')
            && ! $overview->filing($company, $year - 1, 4)['settlement'];

        return Inertia::render('fiscal/summary', [...$this->shared($company, $year), 'quarter' => $quarter,
            'quarters' => $overview->quarters($year, $declarations),
            'pending' => $overview->pending($company, $census, $year, $quarter),
            'filing' => $overview->filing($company, $year, $quarter),
            'deadline' => $overview->deadline($census, $year, $quarter),
            'warnings' => $overview->warnings($year, $quarter),
            'previousYearDue' => $january ? $year - 1 : null,
            'declarations' => $declarations,
            'capabilities' => ['manageTax' => Gate::allows('manage-tax'), 'file' => $this->canFile($request)]]);
    }

    /** Otros modelos: 390, 347 and 200. The 303 lives in IVA. */
    public function models(Request $request, FiscalWorkspace $workspace): Response
    {
        [$company, $year] = $this->context($request);
        $file = fn (string $model) => $this->canFile($request) ? '/tax/declarations?'.http_build_query(['model' => $model, 'year' => $year, 'period' => '0A']) : null;
        $annual = function (string $model, string $name, array $obligation) use ($company, $year, $file) {
            $filed = $company ? FiledDeclarationRegistry::current($company->id, $year, '0A', $model) : null;

            return ['code' => $model, 'name' => $name, 'obligation' => $obligation['status'], 'reason' => $obligation['reason'], ...$this->annualDeadline($model, $year),
                'check' => $filed ? $this->annualCheck($model, $company, $year) : null,
                'status' => $filed ? 'filed' : 'not_started', 'filedOn' => $filed?->filed_on?->toDateString(), 'amount' => null, 'href' => $file($model)];
        };
        $corporate = collect($this->declarations($workspace, $year))->firstWhere('model', '200');

        return Inertia::render('fiscal/models', [...$this->shared($company, $year), 'models' => [
            $annual('390', 'Resumen anual de IVA', app(Model390Obligation::class)->check($company, $year)),
            $annual('347', 'Operaciones con terceros', app(Model347Obligation::class)->check($company, $year)),
            ['code' => '200', 'name' => 'Impuesto sobre Sociedades', 'obligation' => null, 'reason' => null, ...$this->annualDeadline('200', $year), 'check' => null, 'status' => $corporate['status'] ?? 'not_started',
                'filedOn' => $corporate['filedOn'] ?? null, 'amount' => $corporate['amount'] ?? null, 'href' => '/corporate-tax?year='.$year],
        ], 'withholding' => $workspace->withholding($year)]);
    }

    /** Ajustes: census data, VAT rates, fiscal years and official calendar. */
    public function settings(Request $request): Response
    {
        [$company, $year, $census] = $this->context($request);

        return Inertia::render('fiscal/settings', [...$this->shared($company, $year), 'census' => $census,
            'rates' => TaxRate::query()->orderByDesc('is_active')->orderBy('kind')->orderByDesc('rate')->get(['id', 'name', 'rate', 'kind', 'is_active', 'is_default']),
            'fiscalYears' => FiscalYear::orderByDesc('year')->get(['id', 'year', 'starts_on', 'ends_on', 'status'])
                ->map(fn ($y) => ['id' => $y->id, 'year' => $y->year, 'starts_on' => $y->starts_on->toDateString(), 'ends_on' => $y->ends_on->toDateString(), 'status' => $y->status]),
            'calendar' => ['loaded' => FiscalCalendarDeadline::where(['calendar_year' => $year, 'status' => 'published'])->exists(),
                'available' => app(FiscalCalendarLoader::class)->isPublished($year), 'official' => $this->officialCalendar($year)],
            'capabilities' => ['manageTax' => Gate::allows('manage-tax'), 'manageCensus' => $this->canFile($request), 'manageYears' => Gate::allows('manage-admin')]]);
    }

    /** Loads the reviewed official calendar and joins the quarters already filed to their deadline. */
    public function loadCalendar(Request $request, FiscalCalendarLoader $loader, FiscalObligationSync $obligations): RedirectResponse
    {
        abort_unless($this->canFile($request), 403);
        $year = (int) $request->validate(['year' => 'required|integer|between:2020,2100'])['year'];
        if (! $loader->isPublished($year)) {
            throw ValidationException::withMessages(['year' => __('The official calendar of this year is not available in the application yet.')]);
        }
        DB::transaction(function () use ($loader, $obligations, $year, $request) {
            $loader->load($year);
            $obligations->linkFiled($request->user());
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Official calendar loaded.')]);
    }

    /** Null date: not in the loaded official calendars, never "no deadline". */
    private function annualDeadline(string $model, int $year): array
    {
        $deadline = FiscalCalendarDeadline::where(['status' => 'published', 'model' => $model, 'fiscal_year' => $year, 'period' => '0A', 'deadline_kind' => 'filing'])->first();

        return ['deadline' => $deadline?->ends_on->toDateString(), 'deadlineCondition' => $deadline?->condition];
    }

    /** What the filed annual model says against the application: differences found and checks that could not be made. */
    private function annualCheck(string $model, CompanyProfile $company, int $year): array
    {
        $report = $model === '390' ? app(Model390Reconciliation::class)->forYear($company->id, $year) : app(Model347Reconciliation::class)->forYear($company->id, $year);
        $statuses = collect($model === '390' ? [...$report['boxes'], ...$report['periodic_checks'], ...$report['internal_checks']]
            : [...$report['records'], ...$report['summary_checks']])->pluck('status');
        $differences = $statuses->filter(fn ($status) => in_array($status, ['differs', 'missing_in_filing', 'missing_in_erp'], true))->count();

        return ['differences' => $differences, 'unchecked' => $statuses->reject(fn ($status) => $status === 'matches')->count() - $differences];
    }

    public function formerTaxes(Request $request): RedirectResponse
    {
        return redirect()->route('fiscal.settings', $request->only('year'));
    }

    public function formerPeriods(Request $request): RedirectResponse
    {
        return redirect()->route(in_array($request->query('tab'), ['years', 'closing'], true) ? 'fiscal.settings' : 'fiscal.index', $request->only(['year', 'quarter']));
    }

    /** Append a catalog entry. Never rewrite percentages on historical rates. */
    public function storeRate(Request $request): RedirectResponse
    {
        abort_if(CompanyProfile::count() > 1, 409, __('Fiscal company separation is not configured.'));
        $data = $request->validate(['name' => 'required|string|max:100', 'rate' => 'required|numeric|between:0,100|decimal:0,2', 'kind' => 'required|in:vat']);
        DB::transaction(fn () => TaxRate::create([...$data, 'rate' => FiscalWorkspace::decimal($data['rate']), 'is_active' => true, 'is_default' => false]));

        return back()->with('toast', ['type' => 'success', 'message' => __('Tax rate created.')]);
    }

    /** @return array{0: ?CompanyProfile, 1: int, 2: array} */
    private function context(Request $request): array
    {
        abort_if(CompanyProfile::count() > 1, 409, __('Fiscal company separation is not configured.'));
        $request->validate(['year' => 'nullable|integer|between:2020,2100', 'quarter' => 'nullable|integer|between:1,4']);
        $year = $request->integer('year', today()->year);
        $company = CompanyProfile::first();

        return [$company, $year, $company ? app(CompanyCensus::class)->check($company, $year)
            : ['current' => false, 'supported' => false, 'settings' => null, 'version_id' => null, 'status' => null, 'author' => null, 'source_reference' => null]];
    }

    private function shared(?CompanyProfile $company, int $year): array
    {
        return ['year' => $year, 'company' => $company?->only(['legal_name', 'tax_id']), 'officialCalendar' => $this->officialCalendar($year),
            'years' => FiscalYear::pluck('year')->push($year)->unique()->sortDesc()->values()];
    }

    private function declarations(FiscalWorkspace $workspace, int $year): array
    {
        return $workspace->declarationRows($workspace->declarations($year)->orderByDesc('period_to')->orderByDesc('id')->get());
    }

    /** Same access rule as the AEAT filing files screen. */
    private function canFile(Request $request): bool
    {
        return $request->user()->hasRole('admin') && Gate::allows('manage-tax');
    }

    private function officialCalendar(int $year): string
    {
        return 'https://sede.agenciatributaria.gob.es/Sede/ayuda/calendario-contribuyente/calendario-contribuyente-'.$year.'.html';
    }
}
