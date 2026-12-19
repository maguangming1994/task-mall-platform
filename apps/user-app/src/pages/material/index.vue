<template>
  <view v-if="modules.resolved && !moduleEnabled" class="st" :style="studySafeArea">
    <ModulePlaceholder code="module_material" />
  </view>
  <view v-else-if="!modules.resolved" class="st" :style="studySafeArea">
    <view class="st-top st-top--material" />
    <view class="st-sheet st-sheet--material">
      <view class="ml-skel-hero st-skel" />
      <view class="ml-grid">
        <view v-for="i in 4" :key="i" class="ml-skel-card st-skel" />
      </view>
    </view>
  </view>
  <view v-else class="st" :style="studySafeArea">
    <image class="st-hero st-hero--material" src="/static/study-ui/hero-material.png" mode="scaleToFill" />

    <view class="st-top st-top--material">
      <view class="st-nav">
        <view class="st-back" @click="goBack">
          <image class="st-back-icon" src="/static/study-ui/icons/back-ink.png" mode="aspectFit" />
        </view>
        <text class="st-nav-title">资料共享</text>
      </view>
      <view class="ml-hero-pills">
        <view class="st-pill" @click="openMyFetches">
          <image class="st-pill-icon" src="/static/study-ui/icons/download-green.png" mode="aspectFit" />
          <text>我的获取</text>
        </view>
        <view v-if="postEnabled" class="st-pill" @click="openMyRecords">
          <image class="st-pill-icon" src="/static/study-ui/icons/upload-cloud-green.png" mode="aspectFit" />
          <text>我的投稿</text>
        </view>
      </view>
    </view>

    <view class="st-sheet st-sheet--material">
      <view class="ml-hero">
        <image class="ml-hero-books" src="/static/study-ui/mat-hero-books.png" mode="aspectFit" />
        <view class="ml-hero-copy">
          <text class="ml-hero-title">{{ campusName }}学习资料</text>
          <view class="ml-hero-tag">同学互助，学习共享</view>
        </view>
        <view class="ml-hero-stats">
          <view class="ml-stat">
            <image class="ml-stat-ic" src="/static/study-ui/icons/doc-green.png" mode="aspectFit" />
            <text class="ml-stat-label">学习资料</text>
            <text class="ml-stat-val">{{ stats.total }}份</text>
          </view>
          <view class="ml-stat">
            <image class="ml-stat-ic" src="/static/study-ui/icons/layers-green.png" mode="aspectFit" />
            <text class="ml-stat-label">今日额度</text>
            <text class="ml-stat-val">{{ quotaText }}</text>
          </view>
          <view class="ml-stat-pill" @click="openMyFetches">{{ quotaPill }}</view>
        </view>
      </view>

      <view class="ml-search">
        <view class="ml-search-box">
          <image class="ml-search-ic" src="/static/study-ui/icons/search-gray.png" mode="aspectFit" />
          <input
            v-model="keyword"
            class="ml-search-input"
            type="text"
            placeholder="搜索课程名、真题试卷"
            placeholder-class="ml-search-ph"
            confirm-type="search"
            @confirm="loadList()"
          />
        </view>
        <view class="ml-search-btn" @click="loadList()">搜索</view>
      </view>

      <view class="ml-tabs">
        <view :class="['ml-tab', { on: activeTab === 'all' }]" @click="selectTab('all')">
          <text>全部资料</text>
          <view v-if="activeTab === 'all'" class="ml-tab-line" />
        </view>
        <view :class="['ml-tab', { on: activeTab === 'latest' }]" @click="selectTab('latest')">
          <text>最新投稿</text>
          <view v-if="activeTab === 'latest'" class="ml-tab-line" />
        </view>
        <view class="ml-refresh" @click="refresh">
          <image class="ml-refresh-ic" src="/static/study-ui/icons/refresh-green.png" mode="aspectFit" />
          <text>刷新</text>
        </view>
      </view>

      <view v-if="loading" class="ml-grid">
        <view v-for="i in 4" :key="i" class="ml-skel-card st-skel" />
      </view>

      <view v-else-if="items.length" class="ml-grid">
        <view v-for="item in items" :key="item.id" class="ml-card" @click="openDetail(item.id)">
          <view class="ml-card-art">
            <image v-if="item.file_type === 'word' || item.file_type === 'doc'" class="ml-file-img" src="/static/study-ui/file-word.png" mode="aspectFit" />
            <image v-else-if="item.file_type === 'pdf'" class="ml-file-img" src="/static/study-ui/file-pdf.png" mode="aspectFit" />
            <view v-else :class="['ml-file-badge', `f-${item.file_type}`]">{{ fileBadge(item.file_type) }}</view>
          </view>
          <text class="ml-card-title">{{ item.title }}</text>
          <view class="ml-card-tags">
            <text v-for="tag in tagsOf(item)" :key="tag" class="st-tag">{{ tag }}</text>
          </view>
          <view class="ml-card-net">
            <image v-if="item.netdisk_type === 'baidu'" class="ml-net-ic" src="/static/study-ui/netdisk-baidu.png" mode="aspectFit" />
            <view v-else class="ml-net-fallback"><image src="/static/icons/service-material.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
            <text class="ml-net-text">{{ item.netdisk_label }}</text>
          </view>
          <view class="ml-card-foot">
            <image class="ml-user-ic" src="/static/study-ui/user-gray.png" mode="aspectFit" />
            <text class="ml-user-name">{{ item.uploader_name }}</text>
            <view class="ml-get" @click.stop="openDetail(item.id)">获取</view>
          </view>
        </view>
      </view>

      <view v-else class="st-empty">
        <image class="st-empty-art ml-empty-art" src="/static/study-ui/folder-search.png" mode="aspectFit" />
        <text class="st-empty-title">{{ keyword ? '没有匹配的资料' : '还没有学习资料' }}</text>
        <text class="st-empty-sub">{{ keyword ? '换个关键词试试，或把想要的资料告诉我们。' : '把好用的网盘资料分享出来，和同学一起共享。' }}</text>
        <view v-if="!keyword && postEnabled" class="st-empty-btn" @click="openPost">投稿第一份资料</view>
      </view>

      <view v-if="items.length" class="st-more" @click="loadList(false)">
        <text v-if="loadingMore">加载中…</text>
        <text v-else-if="hasMore">加载更多</text>
        <text v-else>已经到底啦</text>
      </view>

      <view class="ml-fab">
        <view v-if="requestEnabled" class="ml-fab-btn" @click="openRequest">
          <image class="st-btn-icon" src="/static/study-ui/icons/search-white.png" mode="aspectFit" />
          <text>求资料</text>
        </view>
        <view v-if="postEnabled" class="ml-fab-btn" @click="openPost">
          <image class="st-btn-icon" src="/static/study-ui/icons/upload-cloud-white.png" mode="aspectFit" />
          <text>投稿资料</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const studySafeArea = createTopSafeAreaStyle()
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { getMaterialMeta, listMaterials, type MaterialCategory, type MaterialItem, type MaterialMeta } from '@/api/material'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const PAGE_SIZE = 20

