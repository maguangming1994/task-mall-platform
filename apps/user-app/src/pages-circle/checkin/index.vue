<template>
  <view :style="circleSafeArea" class="cu">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="cu-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="goBack">
          <text>‹</text>
          <text>{{ step === 'success' ? '打卡成功' : '学习打卡' }}</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-nav-actions">
          <view class="cu-bell" @click="openMessages">
            <CircleIcon class="cu-bell-img" name="bell-ink" />
            <view v-if="home?.announcement_unread" class="cu-bell-dot" />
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

      <view v-if="step === 'form'" class="cu-card checkin-card">
        <view class="checkin-head">
          <image class="checkin-art" src="/static/circle-ui/02/cal_checkin.png" mode="aspectFit" />
          <view class="checkin-head-copy">
            <text class="checkin-title">学习打卡</text>
            <text class="checkin-note">记录今日学习，分享你的备考进度！</text>
          </view>
        </view>

        <view v-if="statusError" class="checkin-error" role="alert">{{ statusError }}</view>
        <view class="field-label first">今日学习内容 <text class="req">*</text></view>
        <view class="field-box">
          <textarea
            v-model="content"
            class="field-textarea"
            :maxlength="maxLength"
            placeholder="记录今天的学习内容、复习进度或收获（不少于 10 个字）"
            placeholder-class="field-ph"
          />
          <text class="counter">{{ count }}/{{ maxLength }}</text>
        </view>

        <view class="field-label">添加学习照片 <text class="optional">（可选）</text></view>
        <view class="photo-grid">
          <view v-for="image in images" :key="image.fileId" class="photo-item">
            <image class="photo-img" :src="image.previewUrl" mode="aspectFill" />
            <text class="photo-remove" @click="removeImage(image.fileId)">×</text>
          </view>
          <view v-if="images.length < maxImages" class="photo-add" @click="addImage">
            <CircleIcon class="photo-add-icon" name="camera-muted" />
            <text class="photo-add-text">{{ uploading ? '上传中…' : '添加照片' }}</text>
          </view>
        </view>

        <view class="card-divider" />

        <view class="sync-row">
          <CircleIcon class="sync-icon" name="pen-brand" />
          <view class="sync-copy">
            <text class="sync-title">同步到圈动态</text>
            <text class="sync-note">打卡后将自动发布一条动态到圈子</text>
          </view>
          <view class="switch" :class="{ on: syncToCircle }" @click="syncToCircle = !syncToCircle">
            <view class="switch-knob" />
          </view>
        </view>

        <view class="cu-btn submit-btn" :class="{ disabled: submitting || checking || uploading }" @click="submit">
          {{ checking ? '正在查询打卡状态…' : statusError ? '重新查询打卡状态' : submitting ? '提交中…' : '提交打卡' }}
        </view>
      </view>

      <view v-else class="cu-card success-card">
        <image class="success-art" src="/static/circle-ui/04/success.png" mode="aspectFit" />
        <text class="success-title">打卡成功！</text>
        <text class="success-note">
          <template v-if="success?.reward_points">恭喜你完成学习打卡，获得 <text class="hi">{{ success.reward_points }}</text> 积分！</template>
          <template v-else-if="status?.daily_reward_claimed">今日打卡积分已在其他圈子领取，本次不再重复加分。</template>
          <template v-else>今日学习记录已保存，本次未发放打卡积分。</template>
        </text>
        <view v-if="success?.post_id && success.post_status === 'published'" class="cu-btn success-action" @click="openSyncedPost">查看动态</view>
        <text v-else-if="success?.post_id" class="success-note">{{ success.post_status === 'pending_review' ? '同步动态审核中' : '同步动态暂未公开' }}</text>
        <view class="cu-btn-ghost success-back" @click="backHome">返回首页</view>
      </view>
    </view>
    <CircleTabBar current="tasks" />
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
import {
  getCircleCheckinStatus,
  getCircleHome,
  submitCircleCheckin,
  type CircleCheckinResult,
  type CircleCheckinStatus,
  type CircleHomeResult,
} from '@/api/circles'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { navigateToLogin } from '@/utils/authRedirect'
import { unicodeLength } from '@/utils/textInput'

const auth = useAuthStore()
const circleStore = useCircleStore()

const home = ref<CircleHomeResult | null>(null)
const status = ref<CircleCheckinStatus | null>(null)
const success = ref<CircleCheckinResult | null>(null)
const step = ref<'form' | 'success'>('form')
const content = ref('')
const images = ref<Array<{ fileId: string; previewUrl: string }>>([])
const syncToCircle = ref(true)
const uploading = ref(false)
const submitting = ref(false)
const checking = ref(false)
const statusError = ref('')

