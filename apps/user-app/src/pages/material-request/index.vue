<template>
  <view v-if="modules.resolved && !moduleEnabled" class="st" :style="studySafeArea">
    <ModulePlaceholder code="module_material_request" />
  </view>
  <view v-else class="st" :style="studySafeArea">
    <image class="st-hero st-hero--material" src="/static/study-ui/hero-material.png" mode="scaleToFill" />

    <view class="st-top st-top--material">
      <view class="st-nav">
        <view class="st-back" @click="goBack">
          <image class="st-back-icon" src="/static/study-ui/icons/back-ink.png" mode="aspectFit" />
        </view>
        <text class="st-nav-title">提交需求</text>
      </view>
    </view>

    <view class="st-sheet st-sheet--material st-sheet--white">
      <view class="st-seg">
        <view :class="['st-seg-item', { 'is-on': tab === 'form' }]" @click="tab = 'form'">
          <image class="st-seg-icon" :src="tab === 'form' ? '/static/study-ui/icons/pen-green.png' : '/static/study-ui/icons/pen-ink.png'" mode="aspectFit" />
          <text>填写需求</text>
        </view>
        <view :class="['st-seg-item', { 'is-on': tab === 'mine' }]" @click="switchMine">
          <image class="st-seg-icon" :src="tab === 'mine' ? '/static/study-ui/icons/doc-green.png' : '/static/study-ui/icons/doc-ink.png'" mode="aspectFit" />
          <text>我的需求</text>
        </view>
      </view>

      <template v-if="tab === 'form'">
        <image class="mr-intro" src="/static/study-ui/request-intro.png" mode="widthFix" />

        <view class="mr-label">
          <image class="mr-label-ic" src="/static/study-ui/icons/layers-green.png" mode="aspectFit" />
          <text>资料名称</text>
        </view>
        <view class="mr-input-box">
          <input v-model="title" class="mr-input" maxlength="60" placeholder="例如高等数学期末历年真题（至少2个字）" placeholder-class="mr-ph" />
        </view>

        <view class="mr-label">
          <image class="mr-label-ic" src="/static/study-ui/icons/doc-green.png" mode="aspectFit" />
          <text>具体要求</text>
        </view>
        <view class="mr-textarea-box">
          <textarea
            v-model="requirement"
            class="mr-textarea"
            maxlength="2000"
            placeholder="请说明课程、版本、年份等，至少5个字。"
            placeholder-class="mr-ph"
          />
          <text class="mr-counter">{{ requirement.length }}/2000</text>
        </view>

        <view class="mr-tip">
          <image class="mr-tip-ic" src="/static/study-ui/icons/lock-green.png" mode="aspectFit" />
          <text>需求仅你和管理员可见，不消耗资料获取次数。</text>
        </view>

        <view class="mr-submit-wrap">
          <view :class="['st-btn-primary', { 'is-disabled': submitting || !canSubmit }]" @click="submit">
            {{ submitting ? '提交中…' : '提交需求' }}
          </view>
        </view>

        <view class="mr-foot">
          <text class="mr-foot-link" @click="openLegal">平台用户协议</text>
          <view class="mr-foot-sep" />
          <text class="mr-foot-link" @click="openReport">侵权投诉与反馈</text>
        </view>
      </template>

      <template v-else>
        <view v-if="loadingMine" class="mr-mine">
          <view v-for="i in 3" :key="i" class="mr-mine-skel st-skel" />
        </view>
        <view v-else-if="mineList.length" class="mr-mine">
          <view v-for="item in mineList" :key="item.id" class="mr-mine-card">
            <view class="mr-mine-top">
              <text class="mr-mine-title">{{ item.title }}</text>
              <text :class="['mr-pill', `p-${item.status}`]">{{ statusLabel(item.status) }}</text>
            </view>
            <text class="mr-mine-req">{{ item.requirement }}</text>
            <view class="mr-mine-meta">
              <text>{{ formatTime(item.created_at) }}</text>
              <text v-if="item.admin_note" class="mr-mine-note">管理员回复：{{ item.admin_note }}</text>
            </view>
          </view>
          <view class="st-more" @click="loadMine(false)">
            <text v-if="loadingMore">加载中…</text>
            <text v-else-if="hasMore">加载更多</text>
            <text v-else>已经到底啦</text>
          </view>
        </view>
        <view v-else class="st-empty mr-empty">
          <image class="st-empty-art mr-empty-art" src="/static/study-ui/folder-search.png" mode="aspectFit" />
          <text class="st-empty-title">还没有提交过需求</text>
          <text class="st-empty-sub">把想要的资料告诉我们，我们会尽力帮你找到。</text>
          <view class="st-empty-btn" @click="tab = 'form'">去填写需求</view>
        </view>
      </template>
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const studySafeArea = createTopSafeAreaStyle()
import { onLoad } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  listMyMaterialRequests,
  submitMaterialRequest,
  type MaterialRequestItem,
} from '@/api/material'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const PAGE_SIZE = 20

