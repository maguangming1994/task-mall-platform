<template>
  <view :style="circleSafeArea" class="cu">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="md-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="back">
          <text>‹</text>
          <text>资料详情</text>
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

      <view v-if="loading" class="md-skeleton">
        <view class="tm-skeleton md-skel-head" />
        <view class="tm-skeleton md-skel-card" />
      </view>

      <template v-else-if="material">
        <view class="md-head-card">
          <image class="md-head-art" src="/static/circle-ui/06/folder-pink-lg.png" mode="aspectFit" />
          <view class="md-head-main">
            <text class="md-head-title">{{ material.title }}</text>
            <view class="md-head-tags">
              <text v-for="tag in tags" :key="tag" class="md-tag">{{ tag }}</text>
            </view>
            <view class="md-head-stats">
              <CircleIcon class="md-stat-icon" name="eye-muted" />
              <text class="md-stat-text">{{ formatCount(material.view_count) }} 浏览</text>
              <view class="md-stat-sep" />
              <CircleIcon class="md-stat-icon" name="download-muted" />
              <text class="md-stat-text">{{ formatCount(material.fetch_count) }} 获取</text>
            </view>
          </view>
        </view>

        <view class="md-card">
          <view class="md-uploader">
            <view class="md-avatar"><CircleFace :seed="material?.uploader?.name" /></view>
            <view class="md-uploader-main">
              <view class="md-uploader-row">
                <text class="md-uploader-name">{{ material.uploader.name }}</text>
                <text class="md-uploader-role">分享人</text>
              </view>
              <text class="md-uploader-time">{{ relativeTime(material.created_at) }}</text>
            </view>
            <view
              v-if="canFollow"
              class="md-follow"
              :class="{ done: followed }"
              @click="toggleFollow"
            >{{ followed ? '已关注' : '+ 关注' }}</view>
          </view>

          <view class="md-divider" />

          <text class="md-h3">资料简介</text>
          <text class="md-desc">{{ material.description || '分享人还没有填写资料简介。' }}</text>

          <text class="md-h3 md-h3-info">资料信息</text>
          <view class="md-rows">
            <view class="md-row">
              <CircleIcon class="md-row-icon" name="file-brand" />
              <text class="md-row-label">网盘类型</text>
              <text class="md-row-value">{{ material.netdisk_label }}</text>
            </view>
            <view class="md-row">
              <CircleIcon class="md-row-icon" name="file-brand" />
              <text class="md-row-label">文件格式</text>
              <text class="md-row-value">{{ fileTypeLabel }}</text>
            </view>
            <view class="md-row">
              <CircleIcon class="md-row-icon" name="file-brand" />
              <text class="md-row-label">资料归属</text>
              <text class="md-row-value">{{ material.is_circle_material ? '本圈资料' : '平台共享资料' }}</text>
            </view>
          </view>

          <view class="md-quota">
            <CircleIcon class="md-quota-icon" name="download-muted" />
            <text class="md-quota-text">{{ alreadyFetched ? '你已获取过该资料，可重复查看链接。' : '每日获取额度有限，投喂资料审核通过可获赠长期额度。' }}</text>
          </view>
        </view>

        <view class="md-spacer" />

        <view class="md-cta">
          <view class="md-cta-btn" :class="{ busy: fetching }" @click="fetchLink">
            <CircleIcon class="md-cta-icon" name="download-white" />
            <text>{{ fetching ? '获取中…' : alreadyFetched ? '查看网盘链接' : '获取资料' }}</text>
          </view>
        </view>
      </template>

      <view v-else class="md-empty">
        <text class="md-empty-title">资料不存在或尚未通过审核</text>
        <text class="md-empty-note">可以返回资料列表看看其他资料。</text>
        <view class="md-empty-btn" @click="back">返回资料列表</view>
      </view>
    </view>
    <CircleTabBar current="tasks" />

    <view v-if="linkVisible" class="md-mask" @click="linkVisible = false">
      <view class="md-sheet" @click.stop>
        <text class="md-sheet-title">资料已就绪</text>
        <text class="md-sheet-note">{{ fetchResult?.netdisk_label || '网盘' }} · {{ fetchResult?.already_owned ? '重复查看不扣额度' : fetchResult?.quota ? '剩余可获取 ' + fetchResult.quota.total_remaining + ' 次' : '复制后到浏览器打开' }}</text>
        <view class="md-sheet-link">
          <text class="md-sheet-link-text">{{ fetchResult?.share_url }}</text>
        </view>
        <view v-if="fetchResult?.extract_code" class="md-sheet-code">
          <text class="md-sheet-code-label">提取码</text>
          <text class="md-sheet-code-value">{{ fetchResult?.extract_code }}</text>
        </view>
        <view class="md-sheet-actions">
          <view v-if="fetchResult?.extract_code" class="md-sheet-btn" @click="copyLink">复制链接</view>
          <view class="md-sheet-btn primary" @click="copyAll">{{ fetchResult?.extract_code ? '复制链接与提取码' : '复制链接' }}</view>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import CircleFace from '@/components/circle/CircleFace.vue'
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import { getCircleHome, getCircleMaterial, type CircleHomeResult, type CircleMaterialDetail } from '@/api/circles'
import { fetchMaterial, type MaterialFetchResult } from '@/api/material'
import { followCommunityUser, getCommunityUserProfile, unfollowCommunityUser } from '@/api/community'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const circleStore = useCircleStore()

