<template>
  <view class="page">
    <view class="section">
      <view class="field">
        <text class="field-label">取件点</text>
        <input v-model="form.pickup_site" class="field-input" placeholder="如：菜鸟驿站（东门）" maxlength="100" />
      </view>
      <view class="field">
        <text class="field-label">取件码</text>
        <input v-model="form.pickup_code" class="field-input" placeholder="如：8-2-3021" maxlength="64" />
      </view>
      <view class="field">
        <text class="field-label">包裹描述</text>
        <input v-model="form.package_info" class="field-input" placeholder="如：纸箱小件、易碎" maxlength="200" />
      </view>
      <view class="field">
        <text class="field-label">包裹件数</text>
        <input v-model="packageCountText" class="field-input" type="number" placeholder="1" />
      </view>
    </view>

    <view class="section">
      <CampusAddressPicker v-if="campusConfig?.requires_node" v-model="form.campus_address_node_id" :config="campusConfig" @change="onAddressNode" />
      <view v-if="!specificAddress" class="field">
        <text class="field-label">送达楼栋</text>
        <input v-model="form.deliver_building" class="field-input" placeholder="如：学生公寓 3 号楼" maxlength="100" />
      </view>
      <view class="field">
        <text class="field-label">详细地址</text>
        <input v-model="form.deliver_address" class="field-input" placeholder="如：3-412 门口" maxlength="200" />
      </view>
      <view class="field">
        <text class="field-label">联系人</text>
        <input v-model="form.contact_name" class="field-input" placeholder="收件人姓名" maxlength="50" />
      </view>
      <view class="field">
        <text class="field-label">联系电话</text>
        <input v-model="form.contact_phone" class="field-input" type="number" placeholder="11 位手机号" maxlength="11" />
      </view>
    </view>

    <view class="section">
      <view class="field">
        <text class="field-label">期望送达</text>
        <view class="field-input field-pickers">
          <picker mode="date" :value="expectedDate" @change="onExpectedDate">
            <text :class="expectedDate ? 'picker-value' : 'picker-placeholder'">{{ expectedDate || '选择日期' }}</text>
          </picker>
          <picker mode="time" :value="expectedTime" @change="onExpectedTime">
            <text :class="expectedTime ? 'picker-value' : 'picker-placeholder'">{{ expectedTime || '选择时间' }}</text>
          </picker>
        </view>
      </view>
      <view v-if="!specificRunnerFee" class="field">
        <text class="field-label">跑腿费（元）</text>
        <input v-model="rewardText" class="field-input" type="digit" placeholder="1 ~ 100" />
      </view>
      <view v-else class="field"><text class="field-label">跑腿费</text><text class="configured-fee">{{ feeText(selectedAddressNode?.runner_fee_cents) }}</text></view>
      <view v-if="specificDeliveryFee" class="field"><text class="field-label">配送费</text><text class="configured-fee">{{ feeText(selectedAddressNode?.delivery_fee_cents) }}</text></view>
      <view class="field total-field"><text class="field-label">应付合计</text><text class="configured-fee">¥{{ (totalFeeCents / 100).toFixed(2) }}</text></view>
      <view class="field">
        <text class="field-label">备注</text>
        <input v-model="form.remark" class="field-input" placeholder="选填，如：轻拿轻放" maxlength="300" />
      </view>
    </view>

    <view class="tip">提交后需完成支付，跑腿才会看到并接单；支付成功会自动打印取件小票。</view>
    <button class="submit" :loading="submitting" :disabled="submitting" @tap="submit">提交并去支付</button>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { createExpressPickupOrder, type CreateExpressPickupInput } from '@/api/express-pickup'
import { getCampusAddressConfig, type CampusAddressConfig, type CampusAddressNode } from '@/api/campus-address'
import CampusAddressPicker from '@/components/CampusAddressPicker.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const submitting = ref(false)
const packageCountText = ref('1')
const rewardText = ref('5')
const form = ref<CreateExpressPickupInput>({
  pickup_site: '',
  pickup_code: '',
  package_info: '',
  package_count: 1,
  deliver_building: '',
  deliver_address: '',
  campus_address_node_id: null,
  contact_name: '',
  contact_phone: '',
  reward_cents: 500,
  expected_at: '',
  remark: '',
})

