<template>
  <view :style="circleSafeArea" class="cu">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="mt-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="backToCampus">
          <text>‹</text>
          <text>校园版</text>
          <text>›</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-nav-actions">
          <view class="cu-bell" @click="openMessages">
            <CircleIcon class="cu-bell-img" name="bell-ink" />
            <view v-if="unread" class="cu-bell-dot" />
          </view>
          <view v-if="circleStore.isManager" class="cu-pill" @click="go('/pages-circle/mine/index')">
            <CircleIcon class="cu-pill-icon" name="settings-ink" />
            <text>圈子管理</text>
          </view>
        </view>
      </view>

      <view class="cu-head">
        <text class="cu-title">{{ circleStore.circle?.name || '圈子' }}</text>
        <text class="cu-role">{{ circleStore.roleLabel || '圈成员' }}</text>
        <view class="cu-members" @click="openMembers">
          <view class="cu-faces">
            <view v-for="(m, faceIndex) in (home?.member_preview || []).slice(0, 6)" :key="m.user_id || m.nickname" class="cu-face">
              <CircleFace :src="m.avatar_url" :index="faceIndex" />
            </view>
          </view>
          <text class="cu-members-text">{{ circleStore.circle?.member_count || 0 }} 位成员</text>
          <text class="cu-members-chev">›</text>
        </view>
      </view>

      <view class="mt-head">
        <image class="mt-head-art" src="/static/circle-ui/06/books-stack.png" mode="aspectFit" />
        <text class="mt-head-title">圈内资料</text>
        <view class="mt-head-btn" @click="openPost">
          <CircleIcon class="mt-head-btn-icon" name="upload-cloud-white" />
          <text>投喂资料</text>
        </view>
      </view>

      <view class="mt-search">
        <CircleIcon class="mt-search-icon" name="search-muted" />
        <input
          v-model="keyword"
          class="mt-search-input"
          type="text"
          placeholder="搜索资料（如：政治、英语、真题）"
          placeholder-class="mt-search-ph"
          confirm-type="search"
          @confirm="reloadFromFilter"
        />
        <text v-if="keyword" class="mt-search-clear" @click="clearKeyword">×</text>
      </view>

      <view class="mt-chips">
        <view
          v-for="chip in chips"
          :key="chip"
          class="mt-chip"
          :class="{ on: activeChip === chip }"
          @click="selectChip(chip)"
        >{{ chip }}</view>
        <view class="mt-chip-more" @click="openMoreChips">
          <CircleIcon class="mt-chip-more-icon" name="chevron-down-muted" />
        </view>
      </view>

      <view v-if="loading" class="mt-list">
        <view v-for="i in 2" :key="i" class="tm-skeleton mt-skel" />
      </view>

      <template v-else-if="items.length">
        <view class="mt-list">
          <view v-for="(item, index) in items" :key="item.id" class="mt-item" @click="openMaterial(item.id)">
            <image class="mt-item-art" :src="artOf(index)" mode="aspectFit" />
            <view class="mt-item-main">
              <text class="mt-item-title">{{ item.title }}</text>
              <view class="mt-item-tags">
                <text v-for="tag in tagsOf(item)" :key="tag" class="mt-tag">{{ tag }}</text>
              </view>
              <view class="mt-item-stats">
                <CircleIcon class="mt-stat-icon" name="eye-muted" />
                <text class="mt-stat-text">{{ formatCount(item.view_count) }} 浏览</text>
                <view class="mt-stat-sep" />
                <CircleIcon class="mt-stat-icon" name="download-muted" />
                <text class="mt-stat-text">{{ formatCount(item.fetch_count) }} 获取</text>
              </view>
            </view>
            <text class="mt-item-chev">›</text>
          </view>
        </view>
        <view v-if="hasMore" class="mt-more" @click="loadMore">
          {{ loadingMore ? '加载中…' : '加载更多资料' }}
        </view>
      </template>

      <view v-else class="mt-empty">
        <text class="mt-empty-title">{{ keyword ? '没有匹配的资料' : '圈内还没有资料' }}</text>
        <text class="mt-empty-note">{{ keyword ? '换个关键词试试，或看看全部资料。' : '把好用的网盘资料投喂到圈子，和同学一起共享。' }}</text>
        <view v-if="!keyword" class="mt-empty-btn" @click="openPost">投喂第一份资料</view>
      </view>

      <view class="mt-share">
        <image class="mt-share-art" src="/static/circle-ui/06/share-cube.png" mode="aspectFit" />
        <view class="mt-share-copy">
          <text class="mt-share-title">想分享优质资料给圈友？</text>
          <text class="mt-share-note">点击投喂资料，共建高质量资料库！</text>
        </view>
        <view class="mt-share-btn" @click="openPost">
          <CircleIcon class="mt-head-btn-icon" name="upload-cloud-white" />
          <text>投喂资料</text>
        </view>
      </view>
    </view>
    <CircleTabBar current="tasks" />
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import CircleFace from '@/components/circle/CircleFace.vue'
import { ref } from 'vue'
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import { getCircleHome, listCircleMaterials, type CircleHomeResult, type CircleMaterialItem } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'

