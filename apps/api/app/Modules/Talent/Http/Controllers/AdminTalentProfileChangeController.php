<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Talent\Models\TalentProfileChangeRequest;
use App\Modules\Talent\Services\TalentProfileChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTalentProfileChangeController extends Controller
{
    public function __construct(private readonly TalentProfileChangeService $changes) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected,withdrawn'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $query = TalentProfileChangeRequest::query()
            ->with(['user', 'profile', 'reviewer'])
            ->latest('id');
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }
        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId)) {
            $query->where('campus_id', $campusId);
        }
        $paginator = $query->paginate((int) ($data['page_size'] ?? 20));
        $items = collect($paginator->items())->map(fn (TalentProfileChangeRequest $item): array => [
            ...$this->changes->present($item),
            'talent' => [
                'id' => $item->profile?->public_id,
                'display_name' => $item->profile?->display_name,
            ],
            'user' => [
                'id' => $item->user?->public_id,
                'nickname' => $item->user?->nickname,
            ],
        ]);

        return ApiResponse::success([
            'items' => $items,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function review(Request $request, TalentProfileChangeRequest $changeRequest): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId) && (int) $changeRequest->campus_id !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权审核该达人的资料变更。', 403);
        }
        $reviewed = $this->changes->review(
            $request->user(),
            $changeRequest,
            $data['decision'] === 'approve',
            $data['note'] ?? null,
        );

        return ApiResponse::success([
            ...$this->changes->present($reviewed),
            'talent' => [
                'id' => $reviewed->profile?->public_id,
                'display_name' => $reviewed->profile?->display_name,
            ],
        ]);
    }
}
