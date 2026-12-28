<?php

namespace Tests\Feature\Api;

use App\Models\HrEmployeeTask;
use App\Models\HrEmploymentDocument;
use App\Models\HrLeavePolicy;
use App\Models\HrLeaveRequest;
use App\Models\Person;
use App\Models\User;
use App\Notifications\HrTaskAssignedNotification;
use App\Notifications\HrTaskCompletedNotification;
use App\Notifications\LeaveRequestDecisionNotification;
use App\Notifications\LeaveRequestSubmittedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileHumanResourcesTest extends TestCase
{
    use RefreshDatabase;

    private Person $employee;

    private Person $other;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 10:00:00');
        Storage::fake(config('filesystems.private'));
        $this->employee = Person::create(['category' => 'staff', 'first_name' => 'Luis', 'last_name' => 'Técnico']);
        $this->other = Person::create(['category' => 'staff', 'first_name' => 'Nora', 'last_name' => 'Otra']);
        $this->user = User::factory()->create(['role' => 'technician', 'person_id' => $this->employee->id]);
        $this->admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($this->user, ['mobile']);
    }

    private function send(string $path, array $data = [], ?string $key = null): TestResponse
    {
        return $this->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
            ->post('/api/mobile/v1/hr/'.$path, $data, ['Accept' => 'application/json']);
    }

    private function leave(Person $person, string $status = 'pending'): HrLeaveRequest
    {
        return HrLeaveRequest::create(['person_id' => $person->id, 'type' => 'vacation', 'start_date' => '2026-08-03', 'end_date' => '2026-08-07', 'requested_days' => 5, 'status' => $status]);
    }

    private function task(array $attributes = []): HrEmployeeTask
    {
        return HrEmployeeTask::create(['person_id' => $this->employee->id, 'created_by' => $this->admin->id, 'title' => 'Firmar EPI', 'category' => 'other', 'priority' => 'normal', 'status' => 'pending', 'employee_visible' => true, 'employee_actionable' => true, ...$attributes]);
    }

    private function document(Person $person, string $visibility = 'employee'): HrEmploymentDocument
    {
        $path = 'hr/'.Str::uuid().'.pdf';
        Storage::disk(config('filesystems.private'))->put($path, 'contenido');

        return HrEmploymentDocument::create(['person_id' => $person->id, 'uploaded_by' => $this->admin->id, 'category' => 'contract', 'title' => 'Contrato', 'original_name' => 'contrato.pdf', 'path' => $path, 'mime_type' => 'application/pdf', 'size' => 9, 'visibility' => $visibility]);
    }

    public function test_the_calendar_of_the_app_is_only_that_of_the_employee(): void
    {
        $this->leave($this->employee, 'approved');
        HrLeaveRequest::create(['person_id' => $this->other->id, 'type' => 'sick', 'start_date' => '2026-09-01', 'end_date' => '2026-09-02', 'requested_days' => 2, 'status' => 'approved']);

        $this->getJson('/api/mobile/v1/hr/calendar')->assertOk()
            ->assertJsonPath('data.year', 2026)->assertJsonPath('data.years', [2025, 2026, 2027])
            ->assertJsonCount(1, 'data.leave')->assertJsonPath('data.leave.0', ['start_date' => '2026-08-03', 'end_date' => '2026-08-07', 'status' => 'approved', 'type' => 'vacation'])
            ->assertJsonStructure(['data' => ['town', 'holidays', 'unconfirmed', 'local_known', 'vacation' => ['day_count_method', 'limited', 'requestable']]]);
        $this->getJson('/api/mobile/v1/hr/calendar?year=2027')->assertOk()->assertJsonPath('data.year', 2027)->assertJsonCount(0, 'data.leave');
        $this->getJson('/api/mobile/v1/hr/calendar?year=2030')->assertUnprocessable();

        Sanctum::actingAs($this->admin, ['mobile']);
        $this->getJson('/api/mobile/v1/hr/calendar')->assertForbidden();
    }

    public function test_employee_sees_only_their_own_space(): void
    {
        $leave = $this->leave($this->employee);
        $this->leave($this->other);
        $task = $this->task();
        $this->task(['employee_visible' => false]);
        $this->task(['person_id' => $this->other->id]);
        $document = $this->document($this->employee);
        $this->document($this->employee, 'hr');
        $this->document($this->other);

        $response = $this->getJson('/api/mobile/v1/hr/me')->assertOk()
            ->assertJsonCount(1, 'data.requests')->assertJsonPath('data.requests.0.id', $leave->id)->assertJsonPath('data.requests.0.can_cancel', true)
            ->assertJsonCount(1, 'data.tasks')->assertJsonPath('data.tasks.0.id', $task->id)
            ->assertJsonCount(1, 'data.documents')->assertJsonPath('data.documents.0.id', $document->id);
        $vacation = collect($response->json('data.balances'))->firstWhere('type', 'vacation');
        $this->assertSame(2026, $vacation['year']);
        $this->assertEquals(5, $vacation['pending']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_user_without_employee_record_gets_a_clear_403(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'technician']), ['mobile']);

        $this->getJson('/api/mobile/v1/hr/me')->assertForbidden()->assertJsonPath('message', 'Tu usuario no está vinculado a una ficha de personal.');
        $this->send('leave', ['type' => 'vacation', 'start_date' => '2026-08-03', 'end_date' => '2026-08-07'])->assertForbidden();
    }

    public function test_leave_is_requested_once_and_overlaps_are_rejected(): void
    {
        Notification::fake();
        $key = (string) Str::uuid();
        $data = ['type' => 'vacation', 'start_date' => '2026-08-03', 'end_date' => '2026-08-07', 'person_id' => $this->other->id, 'attachment' => UploadedFile::fake()->image('justificante.jpg')];

        $this->send('leave', $data, $key)->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.requested_days', 5);
        $this->send('leave', $data, $key)->assertCreated();
        $this->send('leave', $data)->assertUnprocessable()->assertJsonValidationErrors(['start_date']);

        $leave = HrLeaveRequest::sole();
        $this->assertSame($this->employee->id, $leave->person_id);
        Storage::disk(config('filesystems.private'))->assertExists($leave->attachments()->sole()->path);
        Notification::assertSentToTimes($this->admin, LeaveRequestSubmittedNotification::class, 1);
    }

    public function test_required_evidence_is_enforced(): void
    {
        HrLeavePolicy::query()->where('type', 'sick')->update(['requires_attachment' => true, 'is_active' => true]);

        $this->send('leave', ['type' => 'sick', 'start_date' => '2026-06-15', 'end_date' => '2026-06-16'])
            ->assertUnprocessable()->assertJsonValidationErrors(['attachment']);
    }

    public function test_only_own_pending_leave_can_be_cancelled_and_retries_succeed(): void
    {
        $leave = $this->leave($this->employee);
        $this->send("leave/{$leave->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.can_cancel', false);
        $this->send("leave/{$leave->id}/cancel")->assertOk();

        $approved = $this->leave($this->employee, 'approved');
        $this->send("leave/{$approved->id}/cancel")->assertUnprocessable();
        $this->assertSame('approved', $approved->refresh()->status);

        $foreign = $this->leave($this->other);
        $this->send("leave/{$foreign->id}/cancel")->assertNotFound();
        $this->assertSame('pending', $foreign->refresh()->status);
    }

    public function test_task_completion_is_repeatable_only_for_whoever_completed_it(): void
    {
        Notification::fake();
        $task = $this->task();
        $this->send("tasks/{$task->id}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->send("tasks/{$task->id}/complete")->assertOk();
        Notification::assertSentToTimes($this->admin, HrTaskCompletedNotification::class, 1);

        $byOffice = $this->task(['status' => 'completed', 'completed_by' => $this->admin->id, 'completed_at' => now()]);
        $this->send("tasks/{$byOffice->id}/complete")->assertUnprocessable();
        $this->send('tasks/'.$this->task(['employee_actionable' => false])->id.'/complete')->assertForbidden();
        $this->send('tasks/'.$this->task(['employee_visible' => false])->id.'/complete')->assertNotFound();
        $this->send('tasks/'.$this->task(['person_id' => $this->other->id])->id.'/complete')->assertNotFound();
    }

    public function test_document_download_is_private_and_recorded(): void
    {
        $document = $this->document($this->employee);
        $response = $this->get("/api/mobile/v1/hr/documents/{$document->id}/download")->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseHas('security_events', ['type' => 'hr_document_downloaded_by_employee', 'user_id' => $this->user->id]);

        $this->get('/api/mobile/v1/hr/documents/'.$this->document($this->other)->id.'/download')->assertNotFound();
        $this->get('/api/mobile/v1/hr/documents/'.$this->document($this->employee, 'hr')->id.'/download')->assertNotFound();
    }

    public function test_notifications_open_the_own_leave_or_task(): void
    {
        $leave = $this->leave($this->employee, 'approved');
        $task = $this->task();
        $foreign = $this->leave($this->other, 'approved');
        $this->user->notify(new LeaveRequestDecisionNotification($leave));
        $this->user->notify(new HrTaskAssignedNotification($task));
        $this->user->notify(new LeaveRequestDecisionNotification($foreign));

        $targets = collect($this->getJson('/api/mobile/v1/notifications')->assertOk()->json('data'))->pluck('target')->all();
        $this->assertContains(['type' => 'hr_leave', 'id' => $leave->id], $targets);
        $this->assertContains(['type' => 'hr_task', 'id' => $task->id], $targets);
        $this->assertNotContains(['type' => 'hr_leave', 'id' => $foreign->id], $targets);
    }
}