const auth = useAuthStore()
const circleStore = useCircleStore()

const chips = ['全部', '政治', '英语', '数学', '专业课']
const moreChips = ['全部', '政治', '英语', '数学', '专业课', '真题', '笔记']

const items = ref<CircleMaterialItem[]>([])
const keyword = ref('')
const activeChip = ref('全部')
const home = ref<CircleHomeResult | null>(null)
const unread = ref(false)
const loading = ref(true)
const loadingMore = ref(false)
const page = ref(1)
const hasMore = ref(false)

onShow(() => {
  if (!ensureCircleEntry()) return
  void reload()
})

onReachBottom(() => {
  if (hasMore.value && !loadingMore.value) void loadMore()
})

async function reload() {
  const circle = circleStore.circle
  if (!circle) return
  loading.value = true
  page.value = 1
  items.value = []
  const [listResult, homeResult] = await Promise.allSettled([
    listCircleMaterials(circle.id, {
      keyword: keyword.value.trim() || undefined,
      page: 1,
      page_size: 20,
    }, auth.accessToken || null),
    getCircleHome(circle.id, auth.accessToken || null),
  ])
  if (listResult.status === 'fulfilled') {
    items.value = listResult.value.items
    hasMore.value = listResult.value.pagination.has_more
  } else {
    uni.showToast({ title: listResult.reason instanceof Error ? listResult.reason.message : '资料加载失败', icon: 'none' })
  }
  if (homeResult.status === 'fulfilled') {
    home.value = homeResult.value
    unread.value = Boolean(homeResult.value.announcement_unread)
    circleStore.updateMeta({ member_count: homeResult.value.circle.member_count })
  }
  loading.value = false
}

async function loadMore() {
  const circle = circleStore.circle
  if (!circle || loadingMore.value) return
  loadingMore.value = true
  page.value += 1
  try {
    const result = await listCircleMaterials(circle.id, {
      keyword: keyword.value.trim() || undefined,
      page: page.value,
      page_size: 20,
    }, auth.accessToken || null)
    items.value = [...items.value, ...result.items]
    hasMore.value = result.pagination.has_more
  } catch {
    page.value = Math.max(1, page.value - 1)
  } finally {
    loadingMore.value = false
  }
}

function selectChip(chip: string) {
  activeChip.value = chip
  keyword.value = chip === '全部' ? '' : chip
  void reload()
}

function openMoreChips() {
  uni.showActionSheet({
    itemList: moreChips,
    success(result) {
      const chip = moreChips[result.tapIndex]
      if (chip) selectChip(chip)
    },
  })
}

function clearKeyword() {
  keyword.value = ''
  activeChip.value = '全部'
  void reload()
}

function reloadFromFilter() {
  const value = keyword.value.trim()
  activeChip.value = chips.includes(value) ? value : value === '' ? '全部' : ''
  void reload()
}

function artOf(index: number) {
  // 设计稿为粉/紫两种插画交替，按条目序号轮换即可
  return index % 2 === 0
    ? '/static/circle-ui/06/folder-pink.png'
    : '/static/circle-ui/06/book-purple.png'
}

