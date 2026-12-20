<template>
  <view :style="navAreaStyle" class="settings-page circle-theme circle-admin">
    <CircleSky />
    <view class="circle-back" role="button" @click="returnFromAdmin">‹　圈子管理</view>
    <view class="hero">

      <text class="hero-title">{{ form.name || '未命名圈子' }}</text>
      <text class="hero-sub">{{ editing ? '修改口令后已用次数会重置' : (form.description || '圈主 · ' + (panel?.stats.member_count ?? circleStore.circle?.member_count ?? 0) + ' 位成员') }}</text>
    </view>

    <view v-if="loading" class="card">
      <view class="tm-skeleton skel-line" />
      <view class="tm-skeleton skel-line" />
    </view>

    <template v-else-if="!editing && form.name">
      <view class="card overview">
        <view class="overview-row" @click="editing = true"><view class="overview-title"><CircleIcon class="line-icon" name="pen-brand" />圈资料</view><text>编辑 ›</text></view>
        <view class="overview-info">
          <image :src="coverPreview || '/static/circle-ui/01/cover_campus.png'" mode="aspectFill" />
          <view>{{ form.name }}<text>{{ form.description || categoryLabels[categoryIndex] }}</text></view>
        </view>
      </view>
      <view class="card overview">
        <view class="overview-row" @click="editing = true"><text>入圈方式</text><text>{{ labels[modes.indexOf(mode)] }} ›</text></view>
        <template v-if="mode === 'review'">
          <view v-if="!requests.length">暂无待审申请</view>
          <view v-for="item in requests" :key="item.id" class="review-row">
            <view>{{ item.nickname || '同学' }}<text>{{ item.created_at }}</text></view>
            <button size="mini" @click="decide(item.id, false)">拒绝</button>
            <button size="mini" style="background:#1865d8;color:white" @click="decide(item.id, true)">通过</button>
          </view>
        </template>
      </view>
      <view v-if="isCodeCircle" class="card overview">
        <CircleCodeBar :code="form.join_code" compact editable @copy="copyCode" @edit="editing = true" />
        <view class="code-facts">
          <view><text>▣</text>{{ form.code_expires_at || '长期有效' }}</view>
          <view><text>∞</text>{{ form.code_max_uses ? '限用 ' + form.code_max_uses + ' 次' : '不限次数' }}</view>
          <view><text>▥</text>已用 {{ codeUsedCount }} 次</view>
        </view>
      </view>
      <view v-for="entry in summaries" :key="entry.icon" class="card overview digest" @click="openAdmin(entry.path)">
        <CircleIcon class="line-icon" :name="entry.icon === 'people' ? 'users-mist' : entry.icon === 'activity' ? 'clock-gold' : 'megaphone-amber'" />
        <view class="digest-copy">{{ entry.label }}<text>{{ entry.info }}</text></view>
        <view v-if="entry.icon === 'notice'" class="excerpt">{{ panel?.overview?.latest || '暂无公告' }}</view>
        <view v-else class="digest-people">
          <view v-for="person in entry.users" :key="person.user_id || person.nickname" class="digest-face"><CircleFace :seed="person.nickname" /></view>
          <view v-if="entry.icon === 'people' && (panel?.stats.member_count || 0) > 3" class="more-count">+{{ (panel?.stats.member_count || 0) - 3 }}</view>
        </view>
        <text class="digest-next">›</text>
      </view>
    </template>
    <template v-else>
      <view class="card">
        <view class="card-head">
          <text class="card-label">基础信息</text>
        </view>
        <view class="field">
          <text class="field-label">圈子名称</text>
          <input v-model="form.name" class="field-input" maxlength="60" placeholder="请输入圈子名称" />
        </view>
        <view class="field">
          <text class="field-label">圈子简介</text>
          <textarea v-model="form.description" class="field-textarea" maxlength="1000" placeholder="介绍一下圈子，方便新成员了解" />
        </view>
        <view class="field">
          <text class="field-label">分类</text>
          <picker :range="categoryLabels" :value="categoryIndex" @change="changeCategory">
            <view class="field-picker">{{ categoryLabels[categoryIndex] }}</view>
          </picker>
        </view>
        <view class="field">
          <text class="field-label">封面图</text>
          <view class="cover-row">
            <image v-if="coverPreview" class="cover-preview" :src="coverPreview" mode="aspectFill" />
            <view v-else class="cover-placeholder">暂无封面</view>
            <view class="cover-actions">
              <button class="cover-btn" :loading="uploadingCover" @click="pickCover">选择图片</button>
              <text v-if="coverPreview" class="cover-remove" @click="clearCover">移除</text>
            </view>
          </view>
          <text class="field-hint">支持 JPG、PNG、WebP，10MB 以内</text>
        </view>
      </view>

      <picker :range="labels" :value="modes.indexOf(mode)" @change="mode = modes[Number($event.detail.value)]">
        <view class="card overview-row"><text>入圈方式</text><text>{{ labels[modes.indexOf(mode)] }} ›</text></view>
      </picker>
      <view v-if="isCodeCircle" class="card">
        <view class="card-head">
          <text class="card-label">入圈口令</text>
          <button class="reset-btn" @click="regenerateCode">生成新口令</button>
        </view>
        <view class="field">
          <text class="field-label">当前口令</text>
          <input v-model="form.join_code" class="field-input code" maxlength="32" placeholder="6-32 位字母或数字" />
        </view>
        <view class="field">
          <text class="field-label">有效期</text>
          <picker mode="date" :value="form.code_expires_at" @change="changeExpiry">
            <view class="field-picker">{{ form.code_expires_at || '长期有效' }}</view>
          </picker>
          <text v-if="form.code_expires_at" class="field-hint" @click="form.code_expires_at = ''">清除有效期</text>
        </view>
        <view class="field">
          <text class="field-label">使用上限</text>
          <input v-model="form.code_max_uses" class="field-input" type="number" placeholder="留空表示不限次数" />
        </view>
        <text class="code-hint">当前口令已使用 {{ codeUsedCount }} 次；修改口令后重新计数。</text>
      </view>

      <button class="save-btn" :loading="saving" @click="save">保存设置</button>
    </template>
    <CircleTabBar />
  </view>
