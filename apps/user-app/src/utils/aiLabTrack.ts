/**
 * AI 实验室入口与生成漏斗埋点。
 *
 * 小程序端优先上报微信自定义分析（wx.reportEvent）；
 * 同时写入本地环形缓冲，便于开发期核对事件与参数。
 * 上报失败不影响业务主流程。
 */
export type AiLabTrackEvent =
  | 'entry_exposure'
  | 'entry_click'
  | 'page_view'
  | 'capability_click'
  | 'generate_submit'
  | 'generate_success'
  | 'generate_fail'
  | 'quota_exhausted'
  | 'tasks_view'
  | 'credit_page_view'
  | 'credit_purchase_submit'
  | 'credit_purchase_success'
  | 'credit_purchase_fail'
  | 'replica_page_view'
  | 'replica_link_resolve'
  | 'replica_upload'
  | 'replica_source_ready'

export type AiLabTrackParams = Record<string, string | number | boolean | null | undefined>

const BUFFER_KEY = 'ai_lab_track_buffer'
const BUFFER_LIMIT = 60

declare const wx: { reportEvent?: (eventId: string, data?: Record<string, unknown>) => void }

export function trackAiLab(event: AiLabTrackEvent, params: AiLabTrackParams = {}) {
  const eventId = `ai_lab_${event}`
  const clean: Record<string, string | number> = {}
  Object.entries(params).forEach(([key, value]) => {
    if (value === undefined || value === null) return
    clean[key] = typeof value === 'boolean' ? (value ? 1 : 0) : value
  })
  const payload = { ...clean, event_time: Date.now() }

  try {
    if (typeof wx !== 'undefined' && typeof wx.reportEvent === 'function') {
      wx.reportEvent(eventId, payload)
    }
  } catch {
    // 埋点失败不阻断用户操作
  }

  try {
    const stored = uni.getStorageSync(BUFFER_KEY)
    const list = Array.isArray(stored) ? stored : []
    list.push({ event: eventId, ...payload })
    uni.setStorageSync(BUFFER_KEY, list.slice(-BUFFER_LIMIT))
  } catch {
    // 本地缓冲仅用于排查，失败忽略
  }

  if (import.meta.env.MODE === 'development') {
    console.info('[ai-lab-track]', eventId, payload)
  }
}