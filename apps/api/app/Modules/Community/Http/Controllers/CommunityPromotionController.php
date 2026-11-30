<?php

namespace App\Modules\Community\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Community\Models\CommunityAdCampaign;
use App\Modules\Community\Models\CommunityAdPackage;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostPin;
use App\Modules\Community\Services\CommunityPromotionService;
use App\Modules\Payment\Services\PaymentCapabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommunityPromotionController extends Controller
{
    public function __construct(
        private readonly CommunityPromotionService $promotions,
        private readonly PaymentCapabilityService $capabilities,
    ) {}

    public function packages(Request $request): JsonResponse
    {
        $data = $request->validate(['scene' => ['required', Rule::in(array_keys(CommunityAdPackage::SCENES))]]);
        $platform = $this->platform($request);

        return ApiResponse::success([
            'scene' => $data['scene'],
            'items' => $this->promotions->packages($data['scene'])->map(fn (CommunityAdPackage $package): array => [
                'id' => $package->public_id,
                'name' => $package->name,
                'days' => $package->days,
                'price_cents' => $package->price_cents,
            ])->all(),
            'payment' => $this->capabilities->forPlatform($platform),
        ]);
    }

    public function pinPost(Request $request, CommunityPost $post): JsonResponse
    {
        $data = $request->validate([
            'package_id' => ['required', 'string', 'max:26'],
            'payment_method' => ['required', Rule::in(['wallet', 'wechat', 'saobei'])],
        ]);
        $package = $this->promotions->packageFor($data['package_id'], 'post_pin');
        $result = $this->promotions->createPin(
            $request->user(),
            $post,
            $package,
            $data['payment_method'],
            $this->platform($request),
            $this->idempotencyKey($request),
        );

        return ApiResponse::success([
            'pin' => $result['pin']->toApiArray(),
            'payment' => $result['payment'] === null ? null : [
                'payment_no' => $result['payment']->payment_no,
                'cash_amount' => $result['payment']->cash_amount,
                'client_payload' => $result['client_payload'],
            ],
        ], 201);
    }

    public function myPins(Request $request): JsonResponse
    {
        $items = CommunityPostPin::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (CommunityPostPin $pin): array => $pin->toApiArray());

        return ApiResponse::success(['items' => $items]);
    }

    public function createCampaign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'section' => ['required', Rule::in(array_keys(CommunityAdCampaign::SECTIONS))],
            'content' => ['required', 'string', 'min:5', 'max:2000'],
            'images' => ['nullable', 'array', 'max:9'],
            'images.*' => ['string', 'max:2048'],
            'schools' => ['required', 'array', 'min:1', 'max:20'],
            'schools.*.campus_id' => ['required', 'distinct', 'max:64'],
            'schools.*.days' => ['required', 'integer', 'min:1', 'max:90'],
            'payment_method' => ['required', Rule::in(['wallet', 'wechat', 'saobei'])],
        ]);
        $result = $this->promotions->createCampaign(
            $request->user(),
            $data['section'],
            $data['content'],
            $data['images'] ?? [],
            array_map(fn (array $row): array => ['campus_id' => (string) $row['campus_id'], 'days' => (int) $row['days']], $data['schools']),
            $data['payment_method'],
            $this->platform($request),
            $this->idempotencyKey($request),
        );

        return ApiResponse::success([
            'campaign' => $result['campaign']->toApiArray(),
            'payment' => $result['payment'] === null ? null : [
                'payment_no' => $result['payment']->payment_no,
                'cash_amount' => $result['payment']->cash_amount,
                'client_payload' => $result['client_payload'],
            ],
        ], 201);
    }

    public function myCampaigns(Request $request): JsonResponse
    {
        $items = CommunityAdCampaign::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (CommunityAdCampaign $campaign): array => $campaign->toApiArray());

        return ApiResponse::success(['items' => $items]);
    }

    public function cancelCampaign(Request $request, CommunityAdCampaign $campaign): JsonResponse
    {
        abort_unless($campaign->user_id === $request->user()->id, 404);

        return ApiResponse::success(['campaign' => $this->promotions->cancelCampaign($campaign)->toApiArray()]);
    }

    private function platform(Request $request): string
    {
        $value = (string) $request->header('X-Client-Platform', 'wechat-mini');

        return in_array($value, ['wechat-mini', 'h5-wechat', 'admin-web'], true) ? $value : 'wechat-mini';
    }

    private function idempotencyKey(Request $request): string
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        return $key !== '' ? $key : (string) str()->uuid();
    }
}
