<template>
  <view v-if="modules.resolved && !moduleEnabled" class="st" :style="studySafeArea">
    <ModulePlaceholder code="module_material" />
  </view>
  <view v-else-if="!modules.resolved" class="st" :style="studySafeArea">
    <view class="st-top st-top--material" />
    <view class="st-sheet st-sheet--material st-sheet--white">
      <view class="mf-skel st-skel" />
      <view class="mf-skel st-skel" />
    </view>
  </view>
  <view v-else class="st" :style="studySafeArea">
    <image class="st-hero st-hero--material" src="/static/study-ui/hero-material.png" mode="scaleToFill" />

    <view class="st-top st-top--material">
      <view class="st-nav">
        <view class="st-back" @click="goBack">
          <image class="st-back-icon" src="/static/study-ui/icons/back-ink.png" mode="aspectFit" />
        </view>
        <text class="st-nav-title">我的获取</text>
      </view>
    </view>

    <view class="st-sheet st-sheet--material st-sheet--white">
      <view class="mf-tip">
        <image class="mf-tip-ic" src="/static/study-ui/icons/info-green.png" mode="aspectFit" />
        <text class="mf-tip-text">同一资料重复获取不再消耗额度，可随时回来复制链接。</text>
      </view>

      <view v-if="loading" class="mf-list">
        <view v-for="i in 3" :key="i" class="mf-skel-card st-skel" />
      </view>

      <view v-else-if="loadFailed" class="st-empty">
        <text class="st-empty-title">获取记录加载失败</text>
        <view class="st-empty-btn" @click="loadList()">重新加载</view>
      </view>
      <view v-else-if="items.length" class="mf-list">
        <view v-for="item in items" :key="item.id" class="mf-card">
          <view class="mf-card-head">
            <text class="mf-card-title" @click="openDetail(item.id)">{{ item.material.title }}</text>
            <text class="mf-time">{{ formatRelativeTime(item.fetched_at) }}获取</text>
          </view>
          <view class="mf-card-tags">
            <text class="st-tag">{{ item.material.netdisk_label }}</text>
            <text v-if="item.material.category" class="st-tag st-tag--gray">{{ item.material.category.name }}</text>
          </view>

          <view v-if="item.material.share_url" class="mf-row">
            <text class="mf-row-label">分享链接</text>
            <view class="mf-row-box">
              <text class="mf-row-text">{{ item.material.share_url }}</text>
            </view>
            <view class="mf-copy-btn" @click="copy(item.material.share_url || '', '链接已复制')">
              <image class="mf-copy-ic" src="/static/study-ui/icons/copy-white.png" mode="aspectFit" />
              <text>复制</text>
            </view>
          </view>
          <view v-if="item.material.extract_code" class="mf-row">
            <text class="mf-row-label">提取码</text>
            <view class="mf-row-box">
              <text class="mf-row-code">{{ item.material.extract_code }}</text>
            </view>
            <view class="mf-copy-btn" @click="copy(item.material.extract_code || '', '提取码已复制')">
              <image class="mf-copy-ic" src="/static/study-ui/icons/copy-white.png" mode="aspectFit" />
              <text>复制</text>
            </view>
          </view>

          <view class="mf-card-foot">
            <text class="mf-detail-link" @click="openDetail(item.id)">查看详情 ›</text>
          </view>
        </view>

        <view class="st-more" @click="loadList(false)">
          <text v-if="loadingMore">加载中…</text>
          <text v-else-if="hasMore">加载更多</text>
          <text v-else>已经到底啦</text>
        </view>
      </view>

      <view v-else class="st-empty mf-empty">
        <image class="st-empty-art mf-empty-art" src="/static/study-ui/folder-search.png" mode="aspectFit" />
        <text class="st-empty-title">还没有获取记录</text>
        <text class="st-empty-sub">获取的资料会出现在这里。</text>
        <view class="st-empty-btn mf-empty-btn" @click="goSquare">
          <text>去资料广场</text>
          <image class="st-btn-icon" src="/static/study-ui/icons/arrow-right-white.png" mode="aspectFit" />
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
import { listMyMaterialFetches, type MaterialFetchedItem } from '@/api/material'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { formatRelativeTime } from '@/utils/dateTime'
import { navigateToLogin } from '@/utils/authRedirect'

const PAGE_SIZE = 20

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isLaunched('module_material'))

const items = ref<MaterialFetchedItem[]>([])
const loading = ref(false)
const loadingMore = ref(false)
const page = ref(1)
const hasMore = ref(false)

