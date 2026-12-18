<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\AiMessage;
use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\KnowledgeDocument;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ai\AreviaConversations;
use App\Services\Ai\KnowledgeAccess;
use App\Services\Mobile\CommercialAccess;
use App\Services\Mobile\CustomerContact;
use App\Services\Mobile\MobileInstallationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Chat con Arevia desde la app. Solo responde: no ejecuta cambios en el CRM. */
class AreviaController extends Controller
{
    private const PAGE_SIZE = 50;

    private const PAGES = ['installation' => '/installations/', 'work_order' => '/work-orders/', 'activity' => '/operations/activities/', 'customer' => '/people/', 'opportunity' => '/opportunities/'];

    public function __construct(private AreviaConversations $conversations) {}

    public function index(Request $request): JsonResponse
    {
        $beforeId = $request->validate(['before_id' => ['nullable', 'integer', 'min:1']])['before_id'] ?? null;
        $conversation = $this->conversations->for($request->user());
        $messages = $conversation
            ? $conversation->messages()->when($beforeId, fn ($query) => $query->where('id', '<', $beforeId))->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get()
            : collect();
        $reason = $this->conversations->unavailableReason();

        return response()->json(['data' => [
            'available' => $reason === null,
            'unavailable_reason' => $reason,
            'pending' => $conversation !== null && $this->conversations->isPending($conversation),
            'has_more' => $messages->count() > self::PAGE_SIZE,
            'messages' => $messages->take(self::PAGE_SIZE)->reverse()->values()->map(fn (AiMessage $message) => $this->present($message))->all(),
        ]]);
    }

    public function show(Request $request, AiMessage $message): JsonResponse
    {
        abort_unless($message->conversation()->where('user_id', $request->user()->id)->exists(), 404);
        $this->conversations->expireStuckReplies($message->conversation);

        return response()->json(['data' => $this->present($message->refresh())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'content' => ['required', 'string', 'max:12000'],
            'context' => ['nullable', 'array'],
            'context.type' => ['required_with:context', Rule::in(array_keys(self::PAGES))],
            'context.id' => ['required_with:context', 'integer', 'min:1'],
        ]);
        if ($reason = $this->conversations->unavailableReason()) {
            return response()->json(['message' => $reason], 422);
        }
        $context = filled($data['context'] ?? null) ? $this->context($request->user(), $data['context']['type'], (int) $data['context']['id']) : null;
        $sent = $this->conversations->send($request->user(), $data['content'], $context ? self::PAGES[$context['type']].$context['id'] : null, 'mobile', $context);
        if (! $sent) {
            return response()->json(['message' => __('Arevia is still processing your previous message. Please wait for it to finish.')], 409);
        }

        return response()->json(['data' => array_map($this->present(...), $sent)], 202);
    }

    public function feedback(Request $request, AiMessage $message): JsonResponse
    {
        $data = $request->validate(['rating' => ['required', 'in:helpful,unhelpful'], 'notes' => ['nullable', 'string', 'max:2000']]);

        return response()->json(['data' => $this->present($this->conversations->rate($message, $request->user(), $data['rating'], $data['notes'] ?? null))]);
    }

    public function source(Request $request, KnowledgeDocument $document, int $version, KnowledgeAccess $access): JsonResponse
    {
        abort_unless($access->allows($request->user(), $document), 404);
        $snapshot = $document->versions()->where('version', $version)->firstOrFail();

        return response()->json(['data' => ['document_id' => $document->id, 'title' => $document->title, 'version' => $version, 'content' => $snapshot->content]]);
    }

    /**
     * Las mismas reglas de acceso que el resto de la API móvil. 403 también si no existe.
     *
     * @return array{type: string, id: int, label: string}
     */
    private function context(User $user, string $type, int $id): array
    {
        $record = match ($type) {
            'installation' => Gate::forUser($user)->allows('view-installations') ? app(MobileInstallationAccess::class)->visible($user)->find($id) : null,
            'work_order' => MobileInstallationAccess::withConfirmedSchedule(WorkOrder::query())
                ->when($user->hasRole('technician'), fn ($query) => $query->where('assigned_user_id', $user->id))->find($id),
            'activity' => CrmActivity::where('assigned_user_id', $user->id)->find($id),
            'customer' => Gate::forUser($user)->allows('manage-customers') ? app(CommercialAccess::class)->customers($user)->find($id) : null,
            'opportunity' => Gate::forUser($user)->allows('manage-customers')
                ? Opportunity::when(! $user->hasRole('admin'), fn ($query) => $query->where('owner_user_id', $user->id))->find($id) : null,
        };
        abort_unless($record, 403);
        $label = match (true) {
            $record instanceof Installation => $record->project_reference ?: $record->site_name ?: '#'.$record->id,
            $record instanceof WorkOrder => $record->number.' · '.$record->title,
            $record instanceof Person => CustomerContact::for($record)['customer_name'] ?: '#'.$record->id,
            default => $record->title,
        };

        return ['type' => $type, 'id' => $id, 'label' => Str::limit($label, 250, '')];
    }

    /** @return array<string, mixed> */
    private function present(AiMessage $message): array
    {
        return [
            'id' => $message->id,
            'role' => $message->role,
            'status' => $message->status,
            'content' => $message->content,
            'error_message' => AreviaConversations::errorMessage($message),
            'rating' => $message->rating,
            'context' => $message->context_type ? ['type' => $message->context_type, 'id' => $message->context_id, 'label' => $message->context_label] : null,
            'sources' => collect($message->sources ?? [])->values()->map(function (array $source, int $index): array {
                $documentId = preg_match('#/arevia/sources/(\d+)/versions/#', (string) ($source['url'] ?? ''), $match) ? (int) $match[1] : null;

                return [
                    'marker' => 'S'.($index + 1),
                    'title' => $source['title'] ?? '',
                    'version' => $source['version'] ?? null,
                    'excerpt' => $source['excerpt'] ?? null,
                    'document_id' => $documentId,
                    'external_url' => $documentId ? null : ($source['url'] ?? null),
                ];
            })->all(),
            'created_at' => $message->created_at->toIso8601String(),
        ];
    }
}
