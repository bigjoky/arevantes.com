<?php

namespace Tests\Feature\Store;

use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Store\StoreBuyer;
use App\Models\Store\StoreWithdrawal;
use App\Models\User;
use App\Notifications\Store\StoreWithdrawalReceived;
use App\Notifications\StoreOrderNotification;
use App\Services\Store\StoreSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Lunar\Base\ValueObjects\Cart\TaxBreakdown;
use Lunar\Models\Channel;
use Lunar\Models\Currency;
use Lunar\Models\Customer;
use Lunar\Models\Order;
use Tests\TestCase;

class StoreWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['store.enabled' => true]);
        app(StoreSetup::class)->ensure();
        Notification::fake();
    }

    private function order(string $reference = '2026-00000001', array $meta = [], ?int $customerId = null): Order
    {
        return Order::create([
            'channel_id' => Channel::getDefault()->id, 'customer_id' => $customerId, 'status' => 'payment-received', 'reference' => $reference,
            'sub_total' => 1000, 'discount_total' => 0, 'shipping_total' => 0, 'tax_total' => 210, 'total' => 1210,
            'tax_breakdown' => new TaxBreakdown, 'currency_code' => Currency::getDefault()->code, 'exchange_rate' => 1, 'placed_at' => now(),
            'meta' => ['checkout' => ['customer_type' => 'retail', 'name' => 'Ana Ruiz', 'email' => 'Ana@Example.test'], ...$meta],
        ]);
    }

    private function declaration(array $data = []): array
    {
        return ['reference' => '2026-00000001', 'name' => 'Ana Ruiz', 'email' => 'ana@example.test', 'scope' => 'full', 'items' => '', ...$data];
    }

    private function buyer(): StoreBuyer
    {
        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => '']);
        $buyer = StoreBuyer::create(['customer_type' => 'retail', 'name' => 'Ana Ruiz', 'email' => 'cuenta@example.test', 'password' => 'secret-Pass-1']);
        $buyer->forceFill(['lunar_customer_id' => $customer->id])->save();

        return $buyer;
    }

    private function manager(): User
    {
        $profile = PermissionProfile::create(['name' => 'Pedidos web', 'slug' => 'pedidos-web']);
        $profile->permissions()->attach(Permission::where('key', 'manage-store-orders')->pluck('id'));

        return User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
    }

    public function test_a_guest_withdraws_and_gets_an_acknowledgement_with_content_date_and_time(): void
    {
        config(['automation.approved.store_customer_mail' => true]);
        $manager = $this->manager();
        $order = $this->order();
        $this->travelTo(now()->setTime(18, 5, 9));

        $this->get('/tienda/desistir?pedido=2026-00000001')->assertOk()->assertInertia(fn (Assert $page) => $page->component('store/withdrawal')->where('initial.reference', '2026-00000001'));
        $this->post('/tienda/desistir', $this->declaration())->assertRedirect('/tienda/desistir/recibido');

        $withdrawal = StoreWithdrawal::sole();
        $this->assertSame($order->id, $withdrawal->lunar_order_id);
        $this->assertNotNull($withdrawal->acknowledged_at);
        $this->get('/tienda/desistir/recibido')->assertInertia(fn (Assert $page) => $page->component('store/withdrawal-received')->where('mailedTo', 'ana@example.test'));
        $receipt = $this->get('/tienda/desistir/justificante')->assertOk()->assertDownload('desistimiento-'.$withdrawal->id.'.txt')->getContent();
        $this->assertStringContainsString('2026-00000001', $receipt);
        $this->assertStringContainsString(now()->format('d/m/Y').' 18:05:09', $receipt);

        Notification::assertSentOnDemand(StoreWithdrawalReceived::class, function (StoreWithdrawalReceived $notification, array $channels, object $notifiable) {
            $mail = implode("\n", $notification->toMail($notifiable)->introLines);
            $this->assertStringContainsString('Desisto del contrato de compra de todo el pedido.', $mail);
            $this->assertStringContainsString('18:05:09', $mail);

            return $notifiable->routes['mail'] === 'ana@example.test';
        });
        Notification::assertSentTo($manager, StoreOrderNotification::class);
    }

    public function test_without_customer_mail_the_receipt_is_offered_and_staff_see_it_was_not_sent(): void
    {
        $order = $this->order();
        $this->post('/tienda/desistir', $this->declaration())->assertRedirect();

        Notification::assertSentOnDemandTimes(StoreWithdrawalReceived::class, 0);
        $this->get('/tienda/desistir/recibido')->assertInertia(fn (Assert $page) => $page->where('mailedTo', null));
        $this->actingAs($this->manager())->get('/store/web-orders/'.$order->id)->assertInertia(fn (Assert $page) => $page->where('order.withdrawals.0.acknowledged', false));
    }

    public function test_an_unrecognised_order_is_kept_for_staff_without_telling_the_visitor(): void
    {
        $order = $this->order();
        $this->post('/tienda/desistir', $this->declaration(['email' => 'otra@example.test']))->assertRedirect('/tienda/desistir/recibido')->assertSessionHasNoErrors();
        $this->post('/tienda/desistir', $this->declaration(['reference' => 'NO-EXISTE']))->assertRedirect('/tienda/desistir/recibido')->assertSessionHasNoErrors();

        $this->assertSame(2, StoreWithdrawal::whereNull('lunar_order_id')->count());
        $this->actingAs($this->manager())->get('/store/web-orders')->assertInertia(fn (Assert $page) => $page
            ->has('withdrawals', 2)->where('withdrawals.0.order_id', null)->where('withdrawals.1.order_id', $order->id));
    }

    public function test_repeating_the_same_declaration_registers_it_once(): void
    {
        $this->order();
        $this->post('/tienda/desistir', $this->declaration());
        $this->post('/tienda/desistir', $this->declaration());
        $this->assertSame(1, StoreWithdrawal::count());

        $this->post('/tienda/desistir', $this->declaration(['scope' => 'partial', 'items' => '1 × Magnetotérmico']));
        $this->assertSame(2, StoreWithdrawal::count());
    }

    public function test_the_declaration_needs_its_data_and_rejects_links_and_markup(): void
    {
        $this->post('/tienda/desistir', [])->assertSessionHasErrors(['reference', 'name', 'email', 'scope']);
        $this->post('/tienda/desistir', $this->declaration(['scope' => 'partial']))->assertSessionHasErrors('items');
        $this->post('/tienda/desistir', $this->declaration(['name' => 'https://malo.test']))->assertSessionHasErrors('name');
        $this->assertSame(0, StoreWithdrawal::count());

        $this->post('/tienda/desistir', $this->declaration(['name' => '[Premio](malo.test)']))->assertSessionHasNoErrors();
        $html = (string) (new StoreWithdrawalReceived(StoreWithdrawal::sole()->id))->toMail(new \stdClass)->render();
        $this->assertStringNotContainsString('href="malo.test"', $html);
        $this->assertStringContainsString('[Premio](malo.test)', $html);
    }

    public function test_browsing_the_store_does_not_use_up_the_limit_of_the_form(): void
    {
        $this->order();
        for ($i = 0; $i < 25; $i++) {
            $this->post('/tienda/carrito/lineas', ['variant_id' => 0, 'quantity' => 1]);
        }
        $this->post('/tienda/desistir', $this->declaration())->assertRedirect('/tienda/desistir/recibido');
    }

    public function test_another_browser_cannot_read_the_receipt(): void
    {
        $this->order();
        $this->post('/tienda/desistir', $this->declaration());
        $this->flushSession();
        $this->get('/tienda/desistir/recibido')->assertRedirect('/tienda/desistir');
        $this->get('/tienda/desistir/justificante')->assertNotFound();
    }

    public function test_my_account_offers_it_during_the_period_and_only_to_consumers(): void
    {
        $buyer = $this->buyer();
        $order = $this->order(customerId: $buyer->lunar_customer_id);
        // Sin actingAs: cambiaría el guard por defecto, que en la tienda sigue siendo el de Arevantes.
        Auth::guard('store')->setUser($buyer);
        $available = fn (bool $expected) => $this->get('/tienda/cuenta/pedidos/2026-00000001')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('order.withdrawal.available', $expected));

        $available(true);
        $order->update(['meta' => [...(array) $order->meta, 'dispatched_at' => now()->subDays(40)->toIso8601String()]]);
        $available(true);
        $order->update(['meta' => [...(array) $order->meta, 'dispatched_at' => now()->subDays(46)->toIso8601String()]]);
        $available(false);
        $this->order('2026-00000002', ['checkout' => ['customer_type' => 'business', 'email' => 'ana@example.test']], $buyer->lunar_customer_id);
        $this->get('/tienda/cuenta/pedidos/2026-00000002')->assertInertia(fn (Assert $page) => $page->where('order.withdrawal.available', false));

        // Pasado ese margen el formulario sigue abierto, y reconoce el pedido por la cuenta.
        $this->post('/tienda/desistir', $this->declaration(['email' => 'cuenta@example.test']))->assertSessionHasNoErrors();
        $this->assertSame($order->id, StoreWithdrawal::sole()->lunar_order_id);
        $this->get('/tienda/cuenta/pedidos/2026-00000001')->assertInertia(fn (Assert $page) => $page->has('order.withdrawal.submitted', 1)->where('order.withdrawal.submitted.0.full', true));
    }

    public function test_an_open_withdrawal_needs_attention_until_staff_resolve_it(): void
    {
        $order = $this->order();
        $this->post('/tienda/desistir', $this->declaration());
        $withdrawal = StoreWithdrawal::sole();

        $this->actingAs(User::factory()->create(['role' => 'commercial']))->post('/store/withdrawals/'.$withdrawal->id.'/resolve', ['resolution' => 'x'])->assertForbidden();
        $manager = $this->manager();
        $this->actingAs($manager);
        $issues = function () use ($order): array {
            $found = [];
            $this->get('/store/web-orders?tab=all')->assertInertia(function (Assert $page) use (&$found, $order) {
                $found = collect($page->toArray()['props']['orders'])->firstWhere('id', $order->id)['issues'];
            });

            return preg_grep('/^Desistimiento presentado/', $found);
        };
        $this->assertCount(1, $issues());

        $this->post('/store/withdrawals/'.$withdrawal->id.'/resolve', ['resolution' => ''])->assertSessionHasErrors('resolution');
        $this->post('/store/withdrawals/'.$withdrawal->id.'/resolve', ['resolution' => 'Reembolsado'])->assertSessionHasNoErrors();
        $this->assertSame($manager->id, $withdrawal->fresh()->resolved_by);
        $this->assertCount(0, $issues());
    }
}
