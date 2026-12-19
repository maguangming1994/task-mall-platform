import { defineStore } from 'pinia'
import { ApiError, apiRequest } from '@/api/http'
import type { Campus } from '@/api/campuses'

export interface CurrentUser {
  id: string
  nickname: string
  avatar_url: string | null
  avatar_file_id: string | null
  phone_masked: string | null
  phone_bound: boolean
  can_publish_tasks: boolean
  can_publish_talent_tasks: boolean
  talent_publish_deposit_exempt?: boolean
  status: 'active' | 'disabled' | 'cancelled'
  profile_completed: boolean
  real_name_status: 'not_submitted' | 'pending' | 'verified' | 'failed' | 'provider_error'
  campus: Campus | null
}

interface AuthTokens {
  access_token: string
  refresh_token: string
  token_type: 'Bearer'
  expires_in: number
  user: CurrentUser
  account_resolution?: AccountResolution
}

export interface AccountResolution {
  outcome: 'merged_into_existing_account'
  message: string
  conflict_id: string
}

export interface PhoneBindingActionResult {
  user: CurrentUser
  accountResolution: AccountResolution | null
}

type PhoneBindingPayload = CurrentUser | AuthTokens

interface StoredAuth {
  accessToken: string
  refreshToken: string
  expiresAt: number
  user: CurrentUser
}

const storageKey = 'task_mall_auth'

function loadStoredAuth(): StoredAuth | null {
  const stored = uni.getStorageSync(storageKey)
  return stored && typeof stored === 'object' ? stored as StoredAuth : null
}

function isUnauthorized(error: unknown) {
  return error instanceof ApiError && error.statusCode === 401
}

// Concurrent reads must share one refresh because the server rotates on success.
const refreshes = new WeakMap<object, { session: string; pending: Promise<void> }>()

