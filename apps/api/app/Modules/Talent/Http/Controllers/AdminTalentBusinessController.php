<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Talent\Models\TalentBusinessRecord;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\TalentBusinessService;
use App\Modules\Talent\Services\TalentQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminTalentBusinessController extends Controller
{
    public function __construct(
        private readonly TalentBusinessService $business,
        private readonly TalentQueryService $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'stage' => ['nullable', Rule::in(TalentBusinessRecord::STAGES)],
            'talent_profile_id' => ['nullable', 'string', 'max:26'],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($this->queries->adminBusinessRecords($data, $this->sensitive($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatePayload($request, true);

        $profile = TalentProfile::query()->where('public_id', $data['talent_profile_id'])->first();
        $campusId = $request->attributes->get('campus_database_id');
        if ($profile !== null && is_int($campusId) && (int) $profile->campus_id !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权为该达人创建合作。', 403);
        }

        /** @var AdminUser $admin */
        $admin = $request->user();
        $record = $this->business->create($admin, $data);

        return ApiResponse::success([
            'record' => $this->queries->presentBusinessRecord($record->fresh(), $this->sensitive($request)),
        ], 201);
    }

    public function update(Request $request, TalentBusinessRecord $record): JsonResponse
    {
        $this->assertCampus($request, $record);
        $data = $this->validatePayload($request, false);
        $updated = $this->business->update($record, $data);

        return ApiResponse::success([
            'record' => $this->queries->presentBusinessRecord($updated, $this->sensitive($request)),
        ]);
    }

    public function advance(Request $request, TalentBusinessRecord $record): JsonResponse
    {
        $this->assertCampus($request, $record);
        $data = $request->validate([
            'stage' => ['required', Rule::in(TalentBusinessRecord::STAGES)],
        ]);
        $updated = $this->business->advance($record, $data['stage']);

        return ApiResponse::success([
            'record' => $this->queries->presentBusinessRecord($updated, $this->sensitive($request)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'talent_profile_id' => [$required, 'string', 'max:26'],
            'title' => [$required, 'string', 'max:120'],
            'stage' => ['nullable', Rule::in(TalentBusinessRecord::STAGES)],
            'report_at' => ['nullable', 'date'],
            'report_platform_code' => ['nullable', 'string', 'max:24'],
            'cooperation_start_at' => ['nullable', 'date'],
            'cooperation_end_at' => ['nullable', 'date'],
            'cooperation_platform_codes' => ['nullable', 'array', 'max:10'],
            'cooperation_platform_codes.*' => ['string', 'max:24'],
            'pricing_mode' => ['nullable', Rule::in([TalentBusinessRecord::PRICING_FIXED, TalentBusinessRecord::PRICING_COMMISSION])],
            'price_cents' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'commission_rate_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'settlement_basis_cents' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'bd_wechat' => ['nullable', 'string', 'max:64'],
            'internal_remark' => ['nullable', 'string', 'max:500'],
        ]);
    }

    private function assertCampus(Request $request, TalentBusinessRecord $record): void
    {
        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId) && (int) $record->campus_id !== $campusId) {
            abort(403, '当前账号无权操作该合作记录。');
        }
    }

    private function sensitive(Request $request): bool
    {
        /** @var AdminUser $admin */
        $admin = $request->user();

        return $admin->hasPermission('user.view_sensitive');
    }
}
