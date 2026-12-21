<template>
  <view class="page" :style="topSafeAreaStyle">
    <view class="login-back" role="button" aria-label="返回上一页" @click="goBack">
      <text class="login-back-icon">‹</text>
      <text class="login-back-text">返回</text>
    </view>

    <view class="login-hero">
      <CampusArt name="leaves" class="login-leaves" />
      <CampusArt name="plane" class="login-plane" />
      <CampusArt name="tower" class="login-tower" />
      <view class="login-top">
        <image v-if="brand.logo_url" class="login-logo login-logo-img" :src="brand.logo_url" mode="aspectFit" />
        <view v-else class="login-logo">{{ brand.logo_text }}</view>
        <text class="login-name">{{ brand.name }}</text>
        <text class="login-slogan">{{ needsPhoneBinding ? '身份已验证，绑定手机号后继续使用' : '校园任务互助 · 积分换好物' }}</text>
      </view>
    </view>

    <view class="login-card">
      <CampusArt name="bag" class="login-bag" />
      <text v-if="!needsPhoneBinding" class="login-card-title">手机号登录</text>
      <template v-if="wechatMethod && !needsPhoneBinding">
        <button class="btn-wx" :loading="wechatSubmitting" :disabled="wechatSubmitting" @click="wechatLogin">
          {{ wechatMethod === 'wechat_mini' ? '快捷登录' : '授权登录' }}
        </button>
        <view class="divider"><view /><text>或使用手机号登录</text><view /></view>
      </template>

      <view v-if="needsPhoneBinding" class="verified-tip">
        <text class="verified-badge">✓</text>
        <view class="verified-main"><text class="verified-title">身份验证成功</text><text class="verified-copy">绑定手机号后即可继续使用任务、资产与商城服务</text></view>
      </view>

      <!-- #ifdef MP-WEIXIN -->
      <template v-if="needsPhoneBinding && wechatPhoneAvailable">
        <button
          v-if="agreed"
          class="btn-wx"
          open-type="getPhoneNumber"
          :loading="wechatPhoneSubmitting"
          :disabled="wechatPhoneSubmitting"
          @getphonenumber="authorizeWechatPhone"
        >
          授权微信手机号并绑定
        </button>
        <button v-else class="btn-wx" @click="ensureAgreed()">手机号快捷登录</button>
        <view class="divider"><view /><text>或使用短信验证码</text><view /></view>
      </template>
      <view v-else-if="needsPhoneBinding && capabilities" class="wechat-phone-unavailable">
        手机号快捷登录暂时不可用，请使用短信验证码完成绑定。
      </view>
      <!-- #endif -->

      <view class="field-group">
        <view class="input-shell"><text class="input-prefix">+86</text><text v-if="maskPhone" class="masked-number" role="button" aria-label="编辑手机号" @click="editingPhone = true">{{ phone.slice(0,3) }}****{{ phone.slice(-4) }}</text>
          <input v-else :focus="editingPhone" @blur="editingPhone = false" v-model.trim="phone" :cursor-spacing="90" class="input" type="number" maxlength="20" :disabled="requestingCode" aria-label="手机号" placeholder="请输入常用手机号" /></view>
      </view>

      <view class="field-group">
        <view class="input-shell code-shell">
          <input v-model.trim="code" :cursor-spacing="90" class="input" type="number" password maxlength="10" aria-label="短信验证码" placeholder="请输入短信验证码" />
          <button class="code-button" :disabled="countdown > 0 || requestingCode" @click="requestCode">
            <view v-if="countdown" class="sent-code"><view>{{ sentTo === phone ? '验证码已发送' : '请稍后再试' }}</view>{{ countdown }}秒后重发</view>
            <text v-else>{{ requestingCode ? '发送中' : '获取验证码' }}</text>
          </button>
        </view>
      </view>

      <view v-if="isDevelopment" class="dev-tip"><text class="dev-mark">DEV</text><text>本地调试验证码 246810</text></view>

      <view v-if="isReviewDemo && !needsPhoneBinding" class="review-demo">
        <view class="review-demo-head"><text class="review-demo-badge">审核演示</text><text class="review-demo-title">测试人员登录入口</text></view>
        <view class="review-demo-row"><text>账号 <text class="review-demo-strong">{{ reviewDemoPhone }}</text></text><text>验证码 <text class="review-demo-strong">{{ reviewDemoCode }}</text></text></view>
        <button class="review-demo-btn" :loading="auth.submitting" :disabled="auth.submitting" @click="reviewDemoLogin">一键填入并登录</button>
        <text class="review-demo-tip">该账号已开通闲置发布与任务发布权限，可直接体验完整流程。</text>
      </view>

      <view v-if="formError" class="form-error" role="alert" aria-live="assertive">{{ formError }}</view>

      <view
        class="login-agree"
        role="checkbox"
        :aria-checked="agreed"
        aria-label="同意用户协议和隐私政策"
        @click="toggleAgreement"
      >
        <view :class="['agree-dot', { checked: agreed }]">{{ agreed ? '✓' : '' }}</view>
        <view class="agree-copy">
          <text>我已阅读并同意</text>
          <text class="agree-link" @click.stop="openLegalDocument('user_agreement')">《用户服务协议》</text>
          <text> 和 </text>
          <text class="agree-link" @click.stop="openLegalDocument('privacy_policy')">《隐私政策》</text>
          <text v-if="!needsPhoneBinding" class="register-note">未注册手机号将自动创建账号</text>
        </view>
      </view>
      <button :class="['btn-phone-submit', { primary: !wechatMethod || needsPhoneBinding }]" :loading="auth.submitting" :disabled="auth.submitting" @click="phoneAction">
        {{ needsPhoneBinding ? '完成绑定并进入首页' : wechatMethod ? '手机号登录' : '登录' }}
      </button>

      <view class="login-skip" role="button" aria-label="暂不登录，返回逛逛" @click="goBack">暂不登录，返回逛逛</view>
    </view>

    <view v-if="showAgreementSheet" class="agreement-mask" @click.self="dismissAgreementSheet">
      <view class="agreement-sheet">
        <CampusArt name="consent" class="consent-art" />
        <text class="agreement-sheet-title">协议与隐私提示</text>
        <text class="agreement-sheet-copy">
          请阅读并同意<text class="agreement-link" @click.stop="openLegalDocument('user_agreement')">《用户服务协议》</text>和<text class="agreement-link" @click.stop="openLegalDocument('privacy_policy')">《隐私政策》</text>{{ phoneAgreement ? '。同意后，请点击「授权微信手机号并绑定」，也可以使用短信验证码。' : needsPhoneBinding ? '后绑定手机号。' : '后登录，未注册手机号将自动创建账号。' }}
        </text>
        <view class="agreement-sheet-actions">
          <button class="agreement-btn ghost" @click="dismissAgreementSheet">暂不同意</button>
          <button class="agreement-btn primary" @click="agreeAndProceed">{{ phoneAgreement ? '同意并继续' : needsPhoneBinding ? '同意并绑定' : '同意并登录' }}</button>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import CampusArt from '@/components/CampusArt.vue'
