<template>
  <view class="mine-page bc-page">
    <MineSkyHeader title="银行卡管理" compact />
    <view class="mine-body">
      <view v-if="loading" class="skel-wrap">
        <view class="skel-card tm-skeleton" />
        <view class="skel-card tm-skeleton" />
      </view>

      <RequestFeedback v-else-if="!auth.accessToken" message="登录后查看银行卡" action="去登录" @retry="openLogin" />
      <RequestFeedback v-else-if="consentRequired" message="需先签署钱包相关协议才能查看银行卡" action="去签署" @retry="openConsent" />
      <RequestFeedback v-else-if="failed" :message="failMessage" @retry="load" />
      <template v-else>
        <view v-if="cards.length" class="bc-list">
          <view v-for="c in cards" :key="c.id" class="bc-card">
            <view class="bc-top">
              <view class="bc-logo"><image src="/static/mine/pay-bank.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
              <view class="bc-main">
                <text class="bc-name">{{ c.bank_name }}</text>
                <text class="bc-type">储蓄卡</text>
              </view>
              <text v-if="c.is_default" class="mine-pill">默认</text>
            </view>
            <text class="bc-num">{{ c.card_masked }}</text>
            <view class="bc-foot">
              <text class="bc-holder">{{ c.cardholder_name }}</text>
              <view class="bc-ops">
                <text v-if="!c.is_default" class="bc-op" @click="setDefault(c.id)">设为默认</text>
                <text class="bc-op danger" @click="removeCard(c.id)">解绑</text>
              </view>
            </view>
          </view>
          <button class="mine-btn-primary bc-add" @click="goAdd">+ 添加银行卡</button>
        </view>

        <view v-else class="bc-empty">
          <image class="bc-empty-art" src="/static/mine/account/bank.jpg" mode="aspectFit" />
          <text class="bc-empty-title">暂无绑定银行卡</text>
          <text class="bc-empty-copy">绑定银行卡用于后续资金服务（如提现、交易结算等）</text>
          <button class="mine-btn-primary bc-empty-btn" @click="goAdd">+ 添加银行卡</button>
        </view>
      </template>
    </view>
  </view>
</template>

