import { defineStore } from 'pinia'
import type { CircleRole } from '@/api/circles'

/** 与 api/http 保持一致的本地存储键（http 直接读缓存注入 X-Circle-Id） */
export const ACTIVE_CIRCLE_STORAGE_KEY = 'task_mall_active_circle'

export const CIRCLE_HOME_ROUTE = '/pages-circle/home/index'

export interface ActiveCircle {
  id: string
  name: string
  cover_url: string | null
  category: string
  access_mode: 'campus' | 'code' | 'review'
  role: CircleRole
  member_count?: number
}

function readStored(): ActiveCircle | null {
  try {
    const raw = uni.getStorageSync(ACTIVE_CIRCLE_STORAGE_KEY)
    if (!raw || typeof raw !== 'object') return null
    const value = raw as Record<string, unknown>
    if (typeof value.id !== 'string' || !value.id) return null
    return {
      id: value.id,
      name: typeof value.name === 'string' ? value.name : '圈子',
      cover_url: typeof value.cover_url === 'string' ? value.cover_url : null,
      category: typeof value.category === 'string' ? value.category : 'general',
      access_mode: value.access_mode === 'code' || value.access_mode === 'review' ? value.access_mode : 'campus',
      role: value.role === 'owner' || value.role === 'admin' ? value.role : 'member',
      member_count: typeof value.member_count === 'number' ? value.member_count : 0,
    }
  } catch {
    return null
  }
}

function persist(value: ActiveCircle | null) {
  if (value === null) {
    uni.removeStorageSync(ACTIVE_CIRCLE_STORAGE_KEY)
    return
  }
  uni.setStorageSync(ACTIVE_CIRCLE_STORAGE_KEY, value)
}

/**
 * 圈子壳上下文：与校区壳并存但平级，进入圈子后所有圈子页共享同一个 active circle。
 */
export const useCircleStore = defineStore('app-circle', {
  state: () => ({
    circle: null as ActiveCircle | null,
    hydrated: false,
  }),
  getters: {
    isActive: state => state.circle !== null,
    isManager: state => state.circle?.role === 'owner' || state.circle?.role === 'admin',
    isOwner: state => state.circle?.role === 'owner',
    roleLabel(state): string {
      const labels: Record<CircleRole, string> = { owner: '圈主', admin: '圈管理员', member: '圈成员' }
      return state.circle ? labels[state.circle.role] : ''
    },
  },
  actions: {
    hydrate() {
      if (this.hydrated) return
      this.circle = readStored()
      this.hydrated = true
    },
    /** 加入 / 进入圈子：写入圈子上下文，后续接口自动携带 X-Circle-Id */
    enter(circle: ActiveCircle) {
      this.circle = circle
      this.hydrated = true
      persist(circle)
    },
    updateRole(role: CircleRole) {
      if (!this.circle) return
      this.circle = { ...this.circle, role }
      persist(this.circle)
    },
    /** 同步圈子概览（成员数等），供圈壳头部展示 */
    updateMeta(patch: Partial<Pick<ActiveCircle, 'name' | 'cover_url' | 'member_count'>>) {
      if (!this.circle) return
      this.circle = { ...this.circle, ...patch }
      persist(this.circle)
    },
    /** 退出圈子壳：回到校区版 */
    clear() {
      this.circle = null
      this.hydrated = true
      persist(null)
    },
  },
})
