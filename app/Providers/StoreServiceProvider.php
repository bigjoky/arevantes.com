<?php

namespace App\Providers;

use App\Http\Controllers\Storefront\PaymentController;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureStorefrontEnabled;
use App\Http\Middleware\EnsureStorePanelAccess;
use App\Jobs\Store\SyncStoreStock;
use App\Models\Product;
use App\Models\SalesDocument;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\Store\StoreProductLink;
use App\Services\Store\Redsys\RedsysPayment;
use App\Services\Store\StoreCatalogPublisher;
use App\Services\Store\StoreCheckoutPayment;
use App\Services\Store\StoreFulfillmentSync;
use App\Services\Store\StoreShipping;
use App\Services\Store\StoreVariantGuard;
use App\Services\Store\Stripe\StripePayment;
use App\Support\CompanyBrand;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\FontProviders\LocalFontProvider;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Lunar\Admin\LunarPanelProvider;
use Lunar\Admin\Models\Staff;
use Lunar\Admin\Support\Facades\LunarPanel;
use Lunar\Base\ShippingModifiers;
use Lunar\Facades\Payments;
use Lunar\Facades\Telemetry;
use Lunar\Models\ProductVariant;
use ReflectionFunction;

/**
 * Tienda «Suministros Arevantes» sobre Lunar (docs/ecommerce-lunar-plan.md).
 *
 * Lunar convive con Arevantes sin cambiar su comportamiento:
 * - sus migraciones se versionan en database/migrations/lunar;
 * - no envía telemetría;
 * - no se apropia de los parámetros de ruta de Arevantes ({product}, {taxRate}…);
 * - su panel solo se abre desde una sesión de Arevantes con permisos de tienda.
 */
class StoreServiceProvider extends ServiceProvider
{
    /**
     * Grises del panel de la tienda con el tono verde (165) de la escala de
     * Arevantes: 950 = lienzo oscuro, 900 = superficie, 800 = superficie elevada.
     */
    /** Clave de Filament («Crear :label»), traducida en su propio paquete. */
    private const FILAMENT_CREATE_LABEL = 'filament-actions::create.single.label';

    private const AREVANTES_GRAY = [
        50 => 'oklch(0.985 0.003 165)', 100 => 'oklch(0.967 0.004 165)', 200 => 'oklch(0.92 0.006 165)',
        300 => 'oklch(0.87 0.008 165)', 400 => 'oklch(0.77 0.016 165)', 500 => 'oklch(0.58 0.014 165)',
        600 => 'oklch(0.42 0.014 165)', 700 => 'oklch(0.35 0.012 165)', 800 => 'oklch(0.26 0.014 165)',
        900 => 'oklch(0.22 0.014 165)', 950 => 'oklch(0.18 0.012 165)',
    ];

    public function register(): void
    {
        if (! config('store.panel.enabled')) {
            return;
        }

        LunarPanel::panel(fn (Panel $panel): Panel => $panel
            ->path(config('store.panel.path'))
            ->brandName(config('store.name'))
            // Arevantes autentica (con su doble factor) y decide quién entra.
            ->middleware([EnsureStorePanelAccess::class], isPersistent: true)
            // Mismas cabeceras de seguridad que Arevantes: solo Arevantes puede enmarcar el panel.
            ->middleware([AddSecurityHeaders::class])
            // Misma apariencia que Arevantes: no debe parecer otra aplicación.
            ->colors(['primary' => Color::hex('#00865a'), 'gray' => self::AREVANTES_GRAY])
            ->font('Instrument Sans', provider: LocalFontProvider::class)
            ->brandLogo(asset(ltrim(CompanyBrand::LOGO, '/')))
            ->darkModeBrandLogo(asset(ltrim(CompanyBrand::DARK_LOGO, '/')))
            ->brandLogoHeight('1.75rem')
            ->favicon(asset('favicon.svg'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('store.panel-theme')->render())
            ->navigationItems([
                NavigationItem::make('Volver a Arevantes')->url('/dashboard')->icon('heroicon-o-arrow-uturn-left')->sort(-100),
            ])
            ->userMenuItems([
                Action::make('arevantes')->label('Volver a Arevantes')->url('/dashboard')->icon('heroicon-o-arrow-uturn-left'),
            ]))
            ->disableTwoFactorAuth()
            ->register();
    }

    public function boot(): void
    {
        Telemetry::optOut();

        // Rótulos en castellano normal («Grupos de clientes»): Filament pone por defecto
        // mayúscula a cada palabra del nombre de los recursos. Solo el panel de la tienda usa Filament.
        (fn () => static::$hasTitleCaseModelLabel = false)->bindTo(null, Resource::class)();
        // «Crear cliente», no «Crear Cliente»: en los botones el nombre va en minúscula, como en Arevantes.
        CreateAction::configureUsing(fn (CreateAction $action) => $action->label(fn (): string => __(self::FILAMENT_CREATE_LABEL, ['label' => mb_strtolower($action->getModelLabel())])));

        // Estados de pedido en castellano, como el resto de Arevantes.
        // Colores con el mismo significado que en facturación: pendiente ámbar, en curso azul, hecho verde.
        foreach (['awaiting-payment' => ['Pendiente de pago', '#e58600'], 'payment-offline' => ['Pago fuera de línea', '#1682c4'], 'payment-received' => ['Pagado', '#008354'], 'ready-for-pickup' => ['Listo para recoger', '#1682c4'], 'dispatched' => ['Enviado', '#008354'], 'refunded' => ['Devuelto', '#b42318']] as $status => [$label, $color]) {
            config()->set("lunar.orders.statuses.{$status}.label", $label);
            config()->set("lunar.orders.statuses.{$status}.color", $color);
        }

        $this->loadMigrationsFrom(database_path('migrations/lunar'));

        $this->forgetLunarRouteBindings();
        $this->scopeLunarGateToStaff();

        ProductVariant::observe(StoreVariantGuard::class);
        SalesDocument::updated(fn (SalesDocument $document) => $this->app->make(StoreFulfillmentSync::class)->salesDocumentUpdated($document));
        $this->followArevantesCatalog();

        $this->app->make(ShippingModifiers::class)->add(StoreShipping::class);
        Payments::extend(StoreCheckoutPayment::DRIVER, fn ($app) => $app->make(RedsysPayment::class));
        Payments::extend(StoreCheckoutPayment::STRIPE, fn ($app) => $app->make(StripePayment::class));
        $this->registerStorefront();
    }

    /** Escaparate público: en su dominio o, sin él, bajo `store.path` (404 mientras la tienda esté apagada). */
    private function registerStorefront(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }
        $routes = Route::middleware(['web', EnsureStorefrontEnabled::class])->name('storefront.');
        $domain = config('store.domain');
        ($domain ? $routes->domain($domain) : $routes->prefix(trim((string) config('store.path'), '/')))
            ->group(base_path('routes/store.php'));

        // Notificaciones de Redsys y de Stripe: servidor a servidor, sin sesión ni CSRF;
        // las valida su firma.
        $notify = Route::middleware([EnsureStorefrontEnabled::class, 'throttle:120,1'])->name('storefront.');
        ($domain ? $notify->domain($domain) : $notify->prefix(trim((string) config('store.path'), '/')))
            ->group(function () {
                Route::post('redsys/notificacion', [PaymentController::class, 'notify'])->name('payment.notify');
                Route::post('stripe/webhook', [PaymentController::class, 'stripeWebhook'])->name('payment.stripe-webhook');
            });
    }