const auth = useAuthStore()
const modules = useModulesStore()
// 新增模块采用 fail-close：服务端未明确开启时不展示入口与内容
const moduleEnabled = computed(() => modules.isLaunched('module_material'))
const postEnabled = computed(() => modules.isLaunched('module_material_post'))
const requestEnabled = computed(() => modules.isLaunched('module_material_request'))

const campusName = computed(() => auth.user?.campus?.name || '本校')
const categories = ref<MaterialCategory[]>([])
const items = ref<MaterialItem[]>([])
const meta = ref<MaterialMeta | null>(null)
const loading = ref(false)
const keyword = ref('')
const activeTab = ref<'all' | 'latest'>('all')
const total = ref(0)
const page = ref(1)
const hasMore = ref(false)
const loadingMore = ref(false)

const stats = computed(() => ({ total: meta.value?.stats.total ?? total.value }))
const quotaText = computed(() => {
  if (!auth.isAuthenticated) return '—'
  const q = meta.value?.quota
  if (!q) return '—'
  return `${q.daily_used}/${q.daily_limit}`
})
const quotaPill = computed(() => {
  if (!auth.isAuthenticated) return '去登录'
  const q = meta.value?.quota
  if (!q) return '我的获取'
  return `剩余${q.total_remaining}次`
})

