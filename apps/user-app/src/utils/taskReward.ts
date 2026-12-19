import type { TaskReward } from '@/api/tasks'

/** 奖励文案统一口径：积分标「积分」，余额由分转元并标「余额」，优惠券按张标注。 */
export function taskRewardText(reward?: TaskReward | null): string {
  if (!reward) return '任务奖励'
  if (reward.type === 'points') return `+${reward.points ?? 0} 积分`
  if (reward.type === 'wallet_balance') return `+¥${((reward.balance_amount ?? 0) / 100).toFixed(2)} 余额`
  const quantity = reward.quantity ?? 1
  return quantity > 1 ? `优惠券 ×${quantity}` : '优惠券'
}

/** 各奖励自带金额符号，用顿号分隔，超出展示上限时补充总项数。 */
export function taskRewardSummary(rewards?: TaskReward[] | null, max = 2): string {
  const list = (rewards ?? []).filter(Boolean)
  if (!list.length) return '任务奖励'
  const texts = list.slice(0, max).map(taskRewardText)
  const summary = texts.join('、')
  return list.length > texts.length ? `${summary} 等${list.length}项` : summary
}
