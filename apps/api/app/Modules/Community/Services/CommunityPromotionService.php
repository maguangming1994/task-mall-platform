<?php

namespace App\Modules\Community\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityAdCampaign;
use App\Modules\Community\Models\CommunityAdCampaignSchool;
use App\Modules\Community\Models\CommunityAdPackage;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostPin;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentCapabilityService;
use App\Modules\Payment\Services\PaymentGatewayManager;
use App\Modules\Payment\Services\PaymentSceneChannelService;
use App\Modules\Refund\Services\PaymentAnomalyRefundService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CommunityPromotionService
{
    public function __construct(
        private readonly AssetLedgerService $ledger,
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentCapabilityService $capabilities,
        private readonly PaymentSceneChannelService $sceneChannels,
        private readonly PaymentAnomalyRefundService $anomalyRefunds,
    ) {}

    /** @return Collection<int, CommunityAdPackage> */
    public function packages(string $scene, bool $onlyEnabled = true): Collection
    {
        return CommunityAdPackage::query()
            ->where('scene', $scene)
            ->when($onlyEnabled, fn ($query) => $query->where('enabled', true))
            ->orderBy('sort_order')
            ->orderBy('days')
            ->get();
    }

    public function packageFor(string $publicId, string $scene): CommunityAdPackage
    {
        $package = CommunityAdPackage::query()->where('public_id', $publicId)->where('scene', $scene)->first();
        abort_if($package === null || ! $package->enabled, 404, '套餐不存在或已下架。');

        return $package;
    }

    /**
     * 创建帖子置顶购买单：钱包直接扣款，微信支付返回小程序支付参数。
     *
     * @return array{pin:CommunityPostPin,payment:?Payment,client_payload:?array}
     */
    public function createPin(User $user, CommunityPost $post, CommunityAdPackage $package, string $method, string $scene, string $idempotencyKey): array
    {
        abort_unless($post->user_id === $user->id, 404);
        if ($post->status !== 'published' || $post->trashed()) {
            throw ValidationException::withMessages(['post' => '只有已发布的帖子可以置顶。']);
        }
        if (in_array($method, ['wallet', 'wechat', 'saobei'], true) === false) {
            throw ValidationException::withMessages(['payment_method' => '不支持的支付方式。']);
        }
        $this->sceneChannels->assertAllowed('community_promotion', $method);
        if ($method === 'wallet' && ! $this->capabilities->walletEnabled()) {
            throw ValidationException::withMessages(['payment_method' => '余额支付已关闭，请选择其他支付方式。']);
        }

        return DB::transaction(function () use ($user, $post, $package, $method, $scene, $idempotencyKey): array {
            $hash = hash('sha256', 'community-pin:'.$idempotencyKey);
            $existing = CommunityPostPin::query()->where('idempotency_key_hash', $hash)->first();
            if ($existing) {
                return ['pin' => $existing, 'payment' => $existing->payment, 'client_payload' => $existing->payment?->client_payload];
            }
            $occupied = CommunityPostPin::query()
                ->where('community_post_id', $post->id)
                ->whereIn('status', ['pending_payment', 'pending_review', 'active'])
                ->exists();
            if ($occupied) {
                throw ValidationException::withMessages(['post' => '该帖子已有进行中的置顶申请。']);
            }

            $pin = CommunityPostPin::query()->create([
                'community_post_id' => $post->id,
                'user_id' => $user->id,
                'package_id' => $package->id,
                'days' => $package->days,
                'amount_cents' => $package->price_cents,
                'status' => 'pending_payment',
                'payment_method' => $method,
                'idempotency_key_hash' => $hash,
            ]);

            if ($method === 'wallet') {
                $this->ledger->changeWallet($user, -$pin->amount_cents, '帖子置顶服务', 'community-pin:'.$pin->public_id, null, 'community_promotion');
                $pin->update(['status' => 'pending_review']);

                return ['pin' => $pin->fresh(), 'payment' => null, 'client_payload' => null];
            }

            [$payment, $payload] = $this->createExternalPayment($method, $user, $scene, $pin->amount_cents, 'community_post_pin_id', $pin->id, $pin->public_id);
            $pin->update(['payment_id' => $payment->id]);

            return ['pin' => $pin->fresh(), 'payment' => $payment, 'client_payload' => $payload];
        });
    }

    /** 微信支付回调：置顶进入人工审核。 */
    public function markPinPaidInTransaction(Payment $payment): void
    {
        $pin = CommunityPostPin::query()->lockForUpdate()->findOrFail($payment->community_post_pin_id);
        if ($pin->status === 'pending_payment') {
            $pin->update(['status' => 'pending_review', 'payment_id' => $payment->id]);
        }
    }

    public function reviewPin(AdminUser $admin, CommunityPostPin $pin, bool $approve, string $note): CommunityPostPin
    {
        if (! in_array($pin->status, ['pending_review'], true)) {
            throw ValidationException::withMessages(['pin' => '只有待审核的置顶申请可以审核。']);
        }

        return DB::transaction(function () use ($admin, $pin, $approve, $note): CommunityPostPin {
            $pin = CommunityPostPin::query()->lockForUpdate()->findOrFail($pin->id);
            if ($approve) {
                $pin->update([
                    'status' => 'active',
                    'starts_at' => now(),
                    'ends_at' => now()->addDays($pin->days),
                    'reviewed_by_admin_id' => $admin->id,
                    'reviewed_at' => now(),
                    'review_note' => $note !== '' ? $note : null,
                ]);

                return $pin->fresh();
            }

            $pin->update([
                'status' => 'rejected',
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $note !== '' ? $note : null,
            ]);
            $this->refund($pin);

            return $pin->fresh();
        });
    }

    /**
     * 创建社区广告投放：多校合计金额，钱包直接扣款，微信支付返回支付参数。
     *
     * @param  array<int, array{campus_id:int, days:int}>  $schools
     * @return array{campaign:CommunityAdCampaign,payment:?Payment,client_payload:?array}
     */
    public function createCampaign(User $user, string $section, string $content, array $images, array $schools, string $method, string $scene, string $idempotencyKey): array
    {
        if (! in_array($method, ['wallet', 'wechat', 'saobei'], true)) {
            throw ValidationException::withMessages(['payment_method' => '不支持的支付方式。']);
        }
        $this->sceneChannels->assertAllowed('community_promotion', $method);
        if ($method === 'wallet' && ! $this->capabilities->walletEnabled()) {
            throw ValidationException::withMessages(['payment_method' => '余额支付已关闭，请选择其他支付方式。']);
        }
        if ($schools === []) {
            throw ValidationException::withMessages(['schools' => '请至少选择一所投放学校。']);
        }

        $packages = $this->packages('community_ad')->keyBy('days');
        $campusKeys = array_values(array_unique(array_map(fn (array $row): string => (string) $row['campus_id'], $schools)));
        if (count($campusKeys) !== count($schools)) {
            throw ValidationException::withMessages(['schools' => '投放学校不能重复。']);
        }
        $campuses = Campus::query()
            ->where(function ($query) use ($campusKeys): void {
                $query->whereIn('public_id', $campusKeys)
                    ->orWhereIn('code', $campusKeys)
                    ->orWhereIn('id', array_values(array_filter(array_map(
                        fn (string $key): int => ctype_digit($key) ? (int) $key : 0,
                        $campusKeys,
                    ))));
            })
            ->get()
            ->keyBy(fn (Campus $campus): string => (string) $campus->public_id);
        $resolved = [];
        foreach ($campusKeys as $key) {
            $campus = $campuses->get($key)
                ?? $campuses->first(fn (Campus $campus): bool => $campus->code === $key)
                ?? (ctype_digit($key) ? $campuses->first(fn (Campus $campus): bool => $campus->id === (int) $key) : null);
            if ($campus === null) {
                throw ValidationException::withMessages(['schools' => '包含无效的投放学校。']);
            }
            $resolved[$key] = $campus;
        }

        $total = 0;
        $lineItems = [];
        foreach ($schools as $row) {
            $package = $packages->get((int) $row['days']);
            if ($package === null) {
                throw ValidationException::withMessages(['schools' => '投放时长套餐不存在或已下架。']);
            }
            $campus = $resolved[(string) $row['campus_id']] ?? null;
            $total += $package->price_cents;
            $lineItems[] = ['campus' => $campus, 'days' => $package->days, 'price' => $package->price_cents];
        }

        return DB::transaction(function () use ($user, $section, $content, $images, $lineItems, $total, $method, $scene, $idempotencyKey): array {
            $hash = hash('sha256', 'community-ad:'.$idempotencyKey);
            $existing = CommunityAdCampaign::query()->where('idempotency_key_hash', $hash)->first();
            if ($existing) {
                return ['campaign' => $existing, 'payment' => $existing->payment, 'client_payload' => $existing->payment?->client_payload];
            }

            $campaign = CommunityAdCampaign::query()->create([
                'user_id' => $user->id,
                'section' => $section,
                'content' => $content,
                'images' => $images,
                'amount_cents' => $total,
                'status' => 'pending_payment',
                'payment_method' => $method,
                'idempotency_key_hash' => $hash,
            ]);
            foreach ($lineItems as $item) {
                CommunityAdCampaignSchool::query()->create([
                    'community_ad_campaign_id' => $campaign->id,
                    'campus_id' => $item['campus']->id,
                    'campus_name' => $item['campus']->name,
                    'city' => $item['campus']->city,
                    'days' => $item['days'],
                    'price_cents' => $item['price'],
                    'status' => 'queued',
                ]);
            }

            if ($method === 'wallet') {
                $this->ledger->changeWallet($user, -$total, '社区广告投放', 'community-ad:'.$campaign->public_id, null, 'community_promotion');
                $campaign->update(['status' => 'pending_review', 'submitted_at' => now()]);

                return ['campaign' => $campaign->fresh(), 'payment' => null, 'client_payload' => null];
            }

            [$payment, $payload] = $this->createExternalPayment($method, $user, $scene, $total, 'community_ad_campaign_id', $campaign->id, $campaign->public_id);
            $campaign->update(['payment_id' => $payment->id]);

            return ['campaign' => $campaign->fresh(), 'payment' => $payment, 'client_payload' => $payload];
        });
    }

    /** 微信支付回调：广告进入人工审核。 */
    public function markCampaignPaidInTransaction(Payment $payment): void
    {
        $campaign = CommunityAdCampaign::query()->lockForUpdate()->findOrFail($payment->community_ad_campaign_id);
        if ($campaign->status === 'pending_payment') {
            $campaign->update(['status' => 'pending_review', 'submitted_at' => now(), 'payment_id' => $payment->id]);
        }
    }

    public function reviewCampaign(AdminUser $admin, CommunityAdCampaign $campaign, bool $approve, string $note): CommunityAdCampaign
    {
        if ($campaign->status !== 'pending_review') {
            throw ValidationException::withMessages(['campaign' => '只有待审核的广告投放可以审核。']);
        }

        return DB::transaction(function () use ($admin, $campaign, $approve, $note): CommunityAdCampaign {
            $campaign = CommunityAdCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if (! $approve) {
                $campaign->update([
                    'status' => 'rejected',
                    'reviewed_by_admin_id' => $admin->id,
                    'reviewed_at' => now(),
                    'review_note' => $note !== '' ? $note : null,
                ]);
                $this->refund($campaign);

                return $campaign->fresh();
            }

            $campaign->update([
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $note !== '' ? $note : null,
            ]);
            foreach ($campaign->schools()->get() as $school) {
                $this->queueSchool($school);
            }
            $this->syncCampaignStatus($campaign);

            return $campaign->fresh();
        });
    }

    /** 到期的置顶与广告位：每小时由调度命令推进。 */
    public function expireDue(): array
    {
        $now = now();
        // 放弃支付的置顶/广告单超过支付有效期（渠道单 30 分钟）后自动取消，
        // 否则进行中的申请会永久占用帖子置顶与广告位，用户无法重新购买。
        $staleBefore = $now->copy()->subMinutes(30);
        $pinsCancelled = CommunityPostPin::query()
            ->where('status', 'pending_payment')
            ->where('created_at', '<=', $staleBefore)
            ->update(['status' => 'cancelled']);
        $campaignsCancelled = CommunityAdCampaign::query()
            ->where('status', 'pending_payment')
            ->where('created_at', '<=', $staleBefore)
            ->update(['status' => 'cancelled']);
        $pins = CommunityPostPin::query()->where('status', 'active')->where('ends_at', '<=', $now)->update(['status' => 'expired']);
        $started = CommunityAdCampaignSchool::query()->where('status', 'queued')->where('starts_at', '<=', $now)->count();
        CommunityAdCampaignSchool::query()->where('status', 'queued')->where('starts_at', '<=', $now)->update(['status' => 'running']);
        $finished = CommunityAdCampaignSchool::query()->where('status', 'running')->where('ends_at', '<=', $now)->count();
        CommunityAdCampaignSchool::query()->where('status', 'running')->where('ends_at', '<=', $now)->update(['status' => 'finished']);
        foreach (CommunityAdCampaign::query()->whereIn('status', ['queued', 'running'])->get() as $campaign) {
            $this->syncCampaignStatus($campaign);
        }

        return [
            'pins_expired' => $pins,
            'pins_cancelled' => $pinsCancelled,
            'campaigns_cancelled' => $campaignsCancelled,
            'schools_started' => $started,
            'schools_finished' => $finished,
        ];
    }

    /**
     * 社区首页的置顶帖子与广告位。
     *
     * @return array{pinned_post_ids:array<int,int>, sponsored:?array}
     */
    public function feedPromotions(?User $viewer): array
    {
        $campusId = $viewer?->campus_id;
        if ($campusId === null) {
            return ['pinned_post_ids' => [], 'sponsored' => null];
        }
        $pinnedIds = CommunityPostPin::query()
            ->where('status', 'active')
            ->where('ends_at', '>', now())
            ->whereHas('post', fn ($query) => $query->where('status', 'published')->where('campus_id', $campusId))
            ->orderByDesc('ends_at')
            ->limit(3)
            ->pluck('community_post_id')
            ->all();

        $campaign = CommunityAdCampaign::activeForCampus($campusId);
        $sponsored = $campaign === null ? null : [
            'id' => $campaign->public_id,
            'section' => $campaign->section,
            'content' => $campaign->content,
            'images' => $campaign->images ?? [],
        ];

        return ['pinned_post_ids' => $pinnedIds, 'sponsored' => $sponsored];
    }

    public function cancelCampaign(CommunityAdCampaign $campaign): CommunityAdCampaign
    {
        if (! in_array($campaign->status, ['queued', 'running'], true)) {
            throw ValidationException::withMessages(['campaign' => '当前状态不能取消。']);
        }

        return DB::transaction(function () use ($campaign): CommunityAdCampaign {
            $campaign->update(['status' => 'cancelled']);
            $campaign->schools()->whereIn('status', ['queued', 'running'])->update(['status' => 'cancelled']);

            return $campaign->fresh();
        });
    }

    /** @return array{0:Payment,1:array} */
    private function createExternalPayment(string $channel, User $user, string $scene, int $amountCents, string $ownerColumn, int $ownerId, string $ownerPublicId): array
    {
        if ($channel === 'wechat' && ! in_array($scene, ['wechat-mini', 'h5-wechat'], true)) {
            throw ValidationException::withMessages(['payment' => '当前环境不支持微信支付。']);
        }
        $capability = $this->capabilities->forPlatform($scene)[$channel];
        if (! $capability['enabled']) {
            throw ValidationException::withMessages(['payment' => $capability['reason'] ?? '当前支付方式暂不可用。']);
        }
        $payment = Payment::query()->create([
            'payment_no' => 'P'.now()->format('YmdHis').strtoupper(Str::random(10)),
            $ownerColumn => $ownerId,
            'user_id' => $user->id,
            'channel' => $channel,
            'scene' => $scene,
            'cash_amount' => $amountCents,
            'status' => 'pending',
            'idempotency_key_hash' => hash('sha256', 'community-promotion:'.$ownerColumn.':'.$ownerPublicId),
            'expires_at' => now()->addMinutes(30),
        ]);
        try {
            $payload = $this->gateways->for($channel)->prepare($payment, $user);
            $payment->update(['client_payload' => array_merge($payload, ['generated_at' => now()->toIso8601String()])]);
        } catch (Throwable $exception) {
            $payment->update(['status' => 'failed']);
            throw $exception;
        }

        return [$payment->fresh(), $payment->client_payload ?? []];
    }

    private function refund(CommunityPostPin|CommunityAdCampaign $owner): void
    {
        $amount = (int) $owner->amount_cents;
        if ($owner->payment_method !== 'wallet') {
            // 线上支付统一走系统异常退款：落退款单与退款组件，渠道失败可重试并留痕。
            $payment = Payment::query()->whereKey($owner->payment_id)->first();
            if ($payment === null) {
                return;
            }
            $this->anomalyRefunds->refund($payment, 'promotion_rejected', '社区推广审核未通过，系统自动原路退款。');

            return;
        }
        if ($amount < 1) {
            return;
        }
        $eventKey = 'community-promotion-refund:'.$owner->public_id;
        $this->ledger->changeWallet(
            User::query()->findOrFail($owner->user_id),
            $amount,
            '社区推广审核未通过退款',
            $eventKey,
            null,
            'community_promotion_refund',
        );
    }

    private function queueSchool(CommunityAdCampaignSchool $school): void
    {
        $cursor = CommunityAdCampaignSchool::query()
            ->where('campus_id', $school->campus_id)
            ->where('id', '!=', $school->id)
            ->whereIn('status', ['running', 'queued'])
            ->max('ends_at');
        $start = $cursor !== null ? CarbonImmutable::parse($cursor) : CarbonImmutable::now();
        if ($start->lessThan(CarbonImmutable::now())) {
            $start = CarbonImmutable::now();
        }
        $school->update([
            'status' => $start->lessThanOrEqualTo(CarbonImmutable::now()) ? 'running' : 'queued',
            'starts_at' => $start,
            'ends_at' => $start->addDays($school->days),
        ]);
    }

    private function syncCampaignStatus(CommunityAdCampaign $campaign): void
    {
        $statuses = $campaign->schools()->pluck('status')->all();
        $status = 'finished';
        if (in_array('running', $statuses, true)) {
            $status = 'running';
        } elseif (in_array('queued', $statuses, true)) {
            $status = 'queued';
        }
        $campaign->update(['status' => $status]);
    }
}
