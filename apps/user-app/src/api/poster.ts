import { apiRequest } from '@/api/http'

export type PosterBackgroundType = 'gradient' | 'image' | 'solid'

export interface PosterTemplate {
  public_id: string
  code: string
  name: string
  canvas_width: number
  canvas_height: number
  background_type: PosterBackgroundType
  background_value: Record<string, unknown> | null
  banner_config: Record<string, unknown> | null
  body_config: Record<string, unknown> | null
  qrcode_config: Record<string, unknown> | null
  custom_params?: Record<string, string> | null
}

export interface PosterTemplateResponse {
  template: PosterTemplate
  matched_date: string
  is_date_specific: boolean
}

export function getPosterTemplate(code: string, date?: string, campusId?: number | null) {
  const params = new URLSearchParams()
  if (date) params.set('date', date)
  if (campusId) params.set('campus_id', String(campusId))
  const query = params.toString()
  const path = `/poster-templates/${code}${query ? `?${query}` : ''}`
  return apiRequest<PosterTemplateResponse>({ path })
}

export interface PosterBackgroundImage {
  path: string
  width: number
  height: number
}

const TEMPLATE_WAIT_MS = 1500
const BACKGROUND_WAIT_MS = 1500
const TEMPLATE_CACHE_TTL_MS = 60 * 1000
const BACKGROUND_CACHE_TTL_MS = 10 * 60 * 1000
const templateCache = new Map<string, { expiresAt: number; value: PosterTemplate }>()
const templatePending = new Map<string, Promise<PosterTemplate | null>>()
const backgroundCache = new Map<string, { expiresAt: number; value: PosterBackgroundImage }>()
const backgroundPending = new Map<string, Promise<PosterBackgroundImage | null>>()

/** 模板请求在页面加载和打开弹层之间共享，避免重复等待同一接口。 */
export function getCachedPosterTemplate(code: string, campusId?: number | null, date?: string): Promise<PosterTemplate | null> {
  const key = `${code}:${campusId ?? 0}:${date ?? ''}`
  const cached = templateCache.get(key)
  if (cached && cached.expiresAt > Date.now()) return Promise.resolve(cached.value)
  const existing = templatePending.get(key)
  if (existing) return existing

  const task = withTimeout(getPosterTemplate(code, date, campusId), TEMPLATE_WAIT_MS)
    .then((response) => {
      const value = response.template
      templateCache.set(key, { expiresAt: Date.now() + TEMPLATE_CACHE_TTL_MS, value })
      return value
    })
    .catch(() => null)
    .finally(() => { templatePending.delete(key) })
  templatePending.set(key, task)
  return task
}

/** 页面数据就绪后提前拉模板和背景图，点击“生成海报”时直接复用。 */
export function prefetchPosterTemplate(code: string, campusId?: number | null): void {
  void getCachedPosterTemplate(code, campusId).then((template) => {
    if (template) void getPosterBackground(template)
  })
}

/** 背景图按 URL 缓存；失败不缓存，下次打开可重试。 */
export function getPosterBackground(template: PosterTemplate): Promise<PosterBackgroundImage | null> {
  if (template.background_type !== 'image') return Promise.resolve(null)
  const url = String((template.background_value?.image_url ?? template.background_value?.url) || '').trim()
  if (!url) return Promise.resolve(null)
  const cached = backgroundCache.get(url)
  if (cached && cached.expiresAt > Date.now()) return Promise.resolve(cached.value)
  const existing = backgroundPending.get(url)
  if (existing) return existing

  const task = withTimeout(new Promise<PosterBackgroundImage | null>((resolve) => {
    uni.getImageInfo({
      src: url,
      success: (info) => resolve({ path: info.path, width: info.width, height: info.height }),
      fail: () => resolve(null),
    })
  }), BACKGROUND_WAIT_MS).then((value) => {
    if (value) backgroundCache.set(url, { expiresAt: Date.now() + BACKGROUND_CACHE_TTL_MS, value })
    return value
  }).catch(() => null).finally(() => { backgroundPending.delete(url) })
  backgroundPending.set(url, task)
  return task
}

function withTimeout<T>(task: Promise<T>, timeoutMs: number): Promise<T> {
  return new Promise<T>((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error('海报资源加载超时')), timeoutMs)
    task.then(
      (value) => { clearTimeout(timer); resolve(value) },
      (error) => { clearTimeout(timer); reject(error) },
    )
  })
}