function unavailable(error: unknown) {
  return error instanceof ApiError && [404, 405].includes(error.statusCode)
}
const serviceMessage = '当前圈子的学习打卡服务暂不可用，请稍后重新查询。'

const maxLength = computed(() => status.value?.content_max_length ?? 300)
const maxImages = computed(() => status.value?.max_images ?? 9)
const count = computed(() => unicodeLength(content.value.trim()))

onLoad(async () => {
  if (!ensureCircleEntry()) return
  await load()
})

async function load() {
  const circle = circleStore.circle
  if (!circle) return
  if (checking.value) return
  checking.value = true
  const [homeResult, statusResult] = await Promise.allSettled([
    getCircleHome(circle.id, auth.accessToken || null),
    getCircleCheckinStatus(circle.id, auth.accessToken || null),
  ])
  checking.value = false
  if (homeResult.status === 'fulfilled') {
    home.value = homeResult.value
    circleStore.updateMeta({ member_count: homeResult.value.circle.member_count })
  }
  if (statusResult.status === 'fulfilled') {
    statusError.value = ''
    status.value = statusResult.value
    // 今日已打卡：直接展示成功态，避免用户重复提交后才看到报错
    if (statusResult.value.today_checked) {
      showSuccessFromStatus(statusResult.value)
    }
  } else {
    const error = statusResult.reason
    statusError.value = unavailable(error) ? serviceMessage
      : error instanceof Error ? error.message : '暂时无法查询打卡状态，请重试。'
  }
}

function showSuccessFromStatus(value: CircleCheckinStatus) {
  const latest = value.recent?.[0]
  success.value = {
    id: latest?.id ?? '',
    checkin_date: latest?.checkin_date ?? '',
    content: latest?.content ?? '',
    reward_points: latest?.reward_points ?? value.reward_points,
    streak_days: value.streak_days,
    post_id: latest?.synced_post_id ?? null,
    post_status: latest?.synced_post_status ?? null,
  }
  step.value = 'success'
}

async function addImage() {
  if (uploading.value || images.value.length >= maxImages.value) return
  if (!auth.accessToken) {
    navigateToLogin('/pages-circle/checkin/index')
    return
  }
  uploading.value = true
  try {
    const uploaded = await chooseAndUploadPrivateImage(auth.accessToken, 'community')
    images.value.push(uploaded)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '图片上传失败', icon: 'none' })
  } finally {
    uploading.value = false
  }
}

function removeImage(fileId: string) {
  images.value = images.value.filter((item) => item.fileId !== fileId)
}

async function submit() {
  if (submitting.value || checking.value || uploading.value) return
  const circle = circleStore.circle
  if (!circle) return
  if (!auth.accessToken) {
    navigateToLogin('/pages-circle/checkin/index')
    return
  }
  if (statusError.value) {
    await load()
    return
  }
  if (count.value < 10) {
    uni.showToast({ title: '学习内容不少于 10 个字', icon: 'none' })
    return
  }
  submitting.value = true
  try {
    success.value = await submitCircleCheckin(auth.accessToken, circle.id, {
      content: content.value.trim(),
      image_file_ids: images.value.map((item) => item.fileId),
      sync_to_circle: syncToCircle.value,
    })
    step.value = 'success'
  } catch (error) {
    if (error instanceof ApiError && error.code === 'CIRCLE_CHECKIN_DONE') {
      uni.showToast({ title: error.message, icon: 'none' })
      await load()
      return
    }
    if (unavailable(error)) {
      statusError.value = serviceMessage
      return
    }
    uni.showModal({
      title: '打卡未成功',
      content: error instanceof Error ? error.message : '请稍后重试',
      showCancel: false,
      confirmText: '我知道了',
    })
  } finally {
    submitting.value = false
  }
}

function openSyncedPost() {
  const postId = success.value?.post_id
  if (!postId) {
    uni.showToast({ title: '本次打卡未同步到圈动态', icon: 'none' })
    return
  }
  if (success.value?.post_status && success.value.post_status !== 'published') {
    uni.showToast({ title: '动态审核通过后会展示在圈内', icon: 'none' })
    return
  }
  uni.navigateTo({ url: `/pages-circle/post-detail/index?id=${encodeURIComponent(postId)}` })
}

function backHome() {
  uni.reLaunch({ url: '/pages-circle/home/index' })
}