export const useAuthStore = defineStore('auth', {
  state: () => {
    const stored = loadStoredAuth()
    return {
      accessToken: stored?.accessToken || '',
      refreshToken: stored?.refreshToken || '',
      expiresAt: stored?.expiresAt || 0,
      user: stored?.user || null as CurrentUser | null,
      submitting: false,
    }
  },
  getters: {
    isAuthenticated: state => Boolean(state.accessToken && state.user?.phone_bound),
  },
  actions: {
    async requestPhoneCode(phone: string, purpose: 'login' | 'bind_phone' | 'change_phone_old' | 'change_phone_new' | 'bind_bank_card' = 'login') {
      await apiRequest<void>({
        path: '/auth/phone/verification-codes',
        method: 'POST',
        data: { phone, purpose },
      })
    },
    async loginWithPhone(phone: string, verificationCode: string) {
      this.submitting = true
      try {
        const tokens = await apiRequest<AuthTokens>({
          path: '/auth/phone/login',
          method: 'POST',
          data: { phone, verification_code: verificationCode },
        })
        this.applyTokens(tokens)
      } finally {
        this.submitting = false
      }
    },
    async loginWithWechat(channel: 'mini' | 'h5', code: string) {
      this.submitting = true
      try {
        const tokens = await apiRequest<AuthTokens>({
          path: channel === 'mini' ? '/auth/wechat-mini/login' : '/auth/wechat-h5/login',
          method: 'POST',
          data: { code },
        })
        this.applyTokens(tokens)

        return tokens.user
      } finally {
        this.submitting = false
      }
    },
    async bindPhone(phone: string, verificationCode: string) {
      if (!this.accessToken) throw new Error('请先完成登录。')
      this.submitting = true
      try {
        const bind = () => apiRequest<PhoneBindingPayload>({
          path: '/me/phone',
          method: 'PUT',
          accessToken: this.accessToken,
          data: { new_phone: phone, new_phone_verification_code: verificationCode },
        })

        if (this.expiresAt <= Date.now() && this.refreshToken) await this.refreshSession()
        try {
          return this.applyPhoneBinding(await bind())
        } catch (error) {
          if (!isUnauthorized(error) || !this.refreshToken) throw error
          await this.refreshSession()
          return this.applyPhoneBinding(await bind())
        }
      } finally {
        this.submitting = false
      }
    },
    /** 已绑定用户换绑手机号，需要同时验证当前号和新号。 */
    async changePhone(currentPhone: string, currentCode: string, newPhone: string, newCode: string) {
      if (!this.accessToken) throw new Error('请先登录。')
      this.submitting = true
      try {
        const change = () => apiRequest<PhoneBindingPayload>({
          path: '/me/phone/change',
          method: 'PUT',
          accessToken: this.accessToken,
          data: {
            current_phone: currentPhone,
            current_phone_verification_code: currentCode,
            new_phone: newPhone,
            new_phone_verification_code: newCode,
          },
        })

        if (this.expiresAt <= Date.now() && this.refreshToken) await this.refreshSession()
        try {
          return this.applyPhoneBinding(await change())
        } catch (error) {
          if (!isUnauthorized(error) || !this.refreshToken) throw error
          await this.refreshSession()
          return this.applyPhoneBinding(await change())
        }
      } finally {
        this.submitting = false
      }
    },
    async bindWechatPhone(phoneCode: string) {
      if (!this.accessToken) throw new Error('请先完成登录。')
      this.submitting = true
      try {
        const bind = () => apiRequest<PhoneBindingPayload>({
          path: '/me/phone/wechat',
          method: 'PUT',
          accessToken: this.accessToken,
          data: { code: phoneCode },
        })

        if (this.expiresAt <= Date.now() && this.refreshToken) await this.refreshSession()
        try {
          return this.applyPhoneBinding(await bind())
        } catch (error) {
          if (!isUnauthorized(error) || !this.refreshToken) throw error
          await this.refreshSession()
          return this.applyPhoneBinding(await bind())
        }
      } finally {
        this.submitting = false
      }
    },
    async fetchCurrentUser() {
      if (!this.accessToken) return
      try {
        this.user = await apiRequest<CurrentUser>({ path: '/me', accessToken: this.accessToken })
        this.persist()
      } catch {
        // 登录失效由统一请求层处理。网络中断保留本地登录状态。
      }
    },
    async refreshSession() {
      const session = this.refreshToken
      // Pinia 开发模式可能为每次 action 创建不同的 this 代理。
      const state = this.$state
      const active = refreshes.get(state)
      if (active?.session === session) return active.pending
      const pending = apiRequest<AuthTokens>({
        path: '/auth/refresh',
        method: 'POST',
        data: { refresh_token: session },
      }).then(tokens => {
        if (this.refreshToken === session) this.applyTokens(tokens)
      })
      refreshes.set(state, { session, pending })
      try {
        await pending
      } finally {
        if (refreshes.get(state)?.pending === pending) refreshes.delete(state)
      }
    },
    async logout() {
      if (this.accessToken) {
        try {
          await apiRequest<void>({
            path: '/auth/logout',
            method: 'POST',
            accessToken: this.accessToken,
          })
        } catch {
          // 本地凭证仍需清除，服务端过期会话由后台任务回收。
        }
      }
      this.clear()
    },
    persist() {
      if (!this.user) return
      uni.setStorageSync(storageKey, {
        accessToken: this.accessToken,
        refreshToken: this.refreshToken,
        expiresAt: this.expiresAt,
        user: this.user,
      })
    },
    applyTokens(tokens: AuthTokens) {
      this.accessToken = tokens.access_token
      this.refreshToken = tokens.refresh_token
      this.expiresAt = Date.now() + tokens.expires_in * 1000
      this.user = tokens.user
      this.persist()
    },
    applyPhoneBinding(payload: PhoneBindingPayload): PhoneBindingActionResult {
      if ('access_token' in payload) {
        this.applyTokens(payload)
        return {
          user: payload.user,
          accountResolution: payload.account_resolution || null,
        }
      }

      this.user = payload
      this.persist()
      return { user: payload, accountResolution: null }
    },
    clear() {
      this.accessToken = ''
      this.refreshToken = ''
      this.expiresAt = 0
      this.user = null
      uni.removeStorageSync(storageKey)
    },
  },
})
