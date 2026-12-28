<?php

namespace Tests\Feature;

use App\Models\DocumentSeries;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

/** Items of a received invoice registered without a purchase order. Synthetic data only. */
class ExpenseLinesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin']);
        $year = FiscalYear::firstOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        foreach (['expense' => 'EXP', 'journal_entry' => 'AST', 'supplier_invoice' => 'FR'] as $type => $prefix) {
            DocumentSeries::firstOrCreate(['document_type' => $type, 'fiscal_year_id' => $year->id], ['name' => $type, 'prefix' => $prefix, 'next_number' => 1, 'fiscal_year' => 2026, 'is_active' => true]);
        }
    }

    private function line(array $overrides = []): array
    {
        return ['reference' => 'REF-1', 'description' => 'Módulo sintético', 'quantity' => '2', 'unit_price' => '50', 'discount_percent' => '', 'tax_rate' => '21', ...$overrides];
    }

    private function store(array $overrides = [])
    {
        return $this->actingAs($this->user)->post(route('expenses.store'), [
            'intake' => 'unified', 'type' => 'invoice', 'expense_category_id' => ExpenseCategory::firstOrFail()->id,
            'supplier_id' => EconomicFixture::supplier(['legal_name' => 'Proveedor sintético', 'tax_id' => 'B87654321', 'country' => 'ES', 'is_active' => true])->id,
            'document_number' => 'SINT-1', 'expense_date' => '2026-10-05', 'accounting_date' => '2026-10-05',
            'tax_lines' => [['kind' => 'vat', 'taxable_base' => 100, 'tax_rate' => 21, 'tax_amount' => 21, 'deductible_percent' => 100]],
            'withholding_rate' => 0, 'withholding_amount' => 0, ...$overrides,
        ]);
    }

    public function test_an_invoice_without_order_keeps_its_items_and_the_same_amounts(): void
    {
        $this->store(['lines' => [
            $this->line(['quantity' => '3', 'unit_price' => '40', 'discount_percent' => '10']),
            $this->line(['reference' => '', 'description' => 'Abono de envase', 'quantity' => '1', 'unit_price' => '-8']),
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $expense = Expense::firstOrFail();
        $this->assertSame(['108.00', '-8.00'], $expense->lines->pluck('subtotal')->all());
        $this->assertNull($expense->lines[1]->reference);
        $this->assertEquals([100, 21, 121], [(float) $expense->subtotal, (float) $expense->tax_amount, (float) $expense->amount]);
        $this->assertDatabaseCount('stock_movements', 0);

        $this->get("/billing/suppliers/expense/{$expense->id}")->assertInertia(fn (Assert $page) => $page
            ->has('detail.lines', 2)->has('detail.tax_lines', 1)->where('capabilities.editLines', true));
        $this->get("/expenses/{$expense->id}?view=manage")->assertInertia(fn (Assert $page) => $page
            ->has('expense.lines', 2)->where('canEditLines', true));
    }

    public function test_items_remain_optional_and_must_add_up_to_the_base_of_each_rate(): void
    {
        $this->store(['lines' => [$this->line(['unit_price' => '49'])]])->assertSessionHasErrors('lines');
        $this->store(['lines' => [$this->line(['tax_rate' => '10'])]])->assertSessionHasErrors('lines');
        $this->store(['lines' => [$this->line(['description' => ''])]])->assertSessionHasErrors('lines.0.description');
        $this->assertDatabaseCount('expenses', 0);

        $this->store()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('expense_lines', 0);
    }

    public function test_items_of_a_registered_invoice_change_without_touching_accounting(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $expense = Expense::firstOrFail();
        $expense->update(['status' => 'paid', 'paid_amount' => 121]);
        $before = [$expense->fresh()->only(['subtotal', 'tax_amount', 'amount', 'accounting_entry_id', 'status']), $expense->taxLines()->get()->toArray()];

        $this->put("/expenses/{$expense->id}/lines", ['lines' => [$this->line(), $this->line()]])->assertSessionHasErrors('lines');
        $this->put("/expenses/{$expense->id}/lines", ['lines' => [$this->line()]])->assertSessionHasNoErrors();
        $this->put("/expenses/{$expense->id}/lines", ['lines' => [$this->line(['description' => 'Otra', 'quantity' => '1', 'unit_price' => '100'])]])->assertSessionHasNoErrors();

        $this->assertSame(['Otra'], $expense->lines()->pluck('description')->all());
        $this->assertEquals($before, [$expense->fresh()->only(['subtotal', 'tax_amount', 'amount', 'accounting_entry_id', 'status']), $expense->taxLines()->get()->toArray()]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'expense_lines_updated']);

        $this->put("/expenses/{$expense->id}/lines", ['lines' => []])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('expense_lines', 0);
    }

    public function test_only_who_manages_the_catalog_changes_items(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $expense = Expense::firstOrFail();
        $technician = User::factory()->create(['role' => 'technician']);

        $this->actingAs($technician)->put("/expenses/{$expense->id}/lines", ['lines' => [$this->line()]])->assertForbidden();
        $this->assertDatabaseCount('expense_lines', 0);
    }

    public function test_items_in_another_currency_are_kept_in_euros_and_still_add_up(): void
    {
        $this->store(['currency_code' => 'USD', 'exchange_rate' => '1.1', 'lines' => [
            $this->line(['quantity' => '1', 'unit_price' => '33.33']), $this->line(['quantity' => '1', 'unit_price' => '33.33']), $this->line(['quantity' => '1', 'unit_price' => '33.34']),
        ]])->assertSessionHasNoErrors();

        $expense = Expense::firstOrFail();
        $this->assertEqualsWithDelta((float) $expense->subtotal, (float) $expense->lines->sum('subtotal'), 0.001);
        $this->assertEqualsWithDelta(90.91, (float) $expense->subtotal, 0.001);
    }
}