import { onLoad } from '@dcloudio/uni-app'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { ApiError } from '@/api/http'
import { loadHomeContent, type HomeBrand } from '@/api/home'
import { loadPendingLegalDocuments } from '@/api/legal'
import { hasPendingH5Code, requestWechatLoginCode } from '@/platform/auth'
import { loadClientCapabilities, type ClientCapabilities } from '@/platform/capabilities'
import { useAuthStore } from '@/stores/auth'
import { appendReturnUrl, clearReturnUrl, resolveReturnUrl } from '@/utils/authRedirect'
import { createTopSafeAreaStyle } from '@/utils/safeArea'

const topSafeAreaStyle = createTopSafeAreaStyle()
const auth = useAuthStore()
const phone = ref('')
const code = ref('')
const countdown = ref(0)
const sentTo = ref('')
watch(phone, () => { code.value = '' })
const editingPhone = ref(false)
const maskPhone = computed(() => !editingPhone.value && phone.value === sentTo.value && /^\d{11}$/.test(phone.value))
const requestingCode = ref(false)
const wechatSubmitting = ref(false)
const wechatPhoneSubmitting = ref(false)
const agreed = ref(false)
const formError = ref('')
/** 未勾选协议时，先弹底部确认层，确认后再执行被拦截的登录动作 */
const showAgreementSheet = ref(false)
const phoneAgreement = ref(false)
let pendingLoginAction: (() => void) | null = null
const capabilities = ref<ClientCapabilities | null>(null)
const brand = ref<HomeBrand>({ logo_url: '', logo_text: 'TM', name: '任务商城', caption: 'TASK · REWARD · LIFE' })
const needsPhoneBinding = ref(Boolean(auth.user && !auth.user.phone_bound))
const returnUrl = ref<string | null>(null)
const isDevelopment = import.meta.env.MODE === 'development'
const REVIEW_DEMO_PHONE = '13800000001'
const REVIEW_DEMO_CODE = '246810'
const reviewDemoPhone = REVIEW_DEMO_PHONE
const reviewDemoCode = REVIEW_DEMO_CODE
const isReviewDemo = computed(() => capabilities.value?.review_status === 'reviewing')
const wechatMethod = computed(() => capabilities.value?.login_methods.find(method => method !== 'phone'))
const wechatPhoneAvailable = computed(() => capabilities.value?.login_methods.includes('wechat_mini') === true)
let timer: ReturnType<typeof setInterval> | undefined

