<?php

namespace App\Providers;

use App\Contracts\PurchaseMailboxClient;
use App\Models\AccountingPeriod;
use App\Models\AccountingRecurringRun;
use App\Models\AccountingTemplate;
use App\Models\AssetEvent;
use App\Models\BankAccount;
use App\Models\BankCardImport;
use App\Models\BankCardMovement;
use App\Models\BankFinancialProduct;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationRule;
use App\Models\BankReconciliationRuleVersion;
use App\Models\BankReconciliationRun;
use App\Models\BankReconciliationRunItem;
use App\Models\BankTransaction;
use App\Models\BankTransactionPosting;
use App\Models\BankTransfer;
use App\Models\CollectionAction;
use App\Models\CollectionActionEvent;
use App\Models\CommercialFieldSession;
use App\Models\CommercialRoutePlan;
use App\Models\CommercialRouteStop;
use App\Models\CommercialVisit;
use App\Models\CompanyItem;
use App\Models\CompanyProfile;
use App\Models\CorporateTaxReturn;
use App\Models\CrmActivity;
use App\Models\DocumentSeries;
use App\Models\ExpenseClaim;
use App\Models\FieldServiceProfile;
use App\Models\FinancialAlertAction;
use App\Models\FinancialBudget;
use App\Models\FinancialBudgetPeriod;
use App\Models\FinancialForecastItem;
use App\Models\FiscalYear;
use App\Models\HrCalendarHoliday;
use App\Models\HrContractChange;
use App\Models\HrDepartment;
use App\Models\HrEmergencyContact;
use App\Models\HrEmployeeTask;
use App\Models\HrEmploymentDocument;
use App\Models\HrEmploymentProfile;
use App\Models\HrLeaveAttachment;
use App\Models\HrLeaveBalance;
use App\Models\HrLeavePolicy;
use App\Models\HrLeaveRequest;
use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\InstallationMaterialRequirement;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\MaintenancePlan;
use App\Models\OperationalVehicle;
use App\Models\OperationalVehicleBlock;
use App\Models\Opportunity;
use App\Models\PaymentBatch;
use App\Models\PaymentBatchItem;
use App\Models\Person;
use App\Models\Product;
use App\Models\PurchaseDocument;
use App\Models\PurchaseDocumentLine;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\ServiceCorrectiveAction;
use App\Models\ServiceCorrectivePlan;
use App\Models\ServiceCorrectiveProposal;
use App\Models\ServiceCorrectiveProposalApplication;
use App\Models\ServiceCycleDeviation;
use App\Models\ServiceTicket;
use App\Models\StockLoss;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplyPoint;
use App\Models\SupplyPointConsumption;
use App\Models\SupplyPointDocument;
use App\Models\TaxRate;
use App\Models\TaxReturn;
use App\Models\TaxReturnPayment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Models\WorkOrderTemplate;
use App\Observers\AcceptancePaymentObserver;
use App\Observers\AuditableObserver;
use App\Observers\BankReconciliationFinancialObserver;
use App\Observers\CollectionActionHistoryObserver;
use App\Observers\OpportunityActivityObserver;
use App\Observers\OpportunityHistoryObserver;
use App\Observers\PartyLedgerObserver;
use App\Observers\SalesDocumentFinancialObserver;
use App\Observers\SupplierPriceObserver;
use App\Observers\WorkOrderObserver;
use App\Policies\CrmActivityPolicy;
use App\Services\Ai\CustomerPrivacyShield;
use App\Services\Finance\ReceivedInvoiceIdentity;
use App\Services\Mailbox\NativeImapPurchaseMailboxClient;
use App\Services\Security\PermissionResolver;
use App\Services\Security\SecurityEventRecorder;
use App\Services\Store\StorePanelAccess;
use App\Services\Store\StoreProductImage;
use App\Support\SearchText;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PurchaseMailboxClient::class, NativeImapPurchaseMailboxClient::class);
        $this->app->singleton(PermissionResolver::class);
        // Con estado: el contexto y el trabajo que llama a la IA deben compartir instancia.
        $this->app->scoped(CustomerPrivacyShield::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        SearchText::registerMacros();
        $registerIdentityContext = function ($connection): void {
            if ($connection->getDriverName() !== 'sqlite') {
                return;
            }
            $register = function (\PDO $pdo): \PDO {
                $pdo->sqliteCreateFunction(SearchText::SQLITE_FUNCTION, SearchText::fold(...), 1);
                $pdo->sqliteCreateFunction('received_identity_correction_allowed', fn ($id) => ReceivedInvoiceIdentity::correctionAllowed((int) $id) ? 1 : 0, 1);

                return $pdo;
            };
            $pdo = $connection->getRawPdo();
            if ($pdo instanceof \Closure) {
                $connection->setPdo(fn () => $register($pdo()));
            } elseif ($pdo instanceof \PDO) {
                $register($pdo);
            }
        };
        Event::listen(ConnectionEstablished::class, fn ($event) => $registerIdentityContext($event->connection));
        foreach (DB::getConnections() as $connection) {
            $registerIdentityContext($connection);
        }

        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureAreviaRateLimits();
        Person::observe(AuditableObserver::class);
        Person::observe(PartyLedgerObserver::class);
        SupplyPoint::observe(AuditableObserver::class);
        SupplyPointConsumption::observe(AuditableObserver::class);
        SupplyPointDocument::observe(AuditableObserver::class);
        CommercialVisit::observe(AuditableObserver::class);
        CommercialFieldSession::observe(AuditableObserver::class);
        CommercialRoutePlan::observe(AuditableObserver::class);
        CommercialRouteStop::observe(AuditableObserver::class);
        OperationalVehicle::observe(AuditableObserver::class);
        OperationalVehicleBlock::observe(AuditableObserver::class);
        HrCalendarHoliday::observe(AuditableObserver::class);
        HrContractChange::observe(AuditableObserver::class);
        HrDepartment::observe(AuditableObserver::class);
        HrEmergencyContact::observe(AuditableObserver::class);
        HrEmployeeTask::observe(AuditableObserver::class);
        HrEmploymentDocument::observe(AuditableObserver::class);
        HrEmploymentProfile::observe(AuditableObserver::class);
        HrLeaveAttachment::observe(AuditableObserver::class);
        HrLeaveBalance::observe(AuditableObserver::class);
        HrLeavePolicy::observe(AuditableObserver::class);
        HrLeaveRequest::observe(AuditableObserver::class);
        CompanyItem::observe(AuditableObserver::class);
        ExpenseClaim::observe(AuditableObserver::class);
        Supplier::observe(AuditableObserver::class);
        Product::observe(AuditableObserver::class);
        StockReservation::observe(AuditableObserver::class);
        StockLoss::observe(AuditableObserver::class);
        StockMovement::observe(AuditableObserver::class);
        InstallationMaterialRequirement::observe(AuditableObserver::class);
        Supplier::observe(PartyLedgerObserver::class);
        Installation::observe(AuditableObserver::class);
        InstallationAsset::observe(AuditableObserver::class);
        AssetEvent::observe(AuditableObserver::class);
        FieldServiceProfile::observe(AuditableObserver::class);
        MaintenancePlan::observe(AuditableObserver::class);
        ServiceTicket::observe(AuditableObserver::class);
        ServiceCycleDeviation::observe(AuditableObserver::class);
        ServiceCorrectivePlan::observe(AuditableObserver::class);
        ServiceCorrectiveAction::observe(AuditableObserver::class);
        ServiceCorrectiveProposal::observe(AuditableObserver::class);
        ServiceCorrectiveProposalApplication::observe(AuditableObserver::class);
        WorkOrderTemplate::observe(AuditableObserver::class);
        WorkOrder::observe(AuditableObserver::class);
        WorkOrderAttachment::observe(AuditableObserver::class);
        WorkOrder::observe(WorkOrderObserver::class);
        Opportunity::observe(AuditableObserver::class);
        Opportunity::observe(OpportunityHistoryObserver::class);
        CrmActivity::observe(OpportunityActivityObserver::class);
        Quote::observe(AuditableObserver::class);
        CompanyProfile::observe(AuditableObserver::class);
        FiscalYear::observe(AuditableObserver::class);
        DocumentSeries::observe(AuditableObserver::class);
        BankAccount::observe(AuditableObserver::class);
        BankCardImport::observe(AuditableObserver::class);
        BankCardMovement::observe(AuditableObserver::class);
        BankFinancialProduct::observe(AuditableObserver::class);
        BankTransaction::observe(AuditableObserver::class);
        BankReconciliation::observe(AuditableObserver::class);
        BankReconciliationRule::observe(AuditableObserver::class);
        BankReconciliationRuleVersion::observe(AuditableObserver::class);
        BankReconciliationRun::observe(AuditableObserver::class);
        BankReconciliationRunItem::observe(AuditableObserver::class);
        BankReconciliation::observe(BankReconciliationFinancialObserver::class);
        BankTransactionPosting::observe(AuditableObserver::class);
        BankTransfer::observe(AuditableObserver::class);
        AccountingPeriod::observe(AuditableObserver::class);
        AccountingTemplate::observe(AuditableObserver::class);
        AccountingRecurringRun::observe(AuditableObserver::class);
        SalesDocumentPayment::observe(AuditableObserver::class);
        SalesDocumentPayment::observe(AcceptancePaymentObserver::class);
        SalesDocument::observe(SalesDocumentFinancialObserver::class);
        SupplierPayment::observe(AuditableObserver::class);
        JournalEntry::observe(AuditableObserver::class);
        JournalLine::observe(AuditableObserver::class);
        LedgerAccount::observe(AuditableObserver::class);
        FinancialForecastItem::observe(AuditableObserver::class);
        FinancialBudget::observe(AuditableObserver::class);
        FinancialBudgetPeriod::observe(AuditableObserver::class);
        FinancialAlertAction::observe(AuditableObserver::class);
        CollectionAction::observe(AuditableObserver::class);
        CollectionAction::observe(CollectionActionHistoryObserver::class);
        CollectionActionEvent::observe(AuditableObserver::class);
        PaymentBatch::observe(AuditableObserver::class);
        PaymentBatchItem::observe(AuditableObserver::class);
        TaxRate::observe(AuditableObserver::class);
        TaxReturn::observe(AuditableObserver::class);
        TaxReturnPayment::observe(AuditableObserver::class);
        CorporateTaxReturn::observe(AuditableObserver::class);
        PurchaseDocument::observe(AuditableObserver::class);
        PurchaseDocumentLine::observe(SupplierPriceObserver::class);
        User::observe(AuditableObserver::class);
        Event::listen(MediaHasBeenAddedEvent::class, fn (MediaHasBeenAddedEvent $event) => app(StoreProductImage::class)->prepareAdded($event->media));
        Event::listen(Login::class, function (Login $event): void {
            // Solo cuentas de Arevantes: la sesión del panel de Lunar (guard «staff») deriva de una ya registrada.
            if ($event->user !== null && ! $event->user instanceof User) {
                return;
            }
            if (Schema::hasTable('security_events')) {
                app(SecurityEventRecorder::class)->record('login_succeeded', $event->user, [
                    'user_agent' => request()->userAgent(),
                ]);
            }
        });
        Event::listen(Failed::class, function (Failed $event): void {
            // Solo cuentas de Arevantes: la sesión del panel de Lunar (guard «staff») deriva de una ya registrada.
            if ($event->user !== null && ! $event->user instanceof User) {
                return;
            }
            if (Schema::hasTable('security_events')) {
                app(SecurityEventRecorder::class)->record('login_failed', $event->user, [], 'warning');
            }
        });
        Event::listen(Lockout::class, function (): void {
            if (Schema::hasTable('security_events')) {
                app(SecurityEventRecorder::class)->record('login_locked_out', null, [], 'critical', true);
            }
        });
        Event::listen(Logout::class, function (Logout $event): void {
            // Solo cuentas de Arevantes: la sesión del panel de Lunar (guard «staff») deriva de una ya registrada.
            if ($event->user !== null && ! $event->user instanceof User) {
                return;
            }
            if (Schema::hasTable('security_events')) {
                app(SecurityEventRecorder::class)->record('logout', $event->user);
            }
        });
        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            if (Schema::hasTable('security_events')) {
                app(SecurityEventRecorder::class)->record('password_reset', $event->user, [], 'warning', true);
            }
        });
    }

    private function configureAuthorization(): void
    {
        Gate::define('access-commercial-field', fn (User $user) => Gate::forUser($user)->any(['record-commercial-field', 'supervise-commercial-field']));
        Gate::policy(CrmActivity::class, CrmActivityPolicy::class);
        $permissions = [
            'view-commercial-people', 'manage-commercial-people', 'view-own-commercial-agreements', 'view-other-commercial-agreements', 'edit-commercial-agreements', 'approve-commercial-agreements', 'manage-commercial-assignments', 'simulate-commercial-commissions', 'view-commercial-sensitive-amounts',
            'manage-admin', 'manage-access', 'export-audit', 'view-system-health',
            'record-commercial-field', 'supervise-commercial-field', 'manage-customers', 'manage-quotes', 'approve-quotes', 'view-installations', 'manage-installations', 'manage-installation-assets', 'sync-installations', 'publish-customer-documents',
            'use-ai', 'manage-operations', 'manage-catalog', 'view-finance', 'manage-treasury',
            'manage-accounting', 'approve-payments', 'approve-budgets', 'manage-tax', 'issue-invoices', 'prepare-credit-notes',
            'view-purchases', 'manage-purchases', 'receive-purchases', 'approve-purchase-invoices',
            'approve-purchase-orders', 'approve-stock-write-offs', 'manage-purchase-payments', 'manage-staff', 'view-sensitive-hr', 'manage-sensitive-hr',
            'view-analytics', 'view-analytics-executive', 'view-analytics-sales',
            'view-analytics-operations', 'view-analytics-supply', 'view-analytics-finance',
            'manage-store-catalog', 'manage-store-orders', 'manage-store-settings',
        ];
        Gate::define('access-store-panel', fn (User $user) => Gate::forUser($user)->allows(StorePanelAccess::ADMIN_PERMISSION));
        Gate::define('review-material-requests', fn (User $user) => Gate::forUser($user)->any(['manage-purchases', 'manage-catalog']));
        Gate::define('manage-ledger-accounts', fn (User $user) => $user->can('manage-accounting') && $user->can('view-finance'));
        Gate::define('assign-accounting-accounts', fn (User $user) => $user->can('manage-accounting') && $user->can('view-finance'));
        Gate::define('configure-accounting', fn (User $user) => $user->hasRole('admin') && $user->can('manage-accounting') && $user->can('view-finance'));
        Gate::define('correct-journal-entries', fn (User $user) => $user->hasRole('admin') && $user->can('manage-accounting') && $user->can('view-finance'));
        Gate::define('correct-bank-reconciliations', fn (User $user) => $user->hasRole('admin') && $user->can('manage-treasury') && $user->can('manage-accounting') && $user->can('view-finance'));
        foreach ($permissions as $permission) {
            Gate::define($permission, fn (User $user) => app(PermissionResolver::class)->allows($user, $permission));
        }
        // Con la IA del servidor apagada nadie usa IA, ni siquiera un admin.
        Gate::define('use-ai', fn (User $user) => config('ai.enabled') && app(PermissionResolver::class)->allows($user, 'use-ai'));
    }

    private function configureAreviaRateLimits(): void
    {
        $key = fn (Request $request) => (string) ($request->user()?->id ?? $request->ip());

        RateLimiter::for('arevia-messages', fn (Request $request) => Limit::perMinute(config('arevia.rate_limits.messages_per_minute', 8))->by($key($request)));
        RateLimiter::for('arevia-briefings', fn (Request $request) => Limit::perMinute(config('arevia.rate_limits.briefings_per_minute', 4))->by($key($request)));
        RateLimiter::for('arevia-actions', fn (Request $request) => Limit::perMinute(config('arevia.rate_limits.actions_per_minute', 12))->by($key($request)));
        RateLimiter::for('mobile-monitoring-refresh', fn (Request $request) => Limit::perMinute(6)->by($key($request)));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
