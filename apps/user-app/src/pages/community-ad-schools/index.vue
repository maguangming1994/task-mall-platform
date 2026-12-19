<template>
  <view class="page">
    <view class="search-bar">
      <text class="search-icon">⌕</text>
      <input v-model="keyword" confirm-type="search" placeholder="搜索学校名称、城市或地区" @confirm="loadCampuses" />
      <text v-if="keyword" class="search-clear" @click="clearKeyword">清除</text>
    </view>

    <scroll-view class="province-bar" scroll-x :show-scrollbar="false">
      <view class="province-track">
        <view :class="['province-chip', { active: !province }]" @click="selectProvince('')">全部</view>
        <view v-for="item in PROVINCE_OPTIONS" :key="item" :class="['province-chip', { active: province === item }]" @click="selectProvince(item)">{{ shortProvinceName(item) }}</view>
      </view>
    </scroll-view>

    <view class="list-head">
      <text>选择投放学校</text>
      <text class="list-hint">可多选，选中后可设置每所学校的投放天数</text>
    </view>

    <view v-if="loading || loadingPackages" class="state-card">学校加载中…</view>
    <view v-else-if="error" class="state-card error-card">
      <text>{{ error }}</text>
      <text class="retry" @click="retryFailed">重新加载</text>
    </view>
    <view v-else-if="!campuses.length" class="state-card">没有找到匹配的学校，换个关键词试试。</view>
    <view v-else class="school-list">
      <view v-for="campus in campuses" :key="campus.id" :class="['school-row', { selected: isSelected(campus.id) }]" @click="toggleCampus(campus)">
        <view class="emblem">
          <image v-if="campus.emblem_url" :src="resolveApiAssetUrl(campus.emblem_url)" mode="aspectFit" />
          <text v-else>{{ campusInitial(campus.name) }}</text>
        </view>
        <view class="school-main">
          <text class="school-name">{{ campus.name }}</text>
          <text class="school-loc">{{ [campus.city, campus.province].filter(Boolean).join(' · ') || '—' }}</text>
          <view v-if="isSelected(campus.id)" class="days-row" @click.stop>
            <text
              v-for="item in packages"
              :key="item.days"
              :class="['day-chip', { on: selectedDays(campus.id) === item.days }]"
              @click="setDays(campus, item)"
            >{{ item.days }}天 ¥{{ formatYuan(item.price_cents) }}</text>
          </view>
        </view>
        <view :class="['check-box', { on: isSelected(campus.id) }]">{{ isSelected(campus.id) ? '✓' : '' }}</view>
      </view>
    </view>

    <view class="bottom-bar">
      <view class="bottom-copy">
        <text class="bottom-count">已选 {{ selectedSchools.length }} 所学校</text>
        <text class="bottom-total">合计 ¥{{ formatYuan(totalAmount) }}</text>
      </view>
      <button class="confirm-btn" :disabled="!selectedSchools.length || !packages.length" @click="confirm">确定</button>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { onLoad } from '@dcloudio/uni-app'
import { listCampuses, type Campus } from '@/api/campuses'
import { listCommunityAdPackages, type CommunityAdPackageItem } from '@/api/community-promotion'
import { resolveApiAssetUrl } from '@/api/http'
import {
  formatYuan,
  readSelectedAdSchools,
  resolveCampusKey,
  writeSelectedAdSchools,
  type SelectedAdSchool,
} from '@/utils/communityPromotion'
import { PROVINCE_OPTIONS, shortProvinceName } from '@/utils/regions'

const auth = useAuthStore()
const keyword = ref('')
const province = ref('')
const campuses = ref<Campus[]>([])
const packages = ref<CommunityAdPackageItem[]>([])
const selectedMap = ref<Record<string, SelectedAdSchool>>({})
const loading = ref(false)
const campusError = ref('')
const packageError = ref('')
const loadingPackages = ref(false)
const error = computed(() => packageError.value || campusError.value)

const selectedSchools = computed(() => Object.values(selectedMap.value))
const totalAmount = computed(() => selectedSchools.value.reduce((sum, school) => sum + priceOfDays(school.days), 0))

onLoad(async () => {
  restoreSelection()
  await Promise.all([loadPackages(), loadCampuses()])
})

function restoreSelection() {
  const stored = readSelectedAdSchools()
  if (!stored.length) return
  const map: Record<string, SelectedAdSchool> = {}
  for (const school of stored) map[school.id] = school
  selectedMap.value = map
}

function retryFailed() {
  if (packageError.value) void loadPackages()
  if (campusError.value) void loadCampuses()
}

async function loadPackages() {
  loadingPackages.value = true
  packageError.value = ''
  try {
    const result = await listCommunityAdPackages(auth.accessToken, 'community_ad')
    packages.value = result.items
  } catch (err) {
    packageError.value = errorMessage(err)
  } finally {
    loadingPackages.value = false
  }
}

async function loadCampuses() {
  loading.value = true
  campusError.value = ''
  try {
    const result = await listCampuses({ keyword: keyword.value.trim() || undefined, province: province.value || undefined, limit: 50 })
    campuses.value = result.items
  } catch (err) {
    campusError.value = errorMessage(err)
  } finally {
    loading.value = false
  }
}

function selectProvince(value: string) {
  if (province.value === value) return
  province.value = value
  void loadCampuses()
}

function clearKeyword() {
  keyword.value = ''
  void loadCampuses()
}

function isSelected(campusId: string) {
  return Boolean(selectedMap.value[campusId])
}

function selectedDays(campusId: string) {
  return selectedMap.value[campusId]?.days || 0
}

