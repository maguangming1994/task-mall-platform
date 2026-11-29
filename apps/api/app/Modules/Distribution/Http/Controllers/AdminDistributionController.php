<?php

namespace App\Modules\Distribution\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Http\Middleware\RequirePlatformAdmin;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\Distribution\Models\DistributionApplication;
use App\Modules\Distribution\Models\DistributionCommission;
use App\Modules\Distribution\Models\DistributionDistributor;
use App\Modules\Distribution\Services\DistributionDistributorService;
use App\Modules\Distribution\Services\DistributionQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDistributionController extends Controller
{
    public function index(Request $request, DistributionQueryService $service): JsonResponse
    {
        $filters = $request->validate([
            'level' => ['sometimes', 'nullable', 'in:1,2'],
            'status' => ['sometimes', 'nullable', 'in:settled,partially_reversed,reversed'],
            'product_type' => ['sometimes', 'nullable', 'in:platform,store'],
            'order_no' => ['sometimes', 'nullable', 'string', 'max:64'],
            'beneficiary' => ['sometimes', 'nullable', 'string', 'max:80'],
            'campus_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'unrecovered' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $campusId = $this->campusId($request, $filters['campus_id'] ?? null);

        return ApiResponse::success($service->adminList($filters, $campusId));
    }

    public function show(Request $request, DistributionCommission $commission, DistributionQueryService $service): JsonResponse
    {
        $campusId = $this->campusId($request, null);
        if ($campusId !== null) {
            abort_unless((int) $commission->order()->withoutGlobalScope('campus_context')->value('campus_id') === $campusId, 404);
        }

        return ApiResponse::success($service->detail($commission));
    }

    public function distributors(Request $request, DistributionQueryService $service): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:active,disabled,expired'],
            'level_code' => ['sometimes', 'nullable', 'string', 'max:16'],
            'keyword' => ['sometimes', 'nullable', 'string', 'max:80'],
            'campus_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($service->adminDistributors($filters, $this->campusId($request, $filters['campus_id'] ?? null)));
    }

    public function distributor(Request $request, DistributionDistributor $distributor, DistributionQueryService $service): JsonResponse
    {
        $this->assertVisible($request, $distributor);

        return ApiResponse::success($service->adminDistributorDetail($distributor));
    }

    public function downline(Request $request, DistributionDistributor $distributor, DistributionQueryService $service): JsonResponse
    {
        $this->assertVisible($request, $distributor);

        return ApiResponse::success(['items' => $service->adminDistributorDetail($distributor)['downline']]);
    }

    public function updateDistributor(
        Request $request,
        DistributionDistributor $distributor,
        DistributionDistributorService $service,
        AuditLogger $audit,
    ): JsonResponse {
        $this->assertVisible($request, $distributor);
        $data = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:active,disabled'],
            'level_code' => ['sometimes', 'nullable', 'string', 'max:16'],
            'parent_user_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $this->presentSnapshot($distributor);

        if (array_key_exists('parent_user_id', $data)) {
            $parentUserId = $data['parent_user_id'] === null
                ? null
                : User::query()->withoutGlobalScopes()->where('public_id', $data['parent_user_id'])->value('id');
            $service->updateParent($distributor, $parentUserId === null ? null : (int) $parentUserId);
        }
        if (! empty($data['level_code'])) {
            $service->updateLevel($distributor, $data['level_code']);
        }
        if (($data['status'] ?? null) === 'disabled') {
            $service->disable($distributor);
        } elseif (($data['status'] ?? null) === 'active') {
            $service->enable($distributor);
        }

        $after = $this->presentSnapshot($distributor->refresh());
        $audit->record($admin, 'distribution.distributor.update', 'distribution_distributor', $distributor->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after, 200, '分销员已更新。');
    }

    public function applications(Request $request, DistributionQueryService $service): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:pending,approved,rejected'],
            'keyword' => ['sometimes', 'nullable', 'string', 'max:80'],
            'campus_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($service->adminApplications($filters, $this->campusId($request, $filters['campus_id'] ?? null)));
    }

    public function reviewApplication(
        Request $request,
        DistributionApplication $application,
        DistributionDistributorService $service,
        AuditLogger $audit,
    ): JsonResponse {
        if (is_int($request->attributes->get('campus_database_id')) && RequirePlatformAdmin::isCampusAgent($request->user())) {
            abort_unless((int) $application->campus_id === (int) $request->attributes->get('campus_database_id'), 404);
        }
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'remark' => ['required_if:decision,reject', 'nullable', 'string', 'min:4', 'max:500'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        abort_unless($application->status === DistributionApplication::STATUS_PENDING, 409, '该申请已处理。');
        /** @var AdminUser $admin */
        $admin = $request->user();
        if ($data['decision'] === 'approve') {
            $service->approve($application, $admin);
        } else {
            $service->reject($application, $admin, (string) $data['remark']);
        }
        $audit->record(
            $admin,
            'distribution.application.review',
            'distribution_application',
            $application->public_id,
            null,
            ['decision' => $data['decision'], 'remark' => $data['remark'] ?? null],
            $data['reason'],
        );

        return ApiResponse::success([
            'application' => ['id' => $application->public_id, 'status' => $application->refresh()->status],
        ], 200, $data['decision'] === 'approve' ? '已通过申请。' : '已驳回申请。');
    }

    /** @return array<string, mixed> */
    private function presentSnapshot(DistributionDistributor $distributor): array
    {
        return [
            'status' => $distributor->status,
            'level_code' => $distributor->level_code,
            'parent_user_id' => $distributor->parent_user_id,
            'expires_at' => $distributor->expires_at?->toIso8601String(),
        ];
    }

    private function assertVisible(Request $request, DistributionDistributor $distributor): void
    {
        $campusId = $this->campusId($request, null);
        if ($campusId !== null) {
            abort_unless((int) $distributor->campus_id === $campusId, 404);
        }
    }

    private function campusId(Request $request, ?string $requestedCampus): ?int
    {
        $contextCampus = $request->attributes->get('campus_database_id');
        if (is_int($contextCampus) && RequirePlatformAdmin::isCampusAgent($request->user())) {
            return $contextCampus;
        }
        if ($requestedCampus) {
            return Campus::query()->where('public_id', $requestedCampus)->value('id');
        }

        return null;
    }
}
