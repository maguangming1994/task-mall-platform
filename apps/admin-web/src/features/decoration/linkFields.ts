import { DECORATION_LINK_OPTIONS } from './sectionRegistry'

/** 装修组件统一的跳转字段。 */
export interface DecorationLinkFields {
  link_type: string
  link_value: string
  link_scheme_id: string
  link_app_id: string
  link_path: string
}

export const EMPTY_DECORATION_LINK: DecorationLinkFields = {
  link_type: 'none',
  link_value: '',
  link_scheme_id: '',
  link_app_id: '',
  link_path: '',
}

function internalLabel(type: string): string {
  return DECORATION_LINK_OPTIONS.find((option) => option.value === type)?.label ?? type
}

/** 生成“点击跳转”输入框里的展示文案。 */
export function describeDecorationLink(fields: Partial<DecorationLinkFields>): string {
  const type = fields.link_type || 'none'
  if (type === 'custom_page') {
    return `自定义页面：${fields.link_path || fields.link_scheme_id || ''}`
  }
  if (type === 'mini_program') {
    const target = [fields.link_app_id, fields.link_path].filter(Boolean).join(' / ')
    return `其他小程序：${target || '未填写 AppID'}`
  }
  if (type === 'web') {
    return `网页：${fields.link_value || '未填写地址'}`
  }
  return internalLabel(type)
}

/** 可以复制/落地到小程序配置的链接（仅小程序类跳转有值）。 */
export function decorationLinkCopyText(fields: Partial<DecorationLinkFields>): string {
  if (fields.link_type === 'custom_page' || fields.link_type === 'mini_program') {
    return fields.link_path || ''
  }
  return ''
}