function toggleCampus(campus: Campus) {
  if (selectedMap.value[campus.id]) {
    const next = { ...selectedMap.value }
    delete next[campus.id]
    selectedMap.value = next
    return
  }
  const first = packages.value[0]
  if (!first) {
    uni.showToast({ title: '投放套餐加载中，请稍后重试', icon: 'none' })
    return
  }
  selectedMap.value = {
    ...selectedMap.value,
    [campus.id]: {
      id: campus.id,
      name: campus.name,
      city: campus.city,
      campusId: resolveCampusKey(campus),
      days: first.days,
    },
  }
}

function setDays(campus: Campus, item: CommunityAdPackageItem) {
  const current = selectedMap.value[campus.id]
  if (!current) return
  selectedMap.value = { ...selectedMap.value, [campus.id]: { ...current, days: item.days } }
}

function priceOfDays(days: number) {
  return packages.value.find(item => item.days === days)?.price_cents || 0
}

function campusInitial(name: string) {
  return (name || '校').trim().slice(0, 1)
}

function confirm() {
  if (!selectedSchools.value.length) {
    uni.showToast({ title: '请至少选择一所学校', icon: 'none' })
    return
  }
  writeSelectedAdSchools(selectedSchools.value)
  uni.navigateBack()
}

function errorMessage(err: unknown) {
  return err instanceof Error ? err.message : '操作失败，请稍后重试。'
}
</script>

<style scoped>
.page{min-height:100vh;padding:20rpx 24rpx 180rpx;box-sizing:border-box;background:#F4F6F4;color:#191B1F}
.search-bar{display:flex;align-items:center;gap:12rpx;padding:10rpx 20rpx;border-radius:999rpx;background:#fff;box-shadow:0 8rpx 22rpx rgba(23,26,23,.05)}
.search-icon{color:#08A152;font-size:18px;font-weight:800}
.search-bar input{height:64rpx;flex:1;font-size:14px}
.search-clear{flex:none;color:#08A152;font-size:12px;font-weight:700}
.province-bar{margin:16rpx -24rpx 0;padding:0 24rpx;white-space:nowrap}
.province-track{display:inline-flex;align-items:center;gap:10rpx;padding-right:28rpx}
.province-chip{padding:12rpx 24rpx;border-radius:999rpx;background:#fff;color:#767C85;font-size:12px;font-weight:700}
.province-chip.active{background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-weight:800;box-shadow:0 8rpx 18rpx rgba(11,191,99,.22)}
.list-head{display:flex;align-items:baseline;justify-content:space-between;gap:16rpx;margin:26rpx 2rpx 8rpx}
.list-head>text:first-child{color:#191B1F;font-size:16px;font-weight:900}
.list-hint{color:#AEB3BB;font-size:10px}
.school-list{padding-bottom:20rpx}
.school-row{display:flex;align-items:flex-start;gap:16rpx;margin-top:12rpx;padding:22rpx;border:2rpx solid transparent;border-radius:22rpx;background:#fff;box-shadow:0 8rpx 22rpx rgba(23,26,23,.04)}
.school-row.selected{border-color:#0BBF63;background:#F7FCF9}
.emblem{display:flex;align-items:center;justify-content:center;width:76rpx;height:76rpx;flex:none;overflow:hidden;border-radius:20rpx;background:#E7F9EF;color:#08A152;font-size:16px;font-weight:900}
.emblem image{width:100%;height:100%}
.school-main{min-width:0;flex:1}
.school-name{display:block;overflow:hidden;color:#191B1F;font-size:14px;font-weight:800;text-overflow:ellipsis;white-space:nowrap}
.school-loc{display:block;margin-top:4rpx;color:#AEB3BB;font-size:10px}
.days-row{display:flex;flex-wrap:wrap;gap:8rpx;margin-top:12rpx}
.day-chip{padding:8rpx 14rpx;border-radius:999rpx;background:#F2F4F3;color:#767C85;font-size:10px;font-weight:700}
.day-chip.on{background:#E7F9EF;color:#08A152;box-shadow:inset 0 0 0 2rpx #0BBF63}
.check-box{display:flex;align-items:center;justify-content:center;width:42rpx;height:42rpx;flex:none;margin-top:4rpx;border:2rpx solid #D7DBD8;border-radius:50%;color:#fff;font-size:12px;font-weight:900}
.check-box.on{border-color:#0BBF63;background:#0BBF63}
.state-card{margin-top:20rpx;padding:50rpx 24rpx;border-radius:22rpx;background:#fff;color:#767C85;font-size:13px;text-align:center}
.error-card{color:#FF3B30}
.retry{display:block;margin-top:12rpx;color:#08A152;font-weight:800}
.bottom-bar{position:fixed;z-index:900;right:0;bottom:0;left:0;display:flex;align-items:center;gap:20rpx;padding:16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));border-top:1rpx solid #EDEFEF;background:#fff;box-shadow:0 -8rpx 24rpx rgba(23,26,23,.05)}
.bottom-copy{min-width:0;flex:1}
.bottom-copy text{display:block}
.bottom-count{color:#191B1F;font-size:13px;font-weight:800}
.bottom-total{margin-top:3rpx;color:#F2620A;font-size:12px;font-weight:800}
.confirm-btn{width:240rpx;height:80rpx;flex:none;margin:0;padding:0;border:0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:15px;font-weight:800;line-height:80rpx;box-shadow:0 12rpx 26rpx rgba(11,191,99,.28)}
.confirm-btn::after{border:0}
.confirm-btn[disabled]{opacity:.45;box-shadow:none}
</style>
