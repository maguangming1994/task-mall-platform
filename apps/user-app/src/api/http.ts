import { clientPlatform } from '@/platform/runtime'
import { handleModuleDisabled } from '@/utils/moduleDisabled'
import { handleCampusGate } from '@/utils/campusGate'

export interface ApiEnvelope<T> {
  code: string
  message: string
  data: T
  request_id: string
}

export interface ApiErrorPayload {
  code: string
  message: string
  details?: Record<string, unknown>
  request_id?: string
}

export class ApiError extends Error {
  constructor(
    public readonly code: string,
    message: string,
    public readonly statusCode: number,
    public readonly details?: Record<string, unknown>,
  ) {
    super(message)
    this.name = 'ApiError'
  }
}

let defaultApiBaseUrl = 'https://rwsc.jxgxnxs.cn/api/v1'
// #ifdef H5
defaultApiBaseUrl = '/api/v1'
// #endif

const apiBaseUrl = import.meta.env.VITE_API_BASE_URL || defaultApiBaseUrl

export function apiUrl(path: string) {
  return `${apiBaseUrl}${path}`
}

// 小程序运行时没有 URLSearchParams，统一用该函数拼接查询串（跳过空值）
export function toQueryString(params: Record<string, unknown>): string {
  const parts: string[] = []
  for (const [k, v] of Object.entries(params)) {
    if (v === undefined || v === null || v === '') continue
    parts.push(`${encodeURIComponent(k)}=${encodeURIComponent(String(v))}`)
  }
  return parts.join('&')
}

export function resolveApiAssetUrl(value?: string | null) {
  const url = String(value ?? '').trim()
  // /static/ 是应用内置静态资源（H5 站点根目录 / 小程序安装包内），不能被拼成 API 域名。
  if (!url || url.startsWith('/static/') || /^(?:https?:|data:|blob:|wxfile:)/i.test(url) || !url.startsWith('/')) {
    // 二手闲置、聊天商品卡等接口返回媒体资源 public_id，需要换成可访问的媒体地址。
    if (/^[0-9A-HJKMNP-TV-Z]{26}$/.test(url)) return `${apiBaseUrl}/media/assets/${url}`
    return url
  }

  const origin = apiBaseUrl.match(/^(https?:\/\/[^/]+)/i)?.[1]
  return origin ? `${origin}${url}` : url
}

const deviceStorageKey = 'task_mall_device_id'
const campusStorageKey = 'task_mall_selected_campus'
// 圈子壳上下文（与 stores/circle 的 ACTIVE_CIRCLE_STORAGE_KEY 保持一致）
const activeCircleStorageKey = 'task_mall_active_circle'

function activeCircleHeader(): Record<string, string> {
  try {
    const stored = uni.getStorageSync(activeCircleStorageKey)
    if (stored && typeof stored === 'object' && typeof (stored as { id?: unknown }).id === 'string' && (stored as { id: string }).id) {
      return { 'X-Circle-Id': (stored as { id: string }).id, 'X-Entry-Channel': 'circle' }
    }
  } catch {
    // ignore storage errors
  }
  return {}
}

function getDeviceId() {
  const stored = uni.getStorageSync(deviceStorageKey)
  if (typeof stored === 'string' && stored.length >= 8) {
    return stored
  }

  const generated = `device-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`
  uni.setStorageSync(deviceStorageKey, generated)
  return generated
}

interface ApiRequestOptions {
  path: string
  method?: 'GET' | 'POST' | 'PUT' | 'DELETE'
  data?: string | Record<string, unknown> | ArrayBuffer
  accessToken?: string | null
  headers?: Record<string, string>
}

interface UserSession {
  accessToken: string
  refreshToken: string
  expiresAt: number
  user: { id: string } | null
  refreshSession(): Promise<void>
  clear(): void
}

let session: UserSession | undefined
export function registerUserSession(store: UserSession) {
  session = store
}

// 只为当前用户的 GET 续期，商家、运营和匿名请求独立处理。写入操作不自动重放。
export function apiRequest<T>(options: ApiRequestOptions): Promise<T> {
  if (session && options.accessToken && options.accessToken === session.accessToken
      && (!options.method || options.method === 'GET') && !options.headers?.Authorization) {
    return readWithSession<T>(options, session)
  }
  return sendRequest<T>(options)
}

