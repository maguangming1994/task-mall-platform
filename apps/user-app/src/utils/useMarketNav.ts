import { ref } from 'vue'

/**
 * 闲置模块自定义导航在微信小程序真机上的胶囊适配：
 * - 导航行与胶囊垂直居中对齐（H5 保持设计稿的 rpx 定位不变）
 * - 带右侧操作按钮的页面（我发布的）标题左对齐，按钮避开胶囊区域
 */
export function useMarketNav(options: { withAction?: boolean } = {}) {
  const navStyle = ref<Record<string, string>>({})
  const actionStyle = ref<Record<string, string>>({})
  const navAlignLeft = ref(false)

  // #ifdef MP-WEIXIN
  try {
    const sys = uni.getSystemInfoSync()
    const menu = (uni as unknown as { getMenuButtonBoundingClientRect?: () => { top: number; height: number; left: number } }).getMenuButtonBoundingClientRect?.()
    if (menu && menu.top > 0 && menu.height > 0) {
      const rowHeight = Math.max(menu.height, 32) + 4
      navStyle.value = {
        marginTop: `${Math.max(0, menu.top - (rowHeight - menu.height) / 2)}px`,
        height: `${rowHeight}px`,
      }
      if (options.withAction) {
        navAlignLeft.value = true
        actionStyle.value = {
          marginRight: `${Math.max(0, Number(sys.windowWidth || 375) - Number(menu.left) + 8)}px`,
        }
      }
    }
  } catch {
    // 获取胶囊失败时回退到样式表默认值
  }
  // #endif

  return { navStyle, actionStyle, navAlignLeft }
}