<script setup lang="ts">
import RequestFeedback from '@/components/RequestFeedback.vue'
import { ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { ApiError } from '@/api/http'
import { navigateToLogin } from '@/utils/authRedirect'
import { useAuthStore } from '@/stores/auth'
import { listBankCards, setDefaultBankCard, deleteBankCard, type BankCard } from '@/api/bank-cards'

const auth = useAuthStore()
const cards = ref<BankCard[]>([])
const failed = ref(false)
const failMessage = ref('银行卡列表加载失败')
const consentRequired = ref(false)
const loading = ref(false)

onShow(() => { load() })

function openLogin() {
  uni.navigateTo({ url: '/pages/login/index' })
}

function openConsent() {
  uni.navigateTo({ url: '/pages/legal-consent/index?scope=wallet&returnUrl=/pages/bank-cards/index' })
}

async function load() {
  // 与订单、收货地址一致：游客直接跳登录页，页内提示只作为返回后的兜底。
  if (!auth.accessToken) { cards.value = []; navigateToLogin('/pages/bank-cards/index'); return }
  if (loading.value) return
  failed.value = false
  consentRequired.value = false
  loading.value = true
  try {
    const res = await listBankCards(auth.accessToken)
    cards.value = res.items
  } catch (error) {
    // 钱包协议门禁要给出可操作入口，其余错误展示后端原因而不是笼统「加载失败」。
    if (error instanceof ApiError && error.code === 'LEGAL_DOCUMENT_CONSENT_REQUIRED') {
      consentRequired.value = true
    } else {
      failed.value = true
      failMessage.value = error instanceof ApiError && error.message ? error.message : '银行卡列表加载失败'
    }
  } finally {
    loading.value = false
  }
}

async function setDefault(id: string) {
  try {
    await setDefaultBankCard(auth.accessToken, id)
    uni.showToast({ title: '已设为默认', icon: 'success' })
    load()
  } catch {
    uni.showToast({ title: '操作失败', icon: 'none' })
  }
}

function removeCard(id: string) {
  uni.showModal({
    title: '解绑银行卡',
    content: '解绑后该卡将不可用于提现，确定解绑吗？',
    success: async (r) => {
      if (!r.confirm) return
      try {
        await deleteBankCard(auth.accessToken, id)
        uni.showToast({ title: '已解绑', icon: 'success' })
        load()
      } catch {
        uni.showToast({ title: '操作失败', icon: 'none' })
      }
    },
  })
}

function goAdd() { uni.navigateTo({ url: '/pages/bank-card-add/index' }) }
</script>

<style scoped>
/* 银行卡管理：蓝天头图 + 白卡卡面列表 / 3D 空状态插画，390 设计稿数值 ×2 = rpx。 */
.bc-page {
  padding-bottom: 60rpx;
}

/* 加载骨架 */
.skel-wrap {
  padding-top: 20rpx;
}

.skel-card {
  height: 240rpx;
  margin-bottom: 20rpx;
  border-radius: 28rpx;
}

/* 卡列表 */
.bc-list {
  padding-top: 20rpx;
}

.bc-card {
  padding: 28rpx;
  border: 1rpx solid #eef2ef;
  border-radius: 28rpx;
  background: #fff;
  box-shadow: 0 2rpx 4rpx rgba(20, 30, 24, .03), 0 14rpx 36rpx rgba(20, 30, 24, .05);
}

.bc-card + .bc-card {
  margin-top: 20rpx;
}

.bc-top {
  display: flex;
  align-items: center;
  gap: 16rpx;
}

.bc-logo {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 68rpx;
  height: 68rpx;
  flex: none;
  border-radius: 20rpx;
  background: linear-gradient(135deg, #19cf78, #0aa957);
  color: #fff;
  font-size: 30rpx;
  font-weight: 800;
}

.bc-logo-txt {
  color: #fff;
  font-size: 30rpx;
  font-weight: 800;
}

.bc-main {
  min-width: 0;
  flex: 1;
}

.bc-name {
  display: block;
  color: #161d18;
  font-size: 28rpx;
  font-weight: 700;
}

.bc-type {
  display: block;
  margin-top: 4rpx;
  color: #9aa3a0;
  font-size: 20rpx;
}

.bc-num {
  display: block;
  margin-top: 24rpx;
  color: #161d18;
  font-size: 40rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: 3rpx;
}

.bc-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  margin-top: 20rpx;
  padding-top: 18rpx;
  border-top: 1rpx solid #f1f4f2;
}

.bc-holder {
  color: #7c8580;
  font-size: 22rpx;
}

.bc-ops {
  display: flex;
  align-items: center;
  gap: 26rpx;
}

.bc-op {
  color: #0aa957;
  font-size: 23rpx;
  font-weight: 600;
}

.bc-op.danger {
  color: #9aa3a0;
  font-weight: 400;
}

.bc-add {
  margin-top: 32rpx;
}

/* 空状态 */
.bc-empty {
  display: flex;
  align-items: center;
  flex-direction: column;
  margin-top: 20rpx;
  padding: 30rpx 40rpx 64rpx;
  border-radius: 28rpx;
  background: #fff;
  box-shadow: 0 2rpx 4rpx rgba(20, 30, 24, .03), 0 14rpx 36rpx rgba(20, 30, 24, .05);
}

.bc-empty-art {
  width: 100%;
  max-width: 570rpx;
  height: 420rpx;
}

.bc-empty-title {
  margin-top: 20rpx;
  color: #161d18;
  font-size: 36rpx;
  font-weight: 800;
}

.bc-empty-copy {
  max-width: 520rpx;
  margin-top: 16rpx;
  color: #7c8580;
  font-size: 24rpx;
  line-height: 1.7;
  text-align: center;
}

.bc-empty-btn {
  width: 470rpx;
  margin-top: 44rpx;
}
</style>
