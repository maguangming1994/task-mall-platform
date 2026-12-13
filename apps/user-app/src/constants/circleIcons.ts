/**
 * 圈子图标清单（唯一事实来源）
 * 命名规则：{glyph}-{state|tone}
 * - state：active / inactive，仅用于底部导航选中态
 * - tone：brand / brand-deep / ink / muted / mist / amber / gold / cyan / purple / coral / cream / white
 * 资源目录：src/static/icons/circle，统一 24×24 视图、1.8 描边、透明 PNG。
 */
export const CIRCLE_ICON_PATHS = {
  'home-active': '/static/icons/circle/home-active.png',
  'home-inactive': '/static/icons/circle/home-inactive.png',
  'chat-active': '/static/icons/circle/chat-active.png',
  'chat-inactive': '/static/icons/circle/chat-inactive.png',
  'task-active': '/static/icons/circle/task-active.png',
  'task-inactive': '/static/icons/circle/task-inactive.png',
  'book-active': '/static/icons/circle/book-active.png',
  'book-inactive': '/static/icons/circle/book-inactive.png',
  'user-active': '/static/icons/circle/user-active.png',
  'user-inactive': '/static/icons/circle/user-inactive.png',
  'chat-brand-deep': '/static/icons/circle/chat-brand-deep.png',
  'task-amber': '/static/icons/circle/task-amber.png',
  'book-cyan': '/static/icons/circle/book-cyan.png',
  'file-purple': '/static/icons/circle/file-purple.png',
  'megaphone-amber': '/static/icons/circle/megaphone-amber.png',
  'shield-brand': '/static/icons/circle/shield-brand.png',
  'back-ink': '/static/icons/circle/back-ink.png',
  'bell-ink': '/static/icons/circle/bell-ink.png',
  'search-muted': '/static/icons/circle/search-muted.png',
  'plus-white': '/static/icons/circle/plus-white.png',
  'heart-coral': '/static/icons/circle/heart-coral.png',
  'comment-muted': '/static/icons/circle/comment-muted.png',
  'clock-gold': '/static/icons/circle/clock-gold.png',
  'crown-cream': '/static/icons/circle/crown-cream.png',
  'settings-ink': '/static/icons/circle/settings-ink.png',
  'code-ink': '/static/icons/circle/code-ink.png',
  'home-ink': '/static/icons/circle/home-ink.png',
  'copy-white': '/static/icons/circle/copy-white.png',
  'check-brand': '/static/icons/circle/check-brand.png',
  'users-mist': '/static/icons/circle/users-mist.png',
  'fire-cream': '/static/icons/circle/fire-cream.png',
  // 空状态
  'chat-muted': '/static/icons/circle/chat-muted.png',
  'task-muted': '/static/icons/circle/task-muted.png',
  'file-muted': '/static/icons/circle/file-muted.png',
} as const

export type CircleIconName = keyof typeof CIRCLE_ICON_PATHS
