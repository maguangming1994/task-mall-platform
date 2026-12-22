import { apiRequest } from './http'

interface ChannelTokens {
  access_token: string
  refresh_token: string
  expires_in: number
  restricted: boolean
}
interface ChannelProfile {
  campus_id: string
  restricted: boolean
  membership: 'none' | 'pending' | 'active' | 'left' | 'rejected' | 'paused'
}

// Opt-in entry for independent builds. Never install these tokens in the original session store.
export function createCampusChannel(appId: string) {
  if (!/^wx[a-f0-9]{16}$/.test(appId)) throw new Error('无法识别分校 AppID')
  const headers = { 'X-App-Id': appId }
  let pair: ChannelTokens | undefined
  let pending = false

  async function post<T>(action: string, data: Record<string, unknown> = {}, authenticated = true) {
    if (authenticated && !pair) throw new Error('请先登录分校')
    return apiRequest<T>({ path: '/campus-channel/' + action, method: 'POST', headers, data,
      accessToken: authenticated ? pair?.access_token : undefined })
  }

  async function rotate(action: 'login' | 'phone' | 'refresh', data: Record<string, unknown>) {
    if (pending) throw new Error('身份验证中，请稍后再试')
    pending = true
    try {
      if (action === 'login') pair = undefined
      pair = await post<ChannelTokens>(action, data, action === 'phone')
      return { restricted: pair.restricted, expiresIn: pair.expires_in }
    } finally {
      pending = false
    }
  }

  async function close(action: 'logout' | 'leave') {
    if (pending) throw new Error('身份验证中，请稍后再试')
    pending = true
    try {
      await post(action)
    } finally {
      pending = false
      pair = undefined
    }
  }

  return {
    preview: () => apiRequest<{ name: string; campus_id: string }>({ path: '/campus-channel/preview', headers }),
    login: (code: string) => rotate('login', { code }),
    refresh() {
      if (!pair) throw new Error('请先登录分校')
      return rotate('refresh', { refresh_token: pair.refresh_token })
    },
    sendCode: (phone: string) => post<void>('phone-code', { phone }),
    bindPhone: (phone: string, code: string, confirmed: boolean) =>
      rotate('phone', { phone, code, confirm_link: confirmed }),
    profile: () => post<ChannelProfile>('me'),
    apply: () => post<ChannelProfile>('apply'),
    school: () => post<{ campus_id: string; membership_id: string; name: string }>('school'),
    leave: () => close('leave'),
    logout: () => close('logout'),
  }
}