    /** El stock, la referencia y el IVA de lo publicado siguen a Arevantes. */
    private function followArevantesCatalog(): void
    {
        $syncStock = static function (StockMovementLine|StockReservation $model): void {
            if (self::linksReady() && StoreProductLink::where('product_id', $model->product_id)->exists()) {
                SyncStoreStock::dispatch((int) $model->product_id);
            }
        };
        foreach ([StockMovementLine::class, StockReservation::class] as $model) {
            $model::saved($syncStock);
            $model::deleted($syncStock);
        }

        Product::saved(static function (Product $product): void {
            if ($product->wasChanged(['sku', 'tax_rate_id', 'is_active', 'business_lines', 'type', 'track_stock', 'cost_price'])
                && self::linksReady() && StoreProductLink::where('product_id', $product->id)->exists()) {
                app(StoreCatalogPublisher::class)->followArevantes($product->fresh('taxRate'));
            }
        });
    }

    /**
     * El panel de Lunar añade un Gate::after global que consulta sus permisos en
     * cada comprobación de Arevantes (una consulta más por petición) y que fallaría
     * con un App\Models\User. Se sustituye por uno que solo actúa con cuentas Staff.
     */
    private function scopeLunarGateToStaff(): void
    {
        $gate = $this->app->make(GateContract::class);

        (function (): void {
            $this->afterCallbacks = array_values(array_filter(
                $this->afterCallbacks,
                fn ($callback): bool => ! ($callback instanceof Closure && (new ReflectionFunction($callback))->getClosureScopeClass()?->getName() === LunarPanelProvider::class),
            ));
        })->call($gate);

        $gate->after(function ($user, string $ability) {
            if (! $user instanceof Staff) {
                return null;
            }
            $permission = $this->app->get('lunar-access-control')->getPermissions()->first(fn ($permission) => $permission->handle === $ability);

            return $permission ? ($user->admin || $user->hasPermissionTo($ability)) : null;
        });
    }

    /** Durante migraciones antiguas la tabla puente aún no existe. */
    private static function linksReady(): bool
    {
        static $ready = false;

        return $ready = $ready || Schema::hasTable('store_product_links');
    }

    /**
     * Lunar registra Route::model() explícito para cada modelo suyo (product,
     * taxRate, transaction, asset, tag…). Un binder explícito gana al implícito,
     * así que {product} de Arevantes resolvería un Lunar\Models\Product. Ni el
     * panel (usa {record}) ni la tienda dependen de esos binders: se retiran.
     */
    private function forgetLunarRouteBindings(): void
    {
        $router = $this->app->make(Router::class);

        (function (): void {
            foreach ($this->binders as $key => $binder) {
                $class = (new ReflectionFunction($binder))->getStaticVariables()['class'] ?? null;

                if (is_string($class) && str_starts_with($class, 'Lunar\\')) {
                    unset($this->binders[$key]);
                }
            }
        })->call($router);
    }
}
