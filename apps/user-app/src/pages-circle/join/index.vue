<template>
  <view class="join-page circle-theme">
    <view class="join-hero">
      <view class="hero-ring" />
      <view class="hero-dot" />
      <text class="join-kicker">CIRCLE · 口令入圈</text>
      <text class="join-title">不绑学校，也能进圈子</text>
      <text class="join-sub">输入圈主分享的口令即可进入圈子，圈内课程、考试与任务独立于校区展示。</text>
    </view>

    <view v-if="circleStore.circle" class="card current">
      <text class="card-label">你已在圈内</text>
      <text class="current-name">{{ circleStore.circle.name }}</text>
      <view class="current-actions">
        <button class="btn primary" @click="enterActiveCircle">进入圈子</button>
        <button class="btn ghost" @click="clearActiveCircle">切换口令</button>
      </view>
    </view>

    <view class="card">
      <view class="card-title-row">
        <text class="card-label strong">圈子口令</text>
        <text class="card-note">6 - 32 位字母或数字</text>
      </view>
      <view class="code-row">
        <view class="code-field">
          <input
            v-model="code"
            class="code-input"
            placeholder="请输入圈子口令"
            maxlength="32"
            confirm-type="search"
            @confirm="preview"
          />
        </view>
        <button class="query-btn" :disabled="!code.trim() || loading" @click="preview">
          {{ loading ? '查询中' : '查询' }}
        </button>
      </view>
      <text class="code-hint">口令由圈主提供；口令失效或达到使用上限后需向圈主重新获取。</text>
    </view>

    <view v-if="previewCircle" class="card preview">
      <view class="preview-head">
        <view class="preview-cover">
          <image v-if="previewCircle.cover_url" class="preview-cover-img" :src="previewCircle.cover_url" mode="aspectFill" />
          <text v-else class="preview-cover-text">{{ previewCircle.name.slice(0, 1) }}</text>
        </view>
        <view class="preview-copy">
          <text class="preview-name">{{ previewCircle.name }}</text>
          <text class="preview-meta">{{ previewCircle.member_count }} 位成员 · {{ previewCircle.post_count ?? 0 }} 条动态</text>
        </view>
        <text class="preview-badge">可加入</text>
      </view>
      <text class="preview-desc">{{ previewCircle.description || '圈主还没有填写圈子简介。' }}</text>
      <view class="preview-tags">
        <text class="tag">口令圈</text>
        <text v-if="previewCircle.remaining_uses !== null" class="tag">剩余 {{ previewCircle.remaining_uses }} 次</text>
        <text v-if="previewCircle.code_expires_at" class="tag">{{ previewCircle.code_expires_at.slice(0, 10) }} 到期</text>
      </view>
      <button v-if="previewCircle.joined_by_me" class="btn primary" @click="enterPreviewCircle">直接进入圈子</button>
      <button v-else class="btn primary" :disabled="joining" @click="join">
        {{ joining ? '正在入圈…' : '加入圈子' }}
      </button>
    </view>

    <view class="discover">
      <view class="discover-head">
        <text class="discover-title">发现圈子</text>
        <text class="discover-sub">浏览本校已开放的圈子，直接加入</text>
      </view>
      <view class="search-box">
        <CircleIcon class="search-icon" name="search-muted" />
        <input
          v-model="discoverKeyword"
          class="search-input"
          placeholder="搜索圈子名称"
          maxlength="30"
          confirm-type="search"
          @confirm="searchDiscover"
        />
        <text class="search-btn" @click="searchDiscover">搜索</text>
      </view>
      <scroll-view scroll-x class="discover-categories">
        <view
          v-for="item in discoverCategories"
          :key="item.value"
          class="category-chip"
          :class="{ active: discoverCategory === item.value }"
          @click="selectCategory(item.value)"
        >{{ item.label }}</view>
      </scroll-view>
      <view v-if="discoverLoading && !discoverCircles.length" class="discover-empty">正在加载圈子…</view>
      <view v-else-if="!discoverCircles.length" class="discover-empty">暂无可浏览的圈子，试试用口令加入。</view>
      <view v-else class="discover-list">
        <view v-for="circle in discoverCircles" :key="circle.id" class="discover-item">
          <view class="discover-cover">
            <image v-if="circle.cover_url" class="discover-cover-img" :src="circle.cover_url" mode="aspectFill" />
            <text v-else class="discover-cover-text">{{ circle.name.slice(0, 1) }}</text>
          </view>
          <view class="discover-copy">
            <text class="discover-name">{{ circle.name }}</text>
            <text class="discover-meta">{{ circle.member_count }} 位成员 · {{ categoryLabel(circle.category) }}</text>
          </view>
          <button
            class="discover-btn"
            :class="{ joined: circle.joined_by_me }"
            :disabled="discoverJoining === circle.id"
            @click="joinDiscovered(circle)"
          >
            {{ circle.joined_by_me ? '进入' : discoverJoining === circle.id ? '加入中' : '加入' }}
          </button>
        </view>
      </view>
      <button v-if="discoverHasMore" class="load-more-btn" :loading="discoverLoading" @click="loadMoreDiscover">加载更多</button>
    </view>

    <view class="join-foot">
      <text class="foot-link" @click="backToCampus">返回校园版</text>
      <text class="foot-note">任务、商城、跑腿等校区交易仍需绑定学校。</text>
    </view>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { getCircle, joinCircle, joinCircleByCode, listCircles, previewCircleByCode, type Circle, type CircleCodePreview } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { navigateToLogin } from '@/utils/authRedirect'
