<template>
  <view class="page">
    <CampusReviewHeader title="任务案件" fallback="/pages/admin/review/index" />
    <view class="tabs">
      <text :class="['tab', { on: tab === 'appeals' }]" @click="switchTab('appeals')">任务申诉</text>
      <text :class="['tab', { on: tab === 'risks' }]" @click="switchTab('risks')">风险案件</text>
    </view>

    <view v-if="loading" class="tip">加载中…</view>

    <template v-else-if="tab === 'appeals'">
      <view v-if="!appeals.length" class="tip">暂无待处理申诉</view>
      <view v-else class="list">
        <view v-for="appeal in appeals" :key="appeal.id" class="case-group" :class="{single:appeals.length === 1}">
          <view class="card">
          <view class="card-head case-heading">
            <text class="title">第 {{ appeal.appeal_no }} 次申诉</text>
            <text class="tag orange">待复核</text>
          </view>
          <text class="meta">提交时间　{{ formatDateTime(appeal.created_at) }}</text>
          <view class="reason">申诉理由</view>
          <text class="meta">{{ appeal.reason }}</text>
          </view>
          <view class="review-note"><text class="panel-title">处理说明</text><textarea maxlength="500" v-model="notes['appeal-'+appeal.id]" placeholder="填写复核依据和处理说明" /></view>
          <view class="actions">
            <button class="act reject" @click="openSheet('appeal-reject', appeal)">驳回申诉</button>
            <button class="act approve" @click="openSheet('appeal-approve', appeal)">支持申诉</button>
          </view>
        </view>
      </view>
    </template>

    <template v-else>
      <view v-if="!risks.length" class="tip">暂无进行中的风险案件</view>
      <view v-else class="list">
        <view v-for="risk in risks" :key="risk.id" class="case-group" :class="{single:risks.length === 1}">
          <view class="card">
          <view class="card-head case-heading">
            <text class="title">{{ risk.source }} · {{ risk.risk_level }}</text>
            <text :class="['tag', risk.overdue ? 'red' : 'orange']">{{ risk.overdue ? '已逾期' : '处理中' }}</text>
          </view>
          <text class="meta">任务 ID：{{ risk.task_id }}</text>
          <text class="meta">奖励{{ risk.reward_frozen ? '已冻结' : '未冻结' }}</text>
          <view class="deadline">回复截止<text class="date">{{ formatDateTime(risk.response_due_at) }}</text></view>
          </view>
          <view class="review-note"><text class="panel-title">处理说明</text><textarea maxlength="500" v-model="notes['risk-'+risk.id]" placeholder="填写风险核查结果与处理依据" /></view>
          <view class="actions">
            <button class="act reject" @click="openSheet('risk-violation', risk)">确认违规</button>
            <button class="act approve" @click="openSheet('risk-clear', risk)">解除风险</button>
          </view>
        </view>
      </view>
    </template>

    <AdminReviewSheet
      v-model:visible="sheetVisible"
      :title="sheetTitle"
      :initial-note="notes[noteKey] || ''"
      :decisions="sheetDecisions"
      :require-note="requireNote"
      :submitting="submitting"
      :note-placeholder="requireNote ? '请填写处理说明（必填）' : '可填写处理说明'"
      @confirm="submit"
    />
  </view>
</template>

