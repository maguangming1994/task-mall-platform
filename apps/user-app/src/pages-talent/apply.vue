<script setup lang="ts">
import TalentBanner from '@/components/TalentBanner.vue'
import TalentArt from '@/components/TalentArt.vue'
import { computed, onUnmounted, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { applyTalent, listMyTalentApplications, getTalentMeta, sendTalentPhoneCode, type TalentAccountPayload, type TalentMeta, type TalentOption } from '@/api/talent'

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


function emptyAccount() {
  return { platform: null as TalentOption | null, accountId: '', accountNickname: '', homepageUrl: '', follower: '', like: '', collect: '' }
}

const platformNames = computed(() => meta.value.platforms.map((item) => item.name))

function onPickPrimaryPlatform(event: { detail: { value: string | number } }) {
  const picked = meta.value.platforms[Number(event.detail.value)]
  if (!picked) return
  const first = accounts.value[0]
  if (first && !first.accountId && first.platform?.code === primaryPlatform.value?.code) first.platform = picked
  primaryPlatform.value = picked
}

function onPickAccountPlatform(index: number, event: { detail: { value: string | number } }) {
  const picked = meta.value.platforms[Number(event.detail.value)]
  if (picked) accounts.value[index].platform = picked
}

function toggleType(code: string) {
  if (!typeCodes.value.includes(code) && typeCodes.value.length >= 15) {
    return uni.showToast({ title: '最多选择 15 个类型', icon: 'none' })
  }
  typeCodes.value = typeCodes.value.includes(code)
    ? typeCodes.value.filter((item) => item !== code)
    : [...typeCodes.value, code]
}

function addAccount() {
  if (accounts.value.length >= 10) return uni.showToast({ title: '最多添加 10 个账号', icon: 'none' })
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

const step = ref(1)
const steps = ['基础资料', '联系与简介', '平台账号']

function issue(current: number) {
  if (current === 1) {
    if (!primaryPlatform.value) return '请选择主营平台'
    if (!nickname.value.trim()) return '请填写达人昵称'
    if (!typeCodes.value.length) return '请至少选择一个达人类型'
    return ''
  }
  if (!wechat.value.trim()) return '请填写达人微信'
  if (!/^1[3-9]\d{9}$/.test(phone.value.trim())) return '请填写有效手机号'
  if (!/^\d{4,6}$/.test(phoneCode.value.trim())) return '请填写手机验证码'
  return ''
}

function goStep(target: number) {
  if (submitting.value) return
  if (target > step.value) {
    const title = issue(step.value)
    if (title) return uni.showToast({ title, icon: 'none' })
    if (target === 3 && !accounts.value[0].platform) accounts.value[0].platform = primaryPlatform.value
  }
  step.value = target
  uni.pageScrollTo({ scrollTop: 0, duration: 0 })
}

async function submit() {
  if (!auth.isAuthenticated) return navigateToLogin('/pages-talent/apply')
  if (auth.user?.real_name_status !== 'verified') {
    uni.showToast({ title: '请先完成实名认证', icon: 'none' })
    setTimeout(() => uni.navigateTo({ url: '/pages/identity-verification/index' }), 800)
    return
  }
  if (submitting.value) return
  if (!primaryPlatform.value || issue(1) || issue(2)) {
    goStep(issue(1) ? 1 : 2)
    return
  }
  const payloadAccounts: TalentAccountPayload[] = []
  for (const account of accounts.value) {
    if (!account.platform) return uni.showToast({ title: '请为每个账号选择平台', icon: 'none' })
    if (!account.accountId.trim()) return uni.showToast({ title: '请填写达人 ID', icon: 'none' })
    if (payloadAccounts.some(item => item.platform_code === account.platform?.code && item.account_id === account.accountId.trim())) {
      return uni.showToast({ title: '请勿重复添加同一账号', icon: 'none' })
    }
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
    const title = error instanceof Error ? error.message : '提交失败'
    if (/验证码|手机号|微信/.test(title)) step.value = 2
    uni.showToast({ title, icon: 'none' })
  } finally {
    submitting.value = false
  }
}

onUnmounted(() => {
  if (countdownTimer) clearInterval(countdownTimer)
})

onLoad(async (query) => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-talent/apply')
    return
  }
  nickname.value = auth.user?.nickname ?? ''
  try {
    meta.value = await getTalentMeta(auth.accessToken as string)
    if (query?.retry) {
      const result = await listMyTalentApplications(auth.accessToken as string)
      const previous = result.items.find(item => item.id === query.retry && item.status === 'rejected')
      if (!previous) return
      const platform = (code: string) => meta.value.platforms.find(item => item.code === code) ?? null
      primaryPlatform.value = platform(previous.primary_platform_code)
      nickname.value = previous.nickname
      gender.value = previous.gender
      typeCodes.value = previous.talent_types.map(item => item.code).filter(code => meta.value.types.some(t => t.code === code))
      intro.value = previous.intro || ''
      materialsText.value = (previous.materials || []).join('\n')
      if (previous.accounts.length) accounts.value = previous.accounts.map(item => ({
        platform: platform(item.platform_code), accountId: item.account_id, accountNickname: item.account_nickname || '',
        homepageUrl: item.homepage_url || '', follower: String(item.follower_count), like: String(item.like_count), collect: String(item.collect_count),
      }))
    }
  } catch {
    uni.showToast({ title: '申请资料加载失败，请重新进入', icon: 'none' })
  }
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent" />
    <template v-else>
      <TalentBanner variant="apply" title="达人入驻申请" />
      <view class="steps">
        <view v-for="(label, i) in steps" :key="label" :class="['stage', { reached: step >= i + 1 }]" @click="i + 1 < step && goStep(i + 1)">
          <view class="number">{{ step > i + 1 ? '✓' : i + 1 }}</view>{{ label }}
        </view>
      </view>
      <view v-if="step === 1" class="card">
        <view class="section-heading"><view class="section-icon"><TalentArt name="profile" /></view>基础资料
          <text class="verified">{{ auth.user?.real_name_status === 'verified' ? '✓ 已实名认证' : '提交前需实名认证' }}</text>
        </view>
        <view class="field">
          <view class="field-icon"><TalentArt name="platform" /></view>
          <text class="label">主营平台<text class="required"> *</text></text>
          <picker class="picker-wrap" mode="selector" :range="platformNames" :disabled="!platformNames.length" @change="onPickPrimaryPlatform">
            <view :class="['picker', primaryPlatform ? '' : 'placeholder']">{{ primaryPlatform?.name || (platformNames.length ? '请选择' : '平台列表加载中') }}</view>
          </picker>
        </view>
        <view class="field">
          <view class="field-icon"><TalentArt name="pencil" /></view>
          <text class="label">达人昵称<text class="required"> *</text></text>
          <input v-model="nickname" class="input" placeholder="用于展示的昵称" maxlength="80" />
        </view>
        <view class="field">
          <view class="field-icon"><TalentArt name="gender" /></view>
          <text class="label">性别</text>
          <view class="genders">
            <view v-for="option in meta.genders" :key="option.value" class="choice" :class="{ chosen: gender === option.value }" @click="gender = option.value">
              <view class="radio" />{{ option.label }}
            </view>
          </view>
        </view>
        <view class="field column">
          <view class="field-icon"><TalentArt name="crown" /></view>
          <text class="label">达人类型<text class="type-note">（可多选）</text></text>
          <view class="chips">
            <text v-if="!meta.types.length" class="chips-empty">类型列表加载中，请稍后重试</text>
            <view
              v-for="item in meta.types"
              :key="item.code"
              :class="['chip', typeCodes.includes(item.code) ? 'on' : '']"
              @click="toggleType(item.code)"
            ><text class="box">{{ typeCodes.includes(item.code) ? '✓' : '' }}</text>{{ item.name }}</view>
          </view>
        </view>
      </view>
      <view v-else-if="step === 2" class="card contacts">
        <view class="section-heading"><view class="section-icon"><TalentArt name="chat" /></view>联系与简介</view>
        <view class="field">
          <view class="field-icon"><TalentArt name="wechat" /></view>
          <text class="label">达人微信<text class="required"> *</text></text>
          <input v-model="wechat" class="input" placeholder="用于商务联系" maxlength="64" />
        </view>
        <view class="field">
          <view class="field-icon"><TalentArt name="phone" /></view>
          <text class="label">手机号<text class="required"> *</text></text>
          <input v-model="phone" class="input" type="number" placeholder="11 位手机号" maxlength="11" />
        </view>
        <view class="field column">
          <view class="field-icon"><TalentArt name="check" /></view>
          <text class="label">验证码<text class="required"> *</text></text>
          <view class="code-row">
            <input v-model="phoneCode" class="input code-input" type="number" placeholder="填写收到的验证码" maxlength="6" />
            <button class="code-btn" :disabled="sendingCode || countdown > 0" @click="sendCode">{{ countdown > 0 ? `${countdown}s 后重发` : sendingCode ? '发送中' : '获取验证码' }}</button>
          </view>
          <text class="hint">用于接收达人合作通知，验证码 5 分钟内有效。</text>
        </view>
        <view class="field column">
          <view class="field-icon"><TalentArt name="note" /></view>
          <text class="label">个人简介</text>
          <textarea v-model="intro" class="textarea" placeholder="简要介绍你的创作方向、内容风格和优势特长" maxlength="500" />
          <view class="count">{{ intro.length }}/500</view>
        </view>
        <view class="field column">
          <view class="field-icon"><TalentArt name="folder" /></view>
          <text class="label">资质材料</text>
          <textarea v-model="materialsText" class="textarea" maxlength="5010" placeholder="每行一个链接或说明，可选" />
        </view>
      </view>

      <view v-else class="card">
        <view class="card-head">
          <view class="section-heading"><view class="section-icon"><TalentArt name="video" /></view>平台账号</view>
          <text class="add" @click="addAccount">+ 添加账号</text>
        </view>
        <view v-for="(account, index) in accounts" :key="index" class="account">
          <view v-if="accounts.length > 1" class="account-head">
            <text class="account-title">账号 {{ index + 1 }}</text>
            <text v-if="accounts.length > 1" class="remove" @click="removeAccount(index)">删除</text>
          </view>
          <view class="field">
            <view class="field-icon"><TalentArt name="layers" /></view>
            <text class="label">平台<text class="required"> *</text></text>
            <picker class="picker-wrap" mode="selector" :range="platformNames" :disabled="!platformNames.length" @change="onPickAccountPlatform(index, $event)">
              <view :class="['picker', account.platform ? '' : 'placeholder']">{{ account.platform?.name || (platformNames.length ? '请选择' : '平台列表加载中') }}</view>
            </picker>
          </view>
          <view class="field">
            <view class="field-icon"><TalentArt name="person" /></view>
            <text class="label">达人 ID<text class="required"> *</text></text>
            <input v-model="account.accountId" class="input" placeholder="平台账号 ID" maxlength="100" />
          </view>
          <view class="field">
            <view class="field-icon"><TalentArt name="nickname" /></view>
            <text class="label">账号昵称</text>
            <input v-model="account.accountNickname" class="input" placeholder="可选" maxlength="80" />
          </view>
          <view class="field">
            <view class="field-icon"><TalentArt name="link" /></view>
            <text class="label">主页链接</text>
            <input v-model="account.homepageUrl" class="input" placeholder="https://" maxlength="500" />
          </view>
          <view class="field">
            <view class="field-icon"><TalentArt name="fans" /></view>
            <text class="label">粉丝数</text>
            <input v-model="account.follower" class="input" type="number" placeholder="0" />
          </view>
          <view class="field">
            <view class="field-icon"><TalentArt name="likes" /></view>
            <text class="label">点赞数</text>
            <input v-model="account.like" class="input" type="number" placeholder="0" />
          </view>
          <view class="field">
            <view class="field-icon"><TalentArt name="star" /></view>
            <text class="label">收藏数</text>
            <input v-model="account.collect" class="input" type="number" placeholder="0" />
          </view>
        </view>
        <view class="account-warning"><view class="warning"><TalentArt name="warning" /></view>请包含主营平台账号，重复账号会被拒绝。</view>
      </view>
      <view class="step-actions">
        <view v-if="step > 1" class="btn back" @click="goStep(step - 1)">上一步</view>
        <view v-if="step < 3" class="btn" @click="goStep(step + 1)">下一步</view>
        <view v-else class="btn" :class="{ disabled: submitting }" @click="submit">{{ submitting ? '提交中…' : '提交入驻申请' }}</view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { min-height: calc(100vh - var(--window-top, 0px)); padding: 0 18rpx 32rpx; background: #eaf2ff; color: #0b132a; box-sizing: border-box; display: flex; flex-direction: column; }
.steps, .card, .step-actions { background: #f9fbff; border-radius: 24rpx; }
.steps { display: flex; padding: 10rpx 0 14rpx; box-shadow: 0 6rpx 16rpx #284b850c; }
.stage { flex: 1; text-align: center; position: relative; color: #454c5a; font-size: 27rpx; }
.stage + .stage::before { content: ''; position: absolute; height: 4rpx; width: 72%; left: -36%; top: 23rpx; background: #ccd4df; }
.number { margin: 0 auto 5rpx; width: 47rpx; line-height: 47rpx; border-radius: 50%; background: #e6ebf4; font-weight: 700; }
.reached { color: #1453c9; font-weight: 700; }
.reached .number, .reached + .reached::before { background: #176df3; color: white; }
.card { flex: 1; margin-top: 16rpx; padding: 12rpx 24rpx 32rpx; border-radius: 26rpx 26rpx 0 0; }
.section-heading { display: flex; align-items: center; gap: 14rpx; font-size: 38rpx; font-weight: 800; margin-bottom: 4rpx; }
.section-icon { width: 123rpx; height: 110rpx; mix-blend-mode: multiply; }
.verified { margin-left: auto; color: #176446; background: #e2f8ed; border-radius: 26rpx; padding: 9rpx 16rpx; font-size: 22rpx; font-weight: 600; }
.field { display: flex; position: relative; align-items: center; padding: 10rpx 0; }
.field-icon { width: 56rpx; height: 56rpx; margin-right: 16rpx; mix-blend-mode: multiply; }
.label { width: 182rpx; font-size: 27rpx; color: #0c111c; font-weight: 700; }
.required,.remove { color: #c02a32; }
.type-note { color: #303746; font-weight: 400; font-size: 24rpx; }
.input, .picker-wrap, .picker, .genders { flex: 1; min-width: 0; }
.input, .picker, .textarea { box-sizing: border-box; height: 58rpx; line-height: 56rpx; padding: 0 18rpx; font-size: 24rpx; color: #253049; background: #f7f9fe; border: 1px solid #d5dce7; border-radius: 13rpx; }
.picker::after { content: ''; float: right; margin: 17rpx 4rpx 0; width: 10rpx; height: 10rpx; border: solid #192439; border-width: 0 3rpx 3rpx 0; transform: rotate(45deg); }
.placeholder,.hint,.count { color: #576275; }
.genders,.choice { display: flex; align-items: center; justify-content: space-between; }
.choice { font-size: 27rpx; min-height: 62rpx; gap: 12rpx; }
.radio,.box { border: 1px solid #929aa8; box-sizing: border-box; height: 30rpx; width: 30rpx; border-radius: 50%; background: white; }
.chosen .radio { border: 9rpx solid #186bf3; }
.column { display: block; padding-left: 72rpx; margin-top: 16rpx; }
.column .field-icon,.contacts .field-icon { position: absolute; top: 4rpx; left: 0; }
.chips { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 12rpx 14rpx; margin: 22rpx 4rpx 0 -38rpx; }
.chips-empty { grid-column: 1/-1; font-size: 25rpx; }
.chip { display: flex; gap: 10rpx; align-items: center; justify-content: center; min-height: 50rpx; padding: 0 4rpx; border-radius: 14rpx; border: 1px solid #dfe4eb; background: #f2f4f9; font-size: 24rpx; font-weight: 500; }
.box { border-radius: 6rpx; height: 26rpx; width: 26rpx; text-align: center; font-size: 20rpx; line-height: 24rpx; flex-shrink: 0; }
.chip.on { color: #1359d1; border-color: #3984f5; background: #e9f3ff; }
.on .box { background: #166bf5; color: white; border-color: #166bf5; }
.contacts .field { display: block; padding-left: 74rpx; margin: 0; }
.contacts .label { display: block; width: auto; margin-bottom: 6rpx; }
.code-row { display: flex; gap: 16rpx; }
.code-btn { background: #126af3; color: white; font-weight: 600; font-size: 24rpx; line-height: 60rpx; border-radius: 14rpx; }
.hint { display: block; font-size: 22rpx; margin-top: 6rpx; }
.textarea { width: 100%; height: 154rpx; padding: 10rpx 14rpx 30rpx; line-height: 1.5; }
.count { position: absolute; bottom: 16rpx; right: 14rpx; font-size: 21rpx; }
.add { display: block; text-align: center; border: 1px dashed #92afd8; border-radius: 15rpx; background: #edf4ff; font-size: 31rpx; color: #135ad5; font-weight: 700; line-height: 94rpx; margin: 12rpx 0 18rpx; }
.account { border: 1px solid #e5ebf6; border-radius: 20rpx; padding: 10rpx 16rpx; }
.account + .account { margin-top: 18rpx; }
.account .label { width: 150rpx; font-size: 25rpx; }
.account-head { display: flex; justify-content: space-between; font-size: 26rpx; font-weight: 600; }
.account-warning { margin-top: 20rpx; border-radius: 14rpx; display: flex; align-items: center; background: #fff2e7; color: #874110; padding: 12rpx 30rpx; font-size: 23rpx; }
.warning { width: 44rpx; height: 44rpx; margin-right: 12rpx; mix-blend-mode: multiply; }
.step-actions { display: flex; gap: 18rpx; position: relative; border-radius: 0 0 26rpx 26rpx; padding: 24rpx 18rpx calc(28rpx + env(safe-area-inset-bottom)); }
.btn { flex: 1; background: linear-gradient(110deg,#1675fb,#1060ef); color: white; font-size: 34rpx; text-align: center; line-height: 86rpx; font-weight: 700; border-radius: 24rpx; }
.back { flex: .8; background: transparent; color: #1458be; box-shadow: inset 0 0 0 2rpx #7191c4; }
.disabled,.code-btn[disabled] { opacity: .6; }
</style>
