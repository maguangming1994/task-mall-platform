<?php

namespace App\Modules\ExpressPickup\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\ExpressPickup\Models\ExpressPickupRunner;
use App\Modules\ExpressPickup\Services\ExpressPickupOrderService;
use App\Modules\ExpressPickup\Services\ExpressPickupRunnerService;
use App\Modules\Upload\Models\UploadedFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ExpressPickupRunnerController extends Controller
{
    public function apply(Request $request, ExpressPickupRunnerService $service): JsonResponse
    {
        $data = $request->validate([
            'real_name' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'regex:/^1[3-9]\d{9}$/'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $runner = $service->apply($user, $data);

        return ApiResponse::success($service->present($runner), 201, '跑腿申请已提交，等待审核。');
    }

    public function profile(Request $request, ExpressPickupRunnerService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $runner = $service->current($user);

        return ApiResponse::success(['runner' => $runner === null ? null : $service->present($runner)]);
    }

    /**
     * 公开的校园服务者列表：仅返回本校在岗跑腿员的公开信息与真实完成单量。
     * 不返回手机号、真实姓名等隐私字段。
     */
    public function providers(Request $request): JsonResponse
    {
        $data = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:20']]);
        $limit = (int) ($data['limit'] ?? 8);
        /** @var User|null $user */
        $user = $request->user();
        $campusId = $request->attributes->get('campus_database_id');
        if (! is_int($campusId) && $user?->campus_id !== null) {
            $campusId = (int) $user->campus_id;
        }
        if (! is_int($campusId)) {
            return ApiResponse::success(['items' => []]);
        }

        $runners = ExpressPickupRunner::query()
            ->where('campus_id', $campusId)
            ->where('status', 'active')
            ->with('user')
            ->latest('reviewed_at')
            ->limit($limit)
            ->get()
            ->filter(fn (ExpressPickupRunner $runner): bool => $runner->user !== null && $runner->user->status === 'active');

        $counts = ExpressPickupOrder::query()
            ->whereIn('runner_user_id', $runners->pluck('user_id')->all())
            ->where('status', ExpressPickupOrder::STATUS_COMPLETED)
            ->selectRaw('runner_user_id, count(*) as total')
            ->groupBy('runner_user_id')
            ->pluck('total', 'runner_user_id');

        return ApiResponse::success([
            'items' => $runners->map(function (ExpressPickupRunner $runner) use ($counts): array {
                $badges = ['实名认证'];
                if ($runner->reviewed_at !== null) {
                    $badges[] = '官方审核';
                }

                return [
                    'user_id' => $runner->user->public_id,
                    'name' => trim((string) $runner->user->nickname) !== '' ? $runner->user->nickname : '校园跑腿员',
                    'avatar_url' => $this->avatarUrl($runner->user),
                    'completed_count' => (int) ($counts->get($runner->user_id) ?? 0),
                    'badges' => $badges,
                ];
            })->values(),
        ]);
    }

    public function hall(Request $request, ExpressPickupRunnerService $runners, ExpressPickupOrderService $orders): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->assertRunner($user, $runners);
        $params = $request->validate([
            'sort' => ['sometimes', 'in:all,time,fee'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $sort = $params['sort'] ?? 'all';
        $query = ExpressPickupOrder::query()
            ->where('campus_id', (int) $user->campus_id)
            ->where('status', ExpressPickupOrder::STATUS_PENDING_ACCEPT)
            ->whereDoesntHave('yunlabaDelivery')
            ->where('user_id', '!=', $user->id);
        if ($sort === 'fee') {
            $query->orderByDesc('reward_cents');
        } elseif ($sort === 'time') {
            $query->orderByRaw('CASE WHEN expected_at IS NULL THEN 1 ELSE 0 END')->orderBy('expected_at');
        }
        $page = $query->latest('id')->simplePaginate(50);

        return ApiResponse::success([
            'has_more' => $page->hasMorePages(),
            'items' => $page->getCollection()->map(fn (ExpressPickupOrder $order): array => $orders->presentHallItem($order))->all(),
        ]);
    }

    public function mine(Request $request, ExpressPickupOrderService $orders): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $query = ExpressPickupOrder::query()->where('runner_user_id', $user->id)->latest('id');
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        return ApiResponse::success([
            'items' => $query->limit(50)->get()->map(fn (ExpressPickupOrder $order): array => $orders->present($order, false))->all(),
        ]);
    }

    public function accept(Request $request, ExpressPickupOrder $order, ExpressPickupOrderService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $accepted = $service->accept($user, $order);

        return ApiResponse::success($service->present($accepted, false), 200, '接单成功，请尽快取件。');
    }

    public function pickup(Request $request, ExpressPickupOrder $order, ExpressPickupOrderService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($service->present($service->pickup($user, $order), false), 200, '已确认取件。');
    }

    public function deliver(Request $request, ExpressPickupOrder $order, ExpressPickupOrderService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($service->present($service->deliver($user, $order), false), 200, '已标记送达，等待用户确认。');
    }

    private function avatarUrl(User $user): ?string
    {
        if ($user->avatar_file_id === null) {
            return null;
        }
        $avatar = UploadedFile::query()->find($user->avatar_file_id);

        return $avatar === null ? null : rtrim((string) config('app.url'), '/').route('user-avatars.show', ['file' => $avatar], false);
    }

    private function assertRunner(User $user, ExpressPickupRunnerService $runners): void
    {
        if ($user->campus_id === null || ! $runners->isActiveRunner($user, (int) $user->campus_id)) {
            throw ValidationException::withMessages(['runner' => ['请先通过跑腿资格审核后再抢单。']]);
        }
    }
}