<script setup lang="ts">
import CampusReviewHeader from '@/components/CampusReviewHeader.vue'
import { ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { ApiError } from '@/api/http'
import {
  listTaskAppeals, listTaskRiskCases, reviewTaskAppeal, reviewTaskRiskCase,
  type AdminTaskAppeal, type AdminTaskRiskCase,
} from '@/api/admin/task-cases'
import AdminReviewSheet from '@/components/admin/AdminReviewSheet.vue'
import { useAdminGuard } from '@/composables/use-admin-guard'
import { formatDateTime } from '@/utils/dateTime'

type SheetMode = 'appeal-approve' | 'appeal-reject' | 'risk-clear' | 'risk-violation'

const guard = useAdminGuard()
const tab = ref<'appeals' | 'risks'>('appeals')
const loading = ref(true)
const submitting = ref(false)
const appeals = ref<AdminTaskAppeal[]>([])
const risks = ref<AdminTaskRiskCase[]>([])

const notes=ref<Record<string,string>>({})
const noteKey=ref('')
const sheetVisible = ref(false)
const sheetMode = ref<SheetMode>('appeal-approve')
const sheetTitle = ref('')
const requireNote = ref(false)
const activeAppeal = ref<AdminTaskAppeal | null>(null)
const activeRisk = ref<AdminTaskRiskCase | null>(null)
const sheetDecisions = ref<Array<{ key: string; label: string; tone?: 'green' | 'red' | 'orange' | 'blue' | 'purple' }>>([])

onLoad(() => {
  if (!guard.requireSession()) return
  void load()
})

function switchTab(next: 'appeals' | 'risks') {
  if (tab.value === next) return
  tab.value = next
  void load()
}

async function load() {
  loading.value = true
  try {
    if (tab.value === 'appeals') appeals.value = (await listTaskAppeals()).items
    else risks.value = (await listTaskRiskCases()).items
  } catch (error) {
    if (guard.handleAuthError(error)) return
    uni.showToast({ title: error instanceof ApiError ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function openSheet(mode: SheetMode, target: AdminTaskAppeal | AdminTaskRiskCase) {
  sheetMode.value = mode
  if (mode.startsWith('appeal')) {
    activeAppeal.value = target as AdminTaskAppeal
    activeRisk.value = null
  } else {
    activeRisk.value = target as AdminTaskRiskCase
    activeAppeal.value = null
  }

  requireNote.value = mode === 'appeal-reject' || mode === 'risk-violation'
  if (mode === 'appeal-approve') {
    sheetTitle.value = '支持申诉并恢复'
    sheetDecisions.value = [{ key: 'approve', label: '确认支持', tone: 'green' }]
  } else if (mode === 'appeal-reject') {
    sheetTitle.value = '驳回申诉'
    sheetDecisions.value = [{ key: 'reject', label: '确认驳回', tone: 'red' }]
  } else if (mode === 'risk-clear') {
    sheetTitle.value = '解除风险案件'
    sheetDecisions.value = [{ key: 'clear', label: '确认解除', tone: 'green' }]
  } else {
    sheetTitle.value = '确认违规并处置'
    sheetDecisions.value = [{ key: 'confirm_violation', label: '确认违规', tone: 'red' }]
  }
  noteKey.value=(activeAppeal.value?'appeal-':'risk-')+target.id
  sheetVisible.value = true
}

async function submit(payload: { decision: string; note: string }) {
  if (submitting.value) return
  submitting.value = true
  try {
    if (activeAppeal.value) {
      const appeal = activeAppeal.value
      await reviewTaskAppeal(
        appeal.id,
        payload.decision === 'approve' ? 'approve' : 'reject',
        payload.note || (payload.decision === 'approve' ? '申诉理由成立，撤销原处置。' : '申诉理由不成立，维持原处置。'),
      )
      appeals.value = appeals.value.filter((item) => item.id !== appeal.id)
    } else if (activeRisk.value) {
      const risk = activeRisk.value
      if (payload.decision === 'clear') {
        await reviewTaskRiskCase(risk.id, 'clear', ['restore'], payload.note || '人工核查未发现违规')
      } else {
        await reviewTaskRiskCase(
          risk.id,
          'confirm_violation',
          ['stop_claiming', 'freeze_reward'],
          payload.note,
        )
      }
      risks.value = risks.value.filter((item) => item.id !== risk.id)
    }

    delete notes.value[noteKey.value]
    sheetVisible.value = false
    uni.showToast({ title: '处理成功', icon: 'success' })
  } catch (error) {
    if (guard.handleAuthError(error)) return
    uni.showToast({ title: error instanceof ApiError ? error.message : '提交失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}
</script>

<style scoped>
.page{min-height:100vh;background:#F4F6F4;padding:0;box-sizing:border-box}
.tabs{display:flex;gap:16rpx;margin-bottom:20rpx}
.tab{flex:1;padding:20rpx 0;border-radius:18rpx;background:#fff;color:#767C85;font-size:26rpx;text-align:center;border:2rpx solid transparent}
.tab.on{background:#E7F9EF;border-color:#08A152;color:#087A43;font-weight:700}
.tip{padding:120rpx 0;color:#AEB3BB;font-size:26rpx;text-align:center}
.card{margin-bottom:20rpx;padding:28rpx;border-radius:28rpx;background:#fff}
.card-head{display:flex;align-items:center;justify-content:space-between;gap:20rpx;margin-bottom:14rpx}
.title{flex:1;color:#191B1F;font-size:30rpx;font-weight:700}
.tag{flex:none;padding:6rpx 16rpx;border-radius:999rpx;font-size:20rpx;background:#FFF2E5;color:#B74A05}
.tag.red{background:#FFECEA;color:#C0261D}
.meta{display:block;margin-top:8rpx;color:#767C85;font-size:24rpx;line-height:1.6}
.actions{display:flex;gap:16rpx;margin-top:22rpx}
.act{flex:1;height:72rpx;border-radius:36rpx;font-size:26rpx;font-weight:700;line-height:72rpx}
.act.approve{background:linear-gradient(135deg,#12D978,#08A152);color:#fff}
.act.reject{background:#FFECEA;color:#C0261D}
.act::after{border:0}
</style>
<style scoped>
.page{background:linear-gradient(180deg,#d9f6ed 0,#f4f8f6 350rpx);min-height:100vh;box-sizing:border-box;color:#162d23}
.page .tabs{background:#fff;border:0;border-radius:28rpx;box-shadow:0 6rpx 20rpx #16523409;margin:20rpx 24rpx;overflow:hidden}
.page .tabs .active,.page .tabs .on,.page .due,.page .ok{color:#00884c;border-color:#00af63}
.page .card,.page .panel{background:#fff;border:0;border-radius:28rpx;box-shadow:0 6rpx 20rpx #16523409;padding:32rpx;overflow-wrap:anywhere}
.page .title,.page .panel-title{font-weight:700;color:#172c22}
.page .card-head,.page .panel-title{border-left:6rpx solid #00b36b;padding-left:16rpx}
.page .meta,.page .line,.page .sub-no{line-height:1.75;color:#566b61}
.page .btn.primary,.page .act.approve,.page .toggle-ok{background:linear-gradient(120deg,#00bc70,#009d58);color:white;border-radius:50rpx}
.page .act.reject{border-radius:48rpx;color:#bd4317;background:#fff2ec}
.page .card-foot,.page .actions{border-top:1px solid #eef2ef;padding-top:22rpx;margin-top:24rpx}
.queue-info{display:flex;justify-content:space-between;margin:30rpx;font-weight:600}
.queue-info text:last-child{color:#00884c}
</style>
<style scoped src="../review-layout.css"></style>
<style scoped>
.review-note{padding:28rpx 0 10rpx;margin-top:22rpx;border-top:1px solid #edf1ee;font-weight:600}
.review-note textarea{display:block;background:#f6f8f7;font-weight:400;font-size:26rpx;border-radius:18rpx;padding:24rpx;width:100%;height:180rpx;box-sizing:border-box;margin-top:18rpx}
.page .actions .act{min-height:84rpx;flex:1;border-radius:50rpx}
.reason,.deadline{border-top:1px solid #edf1ee;margin-top:28rpx;padding-top:26rpx;font-weight:600;font-size:28rpx}
.date{display:block;margin-top:18rpx;color:#e35e2a}
.case-group{margin-bottom:40rpx}
.case-group.single{display:flex;flex-direction:column;min-height:calc(100vh - 300rpx);margin-bottom:0}
.case-group .actions{margin-top:auto;padding:24rpx 0 calc(12rpx + env(safe-area-inset-bottom))}
.review-note textarea{height:224rpx}
</style>