import CircleIcon from '@/components/circle/CircleIcon.vue'

const auth = useAuthStore()
const circleStore = useCircleStore()
const code = ref('')
const loading = ref(false)
const joining = ref(false)
const previewCircle = ref<CircleCodePreview | null>(null)
const discoverKeyword = ref('')
const discoverCategory = ref('')
const discoverCategories = [
  { value: '', label: '全部' },
  { value: 'general', label: '综合' },
  { value: 'study', label: '学习' },
  { value: 'sports', label: '运动' },
  { value: 'music', label: '音乐' },
  { value: 'tech', label: '科技' },
  { value: 'life', label: '生活' },
]
const discoverCircles = ref<Circle[]>([])
const discoverPage = ref(1)
const discoverHasMore = ref(false)
const discoverLoading = ref(false)
const discoverJoining = ref('')

onLoad((query) => {
  const incoming = typeof query?.code === 'string' ? query.code.trim() : ''
  if (incoming) {
    code.value = incoming
    void preview()
    return
  }
  // 圈子公告通知跳转：已入圈成员凭圈子 ID 直接进入圈子
  const circleId = typeof query?.circle === 'string' ? query.circle.trim() : ''
  if (circleId) void enterCircleById(circleId)
})

onShow(() => {
  circleStore.hydrate()
  if (!discoverCircles.value.length) void loadDiscover(1)
})

async function preview() {
  const value = code.value.trim()
  if (!value) {
    uni.showToast({ title: '请输入圈子口令', icon: 'none' })
    return
  }
  loading.value = true
  previewCircle.value = null
  try {
    previewCircle.value = await previewCircleByCode(value, auth.accessToken || null)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '口令无效或已失效', icon: 'none' })
  } finally {
    loading.value = false
  }
}

const categoryLabels: Record<string, string> = {
  general: '综合',
  study: '学习',
  sports: '运动',
  music: '音乐',
  tech: '科技',
  life: '生活',
}

function categoryLabel(value: string) {
  return categoryLabels[value] || value || '综合'
}

