import type { CSSProperties } from 'react'
import type { DecorationSection } from '../../api/admin'
import { createDecorationStyle } from './sectionRegistry'

/** 后台数值以 1 单位 ≈ 0.5px 缩放，让手机画布更接近用户端 rpx 视觉。 */
export function sectionOuterStyle(section: DecorationSection): CSSProperties {
  const style = section.style ?? createDecorationStyle()
  const unit = (value: number) => `${value / 2}px`
  const background: CSSProperties = style.background_type === 'color' && style.background_color
    ? { backgroundColor: style.background_color }
    : style.background_type === 'image' && style.background_image
      ? { backgroundImage: `url(${style.background_image})`, backgroundSize: 'cover', backgroundPosition: 'center' }
      : style.background_type === 'gradient' && style.background_gradient
        ? { backgroundImage: style.background_gradient }
        : {}

  return {
    marginTop: unit(style.margin.top),
    marginRight: unit(style.margin.right),
    marginBottom: unit(style.margin.bottom),
    marginLeft: unit(style.margin.left),
    paddingTop: unit(style.padding.top),
    paddingRight: unit(style.padding.right),
    paddingBottom: unit(style.padding.bottom),
    paddingLeft: unit(style.padding.left),
    ...(style.corner_radius && style.radius_corners
      ? {
        borderTopLeftRadius: unit(style.radius_corners.top_left),
        borderTopRightRadius: unit(style.radius_corners.top_right),
        borderBottomLeftRadius: unit(style.radius_corners.bottom_left),
        borderBottomRightRadius: unit(style.radius_corners.bottom_right),
      }
      : { borderRadius: unit(style.radius) }),
    opacity: (style.opacity ?? 100) / 100,
    border: style.border ? `1px solid ${style.border_color || '#E7EBF2'}` : undefined,
    boxShadow: style.shadow ? '0 6px 18px rgba(15,25,20,.12)' : undefined,
    ...background,
  }
}