async function loadMeta() {
  try {
    meta.value = await getMaterialMeta(auth.accessToken || undefined)
    categories.value = meta.value.categories
  } catch {
    /* 静默失败，列表仍可浏览 */
  }
}

async function loadList(reset = true) {
  if (reset) {
    page.value = 1
    loading.value = items.value.length === 0
  } else {
    if (loadingMore.value || !hasMore.value) return
    loadingMore.value = true
  }
  try {
    const res = await listMaterials(auth.accessToken || undefined, {
      keyword: keyword.value || undefined,
      sort: activeTab.value === 'latest' ? 'latest' : undefined,
      page: page.value,
      page_size: PAGE_SIZE,
    })
    items.value = reset ? res.items : [...items.value, ...res.items]
    total.value = res.pagination.total
    hasMore.value = items.value.length < res.pagination.total
    if (res.items.length > 0) page.value = res.pagination.page + 1
  } catch {
    uni.showToast({ title: '加载失败，请稍后重试', icon: 'none' })
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

function selectTab(tab: 'all' | 'latest') {
  if (activeTab.value === tab) return
  activeTab.value = tab
  void loadList()
}

function refresh() {
  void loadMeta()
  void loadList()
}

function fileBadge(type: string) {
  const map: Record<string, string> = { pdf: 'PDF', word: 'W', doc: 'W', excel: 'X', ppt: 'P', video: '▶', archive: 'Z' }
  return map[type] ?? '文'
}

function fileTypeLabel(type: string) {
  const map: Record<string, string> = {
    pdf: 'PDF文档',
    word: 'Word文档',
    doc: 'Word文档',
    excel: 'Excel表格',
    ppt: 'PPT课件',
    video: '视频课程',
    archive: '压缩包',
    other: '学习资料',
  }
  return map[type] ?? '学习资料'
}

function tagsOf(item: MaterialItem) {
  const tags: string[] = []
  if (item.category?.name) tags.push(item.category.name)
  tags.push(fileTypeLabel(item.file_type))
  return tags.slice(0, 2)
}

function openDetail(id: string) {
  uni.navigateTo({ url: `/pages/material-detail/index?id=${encodeURIComponent(id)}` })
}

function openRequest() {
  uni.navigateTo({ url: '/pages/material-request/index' })
}

function openPost() {
  uni.navigateTo({ url: '/pages/material-post/index' })
}

function openMyRecords() {
  if (!auth.isAuthenticated) {
    navigateToLogin()
    return
  }
  uni.navigateTo({ url: '/pages/material-post/index?tab=mine' })
}

function openMyFetches() {
  if (!auth.isAuthenticated) {
    navigateToLogin()
    return
  }
  uni.navigateTo({ url: '/pages/material-fetches/index' })
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/index/index' })
}

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  void loadMeta()
  void loadList()
})

onReachBottom(() => {
  if (!moduleEnabled.value || loading.value) return
  void loadList(false)
})
</script>

<style scoped>
@import "../../styles/study-ui.css";

/* 顶部胶囊位于白底面板上方右侧 */
.ml-hero-pills {
  position: absolute;
  right: 18rpx;
  bottom: 8rpx;
  display: flex;
  gap: 12rpx;
}

