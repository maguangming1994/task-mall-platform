import {
  getWechatSubscriptionOptions,
  recordWechatSubscriptionResults,
  type NotificationSubscriptionContext,
  type WechatSubscriptionOptions,
} from '@/api/notifications'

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
      // 已授权但次数用尽时允许再次申请；被微信封禁的模板不再打扰用户。
      return grant.status !== 'ban' && grant.available_count <= 0
    })
    .slice(0, 3)
}

/** 页面加载时预取指定分组的模板，失败时静默降级。 */
export async function primeSubscription(token: string, context: NotificationSubscriptionContext): Promise<void> {
  // #ifndef MP-WEIXIN
  return
  // #endif
  // #ifdef MP-WEIXIN
  if (!token) return
  try {
    cachedTemplateIds[context] = selectTemplateIds(await getWechatSubscriptionOptions(token), context)
  } catch {
    cachedTemplateIds[context] = []
  }
  // #endif
}

/** 在用户点击回调中同步调用，拉起微信一次性订阅授权面板。 */
export function requestSubscription(token: string, context: NotificationSubscriptionContext): void {
  void requestSubscriptionAndWait(token, context)
}

/**
 * 与 requestSubscription 相同，但会等待用户选择结果并写入授权，
 * 供需要确保授权在提交前完成记录的场景使用（例如发布帖子后接收评论提醒）。
 */
export async function requestSubscriptionAndWait(token: string, context: NotificationSubscriptionContext): Promise<void> {
  // #ifndef MP-WEIXIN
  return
  // #endif
  // #ifdef MP-WEIXIN
  if (!token) return
  if (!cachedTemplateIds[context].length) {
    await primeSubscription(token, context)
    return
  }
  const templateIds = cachedTemplateIds[context].slice(0, 3)
  cachedTemplateIds[context] = []
  await new Promise<void>((resolve) => {
    uni.requestSubscribeMessage({
      tmplIds: templateIds,
      success: (result) => {
        const payload = result as unknown as Record<string, unknown>
        const statuses = templateIds.map((templateId) => ({
          template_id: templateId,
          status: String(payload[templateId] || 'reject'),
        }))
        recordWechatSubscriptionResults(
          token,
          statuses,
          `wechat-subscription-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`,
        ).catch(() => undefined).finally(() => resolve())
      },
      fail: () => {
        void primeSubscription(token, context)
        resolve()
      },
    })
  })
  // #endif
}

/** 页面加载时预取社区互动模板，失败时静默降级。 */
export async function primeCommunitySubscription(token: string): Promise<void> {
  return primeSubscription(token, 'community')
}

/** 在用户点击回调中同步调用，拉起社区互动订阅授权面板。 */
export function requestCommunitySubscription(token: string): void {
  requestSubscription(token, 'community')
}

/** 社区互动订阅授权，等待用户选择结果后返回。 */
export async function requestCommunitySubscriptionAndWait(token: string): Promise<void> {
  return requestSubscriptionAndWait(token, 'community')
}
