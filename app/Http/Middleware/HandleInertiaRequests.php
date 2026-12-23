<?php

namespace App\Http\Middleware;

use App\Models\CompanyProfile;
use App\Models\FiscalYear;
use App\Services\Accounting\AccountingContext;
use App\Services\Accounting\AccountingOperationInput;
use App\Services\Notifications\NotificationText;
use App\Support\CompanyBrand;
use App\Support\WorkspaceNavigation;
use App\Support\WorkspaceShortcuts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $sharesWorkspace = $user !== null && ! $request->routeIs(
            'home',
            'public.*',
            'projects.*',
            'project-images.show',
            'services.show',
            'legal.*',
        );

        $company = null;
        $companyProfile = function () use (&$company): ?CompanyProfile {
            return ($company ??= [CompanyProfile::first()])[0];
        };

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'accountingInputOptions' => fn () => AccountingOperationInput::options($request),
            'accountingContext' => fn () => app(AccountingContext::class)->forRequest($request),
            'branding' => fn () => app(CompanyBrand::class)->for($user ? $companyProfile() : null),
            'localization' => [
                'current' => app()->getLocale(),
                'supported' => collect(config('localization.supported', []))->map(
                    fn (array $locale, string $code) => ['code' => $code, ...$locale],
                )->values(),
            ],
            'performance' => [
                'webVitalsSampleRate' => config('performance.web_vitals_sample_rate'),
            ],
            'auth' => [
                'user' => $user,
                'shortcuts' => fn () => $sharesWorkspace
                    ? app(WorkspaceShortcuts::class)->for($user)
                    : ['favorites' => [], 'recent' => []],
                'abilities' => fn () => $sharesWorkspace ? [
                    'manageAdmin' => Gate::allows('manage-admin'),
                    'manageAccess' => Gate::allows('manage-access'),
                    'exportAudit' => Gate::allows('export-audit'),
                    'viewSystemHealth' => Gate::allows('view-system-health'),
                    'viewAnalytics' => Gate::allows('view-analytics'),
                    'manageCustomers' => Gate::allows('manage-customers'),
                    'manageQuotes' => Gate::allows('manage-quotes'),
                    'approveQuotes' => Gate::allows('approve-quotes'),
                    'viewInstallations' => Gate::allows('view-installations'),
                    'manageInstallations' => Gate::allows('manage-installations'),
                    'useAi' => Gate::allows('use-ai'),
                    'manageOperations' => Gate::allows('manage-operations'),
                    'publishCustomerDocuments' => Gate::allows('publish-customer-documents'),
                    'manageCatalog' => Gate::allows('manage-catalog'),
                    'accessStorePanel' => Gate::allows('access-store-panel'),
                    'viewFinance' => Gate::allows('view-finance'),
                    'manageTreasury' => Gate::allows('manage-treasury'),
                    'manageAccounting' => Gate::allows('manage-accounting'),
                    'approvePayments' => Gate::allows('approve-payments'),
                    'manageTax' => Gate::allows('manage-tax'),
                    'managePurchases' => Gate::allows('manage-purchases'),
                    'viewPurchases' => Gate::allows('view-purchases'),
                    'manageStaff' => Gate::allows('manage-staff'),
                    'receivePurchases' => Gate::allows('receive-purchases'),
                    'approvePurchaseInvoices' => Gate::allows('approve-purchase-invoices'),
                    'approvePurchaseOrders' => Gate::allows('approve-purchase-orders'),
                    'managePurchasePayments' => Gate::allows('manage-purchase-payments'),
                    'managePurchaseSettings' => Gate::allows('manage-staff'),
                ] : [],
                'navigation' => fn () => $sharesWorkspace
                    ? app(WorkspaceNavigation::class)->for($user)
                    : [],
                'notifications' => fn () => $sharesWorkspace ? NotificationText::visible($user->unreadNotifications())->latest()->limit(5)->get()->map(fn ($notification) => [
                    'id' => $notification->id,
                    'message' => isset($notification->data['message']) ? NotificationText::localize((string) $notification->data['message']) : __('New notification'),
                    'url' => $notification->data['url'] ?? route('dashboard'),
                ]) : [],
            ],
            'workspaceContext' => function () use ($sharesWorkspace, $request, $companyProfile) {
                if (! $sharesWorkspace) {
                    return null;
                }
                $year = (int) $request->attributes->get('selected_fiscal_year', now()->year);
                $fiscal = FiscalYear::where('year', $year)->first(['starts_on', 'ends_on']);

                return ['companyName' => $companyProfile()?->legal_name ?: config('company.legal_name'), 'currentYear' => $year,
                    'fiscalStartsOn' => $fiscal?->starts_on?->toDateString() ?? sprintf('%04d-01-01', $year),
                    'fiscalEndsOn' => $fiscal?->ends_on?->toDateString() ?? sprintf('%04d-12-31', $year)];
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Expose notices sent with `->with('toast', [...])`, `->with('success', '...')`
     * or `->with('error', '...')` as Inertia flash data, the only channel the
     * interface listens to. Only notices flashed during this request are copied:
     * earlier ones were already copied on their own redirect, so chained
     * redirects keep the most recent one.
     */
    protected function reflash(Request $request): void
    {
        if ($toast = $this->newlyFlashedToast($request)) {
            Inertia::flash('toast', $toast);
        }

        parent::reflash($request);
    }

    /** @return array{type: string, message: string}|null */
    private function newlyFlashedToast(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }

        $session = $request->session();
        $flashed = $session->get('_flash.new', []);

        foreach (['toast', 'error', 'success'] as $key) {
            if (! in_array($key, $flashed, true) || ! $session->has($key)) {
                continue;
            }

            $value = $session->get($key);

            return $key === 'toast' ? $value : ['type' => $key, 'message' => (string) $value];
        }

        return null;
    }
}
