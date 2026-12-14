<?php

namespace Tests\Feature;

use App\Ai\Agents\AreviaChat;
use App\Exceptions\AutomationBlocked;
use App\Jobs\GenerateAreviaReply;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AreviaStuckRepliesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['automation.approved.arevia' => true]);
        AreviaChat::fake(['Respuesta.']);
        Queue::fake();
        $this->user = User::factory()->create(['role' => 'commercial']);
        $this->actingAs($this->user);
    }

    private function queuedReply(): AiMessage
    {
        $this->postJson(route('arevia.messages.store'), ['content' => 'Hola'])->assertAccepted();

        return AiMessage::where('role', 'assistant')->latest('id')->firstOrFail();
    }

    public function test_a_blocked_job_fails_its_reply_so_the_chat_can_continue(): void
    {
        $reply = $this->queuedReply();
        $job = new GenerateAreviaReply($reply->id);
        $this->travel(20)->minutes();
        try {
            app()->call([$job, 'handle']);
            $this->fail('The expired job should be blocked.');
        } catch (AutomationBlocked $exception) {
            $job->failed($exception);
        }
        $this->assertSame('failed', $reply->refresh()->status);
        $this->postJson(route('arevia.messages.store'), ['content' => 'Otra pregunta'])->assertAccepted();
        AreviaChat::assertNeverPrompted();
    }

    public function test_a_reply_whose_job_never_ran_expires(): void
    {
        $reply = $this->queuedReply();
        $this->postJson(route('arevia.messages.store'), ['content' => 'Otra'])->assertConflict();
        $this->travel(20)->minutes();
        $this->getJson(route('arevia.conversation'))->assertOk()->assertJsonPath('conversation.messages.1.status', 'failed');
        $this->assertSame('failed', $reply->refresh()->status);
        $this->postJson(route('arevia.messages.store'), ['content' => 'Otra'])->assertAccepted();
    }

    public function test_an_interrupted_reply_expires_but_a_running_one_does_not(): void
    {
        $reply = $this->queuedReply();
        $reply->update(['status' => 'processing']);
        $this->travel(7)->minutes();
        $this->postJson(route('arevia.messages.store'), ['content' => 'Otra'])->assertConflict();
        $this->travel(5)->minutes();
        $this->postJson(route('arevia.messages.store'), ['content' => 'Otra'])->assertAccepted();
        $this->assertSame('failed', $reply->refresh()->status);
        $this->assertSame(1, AiConversation::count());
    }
}
