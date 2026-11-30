<?php

namespace App\Modules\Saobei\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Saobei\Models\SaobeiAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSaobeiAccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'owner_type' => ['nullable', 'string', 'in:platform,store,user'],
            'status' => ['nullable', 'string', 'in:pending,active,disabled'],
            'keyword' => ['nullable', 'string', 'max:64'],
        ]);
        $items = SaobeiAccount::query()
            ->when($filters['owner_type'] ?? null, fn ($query, string $type) => $query->where('owner_type', $type))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['keyword'] ?? null, function ($query, string $keyword): void {
                $query->where(fn ($inner) => $inner
                    ->where('cbk_account_no', 'like', "%{$keyword}%")
                    ->orWhere('account_name', 'like', "%{$keyword}%"));
            })
            ->latest('id')
            ->paginate(20);

        return ApiResponse::success([
            'items' => collect($items->items())->map(fn (SaobeiAccount $account): array => $this->present($account))->all(),
            'pagination' => ['page' => $items->currentPage(), 'page_size' => $items->perPage(), 'total' => $items->total()],
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof AdminUser, 401);
        $data = $request->validate([
            'owner_type' => ['required', 'string', 'in:platform,store,user'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
            'cbk_account_no' => ['required', 'string', 'max:64'],
            'account_name' => ['nullable', 'string', 'max:128'],
            'channel' => ['nullable', 'string', 'in:fuyou,zhongxin,pingan'],
            'status' => ['nullable', 'string', 'in:pending,active,disabled'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);
        $account = SaobeiAccount::query()->updateOrCreate(
            ['owner_type' => $data['owner_type'], 'owner_id' => $data['owner_id'] ?? null],
            [
                'cbk_account_no' => $data['cbk_account_no'],
                'account_name' => $data['account_name'] ?? null,
                'channel' => $data['channel'] ?? '',
                'status' => $data['status'] ?? 'active',
                'remark' => $data['remark'] ?? null,
                'bound_by_admin_id' => $actor->id,
                'verified_at' => ($data['status'] ?? 'active') === 'active' ? now() : null,
            ],
        );
        $audit->record($actor, 'saobei.account.save', 'saobei_account', $account->public_id, null, ['owner_type' => $account->owner_type, 'owner_id' => $account->owner_id]);

        return ApiResponse::success($this->present($account), 201);
    }

    public function update(Request $request, SaobeiAccount $account, AuditLogger $audit): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof AdminUser, 401);
        $data = $request->validate([
            'account_name' => ['sometimes', 'nullable', 'string', 'max:128'],
            'channel' => ['sometimes', 'string', 'in:fuyou,zhongxin,pingan'],
            'status' => ['sometimes', 'string', 'in:pending,active,disabled'],
            'remark' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        $before = ['status' => $account->status];
        if (($data['status'] ?? null) === 'active') {
            $data['verified_at'] = now();
        }
        $account->update($data);
        $audit->record($actor, 'saobei.account.update', 'saobei_account', $account->public_id, $before, ['status' => $account->status]);

        return ApiResponse::success($this->present($account->fresh()));
    }

    /** @return array<string,mixed> */
    private function present(SaobeiAccount $account): array
    {
        return [
            'id' => $account->public_id,
            'owner_type' => $account->owner_type,
            'owner_id' => $account->owner_id,
            'cbk_account_no' => $account->cbk_account_no,
            'account_name' => $account->account_name,
            'channel' => $account->channel,
            'status' => $account->status,
            'verified_at' => $account->verified_at?->toIso8601String(),
            'remark' => $account->remark,
            'updated_at' => $account->updated_at?->toIso8601String(),
        ];
    }
}