function openPendingConsent(bindPhone: boolean) {
  const next = bindPhone ? 'bind-phone' : 'home'
  uni.navigateTo({ url: appendReturnUrl('/pages/legal-consent/index?next=' + next, returnUrl.value) })
}

async function needsConsentBeforeBinding() {
  if (!needsPhoneBinding.value || !auth.accessToken) return false
  const documents = await loadPendingLegalDocuments(auth.accessToken, 'account')
  if (!documents.length) return false
  openPendingConsent(true)
  return true
}

function showError(error: unknown) {
  // 协议可能在发送验证码后更新，仍以绑定接口的校验为准。
  if (error instanceof ApiError && error.code === 'LEGAL_DOCUMENT_CONSENT_REQUIRED' && auth.accessToken) {
    openPendingConsent(!auth.user?.phone_bound)
    return
  }
  const message = error instanceof ApiError ? error.message : error instanceof Error ? error.message : '操作失败，请稍后重试。'
  formError.value = message
  uni.showToast({ title: message, icon: 'none', duration: 3000 })
}

async function requestCode() {
  if (requestingCode.value || countdown.value) return
  formError.value = ''
  if (!/^\+?[0-9]{6,20}$/.test(phone.value)) {
    formError.value = '请输入正确的手机号'
    uni.showToast({ title: formError.value, icon: 'none' })
    return
  }
  requestingCode.value = true
  try {
    if (await needsConsentBeforeBinding()) return
    await auth.requestPhoneCode(phone.value, needsPhoneBinding.value ? 'bind_phone' : 'login')
    uni.showToast({ title: '验证码已发送，请注意查收', icon: 'success' })
    sentTo.value = phone.value
    editingPhone.value = false
    countdown.value = 60
    timer = setInterval(() => {
      countdown.value -= 1
      if (countdown.value <= 0 && timer) clearInterval(timer)
    }, 1000)
  } catch (error) {
    showError(error)
  } finally {
    requestingCode.value = false
  }
}

async function wechatLogin() {
  if (!ensureAgreed(() => void wechatLogin())) return
  formError.value = ''
  wechatSubmitting.value = true
  try {
    let credential = await requestWechatLoginCode(capabilities.value?.wechat_official_account_app_id)
    if (!credential) return
    try {
      const user = await auth.loginWithWechat(credential.channel, credential.code)
      await routeAfterAuthentication(!user.phone_bound)
    } catch (firstError) {
      // code 过期时自动重试一次
      if (firstError instanceof ApiError && firstError.code === 'WECHAT_AUTH_FAILED') {
        credential = await requestWechatLoginCode(capabilities.value?.wechat_official_account_app_id)
        if (!credential) return
        const user = await auth.loginWithWechat(credential.channel, credential.code)
        await routeAfterAuthentication(!user.phone_bound)
        return
      }
      throw firstError
    }
  } catch (error) {
    showError(error)
  } finally {
    wechatSubmitting.value = false
  }
}

async function phoneAction() {
  if (!ensureAgreed(() => void phoneAction())) return
  formError.value = ''
  if (!phone.value || !code.value) {
    formError.value = '请填写手机号和验证码'
    uni.showToast({ title: formError.value, icon: 'none' })
    return
  }
  try {
    if (needsPhoneBinding.value) {
      if (await needsConsentBeforeBinding()) return
      const result = await auth.bindPhone(phone.value, code.value)
      await routeAfterAuthentication(false, result.accountResolution?.message)
    } else {
      await auth.loginWithPhone(phone.value, code.value)
      await routeAfterAuthentication(false)
    }
  } catch (error) {
    showError(error)
  }
}

