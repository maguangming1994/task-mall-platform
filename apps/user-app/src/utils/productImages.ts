import { ref } from 'vue'
import { resolveApiAssetUrl } from '@/api/http'
import type { MallProduct } from '@/api/products'

export function categoryArt(category?: string | null) {
  if (/图书|学习|文具|教材|书籍/.test(category || '')) return '/static/icons/cat-study.svg'
  if (/礼品|礼物|礼包/.test(category || '')) return '/static/mine/gift.svg'
  if (/卡券|代金券|兑换券/.test(category || '')) return '/static/mine/pay-bank.svg'
  return ''
}

export function failedImageSource(event: { currentTarget?: unknown }): string {
  const target = event.currentTarget as { dataset?: { src?: unknown } } | null | undefined
  const src = target?.dataset?.src
  return typeof src === 'string' ? src : ''
}

export function useProductImages() {
  const failed = ref(new Set<string>())
  function sources(product?: MallProduct, preferred?: string | null) {
    const candidates = [preferred, ...(product?.gallery_images || []).map(image => image.url), product?.cover_file_id]
    return [...new Set(candidates.map(value => resolveApiAssetUrl(value)).filter((url): url is string => !!url && !failed.value.has(url)))]
  }
  function markFailed(url?: string) {
    if (url) failed.value.add(url)
  }
  return { sources, markFailed, resetImages: () => failed.value.clear() }
}
