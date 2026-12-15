<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { applyTalent, getTalentMeta, sendTalentPhoneCode, type TalentAccountPayload, type TalentMeta, type TalentOption } from '@/api/talent'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_talent'))

const meta = ref<TalentMeta>({ platforms: [], types: [], task_categories: [], levels: [], genders: [] })
const nickname = ref('')
const gender = ref('unknown')
const primaryPlatform = ref<TalentOption | null>(null)
const typeCodes = ref<string[]>([])
const wechat = ref('')
const phone = ref('')
const phoneCode = ref('')
const sendingCode = ref(false)
const countdown = ref(0)
let countdownTimer: ReturnType<typeof setInterval> | null = null
const intro = ref('')
const materialsText = ref('')
const submitting = ref(false)
const accounts = ref<Array<{
  platform: TalentOption | null
  accountId: string
  accountNickname: string
  homepageUrl: string
  follower: string
  like: string
  collect: string
}>>([emptyAccount()])

const genderLabel = computed(() => meta.value.genders.find((item) => item.value === gender.value)?.label ?? '保密')

function emptyAccount() {
  return { platform: null as TalentOption | null, accountId: '', accountNickname: '', homepageUrl: '', follower: '', like: '', collect: '' }
}

const platformNames = computed(() => meta.value.platforms.map((item) => item.name))

function onPickPrimaryPlatform(event: { detail: { value: string | number } }) {
  const picked = meta.value.platforms[Number(event.detail.value)]
  if (picked) primaryPlatform.value = picked
}

function onPickAccountPlatform(index: number, event: { detail: { value: string | number } }) {
  const picked = meta.value.platforms[Number(event.detail.value)]
  if (picked) accounts.value[index].platform = picked
}

function pickGender() {
  uni.showActionSheet({
    itemList: meta.value.genders.map((item) => item.label),
    success: (res) => {
      const picked = meta.value.genders[res.tapIndex]
      if (picked) gender.value = picked.value
    },
  })
}

function toggleType(code: string) {
  typeCodes.value = typeCodes.value.includes(code)
    ? typeCodes.value.filter((item) => item !== code)
    : [...typeCodes.value, code]
}

function addAccount() {
  if (accounts.value.length >= 10) return
  accounts.value.push(emptyAccount())
}

function removeAccount(index: number) {
  if (accounts.value.length <= 1) return
  accounts.value.splice(index, 1)
}

function toCount(value: string): number {
  const parsed = Number.parseInt(value, 10)
  return Number.isFinite(parsed) && parsed > 0 ? parsed : 0
}

function startCountdown() {
  countdown.value = 60
  if (countdownTimer) clearInterval(countdownTimer)
  countdownTimer = setInterval(() => {
    countdown.value -= 1
    if (countdown.value <= 0 && countdownTimer) {
      clearInterval(countdownTimer)
      countdownTimer = null
    }
  }, 1000)
}

async function sendCode() {
  if (sendingCode.value || countdown.value > 0) return
  if (!/^1[3-9]\d{9}$/.test(phone.value.trim())) {
    return uni.showToast({ title: '请先填写有效手机号', icon: 'none' })
  }
  sendingCode.value = true
  try {
    await sendTalentPhoneCode(phone.value.trim())
    uni.showToast({ title: '验证码已发送', icon: 'success' })
    startCountdown()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '验证码发送失败', icon: 'none' })
  } finally {
    sendingCode.value = false
  }
}

