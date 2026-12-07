<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Talent\Models\TalentBusinessRecord;
use App\Modules\Talent\Models\TalentSettlement;
use App\Modules\Talent\Services\TalentSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminTalentSettlementController extends Controller
{
    public function __construct(private readonly TalentSettlementService $settlements) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([
                TalentSettlement::STATUS_PENDING,
                TalentSettlement::STATUS_APPROVED,
                TalentSettlement::STATUS_CREDITED,
                TalentSettlement::STATUS_REJECTED,
                TalentSettlement::STATUS_CANCELLED,
            ])],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($this->settlements->adminList($data));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'business_record_id' => ['required', 'string', 'max:26'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $record = TalentBusinessRecord::query()->where('public_id', $data['business_record_id'])->firstOrFail();

        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId) && (int) $record->campus_id !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权为该合作创建结算。', 403);
        }

        /** @var AdminUser $admin */
        $admin = $request->user();
        $settlement = $this->settlements->create($admin, $record, $data);

        return ApiResponse::success([
            'settlement' => $this->settlements->present($settlement),
        ], 201);
    }

    public function confirm(Request $request, TalentSettlement $settlement): JsonResponse
    {
        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId) && (int) $settlement->campus_id !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权操作该结算单。', 403);
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject', 'credit'])],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user();
        $updated = $this->settlements->decide($admin, $settlement, $data['action'], $data['remark'] ?? null);

        return ApiResponse::success([
            'settlement' => $this->settlements->present($updated),
        ]);
    }
}