const materialId = ref('')
const material = ref<CircleMaterialDetail | null>(null)
const home = ref<CircleHomeResult | null>(null)
const unread = ref(false)
const alreadyFetched = ref(false)
const loading = ref(true)
const fetching = ref(false)
const followed = ref(false)
const linkVisible = ref(false)
const fetchResult = ref<MaterialFetchResult | null>(null)

const tags = computed(() => {
  const value = material.value
  if (!value) return []
  const list: string[] = []
  if (value.category?.name) list.push(value.category.name)
  list.push(fileTypeLabel.value)
  list.push(value.is_circle_material ? '本圈资料' : value.netdisk_label)
  return list.slice(0, 3)
})

const fileTypeLabel = computed(() => {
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
  return map[material.value?.file_type || ''] || '资料'
})



const canFollow = computed(() => {
  const uploader = material.value?.uploader
  const me = auth.user?.id
  return Boolean(uploader?.id) && uploader?.id !== me
})

onLoad((options) => {
  materialId.value = String((options as Record<string, string> | undefined)?.id || '')
  if (!ensureCircleEntry()) return
  void load()
})

async function load() {
  const circle = circleStore.circle
  if (!circle || !materialId.value) {
    loading.value = false
    return
  }
  const [detail, homeResult] = await Promise.allSettled([
    getCircleMaterial(circle.id, materialId.value, auth.accessToken || null),
    getCircleHome(circle.id, auth.accessToken || null),
  ])
  if (detail.status === 'fulfilled') {
    material.value = detail.value.material
    alreadyFetched.value = detail.value.already_fetched
    void loadFollowState()
  } else {
    material.value = null
    uni.showToast({ title: detail.reason instanceof Error ? detail.reason.message : '资料加载失败', icon: 'none' })
  }
  if (homeResult.status === 'fulfilled') {
    home.value = homeResult.value
    unread.value = Boolean(homeResult.value.announcement_unread)
    circleStore.updateMeta({ member_count: homeResult.value.circle.member_count })
  }
  loading.value = false
}

async function fetchLink() {
  const value = material.value
  if (!value || fetching.value) return
  if (!auth.accessToken) {
    // 携带资料编号回跳，登录后直接回到本页继续获取。
    navigateToLogin(`/pages-circle/material-detail/index?id=${encodeURIComponent(materialId.value)}`)
    return
  }
  fetching.value = true
  try {
    const result = await fetchMaterial(auth.accessToken, value.id)
    fetchResult.value = result
    alreadyFetched.value = true
    value.fetch_count += result.already_owned ? 0 : 1
    linkVisible.value = true
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '获取失败，请稍后重试', icon: 'none' })
  } finally {
    fetching.value = false
  }
}

function copyLink() {
  const url = fetchResult.value?.share_url
  if (!url) { uni.showToast({ title: '暂无可复制内容', icon: 'none' }); return }
  uni.setClipboardData({
    data: url,
    success() {
      uni.showToast({ title: '链接已复制', icon: 'none' })
    },
    fail() {
      uni.showToast({ title: '复制失败，请长按链接手动复制', icon: 'none' })
    },
  })
}

function copyAll() {
  const result = fetchResult.value
  if (!result) { uni.showToast({ title: '暂无可复制内容', icon: 'none' }); return }
  const text = result.extract_code
    ? `${result.share_url} 提取码：${result.extract_code}`
    : result.share_url
  if (!String(text || '').trim()) { uni.showToast({ title: '暂无可复制内容', icon: 'none' }); return }
  uni.setClipboardData({
    data: text,
    success() {
      uni.showToast({ title: '已复制，去网盘打开吧', icon: 'none' })
    },
    fail() {
      uni.showToast({ title: '复制失败，请长按链接手动复制', icon: 'none' })
    },
  })
}

async function loadFollowState() {
  const uploader = material.value?.uploader
  if (!uploader?.id || !canFollow.value || !auth.accessToken) return
  try {
    const profile = await getCommunityUserProfile(uploader.id, auth.accessToken)
    followed.value = Boolean(profile.is_followed)
  } catch {
    // 未开通关注能力时保持未关注态，不阻塞页面
  }
}

