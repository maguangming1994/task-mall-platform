export interface ExternalTextSegment {
  type: 'text' | 'url'
  value: string
}

const URL_CANDIDATE_PATTERN = /https?:\/\/[^\s<>"'\\，。！？；：、（）【】]+/gi
const TRAILING_URL_PUNCTUATION = /[，。！？；：、,.!?;:)\]}>》】」』]+$/

/** 仅接受可直接打开或复制的 HTTP/HTTPS 地址，其他协议一律按普通文本处理。 */
export function safeHttpUrl(value?: string | null): string {
  const url = (value || '').trim()
  const match = /^https?:\/\/([^\s/?#]+)(?:[\/?#][^\s]*)?$/i.exec(url)
  if (!match || !match[1] || match[1].includes('@') || /[<>"'\\]/.test(url)) return ''
  return url
}

export function externalLinkHost(value: string): string {
  const url = safeHttpUrl(value)
  return url ? /^https?:\/\/([^\s/?#]+)/i.exec(url)?.[1] || '' : ''
}

/** 将正文拆成纯文本和链接片段，句末标点仍保留在普通文本中。 */
export function splitContentByUrl(content: string): ExternalTextSegment[] {
  if (!content) return []
  const segments: ExternalTextSegment[] = []
  let cursor = 0
  for (const match of content.matchAll(URL_CANDIDATE_PATTERN)) {
    const start = match.index ?? 0
    const url = match[0].replace(TRAILING_URL_PUNCTUATION, '')
    if (!safeHttpUrl(url)) continue
    if (start > cursor) segments.push({ type: 'text', value: content.slice(cursor, start) })
    segments.push({ type: 'url', value: url })
    cursor = start + url.length
  }
  if (cursor < content.length) segments.push({ type: 'text', value: content.slice(cursor) })
  return segments
}

export async function openExternalLink(value: string): Promise<void> {
  const url = safeHttpUrl(value)
  if (!url) {
    uni.showToast({ title: '仅支持打开 http/https 链接', icon: 'none' })
    return
  }
  const host = externalLinkHost(url)
  let action: 'open' | 'copy' = 'copy'
  let prompt = `当前平台不能直接打开外部网站：\n${host}\n确认后复制链接，请在浏览器中打开。`
  let confirmText = '复制链接'
  // #ifdef H5
  action = 'open'
  prompt = `即将打开外部网站：\n${host}\n请确认你信任该网站，并注意保护个人信息。`
  confirmText = '打开链接'
  // #endif
  const result = await uni.showModal({ title: '外部链接安全提示', content: prompt, confirmText })
  if (!result.confirm) return
  if (action === 'open') {
    // #ifdef H5
    window.open(url, '_blank', 'noopener,noreferrer')
    return
    // #endif
  }
  // #ifndef H5
  uni.setClipboardData({
    data: url,
    success: () => uni.showToast({ title: '链接已复制，请在浏览器中打开', icon: 'none' }),
    fail: () => uni.showToast({ title: '复制失败，请稍后重试', icon: 'none' }),
  })
  // #endif
}
