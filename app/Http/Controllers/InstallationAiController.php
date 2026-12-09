<?php

namespace App\Http\Controllers;

use App\Ai\Agents\InstallationAdvisor;
use App\Ai\Agents\InstallationSnapshot;
use App\Jobs\GenerateInstallationBriefing;
use App\Models\AiAuditLog;
use App\Models\AiGeneration;
use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\User;
use App\Services\Ai\AiActionProposalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstallationAiController extends Controller
{
    public function briefing(Request $request, Installation $installation): JsonResponse
    {
        $mode = $request->validate(['mode' => ['nullable', 'in:quick,operational']])['mode'] ?? 'operational';
        $generation = self::queueBriefing($installation, $request->user(), $mode);
        if (! $generation) {
            return response()->json(['message' => __('The AI provider is not configured.')], 422);
        }

        return response()->json(['generation' => $this->payload($generation)], 202);
    }

    public function status(Installation $installation, AiGeneration $aiGeneration): JsonResponse
    {
        abort_unless($aiGeneration->installation_id === $installation->id, 404);

        return response()->json(['generation' => $this->payload($aiGeneration)]);
    }

    public function createActivities(Request $request, Installation $installation, AiGeneration $aiGeneration, AiActionProposalService $actionProposals): JsonResponse
    {
        abort_unless($aiGeneration->installation_id === $installation->id, 404);
        abort_unless($aiGeneration->status === 'completed', 422);
        if (! $request->boolean('confirmed')) {
            return response()->json(['message' => __('Human confirmation is required before Arevia can modify CRM data.')], 422);
        }

        $validated = $request->validate([
            'proposal_uuids' => ['required', 'array', 'min:1', 'max:10'],
            'proposal_uuids.*' => ['required', 'uuid', 'distinct'],
        ]);
        $created = $actionProposals->execute($aiGeneration, $request->user(), $validated['proposal_uuids']);

        AiAuditLog::create([
            'user_id' => $request->user()->id,
            'event' => 'action_confirmed',
            'context_module' => 'installations',
            'sources' => $aiGeneration->sources,
            'response' => $aiGeneration->raw_response,
            'action' => 'create_crm_activities',
            'confirmed_at' => now(),
            'metadata' => [
                'generation_uuid' => $aiGeneration->uuid,
                'installation_id' => $installation->id,
                'proposal_uuids' => $validated['proposal_uuids'],
                'created_ids' => $created->pluck('id')->all(),
            ],
        ]);

        return response()->json([
            'created' => $created->map(fn (CrmActivity $activity) => [
                'id' => $activity->id,
                'title' => $activity->title,
                'type' => $activity->type,
                'priority' => $activity->priority,
                'due_at' => $activity->due_at?->toIso8601String(),
            ]),
        ], 201);
    }

    public static function payload(?AiGeneration $generation): ?array
    {
        if (! $generation) {
            return null;
        }

        return [
            'uuid' => $generation->uuid,
            'status' => $generation->status,
            'mode' => $generation->mode,
            'result' => $generation->structured_response,
            'sources' => collect($generation->sources ?? [])->map(fn (array $source) => [
                'title' => $source['title'], 'version' => $source['version'], 'score' => $source['score'],
                'excerpt' => $source['excerpt'] ?? mb_substr(trim(preg_replace('/\s+/u', ' ', $source['content'] ?? '')), 0, 360),
                'url' => isset($source['document_id']) ? route('arevia.sources.show', [$source['document_id'], $source['version']]) : null,
            ])->all(),
            'model' => $generation->model,
            'duration_ms' => $generation->duration_ms,
            'action_proposals' => $generation->actionProposals()->orderBy('id')->get()->map(fn ($proposal) => [
                'uuid' => $proposal->uuid,
                'action' => $proposal->action,
                'status' => $proposal->status,
                'payload' => $proposal->payload,
                'executed_at' => $proposal->executed_at?->toIso8601String(),
            ])->all(),
            'message' => $generation->status === 'failed'
                ? (str_contains((string) $generation->error, 'timed out')
                    ? __('Arevia needed more time than expected. Please try the quick summary or run the operational plan again.')
                    : __('The AI briefing could not be generated right now.'))
                : null,
        ];
    }

    /**
     * Encola un resumen de la instalación; null si el proveedor de IA no está configurado.
     */
    public static function queueBriefing(Installation $installation, User $user, string $mode): ?AiGeneration
    {
        if (! InstallationAdvisor::isFaked() && ! InstallationSnapshot::isFaked() && ! self::providerIsConfigured()) {
            return null;
        }

        $generation = $installation->aiGenerations()->create([
            'user_id' => $user->id,
            'status' => 'queued',
            'mode' => $mode,
            'prompt_version' => $mode === 'quick' ? 'installation-snapshot-v1' : 'installation-operational-v1',
        ]);
        GenerateInstallationBriefing::dispatch($generation->id);

        return $generation->refresh();
    }

    private static function providerIsConfigured(): bool
    {
        $configuration = config('ai.providers.'.config('ai.default'), []);

        return ($configuration['driver'] ?? null) === 'ollama'
            ? filled($configuration['url'] ?? null)
            : filled($configuration['key'] ?? null);
    }
}
