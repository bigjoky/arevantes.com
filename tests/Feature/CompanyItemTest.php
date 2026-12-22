<?php

namespace Tests\Feature;

use App\Models\CompanyItem;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanyItemTest extends TestCase
{
    use RefreshDatabase;

    private function expense(string $category = 'tools', float $subtotal = 300): Expense
    {
        return Expense::create([
            'expense_category_id' => ExpenseCategory::where('code', $category)->firstOrFail()->id, 'number' => 'GAS-'.uniqid(), 'type' => 'receipt',
            'merchant_name' => 'Ferretería', 'expense_date' => today()->subMonth()->toDateString(), 'subtotal' => $subtotal, 'tax_amount' => round($subtotal * 0.21, 2),
            'amount' => round($subtotal * 1.21, 2), 'status' => 'pending', 'currency_code' => 'EUR',
        ]);
    }

    private function purchase(array $lines, array $data = []): array
    {
        return ['purchased_on' => today()->subMonth()->toDateString(), 'vendor_name' => 'Ferretería', 'lines' => $lines, ...$data];
    }

    private function item(User $user, array $line = []): CompanyItem
    {
        $this->actingAs($user)->post('/company-items', $this->purchase([['kind' => 'tool', 'name' => 'Taladro', 'quantity' => 1, ...$line]]))->assertSessionHasNoErrors();

        return CompanyItem::latest('id')->firstOrFail();
    }

    public function test_a_purchase_creates_one_record_per_tool_and_one_per_material_without_touching_the_expense(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $expense = $this->expense();
        $before = $expense->fresh()->getAttributes();

        $this->actingAs($user)->post('/company-items', $this->purchase([
            ['kind' => 'tool', 'name' => 'Taladro', 'quantity' => 2, 'unit_cost' => 100],
            ['kind' => 'material', 'name' => 'Bridas', 'quantity' => 500, 'unit_cost' => 0.2],
        ], ['invoice' => 'expense:'.$expense->id]))->assertRedirect('/company-items')->assertSessionHasNoErrors();

        $this->assertSame(2, CompanyItem::where('kind', 'tool')->where('quantity', 1)->count());
        $this->assertEquals(500, CompanyItem::where('kind', 'material')->sole()->remaining_quantity);
        $this->assertSame(3, CompanyItem::where('expense_id', $expense->id)->distinct()->count('code'));
        $this->assertSame($before, $expense->fresh()->getAttributes());
        $this->assertDatabaseCount('journal_entries', 0);
        $this->get('/company-items')->assertInertia(fn (Assert $page) => $page->component('supply/company-items')
            ->has('items.data', 3)->where('summary.cost', 300)->where('summary.missing_invoice', 0));
        $this->get('/company-items/'.CompanyItem::firstOrFail()->id)->assertInertia(fn (Assert $page) => $page->component('supply/company-item')->has('events', 1)->where('deletable', true));
    }

    public function test_items_cannot_exceed_the_linked_invoice_on_creation_or_edition(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $expense = $this->expense();
        $line = ['kind' => 'tool', 'name' => 'Taladro', 'quantity' => 1, 'unit_cost' => 200];
        $data = $this->purchase([$line], ['invoice' => 'expense:'.$expense->id]);
        $this->actingAs($user)->post('/company-items', $data)->assertSessionHasNoErrors();
        $this->post('/company-items', $data)->assertSessionHasErrors('lines');
        $this->assertDatabaseCount('company_items', 1);

        $item = CompanyItem::sole();
        $edit = ['name' => 'Taladro', 'purchased_on' => $item->purchased_on->toDateString(), 'invoice' => 'expense:'.$expense->id];
        $this->put('/company-items/'.$item->id, [...$edit, 'unit_cost' => 400])->assertSessionHasErrors('unit_cost');
        $this->put('/company-items/'.$item->id, [...$edit, 'unit_cost' => 290])->assertSessionHasNoErrors();
        $this->assertEquals(290, $item->fresh()->unit_cost);
    }

    public function test_invalid_lines_and_invoices_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post('/company-items', $this->purchase([['kind' => 'tool', 'name' => 'A', 'quantity' => 1.5]]))->assertSessionHasErrors('lines.0.quantity');
        $this->post('/company-items', $this->purchase([['kind' => 'tool', 'name' => 'A', 'quantity' => 2, 'serial_number' => 'S1']]))->assertSessionHasErrors('lines.0.serial_number');
        foreach (['expense:abc', 'expense:999', 'purchase:999', 'expense'] as $invoice) {
            $this->post('/company-items', $this->purchase([['kind' => 'tool', 'name' => 'A', 'quantity' => 1]], ['invoice' => $invoice]))->assertSessionHasErrors('invoice');
        }
        $this->assertDatabaseCount('company_items', 0);
    }

    public function test_a_tool_is_handed_over_returned_repaired_and_retired_with_history(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $technician = User::factory()->create(['role' => 'technician']);
        $item = $this->item($user);
        $url = "/company-items/{$item->id}/events";
        $today = today()->toDateString();

        $this->post($url, ['type' => 'returned', 'occurred_on' => $today])->assertSessionHasErrors('type');
        $this->post($url, ['type' => 'assigned', 'occurred_on' => $today])->assertSessionHasErrors('holder_id');
        $this->post($url, ['type' => 'assigned', 'occurred_on' => today()->subYear()->toDateString(), 'holder_id' => $technician->id])->assertSessionHasErrors('occurred_on');
        $this->post($url, ['type' => 'assigned', 'occurred_on' => $today, 'holder_id' => $technician->id])->assertSessionHasNoErrors();
        $this->assertSame([$technician->id, 'assigned'], [$item->fresh()->holder_id, $item->fresh()->status]);

        $this->post($url, ['type' => 'returned', 'occurred_on' => $today])->assertSessionHasNoErrors();
        $this->assertNull($item->fresh()->holder_id);
        $this->assertSame($technician->id, $item->events()->where('type', 'returned')->sole()->holder_id);

        $this->post($url, ['type' => 'repair', 'occurred_on' => $today])->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'repaired', 'occurred_on' => $today])->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'retired', 'occurred_on' => $today])->assertSessionHasErrors('notes');
        $this->post($url, ['type' => 'retired', 'occurred_on' => $today, 'notes' => 'Roto'])->assertSessionHasNoErrors();
        $this->assertSame('retired', $item->fresh()->status);
        $this->post($url, ['type' => 'assigned', 'occurred_on' => $today, 'holder_id' => $technician->id])->assertSessionHasErrors('type');
        $this->delete('/company-items/'.$item->id)->assertSessionHasErrors('item');
        $this->assertSame(6, $item->events()->count());
    }

    public function test_material_is_used_up_by_quantity(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $item = $this->item($user, ['kind' => 'material', 'name' => 'Cable', 'quantity' => 0.3]);
        $url = "/company-items/{$item->id}/events";
        $use = fn ($quantity) => ['type' => 'consumed', 'occurred_on' => today()->toDateString(), 'quantity' => $quantity];

        $this->post($url, $use(0.4))->assertSessionHasErrors('quantity');
        $this->post($url, $use(0.1))->assertSessionHasNoErrors();
        $this->assertSame('available', $item->fresh()->status);
        $this->post($url, $use(0.2))->assertSessionHasNoErrors();
        $this->assertSame(['consumed', '0.000'], [$item->fresh()->status, $item->fresh()->remaining_quantity]);
        $this->post($url, ['type' => 'assigned', 'occurred_on' => today()->toDateString(), 'holder_id' => $user->id])->assertSessionHasErrors('type');
    }

    public function test_pending_expenses_disappear_when_registered_or_dismissed(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        ExpenseCategory::create(['code' => 'asset_217', 'name' => 'Equipos informáticos', 'expense_account_code' => '21700000', 'is_active' => true]);
        $tool = $this->expense();
        $material = $this->expense('materials');
        $asset = $this->expense('asset_217');
        $this->expense('fuel');

        $this->actingAs($user)->get('/company-items?view=pending')->assertInertia(fn (Assert $page) => $page->has('pending.data', 3)->where('summary.pending_expenses', 3));
        $this->post('/company-items', $this->purchase([['kind' => 'tool', 'name' => 'Taladro', 'quantity' => 1]], ['invoice' => 'expense:'.$tool->id]))->assertSessionHasNoErrors();
        $this->post("/company-items/expenses/{$material->id}/dismiss")->assertSessionHasNoErrors();
        $this->post("/company-items/expenses/{$material->id}/dismiss")->assertSessionHasNoErrors();
        $this->get('/company-items?view=pending')->assertInertia(fn (Assert $page) => $page->has('pending.data', 1)->where('pending.data.0.id', $asset->id));
    }

    public function test_costs_and_invoices_require_finance_access_and_survive_an_edition_without_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $expense = $this->expense();
        $this->actingAs($admin)->post('/company-items', $this->purchase([['kind' => 'tool', 'name' => 'Taladro', 'quantity' => 1, 'unit_cost' => 90]], ['invoice' => 'expense:'.$expense->id]));
        $item = CompanyItem::sole();

        $warehouse = User::factory()->create(['role' => 'commercial']);
        $warehouse->permissionOverrides()->attach(Permission::where('key', 'view-finance')->firstOrFail()->id, ['allowed' => false]);
        $this->actingAs($warehouse->fresh())->get('/company-items?view=pending')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('view', 'items')->where('pending', null)->where('summary.cost', null)->where('items.data.0.unit_cost', null)->where('items.data.0.invoice', null)->where('invoices', []));
        $edit = ['name' => 'Taladro percutor', 'purchased_on' => $item->purchased_on->toDateString()];
        $this->put('/company-items/'.$item->id, [...$edit, 'unit_cost' => 1])->assertSessionHasErrors('unit_cost');
        $this->put('/company-items/'.$item->id, $edit)->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame(['Taladro percutor', '90.00', $expense->id], [$item->name, $item->unit_cost, $item->expense_id]);
        $this->post("/company-items/expenses/{$expense->id}/dismiss")->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/company-items')->assertForbidden();
        $this->post('/company-items', [])->assertForbidden();
    }

    public function test_a_mistaken_record_can_be_deleted_and_the_expense_stays(): void
    {
        $item = $this->item(User::factory()->create(['role' => 'admin']));
        $this->delete('/company-items/'.$item->id)->assertRedirect('/company-items');
        $this->assertDatabaseCount('company_items', 0);
        $this->assertDatabaseCount('company_item_events', 0);
    }
}
