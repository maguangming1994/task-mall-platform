import { ref } from 'vue'
import { loadPageDecoration, type DecorationStyleVersion } from '@/api/decoration'

/**
 * 社区模块视觉风格。
 * 风格版本随后台「页面装修 → 方案」下发：旧方案为 v1（经典版），
 * 新建方案选择 v2（社区新版）并在渠道启用后，用户端重新进入页面即生效，可随时切回。
 */
export function useCommunityStyle() {
  const styleVersion = ref<DecorationStyleVersion>('v1')

  async function ensureStyle() {
    try {
      const config = await loadPageDecoration()
      styleVersion.value = config.pages.community?.style_version === 'v2' ? 'v2' : 'v1'
    } catch {
      // 装修配置不可用时保持风格一，避免影响内容浏览。
      styleVersion.value = 'v1'
    }
  }

  return { styleVersion, ensureStyle }
}