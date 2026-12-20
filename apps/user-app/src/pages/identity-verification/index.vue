<template>
  <view class="mine-page id-page">
    <MineSkyHeader title="实名认证" compact />
    <view class="mine-body">
      <!-- 盾牌插画 + 权益提示 -->
      <view class="id-hero">
        <image class="id-hero-art" src="/static/mine/account/identity.jpg" mode="aspectFit" />
        <text class="mine-pill id-hero-pill">{{ heroPill }}</text>
      </view>

      <view v-if="loading" class="state-panel">正在读取认证状态…</view>

      <view v-else-if="loadFailed" class="state-panel">
        <button class="mine-btn-ghost" @click="load">认证状态加载失败，点击重试</button>
      </view>
      <!-- 服务未开启兜底 -->
      <view v-else-if="!state?.enabled" class="state-panel warning">
        <text class="state-title">认证服务尚未开放</text>
        <text class="state-copy">管理员完成实名认证服务配置并启用后，即可在这里提交认证。</text>
      </view>

      <!-- 已通过 -->
      <view v-else-if="state.status === 'verified'" class="state-panel verified">
        <text class="verified-mark">✓</text>
        <text class="state-title">实名认证已通过</text>
        <view class="result-row"><text>姓名</text><strong>{{ state.real_name_masked }}</strong></view>
        <view class="result-row"><text>身份证号</text><strong>{{ state.identity_number_masked }}</strong></view>
        <view class="result-row"><text>认证时间</text><strong>{{ formatDate(state.verified_at) }}</strong></view>
        <text class="state-note">认证身份不能自行更换。如需更正，请联系平台客服处理。</text>
      </view>

      <!-- 审核中 -->
      <view v-else-if="state.status === 'pending' && !state.can_retry_automatically" class="state-panel pending-box">
        <text class="pending-mark">审</text>
        <text class="state-title">资料审核中</text>
        <text class="state-copy">{{ state.driver === 'aliyun' ? '自动核验服务暂时不可用，已转人工复核。' : '资料已提交人工审核。' }}审核结果将通过站内通知发送，请勿重复提交。</text>
      </view>

      <!-- 表单：未提交 / 未通过 / 服务商异常 -->
      <view v-else class="form-panel">
        <view v-if="state.can_retry_automatically" class="notice">原申请仍在人工审核中。可重新填写资料进行阿里云自动核验，新结果将替代原申请。</view>
        <view v-else-if="state.status === 'failed'" class="notice danger">上次审核未通过，请核对信息后重新提交。</view>
        <view v-else-if="state.status === 'provider_error'" class="notice danger">上次认证服务异常，本次可以重新提交。</view>

        <view class="field-row">
          <text class="field-label">真实姓名</text>
          <input v-model="form.realName" class="field-input" maxlength="64" placeholder="与身份证保持一致" placeholder-style="color:#AEB3BB" />
        </view>

        <view class="field-row">
          <text class="field-label">身份证号</text>
          <input v-model="form.identityNumber" class="field-input" maxlength="18" placeholder="请输入18位身份证号码" placeholder-style="color:#AEB3BB" />
        </view>

        <view class="field-row">
          <text class="field-label">手机号</text>
          <input v-model="form.phone" class="field-input" type="number" maxlength="11" :placeholder="auth.user?.phone_masked ? `本人手机号 ${auth.user.phone_masked}` : '请输入本人实名手机号'" placeholder-style="color:#AEB3BB" />
          <button class="code-btn" :disabled="countdown > 0 || sendingCode" @click="sendCode">{{ countdown > 0 ? `${countdown}s 后重发` : sendingCode ? '发送中' : '获取验证码' }}</button>
        </view>

        <view class="field-row">
          <text class="field-label">验证码</text>
          <input v-model="form.code" class="field-input" type="number" maxlength="6" placeholder="请输入6位短信验证码" placeholder-style="color:#AEB3BB" />
        </view>

        <view class="agreement">
          <view class="mine-check" :class="{ on: consented }" @click="consented = !consented">{{ consented ? '✓' : '' }}</view>
          <text class="agreement-text" @click="consented = !consented">我已阅读并同意</text>
          <text class="link" @click.stop="openLegal('user_agreement')">《用户服务协议》</text>
          <text class="agreement-text" @click="consented = !consented">、</text>
          <text class="link" @click.stop="openLegal('identity_service')">《实名认证服务协议》</text>
          <text class="agreement-text" @click="consented = !consented">与</text>
          <text class="link" @click.stop="openLegal('privacy_policy')">《隐私政策》</text>
          <text class="agreement-text" @click="consented = !consented">，并授权平台在实名认证所必需的范围内收集、使用本人姓名、身份证号与手机号信息。</text>
        </view>

        <button class="mine-btn-primary id-submit" :disabled="!canSubmit || submitting" :loading="submitting" @click="submit">提交认证</button>
        <view class="secure-tip">
          <image class="secure-ic" src="/static/mine/shield-check.svg" mode="aspectFit" />
          <text>信息经加密传输，仅保存脱敏信息与核验结果。</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { computed, onUnmounted, reactive, ref } from 'vue'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { loadIdentityVerification, sendIdentityPhoneCode, submitIdentityVerification, type IdentityVerificationStatus } from '@/api/identity'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { formatDateTime } from '@/utils/dateTime'