const loadFailed = ref(false)
async function loadList(reset = true) {
  if (!auth.isAuthenticated) {
    navigateToLogin()
    return
  }
  if (reset) {
    loadFailed.value = false
    page.value = 1
    loading.value = items.value.length === 0
  } else {
    if (loadingMore.value || !hasMore.value) return
    loadingMore.value = true
  }
  try {
    const res = await listMyMaterialFetches(auth.accessToken || '', page.value, PAGE_SIZE)
    items.value = reset ? res.items : [...items.value, ...res.items]
    hasMore.value = items.value.length < res.pagination.total
    if (res.items.length > 0) page.value = res.pagination.page + 1
  } catch {
    if (reset) loadFailed.value = true
    uni.showToast({ title: '加载失败，请稍后重试', icon: 'none' })
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

function copy(text: string, toast: string) {
  if (!text) return
  uni.setClipboardData({ data: text, success: () => uni.showToast({ title: toast, icon: 'none' }) })
}

function openDetail(id: string) {
  uni.navigateTo({ url: `/pages/material-detail/index?id=${encodeURIComponent(id)}` })
}

function goSquare() {
  uni.navigateTo({ url: '/pages/material/index' })
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/index/index' })
}

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  void loadList()
})

onReachBottom(() => {
  if (!moduleEnabled.value || loading.value) return
  void loadList(false)
})
</script>

<style scoped>
@import "../../styles/study-ui.css";

.mf-tip {
  display: flex;
  margin: 24rpx 20rpx 0;
  padding: 24rpx 22rpx;
  align-items: flex-start;
  gap: 16rpx;
  border-radius: 24rpx;
  background: #eaf9ec;
}
.mf-tip-ic { width: 36rpx; height: 36rpx; flex: none; margin-top: 2rpx; }
.mf-tip-text { flex: 1; color: #2c3338; font-size: 26rpx; line-height: 1.5; }

.mf-list { padding: 22rpx 20rpx 0; }
.mf-card {
  margin-bottom: 20rpx;
  padding: 26rpx 24rpx;
  border: 1rpx solid #f0f3f0;
  border-radius: 28rpx;
  background: #fff;
  box-shadow: 0 8rpx 22rpx rgba(30, 80, 40, .05);
}
.mf-card-head { display: flex; align-items: flex-start; gap: 14rpx; }
.mf-card-title {
  flex: 1;
  min-width: 0;
  color: var(--st-ink);
  font-size: 30rpx;
  font-weight: 800;
  line-height: 1.4;
}
.mf-time { flex: none; margin-top: 6rpx; color: var(--st-muted); font-size: 21rpx; }
.mf-card-tags { display: flex; margin-top: 12rpx; flex-wrap: wrap; gap: 10rpx; }
.mf-row { display: flex; margin-top: 18rpx; align-items: center; gap: 12rpx; }
.mf-row-label { width: 108rpx; flex: none; color: var(--st-ink-3); font-size: 23rpx; }
.mf-row-box {
  display: flex;
  flex: 1;
  min-width: 0;
  height: 62rpx;
  padding: 0 16rpx;
  align-items: center;
  border: 1rpx solid #e3e7e3;
  border-radius: 14rpx;
  background: #f5f7f5;
  box-sizing: border-box;
}
.mf-row-text {
  overflow: hidden;
  color: var(--st-ink);
  font-size: 22rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.mf-row-code { color: var(--st-ink); font-size: 26rpx; font-weight: 700; }
.mf-copy-btn {
  display: flex;
  height: 62rpx;
  padding: 0 18rpx;
  align-items: center;
  gap: 6rpx;
  border-radius: 14rpx;
  background: linear-gradient(135deg, #35b85a 0%, #22a048 100%);
  color: #fff;
  font-size: 22rpx;
  font-weight: 700;
  flex: none;
}
.mf-copy-ic { width: 24rpx; height: 24rpx; }
.mf-card-foot { display: flex; margin-top: 18rpx; justify-content: flex-end; }
.mf-detail-link { color: #1f9f4a; font-size: 24rpx; font-weight: 700; }

.mf-empty { padding-top: 56rpx; }
.mf-empty-art { width: 610rpx; }
.mf-empty-btn { width: 530rpx; padding: 0; }

.mf-skel { height: 180rpx; margin: 22rpx 20rpx 0; border-radius: 28rpx; }
.mf-skel-card { height: 220rpx; margin-bottom: 20rpx; border-radius: 28rpx; }
</style>
