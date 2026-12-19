<template>
  <view class="mine-page">
    <MineSkyHeader title="全部服务" compact />
    <view class="mine-body">
      <view v-for="group in groups" :key="group.code" class="svc-group">
        <view class="svc-group-head">
          <view class="svc-group-ic"><image class="svc-group-ic-img" :src="group.icon" mode="aspectFit" /></view>
          <text class="svc-group-title">{{ group.title }}</text>
        </view>
        <view class="svc-card">
          <view class="svc-grid">
            <view
              v-for="item in group.items"
              :key="item.code"
              class="svc-item"
              hover-class="svc-item-hover"
              :hover-stay-time="80"
              @click="openService(item)"
            >
              <image class="svc-item-icon" :src="item.iconSrc" @error="failed[item.code] = item.iconSrc" mode="aspectFit" />
              <text class="svc-item-label">{{ item.label }}</text>
            </view>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { listCampusAgentPosts } from '@/api/campusAgent'
import { ApiError } from '@/api/http'
import { computed, reactive, ref } from 'vue'
import { mineArtwork } from '@/constants/mineArtwork'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { filterMineServices, mineServiceGroups, type MineService, type MineServiceContext } from '@/constants/mineServices'
import { useAdminStore } from '@/stores/admin'
import { useAuthStore } from '@/stores/auth'
import { useIconConfigStore } from '@/stores/icons'
import { useModulesStore } from '@/stores/modules'
import { trackAiLab } from '@/utils/aiLabTrack'

const auth = useAuthStore()
const admin = useAdminStore()
const modules = useModulesStore()
const icons = useIconConfigStore()

const isCampusAgent = ref(false)
/** 探测当前用户是否已绑定为校区代理：能访问 /campus-agent/posts 就是代理 */
async function detectCampusAgent() {
  if (!auth.accessToken) { isCampusAgent.value = false; return }
  try {
    await listCampusAgentPosts(auth.accessToken, { page: 1, page_size: 1 })
    isCampusAgent.value = true
  } catch (e) {
    if (e instanceof ApiError && e.code === 'NOT_CAMPUS_AGENT') {
      isCampusAgent.value = false
    } else {
      // 网络错误等临时异常时不隐藏入口，避免代理用户无法进入
      isCampusAgent.value = true
    }
  }
}

const serviceContext = computed<MineServiceContext>(() => ({
  isEnabled: (code) => modules.isEnabled(code),
  isLaunched: (code) => modules.isLaunched(code),
  reviewing: modules.reviewing,
  phoneBound: Boolean(auth.user?.phone_bound),
  loggedIn: Boolean(auth.accessToken),
  campusAgent: isCampusAgent.value,
}))

const groups = computed(() => mineServiceGroups
  .map((group) => ({
    ...group,
    items: filterMineServices(group.items, serviceContext.value).map((item) => ({
      ...item,
      iconSrc: serviceIcon(item),
    })),
  }))
  .filter((group) => group.items.length > 0))

const failed = reactive<Record<string, string>>({})
function serviceIcon(item: MineService) {
  const configured = icons.resolve(item.icon)
  if (configured && configured !== item.icon && configured !== failed[item.code]) return configured
  if (item.code === 'legal' && failed[item.code] === mineArtwork.legal) return '/static/legal/shield.svg'
  return mineArtwork[item.code] || item.icon
}

onShow(() => {
  void detectCampusAgent()
  void modules.ensureReady().then(() => {
    if (auth.accessToken && modules.isLaunched('module_ai_lab')) trackAiLab('entry_exposure', { entry: 'profile', page: 'services' })
  })
  void icons.load()
  // 冷启动直接进入本页时补拉用户信息，手机号等按账号状态的入口才能正确显示
  if (auth.accessToken && !auth.user) void auth.fetchCurrentUser().catch(() => undefined)
})

function openService(item: MineService) {
  if (item.code === 'ai_lab') trackAiLab('entry_click', { entry: 'profile', page: 'services' })
  const url = !admin.isLoggedIn && item.guestUrl ? item.guestUrl : item.url
  if (item.nav === 'reLaunch') {
    uni.reLaunch({ url })
    return
  }
  uni.navigateTo({ url })
}
</script>

<style scoped>
.mine-body { margin-top: -84rpx; padding: 0 18rpx; }
.svc-group {
  margin-bottom: 14rpx;
  padding: 12rpx 14rpx;
  background: #fff;
  border-radius: 26rpx;
  box-shadow: 0 6rpx 18rpx rgba(20, 50, 32, .06);
}
.svc-group-head {
  display: flex;
  align-items: center;
  gap: 10rpx;
  padding: 3rpx 12rpx;
  background: linear-gradient(95deg, #def9e6, #f7fdfa);
  border-radius: 22rpx;
}

.svc-group-ic {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 40rpx;
  height: 40rpx;
  flex: none;
  border-radius: 12rpx;
  background: #e7f9ef;
}

.svc-group-ic-img {
  display: block;
  width: 26rpx;
  height: 26rpx;
}

.svc-group-title {
  color: #161d18;
  font-size: 30rpx;
  font-weight: 800;
  letter-spacing: .5rpx;
}

.svc-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  padding-top: 6rpx;
}

.svc-item {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 3rpx;
  padding: 6rpx 0;
  border-radius: 20rpx;
}

.svc-item-hover {
  background: #f5f8f5;
}

.svc-item-icon {
  display: block;
  width: 92rpx;
  height: 70rpx;
}

.svc-item-label {
  overflow: hidden;
  max-width: 100%;
  color: #161d18;
  font-size: 23rpx;
  line-height: 32rpx;
  text-align: center;
  white-space: normal;
}
</style>
