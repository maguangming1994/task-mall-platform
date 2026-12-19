<?php

namespace App\Modules\Payment\Services;

use App\Models\User;
use App\Modules\Assets\Services\WalletRechargeService;
use App\Modules\Community\Models\CommunityAdCampaign;
use App\Modules\Community\Models\CommunityPostPin;
use App\Modules\Community\Services\CommunityPromotionService;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Models\CoursePackageEnrollment;
use App\Modules\Course\Services\CourseEnrollmentService;
use App\Modules\Course\Services\CoursePackageEnrollmentService;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\ExpressPickup\Services\ExpressPickupOrderService;
use App\Modules\Payment\Contracts\WechatPaymentGateway;
use App\Modules\Payment\Models\Payment;
use App\Modules\Refund\Services\PaymentAnomalyRefundService;
use App\Modules\Saobei\Services\SaobeiSplitPlanService;
use App\Modules\SecondHand\Models\SecondHandOrder;
use App\Modules\SecondHand\Services\SecondHandNotificationService;
use App\Modules\Store\Jobs\PrintStoreReceiptJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentNotificationService
{
    public function __construct(private readonly WechatPaymentGateway $gateway, private readonly OrderSettlementService $settlement, private readonly OrderPaymentReleaseService $release, private readonly WalletRechargeService $recharges, private readonly SecondHandNotificationService $secondHandNotify, private readonly ExpressPickupOrderService $expressPickup, private readonly CourseEnrollmentService $courseEnrollments, private readonly CoursePackageEnrollmentService $packageEnrollments, private readonly CommunityPromotionService $promotions, private readonly SaobeiSplitPlanService $splits, private readonly PaymentAnomalyRefundService $anomalyRefunds) {}

    /** @param array<string,string|null> $headers */
    public function handle(array $headers, string $body): void
    {
        $trade = $this->gateway->parseNotification($headers, $body);
        $this->process($trade, ['serial' => $headers['serial'] ?? null, 'timestamp' => $headers['timestamp'] ?? null]);
    }

    /** @param array<string,mixed> $trade */
    public function process(array $trade, array $headersSummary = []): void
    {
        $notificationId = (string) ($trade['notification_id'] ?? '');
        if ($notificationId === '') {
            Log::warning('支付通知缺少事件编号', ['provider' => $trade['provider'] ?? null]);

            abort(400, '支付通知缺少事件编号。');
        }
        $provider = (string) ($trade['provider'] ?? 'wechat');
        $notificationRow = ['provider' => $provider, 'notification_id' => $notificationId, 'event_type' => (string) ($trade['event_type'] ?? ''), 'trade_state' => (string) ($trade['trade_state'] ?? ''), 'resource_hash' => hash('sha256', json_encode($trade['raw_resource'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 'headers_summary' => json_encode($headersSummary), 'status' => 'received', 'occurred_at' => $trade['success_time'] ?? null, 'created_at' => now(), 'updated_at' => now()];
        $inserted = DB::table('payment_notifications')->insertOrIgnore($notificationRow);
        $existing = DB::table('payment_notifications')->where(['provider' => $provider, 'notification_id' => $notificationId])->first(['id', 'status']);
        if ($existing === null) {
            throw ValidationException::withMessages(['payment' => '支付通知记录写入失败。']);
        }
        // 已处理成功的重复通知直接跳过；上次处理失败的通知必须重试，
        // 否则微信重试会被当作重复通知吞掉，导致已付款订单永远不入账。
        if ($inserted === 0) {
            if (! in_array((string) $existing->status, ['received', 'rejected'], true)) {
                return;
            }
            DB::table('payment_notifications')->where('id', $existing->id)->update([
                'status' => 'received', 'error_message' => null, 'processed_at' => null, 'updated_at' => now(),
            ]);
        }
        $notificationDbId = $existing->id;
        try {
            $payment = Payment::query()->where('payment_no', $trade['payment_no'] ?? '')->first();
            if (! $payment) {
                throw ValidationException::withMessages(['payment' => '通知对应的支付单不存在。']);
            }
            DB::table('payment_notifications')->where('id', $notificationDbId)->update(['payment_id' => $payment->id]);
            $state = (string) ($trade['trade_state'] ?? '');
            if ($state === 'SUCCESS') {
                if ((int) ($trade['cash_amount'] ?? 0) !== $payment->cash_amount) {
                    throw ValidationException::withMessages(['payment' => '支付通知金额与支付单不一致。']);
                }
                $paidExpressPickup = null;
                $paidStoreOrder = null;
                // 「支付成功但业务未落地」的入账结果统一收集，事务提交后再走原路退款，
                // 绝不能在事务内调用外部渠道接口。
                $anomalies = [];
                DB::transaction(function () use ($payment, $trade, &$paidExpressPickup, &$paidStoreOrder, &$anomalies) {
                    // 课程支付与钱包/过期关单统一按“报名 → 支付单”加锁，避免并发回调形成循环等待。
                    $courseEnrollment = null;
                    $packageEnrollment = null;
                    if ($payment->course_enrollment_id) {
                        $courseEnrollment = CourseEnrollment::query()->lockForUpdate()->findOrFail($payment->course_enrollment_id);
                    } elseif ($payment->course_package_enrollment_id) {
                        $packageEnrollment = CoursePackageEnrollment::query()->lockForUpdate()->findOrFail($payment->course_package_enrollment_id);
                    }

                    $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                    if ($locked->status === 'succeeded') {
                        return;
                    }
                    // 已本地关闭的支付单仍可能收到渠道迟到成功（含订单取消时关单），
                    // 此时业务已不可交付，只能登记实收后原路退款，不能抛异常让回调永久失败。
                    $lateClosedPayment = $locked->status === 'closed';
                    if (! in_array($locked->status, ['pending', 'processing'], true) && ! $lateClosedPayment) {
                        throw ValidationException::withMessages(['payment' => '终态支付单不能重新置为成功。']);
                    }
                    $user = User::query()->findOrFail($locked->user_id);
                    if ($lateClosedPayment) {
                        $anomalies[] = [
                            'reason_code' => 'late_success_after_close',
                            'reason' => '支付单已关闭，渠道迟到成功款项自动原路退款。',
                        ];
                    } elseif ($locked->wallet_recharge_id) {
                        $rechargeStatus = $locked->walletRecharge?->status;
                        // 充值单已由其他支付入账时不能再重复入账，本笔支付必须原路退回。
                        if ($rechargeStatus === 'succeeded') {
                            $anomalies[] = [
                                'reason_code' => 'duplicate_payment',
                                'reason' => '钱包充值已由其他支付完成，本笔支付自动原路退款。',
                            ];
                        } elseif ($rechargeStatus !== 'pending_payment') {
                            // 充值单已过期或取消（或目标不存在），钱已实收但无法入账，同样原路退回。
                            $anomalies[] = [
                                'reason_code' => 'business_unavailable',
                                'reason' => '充值单已失效，本笔支付自动原路退款。',
                            ];
                        } else {
                            $this->recharges->settleOnline($locked->walletRecharge);
                        }
                    } elseif ($locked->second_hand_order_id) {
                        $shOrder = SecondHandOrder::query()->lockForUpdate()->findOrFail($locked->second_hand_order_id);
                        $shStatusBefore = $shOrder->status;
                        if ($shOrder->status === 'pending_payment') {
                            $shOrder->update([
                                'status' => 'paid',
                                'paid_amount' => (int) $shOrder->price + (int) $shOrder->shipping_fee,
                                'paid_at' => now(),
                                'cash_payment_method' => $locked->channel,
                            ]);
                            $shOrder->item()->update(['status' => 'reserved']);
                            $shOrder->loadMissing(['item', 'buyer', 'seller']);
                            $this->secondHandNotify->orderPaid($shOrder);
                        }
                        // 结算后仍不是 paid，说明本笔支付未生效（订单已被其他支付占用或已取消）。
                        if ($shStatusBefore !== 'pending_payment' || $shOrder->fresh()->status !== 'paid') {
                            $anomalies[] = [
                                'reason_code' => $shStatusBefore === 'paid' ? 'duplicate_payment' : 'business_unavailable',
                                'reason' => '二手订单未因本笔支付生效，本笔支付自动原路退款。',
                            ];
                        }
                    } elseif ($locked->express_pickup_order_id) {
                        $epOrder = ExpressPickupOrder::query()->lockForUpdate()->findOrFail($locked->express_pickup_order_id);
                        $epStatusBefore = $epOrder->status;
                        $paidExpressPickup = $this->expressPickup->markPaidInTransaction($epOrder, $locked->channel, (int) $locked->cash_amount);
                        // 代取单结算后仍未进入待接单，说明本笔支付没有真正换取到服务。
                        if ($epStatusBefore !== ExpressPickupOrder::STATUS_PENDING_PAYMENT
                            || $paidExpressPickup->status !== ExpressPickupOrder::STATUS_PENDING_ACCEPT) {
                            $anomalies[] = [
                                'reason_code' => $epOrder->paid_at !== null ? 'duplicate_payment' : 'business_unavailable',
                                'reason' => '代取订单未因本笔支付生效，本笔支付自动原路退款。',
                            ];
                            // 未生效的支付不能触发接单小票打印。
                            $paidExpressPickup = null;
                        }
                    } elseif ($locked->course_enrollment_id) {
                        $enrollmentStatusBefore = $courseEnrollment->status;
                        $settledEnrollment = $this->courseEnrollments->markPaidInTransaction($courseEnrollment, $locked->channel, (int) $locked->cash_amount);
                        // 钱已实收但报名没有被本笔支付激活（已取消、已过期或已由其他支付报名），原路退回。
                        if ($enrollmentStatusBefore !== CourseEnrollment::STATUS_PENDING_PAYMENT
                            || $settledEnrollment->status !== CourseEnrollment::STATUS_ACTIVE) {
                            $alreadyDelivered = in_array($enrollmentStatusBefore, [
                                CourseEnrollment::STATUS_ACTIVE,
                                CourseEnrollment::STATUS_LEARNING,
                                CourseEnrollment::STATUS_COMPLETED,
                            ], true);
                            $anomalies[] = [
                                'reason_code' => $alreadyDelivered ? 'duplicate_payment' : 'enrollment_cancelled',
                                'reason' => $alreadyDelivered
                                    ? '课程报名已由其他支付完成，本笔支付自动原路退款。'
                                    : '课程报名已取消或已过期，本笔支付自动原路退款。',
                            ];
                        }
                    } elseif ($locked->course_package_enrollment_id) {
                        $packageStatusBefore = $packageEnrollment->status;
                        $settledPackage = $this->packageEnrollments->markPaidInTransaction($packageEnrollment, $locked->channel, (int) $locked->cash_amount);
                        if ($packageStatusBefore !== CoursePackageEnrollment::STATUS_PENDING_PAYMENT
                            || $settledPackage->status !== CoursePackageEnrollment::STATUS_ACTIVE) {
                            $alreadyDelivered = in_array($packageStatusBefore, [CoursePackageEnrollment::STATUS_ACTIVE], true);
                            $anomalies[] = [
                                'reason_code' => $alreadyDelivered ? 'duplicate_payment' : 'enrollment_cancelled',
                                'reason' => $alreadyDelivered
                                    ? '课程包报名已由其他支付完成，本笔支付自动原路退款。'
                                    : '课程包报名已取消或已过期，本笔支付自动原路退款。',
                            ];
                        }
                    } elseif ($locked->community_post_pin_id) {
                        $pinStatusBefore = CommunityPostPin::query()->whereKey($locked->community_post_pin_id)->value('status');
                        $this->promotions->markPinPaidInTransaction($locked);
                        $pin = CommunityPostPin::query()->whereKey($locked->community_post_pin_id)->first(['status', 'payment_id']);
                        // 只有本笔支付把置顶单推进到待审核才算业务落地，否则是重复收款。
                        if ($pinStatusBefore !== 'pending_payment'
                            || $pin?->status !== 'pending_review'
                            || (int) $pin?->payment_id !== (int) $locked->id) {
                            $anomalies[] = [
                                'reason_code' => 'duplicate_payment',
                                'reason' => '帖子置顶已由其他支付完成，本笔支付自动原路退款。',
                            ];
                        }
                    } elseif ($locked->community_ad_campaign_id) {
                        $campaignStatusBefore = CommunityAdCampaign::query()->whereKey($locked->community_ad_campaign_id)->value('status');
                        $this->promotions->markCampaignPaidInTransaction($locked);
                        $campaign = CommunityAdCampaign::query()->whereKey($locked->community_ad_campaign_id)->first(['status', 'payment_id']);
                        if ($campaignStatusBefore !== 'pending_payment'
                            || $campaign?->status !== 'pending_review'
                            || (int) $campaign?->payment_id !== (int) $locked->id) {
                            $anomalies[] = [
                                'reason_code' => 'duplicate_payment',
                                'reason' => '社区广告投放已由其他支付完成，本笔支付自动原路退款。',
                            ];
                        }
                    } else {
                        $paidStoreOrder = $this->settlement->settleExternal($locked->order, $user, $locked->cash_amount);
                    }
                    $locked->update(['status' => 'succeeded', 'provider_trade_no' => $trade['provider_trade_no'] ?? null, 'succeeded_at' => $trade['success_time'] ?? now(), 'closed_at' => null]);
                });
                $this->splits->onPaymentSucceeded($payment->fresh());
                if ($payment->course_enrollment_id) {
                    $this->splits->settleForBusiness('course_enrollment', (int) $payment->course_enrollment_id);
                }
                // 事务已提交，非订单类支付的「已收款但业务未落地」在这里自动原路退款。
                foreach ($anomalies as $anomaly) {
                    try {
                        $this->anomalyRefunds->refund($payment->fresh(), $anomaly['reason_code'], $anomaly['reason']);
                    } catch (Throwable $exception) {
                        // 退款单自身落库失败（如唯一键冲突）时不阻断回调，必须留痕待人工核对。
                        Log::critical('非订单类支付业务未落地且自动退款创建失败，需人工处理', [
                            'payment_no' => $payment->payment_no,
                            'reason_code' => $anomaly['reason_code'],
                            'channel' => $payment->channel,
                            'amount' => (int) $payment->cash_amount,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
                if ($paidExpressPickup !== null) {
                    $this->expressPickup->printReceipt($paidExpressPickup);
                }
                if ($paidStoreOrder !== null && $paidStoreOrder->items->contains(fn ($item): bool => $item->store_id !== null)) {
                    try {
                        PrintStoreReceiptJob::dispatch($paidStoreOrder->id);
                    } catch (Throwable $exception) {
                        Log::warning('门店小票打印任务投递失败', [
                            'order' => $paidStoreOrder->public_id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            } elseif (in_array($state, ['CLOSED', 'REVOKED', 'PAYERROR'], true)) {
                DB::transaction(function () use ($payment, $state) {
                    $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                    if ($locked->status === 'succeeded') {
                        return;
                    }
                    $locked->update(['status' => $state === 'PAYERROR' ? 'failed' : 'closed', 'closed_at' => now()]);
                    if ($locked->wallet_recharge_id) {
                        $this->recharges->closeOnline($locked->walletRecharge, $state === 'PAYERROR' ? 'cancelled' : 'expired');
                    } elseif ($locked->second_hand_order_id) {
                        // 闲置订单支付关闭无需额外操作，买家可重新发起支付
                    } elseif ($locked->express_pickup_order_id) {
                        // 代取单支付关闭后保持待支付，用户可重新发起支付
                    } elseif ($locked->course_enrollment_id) {
                        // 课程报名支付关闭后保持待支付，用户可重新发起支付
                    } elseif ($locked->course_package_enrollment_id) {
                        // 课程包报名支付关闭后保持待支付，用户可重新发起支付
                    } elseif ($locked->community_post_pin_id || $locked->community_ad_campaign_id) {
                        // 社区推广支付关闭后保持待支付，用户在有效期内可重新发起支付
                    } else {
                        $this->release->close($locked->order, 'payment_provider_closed', '微信支付渠道确认交易关闭，释放订单预占资源。');
                    }
                });
            }
            DB::table('payment_notifications')->where('id', $notificationDbId)->update(['status' => 'processed', 'processed_at' => now(), 'updated_at' => now()]);
        } catch (Throwable $exception) {
            DB::table('payment_notifications')->where('id', $notificationDbId)->update(['status' => 'rejected', 'error_message' => mb_substr($exception->getMessage(), 0, 500), 'processed_at' => now(), 'updated_at' => now()]);
            throw $exception;
        }
    }
}
