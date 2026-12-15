<script setup lang="ts">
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
  try {
    applyCenter(await getTalentCenter(auth.accessToken as string))
  } catch {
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
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '保存失败', icon: 'none' })
  } finally {
    saving.value = false
  }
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
  editorOpen.value = true
}

async function saveAccount() {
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
})

onUnmounted(() => {
  if (codeTimer) clearInterval(codeTimer)
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent" />
    <template v-else-if="center?.profile">
      <view class="card">
        <text class="sec-title">基础资料</text>
        <view v-if="latestChange" :class="['change-tip', latestChange.status]">
          <text class="change-text">
            {{ changeStatusText(latestChange) }}
          </text>
          <text v-if="latestChange.status === 'rejected' && latestChange.review_note" class="change-note">
            驳回原因：{{ latestChange.review_note }}
          </text>
        </view>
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
        </view>
        <view class="btn" :class="{ disabled: saving }" @click="saveProfile">保存资料</view>
      </view>

      <view class="card">
        <view class="card-head">
          <text class="sec-title">平台账号</text>
          <text class="add" @click="openAdd">+ 添加账号</text>
        </view>

        <view v-if="editorOpen" class="editor">
          <view class="field">
            <text class="label">平台</text>
            <picker class="picker-wrap" mode="selector" :range="platformNames" :disabled="!platformNames.length" @change="onPickAccountPlatform">
              <view :class="['picker', accountForm.platform ? '' : 'placeholder']">{{ accountForm.platform?.name || (platformNames.length ? '请选择' : '平台列表加载中') }}</view>
            </picker>
          </view>
          <view class="field">
            <text class="label">达人 ID</text>
            <input v-model="accountForm.accountId" class="input" maxlength="100" />
          </view>
          <view class="field">
            <text class="label">账号昵称</text>
            <input v-model="accountForm.accountNickname" class="input" maxlength="80" />
          </view>
          <view class="field">
            <text class="label">主页链接</text>
            <input v-model="accountForm.homepageUrl" class="input" placeholder="https://" maxlength="500" />
          </view>
          <view class="field">
            <text class="label">粉丝数</text>
            <input v-model="accountForm.follower" class="input" type="number" />
          </view>
          <view class="field">
            <text class="label">点赞数</text>
            <input v-model="accountForm.like" class="input" type="number" />
          </view>
          <view class="field">
            <text class="label">收藏数</text>
            <input v-model="accountForm.collect" class="input" type="number" />
          </view>
          <view class="editor-actions">
            <text class="cancel" @click="editorOpen = false">取消</text>
            <view class="save" :class="{ disabled: saving }" @click="saveAccount">保存账号</view>
          </view>
        </view>

        <view v-for="account in center.profile.accounts" :key="account.id" class="account">
          <view class="row">
            <text class="account-name">{{ account.platform_name }}{{ account.is_primary ? ' · 主营' : '' }}</text>
            <text class="account-id">{{ account.account_id }}</text>
          </view>
          <text class="account-meta">{{ account.account_nickname || '—' }}</text>
          <text class="account-meta">粉丝 {{ account.follower_count }} · 点赞 {{ account.like_count }} · 收藏 {{ account.collect_count }}</text>
          <view class="account-actions">
            <text class="action" @click="openEdit(account)">编辑</text>
            <text v-if="!account.is_primary" class="action" @click="setPrimary(account.id)">设为主营</text>
            <text v-if="!account.is_primary" class="action danger" @click="removeAccount(account)">删除</text>
          </view>
        </view>
        <text class="tip">主营账号不可删除；至少保留一个平台账号。修改账号 ID 会重新校验唯一性。</text>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding: 24rpx 24rpx 60rpx; }
.card { margin-bottom: 20rpx; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.card-head { display: flex; justify-content: space-between; align-items: center; }
.sec-title { display: block; font-size: 28rpx; font-weight: 800; color: var(--ink); margin-bottom: 8rpx; }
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
.btn { margin-top: 24rpx; height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 27rpx; font-weight: 800; }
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
</style>