async function submit() {
  if (!auth.isAuthenticated) return navigateToLogin('/pages-talent/apply')
  if (auth.user?.real_name_status !== 'verified') {
    uni.showToast({ title: '请先完成实名认证', icon: 'none' })
    setTimeout(() => uni.navigateTo({ url: '/pages/identity-verification/index' }), 800)
    return
  }
  if (!primaryPlatform.value) return uni.showToast({ title: '请选择主营平台', icon: 'none' })
  if (!nickname.value.trim()) return uni.showToast({ title: '请填写达人昵称', icon: 'none' })
  if (!typeCodes.value.length) return uni.showToast({ title: '请至少选择一个达人类型', icon: 'none' })
  if (!wechat.value.trim()) return uni.showToast({ title: '请填写达人微信', icon: 'none' })
  if (!/^1[3-9]\d{9}$/.test(phone.value.trim())) return uni.showToast({ title: '请填写有效手机号', icon: 'none' })
  if (!/^\d{4,6}$/.test(phoneCode.value.trim())) return uni.showToast({ title: '请填写手机验证码', icon: 'none' })

  const payloadAccounts: TalentAccountPayload[] = []
  for (const account of accounts.value) {
    if (!account.platform) return uni.showToast({ title: '请为每个账号选择平台', icon: 'none' })
    if (!account.accountId.trim()) return uni.showToast({ title: '请填写达人 ID', icon: 'none' })
    payloadAccounts.push({
      platform_code: account.platform.code,
      account_id: account.accountId.trim(),
      account_nickname: account.accountNickname.trim() || undefined,
      homepage_url: account.homepageUrl.trim() || undefined,
      follower_count: toCount(account.follower),
      like_count: toCount(account.like),
      collect_count: toCount(account.collect),
    })
  }

  const materials = materialsText.value.split('\n').map((item) => item.trim()).filter(Boolean)

  submitting.value = true
  try {
    await applyTalent({
      primary_platform_code: primaryPlatform.value.code,
      nickname: nickname.value.trim(),
      gender: gender.value,
      talent_types: typeCodes.value,
      wechat: wechat.value.trim(),
      phone: phone.value.trim(),
      phone_verification_code: phoneCode.value.trim(),
      intro: intro.value.trim() || undefined,
      materials: materials.length ? materials : undefined,
      accounts: payloadAccounts,
    }, auth.accessToken as string)
    uni.showToast({ title: '申请已提交', icon: 'success' })
    setTimeout(() => uni.redirectTo({ url: '/pages-talent/progress' }), 600)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '提交失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

onUnmounted(() => {
  if (countdownTimer) clearInterval(countdownTimer)
})

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-talent/apply')
    return
  }
  nickname.value = auth.user?.nickname ?? ''
  try {
    meta.value = await getTalentMeta(auth.accessToken as string)
  } catch {
    uni.showToast({ title: '达人字典加载失败', icon: 'none' })
  }
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent" />
    <template v-else>
      <view class="card">
        <text class="sec-title">基础资料</text>
        <view class="field">
          <text class="label">主营平台</text>
          <picker class="picker-wrap" mode="selector" :range="platformNames" :disabled="!platformNames.length" @change="onPickPrimaryPlatform">
            <view :class="['picker', primaryPlatform ? '' : 'placeholder']">{{ primaryPlatform?.name || (platformNames.length ? '请选择' : '平台列表加载中') }}</view>
          </picker>
        </view>
        <view class="field">
          <text class="label">达人昵称</text>
          <input v-model="nickname" class="input" placeholder="用于展示的昵称" maxlength="80" />
        </view>
        <view class="field" @click="pickGender">
          <text class="label">性别</text>
          <text class="picker">{{ genderLabel }}</text>
        </view>
        <view class="field column">
          <text class="label">达人类型（可多选）</text>
          <view class="chips">
            <text v-if="!meta.types.length" class="chips-empty">类型列表加载中，请稍后重试</text>
            <text
              v-for="item in meta.types"
              :key="item.code"
              :class="['chip', typeCodes.includes(item.code) ? 'on' : '']"
              @click="toggleType(item.code)"
            >{{ item.name }}</text>
          </view>
        </view>
        <view class="field">
          <text class="label">达人微信</text>
          <input v-model="wechat" class="input" placeholder="用于商务联系" maxlength="64" />
        </view>
        <view class="field">
          <text class="label">手机号</text>
          <input v-model="phone" class="input" type="number" placeholder="11 位手机号" maxlength="11" />
        </view>
        <view class="field column">
          <text class="label">手机验证码</text>
          <view class="code-row">
            <input v-model="phoneCode" class="input code-input" type="number" placeholder="填写收到的验证码" maxlength="6" />
            <button class="code-btn" :disabled="sendingCode || countdown > 0" @click="sendCode">{{ countdown > 0 ? `${countdown}s 后重发` : sendingCode ? '发送中' : '获取验证码' }}</button>
          </view>
          <text class="hint">用于接收达人合作通知，验证码 5 分钟内有效。</text>
        </view>
        <view class="field column">
          <text class="label">个人简介</text>
          <textarea v-model="intro" class="textarea" placeholder="不超过 500 字" maxlength="500" />
        </view>
        <view class="field column">
          <text class="label">资质材料</text>
          <textarea v-model="materialsText" class="textarea" placeholder="每行一个链接或说明，可选" />
        </view>
      </view>

      <view class="card">
        <view class="card-head">
          <text class="sec-title">平台账号</text>
          <text class="add" @click="addAccount">+ 添加账号</text>
        </view>
        <view v-for="(account, index) in accounts" :key="index" class="account">
          <view class="account-head">
            <text class="account-title">账号 {{ index + 1 }}</text>
            <text v-if="accounts.length > 1" class="remove" @click="removeAccount(index)">删除</text>
          </view>
          <view class="field">
            <text class="label">平台</text>
            <picker class="picker-wrap" mode="selector" :range="platformNames" :disabled="!platformNames.length" @change="onPickAccountPlatform(index, $event)">
              <view :class="['picker', account.platform ? '' : 'placeholder']">{{ account.platform?.name || (platformNames.length ? '请选择' : '平台列表加载中') }}</view>
            </picker>
          </view>
          <view class="field">
            <text class="label">达人 ID</text>
            <input v-model="account.accountId" class="input" placeholder="平台账号 ID" maxlength="100" />
          </view>
          <view class="field">
            <text class="label">账号昵称</text>
            <input v-model="account.accountNickname" class="input" placeholder="可选" maxlength="80" />
          </view>
          <view class="field">
            <text class="label">主页链接</text>
            <input v-model="account.homepageUrl" class="input" placeholder="https://" maxlength="500" />
          </view>
          <view class="field">
            <text class="label">粉丝数</text>
            <input v-model="account.follower" class="input" type="number" placeholder="0" />
          </view>
          <view class="field">
            <text class="label">点赞数</text>
            <input v-model="account.like" class="input" type="number" placeholder="0" />
          </view>
          <view class="field">
            <text class="label">收藏数</text>
            <input v-model="account.collect" class="input" type="number" placeholder="0" />
          </view>
        </view>
      </view>

      <view class="btn" :class="{ disabled: submitting }" @click="submit">提交入驻申请</view>
      <text class="tip">提交后需等待平台审核；请确保账号信息真实，重复账号会被拒绝。需先完成实名认证。</text>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding: 24rpx 24rpx 60rpx; }