function goBack() {
  uni.navigateBack()
}

function openMembers() {
  uni.navigateTo({ url: '/pages-circle/members/index' })
}

function openMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}

function go(url: string) {
  uni.reLaunch({ url })
}
</script>

<style scoped>
@import "../circle-ui.css";

.checkin-error { margin-top: 24rpx; padding: 20rpx; background: #fff4e2; color: #864014; border-radius: 16rpx; font-size: 26rpx; }
.checkin-card { margin-top: 26rpx; padding: 16rpx 28rpx 26rpx; }
.checkin-head { display: flex; align-items: center; gap: 18rpx; }
.checkin-art { width: 100rpx; height: 76rpx; flex: none; }
.checkin-head-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 8rpx; }
.checkin-title { color: #0d1b3e; font-size: 40rpx; font-weight: 800; }
.checkin-note { color: #5b6a83; font-size: 25rpx; }

.field-label { display: flex; margin-top: 28rpx; align-items: center; color: #0d1b3e; font-size: 32rpx; font-weight: 800; }
.field-label.first { margin-top: 52rpx; }
.req { margin-left: 6rpx; color: #f0453f; font-size: 28rpx; }
.optional { color: #8b99b0; font-size: 23rpx; font-weight: 400; }
.field-box {
  position: relative;
  margin-top: 16rpx;
  padding: 22rpx 24rpx 30rpx;
  border: 2rpx solid #e8eefb;
  border-radius: 22rpx;
  background: #fafcff;
}
.field-textarea { width: 100%; height: 116rpx; color: #16233b; font-size: 27rpx; line-height: 1.6; }
.field-ph { color: #9aa8c0; }
.counter { position: absolute; right: 22rpx; bottom: 14rpx; color: #9aa8c0; font-size: 22rpx; }

.photo-grid { display: flex; flex-wrap: wrap; gap: 16rpx; margin-top: 16rpx; }
.photo-item { position: relative; width: 146rpx; height: 146rpx; }
.photo-img { width: 100%; height: 100%; border-radius: 20rpx; }
.photo-remove {
  position: absolute; top: -8rpx; right: -8rpx; width: 34rpx; height: 34rpx;
  border-radius: 50%; background: rgba(13, 27, 62, .6); color: #fff; font-size: 22rpx; line-height: 34rpx; text-align: center;
}
.photo-add {
  display: flex; width: 146rpx; height: 146rpx; align-items: center; justify-content: center; flex-direction: column;
  gap: 8rpx; border: 2rpx dashed #c9d6ee; border-radius: 20rpx; background: #fafcff;
}
.photo-add-icon { width: 40rpx; height: 40rpx; }
.photo-add-text { color: #8b99b0; font-size: 21rpx; }

.card-divider { height: 2rpx; margin: 36rpx 0 20rpx; background: #eff3fb; }
.sync-row { display: flex; align-items: center; gap: 16rpx; }
.sync-icon { width: 48rpx; height: 48rpx; flex: none; }
.sync-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 6rpx; }
.sync-title { color: #16233b; font-size: 28rpx; font-weight: 700; }
.sync-note { color: #8b99b0; font-size: 22rpx; }
.switch { position: relative; width: 92rpx; height: 54rpx; flex: none; border-radius: 999rpx; background: #dfe6f2; transition: background .18s ease; }
.switch.on { background: #0b5bff; }
.switch-knob { position: absolute; top: 5rpx; left: 5rpx; width: 44rpx; height: 44rpx; border-radius: 50%; background: #fff; box-shadow: 0 2rpx 6rpx rgba(20, 40, 90, .18); transition: transform .18s ease; }
.switch.on .switch-knob { transform: translateX(38rpx); }

.submit-btn { margin-top: 40rpx; height: 80rpx; font-size: 31rpx; }
.submit-btn.disabled { opacity: .7; }

.success-card { display: flex; margin-top: 26rpx; padding: 40rpx 40rpx 36rpx; align-items: center; flex-direction: column; }
.success-art { width: 380rpx; height: 250rpx; }
.success-title { margin-top: 18rpx; color: #0d1b3e; font-size: 48rpx; font-weight: 800; letter-spacing: 1rpx; }
.success-note { margin-top: 16rpx; color: #354866; font-size: 27rpx; }
.success-note .hi { color: #f0862c; font-weight: 800; }
.success-action { width: 100%; margin-top: 40rpx; }
.success-back { width: 100%; height: 84rpx; margin-top: 18rpx; border-radius: 999rpx; font-size: 30rpx; }
</style>