/* 绿色主卡 */
.ml-hero {
  position: relative;
  height: 292rpx;
  margin: 26rpx 20rpx 0;
  overflow: hidden;
  border-radius: 40rpx;
  background: radial-gradient(ellipse at 8% 10%, #99de73, transparent 56%), linear-gradient(152deg, #51bb59, #269844);
  box-shadow: 0 12rpx 28rpx rgba(47, 150, 74, .20);
}
.ml-hero-books {
  position: absolute;
  top: 50rpx;
  left: 14rpx;
  width: 224rpx;
  height: 224rpx;
}
.ml-hero-copy {
  position: absolute;
  top: 34rpx;
  right: 18rpx;
  left: 232rpx;
  display: flex;
  flex-direction: column;
  align-items: center;
}
.ml-hero-title {
  max-width: 100%;
  overflow: hidden;
  color: #fff;
  font-size: 38rpx;
  font-weight: 800;
  line-height: 1.25;
  text-overflow: ellipsis;
  text-shadow: 0 2rpx 8rpx rgba(20, 90, 40, .18);
  white-space: nowrap;
}
.ml-hero-tag {
  margin-top: 14rpx;
  padding: 8rpx 26rpx;
  border-radius: 999rpx;
  background: rgba(255, 255, 255, .92);
  color: #2f8f45;
  font-size: 24rpx;
  font-weight: 700;
  line-height: 1.3;
}
.ml-hero-stats {
  position: absolute;
  right: 8rpx;
  bottom: 26rpx;
  left: 146rpx;
  display: flex;
  height: 64rpx;
  padding: 0 8rpx 0 16rpx;
  align-items: center;
  justify-content: space-between;
  border-radius: 32rpx;
  background: #fff;
  box-shadow: 0 6rpx 16rpx rgba(20, 90, 40, .12);
  box-sizing: border-box;
}
.ml-stat {
  display: flex;
  align-items: center;
  gap: 6rpx;
}
.ml-stat-ic { width: 28rpx; height: 28rpx; flex: none; }
.ml-stat-label { color: #3c434b; font-size: 21rpx; }
.ml-stat-val { color: #1a1d21; font-size: 22rpx; font-weight: 800; }
.ml-stat-pill {
  display: flex;
  height: 48rpx;
  padding: 0 16rpx;
  align-items: center;
  border-radius: 24rpx;
  background: linear-gradient(135deg, #3bb95c 0%, #229f47 100%);
  color: #fff;
  font-size: 21rpx;
  font-weight: 700;
  white-space: nowrap;
}

/* 搜索 */
.ml-search {
  display: flex;
  margin: 28rpx 20rpx 0;
  align-items: center;
  gap: 14rpx;
}
.ml-search-box {
  display: flex;
  flex: 1;
  height: 76rpx;
  padding: 0 22rpx;
  align-items: center;
  gap: 12rpx;
  border: 1rpx solid var(--st-line);
  border-radius: 999rpx;
  background: #fff;
  box-shadow: 0 4rpx 14rpx rgba(30, 80, 40, .04);
  box-sizing: border-box;
}
.ml-search-ic { width: 32rpx; height: 32rpx; flex: none; }
.ml-search-input { flex: 1; min-width: 0; height: 76rpx; color: var(--st-ink); font-size: 26rpx; }
.ml-search-ph { color: #8b939c; }
.ml-search-btn {
  display: flex;
  width: 128rpx;
  height: 60rpx;
  align-items: center;
  justify-content: center;
  border-radius: 999rpx;
  background: linear-gradient(165deg, #55bf41, #149540 85%);
  color: #fff;
  font-size: 26rpx;
  font-weight: 700;
}

/* 标签栏 */
.ml-tabs {
  display: flex;
  margin: 26rpx 24rpx 0;
  align-items: center;
  gap: 44rpx;
}
.ml-tab {
  position: relative;
  padding-bottom: 14rpx;
  color: var(--st-ink-2);
  font-size: 29rpx;
  line-height: 1.3;
}
.ml-tab.on { color: var(--st-ink); font-size: 32rpx; font-weight: 800; }
.ml-tab-line {
  position: absolute;
  right: 0;
  bottom: 0;
  left: 0;
  height: 6rpx;
  margin: 0 auto;
  width: 52rpx;
  border-radius: 3rpx;
  background: var(--st-green);
}
.ml-refresh {
  display: flex;
  height: 48rpx;
  margin-left: auto;
  padding: 0 18rpx;
  align-items: center;
  gap: 6rpx;
  border-radius: 999rpx;
  background: #eaf8ec;
  color: #1f9f4a;
  font-size: 23rpx;
  font-weight: 600;
}
.ml-refresh-ic { width: 26rpx; height: 26rpx; }

/* 资料卡片网格 */
.ml-grid {
  display: flex;
  padding: 24rpx 20rpx 0;
  flex-wrap: wrap;
  gap: 22rpx;
}
.ml-card {
  width: calc((100% - 22rpx) / 2);
  padding: 26rpx 20rpx 22rpx;
  border: 1rpx solid #f0f3f0;
  border-radius: 30rpx;
  background: #fff;
  box-shadow: 0 8rpx 24rpx rgba(30, 80, 40, .05);
  box-sizing: border-box;
}
.ml-card-art {
  display: flex;
  height: 182rpx;
  align-items: center;
  justify-content: center;
}
.ml-file-img { width: 184rpx; height: 184rpx; }
.ml-file-badge {
  display: flex;
  width: 132rpx;
  height: 150rpx;
  align-items: center;
  justify-content: center;
  border-radius: 24rpx;
  background: linear-gradient(160deg, #6fb6ff 0%, #3d86e0 100%);
  box-shadow: 0 10rpx 20rpx rgba(61, 134, 224, .22);
  color: #fff;
  font-size: 46rpx;
  font-weight: 800;
}
.ml-file-badge.f-pdf { background: linear-gradient(160deg, #ff8a7a 0%, #ee4d3d 100%); box-shadow: 0 10rpx 20rpx rgba(238, 77, 61, .22); }
.ml-file-badge.f-excel { background: linear-gradient(160deg, #4fd28a 0%, #1e9e5a 100%); box-shadow: 0 10rpx 20rpx rgba(30, 158, 90, .22); }
.ml-file-badge.f-ppt { background: linear-gradient(160deg, #ffb35c 0%, #e06a1b 100%); box-shadow: 0 10rpx 20rpx rgba(224, 106, 27, .22); }
.ml-file-badge.f-video { background: linear-gradient(160deg, #a08cff 0%, #7a5af8 100%); box-shadow: 0 10rpx 20rpx rgba(122, 90, 248, .22); }
.ml-file-badge.f-archive { background: linear-gradient(160deg, #9aa3ae 0%, #6b7280 100%); box-shadow: 0 10rpx 20rpx rgba(107, 114, 128, .22); }
.ml-card-title {
  word-break: break-all;
  display: -webkit-box;
  min-height: 82rpx;
  margin-top: 12rpx;
  overflow: hidden;
  color: var(--st-ink);
  font-size: 30rpx;
  font-weight: 800;
  line-height: 1.36;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
.ml-card-tags {
  display: flex;
  margin-top: 12rpx;
  flex-wrap: wrap;
  gap: 10rpx;
}
.ml-card-net {
  display: flex;
  margin-top: 16rpx;
  align-items: center;
  gap: 8rpx;
}
.ml-net-ic { width: 28rpx; height: 28rpx; flex: none; }
.ml-net-fallback {
  display: flex;
  width: 28rpx;
  height: 28rpx;
  align-items: center;
  justify-content: center;
  border-radius: 8rpx;
  background: #e7f7e9;
  color: #2fae54;
  font-size: 18rpx;
  font-weight: 800;
}
.ml-net-text { color: var(--st-ink-2); font-size: 22rpx; }
.ml-card-foot {
  display: flex;
  margin-top: 12rpx;
  align-items: center;
  gap: 6rpx;
}
.ml-user-ic { width: 24rpx; height: 24rpx; flex: none; }
.ml-user-name {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  color: var(--st-ink-3);
  font-size: 21rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.ml-get {
  display: flex;
  height: 44rpx;
  padding: 0 20rpx;
  align-items: center;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #3ab95c 0%, #229f47 100%);
  box-shadow: 0 4rpx 10rpx rgba(47, 174, 84, .25);
  color: #fff;
  font-size: 22rpx;
  font-weight: 700;
  flex: none;
}

.ml-skel-hero { height: 292rpx; margin: 26rpx 20rpx 0; border-radius: 40rpx; }
.ml-skel-card { width: calc((100% - 22rpx) / 2); height: 360rpx; border-radius: 30rpx; }
.ml-empty-art { width: 420rpx; margin-top: 10rpx; }

/* 底部双按钮 */
.ml-fab {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 30;
  display: flex;
  padding: 20rpx 20rpx calc(22rpx + env(safe-area-inset-bottom));
  gap: 16rpx;
  background: linear-gradient(180deg, rgba(250, 252, 250, 0) 0%, #fafcfa 34%);
}
.ml-fab-btn {
  display: flex;
  flex: 1;
  height: 88rpx;
  align-items: center;
  justify-content: center;
  gap: 12rpx;
  border-radius: 44rpx;
  background: linear-gradient(165deg, #55bf41, #149540 85%);
  box-shadow: 0 10rpx 22rpx rgba(47, 174, 84, .28);
  color: #fff;
  font-size: 30rpx;
  font-weight: 800;
}
.ml-fab-btn:active { opacity: .86; }
.st-sheet--material { padding-bottom: 180rpx; }
</style>
