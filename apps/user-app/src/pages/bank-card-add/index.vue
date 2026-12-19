<template>
  <view class="page" :style="safeArea">
    <view class="head">
      <view class="back" @click="goBack"><text class="back-ic">‹</text></view>
      <text class="head-title">添加银行卡</text>
      <view class="back" />
    </view>

    <view class="notice">
      <image src="/static/mine/shield-check.svg" mode="aspectFit" style="width:30rpx;height:30rpx;vertical-align:middle;flex:none" />
      <text class="notice-text">请绑定本人储蓄卡，信息需与实名认证保持一致</text>
    </view>

    <view class="form-card">
      <view class="frow">
        <text class="flabel">持卡人</text>
        <input v-model="form.cardholder_name" @blur="touched.name = true" :cursor-spacing="100" class="finput" placeholder="请输入本人姓名" maxlength="20">
      </view>
      <view class="frow">
        <text class="flabel">卡号</text>
        <text v-if="!editingCard && form.card_number.length >= 12" class="finput card-mask" role="button" @click="editingCard = true">**** **** **** {{ form.card_number.slice(-4) }}</text>
        <input v-else :focus="editingCard" @focus="editingCard = true" @blur="editingCard = false; touched.card = true" v-model="form.card_number" :cursor-spacing="100" class="finput" type="number" placeholder="请输入储蓄卡卡号" maxlength="19">
      </view>
      <view class="frow" @click="bankPickerVisible = true">
        <text class="flabel">银行</text>
        <text class="finput" :class="{ placeholder: !form.bank_name }">{{ form.bank_name || '请选择开户银行' }}</text>
        <text class="farrow">›</text>
      </view>
      <view class="frow">
        <text class="flabel">手机号</text>
        <text v-if="!editingPhone && form.phone.length === 11" class="finput phone-mask" role="button" @click="editingPhone = true">{{ form.phone.slice(0,3) }}****{{ form.phone.slice(-4) }}</text>
        <input v-else :focus="editingPhone" @focus="editingPhone = true" @blur="editingPhone = false; touched.phone = true" :disabled="codeSending || submitting" v-model="form.phone" :cursor-spacing="100" class="finput" type="number" placeholder="银行预留手机号" maxlength="11">
      </view>
      <view class="frow">
        <text class="flabel">验证码</text>
        <input v-model="smsCode" password @blur="touched.code = true" :cursor-spacing="100" class="finput" type="number" placeholder="6 位验证码" maxlength="6">
        <text class="code-btn" :class="{ disabled: codeCountdown > 0 || codeSending }" @click="sendCode">{{ codeCountdown > 0 ? `${codeCountdown}s 后重发` : codeSending ? '发送中' : '获取验证码' }}</text>
      </view>
    </view>

    <text v-if="inputError" class="field-error" role="alert">{{ inputError }}</text>
    <view class="agree-card" @click="agreed = !agreed">
      <view class="agree-check" :class="{ on: agreed }"><text v-if="agreed" class="agree-tick">✓</text></view>
      <text class="agree-text">我已阅读并同意<text class="link">《支付服务协议》</text>和<text class="link">《银行卡绑定须知》</text></text>
    </view>

    <view class="action-bar">
      <button class="ab-main" :disabled="!canSubmit || submitting" :loading="submitting" @click="submit">同意协议并绑卡</button>
    </view>

    <view v-if="bankPickerVisible" class="picker-mask" @click="bankPickerVisible = false">
      <view class="picker-panel" @click.stop>
        <view class="picker-head">
          <text class="picker-title">选择开户银行</text>
          <text class="picker-close" @click="bankPickerVisible = false">✕</text>
        </view>
        <scroll-view scroll-y class="picker-list">
          <view v-for="b in banks" :key="b" class="picker-item" :class="{ on: form.bank_name === b }" @click="pickBank(b)">{{ b }}</view>
        </scroll-view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const safeArea = createTopSafeAreaStyle()