async function readWithSession<T>(options: ApiRequestOptions, auth: UserSession): Promise<T> {
  const owner = auth.user?.id
  const sameUser = () => !!auth.accessToken && owner === auth.user?.id
  const changed = () => new ApiError('ACCOUNT_CHANGED', '登录账号已切换，请重新加载。', 0)
  async function renew() {
    const original = auth.refreshToken
    try {
      await auth.refreshSession()
    } catch (error) {
      if (!sameUser() || auth.refreshToken !== original) throw changed()
      if (error instanceof ApiError && error.statusCode === 401) {
        auth.clear()
        throw error
      }
      throw new ApiError('REFRESH_UNAVAILABLE', '暂时无法更新登录状态，请重试', 0)
    }
    if (!sameUser()) throw changed()
  }

  const expired = auth.expiresAt > 0 && auth.expiresAt <= Date.now() && !!auth.refreshToken
  if (expired) await renew()
  for (let attempt = 0; ; attempt++) {
    const sent = auth.accessToken
    try {
      const result = await sendRequest<T>({ ...options, accessToken: sent })
      if (!sameUser()) throw changed()
      return result
    } catch (error) {
      if (!(error instanceof ApiError && error.statusCode === 401)) throw error
      if (!sameUser()) throw changed()
      if (attempt || expired || !auth.refreshToken) {
        if (auth.accessToken === sent) auth.clear()
        throw error
      }
      // 另一请求可能已在当前请求返回前完成续期。
      if (sent === auth.accessToken) await renew()
    }
  }
}

function sendRequest<T>(options: ApiRequestOptions): Promise<T> {
  return new Promise((resolve, reject) => {
    const channel = options.path.startsWith('/campus-channel/')
    uni.request({
      url: `${apiBaseUrl}${options.path}`,
      method: options.method || 'GET',
      data: options.data,
      header: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Client-Platform': clientPlatform,
        'X-Device-Id': getDeviceId(),
        ...(!channel && uni.getStorageSync(campusStorageKey)?.id ? { 'X-Campus-Id': uni.getStorageSync(campusStorageKey).id } : {}),
        ...(channel ? {} : activeCircleHeader()),
        ...(options.accessToken ? { Authorization: `Bearer ${options.accessToken}` } : {}),
        ...options.headers,
      },
      success(response) {
        if (response.statusCode === 204) {
          resolve(undefined as T)
          return
        }

        if (response.statusCode >= 200 && response.statusCode < 300) {
          const body = response.data as ApiEnvelope<T> | T
          // 兼容未包裹 data 的扁平响应（如 /system/version），否则页面只能拿到 undefined。
          const wrapped = body !== null && typeof body === 'object' && !Array.isArray(body) && 'data' in (body as Record<string, unknown>)
          resolve(wrapped ? (body as ApiEnvelope<T>).data : body as T)
          return
        }

        const payload = response.data as ApiErrorPayload
        // 模块门禁：统一中性提示 + 刷新开关 + 广播占位事件，随后照常 reject 供调用方终止流程
        if (payload.code === 'MODULE_DISABLED') {
          const moduleCode = payload.details && typeof payload.details.module === 'string'
            ? payload.details.module
            : undefined
          handleModuleDisabled(moduleCode)
        }
        // 校区门禁：统一广播，由 App.vue 提示并引导到绑校页（可取消继续浏览）
        if (payload.code === 'CAMPUS_NOT_BOUND' || payload.code === 'CAMPUS_PROFILE_INCOMPLETE') {
          handleCampusGate(payload.code)
        }
        reject(new ApiError(
          payload.code || 'REQUEST_FAILED',
          payload.message || '请求失败，请稍后重试。',
          response.statusCode,
          payload.details,
        ))
      },
      fail(error) {
        // 不把 request:fail 之类的运行时错误串直接暴露给用户。
        console.warn('[api] 网络请求失败', error?.errMsg || error)
        reject(new ApiError('NETWORK_ERROR', '网络连接失败，请检查网络后重试。', 0))
      },
    })
  })
}
