<?php

namespace Tests\Feature\Api;

use App\Ai\Agents\AreviaChat;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\KnowledgeDocument;
use App\Models\Person;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ai\CustomerPrivacyShield;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileAreviaTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    private Person $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['automation.approved.arevia' => true]);
        AreviaChat::fake(fn () => 'Respuesta de prueba.');
        $this->technician = User::factory()->create(['role' => 'technician']);
        $this->customer = Person::create(['category' => 'customer', 'first_name' => 'Begoña', 'last_name' => 'Núñez Prieto', 'email' => 'bego@cliente.test', 'phone' => '+34 612 345 678', 'tax_id' => '12345678Z']);
        Sanctum::actingAs($this->technician, ['mobile']);
    }

    private function installation(string $reference, ?User $technician = null): Installation
    {
        return Installation::create(['person_id' => $this->customer->id, 'technician_user_id' => $technician?->id, 'project_reference' => $reference, 'service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Calle Mayor 1', 'site_city' => 'Córdoba']);
    }

    private function order(Installation $installation, User $user, array $extra = []): WorkOrder
    {
        return WorkOrder::create([...['number' => 'OT-'.Str::random(6), 'installation_id' => $installation->id, 'assigned_user_id' => $user->id, 'created_by' => $user->id, 'title' => 'Montaje', 'kind' => 'installation', 'status' => 'scheduled', 'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHours(2)], ...$extra]);
    }

    private function ask(string $content, ?array $context = null, ?string $key = null): TestResponse
    {
        return $this->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
            ->postJson('/api/mobile/v1/arevia/messages', array_filter(['content' => $content, 'context' => $context]));
    }

    private function prompt(): string
    {
        return (string) AiMessage::where('role', 'assistant')->latest('id')->firstOrFail()->prompt;
    }

    public function test_user_asks_reads_and_rates_a_reply(): void
    {
        $this->getJson('/api/mobile/v1/arevia')->assertOk()
            ->assertExactJson(['data' => ['available' => true, 'unavailable_reason' => null, 'pending' => false, 'has_more' => false, 'messages' => []]]);

        $sent = $this->ask('Hola')->assertAccepted()->assertJsonPath('data.question.content', 'Hola')
            ->assertJsonPath('data.reply.status', 'completed')->assertJsonPath('data.reply.content', 'Respuesta de prueba.');
        $this->assertSame(['question', 'reply'], array_keys($sent->json('data')));
        $this->assertSame(['id', 'role', 'status', 'content', 'error_message', 'rating', 'context', 'sources', 'created_at'], array_keys($sent->json('data.reply')));
        $id = $sent->json('data.reply.id');
        $this->getJson("/api/mobile/v1/arevia/messages/{$id}")->assertOk()->assertJsonPath('data.id', $id);
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson("/api/mobile/v1/arevia/messages/{$id}/feedback", ['rating' => 'helpful'])
            ->assertOk()->assertJsonPath('data.rating', 'helpful');

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['mobile']);
        $this->getJson("/api/mobile/v1/arevia/messages/{$id}")->assertNotFound();
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson("/api/mobile/v1/arevia/messages/{$id}/feedback", ['rating' => 'helpful'])->assertNotFound();
    }

    public function test_retry_with_the_same_key_does_not_ask_twice(): void
    {
        $key = (string) Str::uuid();
        $first = $this->ask('Hola', null, $key)->assertAccepted();
        $this->assertSame($first->json('data.reply.id'), $this->ask('Hola', null, $key)->assertAccepted()->json('data.reply.id'));
        $this->assertSame(2, AiMessage::count());
    }

    public function test_pending_unavailable_and_disabled_states(): void
    {
        Queue::fake();
        $this->ask('Hola')->assertAccepted()->assertJsonPath('data.reply.status', 'queued');
        $this->getJson('/api/mobile/v1/arevia')->assertJsonPath('data.pending', true);
        $this->ask('Otra')->assertConflict();

        config(['automation.approved.arevia' => false]);
        $this->ask('Otra')->assertUnprocessable();
        $this->getJson('/api/mobile/v1/arevia')->assertOk()->assertJsonPath('data.available', false);

        config(['ai.enabled' => false]);
        $this->getJson('/api/mobile/v1/arevia')->assertForbidden();
        $this->ask('Otra')->assertForbidden();
    }

    public function test_history_is_paginated_from_oldest_to_newest(): void
    {
        $conversation = AiConversation::create(['user_id' => $this->technician->id]);
        $ids = collect(range(1, 60))->map(fn (int $i) => $conversation->messages()->create(['role' => 'user', 'status' => 'completed', 'content' => "m{$i}"])->id);
        $page = $this->getJson('/api/mobile/v1/arevia')->assertOk()->assertJsonPath('data.has_more', true)->assertJsonCount(50, 'data.messages');
        $this->assertSame($ids->slice(10)->values()->all(), array_column($page->json('data.messages'), 'id'));
        $this->getJson('/api/mobile/v1/arevia?before_id='.$ids[10])->assertJsonPath('data.has_more', false)->assertJsonCount(10, 'data.messages');
    }

    public function test_mobile_prompt_contains_own_work_but_no_foreign_installations_or_web_history(): void
    {
        $other = User::factory()->create(['role' => 'technician']);
        $own = $this->installation('SOL-PROPIA', $this->technician);
        $foreign = $this->installation('SOL-AJENA', $other);
        $order = $this->order($own, $this->technician, ['title' => 'Montaje propio', 'instructions' => 'Cortar el suministro antes de empezar']);
        $order->checklistItems()->create(['label' => 'Foto del cuadro', 'is_required' => true, 'position' => 1]);
        $this->order($foreign, $other, ['title' => 'Montaje de otro']);
        CrmActivity::create(['assigned_user_id' => $this->technician->id, 'created_by' => $this->technician->id, 'type' => 'call', 'title' => 'Llamar al distribuidor', 'status' => 'pending', 'priority' => 'normal', 'due_at' => now()->addDay()]);
        $conversation = AiConversation::create(['user_id' => $this->technician->id]);
        $conversation->messages()->create(['role' => 'assistant', 'status' => 'completed', 'content' => 'Dato visto en la web']);

        $this->ask('SOL-PROPIA SOL-AJENA', ['type' => 'work_order', 'id' => $order->id])->assertAccepted()
            ->assertJsonPath('data.question.context.type', 'work_order')->assertJsonPath('data.question.context.id', $order->id);

        $prompt = $this->prompt();
        foreach (['Montaje propio', 'Llamar al distribuidor', 'Cortar el suministro', 'Foto del cuadro', "#{$own->id} SOL-PROPIA"] as $expected) {
            $this->assertStringContainsString($expected, $prompt);
        }
        foreach (['Montaje de otro', "#{$foreign->id} SOL-AJENA", 'Dato visto en la web'] as $unexpected) {
            $this->assertStringNotContainsString($unexpected, $prompt);
        }
    }

    public function test_context_requires_access_to_the_record(): void
    {
        $other = User::factory()->create(['role' => 'technician']);
        $foreign = $this->installation('SOL-AJENA', $other);
        $this->ask('¿Qué falta?', ['type' => 'installation', 'id' => $foreign->id])->assertForbidden();
        $this->ask('¿Qué falta?', ['type' => 'work_order', 'id' => $this->order($foreign, $other)->id])->assertForbidden();
        $this->ask('¿Quién es?', ['type' => 'customer', 'id' => $this->customer->id])->assertForbidden();
        $this->ask('¿Qué falta?', ['type' => 'installation', 'id' => 999999])->assertForbidden();
        $this->ask('¿Qué falta?', ['type' => 'user', 'id' => 1])->assertUnprocessable();
        $this->assertSame(0, AiMessage::count());
    }

    public function test_a_commercial_only_asks_about_their_own_records(): void
    {
        [$own, $other] = User::factory()->count(2)->create(['role' => 'commercial']);
        $mine = $this->installation('SOL-MIA');
        $mine->update(['commercial_user_id' => $own->id]);
        $theirs = $this->installation('SOL-SUYA');
        $theirs->update(['commercial_user_id' => $other->id]);
        $foreign = Person::create(['category' => 'customer', 'first_name' => 'Ajeno', 'last_name' => 'Sintetico']);
        $foreign->forceFill(['owner_user_id' => $other->id])->save();
        Sanctum::actingAs($own, ['mobile']);

        $this->ask('¿Qué falta?', ['type' => 'work_order', 'id' => $this->order($theirs, $other)->id])->assertForbidden();
        $this->ask('¿Qué falta?', ['type' => 'installation', 'id' => $theirs->id])->assertForbidden();
        $this->ask('¿Quién es?', ['type' => 'customer', 'id' => $foreign->id])->assertForbidden();
        $this->assertSame(0, AiMessage::count());

        $order = $this->order($mine, $this->technician, ['title' => 'Montaje de mi obra']);
        $this->ask('SOL-SUYA', ['type' => 'work_order', 'id' => $order->id])->assertAccepted();
        $this->assertStringContainsString('Montaje de mi obra', $this->prompt());
        $this->assertStringNotContainsString("#{$theirs->id} SOL-SUYA", $this->prompt());
    }

    public function test_the_billing_tax_number_is_hidden_too(): void
    {
        $this->customer->update(['billing_tax_id' => 'B87654321']);
        $this->assertSame('Factura a [NIF]', app(CustomerPrivacyShield::class)->fresh()->protect('Factura a B-87654321'));
    }

    public function test_customer_personal_data_never_reaches_the_provider(): void
    {
        $code = 'CLIENTE-'.$this->customer->id;
        AreviaChat::fake(fn () => "Llama a {$code} mañana.");
        $installation = $this->installation('Casa Begoña Núñez Prieto', $this->technician);
        $question = 'Avisa a BEGOÑA NUÑEZ PRIETO (612345678, bego@cliente.test, 12.345.678-Z) del pedido 987654321';

        $this->ask($question, ['type' => 'installation', 'id' => $installation->id])->assertAccepted()
            ->assertJsonPath('data.question.content', $question)
            ->assertJsonPath('data.reply.content', 'Llama a Begoña Núñez Prieto mañana.');
        $this->assertClean($this->prompt(), $code);

        $this->actingAs(User::factory()->create(['role' => 'admin']), 'web');
        $this->postJson(route('arevia.messages.store'), ['content' => 'Datos de Begoña Núñez Prieto', 'page_url' => '/installations/'.$installation->id])->assertAccepted();
        $this->assertClean($this->prompt(), $code);
        // El siguiente mensaje lleva en el historial la respuesta con el nombre ya repuesto.
        $this->postJson(route('arevia.messages.store'), ['content' => 'Gracias'])->assertAccepted();
        $this->assertClean($this->prompt(), $code);
    }

    private function assertClean(string $prompt, string $code): void
    {
        $this->assertStringContainsString($code, $prompt);
        foreach (['Begoña', 'BEGOÑA', 'Núñez', 'NUÑEZ', 'Prieto', '612345678', '612 345 678', 'bego@cliente.test', '12345678Z', '12.345.678-Z'] as $personal) {
            $this->assertStringNotContainsString($personal, $prompt);
        }
    }

    public function test_typed_codes_do_not_reveal_names_and_other_numbers_survive(): void
    {
        $shield = app(CustomerPrivacyShield::class)->fresh();
        foreach (['nº 1 (612345678)', '612-345-678 5', '+34612345678', '0034 612 345 678', 'a 12345678Z', 'ES12345678-Z y', '612345678 12345678z'] as $written) {
            $this->assertStringNotContainsString('345', $shield->protect($written), $written);
        }
        $this->assertSame('Serie 1612345678, importe 1.234,50 y día 14/12/2026 10:30', $shield->protect('Serie 1612345678, importe 1.234,50 y día 14/12/2026 10:30'));
        $text = $shield->protect('¿Quién es CLIENTE-'.$this->customer->id.'? Pedido 987654321');
        $this->assertSame('¿Quién es CLIENTE? Pedido 987654321', $text);
        $this->assertSame('CLIENTE-'.$this->customer->id, $shield->restore('CLIENTE-'.$this->customer->id));
    }

    public function test_source_text_follows_knowledge_permissions(): void
    {
        $hash = hash('sha256', 'Texto del manual');
        $document = KnowledgeDocument::create(['title' => 'Manual', 'source' => 'manual.md', 'content_hash' => $hash, 'status' => 'indexed', 'version' => 1]);
        $document->versions()->create(['version' => 1, 'content' => 'Texto del manual', 'content_hash' => $hash]);
        $path = "/api/mobile/v1/arevia/sources/{$document->id}/versions/1";
        $this->getJson($path)->assertOk()->assertJsonPath('data.content', 'Texto del manual')->assertJsonPath('data.title', 'Manual');
        $this->getJson("/api/mobile/v1/arevia/sources/{$document->id}/versions/9")->assertNotFound();
        $document->update(['allowed_roles' => ['commercial']]);
        $this->getJson($path)->assertNotFound();
    }
}
