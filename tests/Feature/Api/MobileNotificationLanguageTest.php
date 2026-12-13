<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\Security\SecurityEventRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileNotificationLanguageTest extends TestCase
{
    use RefreshDatabase;

    private function stored(User $user, string $message): void
    {
        $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'legacy', 'data' => ['message' => $message]]);
    }

    public function test_notifications_stored_in_english_are_served_in_spanish(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $cases = [
            'Password reset' => 'Contraseña restablecida',
            'Permission profile changed' => 'Perfil de permisos modificado',
            'Opportunity OPP-2026-00003 remains unanswered after its SLA warning.' => 'La oportunidad OPP-2026-00003 sigue sin respuesta tras el aviso de plazo.',
            'Opportunity OPP-1 is outside the first-response SLA.' => 'La oportunidad OPP-1 está fuera del plazo de primera respuesta.',
            'SLA breached for service ticket ST-9.' => 'Se ha incumplido el plazo de la incidencia ST-9.',
            'Your leave request has been approved.' => 'Tu solicitud de ausencia ha sido aprobada.',
            '3 customer invoices are due or overdue' => '3 facturas de cliente vencen o están vencidas',
            '1 operational action requires attention' => '1 acción operativa requiere atención',
            'Inversor sin red' => 'Inversor sin red',
        ];
        foreach (array_keys($cases) as $message) {
            $this->stored($user, $message);
        }
        Sanctum::actingAs($user, ['mobile']);

        $served = collect($this->getJson('/api/mobile/v1/notifications?limit=100')->assertOk()->json('data'))->pluck('message')->sort()->values()->all();

        $this->assertSame(collect($cases)->values()->sort()->values()->all(), $served);
    }

    public function test_old_login_succeeded_notices_are_left_out_of_the_inbox_and_counters(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->stored($user, 'Login succeeded');
        $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'legacy', 'data' => ['message' => 'Login succeeded', 'title' => 'Alerta'], 'read_at' => now()]);
        $this->stored($user, 'Password reset');
        Sanctum::actingAs($user, ['mobile']);

        $this->getJson('/api/mobile/v1/notifications')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.message', 'Contraseña restablecida')
            ->assertJsonPath('unread_count', 1);
        $this->getJson('/api/mobile/v1/today')->assertJsonPath('data.unread_notifications', 1);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user)->get(route('notifications.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('notifications.total', 1)->where('notifications.data.0.message', 'Contraseña restablecida'));
    }

    public function test_new_security_alerts_are_stored_in_spanish(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        app(SecurityEventRecorder::class)->record('permissions_changed', $admin, [], 'warning', true);

        $this->assertSame('Permisos modificados', $admin->notifications()->firstOrFail()->data['message']);
    }
}
