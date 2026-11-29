<?php

namespace App\Modules\Distribution\Services;

use App\Models\User;
use App\Modules\Distribution\Models\DistributionApplication;
use App\Modules\Distribution\Models\DistributionCommission;
use App\Modules\Distribution\Models\DistributionDistributor;
use Illuminate\Database\Eloquent\Builder;

class DistributionQueryService
{
    public function __construct(
        private readonly DistributionSettingService $settings,
        private readonly DistributionDistributorService $distributors,
        private readonly DistributionLevelService $levels,
    ) {}

    /** @return array<string,mixed> */
    public function overview(User $user): array
    {
        return ['summary' => $this->summary(DistributionCommission::query()->where('beneficiary_user_id', $user->id))];
    }

    /** @return array<string,mixed> */
    public function mine(User $user, array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 20)));
        $query = DistributionCommission::query()->where('beneficiary_user_id', $user->id);
        $this->applyFilters($query, $filters);
        $summary = $this->summary(clone $query);
        $paginator = $query->with(['order', 'orderItem'])->latest('id')->paginate($size, ['*'], 'page', $page);

        return [
            'summary' => $summary,
            'items' => $paginator->getCollection()->map(fn (DistributionCommission $commission): array => $this->present($commission))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ];
    }

    /** @return array<string,mixed> */
    public function adminList(array $filters, ?int $campusId): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 20)));
        $query = DistributionCommission::query();
        $this->applyFilters($query, $filters);
        $query->when($campusId !== null, fn (Builder $inner) => $inner->whereHas('order', fn (Builder $order) => $order->withoutGlobalScope('campus_context')->where('campus_id', $campusId)));
        $query->when(! empty($filters['beneficiary']), function (Builder $inner) use ($filters): void {
            $keyword = '%'.trim((string) $filters['beneficiary']).'%';
            $inner->whereHas('beneficiary', fn (Builder $user) => $user->where('nickname', 'like', $keyword)->orWhere('public_id', 'like', $keyword));
        });
        $summary = $this->summary(clone $query);
        $paginator = $query->with(['order', 'orderItem', 'beneficiary'])->latest('id')->paginate($size, ['*'], 'page', $page);

        return [
            'summary' => $summary,
            'items' => $paginator->getCollection()->map(fn (DistributionCommission $commission): array => $this->present($commission, true))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ];
    }

    /** @return array<string,mixed> */
    public function detail(DistributionCommission $commission): array
    {
        $commission->loadMissing(['order', 'orderItem', 'beneficiary', 'reversals']);

        return $this->present($commission, true) + [
            'reversals' => $commission->reversals->map(fn ($row): array => [
                'refund_item_id' => (int) $row->refund_item_id,
                'refund_cash_amount' => (int) $row->refund_cash_amount,
                'reversal_amount' => (int) $row->reversal_amount,
                'recovered_amount' => (int) $row->recovered_amount,
                'created_at' => $row->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        $query->when(! empty($filters['level']), fn (Builder $inner) => $inner->where('level', (int) $filters['level']))
            ->when(! empty($filters['status']), fn (Builder $inner) => $inner->where('status', $filters['status']))
            ->when(! empty($filters['unrecovered']), fn (Builder $inner) => $inner->where('unrecovered_amount', '>', 0))
            ->when(! empty($filters['order_no']), fn (Builder $inner) => $inner->whereHas('order', fn (Builder $order) => $order->where('order_no', 'like', '%'.trim((string) $filters['order_no']).'%')))
            ->when(($filters['product_type'] ?? '') === 'store', fn (Builder $inner) => $inner->whereHas('orderItem', fn (Builder $item) => $item->whereNotNull('store_sku_id')))
            ->when(($filters['product_type'] ?? '') === 'platform', fn (Builder $inner) => $inner->whereHas('orderItem', fn (Builder $item) => $item->whereNull('store_sku_id')));
    }

    /** @return array<string,int> */
    private function summary(Builder $query): array
    {
        $row = $query->reorder()->selectRaw('COALESCE(SUM(commission_amount),0) as total_commission, COALESCE(SUM(CASE WHEN level = 1 THEN commission_amount ELSE 0 END),0) as level1_commission, COALESCE(SUM(CASE WHEN level = 2 THEN commission_amount ELSE 0 END),0) as level2_commission, COALESCE(SUM(reversal_amount),0) as total_reversal, COALESCE(SUM(unrecovered_amount),0) as total_unrecovered, COALESCE(SUM(wallet_credited_amount),0) as total_credited')->first();

        return [
            'commission_amount' => (int) ($row->total_commission ?? 0),
            'level1_amount' => (int) ($row->level1_commission ?? 0),
            'level2_amount' => (int) ($row->level2_commission ?? 0),
            'reversal_amount' => (int) ($row->total_reversal ?? 0),
            'net_amount' => (int) ($row->total_commission ?? 0) - (int) ($row->total_reversal ?? 0),
            'unrecovered_amount' => (int) ($row->total_unrecovered ?? 0),
            'wallet_credited_amount' => (int) ($row->total_credited ?? 0),
        ];
    }

    /** @return array<string,mixed> */
    private function present(DistributionCommission $commission, bool $withBeneficiary = false): array
    {
        $item = $commission->orderItem;
        $data = [
            'id' => $commission->public_id,
            'order_id' => $commission->order?->public_id,
            'order_no' => $commission->order?->order_no,
            'product_type' => $item?->store_sku_id !== null ? 'store' : 'platform',
            'product_id' => $item?->product_public_id,
            'product_name' => $item?->product_name,
            'sku_name' => $item?->sku_name,
            'level' => (int) $commission->level,
            'rate_bps' => (int) $commission->rate_bps,
            'basis_cash_amount' => (int) $commission->basis_cash_amount,
            'commission_amount' => (int) $commission->commission_amount,
            'reversal_amount' => (int) $commission->reversal_amount,
            'recovered_amount' => (int) $commission->recovered_amount,
            'unrecovered_amount' => (int) $commission->unrecovered_amount,
            'wallet_credited_amount' => (int) $commission->wallet_credited_amount,
            'status' => $commission->status,
            'settled_at' => $commission->settled_at?->toIso8601String(),
        ];
        if ($withBeneficiary) {
            $data['beneficiary'] = ['id' => $commission->beneficiary?->public_id, 'nickname' => $commission->beneficiary?->nickname];
        }

        return $data;
    }

    /** @return array<string,mixed> */
    public function profile(User $user): array
    {
        $distributor = $this->distributors->rowFor($user);
        $pending = DistributionApplication::query()
            ->where('user_id', $user->id)
            ->where('status', DistributionApplication::STATUS_PENDING)
            ->latest('id')
            ->first();

        return [
            'enabled' => $this->settings->enabled(),
            'require_review' => $this->settings->requiresReview(),
            'levels_enabled' => $this->settings->levelsEnabled(),
            'invite_bind_required' => $this->settings->inviteBindRequired(),
            'share_requires_distributor' => $this->settings->shareRequiresDistributor(),
            'distributor' => $distributor === null ? null : $this->presentDistributor($distributor),
            'pending_application' => $pending === null ? null : $this->presentApplication($pending),
            'level' => $this->levels->progress($distributor),
        ];
    }

    /** @return array<string,mixed> */
    public function team(User $user): array
    {
        $distributor = $this->distributors->rowFor($user);
        $parentUser = $distributor?->parent_user_id ? User::query()->withoutGlobalScopes()->find($distributor->parent_user_id) : null;
        $members = DistributionDistributor::query()
            ->where('parent_user_id', $user->id)
            ->with('user')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return [
            'distributor' => $distributor === null ? null : $this->presentDistributor($distributor),
            'parent' => $parentUser === null ? null : ['id' => $parentUser->public_id, 'nickname' => $parentUser->nickname],
            'member_count' => $members->count(),
            'members' => $members->map(fn (DistributionDistributor $member): array => $this->presentDistributor($member, true))->values()->all(),
        ];
    }

    /** @return array<string,mixed> */
    public function applications(User $user): array
    {
        $rows = DistributionApplication::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(50)
            ->get();

        return ['items' => $rows->map(fn (DistributionApplication $row): array => $this->presentApplication($row))->values()->all()];
    }

    /** @return array<string,mixed> */
    public function invite(User $user): array
    {
        $distributor = $this->distributors->activeFor($user);
        if ($distributor === null) {
            return ['invite_code' => null, 'apply_path' => null];
        }

        return [
            'invite_code' => $distributor->invite_code,
            'apply_path' => '/pages/distribution/apply?code='.$distributor->invite_code,
        ];
    }

    /** @return array<string,mixed> */
    public function adminDistributors(array $filters, ?int $campusId): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 20)));
        $query = DistributionDistributor::query()->with(['user', 'parent']);
        $query->when(! empty($filters['status']), fn (Builder $inner) => $inner->where('status', $filters['status']));
        $query->when(! empty($filters['level_code']), fn (Builder $inner) => $inner->where('level_code', $filters['level_code']));
        $query->when($campusId !== null, fn (Builder $inner) => $inner->where('campus_id', $campusId));
        $query->when(! empty($filters['keyword']), function (Builder $inner) use ($filters): void {
            $keyword = '%'.trim((string) $filters['keyword']).'%';
            $inner->where(function (Builder $nested) use ($keyword): void {
                $nested->where('invite_code', 'like', $keyword)
                    ->orWhereHas('user', fn (Builder $user) => $user->withoutGlobalScopes()->where('nickname', 'like', $keyword)->orWhere('public_id', 'like', $keyword));
            });
        });
        $paginator = $query->latest('id')->paginate($size, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()->map(fn (DistributionDistributor $row): array => $this->presentDistributor($row, true))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ];
    }

    /** @return array<string,mixed> */
    public function adminDistributorDetail(DistributionDistributor $distributor): array
    {
        return $this->presentDistributor($distributor->loadMissing(['user', 'parent']), true) + [
            'level_progress' => $this->levels->progress($distributor),
            'downline' => DistributionDistributor::query()
                ->where('parent_user_id', $distributor->user_id)
                ->with('user')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(fn (DistributionDistributor $row): array => $this->presentDistributor($row, true))
                ->values()
                ->all(),
        ];
    }

    /** @return array<string,mixed> */
    public function adminApplications(array $filters, ?int $campusId): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 20)));
        $query = DistributionApplication::query()->with(['user']);
        $query->when(! empty($filters['status']), fn (Builder $inner) => $inner->where('status', $filters['status']));
        $query->when($campusId !== null, fn (Builder $inner) => $inner->where('campus_id', $campusId));
        $query->when(! empty($filters['keyword']), function (Builder $inner) use ($filters): void {
            $keyword = '%'.trim((string) $filters['keyword']).'%';
            $inner->where(function (Builder $nested) use ($keyword): void {
                $nested->where('real_name', 'like', $keyword)
                    ->orWhere('contact_phone', 'like', $keyword)
                    ->orWhereHas('user', fn (Builder $user) => $user->withoutGlobalScopes()->where('nickname', 'like', $keyword)->orWhere('public_id', 'like', $keyword));
            });
        });
        $paginator = $query->latest('id')->paginate($size, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()->map(fn (DistributionApplication $row): array => $this->presentApplication($row, true))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ];
    }

    /** @return array<string,mixed> */
    private function presentDistributor(DistributionDistributor $distributor, bool $withUser = false): array
    {
        $data = [
            'id' => $distributor->public_id,
            'level_code' => $distributor->level_code,
            'status' => $distributor->status,
            'invite_code' => $distributor->invite_code,
            'parent_user_id' => $distributor->parent?->public_id,
            'approved_at' => $distributor->approved_at?->toIso8601String(),
            'expires_at' => $distributor->expires_at?->toIso8601String(),
            'total_commission_amount' => (int) $distributor->total_commission_amount,
            'total_order_count' => (int) $distributor->total_order_count,
        ];
        if ($withUser) {
            $data['user'] = ['id' => $distributor->user?->public_id, 'nickname' => $distributor->user?->nickname];
        }

        return $data;
    }

    /** @return array<string,mixed> */
    private function presentApplication(DistributionApplication $application, bool $withUser = false): array
    {
        $data = [
            'id' => $application->public_id,
            'status' => $application->status,
            'real_name' => $application->real_name,
            'contact_phone' => $application->contact_phone,
            'invite_code' => $application->invite_code,
            'message' => $application->message,
            'review_remark' => $application->review_remark,
            'reviewed_at' => $application->reviewed_at?->toIso8601String(),
            'created_at' => $application->created_at?->toIso8601String(),
        ];
        if ($withUser) {
            $data['user'] = ['id' => $application->user?->public_id, 'nickname' => $application->user?->nickname];
        }

        return $data;
    }
}
