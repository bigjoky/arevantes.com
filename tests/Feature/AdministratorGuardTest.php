<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Person;
use App\Models\User;
use App\Services\Security\DeleteUserWithMobileReservations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class AdministratorGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_last_administrator_is_protected_across_staff_and_access_routes(): void
    {
        $staff = Person::create(['category' => 'staff', 'first_name' => 'Synthetic']);
        $admin = User::factory()->create(['role' => 'admin', 'person_id' => $staff->id]);
        $manager = User::factory()->create(['role' => 'commercial']);
        foreach (['manage-staff', 'manage-access'] as $key) {
            $manager->permissionOverrides()->attach(Permission::where('key', $key)->firstOrFail(), ['allowed' => true]);
        }
        $this->actingAs($manager)->delete(route('staff.destroy', $staff))->assertStatus(422);
        $this->delete(route('staff.access.destroy', $staff))->assertStatus(422);
        $this->patch(route('staff.access.update', $staff), ['email' => $admin->email, 'role' => 'technician'])->assertSessionHasErrors('role');
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
        $staffOnly = User::factory()->create(['role' => 'commercial']);
        $staffOnly->permissionOverrides()->attach(Permission::where('key', 'manage-staff')->firstOrFail(), ['allowed' => true]);
        $this->actingAs($staffOnly)->delete(route('staff.destroy', $staff))->assertForbidden();
    }

    public function test_a_denied_second_administrator_does_not_justify_removing_the_viable_one(): void
    {
        $viable = User::factory()->create(['role' => 'admin']);
        $denied = User::factory()->create(['role' => 'admin']);
        $permission = Permission::where('key', 'manage-access')->firstOrFail();
        $denied->permissionOverrides()->attach($permission, ['allowed' => false]);
        try {
            app(DeleteUserWithMobileReservations::class)->delete($viable);
            $this->fail('The remaining administrator has an individual denial.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertDatabaseHas('users', ['id' => $viable->id]);
        $this->assertDatabaseHas('user_permission_overrides', ['user_id' => $denied->id, 'permission_id' => $permission->id, 'allowed' => false]);
    }

    public function test_updating_a_profile_without_overrides_preserves_an_individual_denial(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'commercial']);
        $permission = Permission::where('key', 'manage-operations')->firstOrFail();
        $user->permissionOverrides()->attach($permission, ['allowed' => false]);
        $this->actingAs($admin)->patch(route('admin.users.update', $user), ['permission_profile_id' => $user->permission_profile_id])->assertRedirect();
        $this->assertDatabaseHas('user_permission_overrides', ['user_id' => $user->id, 'permission_id' => $permission->id, 'allowed' => false]);
    }

    public function test_null_override_cannot_deny_an_essential_permission_to_the_last_administrator(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $permission = Permission::where('key', 'manage-access')->firstOrFail();
        $this->actingAs($admin)->patchJson(route('admin.users.update', $admin), ['permission_profile_id' => $admin->permission_profile_id, 'overrides' => [$permission->id => null]])->assertUnprocessable();
        $this->assertDatabaseMissing('user_permission_overrides', ['user_id' => $admin->id, 'permission_id' => $permission->id]);
    }

    public function test_malformed_override_key_cannot_deny_an_essential_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $permission = Permission::where('key', 'manage-access')->firstOrFail();
        $this->actingAs($admin)->patchJson(route('admin.users.update', $admin), ['permission_profile_id' => $admin->permission_profile_id, 'overrides' => [$permission->id.'x' => 'deny']])->assertUnprocessable();
        $this->assertDatabaseMissing('user_permission_overrides', ['user_id' => $admin->id, 'permission_id' => $permission->id]);
    }

    public function test_cannot_remove_last_essential_allow_when_profile_lacks_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $permission = Permission::where('key', 'manage-access')->firstOrFail();
        $admin->permissionProfile->permissions()->detach($permission->id);
        $admin->permissionOverrides()->attach($permission, ['allowed' => true]);
        $this->actingAs($admin)->patchJson(route('admin.users.update', $admin), ['permission_profile_id' => $admin->permission_profile_id, 'overrides' => [$permission->id => 'inherit']])->assertUnprocessable();
        $this->assertDatabaseHas('user_permission_overrides', ['user_id' => $admin->id, 'permission_id' => $permission->id, 'allowed' => true]);
    }

    public function test_role_admin_with_inconsistent_profile_cannot_be_removed_as_an_ordinary_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->update(['permission_profile_id' => PermissionProfile::where('slug', 'commercial')->firstOrFail()->id]);
        try {
            app(DeleteUserWithMobileReservations::class)->delete($admin);
            $this->fail('An administrator role must not bypass the guard because of an inconsistent profile.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
    }

    public function test_updating_another_override_does_not_remove_an_omitted_denial(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'commercial']);
        $denied = Permission::where('key', 'manage-operations')->firstOrFail();
        $other = Permission::where('key', 'manage-customers')->firstOrFail();
        $user->permissionOverrides()->attach($denied, ['allowed' => false]);
        $this->actingAs($admin)->patch(route('admin.users.update', $user), ['permission_profile_id' => $user->permission_profile_id, 'overrides' => [$other->id => 'allow']])->assertRedirect();
        $this->assertDatabaseHas('user_permission_overrides', ['user_id' => $user->id, 'permission_id' => $denied->id, 'allowed' => false]);
    }
}
