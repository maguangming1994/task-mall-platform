<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Task\Models\TalentPublisherApplication;
use App\Modules\Task\Services\TalentPublisherApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTalentPublisherApplicationController extends Controller
{
    public function __construct(private readonly TalentPublisherApplicationService $applications) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected'],
            'applicant_type' => ['sometimes', 'in:individual,mcn'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $query = TalentPublisherApplication::query()->with(['user', 'reviewer'])->latest('id');
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (isset($data['applicant_type'])) {
            $query->where('applicant_type', $data['applicant_type']);
        }
        $paginator = $query->paginate((int) ($data['page_size'] ?? 20));
        $items = collect($paginator->items())->map(fn (TalentPublisherApplication $application): array => $this->present($application));

        return ApiResponse::success([
            'items' => $items,
            'applicant_types' => collect(TalentPublisherApplication::TYPES)
                ->map(fn (string $type) => ['value' => $type, 'label' => TalentPublisherApplicationService::TYPE_LABELS[$type]])
                ->values()
                ->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function review(Request $request, TalentPublisherApplication $application, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $this->present($application);
        $reviewed = $this->applications->review($admin, $application, $data['decision'] === 'approve', $data['note'] ?? null);
        $after = $this->present($reviewed);
        $audit->record($admin, 'talent_publisher_application.'.$data['decision'], 'talent_publisher_application', $application->public_id, $before, $after, $data['note'] ?? null);

        return ApiResponse::success($after);
    }

    public function depositExemption(Request $request, TalentPublisherApplication $application, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'exempt' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:1', 'max:500'],
        ]);
        $application->loadMissing('user');
        $before = $this->present($application);
        $application->user->update(['talent_publish_deposit_exempt' => $data['exempt']]);
        $application->setRelation('user', $application->user->fresh());
        $after = $this->present($application);
        /** @var AdminUser $admin */ $admin = $request->user();
        $audit->record($admin, 'talent_publisher_application.deposit_exemption', 'talent_publisher_application', $application->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    /** @return array<string, mixed> */
    private function present(TalentPublisherApplication $application): array
    {
        return [
            ...$this->applications->presentApplication($application),
            'user' => [
                'id' => $application->user?->public_id,
                'nickname' => $application->user?->nickname,
            ],
        ];
    }
}