</template>

<script setup lang="ts">
import CircleIcon from '@/components/circle/CircleIcon.vue'
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import CircleCodeBar from '@/components/circle/CircleCodeBar.vue'
import CircleFace from '@/components/circle/CircleFace.vue'
import type { CircleManageResult } from '@/api/circles'
import CircleSky from '@/components/circle/CircleSky.vue'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { getJoinRequests, reviewJoin, getCircleManage, updateCircleSettings } from '@/api/circles'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'

const editing = ref(false)
function copyCode() {
  uni.setClipboardData({ data: form.value.join_code })
}
function openAdmin(path: string) {
  uni.navigateTo({ url: '/pages-circle/' + path })
}
const auth = useAuthStore()
const circleStore = useCircleStore()
function returnFromAdmin() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages-circle/mine/index' })
}

const categories = [
  { value: 'general', label: '综合' },
  { value: 'study', label: '学习' },
  { value: 'sports', label: '运动' },
  { value: 'music', label: '音乐' },
  { value: 'tech', label: '科技' },
  { value: 'life', label: '生活' },
]
const categoryLabels = categories.map((item) => item.label)

const loading = ref(true)
const saving = ref(false)
const uploadingCover = ref(false)
const coverPreview = ref('')
const coverFileId = ref('')
const coverCleared = ref(false)
const codeUsedCount = ref(0)
const panel = ref<CircleManageResult | null>(null)
const summaries = computed(() => [
  { icon:'people', label:'成员管理', info:'共 ' + (panel.value?.stats.member_count ?? 0) + ' 名成员', path:'mine/index?section=members', users:panel.value?.members.slice(0,3) ?? [] },
  { icon:'activity', label:'最近活跃', info:'近 7 天活跃成员 ' + (panel.value?.overview?.recent_count ?? 0) + ' 人', path:'mine/index?section=members&recent=1', users:panel.value?.overview?.recent ?? [] },
  { icon:'notice', label:'公告管理', info:'共 ' + (panel.value?.overview?.announcement_count ?? 0) + ' 条公告', path:'announcements/index', users:[] },
])
const modes = ['campus', 'review', 'code'] as const
const labels = ['直接加入', '圈主审核', '口令入圈']
const mode = ref<typeof modes[number]>('campus')
const requests = ref<Awaited<ReturnType<typeof getJoinRequests>>['items']>([])
function decide(id: number, approve: boolean) {
  const circleId = circleStore.circle?.id
  if (!circleId || !auth.accessToken) return
  uni.showModal({
    title: approve ? '确认同意入圈？' : '拒绝入圈申请',
    editable: !approve,
    placeholderText: '请填写拒绝原因，申请人将收到通知',
    async success(result) {
      if (!result.confirm) return
      const reason = result.content?.trim() || ''
      if (!approve && (!reason || reason.length > 200)) {
        uni.showToast({ title: '请填写 1 至 200 字原因', icon: 'none' })
        return
      }
      try {
        await reviewJoin(auth.accessToken || '', circleId, id, approve ? 'approved' : 'rejected', reason)
        await load()
      } catch {
        uni.showToast({ title: '操作失败，请刷新重试', icon: 'none' })
      }
    },
  })
}
const form = ref({
  name: '',
  description: '',
  category: 'general',
  join_code: '',
  code_expires_at: '',
  code_max_uses: '',
})

