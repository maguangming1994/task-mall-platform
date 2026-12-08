import { apiRequest } from '@/api/http'

export type PageDecorationKey = 'home' | 'community' | 'discover' | 'message' | 'mall' | 'account'

export type DecorationChannel = 'h5' | 'miniapp'

/** 页面视觉风格：v1 经典版，v2 社区新版。由后台装修方案下发，切换方案即热更新。 */
export type DecorationStyleVersion = 'v1' | 'v2'

export interface DecorationSpacing {
  top: number
  right: number
  bottom: number
  left: number
}

export interface DecorationCorners {
  top_left: number
  top_right: number
  bottom_left: number
  bottom_right: number
}

export interface DecorationStyle {
  margin: DecorationSpacing
  padding: DecorationSpacing
  radius: number
  corner_radius: boolean
  radius_corners: DecorationCorners
  opacity: number
  display_daily_start: string
  display_daily_end: string
  background_type: 'none' | 'color' | 'image' | 'gradient'
  background_color: string
  background_image: string
  background_gradient: string
  border: boolean
  border_color: string
  shadow: boolean
  channels: DecorationChannel[]
  display_start: string
  display_end: string
}

export interface DecorationSection {
  id: string
  type: string
  enabled: boolean
  style: DecorationStyle
  props: Record<string, unknown>
}

export interface DecorationPageConfig {
  name: string
  title: string
  description: string
  cover_url: string
  background_color: string
  background_url: string
  style_version?: DecorationStyleVersion
  sections: DecorationSection[]
}

export interface PageDecoration {
  schema_version: number
  pages: Record<PageDecorationKey, DecorationPageConfig>
  version: number | null
}

export function emptyDecorationPage(): DecorationPageConfig {
  return {
    name: '',
    title: '',
    description: '',
    cover_url: '',
    background_color: '',
    background_url: '',
    style_version: 'v1',
    sections: [],
  }
}

export function emptyPageDecoration(): PageDecoration {
  return {
    schema_version: 1,
    version: null,
    pages: {
      home: emptyDecorationPage(),
      community: emptyDecorationPage(),
      discover: emptyDecorationPage(),
      message: emptyDecorationPage(),
      mall: emptyDecorationPage(),
      account: emptyDecorationPage(),
    },
  }
}

/** 严格版：失败时抛错，供自动刷新判断是否需要保留当前页面配置。 */
export async function fetchPageDecoration(): Promise<PageDecoration> {
  return apiRequest<PageDecoration>({ path: '/page-decoration' })
}

export async function loadPageDecoration(): Promise<PageDecoration> {
  try {
    return await fetchPageDecoration()
  } catch {
    return emptyPageDecoration()
  }
}

/** 小程序通用 DIY 页面：按页面方案 ID 读取装修内容。 */
export interface DecorationSchemePage {
  id: string
  name: string
  page_key: string
  campus_id: number | null
  page: DecorationPageConfig
}

export async function loadDecorationScheme(id: string): Promise<DecorationPageConfig> {
  const result = await apiRequest<DecorationSchemePage>({ path: `/decoration/schemes/${encodeURIComponent(id)}` })
  return result.page
}