async function loadDiscover(page: number) {
  if (discoverLoading.value) return
  discoverLoading.value = true
  try {
    const result = await listCircles(
      {
        keyword: discoverKeyword.value.trim() || undefined,
        category: discoverCategory.value || undefined,
        page,
        page_size: 10,
      },
      auth.accessToken || null,
    )
    discoverCircles.value = page === 1 ? result.items : [...discoverCircles.value, ...result.items]
    discoverPage.value = result.pagination.page
    discoverHasMore.value = result.pagination.has_more
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '圈子列表加载失败', icon: 'none' })
  } finally {
    discoverLoading.value = false
  }
}

function searchDiscover() {
  void loadDiscover(1)
}

function selectCategory(value: string) {
  if (discoverCategory.value === value) return
  discoverCategory.value = value
  void loadDiscover(1)
}

function loadMoreDiscover() {
  void loadDiscover(discoverPage.value + 1)
}

async function joinDiscovered(circle: Circle) {
  if (circle.joined_by_me) {
    void enterCircleById(circle.id)
    return
  }
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-circle/join/index')
    return
  }
  if (discoverJoining.value) return
  discoverJoining.value = circle.id
  try {
    const joined = await joinCircle(auth.accessToken, circle.id)
    circleStore.enter({
      id: joined.id,
      name: joined.name,
      cover_url: joined.cover_url,
      category: joined.category,
      access_mode: joined.access_mode,
      role: 'member',
      member_count: joined.member_count,
    })
    uni.reLaunch({ url: '/pages-circle/home/index' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加入失败，请稍后重试', icon: 'none' })
  } finally {
    discoverJoining.value = ''
  }
}

async function join() {
  const value = code.value.trim()
  if (!value) return
  if (!auth.isAuthenticated) {
    navigateToLogin(`/pages-circle/join/index?code=${encodeURIComponent(value)}`)
    return
  }
  joining.value = true
  try {
    const circle = await joinCircleByCode(auth.accessToken, value)
    circleStore.enter({
      id: circle.id,
      name: circle.name,
      cover_url: circle.cover_url,
      category: circle.category,
      access_mode: circle.access_mode,
      role: circle.my_role,
      member_count: circle.member_count,
    })
    uni.reLaunch({ url: '/pages-circle/home/index' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '入圈失败，请稍后重试', icon: 'none' })
  } finally {
    joining.value = false
  }
}

function enterActiveCircle() {
  uni.reLaunch({ url: '/pages-circle/home/index' })
}

/** 已入圈成员从通知进入：拉取圈子信息并切换圈子上下文 */
async function enterCircleById(circleId: string) {
  if (!auth.isAuthenticated) {
    navigateToLogin(`/pages-circle/join/index?circle=${encodeURIComponent(circleId)}`)
    return
  }
  if (circleStore.circle?.id === circleId) {
    uni.reLaunch({ url: '/pages-circle/home/index' })
    return
  }
  loading.value = true
  try {
    const circle = await getCircle(circleId, auth.accessToken)
    if (!circle.joined_by_me) {
      uni.showToast({ title: '你已不在该圈子，请向圈主获取入圈口令', icon: 'none' })
      return
    }
    circleStore.enter({
      id: circle.id,
      name: circle.name,
      cover_url: circle.cover_url,
      category: circle.category,
      access_mode: circle.access_mode,
      role: circle.my_role ?? 'member',
      member_count: circle.member_count,
    })
    uni.reLaunch({ url: '/pages-circle/home/index' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '圈子信息加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function enterPreviewCircle() {
  const circle = previewCircle.value
  if (!circle) return
  circleStore.enter({
    id: circle.id,
    name: circle.name,
    cover_url: circle.cover_url,
    category: circle.category,
    access_mode: circle.access_mode,
    role: circle.my_role ?? 'member',
    member_count: circle.member_count,
  })
  uni.reLaunch({ url: '/pages-circle/home/index' })
}

function clearActiveCircle() {
  circleStore.clear()
  previewCircle.value = null
  code.value = ''
}

function backToCampus() {
  circleStore.clear()
  uni.reLaunch({ url: '/pages/index/index' })
}
</script>

<style scoped>
.join-page { min-height: 100vh; padding: 28rpx 28rpx 60rpx; box-sizing: border-box; }
.join-hero { position: relative; overflow: hidden; padding: 32rpx 30rpx 34rpx; border-radius: 38rpx; background: linear-gradient(135deg, #0b7a4d, #12a66a 58%, #4fca8f); color: #fff; box-shadow: 0 24rpx 48rpx rgba(11, 122, 77, .22); }
.hero-ring { position: absolute; top: -80rpx; right: -60rpx; width: 220rpx; height: 220rpx; border: 40rpx solid rgba(255, 255, 255, .10); border-radius: 50%; }
.hero-dot { position: absolute; right: 84rpx; bottom: -92rpx; width: 184rpx; height: 184rpx; border-radius: 50%; background: rgba(255, 219, 77, .18); }
.join-kicker { position: relative; z-index: 1; display: inline-flex; height: 36rpx; padding: 0 16rpx; align-items: center; border-radius: 999rpx; background: rgba(255, 255, 255, .18); font-size: 17rpx; font-weight: 700; letter-spacing: .1em; }
.join-title { position: relative; z-index: 1; display: block; margin-top: 16rpx; font-size: 38rpx; font-weight: 800; line-height: 1.3; }
.join-sub { position: relative; z-index: 1; display: block; margin-top: 10rpx; color: rgba(255, 255, 255, .82); font-size: 21rpx; line-height: 1.6; }

.card { margin-top: 18rpx; padding: 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.card-title-row { display: flex; align-items: center; justify-content: space-between; }
.card-label { display: block; color: var(--tm-theme-ink-3); font-size: 20rpx; font-weight: 600; }
.card-label.strong { color: var(--tm-theme-ink); font-size: 23rpx; font-weight: 700; }
.card-note { color: var(--tm-theme-ink-3); font-size: 18rpx; }
.current-name { display: block; margin-top: 10rpx; color: var(--tm-theme-ink); font-size: 34rpx; font-weight: 800; }
.current-actions { display: flex; gap: 16rpx; margin-top: 20rpx; }

.code-row { display: flex; gap: 14rpx; margin-top: 14rpx; }
.code-field { display: flex; flex: 1; height: 84rpx; padding: 0 22rpx; align-items: center; border: 1rpx solid var(--tm-theme-line); border-radius: 20rpx; background: var(--tm-theme-soft); }
.code-input { flex: 1; min-width: 0; height: 100%; color: var(--tm-theme-ink); font-size: 28rpx; letter-spacing: .12em; }
.query-btn { flex: none; height: 84rpx; margin: 0; padding: 0 32rpx; border-radius: 20rpx; background: linear-gradient(135deg, #12a66a, #0b7a4d); color: #fff; font-size: 25rpx; font-weight: 700; line-height: 84rpx; }
.query-btn[disabled] { opacity: .5; }
.code-hint { display: block; margin-top: 14rpx; color: var(--tm-theme-ink-3); font-size: 19rpx; line-height: 1.5; }

.preview-head { display: flex; align-items: center; gap: 18rpx; }
.preview-cover { display: flex; width: 88rpx; height: 88rpx; align-items: center; justify-content: center; flex: none; overflow: hidden; border-radius: 26rpx; background: linear-gradient(135deg, #12a66a, #0b7a4d); }
.preview-cover-img { width: 100%; height: 100%; }
.preview-cover-text { color: #fff; font-size: 36rpx; font-weight: 800; }
.preview-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 6rpx; }
.preview-name { overflow: hidden; color: var(--tm-theme-ink); font-size: 30rpx; font-weight: 800; text-overflow: ellipsis; white-space: nowrap; }
.preview-meta { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.preview-badge { flex: none; height: 36rpx; padding: 0 14rpx; border-radius: 999rpx; background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); font-size: 17rpx; font-weight: 700; line-height: 36rpx; }
.preview-desc { display: block; margin-top: 16rpx; color: var(--tm-theme-ink-2); font-size: 21rpx; line-height: 1.65; }
.preview-tags { display: flex; flex-wrap: wrap; gap: 10rpx; margin: 16rpx 0 20rpx; }
.tag { height: 34rpx; padding: 0 14rpx; border-radius: 999rpx; background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); font-size: 17rpx; font-weight: 600; line-height: 34rpx; }

.discover { margin-top: 22rpx; }
.discover-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 12rpx; }
.discover-title { color: var(--tm-theme-ink); font-size: 28rpx; font-weight: 800; }
.discover-sub { color: var(--tm-theme-ink-3); font-size: 18rpx; }
.search-box { display: flex; align-items: center; gap: 10rpx; height: 72rpx; margin-top: 14rpx; padding: 0 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 22rpx; background: #fff; }
.search-icon { width: 26rpx; height: 26rpx; flex: none; }
.search-input { flex: 1; min-width: 0; height: 100%; color: var(--tm-theme-ink); font-size: 22rpx; }
.search-btn { flex: none; color: var(--tm-theme-brand); font-size: 21rpx; font-weight: 700; }
.discover-categories { margin-top: 14rpx; white-space: nowrap; }
.category-chip { display: inline-block; height: 48rpx; margin-right: 12rpx; padding: 0 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 999rpx; background: #fff; color: var(--tm-theme-ink-3); font-size: 20rpx; line-height: 46rpx; }
.category-chip.active { border-color: var(--tm-theme-brand); background: var(--tm-theme-brand); color: #fff; font-weight: 700; }
.discover-empty { padding: 40rpx 0; color: var(--tm-theme-ink-3); font-size: 21rpx; text-align: center; }
.discover-list { display: flex; flex-direction: column; gap: 14rpx; margin-top: 16rpx; }
.discover-item { display: flex; align-items: center; gap: 16rpx; padding: 16rpx 18rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 26rpx; background: #fff; }
.discover-cover { display: flex; width: 72rpx; height: 72rpx; align-items: center; justify-content: center; flex: none; overflow: hidden; border-radius: 22rpx; background: linear-gradient(135deg, #12a66a, #0b7a4d); }
.discover-cover-img { width: 100%; height: 100%; }
.discover-cover-text { color: #fff; font-size: 28rpx; font-weight: 800; }
.discover-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 4rpx; }
.discover-name { overflow: hidden; color: var(--tm-theme-ink); font-size: 24rpx; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
.discover-meta { color: var(--tm-theme-ink-3); font-size: 18rpx; }
.discover-btn { flex: none; height: 56rpx; margin: 0; padding: 0 22rpx; border-radius: 16rpx; background: var(--tm-theme-brand); color: #fff; font-size: 20rpx; font-weight: 700; line-height: 56rpx; }
.discover-btn.joined { background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); }
.discover-btn[disabled] { opacity: .6; }
.load-more-btn { height: 72rpx; margin-top: 18rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 20rpx; background: #fff; color: var(--tm-theme-ink-3); font-size: 22rpx; line-height: 70rpx; }

.btn { height: 80rpx; border-radius: 20rpx; font-size: 25rpx; font-weight: 700; line-height: 80rpx; }
.btn.primary { background: linear-gradient(135deg, #12a66a, #0b7a4d); color: #fff; }
.btn.ghost { background: #fff; color: var(--tm-theme-ink-2); border: 1rpx solid var(--tm-theme-line); }
.btn[disabled] { opacity: .6; }
.preview .btn { margin-top: 2rpx; }
.current-actions .btn { flex: 1; }

.join-foot { display: flex; flex-direction: column; align-items: center; gap: 10rpx; margin-top: 36rpx; }
.foot-link { color: var(--tm-theme-brand); font-size: 23rpx; font-weight: 600; }
.foot-note { color: var(--tm-theme-ink-3); font-size: 18rpx; text-align: center; }
</style>
