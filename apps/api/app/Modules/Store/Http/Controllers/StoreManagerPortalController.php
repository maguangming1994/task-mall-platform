<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Store\Services\StoreConsoleAccessService;
use App\Modules\Store\Services\StoreManagerAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StoreManagerPortalController extends Controller
{
    public function __construct(private readonly StoreConsoleAccessService $consoleAccess) {}

    /** 后台单店控制台上下文：门店摘要、当前管理员能力、是否只读。 */
    public function context(Request $request, Store $store): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        if (! $this->consoleAccess->allows($admin, $store)) {
            return ApiResponse::error('STORE_OUT_OF_SCOPE', '该门店不在当前账号的校区管理范围内。', 403);
        }

        $store->load(['owner', 'activeCampuses.campus']);
        $campus = $store->activeCampuses->first()?->campus;

        return ApiResponse::success([
            'store' => [
                'id' => $store->public_id,
                'name' => $store->name,
                'logo_url' => $store->logo_url,
                'status' => $store->status,
                'business_status' => $store->business_status,
                'address' => $store->address,
                'contact_phone' => $store->contact_phone,
                'campus_name' => $campus?->name,
                'owner' => $store->owner === null ? null : [
                    'public_id' => $store->owner->public_id,
                    'nickname' => $store->owner->nickname,
                    'phone' => $store->owner->phone,
                ],
                'is_active' => $store->isActive(),
            ],
            'capabilities' => [
                'manage' => true,
                'settle' => $admin->hasPermission('store.settle'),
                'print' => $admin->hasPermission('store.printer_manage'),
            ],
        ]);
    }

    /** 当前店长PC账号可进入的门店列表（仅本人有效店主/店长身份）。 */
    public function stores(Request $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        if ($admin->user_id === null) {
            return ApiResponse::success(['items' => []]);
        }

        $members = StoreMember::query()
            ->where('user_id', $admin->user_id)
            ->where('status', 'active')
            ->whereIn('role', [StoreMember::ROLE_OWNER, StoreMember::ROLE_MANAGER])
            ->with('store')
            ->get()
            ->filter(fn (StoreMember $member): bool => $member->store !== null);

        $items = $members
            ->map(fn (StoreMember $member): array => [
                'id' => $member->store->public_id,
                'name' => $member->store->name,
                'logo_url' => $member->store->logo_url,
                'address' => $member->store->address,
                'status' => $member->store->status,
                'business_status' => $member->store->business_status,
                'role' => $member->role,
            ]);

        // 兼容历史门店：店主持有 stores.owner_user_id 但缺少 store_members 记录时也应可见。
        $ownedStores = Store::query()
            ->where('owner_user_id', $admin->user_id)
            ->whereNotIn('id', $members->pluck('store_id')->all() ?: [0])
            ->get()
            ->map(fn (Store $store): array => [
                'id' => $store->public_id,
                'name' => $store->name,
                'logo_url' => $store->logo_url,
                'address' => $store->address,
                'status' => $store->status,
                'business_status' => $store->business_status,
                'role' => StoreMember::ROLE_OWNER,
            ]);

        return ApiResponse::success([
            'items' => $items->concat($ownedStores)->unique('id')->values()->all(),
        ]);
    }

    /** 平台管理员将店长PC密码重置为默认值，并要求下次登录强制修改。 */
    public function resetPassword(Request $request, StoreManagerAccountService $accounts): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^1[3-9]\d{9}$/'],
        ]);

        $user = $accounts->findUserByPhone($data['phone']);
        if ($user === null) {
            throw ValidationException::withMessages(['phone' => ['未找到该手机号对应的平台用户。']]);
        }
        $admin = $accounts->ensureAdminForUser($user, $data['phone']);
        if ($admin === null) {
            throw ValidationException::withMessages(['phone' => ['该手机号不是有效的门店店主或店长，无法开通PC工作台。']]);
        }
        $accounts->resetToDefault($admin);

        return ApiResponse::success(
            ['account' => $admin->account, 'must_change_password' => true],
            200,
            '店长PC登录密码已重置为 123456，首次登录需修改密码。',
        );
    }
}
