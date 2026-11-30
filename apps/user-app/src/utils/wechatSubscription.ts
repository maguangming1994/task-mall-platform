import {
  getWechatSubscriptionOptions,
  recordWechatSubscriptionResults,
  type NotificationSubscriptionContext,
  type WechatSubscriptionOptions,
  type WechatSubscriptionResult,
} from '@/api/notifications'
import { ApiError } from '@/api/http'

type SubscriptionUserId = string | number | undefined
interface PendingSubscriptionResults { request_id: string; results: WechatSubscriptionResult[] }

/** 与消息中心共用同一份待同步记录，任一场景产生的授权结果都能被补同步。 */
function pendingStorageKey(userId: string | number) { return `task_mall_wechat_subscription_results:${userId}` }

/** 模板失效等 4xx 终态错误不再重试，其余错误保留记录等待网络恢复后补同步。 */
function isTerminalSyncFailure(error: unknown) {
  return error instanceof ApiError
    && error.statusCode >= 400
    && error.statusCode < 500
    && ![401, 408, 425, 429].includes(error.statusCode)
}

function savePendingResults(userId: SubscriptionUserId, payload: PendingSubscriptionResults) {
  if (userId === undefined || userId === '') return
  uni.setStorageSync(pendingStorageKey(userId), payload)
}

function clearPendingResults(userId: SubscriptionUserId, requestId: string) {
  if (userId === undefined || userId === '') return
  const stored = uni.getStorageSync(pendingStorageKey(userId)) as PendingSubscriptionResults | ''
  // 只清理本次请求的记录，避免误删更新的一次授权结果。
  if (stored && typeof stored === 'object' && stored.request_id === requestId) {
    uni.removeStorageSync(pendingStorageKey(userId))
  }
}

/** 补同步上次未上报成功的授权结果，失败时保留记录等待下次重试。 */
export async function syncPendingSubscriptionResults(token: string, userId: SubscriptionUserId): Promise<void> {
  if (!token || userId === undefined || userId === '') return
  const stored = uni.getStorageSync(pendingStorageKey(userId)) as PendingSubscriptionResults | ''
  if (!stored || typeof stored !== 'object' || !stored.request_id || !Array.isArray(stored.results)) return
  try {
    await recordWechatSubscriptionResults(token, stored.results, stored.request_id)
    uni.removeStorageSync(pendingStorageKey(userId))
  } catch (error) {
    if (isTerminalSyncFailure(error)) uni.removeStorageSync(pendingStorageKey(userId))
  }
}

/**
 * 小程序订阅授权。
 *
 * 微信要求 requestSubscribeMessage 必须在用户点击回调中同步调用，因此这里把模板 ID
 * 预先缓存在页面加载时拉取，点击时直接拉起授权面板，不阻塞主流程。
 * 按 task / order / community 分组缓存，避免一次申请过多模板（微信单次最多 3 个）。
 */
const cachedTemplateIds: Record<NotificationSubscriptionContext, string[]> = {
  task: [],
  order: [],
  community: [],
}

function selectTemplateIds(options: WechatSubscriptionOptions, context: NotificationSubscriptionContext): string[] {
  const group = options.groups.find((item) => item.context === context)
  if (!group) return []
  const grants = new Map(group.grants.map((grant) => [grant.template_id, grant]))

  return [...new Set(group.template_ids)]
    .filter((templateId) => {
      const grant = grants.get(templateId)
      if (!grant || grant.status === 'not_requested') return true
      // 已授权但次数用尽时允许再次申请；用户明确拒绝过（reject）或在微信中关闭（ban）
      // 的模板不再随业务流程反复弹出，仍可在消息中心手动补充授权。
      return grant.status !== 'ban' && grant.status !== 'reject' && grant.available_count <= 0
    })
    .slice(0, 3)
}

/** 指定分组当前是否存在需要补充授权的模板，用于决定是否展示授权入口。 */
export function hasSubscriptionTemplates(context: NotificationSubscriptionContext): boolean {
  return cachedTemplateIds[context].length > 0
}

/** 页面加载时预取指定分组的模板，失败时静默降级。 */
export async function primeSubscription(token: string, context: NotificationSubscriptionContext, userId?: SubscriptionUserId): Promise<void> {
  // #ifndef MP-WEIXIN
  return
  // #endif
  // #ifdef MP-WEIXIN
  if (!token) return
  // 预取模板前先补同步历史授权结果，保证余额判断基于最新数据。
  await syncPendingSubscriptionResults(token, userId)
  try {
    cachedTemplateIds[context] = selectTemplateIds(await getWechatSubscriptionOptions(token), context)
  } catch {
    cachedTemplateIds[context] = []
  }
  // #endif
}

/** 在用户点击回调中同步调用，拉起微信一次性订阅授权面板。 */
export function requestSubscription(token: string, context: NotificationSubscriptionContext, userId?: SubscriptionUserId): void {
  void requestSubscriptionAndWait(token, context, userId)
}

/**
 * 与 requestSubscription 相同，但会等待用户选择结果并写入授权，
 * 供需要确保授权在提交前完成记录的场景使用（例如发布帖子后接收评论提醒）。
 *
 * 返回用户本次是否至少同意了一个模板。缓存为空时会先补一次预取，
 * 预取到模板后仍然弹出授权面板，避免「静默跳过、用户永远看不到提醒授权」。
 */
export async function requestSubscriptionAndWait(token: string, context: NotificationSubscriptionContext, userId?: SubscriptionUserId): Promise<boolean> {
  // #ifndef MP-WEIXIN
  return false
  // #endif
  // #ifdef MP-WEIXIN
  if (!token) return false
  if (!cachedTemplateIds[context].length) await primeSubscription(token, context, userId)
  const templateIds = cachedTemplateIds[context].slice(0, 3)
  if (!templateIds.length) return false
  cachedTemplateIds[context] = []
  return new Promise<boolean>((resolve) => {
    uni.requestSubscribeMessage({
      tmplIds: templateIds,
      success: (result) => {
        const payload = result as unknown as Record<string, unknown>
        const statuses = templateIds.map((templateId) => ({
          template_id: templateId,
          status: String(payload[templateId] || 'reject'),
        }))
        const accepted = statuses.some((item) => item.status === 'accept' || item.status === 'acceptWithAudio')
        const requestId = `wechat-subscription-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
        // 先落本地再上报：网络异常时保留记录，由下次预取或消息中心自动补同步。
        savePendingResults(userId, { request_id: requestId, results: statuses })
        recordWechatSubscriptionResults(token, statuses, requestId)
          .then(() => clearPendingResults(userId, requestId))
          .catch((error) => { if (isTerminalSyncFailure(error)) clearPendingResults(userId, requestId) })
          .finally(() => resolve(accepted))
      },
      fail: () => {
        void primeSubscription(token, context, userId)
        resolve(false)
      },
    })
  })
  // #endif
}

/** 页面加载时预取社区互动模板，失败时静默降级。 */
export async function primeCommunitySubscription(token: string, userId?: SubscriptionUserId): Promise<void> {
  return primeSubscription(token, 'community', userId)
}

/** 在用户点击回调中同步调用，拉起社区互动订阅授权面板。 */
export function requestCommunitySubscription(token: string, userId?: SubscriptionUserId): void {
  requestSubscription(token, 'community', userId)
}

/** 社区互动订阅授权，等待用户选择结果后返回是否至少同意了一个模板。 */
export async function requestCommunitySubscriptionAndWait(token: string, userId?: SubscriptionUserId): Promise<boolean> {
  return requestSubscriptionAndWait(token, 'community', userId)
}