const isCodeCircle = computed(() => mode.value === 'code')
const categoryIndex = computed(() => {
  const index = categories.findIndex((item) => item.value === form.value.category)
  return index >= 0 ? index : 0
})

onShow(() => {
  if (!ensureCircleEntry()) return
  if (!circleStore.isOwner) {
    uni.showToast({ title: '仅圈主可以修改圈子设置', icon: 'none' })
    setTimeout(() => uni.navigateBack(), 600)
    return
  }
  if (!editing.value) void load()
})

async function load() {
  const circle = circleStore.circle
  if (!circle) return
  loading.value = true
  try {
    const manage = await getCircleManage(circle.id, { member_page: 1, member_page_size: 3, overview: '1' }, auth.accessToken || null)
    panel.value = manage
    mode.value = manage.circle.access_mode
    requests.value = mode.value === 'review' ? (await getJoinRequests(auth.accessToken || '', circle.id)).items : []
    form.value = {
      name: manage.circle.name,
      description: manage.circle.description ?? '',
      category: manage.circle.category || 'general',
      join_code: manage.code.join_code ?? '',
      code_expires_at: manage.code.expires_at?.slice(0, 10) ?? '',
      code_max_uses: manage.code.max_uses === null ? '' : String(manage.code.max_uses),
    }
    coverPreview.value = manage.circle.cover_url ?? ''
    coverFileId.value = ''
    coverCleared.value = false
    codeUsedCount.value = manage.code.used_count
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '圈子设置加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function changeCategory(event: { detail: { value: number | string } }) {
  form.value.category = categories[Number(event.detail.value)]?.value ?? 'general'
}

function changeExpiry(event: { detail: { value: string } }) {
  form.value.code_expires_at = event.detail.value
}

function regenerateCode() {
  const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'
  let code = ''
  for (let index = 0; index < 8; index += 1) code += alphabet[Math.floor(Math.random() * alphabet.length)]
  form.value.join_code = code
  uni.showToast({ title: '已生成新口令，保存后生效', icon: 'none' })
}

async function pickCover() {
  if (!auth.accessToken || uploadingCover.value) return
  uploadingCover.value = true
  try {
    const result = await chooseAndUploadPrivateImage(auth.accessToken, 'circle_cover')
    coverFileId.value = result.fileId
    coverPreview.value = result.previewUrl
    coverCleared.value = false
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '封面上传失败', icon: 'none' })
  } finally {
    uploadingCover.value = false
  }
}

function clearCover() {
  coverFileId.value = ''
  coverPreview.value = ''
  coverCleared.value = true
}