const campusConfig = ref<CampusAddressConfig | null>(null)
const specificAddress = computed(() => campusConfig.value?.settings.address_mode === 'specific')
const specificRunnerFee = computed(() => campusConfig.value?.settings.runner_fee_mode === 'specific')
const specificDeliveryFee = computed(() => campusConfig.value?.settings.delivery_fee_mode === 'specific')
const selectedAddressNode = computed(() => {
  const roots = campusConfig.value?.nodes ?? []
  for (const root of roots) {
    if (root.id === form.value.campus_address_node_id) return root
    const point = root.children?.find((node) => node.id === form.value.campus_address_node_id)
    if (point) return point
  }
  return null
})
const totalFeeCents = computed(() => {
  const runner = specificRunnerFee.value ? selectedAddressNode.value?.runner_fee_cents ?? 0 : Math.round(Number(rewardText.value) * 100) || 0
  const delivery = specificDeliveryFee.value ? selectedAddressNode.value?.delivery_fee_cents ?? 0 : 0
  return runner + delivery
})

onShow(async () => {
  if (!auth.accessToken) return
  try { campusConfig.value = await getCampusAddressConfig(auth.accessToken) }
  catch (error) { toast(error instanceof Error ? error.message : '校区地址配置加载失败') }
})

function onAddressNode(node: CampusAddressNode) {
  form.value.campus_address_node_id = node.id
  form.value.deliver_building = node.level === 3 ? node.path[node.path.length - 2] || node.name : node.name
  if (specificRunnerFee.value && node.runner_fee_cents !== null) rewardText.value = (node.runner_fee_cents / 100).toFixed(2)
}
function feeText(cents: number | null | undefined) { return cents === null || cents === undefined ? '待配置' : `¥${(cents / 100).toFixed(2)}` }

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const expectedDate = ref('')
const expectedTime = ref('')

const syncExpectedAt = () => {
  form.value.expected_at = expectedDate.value && expectedTime.value
    ? `${expectedDate.value} ${expectedTime.value}:00`
    : null
}

const onExpectedDate = (event: { detail: { value: string } }) => {
  expectedDate.value = event.detail.value
  if (!expectedTime.value) expectedTime.value = '18:00'
  syncExpectedAt()
}

const onExpectedTime = (event: { detail: { value: string } }) => {
  expectedTime.value = event.detail.value
  syncExpectedAt()
}

const submit = async () => {
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  const data = form.value
  if (!data.pickup_site.trim() || !data.pickup_code.trim()) return toast('请填写取件点与取件码')
  if ((!specificAddress.value && !data.deliver_building.trim()) || !data.deliver_address.trim()) return toast('请填写送达地址')
  if (campusConfig.value?.requires_node && !data.campus_address_node_id) return toast('请选择校区楼栋或点位')
  if (specificDeliveryFee.value && selectedAddressNode.value?.delivery_fee_cents === null) return toast('当前地址尚未配置配送费')
  if (specificRunnerFee.value && selectedAddressNode.value?.runner_fee_cents === null) return toast('当前地址尚未配置跑腿费')
  if (!data.contact_name.trim()) return toast('请填写联系人')
  if (!/^1[3-9]\d{9}$/.test(data.contact_phone)) return toast('请填写正确的手机号')
  const reward = specificRunnerFee.value ? selectedAddressNode.value?.runner_fee_cents ?? 0 : Math.round(Number(rewardText.value) * 100)
  if (!specificRunnerFee.value && (!Number.isFinite(reward) || reward < 100 || reward > 10000)) return toast('跑腿费需在 1 ~ 100 元之间')

  submitting.value = true
  try {
    const order = await createExpressPickupOrder(auth.accessToken, {
      ...data,
      package_count: Math.max(1, Math.min(20, Number(packageCountText.value) || 1)),
      reward_cents: reward,
      expected_at: data.expected_at || null,
      remark: data.remark?.trim() || undefined,
    })
    uni.redirectTo({ url: `/pages-express/detail?id=${order.id}&autopay=1` })
  } catch (error) {
    toast(error instanceof Error ? error.message : '提交失败')
  } finally {
    submitting.value = false
  }
}
</script>

<style scoped>
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.section { background: #fff; border-radius: 20rpx; padding: 8rpx 24rpx; margin-bottom: 16rpx; }
.field { display: flex; align-items: center; padding: 24rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.field:last-child { border-bottom: none; }
.field-label { width: 180rpx; font-size: 26rpx; color: #374151; }
.field-input { flex: 1; font-size: 26rpx; color: #111827; }
.field-pickers { display: flex; gap: 24rpx; }
.picker-value { font-size: 26rpx; color: #111827; }
.configured-fee { flex: 1; text-align: right; color: #f2620a; font-size: 28rpx; font-weight: 700; }
.total-field { background: #fffaf3; }
.picker-placeholder { font-size: 26rpx; color: #9ca3af; }
.tip { font-size: 22rpx; color: #9ca3af; line-height: 1.6; padding: 8rpx 8rpx 24rpx; }
.submit { background: #2f6bff; color: #fff; border-radius: 999rpx; font-size: 30rpx; }
</style>