async function reviewDemoLogin() {
  phone.value = REVIEW_DEMO_PHONE
  code.value = REVIEW_DEMO_CODE
  agreed.value = true
  await phoneAction()
}

interface WechatPhoneEvent {
  detail?: {
    code?: string
    errMsg?: string
  }
}

function isSessionError(error: unknown) {
  return error instanceof ApiError && (
    error.statusCode === 401
    || ['AUTH_REQUIRED', 'AUTH_SESSION_REVOKED'].includes(error.code)
  )
}

async function bindWechatPhoneWithSessionRecovery(phoneCode: string) {
  const restoreSessionAndBind = async () => {
    const credential = await requestWechatLoginCode(capabilities.value?.wechat_official_account_app_id)
    if (!credential || credential.channel !== 'mini') {
      throw new Error('登录状态已更新，请重新点击手机号快捷登录。')
    }

    const user = await auth.loginWithWechat('mini', credential.code)
    needsPhoneBinding.value = !user.phone_bound
    return user.phone_bound
      ? { user, accountResolution: null }
      : auth.bindWechatPhone(phoneCode)
  }

  if (!auth.accessToken) return restoreSessionAndBind()

  try {
    return await auth.bindWechatPhone(phoneCode)
  } catch (error) {
    if (!isSessionError(error)) throw error
    return restoreSessionAndBind()
  }
}

async function authorizeWechatPhone(event: WechatPhoneEvent) {
  const phoneCode = event.detail?.code
  // 微信手机号授权要求用户重新点击，不重放旧授权事件。
  if (wechatPhoneSubmitting.value || !ensureAgreed()) return
  formError.value = ''
  if (!phoneCode) {
    const denied = event.detail?.errMsg?.includes('deny') || event.detail?.errMsg?.includes('cancel')
    formError.value = denied ? '你已取消手机号授权，可重新点击授权按钮或改用短信验证码绑定。' : '未获取到手机号授权凭证，请重试或改用短信验证码。'
    uni.showToast({ title: formError.value, icon: 'none', duration: 3000 })
    return
  }

  wechatPhoneSubmitting.value = true
  try {
    const result = await bindWechatPhoneWithSessionRecovery(phoneCode)
    await routeAfterAuthentication(false, result.accountResolution?.message)
  } catch (error) {
    if (error instanceof ApiError && ['WECHAT_PHONE_PROVIDER_NOT_CONFIGURED', 'WECHAT_PROVIDER_UNAVAILABLE'].includes(error.code)) {
      const refreshed = await refreshCapabilities()
      if (refreshed?.login_methods.includes('wechat_mini')) {
        try {
          const result = await bindWechatPhoneWithSessionRecovery(phoneCode)
          await routeAfterAuthentication(false, result.accountResolution?.message)
          return
        } catch (retryError) {
          if (!(retryError instanceof ApiError) || !['WECHAT_PHONE_PROVIDER_NOT_CONFIGURED', 'WECHAT_PROVIDER_UNAVAILABLE'].includes(retryError.code)) {
            showError(retryError)
            return
          }
        }
      }
      showError(new Error('手机号快捷登录暂时不可用，请使用短信验证码完成绑定，或稍后重试。'))
      return
    }
    showError(error)
  } finally {
    wechatPhoneSubmitting.value = false
  }
}

async function refreshCapabilities() {
  try {
    capabilities.value = await loadClientCapabilities()
    return capabilities.value
  } catch {
    return null
  }
}

async function routeAfterAuthentication(bindPhone: boolean, successMessage?: string) {
  const pending = await loadPendingLegalDocuments(auth.accessToken, 'account')
  if (pending.length > 0) {
    openPendingConsent(bindPhone)
    return
  }
  if (bindPhone) {
    needsPhoneBinding.value = true
    uni.showToast({ title: '请继续绑定手机号', icon: 'none' })
    return
  }
  finishLogin(successMessage)
}