const auth = useAuthStore()
const modules = useModulesStore()
// 新增模块采用 fail-close：服务端未明确开启时不展示入口与内容
const moduleEnabled = computed(() => modules.isLaunched('module_material_request'))

const tab = ref<'form' | 'mine'>('form')
const title = ref('')
const requirement = ref('')
const submitting = ref(false)
const mineList = ref<MaterialRequestItem[]>([])
const loadingMine = ref(false)
const loadingMore = ref(false)
const minePage = ref(1)
const hasMore = ref(false)

const canSubmit = computed(() => title.value.trim().length >= 2 && requirement.value.trim().length >= 5)

function statusLabel(status: string) {
  const map: Record<string, string> = { pending: '待处理', processing: '处理中', done: '已找到', closed: '已关闭' }
  return map[status] ?? status
}

function formatTime(value: string) {
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return ''
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

async function loadMine(reset = true) {
  if (!auth.isAuthenticated) return
  if (reset) {
    minePage.value = 1
    loadingMine.value = true
  } else {
    if (loadingMore.value || !hasMore.value) return
    loadingMore.value = true
  }
  try {
    const res = await listMyMaterialRequests(auth.accessToken || '', minePage.value, PAGE_SIZE)
    mineList.value = reset ? res.items : [...mineList.value, ...res.items]
    hasMore.value = mineList.value.length < res.pagination.total
    if (res.items.length > 0) minePage.value = res.pagination.page + 1
  } catch {
    uni.showToast({ title: '加载失败', icon: 'none' })
  } finally {
    loadingMine.value = false
    loadingMore.value = false
  }
}

function switchMine() {
  if (!auth.isAuthenticated) {
    navigateToLogin()
    return
  }
  tab.value = 'mine'
  void loadMine()
}

async function submit() {
  if (!auth.isAuthenticated) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (!canSubmit.value) {
    uni.showToast({ title: '请完整填写资料名称与具体要求', icon: 'none' })
    return
  }
  submitting.value = true
  try {
    await submitMaterialRequest(auth.accessToken || '', {
      title: title.value.trim(),
      requirement: requirement.value.trim(),
    })
    uni.showToast({ title: '需求已提交', icon: 'success' })
    title.value = ''
    requirement.value = ''
    tab.value = 'mine'
    await loadMine()
  } catch {
    uni.showToast({ title: '提交失败，请稍后重试', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function openLegal() {
  uni.navigateTo({ url: '/pages/privacy/index' })
}

function openReport() {
  uni.showToast({ title: '可在资料详情页发起侵权举报', icon: 'none' })
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/material/index' })
}

onLoad(async (query) => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (String((query as Record<string, string>)?.tab || '') === 'mine') {
    if (!auth.isAuthenticated) {
      navigateToLogin()
      return
    }
    tab.value = 'mine'
    void loadMine()
  }
})
</script>

<style scoped>
@import "../../styles/study-ui.css";

.mr-intro {
  display: block;
  width: calc(100% - 40rpx);
  margin: 24rpx 20rpx 0;
  border-radius: 28rpx;
}

.mr-label {
  display: flex;
  margin: 30rpx 24rpx 0;
  align-items: center;
  gap: 10rpx;
  color: var(--st-ink);
  font-size: 30rpx;
  font-weight: 800;
}
.mr-label-ic { width: 34rpx; height: 34rpx; }

.mr-input-box {
  margin: 16rpx 20rpx 0;
  height: 82rpx;
  padding: 0 22rpx;
  border: 1rpx solid var(--st-field-line);
  border-radius: 18rpx;
  background: var(--st-field);
  box-sizing: border-box;
}
.mr-input { width: 100%; height: 82rpx; color: var(--st-ink); font-size: 26rpx; }
.mr-ph { color: var(--st-muted); }

.mr-textarea-box {
  position: relative;
  margin: 16rpx 20rpx 0;
  height: 252rpx;
  padding: 22rpx 22rpx 40rpx;
  border: 1rpx solid var(--st-field-line);
  border-radius: 18rpx;
  background: var(--st-field);
  box-sizing: border-box;
}
.mr-textarea { width: 100%; height: 182rpx; color: var(--st-ink); font-size: 26rpx; line-height: 1.55; }
.mr-counter {
  position: absolute;
  right: 22rpx;
  bottom: 16rpx;
  color: var(--st-muted);
  font-size: 22rpx;
}

.mr-tip {
  display: flex;
  height: 82rpx;
  margin: 22rpx 20rpx 0;
  padding: 0 20rpx;
  align-items: center;
  gap: 10rpx;
  border-radius: 18rpx;
  background: #eaf9ec;
  color: var(--st-ink);
  font-size: 23rpx;
}
.mr-tip-ic { width: 30rpx; height: 30rpx; flex: none; }

.mr-submit-wrap { margin: 30rpx 20rpx 0; }

.mr-foot {
  display: flex;
  margin-top: 52rpx;
  padding-bottom: 40rpx;
  align-items: center;
  justify-content: center;
  gap: 28rpx;
}
.mr-foot-link { color: #1f8f44; font-size: 24rpx; }
.mr-foot-sep { width: 2rpx; height: 24rpx; background: #c9d0c9; }

.mr-mine { padding: 22rpx 20rpx 0; }
.mr-mine-card {
  margin-bottom: 18rpx;
  padding: 24rpx 24rpx 22rpx;
  border: 1rpx solid #f0f3f0;
  border-radius: 26rpx;
  background: #fff;
  box-shadow: 0 6rpx 18rpx rgba(30, 80, 40, .05);
}
.mr-mine-top { display: flex; align-items: flex-start; gap: 12rpx; }
.mr-mine-title { flex: 1; min-width: 0; color: var(--st-ink); font-size: 29rpx; font-weight: 800; line-height: 1.4; }
.mr-pill {
  flex: none;
  padding: 4rpx 14rpx;
  border-radius: 8rpx;
  font-size: 21rpx;
  font-weight: 600;
}
.mr-pill.p-pending { background: #fff4e5; color: #b7791f; }
.mr-pill.p-processing { background: #e8f0fe; color: #2b6ce6; }
.mr-pill.p-done { background: #e7f9ef; color: #1f9f4a; }
.mr-pill.p-closed { background: #f2f4f2; color: #6b737b; }
.mr-mine-req { display: block; margin-top: 12rpx; color: var(--st-ink-2); font-size: 24rpx; line-height: 1.6; }
.mr-mine-meta { display: flex; margin-top: 12rpx; flex-wrap: wrap; gap: 10rpx; color: var(--st-muted); font-size: 21rpx; }
.mr-mine-note { width: 100%; color: #1f9f4a; }
.mr-mine-skel { height: 160rpx; margin-bottom: 18rpx; border-radius: 26rpx; }

.mr-empty { padding-top: 48rpx; }
.mr-empty-art { width: 460rpx; }
</style>
