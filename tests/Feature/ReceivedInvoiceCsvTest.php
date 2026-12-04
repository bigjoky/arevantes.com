<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Permission;
use App\Models\Supplier;
use App\Models\User;
use App\Services\HistoricalInvoices\CsvReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

/** CSV v2 feeds the unified intake: same dates, identity and protections. Synthetic data only. */
class ReceivedInvoiceCsvTest extends TestCase
{
    use RefreshDatabase;

    private function actor(): User
    {
        config(['fiscal.historical_invoice_2026' => true]);
        $user = User::factory()->create(['role' => 'admin']);
        $user->permissionProfile->permissions()->syncWithoutDetaching([Permission::where('key', 'manage-historical-invoices-2026')->firstOrFail()->id]);
        EconomicFixture::supplier(['legal_name' => 'Proveedor CSV sintético', 'tax_id' => 'B11223344', 'country' => 'ES', 'is_active' => true]);

        return $user;
    }

    private function csv(array $lines): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('facturas.csv', implode(',', CsvReader::COLUMNS_V2)."\n".implode("\n", $lines)."\n");
    }

    public function test_valid_and_invalid_rows_are_staged_and_only_valid_rows_register(): void
    {
        $user = $this->actor();
        $category = ExpenseCategory::firstOrFail()->name;
        // supplier_tax_id,supplier_number,issue_date,operation_date,accounting_date,registered_on,due_date,document_reference,expense_category,
        // taxable_base,vat_rate,vat_amount,taxable_base_2,vat_rate_2,vat_amount_2,taxable_base_3,vat_rate_3,vat_amount_3,withholding_rate,withholding_amount,total
        $this->actingAs($user)->post('/billing/historical-invoices/import', ['csv' => $this->csv([
            "B11223344,CSV-OK,2026-09-10,2026-09-05,2026-10-03,,2026-10-30,ALB-9,\"$category\",100,21,21,50,10,5,,,,10,15,161",
            "B11223344,CSV-ARITH,2026-09-10,,2026-10-03,,,,\"$category\",100,21,20,,,,,,,0,0,120",
            "B11223344,CSV-DATE,2026-09-10,,2026-09-01,,,,\"$category\",100,21,21,,,,,,,0,0,121",
            'B11223344,CSV-CAT,2026-09-10,,2026-10-03,,,,Categoría inexistente,100,21,21,,,,,,,0,0,121',
            "B11223344,CSV-OK,2026-09-11,,2026-10-03,,,,\"$category\",100,21,21,,,,,,,0,0,121",
            "B11223344,=HYPERLINK(1),2026-09-10,,2026-10-03,,,,\"$category\",100,21,21,,,,,,,0,0,121",
        ])])->assertSessionHasNoErrors();
        $rows = DB::table('historical_invoice_rows')->orderBy('row_number')->get()->keyBy('row_number');
        $this->assertCount(6, $rows);
        $this->assertSame(2, (int) DB::table('historical_invoice_batches')->value('template_version'));
        $this->assertSame([], json_decode($rows[2]->errors, true));
        foreach ([3, 4, 5, 6, 7] as $invalid) {
            $this->assertNotEmpty(json_decode($rows[$invalid]->errors, true), "Row $invalid must carry errors");
        }
        $this->assertDatabaseCount('expenses', 0);

        $this->get('/billing/historical-invoices')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('billing/received-invoice')->where('tab', 'csv')->has('csv.rows', 6)->where('csv.rows.5.template_version', 2));
        $this->post('/billing/historical-invoices/'.$rows[3]->id.'/confirm', ['accounting_date' => '2026-10-03'])->assertSessionHasErrors('row');
        $supplier = Supplier::where('tax_id', 'B11223344')->firstOrFail();
        $this->post('/billing/historical-invoices/'.$rows[3]->id, ['supplier_id' => $supplier->id, 'supplier_tax_id' => 'B11223344', 'expense_category_id' => ExpenseCategory::firstOrFail()->id,
            'supplier_number' => 'CSV-ARITH', 'issue_date' => '2026-09-10', 'taxable_base' => '100', 'vat_rate' => '21', 'vat_amount' => '21',
            'withholding_rate' => '0', 'withholding_amount' => '0', 'total' => '121'])->assertSessionHasErrors('row');
        $this->post('/billing/historical-invoices/'.$rows[2]->id.'/confirm', ['accounting_date' => '2026-10-03'])->assertSessionHasNoErrors();

        $expense = Expense::with('taxLines')->sole();
        $this->assertSame('csv', $expense->intake_source);
        $this->assertSame('2026-09-10', $expense->expense_date->toDateString());
        $this->assertSame('2026-09-05', $expense->operation_date->toDateString());
        $this->assertSame('2026-10-03', $expense->accounting_date->toDateString());
        $this->assertSame('2026-10-03', $expense->registered_on->toDateString());
        $this->assertSame('ALB-9', $expense->document_reference);
        $this->assertSame('161.00', $expense->amount);
        $this->assertSame('15.00', $expense->withholding_amount);
        $this->assertCount(2, $expense->taxLines);
        $this->assertSame('2026-10-03', $expense->accountingEntry->entry_date->toDateString());
        // Retrying is idempotent and the in-batch duplicate stays blocked.
        $this->post('/billing/historical-invoices/'.$rows[2]->id.'/confirm', ['accounting_date' => '2026-10-03'])->assertSessionHasNoErrors();
        $this->post('/billing/historical-invoices/'.$rows[6]->id.'/confirm', ['accounting_date' => '2026-10-03'])->assertSessionHasErrors();
        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_template_defaults_to_v2_and_keeps_v1_available(): void
    {
        $user = $this->actor();
        $v2 = $this->actingAs($user)->get('/billing/historical-invoices/template')->assertOk()->streamedContent();
        $this->assertSame(implode(',', CsvReader::COLUMNS_V2), trim($v2));
        $v1 = $this->get('/billing/historical-invoices/template?version=1')->assertOk()->streamedContent();
        $this->assertSame(implode(',', CsvReader::COLUMNS), trim($v1));
    }

    public function test_unified_screen_permissions_are_not_wider_than_before(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/billing/supplier-invoices/new')->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/billing/supplier-invoices/new')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('billing/received-invoice')->where('canRegister', true)->where('csv', null));
        $this->get('/expenses?create=1')->assertRedirect(route('received-invoices.create'));
    }
}