function finishLogin(successMessage?: string) {
  const target = returnUrl.value || resolveReturnUrl()
  clearReturnUrl()
  uni.showToast({
    title: successMessage || '登录成功',
    icon: successMessage ? 'none' : 'success',
    duration: successMessage ? 2600 : 1500,
  })
  setTimeout(() => uni.reLaunch({ url: target || '/pages/index/index' }), successMessage ? 900 : 350)
}

function ensureAgreed(pendingAction?: () => void) {
  if (agreed.value) return true
  // 未勾选：拦截本次登录动作，弹出底部协议确认层
  phoneAgreement.value = !pendingAction
  pendingLoginAction = pendingAction || null
  showAgreementSheet.value = true
  return false
}

function dismissAgreementSheet() {
  phoneAgreement.value = false
  showAgreementSheet.value = false
  pendingLoginAction = null
}

function agreeAndProceed() {
  agreed.value = true
  showAgreementSheet.value = false
  phoneAgreement.value = false
  formError.value = ''
  const action = pendingLoginAction
  pendingLoginAction = null
  if (action) action()
}

function toggleAgreement() {
  formError.value = ''
  agreed.value = !agreed.value
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) {
    uni.navigateBack()
    return
  }
  // 从 tabBar 页（如“我的”）跳来时上一页不入栈，无页可退；此时回首页并清掉登录意图
  uni.reLaunch({ url: '/pages/index/index' })
}

function openLegalDocument(documentType: 'user_agreement' | 'privacy_policy') {
  const legalUrl = `/pages/legal-consent/index?mode=read&type=${documentType}`
  uni.navigateTo({ url: appendReturnUrl(legalUrl, returnUrl.value) })
}

onLoad((options) => {
  returnUrl.value = resolveReturnUrl(options?.returnUrl)
})

onMounted(async () => {
  const [capabilityResult, homeResult] = await Promise.allSettled([loadClientCapabilities(), loadHomeContent()])
  capabilities.value = capabilityResult.status === 'fulfilled' ? capabilityResult.value : null
  if (homeResult.status === 'fulfilled') brand.value = homeResult.value.brand
  // 公众号授权回跳后自动换取登录态（点击授权前已同意协议，此处不重复拦截）
  if (!auth.accessToken && hasPendingH5Code()) {
    agreed.value = true
    void wechatLogin()
  }
})

onUnmounted(() => {
  if (timer) clearInterval(timer)
})
</script>