async function toggleFollow() {
  const uploader = material.value?.uploader
  if (!uploader?.id || !auth.accessToken) {
    if (!auth.accessToken) navigateToLogin(`/pages-circle/material-detail/index?id=${encodeURIComponent(materialId.value)}`)
    return
  }
  const next = !followed.value
  try {
    if (next) {
      await followCommunityUser(auth.accessToken, uploader.id)
    } else {
      await unfollowCommunityUser(auth.accessToken, uploader.id)
    }
    followed.value = next
    uni.showToast({ title: next ? '已关注分享人' : '已取消关注', icon: 'none' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '操作失败', icon: 'none' })
  }
}

function formatCount(value: number) {
  if (!Number.isFinite(value)) return "—"
  if (value >= 10000) {
    const num = value / 10000
    return `${num >= 10 ? num.toFixed(0) : num.toFixed(1)}万`
  }
  return String(value)
}

function relativeTime(value: string | null) {
  if (!value) return '刚刚分享'
  const time = new Date(value.replace(' ', 'T'))
  if (Number.isNaN(time.getTime())) return '刚刚分享'
  const diff = Date.now() - time.getTime()
  const minutes = Math.floor(diff / 60000)
  if (minutes < 1) return '刚刚分享'
  if (minutes < 60) return `${minutes}分钟前`
  const hours = Math.floor(minutes / 60)
  if (hours < 24) return `${hours}小时前`
  const days = Math.floor(hours / 24)
  if (days < 30) return `${days}天前`
  return `${time.getFullYear()}-${String(time.getMonth() + 1).padStart(2, '0')}-${String(time.getDate()).padStart(2, '0')}`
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

function back() {
  const pages = getCurrentPages()
  if (pages.length > 1) {
    uni.navigateBack()
    return
  }
  uni.reLaunch({ url: '/pages-circle/materials/index' })
}
</script>

<style scoped>
@import "../circle-ui.css";

.md-body {
  position: relative;
  z-index: 1;
  padding: 0 24rpx 16rpx;
  box-sizing: border-box;
}
.md-body .cu-nav { padding: 0; }
.md-body .cu-head { padding: 0 24rpx 0 32rpx; }
.md-body .cu-title { margin-top: 32rpx; }

.md-skeleton { margin-top: 24rpx; }
.md-skel-head { height: 208rpx; border-radius: 30rpx; }
.md-skel-card { height: 520rpx; margin-top: 20rpx; border-radius: 30rpx; }

.md-head-card {
  display: flex;
  margin-top: 24rpx;
  padding: 24rpx 22rpx;
  align-items: center;
  gap: 12rpx;
  border-radius: 30rpx;
  background: #fff;
  box-shadow: 0 12rpx 30rpx rgba(38, 78, 150, .09);
}
.md-head-art { width: 150rpx; height: 146rpx; flex: none; }
.md-head-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 12rpx; }
.md-head-title { color: #0d1b3e; font-size: 42rpx; font-weight: 800; line-height: 1.28; }
.md-head-tags { display: flex; flex-wrap: wrap; gap: 10rpx; }
.md-tag {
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
.md-head-stats { display: flex; align-items: center; gap: 8rpx; }
.md-stat-icon { width: 26rpx; height: 26rpx; }
.md-stat-text { color: #7a89a3; font-size: 23rpx; }
.md-stat-sep { width: 2rpx; height: 20rpx; margin: 0 8rpx; background: #e4ebf7; }

.md-card {
  margin-top: 20rpx;
  padding: 26rpx 24rpx 24rpx;
  border-radius: 30rpx;
  background: #fff;
  box-shadow: 0 12rpx 30rpx rgba(38, 78, 150, .09);
}
.md-uploader { display: flex; align-items: center; gap: 14rpx; }
.md-avatar {
  display: flex;
  width: 72rpx;
  height: 72rpx;
  align-items: center;
  justify-content: center;
  flex: none;
  border-radius: 50%;
  background: linear-gradient(140deg, #ffe6c9, #ffd1a8);
  color: #8a4a17;
  font-size: 30rpx;
  font-weight: 800;
}
.md-uploader-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 4rpx; }
.md-uploader-row { display: flex; align-items: center; gap: 10rpx; }
.md-uploader-name { color: #16233b; font-size: 29rpx; font-weight: 700; }
.md-uploader-role {
  display: inline-flex;
  height: 34rpx;
  padding: 0 10rpx;
  align-items: center;
  border-radius: 8rpx;
  background: #eef4ff;
  color: #3c6ecf;
  font-size: 19rpx;
  font-weight: 700;
}
.md-uploader-time { color: #8b99b0; font-size: 22rpx; }
.md-follow {
  display: flex;
  height: 64rpx;
  padding: 0 30rpx;
  align-items: center;
  flex: none;
  border: 2rpx solid #9db9f6;
  border-radius: 999rpx;
  background: #f4f8ff;
  color: #2f6be0;
  font-size: 24rpx;
  font-weight: 700;
}
.md-follow.done { border-color: #dfe7f4; background: #f4f6fa; color: #8b99b0; }

.md-divider { height: 2rpx; margin: 24rpx 0 22rpx; background: #eff3fb; }

.md-h3 { display: block; color: #0d1b3e; font-size: 33rpx; font-weight: 800; }
.md-h3-info { margin-top: 28rpx; }
.md-desc { display: block; margin-top: 12rpx; color: #354866; font-size: 25rpx; line-height: 1.72; }

.md-rows { display: flex; margin-top: 12rpx; flex-direction: column; }
.md-row { display: flex; padding: 16rpx 0; align-items: center; gap: 12rpx; }
.md-row + .md-row { border-top: 2rpx solid #f3f6fc; }
.md-row-icon { width: 32rpx; height: 32rpx; flex: none; }
.md-row-label { flex: 1; color: #354866; font-size: 25rpx; }
.md-row-value { color: #16233b; font-size: 25rpx; font-weight: 600; }

.md-quota {
  display: flex;
  margin-top: 18rpx;
  padding: 16rpx 18rpx;
  align-items: center;
  gap: 10rpx;
  border-radius: 16rpx;
  background: #f5f8ff;
}
.md-quota-icon { width: 28rpx; height: 28rpx; flex: none; }
.md-quota-text { color: #6c7a95; font-size: 21rpx; line-height: 1.5; }

.md-spacer { height: 130rpx; }

.md-cta {
  position: fixed;
  z-index: 900;
  right: 0;
  bottom: calc(112rpx + env(safe-area-inset-bottom));
  left: 0;
  padding: 16rpx 28rpx;
  background: linear-gradient(180deg, rgba(239, 244, 253, 0) 0%, #eff4fd 46%, #eff4fd 100%);
}
.md-cta-btn {
  display: flex;
  height: 80rpx;
  align-items: center;
  justify-content: center;
  gap: 10rpx;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  box-shadow: 0 14rpx 30rpx rgba(11, 91, 255, .28);
  color: #fff;
  font-size: 29rpx;
  font-weight: 700;
}
.md-cta-btn.busy { opacity: .7; }
.md-cta-icon { width: 32rpx; height: 32rpx; }

.md-empty {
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
.md-empty-title { color: #0d1b3e; font-size: 32rpx; font-weight: 700; }
.md-empty-note { color: #7a89a3; font-size: 25rpx; }
.md-empty-btn {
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

.md-mask {
  position: fixed;
  z-index: 1200;
  top: 0;
  right: 0;
  bottom: 0;
  left: 0;
  display: flex;
  align-items: flex-end;
  background: rgba(12, 22, 44, .42);
}
.md-sheet {
  width: 100%;
  padding: 30rpx 30rpx calc(30rpx + env(safe-area-inset-bottom));
  border-radius: 34rpx 34rpx 0 0;
  background: #fff;
  box-sizing: border-box;
}
.md-sheet-title { display: block; color: #0d1b3e; font-size: 34rpx; font-weight: 800; }
.md-sheet-note { display: block; margin-top: 8rpx; color: #7a89a3; font-size: 23rpx; }
.md-sheet-link {
  margin-top: 20rpx;
  padding: 20rpx;
  border-radius: 20rpx;
  background: #f5f8ff;
}
.md-sheet-link-text { color: #16233b; font-size: 24rpx; word-break: break-all; }
.md-sheet-code { display: flex; margin-top: 14rpx; align-items: center; gap: 12rpx; }
.md-sheet-code-label { color: #7a89a3; font-size: 23rpx; }
.md-sheet-code-value { color: #0b5bff; font-size: 28rpx; font-weight: 800; letter-spacing: 2rpx; }
.md-sheet-actions { display: flex; margin-top: 26rpx; gap: 18rpx; }
.md-sheet-btn {
  display: flex;
  height: 84rpx;
  align-items: center;
  justify-content: center;
  flex: 1;
  border-radius: 999rpx;
  background: #f2f5fa;
  color: #354866;
  font-size: 27rpx;
  font-weight: 700;
}
.md-sheet-btn.primary {
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  color: #fff;
}

@media screen and (min-width: 768px) {
  .md-cta { right: auto; left: 50%; width: 750rpx; transform: translateX(-50%); }
}
</style>
