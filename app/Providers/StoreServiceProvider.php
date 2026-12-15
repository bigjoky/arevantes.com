<?php

namespace App\Providers;

use App\Http\Controllers\Storefront\PaymentController;
use App\Http\Middleware\EnsureStorefrontEnabled;
use App\Http\Middleware\EnsureStorePanelAccess;
use App\Jobs\Store\SyncStoreStock;
use App\Models\Product;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\Store\StoreProductLink;
use App\Services\Store\Redsys\RedsysPayment;
use App\Services\Store\StoreCatalogPublisher;
use App\Services\Store\StoreCheckoutPayment;
use App\Services\Store\StoreShipping;
use App\Services\Store\StoreVariantGuard;
use Closure;
use App\Support\CompanyBrand;
use Filament\Actions\Action;
use Filament\FontProviders\LocalFontProvider;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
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
            // Misma apariencia que Arevantes: no debe parecer otra aplicación.
            ->colors(['primary' => Color::hex('#007e59'), 'gray' => Color::Neutral])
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

        $this->loadMigrationsFrom(database_path('migrations/lunar'));

        $this->forgetLunarRouteBindings();
        $this->scopeLunarGateToStaff();

        ProductVariant::observe(StoreVariantGuard::class);
        $this->followArevantesCatalog();

        $this->app->make(ShippingModifiers::class)->add(StoreShipping::class);
        Payments::extend(StoreCheckoutPayment::DRIVER, fn ($app) => $app->make(RedsysPayment::class));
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

        // Notificación de Redsys: servidor a servidor, sin sesión ni CSRF; la valida su firma.
        $notify = Route::middleware([EnsureStorefrontEnabled::class, 'throttle:120,1'])->name('storefront.');
        ($domain ? $notify->domain($domain) : $notify->prefix(trim((string) config('store.path'), '/')))
            ->post('redsys/notificacion', [PaymentController::class, 'notify'])->name('payment.notify');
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
            if ($product->wasChanged(['sku', 'tax_rate_id', 'is_active', 'business_lines', 'type', 'track_stock'])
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