<style scoped>
/* v14 登录页：青柠绿头图 + 暖米白画布 + 大圆角上浮卡片（对齐全站新设计体系） */
.page{position:relative;min-height:100vh;overflow:hidden;box-sizing:border-box;background:linear-gradient(180deg,#F4F8EF 0%,#FAF7EF 46%,#F7F2E6 100%);display:flex;flex-direction:column}

/* 返回：浮在头图上的浅色胶囊 */
.login-back{position:relative;z-index:6;display:flex;align-items:center;gap:4rpx;padding:12rpx 22rpx;margin:16rpx 0 0 24rpx;width:fit-content;color:#2F5B3A;font-size:28rpx;font-weight:600;line-height:1;border-radius:999rpx;background:rgba(255,255,255,.55);backdrop-filter:blur(8rpx)}
.login-back-icon{font-size:40rpx;font-weight:400;line-height:1}
.login-back-text{font-size:28rpx}

/* 头图：校园实景 + 青绿渐变罩层 + 暖光装饰 */
.login-hero{position:relative;margin:8rpx 28rpx 0;padding:72rpx 32rpx 96rpx;border-radius:40rpx;background:linear-gradient(160deg,#A6D85C 0%,#7BC24E 52%,#009956 100%);box-shadow:0 24rpx 56rpx rgba(94,158,50,.28);overflow:hidden}
.login-hero-bg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.login-hero-mask{position:absolute;inset:0;background:linear-gradient(180deg,rgba(120,180,90,.30) 0%,rgba(110,170,80,.45) 100%)}
.login-hero-glow{position:absolute;border-radius:50%;pointer-events:none}
.login-hero-glow.g1{top:-90rpx;right:-70rpx;width:260rpx;height:260rpx;background:rgba(255,255,255,.18)}
.login-hero-glow.g2{bottom:-110rpx;left:-60rpx;width:220rpx;height:220rpx;background:rgba(255,240,180,.22)}

.login-card-title{display:block;margin-bottom:32rpx;color:#2A2A28;font-size:40rpx;font-weight:800;letter-spacing:1rpx}

.login-top{position:relative;z-index:3;display:flex;flex-direction:column;align-items:center}
.login-logo{display:flex;width:156rpx;height:156rpx;align-items:center;justify-content:center;border-radius:44rpx;background:#fff;box-shadow:0 20rpx 44rpx rgba(60,110,20,.22);color:#4E8A2E;font-size:72rpx;font-weight:900}
.login-logo-img{padding:22rpx;box-sizing:border-box}
.login-name{margin-top:30rpx;color:#fff;font-size:52rpx;font-weight:800;letter-spacing:10rpx;text-shadow:0 4rpx 14rpx rgba(60,110,20,.35)}
.login-slogan{margin-top:14rpx;color:rgba(255,255,255,.92);font-size:25rpx;letter-spacing:2rpx}

/* 上浮卡片：盖住头图下缘，形成头图+卡片一体感 */
.login-card{position:relative;z-index:3;margin:-56rpx 36rpx calc(44rpx + env(safe-area-inset-bottom));padding:48rpx 38rpx 40rpx;border-radius:36rpx;background:#fff;box-shadow:0 24rpx 60rpx rgba(120,90,30,.10)}
.btn-wx{display:flex;width:100%;height:96rpx;align-items:center;justify-content:center;gap:18rpx;margin:0;border:0;border-radius:999rpx;background:linear-gradient(135deg,#16cb7b,#009956);box-shadow:0 14rpx 30rpx rgba(110,175,60,.32);color:#fff;font-size:31rpx;font-weight:700;line-height:96rpx}
.divider{display:flex;align-items:center;gap:22rpx;margin:34rpx 0 26rpx;color:#A8AFA2;font-size:23rpx}
.divider view{flex:1;height:2rpx;background:#EDE6D6}
.field-group+.field-group{margin-top:22rpx}
.input-shell{display:flex;height:96rpx;align-items:center;overflow:hidden;padding:0 18rpx;border:2rpx solid #EDE6D6;border-radius:24rpx;background:#FBF8F1;box-sizing:border-box;transition:border-color .18s ease,box-shadow .18s ease}
.input-shell:focus-within{border-color:#16cb7b;box-shadow:0 0 0 6rpx rgba(143,216,78,.14)}
.input-prefix{display:flex;height:56rpx;align-items:center;justify-content:center;flex:none;padding:0 20rpx;border-radius:16rpx;background:#E4F8EF;color:#4E8A2E;font-size:26rpx;font-weight:700}
.input{min-width:0;height:92rpx;flex:1;padding:0 20rpx;color:#2A2A28;font-size:28rpx;box-sizing:border-box}
.input-shell .input,.input-shell .input:focus{border:0!important;border-color:transparent!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;outline:none}
.code-shell{padding-right:10rpx}
.code-button{width:auto;min-width:180rpx;height:68rpx;flex:none;margin:0;padding:0 24rpx;border:0;border-radius:999rpx;background:#E4F8EF;color:#4E8A2E;font-size:24rpx;font-weight:700;line-height:68rpx;white-space:nowrap}
.code-button[disabled]{background:#F0EDE3;color:#A8AFA2}
.code-button::after,.btn-wx::after,.btn-phone-submit::after{border:0}
.dev-tip{display:flex;align-items:center;gap:16rpx;margin-top:24rpx;padding:16rpx 20rpx;border-radius:18rpx;background:#FFF8E1;color:#8a6416;font-size:24rpx}
.dev-mark{padding:4rpx 10rpx;border-radius:8rpx;background:#FFB020;color:#fff;font-size:20rpx;font-weight:900}
.form-error{margin-top:24rpx;padding:18rpx 22rpx;border:2rpx solid #FFD7D2;border-radius:18rpx;background:#FFF5F3;color:#D14343;font-size:24rpx;line-height:1.5}
.btn-phone-submit{display:flex;width:100%;height:96rpx;align-items:center;justify-content:center;margin:34rpx 0 0;border:3rpx solid #16cb7b;border-radius:999rpx;background:#fff;color:#4E8A2E;font-size:30rpx;font-weight:700;line-height:96rpx}
.btn-phone-submit.primary{border:0;background:linear-gradient(135deg,#16cb7b,#009956);box-shadow:0 14rpx 32rpx rgba(110,175,60,.30);color:#fff}
.btn-phone-submit[disabled],.btn-wx[disabled]{box-shadow:none;opacity:.5}
.login-agree{display:flex;align-items:flex-start;gap:12rpx;margin-top:32rpx;color:#A8AFA2;font-size:22rpx;line-height:1.5}
.agree-dot{display:flex;width:28rpx;height:28rpx;align-items:center;justify-content:center;flex:none;margin-top:2rpx;border:2rpx solid #D8D4C4;border-radius:50%;background:#fff;color:transparent;font-size:18rpx}
.agree-dot.checked{border-color:#7BC24E;background:#7BC24E;color:#fff}
.agree-copy{min-width:0;flex:1}
.agree-link{color:#4E8A2E;font-weight:600}
.login-skip{display:flex;justify-content:center;margin-top:10rpx;padding:20rpx 0;color:#8A9384;font-size:25rpx;text-decoration:underline;text-decoration-color:rgba(138,147,132,.5)}
.verified-tip{display:flex;align-items:center;gap:20rpx;margin-bottom:28rpx;padding:24rpx;border-radius:24rpx;background:#E4F8EF}
.verified-badge{display:flex;width:56rpx;height:56rpx;align-items:center;justify-content:center;flex:none;border-radius:50%;background:linear-gradient(135deg,#16cb7b,#009956);color:#fff;font-size:30rpx;font-weight:700}
.verified-title,.verified-copy{display:block}
.verified-title{color:#4E8A2E;font-size:28rpx;font-weight:700}
.verified-copy{margin-top:6rpx;color:#6E8A5E;font-size:22rpx}
.wechat-phone-unavailable{margin-bottom:24rpx;padding:20rpx 24rpx;border-radius:20rpx;background:#FFF2E5;color:#F2620A;font-size:24rpx;line-height:1.5}
.review-demo{margin-top:24rpx;padding:24rpx;border:2rpx dashed #16cb7b;border-radius:24rpx;background:#F4FAE8}
.review-demo-head{display:flex;align-items:center;gap:12rpx}
.review-demo-badge{padding:4rpx 12rpx;border-radius:10rpx;background:#7BC24E;color:#fff;font-size:20rpx;font-weight:700}
.review-demo-title{color:#4E8A2E;font-size:26rpx;font-weight:700}
.review-demo-row{display:flex;flex-wrap:wrap;gap:12rpx 32rpx;margin-top:16rpx;color:#3C4A42;font-size:24rpx}
.review-demo-strong{color:#4E8A2E;font-weight:700}
.review-demo-btn{display:flex;width:100%;height:76rpx;align-items:center;justify-content:center;margin:20rpx 0 0;border:2rpx solid #16cb7b;border-radius:999rpx;background:#fff;color:#4E8A2E;font-size:26rpx;font-weight:700;line-height:76rpx}
.review-demo-btn::after{border:0}
.review-demo-tip{display:block;margin-top:14rpx;color:#7A8A6E;font-size:22rpx;line-height:1.5}

/* 底部协议确认弹层 */
.agreement-mask{position:fixed;inset:0;z-index:1200;display:flex;align-items:flex-end;background:rgba(30,40,30,.45)}
.agreement-sheet{width:100%;box-sizing:border-box;padding:48rpx 44rpx calc(44rpx + env(safe-area-inset-bottom));border-radius:36rpx 36rpx 0 0;background:#fff;box-shadow:0 -20rpx 60rpx rgba(60,80,40,.18)}
.agreement-shield{display:flex;width:96rpx;height:96rpx;align-items:center;justify-content:center;margin:0 auto;border-radius:50%;background:radial-gradient(circle at 32% 28%,#B8E87F 0%,#7BC24E 60%,#009956 100%);box-shadow:0 12rpx 28rpx rgba(110,175,60,.35)}
.agreement-shield-icon{color:#fff;font-size:52rpx;font-weight:800}
.agreement-sheet-title{display:block;margin-top:28rpx;text-align:center;color:#2A2A28;font-size:36rpx;font-weight:800}
.agreement-sheet-copy{display:block;margin-top:18rpx;text-align:center;color:#8A9384;font-size:26rpx;line-height:1.7}
.agreement-sheet-actions{display:flex;gap:22rpx;margin-top:38rpx}
.agreement-btn{flex:1;height:92rpx;display:flex;align-items:center;justify-content:center;margin:0;border-radius:999rpx;font-size:30rpx;font-weight:700;line-height:92rpx}
.agreement-btn.ghost{background:#F4F2EA;color:#6E7A66}
.agreement-btn.primary{background:linear-gradient(135deg,#16cb7b,#009956);box-shadow:0 12rpx 28rpx rgba(110,175,60,.30);color:#fff}
.agreement-btn::after{border:0}
@media screen and (min-width:768px){.page{width:750rpx;margin:0 auto}}

.page { background:linear-gradient(155deg,#95ecd4,#e0faf1 46%,#c7f8e4); }
.page .login-back { color:#174635; background:#ffffffa6; }
.page .login-hero { margin:-100rpx 0 0; padding:216rpx 24rpx 156rpx; border-radius:0; background:radial-gradient(ellipse at 46% 48%,#f9fff1,#baf7e0 52%,#87dfc7); box-shadow:none; }
.login-leaves,.login-tower { position:absolute; height:100%; top:0; }
.login-leaves { left:0; width:32%; mask-image:linear-gradient(90deg,#000 36%,transparent); }
.login-plane { position:absolute; width:122rpx; height:88rpx; right:22%; top:14%; mask-image:radial-gradient(ellipse,#000 44%,transparent 72%); }
.login-tower { right:0; width:27%; mask-image:linear-gradient(270deg,#000 50%,transparent); }
.page .login-logo { width:144rpx; height:144rpx; border-radius:36rpx; font-size:64rpx; color:#00985a; box-shadow:0 12rpx 26rpx #12765636; }
.page .login-name { font-size:60rpx; letter-spacing:3rpx; color:#10261e; margin-top:22rpx; text-shadow:none; }
.page .login-slogan { color:#294639; font-size:27rpx; margin-top:6rpx; font-weight:500; }
.page .login-card { margin:-62rpx 26rpx calc(48rpx + env(safe-area-inset-bottom)); padding:52rpx 38rpx 26rpx; background:#fffffffa; border-radius:48rpx; box-shadow:0 20rpx 48rpx #187e6017; }
.login-bag { position:absolute; top:-24rpx; right:36rpx; width:222rpx; height:155rpx; mask-image:radial-gradient(ellipse,#000 54%,transparent 73%); }
.page .login-card-title { font-size:44rpx; color:#131e1a; margin-bottom:46rpx; }
.page .input-shell { background:#f6f8f7; border-radius:22rpx; border-color:#eff4f1; }
.page .input-prefix,.page .code-button,.page .agree-link,.page .agreement-link { color:#007c49; }
.page .login-agree { font-size:24rpx; color:#58655f; line-height:1.65; margin:34rpx 0; }
.page .btn-phone-submit.primary,.page .agreement-btn.primary { background:linear-gradient(105deg,#19cd81,#00a45d); box-shadow:0 12rpx 24rpx #14a16526; font-size:33rpx; }
.page .login-skip { color:#5b7167; }
.consent-art { margin:auto; width:140rpx; height:140rpx; }
.page .agreement-sheet-title { margin-top:14rpx; font-size:41rpx; color:#111a17; }
.page .agreement-sheet-copy { color:#34483f; }
.page .agreement-btn.ghost { background:#eaf7f0; color:#1a382b; }


.masked-number { flex:1; padding:0 18rpx; font-size:32rpx; font-weight:600; letter-spacing:2rpx; line-height:92rpx; }
.page .code-button { border-radius:16rpx; padding:0 16rpx; }
.page .code-button[disabled] { background:#e9edec; color:#53605c; }
.sent-code { font-size:22rpx; line-height:1.32; }
.page .input-shell:focus-within { border-color:#37c68b; }
.page .login-agree { align-items:flex-start; font-size:23rpx; }
.register-note { display:block; margin-top:4rpx; }
.page .agree-dot { margin-top:5rpx; }
.page .agreement-sheet { padding:32rpx 36rpx calc(54rpx + env(safe-area-inset-bottom)); border-radius:44rpx 44rpx 0 0; }
.page .agreement-sheet-copy { font-size:28rpx; }
.page .agreement-btn { flex:1; min-width:0; font-size:31rpx; }

</style>
