import { defineStore } from 'pinia'
import { getCircleDecoration, type CirclePageKey } from '@/api/circles'
import type { DecorationPageConfig } from '@/api/decoration'

/**
 * 圈子 DIY 装修缓存：同一圈子切换一级页时不重复请求。
 */
export const useCircleDecorationStore = defineStore('circle-decoration', {
  state: () => ({
    circleId: '',
    pages: {} as Partial<Record<CirclePageKey, DecorationPageConfig>>,
    loadedAt: 0,
    loading: false,
    loadingCircleId: '',
  }),
  actions: {
    async ensure(circleId: string, accessToken?: string | null, force = false) {
      if (!circleId) return
      const ttl = 60 * 1000
      const fresh = this.circleId === circleId && this.loadedAt > 0 && Date.now() - this.loadedAt < ttl && !force
      if (fresh) return
      if (this.loading && this.loadingCircleId === circleId) return

      this.loading = true
      this.loadingCircleId = circleId
      try {
        const result = await getCircleDecoration(circleId, accessToken)
        // 切换圈子后丢弃旧请求结果，避免串圈
        if (this.loadingCircleId !== circleId) return
        this.circleId = circleId
        this.pages = result.pages ?? {}
        this.loadedAt = Date.now()
      } catch {
        // 装修接口失败时保持默认布局，不阻断圈子主流程
        if (this.loadingCircleId !== circleId) return
        this.circleId = circleId
        this.pages = {}
        this.loadedAt = Date.now()
      } finally {
        if (this.loadingCircleId === circleId) {
          this.loading = false
          this.loadingCircleId = ''
        }
      }
    },
    page(key: CirclePageKey): DecorationPageConfig | null {
      return this.pages[key] ?? null
    },
    clear() {
      this.circleId = ''
      this.pages = {}
      this.loadedAt = 0
      this.loading = false
      this.loadingCircleId = ''
    },
  },
})
