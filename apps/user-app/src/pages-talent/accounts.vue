<script setup lang="ts">
import TalentBanner from '@/components/TalentBanner.vue'
import TalentArt from '@/components/TalentArt.vue'
import { computed, onUnmounted, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import {
  addTalentAccount,
  deleteTalentAccount,
  getTalentCenter,
  getTalentMeta,
  listTalentProfileChangeRequests,
  sendTalentProfileChangePhoneCode,
  updateTalentAccount,
  updateTalentProfile,
  type TalentCenter,
  type TalentMeta,
  type TalentOption,
} from '@/api/talent'

type ChangeRequestItem = NonNullable<Awaited<ReturnType<typeof listTalentProfileChangeRequests>>['latest']>

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_talent'))

const meta = ref<TalentMeta>({ platforms: [], types: [], task_categories: [], levels: [], genders: [] })
const center = ref<TalentCenter | null>(null)
const saving = ref(false)
const editorOpen = ref(false)
const editingId = ref<string | null>(null)

const profileForm = reactive({
  displayName: '',
  gender: 'unknown',
  intro: '',
  wechat: '',
  phone: '',
})

const originalPhone = ref('')
const phoneCode = ref('')
const codeSending = ref(false)
const codeCountdown = ref(0)
let codeTimer: ReturnType<typeof setInterval> | null = null
// 后端要求变更手机号时提供验证码，前端据此决定是否展示验证码输入。
const phoneChanged = computed(() => profileForm.phone.trim() !== originalPhone.value)

// 最近一次资料变更的复核进度，让用户能看到待审状态与驳回原因。
const latestChange = ref<ChangeRequestItem | null>(null)
const changeStatusLabels: Record<string, string> = {
  pending: '资料变更待平台复核',
  approved: '资料变更已通过',
  rejected: '资料变更被驳回',
}

function changeStatusText(item: ChangeRequestItem) {
  return changeStatusLabels[item.status] ?? '资料变更已处理'
}

const accountForm = reactive({
  platform: null as TalentOption | null,
  accountId: '',
  accountNickname: '',
  homepageUrl: '',
  follower: '',
  like: '',
  collect: '',
})

const genderLabel = computed(() => meta.value.genders.find((item) => item.value === profileForm.gender)?.label ?? '保密')

const platformNames = computed(() => meta.value.platforms.map((item) => item.name))

function onPickAccountPlatform(event: { detail: { value: string | number } }) {
  const picked = meta.value.platforms[Number(event.detail.value)]
  if (picked) accountForm.platform = picked
}

function pickGender() {
  uni.showActionSheet({
    itemList: meta.value.genders.map((item) => item.label),
    success: (res) => {
      const picked = meta.value.genders[res.tapIndex]
      if (picked) profileForm.gender = picked.value
    },
  })
}

function applyCenter(data: TalentCenter) {
  center.value = data
  if (data.profile) {
    profileForm.displayName = data.profile.display_name
    profileForm.intro = data.profile.intro ?? ''
    profileForm.wechat = data.profile.wechat ?? ''
    profileForm.phone = data.profile.phone ?? ''
    profileForm.gender = data.profile.gender
    originalPhone.value = data.profile.phone ?? ''
    phoneCode.value = ''
  }
}

async function load() {
  if (!auth.isAuthenticated) return
  failed.value = false
  try {
    applyCenter(await getTalentCenter(auth.accessToken as string))
  } catch {
    failed.value = true
    uni.showToast({ title: '达人资料加载失败', icon: 'none' })
  }
  try {
    latestChange.value = (await listTalentProfileChangeRequests(auth.accessToken as string)).latest
  } catch {
    // 变更记录失败不影响资料编辑
  }
}

function toCount(value: string): number {
  const parsed = Number.parseInt(value, 10)
  return Number.isFinite(parsed) && parsed > 0 ? parsed : 0
}

function startCodeCountdown() {
  codeCountdown.value = 60
  if (codeTimer) clearInterval(codeTimer)
  codeTimer = setInterval(() => {
    codeCountdown.value -= 1
    if (codeCountdown.value <= 0 && codeTimer) {
      clearInterval(codeTimer)
      codeTimer = null
    }
  }, 1000)
}

async function sendPhoneCode() {
  if (codeSending.value || codeCountdown.value > 0) return
  const phone = profileForm.phone.trim()
  if (!/^1[3-9]\d{9}$/.test(phone)) return uni.showToast({ title: '请填写有效手机号', icon: 'none' })
  codeSending.value = true
  try {
    await sendTalentProfileChangePhoneCode(phone)
    uni.showToast({ title: '验证码已发送', icon: 'success' })
    startCodeCountdown()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '验证码发送失败', icon: 'none' })
  } finally {
    codeSending.value = false
  }
}

