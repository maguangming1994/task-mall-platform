import { resolveApiAssetUrl } from '@/api/http'
import { getShareQrCode, type ShareQrTargetType } from '@/api/share'

/** 海报二维码渲染数据：小程序码优先，拿不到时退回 H5 链接本地生成二维码 */
export interface PosterQr {
  /** 小程序码图片临时路径 */
  imagePath?: string
  /** 回退用的 H5 链接 */
  link?: string
}

// 小程序码优先：页面加载时预取；打开海报最多等待 1.2 秒，超时立即回退 H5 二维码，保证海报快速出图。
const OPEN_WAIT_MS = 1200
const API_TIMEOUT_MS = 8000
const IMAGE_TIMEOUT_MS = 3000
const CACHE_TTL_MS = 5 * 60 * 1000
const cache = new Map<string, { expiresAt: number; value: PosterQr }>()
const pending = new Map<string, Promise<PosterQr>>()

/**
 * 页面数据加载完成后预取小程序码，用户点击“生成海报”时通常可直接命中缓存。
 * 预取失败不缓存，打开海报时仍会重新尝试小程序码。
 */
export function prefetchPosterQr(
  type: ShareQrTargetType | undefined,
  id: string | undefined,
  fallbackLink: string,
  shareToken = '',
  accessToken?: string | null,
): void {
  if (!type || !id) return
  void requestPosterQr(type, id, fallbackLink, shareToken, OPEN_WAIT_MS, accessToken)
}

/**
 * 解析海报二维码。
 *
 * 优先使用微信小程序码（扫码直接进入小程序页面）；
 * 小程序未配置、未发布或超时才回退 H5 链接二维码。
 */
export async function loadPosterQr(
  type: ShareQrTargetType | undefined,
  id: string | undefined,
  fallbackLink: string,
  shareToken = '',
  accessToken?: string | null,
): Promise<PosterQr> {
  if (!type || !id) return { link: fallbackLink }

  return requestPosterQr(type, id, fallbackLink, shareToken, OPEN_WAIT_MS, accessToken)
}

async function requestPosterQr(
  type: ShareQrTargetType,
  id: string,
  fallbackLink: string,
  shareToken: string,
  waitMs: number,
  accessToken?: string | null,
): Promise<PosterQr> {
  const cacheKey = `${type}:${id}:${shareToken}`
  const cached = cache.get(cacheKey)
  if (cached && cached.expiresAt > Date.now()) return cached.value

  let task = pending.get(cacheKey)
  if (!task) {
    task = resolvePosterQr(type, id, fallbackLink, shareToken, accessToken)
      .then((value) => {
        // 只缓存真正拿到的小程序码，H5 兜底不缓存，下次仍优先尝试小程序码。
        if (value.imagePath) cache.set(cacheKey, { expiresAt: Date.now() + CACHE_TTL_MS, value })
        return value
      })
      .finally(() => { pending.delete(cacheKey) })
    pending.set(cacheKey, task)
  }

  // 预取可能仍在进行中，这里最多等待 waitMs，超时立即回退，后台任务继续完成后供下次使用。
  return waitWithFallback(task, waitMs, fallbackLink)
}

async function resolvePosterQr(
  type: ShareQrTargetType,
  id: string,
  fallbackLink: string,
  shareToken: string,
  accessToken?: string | null,
): Promise<PosterQr> {
  try {
    const response = await withTimeout(getShareQrCode(type, id, shareToken, accessToken), API_TIMEOUT_MS)
    if (response.mode === 'mini') {
      const source = miniCodeSource(response.image_base64, response.image_url)
      const imagePath = await withTimeout(toTempPath(resolveApiAssetUrl(source)), IMAGE_TIMEOUT_MS)
      if (imagePath) return { imagePath }
    }
    if (response.link) return { link: response.link }
  } catch {
    // 接口失败或超时：回退 H5 二维码
  }

  return { link: fallbackLink }
}

function waitWithFallback(task: Promise<PosterQr>, timeoutMs: number, fallbackLink: string): Promise<PosterQr> {
  return new Promise<PosterQr>((resolve) => {
    const timer = setTimeout(() => resolve({ link: fallbackLink }), timeoutMs)
    task.then(
      (value) => { clearTimeout(timer); resolve(value) },
      () => { clearTimeout(timer); resolve({ link: fallbackLink }) },
    )
  })
}

function withTimeout<T>(task: Promise<T>, timeoutMs: number): Promise<T> {
  return new Promise<T>((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error('分享二维码请求超时')), timeoutMs)
    task.then(
      (value) => { clearTimeout(timer); resolve(value) },
      (error) => { clearTimeout(timer); reject(error) },
    )
  })
}

/** H5 用 base64 绘制避免画布跨域污染；小程序用 HTTP 地址（getImageInfo 更稳定） */
function miniCodeSource(base64: string | null, url: string | null): string {
  // #ifdef H5
  if (base64) return base64
  // #endif
  return url || ''
}

// getImageInfo 在图片源异常时可能一直不回调，必须加超时兜底。
function toTempPath(src: string): Promise<string> {
  if (!src) return Promise.resolve('')

  return new Promise((resolve) => {
    const timer = setTimeout(() => resolve(''), IMAGE_TIMEOUT_MS)
    uni.getImageInfo({
      src,
      success: (info) => { clearTimeout(timer); resolve(info.path || '') },
      fail: () => { clearTimeout(timer); resolve('') },
    })
  })
}
