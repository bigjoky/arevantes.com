<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\Ai\AreviaConversations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AreviaChatController extends Controller
{
    public function __construct(private AreviaConversations $conversations) {}

    public function show(Request $request): JsonResponse
    {
        $conversation = $this->conversations->for($request->user())
            ?->load(['messages' => fn ($query) => $query->latest('id')->limit(50)]);

        return response()->json(['conversation' => $conversation ? $this->payload($conversation) : null]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($reason = $this->conversations->unavailableReason()) {
            return response()->json(['message' => $reason], 422);
        }
        $data = $request->validate([
            'content' => ['required', 'string', 'max:12000'],
            'page_url' => ['nullable', 'string', 'max:500'],
        ]);
        $sent = $this->conversations->send($request->user(), $data['content'], $data['page_url'] ?? null);
        if (! $sent) {
            return response()->json([
                'message' => __('Arevia is still processing your previous message. Please wait for it to finish.'),
            ], 409);
        }

        return response()->json(['conversation' => $this->payload($sent['reply']->conversation->load('messages'))], 202);
    }

    public function feedback(Request $request, AiMessage $aiMessage): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'in:helpful,unhelpful'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json(['message' => $this->messagePayload($this->conversations->rate($aiMessage, $request->user(), $data['rating'], $data['notes'] ?? null))]);
    }

    private function payload(AiConversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'messages' => $conversation->messages->sortBy('id')->values()->map(fn (AiMessage $message) => $this->messagePayload($message)),
        ];
    }

    private function messagePayload(AiMessage $message): array
    {
        return [
            'id' => $message->id,
            'role' => $message->role,
            'status' => $message->status,
            'content' => $message->content,
            'rating' => $message->rating,
            'context_module' => $message->context_module,
            'sources' => $message->sources ?? [],
            'metrics' => $message->role === 'assistant' ? [
                'automated_score' => $message->automated_score,
                'human_score' => $message->human_score,
                'duration_ms' => $message->duration_ms,
                'cost_micros' => $message->cost_micros,
            ] : null,
            'created_at' => $message->created_at?->toIso8601String(),
            'message' => AreviaConversations::errorMessage($message),
        ];
    }
}