async function saveProfile() {
  if (saving.value) return
  if (!profileForm.displayName.trim()) return uni.showToast({ title: '达人昵称不能为空', icon: 'none' })
  if (profileForm.phone && !/^1[3-9]\d{9}$/.test(profileForm.phone.trim())) {
    return uni.showToast({ title: '请填写有效手机号', icon: 'none' })
  }
  // 手机号属于身份信息，后端要求验证码，避免被改成未验证号码。
  if (phoneChanged.value && !phoneCode.value.trim()) {
    return uni.showToast({ title: '变更手机号请先获取并填写验证码', icon: 'none' })
  }
  saving.value = true
  try {
    const result = await updateTalentProfile({
      display_name: profileForm.displayName.trim(),
      gender: profileForm.gender,
      intro: profileForm.intro.trim(),
      wechat: profileForm.wechat.trim() || undefined,
      phone: profileForm.phone.trim() || undefined,
      phone_verification_code: phoneChanged.value ? phoneCode.value.trim() : undefined,
    }, auth.accessToken as string)
    // 关键字段变更需平台复核，提示语必须区分「已保存」与「已提交复核」。
    uni.showToast({ title: result.change_request ? '已提交资料复核' : '资料已保存', icon: 'success' })
    await load()
    if (!failed.value) editingProfile.value = false
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '保存失败', icon: 'none' })
  } finally {
    saving.value = false
  }
}

const editingProfile = ref(false)
const loaded = ref(false)
const failed = ref(false)

function cancelProfile() {
  if (saving.value || !center.value) return
  applyCenter(center.value)
  editingProfile.value = false
}

function openCenter() {
  uni.navigateTo({ url: '/pages-talent/center' })
}

function openAdd() {
  editingId.value = null
  accountForm.platform = null
  accountForm.accountId = ''
  accountForm.accountNickname = ''
  accountForm.homepageUrl = ''
  accountForm.follower = ''
  accountForm.like = ''
  accountForm.collect = ''
  uni.pageScrollTo({ scrollTop: 0, duration: 0 })
  editorOpen.value = true
}

function openEdit(account: NonNullable<TalentCenter['profile']>['accounts'][number]) {
  editingId.value = account.id
  accountForm.platform = meta.value.platforms.find((item) => item.name === account.platform_name)
    ?? { code: '', name: account.platform_name }
  accountForm.accountId = account.account_id
  accountForm.accountNickname = account.account_nickname ?? ''
  accountForm.homepageUrl = account.homepage_url ?? ''
  accountForm.follower = String(account.follower_count)
  accountForm.like = String(account.like_count)
  accountForm.collect = String(account.collect_count)
  uni.pageScrollTo({ scrollTop: 0, duration: 0 })
  editorOpen.value = true
}

async function saveAccount() {
  if (saving.value) return
  if (!accountForm.platform?.code) return uni.showToast({ title: '请选择平台', icon: 'none' })
  if (!accountForm.accountId.trim()) return uni.showToast({ title: '请填写达人 ID', icon: 'none' })
  saving.value = true
  try {
    const payload = {
      platform_code: accountForm.platform.code,
      account_id: accountForm.accountId.trim(),
      account_nickname: accountForm.accountNickname.trim() || undefined,
      homepage_url: accountForm.homepageUrl.trim() || undefined,
      follower_count: toCount(accountForm.follower),
      like_count: toCount(accountForm.like),
      collect_count: toCount(accountForm.collect),
    }
    const result = editingId.value
      ? await updateTalentAccount(editingId.value, payload, auth.accessToken as string)
      : await addTalentAccount(payload, auth.accessToken as string)
    applyCenter(result.center)
    editorOpen.value = false
    uni.showToast({ title: '账号已保存', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '保存失败', icon: 'none' })
  } finally {
    saving.value = false
  }
}