const auth = useAuthStore()
const state = ref<IdentityVerificationStatus | null>(null)
const loadFailed = ref(false)
const loading = ref(true)
const submitting = ref(false)
const sendingCode = ref(false)
const countdown = ref(0)
let timer: ReturnType<typeof setInterval> | null = null

const form = reactive({ realName: '', identityNumber: '', phone: '', code: '' })
const consented = ref(false)

const idPattern = /^[0-9]{17}[0-9Xx]$/
const phonePattern = /^1[3-9]\d{9}$/

const canSubmit = computed(() => {
  const nameOk = form.realName.trim().length >= 2
  const idOk = idPattern.test(form.identityNumber.trim())
  const phoneOk = phonePattern.test(form.phone.trim())
  const codeOk = /^\d{4,6}$/.test(form.code.trim())
  return nameOk && idOk && phoneOk && codeOk && consented.value && !submitting.value
})

/** 顶部胶囊提示随认证状态变化，已认证/审核中也能正确表达当前状态 */
const heroPill = computed(() => {
  if (loading.value) return '正在读取认证状态'
  if (loadFailed.value) return '认证状态暂不可用'
  if (!state.value) return '实名后解锁发布与交易'
  if (!state.value.enabled) return '认证服务尚未开放'
  if (state.value.status === 'verified') return '已完成实名认证'
  if (state.value.status === 'pending') return '资料审核中'
  return '实名后解锁发布与交易'
})

onShow(load)

onUnmounted(() => {
  if (timer) clearInterval(timer)
})

function formatDate(value?: string | null) {
  return value ? formatDateTime(value) : '—'
}

async function load() {
  if (!auth.isAuthenticated) return navigateToLogin()
  // 已有认证状态时返回页面只静默刷新，不再整页提示「正在读取认证状态」。
  loading.value = true
  loadFailed.value = false
  try {
    state.value = await loadIdentityVerification(auth.accessToken)
  } catch (error) {
    loadFailed.value = true
  } finally {
    loading.value = false
  }
}

/* 实名认证需先完成手机短信验证码校验 */
async function sendCode() {
  if (countdown.value > 0 || sendingCode.value) return
  if (!phonePattern.test(form.phone.trim())) {
    uni.showToast({ title: '请填写正确的手机号', icon: 'none' })
    return
  }
  sendingCode.value = true
  try {
    await sendIdentityPhoneCode(form.phone.trim())
    uni.showToast({ title: '验证码已发送，请注意查收', icon: 'none' })
    countdown.value = 60
    if (timer) clearInterval(timer)
    timer = setInterval(() => {
      countdown.value -= 1
      if (countdown.value <= 0 && timer) {
        clearInterval(timer)
        timer = null
      }
    }, 1000)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '验证码发送失败', icon: 'none' })
  } finally {
    sendingCode.value = false
  }
}

function openLegal(key: string) {
  uni.navigateTo({ url: `/pages/legal/index?key=${key}` })
}