function tagsOf(item: CircleMaterialItem) {
  const tags: string[] = []
  if (item.category?.name) tags.push(item.category.name)
  tags.push(fileTypeLabel(item.file_type))
  tags.push(item.is_circle_material ? '本圈资料' : item.netdisk_label)
  return tags.slice(0, 3)
}

function fileTypeLabel(value: string | null) {
  const map: Record<string, string> = {
    pdf: 'PDF 文档',
    word: 'Word 文档',
    doc: 'Word 文档',
    excel: 'Excel 表格',
    ppt: 'PPT 课件',
    video: '视频',
    image: '图片资料',
    archive: '压缩包',
    other: '其他文件',
  }
  return map[value || ''] || '资料'
}

function formatCount(value: number) {
  if (!Number.isFinite(value)) return "—"
  if (value >= 10000) {
    const num = value / 10000
    return `${num >= 10 ? num.toFixed(0) : num.toFixed(1)}万`
  }
  return String(value)
}

function openMaterial(id: string) {
  uni.navigateTo({ url: `/pages-circle/material-detail/index?id=${encodeURIComponent(id)}` })
}

function openPost() {
  uni.navigateTo({ url: '/pages-circle/material-post/index' })
}

function openMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}

function openMembers() {
  uni.navigateTo({ url: '/pages-circle/members/index' })
}

function go(url: string) {
  uni.reLaunch({ url })
}

function backToCampus() {
  uni.showModal({
    title: '返回校园版',
    content: '返回后将离开当前圈子入口，可随时凭口令再次进入。',
    confirmText: '返回',
    cancelText: '留在圈子',
    success(result) {
      if (!result.confirm) return
      circleStore.clear()
      uni.reLaunch({ url: '/pages/index/index' })
    },
  })
}
</script>

<style scoped>
@import "../circle-ui.css";

/* 设计稿 06 的页内边距比 01–05 更窄（14 canvas ≈ 16rpx） */
.mt-body {
  position: relative;
  z-index: 1;
  padding: 0 24rpx 16rpx;
  box-sizing: border-box;
}
.mt-body .cu-nav { padding: 0; }
.mt-body .cu-head { padding: 0 24rpx 0 32rpx; }
.mt-body .cu-title { margin-top: 32rpx; }

.custom-deco { display: none; }

.mt-head { display: flex; margin-top: 34rpx; padding: 0 12rpx 0 18rpx; align-items: center; gap: 10rpx; }
.mt-head-art { width: 132rpx; height: 108rpx; flex: none; }
.mt-head-title {
  color: #0d1b3e;
  font-size: 52rpx;
  font-weight: 800;
  letter-spacing: -1rpx;
}
.mt-head-btn {
  display: flex;
  height: 70rpx;
  margin-left: auto;
  padding: 0 34rpx;
  align-items: center;
  gap: 8rpx;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  box-shadow: 0 10rpx 22rpx rgba(11, 91, 255, .24);
  color: #fff;
  font-size: 26rpx;
  font-weight: 700;
}
.mt-head-btn:active { opacity: .88; }
.mt-head-btn-icon { width: 28rpx; height: 28rpx; }

