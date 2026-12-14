<?php

namespace App\Services\Ai;

use App\Ai\Agents\AreviaChat;
use App\Jobs\GenerateAreviaReply;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Conversación con Arevia. La web y el móvil comparten hilo y reglas. */
class AreviaConversations
{
    public function for(User $user): ?AiConversation
    {
        $conversation = AiConversation::where('user_id', $user->id)->first();
        if ($conversation) {
            $this->expireStuckReplies($conversation);
        }

        return $conversation;
    }

    /** Motivo que puede leer el usuario, o null si Arevia puede responder. */
    public function unavailableReason(): ?string
    {
        if (! config('automation.approved.arevia', false)) {
            return __('Arevia is temporarily unavailable. Contact an administrator.');
        }

        return AreviaChat::isFaked() || $this->providerIsConfigured() ? null : __('The AI provider is not configured.');
    }

    public function isPending(AiConversation $conversation): bool
    {
        return $conversation->messages()->where('role', 'assistant')->whereIn('status', ['queued', 'processing'])->exists();
    }

    /**
     * @param  array{type: string, id: int, label: string}|null  $context
     * @return array{question: AiMessage, reply: AiMessage}|null null si la respuesta anterior sigue en curso
     */
    public function send(User $user, string $content, ?string $pageUrl = null, string $channel = 'web', ?array $context = null): ?array
    {
        $conversation = AiConversation::firstOrCreate(['user_id' => $user->id], ['last_message_at' => now()]);
        $sent = DB::transaction(function () use ($conversation, $content, $pageUrl, $channel, $context): ?array {
            AiConversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $this->expireStuckReplies($conversation);
            if ($this->isPending($conversation)) {
                return null;
            }
            $module = AreviaContext::module($pageUrl, $content);
            $question = $conversation->messages()->create([
                'role' => 'user', 'status' => 'completed', 'content' => trim($content), 'page_url' => $pageUrl, 'context_module' => $module,
                'channel' => $channel, 'context_type' => $context['type'] ?? null, 'context_id' => $context['id'] ?? null, 'context_label' => $context['label'] ?? null,
            ]);
            $reply = $conversation->messages()->create(['role' => 'assistant', 'status' => 'queued', 'context_module' => $module, 'channel' => $channel]);
            $conversation->update(['last_message_at' => now()]);

            return compact('question', 'reply');
        });
        if ($sent) {
            GenerateAreviaReply::dispatch($sent['reply']->id);
            $sent['reply']->refresh();
        }

        return $sent;
    }

    public function rate(AiMessage $message, User $user, string $rating, ?string $notes): AiMessage
    {
        abort_unless($message->conversation()->where('user_id', $user->id)->exists(), 404);
        abort_unless($message->role === 'assistant' && $message->status === 'completed', 422);
        $message->update([
            'rating' => $rating,
            'feedback_notes' => $notes,
            'human_score' => $rating === 'helpful' ? 100 : 25,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
        ]);

        return $message;
    }

    public static function errorMessage(AiMessage $message): ?string
    {
        return $message->status === 'failed'
            ? (str_contains((string) $message->error, 'timed out') ? __('Arevia needed more time than expected. Please try again.') : __('Arevia could not answer right now.'))
            : null;
    }

    /**
     * Una respuesta cuyo trabajo ya no puede ejecutarse (caducado) o quedó interrumpido se da por
     * fallida para no bloquear el chat. No se reintenta: el usuario puede volver a preguntar.
     */
    public function expireStuckReplies(AiConversation $conversation): void
    {
        $stuck = fn (string $status, string $column, int $seconds) => $conversation->messages()->where('role', 'assistant')
            ->where('status', $status)->where($column, '<', now()->subSeconds($seconds))
            ->update(['status' => 'failed', 'error' => 'Expired without an answer.']);
        $stuck('queued', 'created_at', (int) config('automation.max_age_seconds.arevia', 900) + 30);
        $stuck('processing', 'updated_at', GenerateAreviaReply::TIMEOUT + 120);
    }

    private function providerIsConfigured(): bool
    {
        $configuration = config('ai.providers.'.config('ai.default'), []);

        return ($configuration['driver'] ?? null) === 'ollama'
            ? filled($configuration['url'] ?? null)
            : filled($configuration['key'] ?? null);
    }
}
