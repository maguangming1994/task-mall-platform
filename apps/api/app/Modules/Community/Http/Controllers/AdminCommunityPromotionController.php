<?php

namespace App\Modules\Community\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Community\Models\CommunityAdCampaign;
use App\Modules\Community\Models\CommunityAdPackage;
use App\Modules\Community\Models\CommunityPostPin;
use App\Modules\Community\Services\CommunityPromotionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCommunityPromotionController extends Controller
{
    public function __construct(private readonly CommunityPromotionService $promotions) {}

    public function packages(Request $request): JsonResponse
    {
        $data = $request->validate(['scene' => ['nullable', Rule::in(array_keys(CommunityAdPackage::SCENES))]]);
        $query = CommunityAdPackage::query()->orderBy('scene')->orderBy('sort_order')->orderBy('days');
        if (isset($data['scene'])) {
            $query->where('scene', $data['scene']);
        }

        return ApiResponse::success(['items' => $query->get()->map(fn (CommunityAdPackage $package): array => [
            'id' => $package->public_id,
            'scene' => $package->scene,
            'scene_label' => CommunityAdPackage::SCENES[$package->scene] ?? $package->scene,
            'name' => $package->name,
            'days' => $package->days,
            'price_cents' => $package->price_cents,
            'enabled' => $package->enabled,
            'sort_order' => $package->sort_order,
        ])->all()]);
    }

    public function storePackage(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $this->validatePackage($request);
        $package = CommunityAdPackage::query()->create($data);
        $audit->record($request->user(), 'community.package.create', 'community_ad_package', $package->public_id, null, $data);

        return ApiResponse::success(['package' => $this->presentPackage($package)], 201);
    }

    public function updatePackage(Request $request, CommunityAdPackage $package, AuditLogger $audit): JsonResponse
    {
        $data = $this->validatePackage($request);
        $before = $this->presentPackage($package);
        $package->update($data);
        $audit->record($request->user(), 'community.package.update', 'community_ad_package', $package->public_id, $before, $this->presentPackage($package->fresh()));

        return ApiResponse::success(['package' => $this->presentPackage($package->fresh())]);
    }

    public function destroyPackage(Request $request, CommunityAdPackage $package, AuditLogger $audit): JsonResponse
    {
        $before = $this->presentPackage($package);
        $package->update(['enabled' => false]);
        $audit->record($request->user(), 'community.package.disable', 'community_ad_package', $package->public_id, $before, $this->presentPackage($package->fresh()));

        return ApiResponse::success(['package' => $this->presentPackage($package->fresh())]);
    }

    public function pins(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(CommunityPostPin::STATUSES)],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);
        $query = CommunityPostPin::query()->when(isset($data['status']), fn ($query) => $query->where('status', $data['status']))->latest();
        $total = $query->count();

        return ApiResponse::success([
            'items' => $query->forPage($page, $size)->get()->map(fn (CommunityPostPin $pin): array => $pin->toApiArray()),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ]);
    }

    public function reviewPin(Request $request, CommunityPostPin $pin, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $before = $pin->toApiArray();
        $updated = $this->promotions->reviewPin($actor, $pin, $data['decision'] === 'approve', (string) ($data['note'] ?? ''));
        $audit->record($actor, 'community.pin.'.$data['decision'], 'community_post_pin', $pin->public_id, $before, $updated->toApiArray());

        return ApiResponse::success(['pin' => $updated->toApiArray()]);
    }

    public function campaigns(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(CommunityAdCampaign::STATUSES)],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);
        $query = CommunityAdCampaign::query()->when(isset($data['status']), fn ($query) => $query->where('status', $data['status']))->latest();
        $total = $query->count();

        return ApiResponse::success([
            'items' => $query->forPage($page, $size)->get()->map(fn (CommunityAdCampaign $campaign): array => $campaign->toApiArray()),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ]);
    }

    public function reviewCampaign(Request $request, CommunityAdCampaign $campaign, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $before = $campaign->toApiArray();
        $updated = $this->promotions->reviewCampaign($actor, $campaign, $data['decision'] === 'approve', (string) ($data['note'] ?? ''));
        $audit->record($actor, 'community.campaign.'.$data['decision'], 'community_ad_campaign', $campaign->public_id, $before, $updated->toApiArray());

        return ApiResponse::success(['campaign' => $updated->toApiArray()]);
    }

    /** @return array<string, mixed> */
    private function validatePackage(Request $request): array
    {
        return $request->validate([
            'scene' => ['required', Rule::in(array_keys(CommunityAdPackage::SCENES))],
            'name' => ['required', 'string', 'max:60'],
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'price_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'enabled' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);
    }

    /** @return array<string, mixed> */
    private function presentPackage(CommunityAdPackage $package): array
    {
        return [
            'id' => $package->public_id,
            'scene' => $package->scene,
            'scene_label' => CommunityAdPackage::SCENES[$package->scene] ?? $package->scene,
            'name' => $package->name,
            'days' => $package->days,
            'price_cents' => $package->price_cents,
            'enabled' => $package->enabled,
            'sort_order' => $package->sort_order,
        ];
    }
}