async function submit() {
  if (!canSubmit.value || !auth.accessToken) return
  submitting.value = true
  try {
    state.value = await submitIdentityVerification(
      auth.accessToken,
      form.realName.trim(),
      form.identityNumber.trim().toUpperCase(),
      form.phone.trim(),
      form.code.trim(),
    )
    form.realName = ''; form.identityNumber = ''; form.phone = ''; form.code = ''
    consented.value = false
    const verified = state.value.status === 'verified'
    const title = verified ? '实名认证已通过' : state.value.status === 'pending' ? '已提交人工复核' : '核验未通过，请核对姓名和证件号'
    uni.showToast({ title, icon: verified ? 'success' : 'none' })
    await auth.fetchCurrentUser()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '实名认证失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}
</script>

<style scoped>
/* 实名认证：蓝天头图 + 盾牌插画 + 白卡表单，390 设计稿数值 ×2 = rpx。 */
.id-page {
  padding-bottom: 60rpx;
}

/* 顶部插画 */
.id-hero {
  display: flex;
  align-items: center;
  flex-direction: column;
  padding: 20rpx 24rpx 26rpx;
  border-radius: 32rpx;
  background: #fff;
  box-shadow: 0 2rpx 4rpx rgba(20, 30, 24, .03), 0 14rpx 36rpx rgba(20, 30, 24, .05);
}

.id-hero-art {
  width: 380rpx;
  height: 316rpx;
}

.id-hero-pill {
  margin-top: 4rpx;
  padding: 0 22rpx;
  font-size: 22rpx;
}

/* 表单卡 */
.form-panel,
.state-panel {
  margin-top: 20rpx;
  padding: 12rpx 26rpx 30rpx;
  border-radius: 28rpx;
  background: #fff;
  box-shadow: 0 2rpx 4rpx rgba(20, 30, 24, .03), 0 14rpx 36rpx rgba(20, 30, 24, .05);
}

.state-panel {
  padding: 40rpx 28rpx;
  color: #7c8580;
  font-size: 24rpx;
  text-align: center;
}

.field-row {
  display: flex;
  align-items: center;
  gap: 14rpx;
  padding: 18rpx 0;
}

.field-row + .field-row {
  border-top: 1rpx solid #f4f7f5;
}

.field-label {
  width: 132rpx;
  flex: none;
  color: #161d18;
  font-size: 25rpx;
  font-weight: 600;
}

.field-input {
  box-sizing: border-box;
  min-width: 0;
  flex: 1;
  height: 78rpx;
  padding: 0 20rpx;
  border: 2rpx solid #edf0ed;
  border-radius: 20rpx;
  background: #fff;
  color: #161d18;
  font-size: 25rpx;
}

.code-btn {
  height: 70rpx;
  flex: none;
  margin: 0;
  padding: 0 20rpx;
  border: 2rpx solid #0bbf63;
  border-radius: 35rpx;
  background: #fff;
  color: #0aa957;
  font-size: 21rpx;
  font-weight: 600;
  line-height: 66rpx;
  white-space: nowrap;
}

.code-btn[disabled] {
  border-color: #dfe4e1;
  background: #f7f9f8;
  color: #b3bab6;
}

.code-btn::after {
  border: 0;
}

/* 状态提示 */
.notice {
  margin: 8rpx 0 4rpx;
  padding: 18rpx 20rpx;
  border-radius: 18rpx;
  background: #e7f9ef;
  color: #08a152;
  font-size: 23rpx;
  line-height: 1.55;
}

.notice.danger {
  background: #ffeeea;
  color: #d0322b;
}

.state-panel.warning {
  background: #fff4ec;
  color: #b45309;
}

.state-panel.verified {
  background: #f3fcf7;
}

.state-title {
  display: block;
  margin-bottom: 14rpx;
  color: #161d18;
  font-size: 30rpx;
  font-weight: 800;
}

.state-copy {
  display: block;
  font-size: 24rpx;
  line-height: 1.7;
}

.verified-mark {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 96rpx;
  height: 96rpx;
  margin: 0 auto 18rpx;
  border-radius: 50%;
  background: #0aa957;
  color: #fff;
  font-size: 48rpx;
}

.pending-mark {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 96rpx;
  height: 96rpx;
  margin: 0 auto 18rpx;
  border-radius: 32rpx;
  background: #fff4ec;
  color: #f2620a;
  font-size: 38rpx;
  font-weight: 800;
}

.pending-box .state-copy {
  padding: 0 12rpx;
}

.result-row {
  display: flex;
  justify-content: space-between;
  padding: 20rpx 0;
  border-bottom: 1rpx solid #eaf2ec;
  color: #7c8580;
  font-size: 25rpx;
  text-align: left;
}

.result-row strong {
  color: #161d18;
  font-weight: 700;
}

.state-note {
  display: block;
  margin-top: 22rpx;
  font-size: 21rpx;
  line-height: 1.6;
}

/* 协议 */
.agreement {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  margin: 22rpx 0 6rpx;
}

.agreement .mine-check {
  margin-right: 10rpx;
  border-radius: 50%;
}

.agreement-text {
  color: #7c8580;
  font-size: 21rpx;
  line-height: 1.7;
}

.link {
  color: #0aa957;
  font-size: 21rpx;
  line-height: 1.7;
}

/* 提交 */
.id-submit {
  margin-top: 22rpx;
}

.secure-tip {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8rpx;
  margin-top: 18rpx;
  color: #aeb3bb;
  font-size: 20rpx;
}

.secure-ic {
  width: 26rpx;
  height: 26rpx;
  flex: none;
}
</style>