async function setPrimary(accountId: string) {
  saving.value = true
  try {
    const result = await updateTalentAccount(accountId, { is_primary: true }, auth.accessToken as string)
    applyCenter(result.center)
    uni.showToast({ title: '已设为主营', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '操作失败', icon: 'none' })
  } finally {
    saving.value = false
  }
}

function removeAccount(account: NonNullable<TalentCenter['profile']>['accounts'][number]) {
  uni.showModal({
    title: '删除账号',
    content: `确认删除 ${account.platform_name} 账号 ${account.account_id}？`,
    success: async (res) => {
      if (!res.confirm) return
      saving.value = true
      try {
        const result = await deleteTalentAccount(account.id, auth.accessToken as string)
        applyCenter(result.center)
        uni.showToast({ title: '已删除', icon: 'success' })
      } catch (error) {
        uni.showToast({ title: error instanceof Error ? error.message : '删除失败', icon: 'none' })
      } finally {
        saving.value = false
      }
    },
  })
}

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-talent/accounts')
    return
  }
  try {
    meta.value = await getTalentMeta(auth.accessToken as string)
  } catch {
    // 字典失败时仍可展示已有资料
  }
  await load()
  loaded.value = true
})

onUnmounted(() => {
  if (codeTimer) clearInterval(codeTimer)
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent" />
    <view v-else-if="!loaded" class="card">正在加载资料…</view>
    <view v-else-if="failed" class="card" @click="load">加载失败，点击重试</view>
    <view v-else-if="!center?.profile || !center.can_manage" class="card">
      <view class="portrait"><TalentArt name="talent_accounts" /></view>
      <view>{{ center?.profile ? '达人身份已停用，暂不可编辑' : '入驻后即可管理资料与平台账号' }}</view>
      <view class="btn" @click="openCenter">查看达人中心</view>
    </view>
    <template v-else>
      <TalentBanner variant="account" :title="editingProfile ? '编辑达人资料' : editorOpen ? (editingId ? '编辑平台账号' : '添加平台账号') : '资料与账号管理'" />
      <view v-if="!editorOpen" :class="['card', { overview: !editingProfile }]">
        <view class="section-heading">
          <image v-if="auth.user?.avatar_url" class="portrait" :src="auth.user.avatar_url" mode="aspectFill" />
          <view v-else class="portrait initials">{{ center.profile.display_name.slice(0, 1) }}</view>
          <view>{{ center.profile.display_name }}<view class="badge">{{ center.level?.name || '校园创作者' }}</view></view>
        </view>
        <view v-if="latestChange" :class="['change-tip', latestChange.status]">
          <text class="change-text">
            {{ changeStatusText(latestChange) }}
          </text>
          <text v-if="latestChange.status === 'rejected' && latestChange.review_note" class="change-note">
            驳回原因：{{ latestChange.review_note }}
          </text>
        </view>
        <view v-if="!editingProfile">
          <view class="summary-row" @click="editingProfile = true">
            <view class="section-icon"><TalentArt name="profile" /></view><view>个人资料<view class="sub">查看与管理你的达人资料</view></view>
            <text class="add">编辑资料</text>
          </view>
          <view class="summary-row">
            <view class="section-icon"><TalentArt name="contact" /></view>
            <view>联系方式<text class="privacy">（已脱敏）</text>
              <view class="sub"><view class="inline-icon"><TalentArt name="wechat" /></view>微信　{{ center.profile.wechat ? center.profile.wechat.slice(0, 1) + '****' : '未填写' }}</view>
              <view class="sub"><view class="inline-icon"><TalentArt name="phone" /></view>手机号　{{ center.profile.phone ? center.profile.phone.slice(0, 3) + '****' + center.profile.phone.slice(-4) : '未填写' }}</view>
            </view>
          </view>
        </view>
        <template v-else>
        <view class="field">
          <text class="label">达人昵称</text>
          <input v-model="profileForm.displayName" class="input" maxlength="80" />
        </view>
        <view class="field" @click="pickGender">
          <text class="label">性别</text>
          <text class="picker">{{ genderLabel }}</text>
        </view>
        <view class="field">
          <text class="label">达人微信</text>
          <input v-model="profileForm.wechat" class="input" maxlength="64" />
        </view>
        <view class="field">
          <text class="label">手机号</text>
          <input v-model="profileForm.phone" class="input" type="number" maxlength="11" />
        </view>
        <view v-if="phoneChanged" class="field">
          <text class="label">验证码</text>
          <view class="code-row">
            <input v-model="phoneCode" class="input" type="number" maxlength="6" placeholder="变更手机号需短信验证" />
            <text class="code-send" :class="{ disabled: codeSending || codeCountdown > 0 }" @click="sendPhoneCode">
              {{ codeCountdown > 0 ? `${codeCountdown}s 后重发` : codeSending ? '发送中…' : '获取验证码' }}
            </text>
          </view>
        </view>
        <view class="field column">
          <text class="label">个人简介</text>
          <textarea v-model="profileForm.intro" class="textarea" maxlength="500" />
          <view class="counter">{{ profileForm.intro.length }}/500</view>
        </view>
        <view class="btn" :class="{ disabled: saving }" @click="saveProfile">保存资料</view>
        <view class="back-link" @click="cancelProfile">取消编辑</view>
        </template>
      </view>

      <view v-if="!editingProfile" class="card">
        <view v-if="!editorOpen" class="card-head">
          <text class="sec-title">平台账号</text>

        </view>

        <view v-if="editorOpen" class="editor">
          <view class="field">
            <text class="label">平台<text class="required"> *</text></text>
            <picker class="picker-wrap" mode="selector" :range="platformNames" :disabled="!platformNames.length" @change="onPickAccountPlatform">
              <view :class="['picker', accountForm.platform ? '' : 'placeholder']">{{ accountForm.platform?.name || (platformNames.length ? '请选择' : '平台列表加载中') }}</view>
            </picker>
          </view>
          <view class="field">
            <text class="label">达人 ID<text class="required"> *</text></text>
            <input v-model="accountForm.accountId" placeholder="请输入平台达人 ID" class="input" maxlength="100" />
          </view>
          <view class="field">
            <text class="label">账号昵称</text>
            <input v-model="accountForm.accountNickname" placeholder="请输入账号昵称（选填）" class="input" maxlength="80" />
          </view>
          <view class="field">
            <text class="label">主页链接</text>
            <input v-model="accountForm.homepageUrl" class="input" placeholder="https://" maxlength="500" />
          </view>
          <view class="numbers">
          <view class="field">
            <text class="label">粉丝数</text>
            <input v-model="accountForm.follower" class="input" type="number" placeholder="请输入数字" />
          </view>
          <view class="field">
            <text class="label">点赞数</text>
            <input v-model="accountForm.like" class="input" type="number" placeholder="请输入数字" />
          </view>
          <view class="field">
            <text class="label">收藏数</text>
            <input v-model="accountForm.collect" class="input" type="number" placeholder="请输入数字" />
          </view>
          </view>
          <view class="editor-actions">
            <text class="cancel" @click="!saving && (editorOpen = false)">取消</text>
            <view class="save" :class="{ disabled: saving }" @click="saveAccount">保存账号</view>
          </view>
        </view>

        <template v-if="!editorOpen">
        <view v-for="account in center.profile.accounts" :key="account.id" class="account">
          <view class="row" @click="openEdit(account)">
            <view class="network"><TalentArt :name="account.platform_name === '小红书' ? 'red' : account.platform_name === '抖音' ? 'douyin' : 'video'" /></view>
            <text class="account-name">{{ account.platform_name }}{{ account.is_primary ? ' · 主营' : '' }}</text>
            <text class="account-id">{{ account.account_id }}</text>
          </view>
          <text v-if="account.account_nickname" class="account-meta">{{ account.account_nickname }}</text>
          <text class="account-meta">粉丝 {{ account.follower_count }} · 点赞 {{ account.like_count }} · 收藏 {{ account.collect_count }}</text>
          <view class="account-actions">
            <text class="action" @click="openEdit(account)">编辑</text>
            <text v-if="!account.is_primary" class="action" @click="setPrimary(account.id)">设为主营</text>
            <text v-if="!account.is_primary" class="action danger" @click="removeAccount(account)">删除</text>
          </view>
        </view>
        <view class="new-account" @click="openAdd">+ 添加账号</view>
        <text class="tip">主营账号不可删除；至少保留一个平台账号。修改账号 ID 会重新校验唯一性。</text>
        </template>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #2369fa; --green-deep: #145bea; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #eaf2ff; padding: 0 18rpx 60rpx; }
.card { margin-bottom: 20rpx; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.card-head { display: flex; justify-content: space-between; align-items: center; }
.sec-title { display: block; font-size: 38rpx; font-weight: 800; color: var(--ink); margin-bottom: 12rpx; }
.add { font-size: 24rpx; color: var(--green-deep); font-weight: 700; }
.field { display: flex; align-items: center; padding: 20rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.field.column { display: block; }
.label { width: 190rpx; font-size: 26rpx; color: var(--ink); font-weight: 600; }
.input { flex: 1; font-size: 26rpx; }
.code-row { flex: 1; display: flex; align-items: center; gap: 16rpx; }
.code-send { flex: none; font-size: 24rpx; color: var(--brand, #2f6bff); }
.code-send.disabled { opacity: .5; }
.change-tip { margin: 16rpx 0; padding: 16rpx 20rpx; border-radius: 12rpx; background: #FFF7E6; }
.change-tip.rejected { background: #FFF1F0; }
.change-tip.approved { background: #F6FFED; }
.change-text { display: block; font-size: 24rpx; color: var(--ink); }
.change-note { display: block; margin-top: 6rpx; font-size: 22rpx; color: #D4380D; }
.picker { flex: 1; font-size: 26rpx; color: #42526A; }
.picker-wrap { flex: 1; }
.picker.placeholder { color: #8A94A6; }
.textarea { width: 100%; height: 140rpx; margin-top: 12rpx; font-size: 25rpx; color: #42526A; }
.btn { margin-top: 24rpx; height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; background: linear-gradient(135deg, #408afe, #145bea); color: #fff; font-size: 27rpx; font-weight: 800; }
.btn.disabled, .save.disabled { opacity: .6; }
.editor { margin-top: 12rpx; padding: 16rpx 20rpx; background: #F7F9FB; border-radius: 14rpx; }
.editor-actions { display: flex; justify-content: flex-end; align-items: center; margin-top: 16rpx; }
.cancel { font-size: 25rpx; color: var(--muted); margin-right: 24rpx; }
.save { padding: 14rpx 32rpx; border-radius: 999rpx; background: var(--green); color: #fff; font-size: 24rpx; font-weight: 700; }
.account { margin-top: 18rpx; padding-top: 18rpx; border-top: 1rpx solid #F2F4F7; }
.row { display: flex; justify-content: space-between; align-items: center; }
.account-name { font-size: 26rpx; font-weight: 700; color: var(--ink); }
.account-id { font-size: 22rpx; color: var(--muted); }
.account-meta { display: block; margin-top: 6rpx; font-size: 21rpx; color: var(--muted); }
.account-actions { display: flex; margin-top: 10rpx; }
.action { margin-right: 28rpx; font-size: 23rpx; color: var(--green-deep); font-weight: 700; }
.action.danger { color: #F04438; }
.tip { display: block; margin-top: 16rpx; font-size: 21rpx; color: var(--muted); line-height: 1.6; }

.page { box-sizing: border-box; color: #101b35; }
.card, .empty { border-radius: 26rpx; background: #fcfdff; box-shadow: 0 6rpx 16rpx #23468810; }
.section-heading { display: flex; align-items: center; gap: 14rpx; margin-bottom: 14rpx; font-size: 34rpx; font-weight: 750; }
.section-icon { width: 78rpx; height: 72rpx; }
.btn { border-radius: 24rpx; }

.field { padding: 12rpx 0; border: 0; }
.field .input, .picker, .textarea { box-sizing: border-box; padding: 0 16rpx; background: #f3f6fc; border: 1px solid #e2e9f6; border-radius: 14rpx; }
.field .input, .picker { min-width: 0; height: 72rpx; line-height: 72rpx; }
.picker::after { content: '⌄'; float: right; }
.textarea { padding: 16rpx; }
.label { width: 170rpx; }
.column .label { width: auto; }
.add { background: #e5efff; padding: 12rpx 20rpx; border-radius: 14rpx; }

.portrait { width: 116rpx; height: 116rpx; border-radius: 50%; }
.sub { margin-top: 8rpx; color: #536383; font-size: 24rpx; font-weight: 400; }
.summary-row { display: flex; align-items: center; gap: 22rpx; padding: 30rpx 0; border-top: 1px solid #e5ebf7; font-weight: 700; font-size: 30rpx; }
.summary-row .add { margin-left: auto; }
.back-link { text-align: center; padding: 22rpx; color: #345b94; font-size: 26rpx; }
.card .editor { padding: 0; background: transparent; }
.account { background: #f2f6ff; padding: 22rpx; border-radius: 22rpx; overflow-wrap: anywhere; }


.page .overview { background: transparent; padding: 0; box-shadow: none; }
.overview .section-heading,.overview .summary-row { gap: 22rpx; background: #fafcff; border-radius: 24rpx; padding: 20rpx 28rpx; margin-bottom: 16rpx; box-shadow: 0 4rpx 12rpx #20477c0d; }
.overview .section-heading { font-size: 42rpx; }
.portrait { width: 158rpx; height: 158rpx; }
.badge { display: table; margin-top: 10rpx; background: #e1edff; border-radius: 32rpx; color: #115bd6; font-size: 25rpx; padding: 8rpx 20rpx; }
.summary-row .section-icon { width: 112rpx; height: 106rpx; mix-blend-mode: multiply; }
.summary-row .add { color: white; background: #166cf6; border-radius: 32rpx; font-size: 23rpx; }
.sub { display: flex; align-items: center; font-size: 23rpx; }
.inline-icon { width: 40rpx; height: 40rpx; margin-right: 12rpx; }
.privacy { font-size: 22rpx; font-weight: 400; color: #58647c; }
.network { width: 76rpx; height: 76rpx; border-radius: 18rpx; margin-right: 18rpx; }
.account .account-name { flex: 1; font-size: 29rpx; }
.account-id { max-width: 44%; color: #4c576b; }
.account-meta { font-size: 23rpx; color: #57647b; }
.new-account { margin: 24rpx 0; line-height: 94rpx; border-radius: 20rpx; background: #e3eeff; color: #1358c4; text-align: center; font-size: 32rpx; font-weight: 700; }
.editor .field { display: block; margin-bottom: 14rpx; }
.editor .input,.editor .picker { display: block; margin-top: 12rpx; }
.editor .label { font-size: 29rpx; }
.required { color: #c93137; }
.numbers { display: flex; gap: 18rpx; }
.numbers .field { flex: 1; min-width: 0; }
.numbers .input { font-size: 23rpx; }
.editor-actions { margin-top: 40rpx; }
.editor-actions .save,.card .btn { border-radius: 24rpx; font-size: 32rpx; line-height: 86rpx; }
.editor-actions .save { flex: 1; padding: 0; text-align: center; }
.editor-actions .cancel { font-size: 28rpx; padding: 20rpx; color: #174ea0; }
.counter { text-align: right; font-size: 22rpx; color: #59647b; }


.initials { background: #e1edff; color: #155cbb; font-size: 66rpx; line-height: 158rpx; text-align: center; font-weight: 700; }
.page .overview { border: 0; }
.overview .summary-row > view { min-width: 0; }
.summary-row .add { white-space: nowrap; flex-shrink: 0; }
.overview .section-heading > view:last-child { min-width: 0; overflow-wrap: anywhere; }
.account .account-actions { margin-top: 14rpx; gap: 28rpx; }
.account .action { font-size: 25rpx; }
.numbers .input { padding-inline: 10rpx; }

</style>
