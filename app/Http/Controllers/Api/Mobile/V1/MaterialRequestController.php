<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestLine;
use App\Services\Inventory\MaterialRequestPresenter;
use App\Services\Inventory\MaterialRequestRules;
use App\Services\Inventory\MaterialRequests;
use App\Services\Mobile\MobileWorkContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Solicitudes de material. Cada uno ve las suyas; quien las aprueba, todas. */
class MaterialRequestController extends Controller
{
    public function __construct(private MaterialRequests $requests) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['nullable', Rule::in(['own', 'all'])],
            'status' => ['nullable', Rule::in(MaterialRequest::STATUSES)],
            'cursor' => ['nullable', 'string', 'max:2048'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $all = ($data['scope'] ?? 'own') === 'all';
        if ($all) {
            Gate::authorize('review-material-requests');
        }
        $page = MaterialRequest::with(MaterialRequestPresenter::RELATIONS)
            ->when(! $all, fn ($query) => $query->where('user_id', $request->user()->id))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate($data['limit'] ?? 30, ['*'], 'cursor', $data['cursor'] ?? null);

        return response()->json([
            'data' => collect($page->items())->map(fn (MaterialRequest $item) => MaterialRequestPresenter::present($item, $request->user()))->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
            'can_review' => Gate::allows('review-material-requests'),
        ]);
    }

    public function show(Request $request, MaterialRequest $materialRequest): JsonResponse
    {
        abort_unless($materialRequest->user_id === $request->user()->id || Gate::allows('review-material-requests'), 404);

        return $this->respond($request, $materialRequest);
    }

    public function store(Request $request, MobileWorkContext $context): JsonResponse
    {
        $data = MaterialRequestRules::create($request);
        $user = $request->user();
        $data = $context->resolve($user, $data);
        $lines = $data['lines'];
        unset($data['lines']);

        return $this->respond($request, $this->requests->create($user, $data, $lines), 201);
    }

    public function cancel(Request $request, MaterialRequest $materialRequest): JsonResponse
    {
        abort_unless($materialRequest->user_id === $request->user()->id, 404);

        return $this->respond($request, $this->requests->cancel($materialRequest));
    }

    public function cancelLine(Request $request, MaterialRequest $materialRequest, MaterialRequestLine $line): JsonResponse
    {
        abort_unless($materialRequest->user_id === $request->user()->id && $line->material_request_id === $materialRequest->id, 404);

        return $this->respond($request, $this->requests->cancelLine($materialRequest, $line));
    }

    public function approve(Request $request, MaterialRequest $materialRequest): JsonResponse
    {
        $data = MaterialRequestRules::approve($request);

        return $this->respond($request, $this->requests->approve($materialRequest, $request->user(), $data['lines'], $data['decision_notes'] ?? null));
    }

    public function reject(Request $request, MaterialRequest $materialRequest): JsonResponse
    {
        return $this->respond($request, $this->requests->reject($materialRequest, $request->user(), MaterialRequestRules::reject($request)));
    }

    private function respond(Request $request, MaterialRequest $materialRequest, int $status = 200): JsonResponse
    {
        return response()->json(['data' => MaterialRequestPresenter::present($materialRequest->fresh(), $request->user())], $status);
    }
}
