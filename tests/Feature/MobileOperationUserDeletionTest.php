<?php

namespace Tests\Feature;

use App\Models\MobileOperation;
use App\Models\Person;
use App\Models\User;
use App\Services\Security\DeleteUserWithMobileReservations;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MobileOperationUserDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_operation_prevents_user_deletion_and_preserves_the_key(): void
    {
        $user = User::factory()->create(['role' => 'technician']);
        $operation = MobileOperation::create(['user_id' => $user->id, 'key' => (string) Str::uuid(), 'method' => 'POST', 'path' => 'synthetic', 'response_status' => 102]);
        try {
            DB::transaction(fn () => $user->delete());
            $this->fail('Expected the database to preserve the reservation.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('mobile_operations', ['id' => $operation->id, 'user_id' => $user->id, 'response_status' => 102]);
    }

    public function test_user_without_mobile_operations_can_be_deleted(): void
    {
        $user = User::factory()->create(['role' => 'technician']);
        $user->delete();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_account_deletion_reports_retained_operations_without_logging_the_user_out(): void
    {
        $user = User::factory()->create(['role' => 'technician']);
        MobileOperation::create(['user_id' => $user->id, 'key' => (string) Str::uuid(), 'method' => 'POST', 'path' => 'synthetic', 'response_status' => 102]);
        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertStatus(409);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_account_deletion_restores_session_when_the_locked_check_finds_a_conflict(): void
    {
        $user = User::factory()->create(['role' => 'technician']);
        $service = \Mockery::mock(DeleteUserWithMobileReservations::class);
        $service->shouldReceive('delete')->once()->andThrow(new HttpException(409));
        $this->app->instance(DeleteUserWithMobileReservations::class, $service);
        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertStatus(409);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_staff_and_access_deletion_return_conflict_and_keep_staff(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = Person::create(['category' => 'staff', 'first_name' => 'Synthetic']);
        $user = User::factory()->create(['role' => 'technician', 'person_id' => $staff->id]);
        MobileOperation::create(['user_id' => $user->id, 'key' => (string) Str::uuid(), 'method' => 'POST', 'path' => 'synthetic', 'response_status' => 102]);
        $this->actingAs($admin)->delete(route('staff.access.destroy', $staff))->assertStatus(409);
        $this->delete(route('staff.destroy', $staff))->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('people', ['id' => $staff->id, 'deleted_at' => null]);
    }
}
