<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Talent\Models\TalentApplication;
use App\Modules\Talent\Services\TalentApplicationService;
use App\Modules\Talent\Services\TalentQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminTalentApplicationController extends Controller
{
    public function __construct(
        private readonly TalentApplicationService $applications,
        private readonly TalentQueryService $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'withdrawn'])],
            'platform_code' => ['nullable', 'string', 'max:24'],
            'type_code' => ['nullable', 'string', 'max:24'],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($this->queries->adminApplications($data, $this->sensitive($request)));
    }

    public function review(Request $request, TalentApplication $application, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId) && (int) $application->campus_id !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权审核该学校的申请。', 403);
        }

        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $this->applications->present($application, $this->sensitive($request));
        $reviewed = $this->applications->review($admin, $application, $data['decision'], $data['remark'] ?? null);
        $after = $this->applications->present($reviewed, $this->sensitive($request));
        $audit->record(
            $admin,
            'talent_application.'.$data['decision'],
            'talent_application',
            $application->public_id,
            $before,
            $after,
            $data['remark'] ?? null,
        );

        return ApiResponse::success(['application' => $after]);
    }

    private function sensitive(Request $request): bool
    {
        /** @var AdminUser $admin */
        $admin = $request->user();

        return $admin->hasPermission('user.view_sensitive');
    }
}