async function save() {
  const circle = circleStore.circle
  if (!circle || saving.value) return
  if (!form.value.name.trim()) {
    uni.showToast({ title: '请填写圈子名称', icon: 'none' })
    return
  }
  const maxUses = form.value.code_max_uses.trim()
  saving.value = true
  try {
    const result = await updateCircleSettings(auth.accessToken || '', circle.id, {
      access_mode: mode.value,
      name: form.value.name.trim(),
      description: form.value.description.trim() || null,
      category: form.value.category,
      ...(coverFileId.value ? { cover_file_id: coverFileId.value } : coverCleared.value ? { cover_url: null } : {}),
      ...(isCodeCircle.value
        ? {
            join_code: form.value.join_code.trim() || null,
            code_expires_at: form.value.code_expires_at ? `${form.value.code_expires_at} 23:59:59` : null,
            code_max_uses: maxUses ? Number(maxUses) : null,
          }
        : {}),
    })
    circleStore.enter({
      ...circle,
      access_mode: mode.value,
      name: result.circle.name,
      cover_url: result.circle.cover_url,
      category: result.circle.category,
    })
    uni.showToast({ title: '设置已保存', icon: 'success' })
    setTimeout(() => uni.navigateBack(), 600)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '保存失败，请稍后重试', icon: 'none' })
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
@import "../overview-icons.css";
@import "../management.css";
.review-row { display:flex; align-items:center; gap:12rpx; padding:20rpx 0; border-top:1px solid #edf1f7 }
.review-row view { flex:1; min-width:0; overflow-wrap:anywhere }
.review-row text { display:block; color:#63748a; font-size:22rpx }
.settings-page { min-height: 100vh; padding: 28rpx 28rpx 60rpx; box-sizing: border-box; }
.hero-kicker { position: relative; z-index: 1; display: inline-flex; height: 34rpx; padding: 0 14rpx; align-items: center; border-radius: 999rpx; background: rgba(255, 255, 255, .18); font-size: 17rpx; font-weight: 700; letter-spacing: .08em; }
.hero-title { position: relative; z-index: 1; display: block; margin-top: 14rpx; font-size: 38rpx; font-weight: 800; }
.hero-sub { position: relative; z-index: 1; display: block; margin-top: 8rpx; color: rgba(255, 255, 255, .82); font-size: 21rpx; line-height: 1.6; }

.card { margin-top: 18rpx; padding: 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.card-head { display: flex; align-items: center; justify-content: space-between; }
.card-label { color: var(--tm-theme-ink); font-size: 24rpx; font-weight: 800; }
.field { margin-top: 20rpx; }
.field-label { display: block; margin-bottom: 10rpx; color: var(--tm-theme-ink-2); font-size: 21rpx; font-weight: 600; }
.field-input { height: 80rpx; padding: 0 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 18rpx; background: var(--tm-theme-soft); color: var(--tm-theme-ink); font-size: 24rpx; }
.field-input.code { letter-spacing: .12em; text-transform: uppercase; }
.cover-row { display: flex; align-items: center; gap: 20rpx; }
.cover-preview, .cover-placeholder { width: 168rpx; height: 112rpx; flex: none; overflow: hidden; border-radius: 18rpx; background: var(--tm-theme-soft); }
.cover-placeholder { display: flex; align-items: center; justify-content: center; color: var(--tm-theme-ink-3); font-size: 19rpx; }
.cover-actions { display: flex; flex-direction: column; gap: 12rpx; }
.cover-btn { height: 58rpx; margin: 0; padding: 0 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 14rpx; background: #fff; color: var(--tm-theme-brand-deep); font-size: 20rpx; line-height: 56rpx; }
.cover-remove { color: #c23b3b; font-size: 20rpx; }
.field-textarea { width: 100%; min-height: 160rpx; padding: 18rpx 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 18rpx; background: var(--tm-theme-soft); color: var(--tm-theme-ink); font-size: 23rpx; line-height: 1.6; box-sizing: border-box; }
.field-picker { height: 80rpx; padding: 0 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 18rpx; background: var(--tm-theme-soft); color: var(--tm-theme-ink-2); font-size: 24rpx; line-height: 80rpx; }
.field-hint { display: inline-block; margin-top: 10rpx; color: var(--tm-theme-brand); font-size: 19rpx; }
.reset-btn { height: 52rpx; margin: 0; padding: 0 18rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 12rpx; background: #fff; color: var(--tm-theme-brand-deep); font-size: 19rpx; line-height: 50rpx; }
.code-hint { display: block; margin-top: 16rpx; color: var(--tm-theme-ink-3); font-size: 19rpx; line-height: 1.5; }
.save-btn { height: 88rpx; margin-top: 28rpx; border-radius: 22rpx; background: linear-gradient(135deg, #12a66a, #0b7a4d); color: #fff; font-size: 28rpx; font-weight: 700; line-height: 88rpx; }
.skel-line { height: 40rpx; margin-top: 18rpx; border-radius: 12rpx; }
.circle-admin .member-avatar {background:#e6efff;color:#145eff;border-radius:50%}
.circle-admin .search-box {border-radius:42rpx;background:#f8faff}
.circle-admin .member-item {padding:22rpx 0}
.overview {color:#0e1c3c;font-size:29rpx;font-weight:750;overflow-wrap:anywhere}
.overview-row,.overview-info {display:flex;align-items:center;justify-content:space-between;gap:20rpx}
.overview-row text {color:#095aff;font-size:25rpx}
.overview-info {justify-content:flex-start;margin-top:20rpx}
.overview-info image {flex:none;width:108rpx;height:108rpx;border-radius:24rpx}
.overview-info text,.overview-meta {display:block;color:#526587;font-size:23rpx;margin-top:14rpx;font-weight:400}
.overview-row text {max-width:65%;overflow-wrap:anywhere}
.overview-info view {min-width:0}
.overview-info text {display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.settings-page .overview-row {min-height:56rpx}
.overview-title {display:flex;align-items:center;gap:14rpx;flex:none;font-weight:800}
.overview-title image {width:50rpx;height:50rpx}
.settings-page .hero {padding:24rpx 12rpx 30rpx}
.settings-page .hero-sub {display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.settings-page .hero-title {font-weight:850}
.settings-page .overview {padding:24rpx}
.settings-page .overview-meta {margin-top:22rpx;letter-spacing:1rpx}
.people-art {width:90rpx;height:90rpx;background:url('/static/circle-ui/11/art-2.png') 6.71% 37.82% / 640% 1280% no-repeat;mix-blend-mode:multiply}
.workbench .tools .people-art {width:76rpx;height:76rpx;margin:0 auto 10rpx;flex:none}
.overview-title .people-art {width:50rpx;height:50rpx}
.settings-page .hero {padding:32rpx 16rpx 26rpx}
.settings-page .hero-title {margin:12rpx 0 16rpx}
.settings-page .overview {margin-top:22rpx;padding:28rpx}
.settings-page .overview-row.card {min-height:90rpx}
.settings-page .overview-info {margin-top:24rpx}
.settings-page .overview-info image {width:116rpx;height:116rpx}
.settings-page .overview {margin-top:16rpx;padding:22rpx 24rpx}
.settings-page .hero {padding:26rpx 16rpx 25rpx}
.settings-page .overview-info {padding:12rpx;background:#f5f8ff;border-radius:22rpx;margin-top:16rpx}
.code-facts {display:flex;margin-top:30rpx;padding:4rpx 0 8rpx;font-size:24rpx;color:#334366}
.code-facts view {flex:1;text-align:center;overflow-wrap:anywhere}
.code-facts view+view {border-left:2rpx solid #d9e2f5}
.code-facts text {margin-right:9rpx;color:#3868da;font-size:29rpx}
.settings-page .digest {display:flex;gap:12rpx;align-items:center;min-height:94rpx}
.digest-copy {font-size:32rpx;font-weight:800;flex:none}
.digest-copy text {display:block;font-size:23rpx;font-weight:450;color:#334366;margin-top:8rpx}
.digest-people,.excerpt {margin-left:auto;min-width:0}
.digest-people {display:flex;align-items:center}
.digest-face,.more-count {width:76rpx;height:76rpx;border-radius:50%;border:2rpx solid white;overflow:hidden}
.digest-face+.digest-face,.more-count {margin-left:-6rpx}
.more-count {font-size:23rpx;line-height:76rpx;background:#edf3ff;text-align:center;color:#4260ae}
.digest-next {font-size:41rpx;font-weight:400;color:#637393}
.excerpt {max-width:46%;border-radius:14rpx;padding:9rpx 16rpx;background:#edf3ff;color:#374664;font-weight:450;font-size:23rpx;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.settings-page .overview.digest {min-height:112rpx}
</style>
