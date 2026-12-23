<?php

namespace Tests\Feature\Api;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Models\Installation;
use App\Models\Person;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\ExpenseClaimNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileExpenseClaimsTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.private'));
        $this->technician = User::factory()->create(['role' => 'technician']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function asMobile(?User $user = null): void
    {
        Sanctum::actingAs($user ?? $this->technician, ['mobile']);
    }

    private function payload(array $overrides = []): array
    {
        return ['receipt' => UploadedFile::fake()->image('ticket.jpg', random_int(50, 900), random_int(50, 900)), 'expense_date' => today()->toDateString(), 'amount' => '60.50', 'concept' => 'fuel', 'merchant_name' => 'Gasolinera Sur', 'paid_with' => 'own_money', ...$overrides];
    }

    private function send(string $path = '', array $data = [], ?string $key = null): TestResponse
    {
        return $this->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
            ->post('/api/mobile/v1/expense-claims'.$path, $data, ['Accept' => 'application/json']);
    }

    private function claim(array $payload = []): ExpenseClaim
    {
        $this->asMobile();
        $id = $this->send('', $this->payload($payload))->assertCreated()->json('data.id');

        return ExpenseClaim::findOrFail($id);
    }

    private function approval(array $overrides = []): array
    {
        $category = ExpenseCategory::firstOrCreate(['code' => 'FUEL-T'], ['name' => 'Combustible', 'expense_account_code' => '628', 'is_active' => true]);

        return ['expense_category_id' => $category->id, 'type' => 'receipt', 'merchant_name' => 'Gasolinera Sur', 'expense_date' => today()->toDateString(), 'accounting_date' => today()->toDateString(), 'tax_lines' => [['taxable_base' => '50.00', 'tax_rate' => '21', 'tax_amount' => '10.50', 'deductible_percent' => '0']], ...$overrides];
    }

    public function test_claim_is_stored_privately_without_posting_an_expense(): void
    {
        Notification::fake();
        $this->asMobile();
        $key = (string) Str::uuid();
        $payload = $this->payload();
        $this->send('', $payload, $key)->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.amount', 60.5)->assertJsonPath('data.can_cancel', true)
            ->assertJsonMissingPath('data.receipt_path');
        $this->send('', $payload, $key)->assertCreated();

        $claim = ExpenseClaim::sole();
        $this->assertSame($this->technician->id, $claim->user_id);
        Storage::disk(config('filesystems.private'))->assertExists($claim->receipt_path);
        $this->assertSame(0, Expense::count());
        Notification::assertSentToTimes($this->admin, ExpenseClaimNotification::class, 1);
    }

    public function test_same_receipt_is_rejected_until_the_first_claim_is_cancelled(): void
    {
        $this->asMobile();
        $payload = $this->payload();
        $id = $this->send('', $payload)->assertCreated()->json('data.id');
        $this->send('', $payload)->assertUnprocessable()->assertJsonPath('errors.receipt.0', 'Ese ticket ya está comunicado.');

        $this->send("/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->send("/{$id}/cancel")->assertOk();
        $this->send('', $payload)->assertCreated();
    }

    public function test_invalid_data_and_foreign_work_are_rejected(): void
    {
        $this->asMobile();
        $this->send('', $this->payload(['amount' => 0, 'concept' => 'x', 'paid_with' => 'x', 'expense_date' => today()->addDay()->toDateString(), 'receipt' => UploadedFile::fake()->create('a.exe', 5)]))
            ->assertUnprocessable()->assertJsonValidationErrors(['amount', 'concept', 'paid_with', 'expense_date', 'receipt']);

        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);
        $installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol']);
        $order = fn (User $user) => WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $user->id, 'created_by' => $this->admin->id, 'number' => 'OT-'.Str::random(5), 'title' => 'Trabajo', 'kind' => 'installation', 'status' => 'scheduled']);
        $foreign = $order($this->admin);
        $this->send('', $this->payload(['installation_id' => $installation->id]))->assertJsonValidationErrors(['installation_id']);
        $this->send('', $this->payload(['work_order_id' => $foreign->id]))->assertJsonValidationErrors(['work_order_id']);

        $own = $order($this->technician);
        $this->send('', $this->payload(['work_order_id' => $own->id]))->assertCreated()
            ->assertJsonPath('data.work_order.number', $own->number)->assertJsonPath('data.installation_id', $installation->id);
    }

    public function test_crew_can_use_the_order_and_commercials_only_their_own_work(): void
    {
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol', 'commercial_user_id' => $commercial->id]);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $this->admin->id, 'created_by' => $this->admin->id, 'number' => 'OT-1', 'title' => 'Trabajo', 'kind' => 'installation', 'status' => 'scheduled']);
        $order->crew()->create(['user_id' => $this->technician->id]);

        $this->asMobile();
        $this->send('', $this->payload(['work_order_id' => $order->id]))->assertCreated();
        $this->asMobile($commercial);
        $this->send('', $this->payload(['work_order_id' => $order->id]))->assertCreated();
        $this->asMobile(User::factory()->create(['role' => 'commercial']));
        $this->send('', $this->payload(['work_order_id' => $order->id]))->assertJsonValidationErrors(['work_order_id']);
    }

    public function test_users_only_reach_their_own_claims_in_the_app(): void
    {
        $claim = $this->claim();
        $this->getJson('/api/mobile/v1/expense-claims')->assertOk()->assertJsonCount(1, 'data');

        $this->asMobile(User::factory()->create(['role' => 'technician']));
        $this->getJson('/api/mobile/v1/expense-claims')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/mobile/v1/expense-claims/{$claim->id}")->assertNotFound();
        $this->send("/{$claim->id}/cancel")->assertNotFound();
    }

    public function test_only_administrators_can_review(): void
    {
        $claim = $this->claim();
        $commercial = User::factory()->create(['role' => 'commercial']);
        foreach ([$commercial, $this->technician] as $user) {
            $this->actingAs($user, 'web');
            $this->get('/expense-claims')->assertForbidden();
            $this->get("/expense-claims/{$claim->id}")->assertForbidden();
            $this->get("/expense-claims/{$claim->id}/receipt")->assertForbidden();
            $this->post("/expense-claims/{$claim->id}/approve", $this->approval())->assertForbidden();
            $this->post("/expense-claims/{$claim->id}/reject", ['decision_notes' => 'No procede'])->assertForbidden();
            $this->post("/expense-claims/{$claim->id}/reimburse")->assertForbidden();
        }
        $this->assertSame('pending', $claim->refresh()->status);

        $this->actingAs($this->admin, 'web');
        $this->get('/expense-claims')->assertOk()->assertInertia(fn (Assert $page) => $page->component('expenses/claims/index')->has('claims.data', 1)->missing('claims.data.0.receipt_path'));
        $this->get("/expense-claims/{$claim->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->component('expenses/claims/show')->where('claim.id', $claim->id));
        $this->get("/expense-claims/{$claim->id}/receipt")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_approval_posts_one_expense_with_the_receipt_and_allows_reimbursement(): void
    {
        $claim = $this->claim();
        $this->actingAs($this->admin, 'web');
        $this->post("/expense-claims/{$claim->id}/reimburse")->assertStatus(422);
        $this->post("/expense-claims/{$claim->id}/approve", $this->approval())->assertSessionHasNoErrors()->assertRedirect();

        $expense = Expense::sole();
        $this->assertEquals(60.5, (float) $expense->amount);
        $this->assertSame('expense_claim', $expense->intake_source);
        $this->assertNotNull($expense->accountingEntry()->first());
        $attachment = $expense->attachments()->sole();
        $this->assertNotSame($claim->receipt_path, $attachment->path);
        Storage::disk(config('filesystems.private'))->assertExists([$attachment->path, $claim->receipt_path]);
        $this->assertSame($expense->id, $claim->refresh()->expense_id);

        $this->post("/expense-claims/{$claim->id}/approve", $this->approval())->assertStatus(422);
        $this->assertSame(1, Expense::count());

        $this->post("/expense-claims/{$claim->id}/reimburse")->assertRedirect();
        $this->post("/expense-claims/{$claim->id}/reimburse")->assertRedirect();
        $messages = $this->technician->notifications()->get()->pluck('data.message');
        $this->assertEqualsCanonicalizing(['Tu gasto de 60,50 € se ha aprobado.', 'Te han reembolsado el gasto de 60,50 €.'], $messages->all());

        $this->asMobile();
        $this->assertContains(['type' => 'expense_claim', 'id' => $claim->id], collect($this->getJson('/api/mobile/v1/notifications')->json('data'))->pluck('target')->all());
        $this->send("/{$claim->id}/cancel")->assertUnprocessable();
    }

    public function test_failed_approval_leaves_the_claim_pending_and_no_copied_file(): void
    {
        $claim = $this->claim();
        $this->actingAs($this->admin, 'web');
        $this->post("/expense-claims/{$claim->id}/approve", $this->approval(['tax_lines' => [['taxable_base' => '50.00', 'tax_rate' => '21', 'tax_amount' => '5.00', 'deductible_percent' => '0']]]))->assertSessionHasErrors('tax_lines.0.tax_amount');
        $this->post("/expense-claims/{$claim->id}/approve", $this->approval(['accounting_date' => today()->subDay()->toDateString()]))->assertSessionHasErrors('accounting_date');

        $this->assertSame('pending', $claim->refresh()->status);
        $this->assertSame(0, Expense::count());
        $this->assertSame([], Storage::disk(config('filesystems.private'))->allFiles('expenses'));
    }

    public function test_rejection_requires_a_reason_the_employee_can_read(): void
    {
        $claim = $this->claim();
        $this->actingAs($this->admin, 'web');
        $this->post("/expense-claims/{$claim->id}/reject")->assertSessionHasErrors('decision_notes');
        $this->post("/expense-claims/{$claim->id}/reject", ['decision_notes' => 'Ticket ilegible'])->assertRedirect();

        $this->asMobile();
        $this->getJson("/api/mobile/v1/expense-claims/{$claim->id}")->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.decision_notes', 'Ticket ilegible');
    }
}
