import type { DecorationSection } from '@/api/decoration'

/** 渲染器支持的区块类型，未知类型不参与展示。 */
export const DECORATION_RENDERABLE_TYPES = [
  'banner', 'announcement', 'quick_grid', 'image_banner', 'image_text', 'product_grid',
  'post_list', 'task_list', 'rich_text', 'spacer', 'nav_bar', 'search_box', 'category_nav',
  'coupon', 'floating_box', 'page_title', 'list_nav', 'tag_group', 'image_group', 'button_group',
  'divider', 'activity_group', 'member_card', 'cart_entry', 'qr_code', 'location_search',
  'order_marquee', 'video', 'tab_nav', 'ad_banner', 'image_showcase', 'notice_bar', 'hot_tags',
  'title_bar', 'tile_ad', 'popup', 'brand_card', 'point_card', 'recommendation_card',
  'product_section', 'trust_card', 'today_topic', 'category_grid', 'hot_list',
  'campus_hero', 'campus_page_hero',
]

export type DecorationChannelName = 'h5' | 'miniapp'

export function currentDecorationChannel(): DecorationChannelName {
  // 与后端 X-Client-Platform 约定一致：微信小程序读 miniapp 方案，其余按 h5 处理。
  const platform = (uni.getSystemInfoSync() as { uniPlatform?: string }).uniPlatform
  return platform === 'mp-weixin' ? 'miniapp' : 'h5'
}

function parseDateTime(value: string): number {
  if (!value) return 0
  const normalized = value.length === 16 ? `${value}:00` : value
  const timestamp = Date.parse(normalized)
  return Number.isNaN(timestamp) ? 0 : timestamp
}

function withinWindow(section: DecorationSection): boolean {
  const style = section.style
  if (!style) return true
  const now = Date.now()
  const start = parseDateTime(style.display_start)
  const end = parseDateTime(style.display_end)
  if (start && now < start) return false
  if (end && now > end) return false
  return true
}

function withinDailyWindow(section: DecorationSection): boolean {
  const style = section.style
  if (!style) return true
  const start = (style.display_daily_start ?? '').trim()
  const end = (style.display_daily_end ?? '').trim()
  if (!start && !end) return true
  const toMinutes = (value: string): number | null => {
    const [hour, minute] = value.split(':').map(Number)
    if (!Number.isFinite(hour) || !Number.isFinite(minute)) return null
    return hour * 60 + minute
  }
  const now = new Date()
  const current = now.getHours() * 60 + now.getMinutes()
  const from = start ? toMinutes(start) : 0
  const to = end ? toMinutes(end) : 24 * 60 - 1
  if (from === null || to === null) return true
  return from <= to ? current >= from && current <= to : current >= from || current <= to
}

/** 区块是否在当前渠道/时间下真正可渲染，渲染器与页面判断共用同一规则。 */
export function isDecorationSectionVisible(
  section: DecorationSection,
  channel: DecorationChannelName = currentDecorationChannel(),
): boolean {
  if (section.enabled === false || !DECORATION_RENDERABLE_TYPES.includes(section.type)) return false
  const channels = section.style?.channels
  if (channels?.length && !channels.includes(channel)) return false
  if (!withinDailyWindow(section)) return false
  return withinWindow(section)
}

export function visibleDecorationSections(
  sections: DecorationSection[],
  channel: DecorationChannelName = currentDecorationChannel(),
): DecorationSection[] {
  return sections.filter((section) => isDecorationSectionVisible(section, channel))
}