import { computed, onUnmounted, reactive, ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { createBankCard } from '@/api/bank-cards'

const auth = useAuthStore()
const form = reactive({ cardholder_name: '', card_number: '', bank_name: '', phone: '' })
const smsCode = ref('')
const editingCard = ref(false)
const editingPhone = ref(false)
const touched = reactive({ name: false, card: false, phone: false, code: false })
watch(() => form.phone, () => {
  smsCode.value = ''
  touched.code = false
})
const agreed = ref(false)
const submitting = ref(false)
const bankPickerVisible = ref(false)
const codeCountdown = ref(0)
const codeSending = ref(false)
let codeTimer: ReturnType<typeof setInterval> | null = null

const banks = [
  '中国银行', '工商银行', '农业银行', '建设银行', '交通银行',
  '招商银行', '邮储银行', '浦发银行', '民生银行', '中信银行',
  '光大银行', '华夏银行', '广发银行', '平安银行', '兴业银行',
]

const inputError = computed(() => {
  if (touched.name && !form.cardholder_name.trim()) return '请输入本人姓名'
  if (touched.card && !/^\d{12,19}$/.test(form.card_number)) return '卡号应为 12 至 19 位数字'
  if (touched.phone && !/^1[3-9]\d{9}$/.test(form.phone)) return '请输入正确的 11 位银行预留手机号'
  if (touched.code && !/^\d{6}$/.test(smsCode.value)) return '请输入 6 位验证码'
  return ''
})
const canSubmit = computed(() =>
  agreed.value && !codeSending.value
  && form.cardholder_name.trim().length > 0
  && /^\d{12,19}$/.test(form.card_number)
  && form.bank_name.length > 0
  && /^1[3-9]\d{9}$/.test(form.phone)
  && /^\d{6}$/.test(smsCode.value),
)

function pickBank(b: string) {
  form.bank_name = b
  bankPickerVisible.value = false
}

async function sendCode() {
  if (codeCountdown.value > 0 || codeSending.value || submitting.value) return
  if (!/^1[3-9]\d{9}$/.test(form.phone)) {
    uni.showToast({ title: '请填写正确的手机号', icon: 'none' })
    return
  }
  codeSending.value = true
  try {
    await auth.requestPhoneCode(form.phone, 'bind_bank_card')
    uni.showToast({ title: '验证码已发送', icon: 'none' })
    codeCountdown.value = 60
    if (codeTimer) clearInterval(codeTimer)
    codeTimer = setInterval(() => {
      codeCountdown.value -= 1
      if (codeCountdown.value <= 0 && codeTimer) {
        clearInterval(codeTimer)
        codeTimer = null
      }
    }, 1000)
  } catch (e: any) {
    uni.showToast({ title: e?.message || '验证码发送失败', icon: 'none' })
  } finally {
    codeSending.value = false
  }
}

async function submit() {
  if (!canSubmit.value || submitting.value) return
  if (!auth.accessToken) { uni.navigateTo({ url: '/pages/login/index' }); return }
  submitting.value = true
  try {
    await createBankCard(auth.accessToken, {
      cardholder_name: form.cardholder_name.trim(),
      bank_name: form.bank_name,
      card_number: form.card_number,
      phone: form.phone,
      sms_code: smsCode.value,
    })
    smsCode.value = ''
    form.card_number = ''
    touched.card = touched.code = false
    uni.showToast({ title: '绑卡成功', icon: 'success' })
    setTimeout(() => uni.navigateBack({ delta: 1 }), 600)
  } catch (e: any) {
    uni.showToast({ title: e?.message || '绑卡失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function goBack() { uni.navigateBack({ delta: 1 }) }

onUnmounted(() => {
  if (codeTimer) clearInterval(codeTimer)
})
</script>

<style scoped>
.page{min-height:100vh;background:#F4F6F4;padding-bottom:180rpx}
.head{display:flex;align-items:center;justify-content:space-between;padding:20rpx 24rpx;background:#fff}
.back{width:56rpx;height:56rpx;display:flex;align-items:center;justify-content:center}
.back-ic{font-size:48rpx;color:#191B1F;line-height:1}
.head-title{font-size:32rpx;font-weight:700;color:#191B1F}
.notice{margin:20rpx 24rpx 0;padding:20rpx 24rpx;border-radius:20rpx;background:#E7F9EF;display:flex;align-items:center;gap:14rpx}
.notice-ic{font-size:28rpx;color:#08A152}
.notice-text{font-size:23rpx;color:#08A152;line-height:1.5}
.form-card{margin:20rpx 24rpx 0;background:#fff;border-radius:24rpx;padding:0 28rpx}
.frow{display:flex;align-items:center;gap:20rpx;padding:30rpx 0;border-bottom:2rpx solid #F0F2F0}
.frow:last-child{border-bottom:0}
.flabel{width:120rpx;font-size:28rpx;color:#191B1F;font-weight:600;flex:none}
.field-error{display:block;margin:12rpx 32rpx;color:#b42318;font-size:24rpx}
.flabel::after{content:' *';color:#b42318}
.finput{min-width:0;flex:1;font-size:28rpx;color:#191B1F}
.finput.placeholder{color:#AEB3BB}
.farrow{font-size:36rpx;color:#C9CEC9;line-height:1}
.code-btn{flex:none;font-size:24rpx;color:#08A152;font-weight:600;padding:10rpx 20rpx;border-radius:28rpx;background:#E7F9EF}
.code-btn.disabled{color:#AEB3BB;background:#F0F2F0}
.agree-card{margin:20rpx 24rpx 0;padding:20rpx 24rpx;background:#fff;border-radius:20rpx;display:flex;gap:14rpx;align-items:flex-start}
.agree-check{width:30rpx;height:30rpx;border-radius:50%;border:2rpx solid #C9CEC9;flex:none;margin-top:2rpx;display:flex;align-items:center;justify-content:center}
.agree-check.on{background:#0BBF63;border-color:#0BBF63}
.agree-tick{font-size:20rpx;color:#fff;line-height:1}
.agree-text{font-size:22rpx;color:#AEB3BB;line-height:1.6}
.link{color:#08A152}
.action-bar{position:fixed;left:0;right:0;bottom:0;padding:20rpx 24rpx calc(20rpx + env(safe-area-inset-bottom));background:#fff;box-shadow:0 -4rpx 20rpx rgba(23,26,23,.05)}
.ab-main{width:100%;height:88rpx;line-height:88rpx;border-radius:44rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:30rpx;font-weight:700;border:0}
.ab-main[disabled]{opacity:.5}
.picker-mask{position:fixed;inset:0;background:rgba(0,0,0,.45);display:flex;align-items:flex-end;z-index:99}
.picker-panel{width:100%;background:#fff;border-radius:32rpx 32rpx 0 0;padding-bottom:env(safe-area-inset-bottom)}
.picker-head{display:flex;align-items:center;justify-content:space-between;padding:28rpx 32rpx;border-bottom:2rpx solid #F0F2F0}
.picker-title{font-size:30rpx;font-weight:700;color:#191B1F}
.picker-close{font-size:32rpx;color:#AEB3BB}
.picker-list{max-height:60vh}
.picker-item{padding:28rpx 32rpx;font-size:28rpx;color:#191B1F;border-bottom:2rpx solid #F7F8F7}
.picker-item.on{color:#08A152;font-weight:700}
/* #ifdef MP-WEIXIN */
.page { padding-top: var(--tm-custom-header-top); }
/* #endif */
</style>
