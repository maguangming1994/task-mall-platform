<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\TalentDictionaryService;
use App\Modules\Talent\Services\TalentLevelService;
use App\Modules\Talent\Services\TalentProfileAdminService;
use App\Modules\Talent\Services\TalentQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminTalentProfileController extends Controller
{
    public function __construct(
        private readonly TalentQueryService $queries,
        private readonly TalentDictionaryService $dictionary,
        private readonly TalentProfileAdminService $admin,
        private readonly TalentLevelService $levels,
    ) {}

    public function meta(): JsonResponse
    {
        return ApiResponse::success([
            'platforms' => $this->dictionary->platforms(),
            'types' => $this->dictionary->types(),
            'task_categories' => $this->dictionary->taskCategories(),
            'levels' => $this->levels->levelsPayload(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([TalentProfile::STATUS_ACTIVE, TalentProfile::STATUS_SUSPENDED])],
            'platform_code' => ['nullable', 'string', 'max:24'],
            'type_code' => ['nullable', 'string', 'max:24'],
            'min_followers' => ['nullable', 'integer', 'min:0'],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($this->queries->adminProfiles($data, $this->sensitive($request)));
    }

    public function show(Request $request, TalentProfile $profile): JsonResponse
    {
        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId) && (int) $profile->campus_id !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权查看该达人。', 403);
        }

        return ApiResponse::success([
            'profile' => $this->queries->presentProfile($profile, $this->sensitive($request)),
        ]);
    }

    public function status(Request $request, TalentProfile $profile): JsonResponse
    {
        if ($request->has('operation')) {
            $campus = $request->attributes->get('campus_database_id');
            abort_if($campus !== null && (int) $campus !== (int) $profile->campus_id, 403);
            $input = $request->validate([
                'operation' => ['required', Rule::in(['renew', 'invalidate', 'reauthorize', 'terminate'])],
                'expires_at' => ['required_if:operation,renew', 'nullable', 'date_format:Y-m-d H:i', 'after:now'],
                'reason' => ['required', 'string', 'max:500'],
            ]);
            $updated = $this->admin->lifecycle($request->user(), $profile, $input);

            return ApiResponse::success(['profile' => $this->queries->presentProfile($updated, $this->sensitive($request))]);
        }
        $data = $request->validate([
            'status' => ['required', Rule::in([TalentProfile::STATUS_ACTIVE, TalentProfile::STATUS_SUSPENDED])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId) && (int) $profile->campus_id !== $campusId) {
            return ApiResponse::error('CAMPUS_SCOPE_DENIED', '当前账号无权操作该达人。', 403);
        }

        $updated = $this->admin->changeStatus($request->user(), $profile, $data['status'], $data['reason'] ?? null);

        return ApiResponse::success([
            'profile' => $this->queries->presentProfile($updated, $this->sensitive($request)),
        ]);
    }

    public function report(Request $request): JsonResponse
    {
        return ApiResponse::success($this->queries->report());
    }

    public function export(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([TalentProfile::STATUS_ACTIVE, TalentProfile::STATUS_SUSPENDED])],
            'platform_code' => ['nullable', 'string', 'max:24'],
            'type_code' => ['nullable', 'string', 'max:24'],
            'min_followers' => ['nullable', 'integer', 'min:0'],
            'keyword' => ['nullable', 'string', 'max:60'],
        ]);
        $rows = $this->queries->exportRows($data, $this->sensitive($request));

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['达人昵称', '性别', '主营平台', '达人类型', '粉丝数', '点赞数', '收藏数', '微信', '手机号', '状态', '入驻时间', '平台账号数']);
            foreach ($rows as $row) {
                fputcsv($output, $row);
            }
            fclose($output);
        }, 'talent-profiles-'.now()->format('YmdHis').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function sensitive(Request $request): bool
    {
        /** @var AdminUser $admin */
        $admin = $request->user();

        return $admin->hasPermission('user.view_sensitive');
    }
}
