import { defineStore } from 'pinia'
import { listNotifications, type NotificationListResponse } from '@/api/notifications'
import { useAuthStore } from './auth'

/** 站内通知未读数：首页、个人中心、消息页与底部导航共用同一份数据。 */
export const useNotificationStore = defineStore('notifications', {
  state: () => ({
    unreadTotal: 0,
    categoryCounts: {} as Record<string, number>,
    loadedAt: 0,
  }),
  getters: {
    badgeText: state => (state.unreadTotal > 99 ? '99+' : String(state.unreadTotal)),
  },
  actions: {
    apply(response: Pick<NotificationListResponse, 'unread_total' | 'category_unread_counts'>) {
      this.unreadTotal = Number(response.unread_total || 0)
      this.categoryCounts = response.category_unread_counts || {}
      this.loadedAt = Date.now()
    },
    reset() {
      this.unreadTotal = 0
      this.categoryCounts = {}
      this.loadedAt = 0
    },
    async refresh() {
      const auth = useAuthStore()
      if (!auth.accessToken) {
        this.reset()
        return
      }
      try {
        this.apply(await listNotifications(auth.accessToken, { page_size: 1 }))
      } catch {
        // 网络异常时保留上次计数，避免入口红点闪烁。
      }
    },
  },
})