.card { margin-top: 20rpx; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.card-head { display: flex; justify-content: space-between; align-items: center; }
.sec-title { display: block; font-size: 28rpx; font-weight: 800; color: var(--ink); margin-bottom: 12rpx; }
.add { font-size: 24rpx; color: var(--green-deep); font-weight: 700; }
.field { display: flex; align-items: center; padding: 20rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.field.column { display: block; }
.label { width: 200rpx; font-size: 26rpx; color: var(--ink); font-weight: 600; }
.input { flex: 1; font-size: 26rpx; }
.code-row { display: flex; align-items: center; margin-top: 14rpx; gap: 16rpx; }
.code-input { flex: 1; height: 72rpx; padding: 0 20rpx; box-sizing: border-box; border-radius: 12rpx; background: #F7F8FA; }
.code-btn { flex-shrink: 0; margin: 0; padding: 0 22rpx; height: 72rpx; line-height: 72rpx; font-size: 23rpx; border-radius: 12rpx; background: #EAF7EF; color: var(--green-deep); }
.code-btn[disabled] { opacity: .55; }
.hint { display: block; margin-top: 10rpx; font-size: 21rpx; color: #8A94A6; }
.picker { flex: 1; font-size: 26rpx; color: #42526A; }
.picker-wrap { flex: 1; }
.picker.placeholder { color: #8A94A6; }
.textarea { width: 100%; height: 140rpx; margin-top: 12rpx; font-size: 25rpx; color: #42526A; }
.chips { display: flex; flex-wrap: wrap; margin-top: 12rpx; }
.chip { margin: 0 12rpx 12rpx 0; padding: 10rpx 20rpx; border-radius: 999rpx; background: #F2F4F7; color: #42526A; font-size: 23rpx; }
.chip.on { background: #E7F9EF; color: var(--green-deep); font-weight: 700; }
.chips-empty { font-size: 23rpx; color: var(--muted); }
.account { margin-top: 20rpx; padding-top: 10rpx; border-top: 1rpx dashed #E6EAF0; }
.account-head { display: flex; justify-content: space-between; align-items: center; }
.account-title { font-size: 25rpx; font-weight: 700; color: var(--ink); }
.remove { font-size: 23rpx; color: #F04438; }
.btn { margin-top: 28rpx; height: 88rpx; line-height: 88rpx; text-align: center; border-radius: 44rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 28rpx; font-weight: 800; }
.btn.disabled { opacity: .6; }
.tip { display: block; margin-top: 16rpx; font-size: 21rpx; color: var(--muted); line-height: 1.6; }
</style>