<?php

namespace Tests\Feature;

use App\Ai\Agents\AreviaChat;
use App\Ai\Agents\InstallationSnapshot;
use App\Jobs\GenerateAreviaReply;
use App\Jobs\GenerateInstallationBriefing;
use App\Models\AiConversation;
use App\Models\Installation;
use App\Models\KnowledgeDocument;
use App\Models\User;
use App\Services\Ai\AiActionProposalService;
use App\Services\Ai\InstallationBriefingPrompt;
use App\Services\Ai\KnowledgeIndexer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Ai\Embeddings;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiKillSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.enabled' => false, 'automation.approved.arevia' => true]);
    }

    private function installation(array $attributes = []): Installation
    {
        return Installation::create([
            'service_type' => 'solar',
            'status' => 'completed',
            'project_reference' => 'PRJ-2026-0099',
            'site_name' => 'Casa Apagada',
            'site_address_line_1' => 'Calle Luna',
            'site_street_number' => '1',
            'site_city' => 'Granada',
            'site_postal_code' => '18001',
            'site_country' => 'ES',
            ...$attributes,
        ]);
    }

    public function test_nobody_can_use_ai_when_it_is_disabled(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);

        $this->assertFalse(Gate::forUser($admin)->allows('use-ai'));
        $this->assertFalse(Gate::forUser($commercial)->allows('use-ai'));

        config(['ai.enabled' => true]);
        $this->assertTrue(Gate::forUser($commercial)->allows('use-ai'));
    }

    public function test_web_ai_routes_are_forbidden(): void
    {
        AreviaChat::fake(['No debería responder.']);
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = $this->installation();

        $this->actingAs($admin)
            ->postJson(route('arevia.messages.store'), ['content' => 'Hola', 'page_url' => '/'])
            ->assertForbidden();
        $this->getJson(route('arevia.conversation'))->assertForbidden();
        $this->postJson(route('installations.ai.briefing', $installation))->assertForbidden();
        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertDatabaseCount('ai_generations', 0);
    }

    public function test_mobile_sheet_hides_briefing_and_endpoint_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = $this->installation();
        Sanctum::actingAs($admin, ['mobile']);

        $this->getJson("/api/mobile/v1/installations/{$installation->id}")
            ->assertOk()
            ->assertJsonPath('data.can_request_briefing', false);
        $this->postJson("/api/mobile/v1/installations/{$installation->id}/briefing")->assertForbidden();
    }

    public function test_queued_briefing_fails_without_calling_the_provider(): void
    {
        InstallationSnapshot::fake()->preventStrayPrompts();
        $user = User::factory()->create(['role' => 'admin']);
        $generation = $this->installation()->aiGenerations()->create([
            'user_id' => $user->id, 'status' => 'queued', 'mode' => 'quick', 'prompt_version' => 'installation-snapshot-v1',
        ]);

        (new GenerateInstallationBriefing($generation->id))->handle(app(InstallationBriefingPrompt::class), app(AiActionProposalService::class));

        $generation->refresh();
        $this->assertSame('failed', $generation->status);
        $this->assertSame('AI is disabled.', $generation->error);
        InstallationSnapshot::assertNeverPrompted();
    }

    public function test_queued_arevia_reply_fails_without_calling_the_provider(): void
    {
        AreviaChat::fake()->preventStrayPrompts();
        $user = User::factory()->create(['role' => 'admin']);
        $conversation = AiConversation::create(['user_id' => $user->id]);
        $message = $conversation->messages()->create(['role' => 'assistant', 'status' => 'queued', 'content' => '']);

        app()->call([new GenerateAreviaReply($message->id), 'handle']);

        $this->assertSame('failed', $message->refresh()->status);
        AreviaChat::assertNeverPrompted();
    }

    public function test_knowledge_indexing_skips_embeddings(): void
    {
        Embeddings::fake()->preventStrayEmbeddings();
        $document = new KnowledgeDocument(['title' => 'Manual', 'source' => 'manual.md', 'access_scope' => 'staff']);

        app(KnowledgeIndexer::class)->indexContent($document, "# Manual\n\nContenido del manual.", 'Manual');

        Embeddings::assertNothingGenerated();
    }
}