.mt-search {
  display: flex;
  height: 64rpx;
  margin: 32rpx 12rpx 0;
  padding: 0 22rpx;
  align-items: center;
  gap: 12rpx;
  border-radius: 24rpx;
  background: #fff;
  box-shadow: 0 8rpx 20rpx rgba(43, 87, 168, .06);
}
.mt-search-icon { width: 30rpx; height: 30rpx; flex: none; }
.mt-search-input { height: 64rpx; flex: 1; color: #16233b; font-size: 25rpx; }
.mt-search-ph { color: #8b99b0; font-size: 25rpx; }
.mt-search-clear { width: 40rpx; color: #9aa9c0; font-size: 32rpx; text-align: center; }

.mt-chips { display: flex; margin: 22rpx 12rpx 0; padding: 0 4rpx; align-items: center; gap: 10rpx; }
.mt-chip {
  display: inline-flex;
  height: 58rpx;
  padding: 0 22rpx;
  align-items: center;
  border-radius: 999rpx;
  color: #4a566e;
  font-size: 25rpx;
  font-weight: 600;
  white-space: nowrap;
}
.mt-chip.on {
  background: #dfeaff;
  color: #0b5bff;
  font-weight: 800;
}
.mt-chip-more { display: flex; width: 48rpx; height: 58rpx; margin-left: auto; align-items: center; justify-content: center; }
.mt-chip-more-icon { width: 26rpx; height: 26rpx; }

.mt-list {
  display: flex;
  margin-top: 24rpx;
  padding: 10rpx 22rpx;
  flex-direction: column;
  border-radius: 30rpx;
  background: #fff;
  box-shadow: 0 12rpx 30rpx rgba(38, 78, 150, .09);
}
.mt-skel { height: 220rpx; margin: 14rpx 0; border-radius: 24rpx; }
.mt-item { display: flex; padding: 20rpx 0; align-items: center; gap: 14rpx; }
.mt-item + .mt-item { border-top: 2rpx solid #f1f5fb; }
.mt-item:active { opacity: .85; }
.mt-item-art { width: 130rpx; height: 164rpx; flex: none; }
.mt-item-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 10rpx; }
.mt-item-title {
  overflow: hidden;
  color: #0d1b3e;
  font-size: 38rpx;
  font-weight: 800;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.mt-item-tags { display: flex; align-items: center; gap: 10rpx; }
.mt-tag {
  display: inline-flex;
  height: 38rpx;
  padding: 0 12rpx;
  align-items: center;
  border-radius: 8rpx;
  background: #eef4ff;
  color: #3c6ecf;
  font-size: 21rpx;
  font-weight: 600;
}
.mt-item-stats { display: flex; align-items: center; gap: 8rpx; }
.mt-stat-icon { width: 26rpx; height: 26rpx; }
.mt-stat-text { color: #7a89a3; font-size: 23rpx; }
.mt-stat-sep { width: 2rpx; height: 20rpx; margin: 0 8rpx; background: #e4ebf7; }
.mt-item-chev { color: #b6c2d6; font-size: 32rpx; }

.mt-more { padding: 22rpx 0 6rpx; color: #7a89a3; font-size: 23rpx; text-align: center; }

.mt-share {
  display: flex;
  margin-top: 24rpx;
  padding: 30rpx 22rpx 30rpx 16rpx;
  align-items: center;
  gap: 10rpx;
  border-radius: 30rpx;
  background: #f4f8ff;
  box-shadow: 0 10rpx 24rpx rgba(38, 78, 150, .06);
}
.mt-share-art { width: 138rpx; height: 104rpx; flex: none; }
.mt-share-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 6rpx; }
.mt-share-title { color: #0d1b3e; font-size: 26rpx; font-weight: 800; }
.mt-share-note { color: #6c7a95; font-size: 21rpx; }
.mt-share-btn {
  display: flex;
  height: 60rpx;
  padding: 0 14rpx;
  align-items: center;
  gap: 4rpx;
  flex: none;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  box-shadow: 0 10rpx 22rpx rgba(11, 91, 255, .22);
  color: #fff;
  font-size: 22rpx;
  font-weight: 700;
}
.mt-share-btn .mt-head-btn-icon { width: 24rpx; height: 24rpx; }

.mt-empty {
  display: flex;
  margin-top: 24rpx;
  padding: 70rpx 40rpx;
  align-items: center;
  flex-direction: column;
  gap: 14rpx;
  border-radius: 30rpx;
  background: #fff;
  box-shadow: 0 12rpx 30rpx rgba(38, 78, 150, .09);
}
.mt-empty-title { color: #0d1b3e; font-size: 32rpx; font-weight: 700; }
.mt-empty-note { color: #7a89a3; font-size: 25rpx; line-height: 1.5; text-align: center; }
.mt-empty-btn {
  display: flex;
  height: 76rpx;
  margin-top: 10rpx;
  padding: 0 40rpx;
  align-items: center;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  color: #fff;
  font-size: 27rpx;
  font-weight: 700;
}
</style>
