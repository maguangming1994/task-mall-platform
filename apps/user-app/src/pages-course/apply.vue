<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { applyCourseRole, getMyCourseApplications, type CourseApplication } from '@/api/courses'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course_apply'))
const role = ref<'tutor' | 'class_teacher'>('tutor')
const realName = ref('')
const identityType = ref('校内教师')
const intro = ref('')
const materialsText = ref('')
const submitting = ref(false)
const applications = ref<CourseApplication[]>([])

const identityOptions = computed(() => role.value === 'tutor'
  ? ['校内教师', '优秀学长', '校外讲师']
  : ['辅导员', '教师', '班委', '学长'])

const statusText: Record<string, string> = { pending: '审核中', approved: '已通过', rejected: '已驳回' }

async function loadMine() {
  try {
    const result = await getMyCourseApplications(auth.accessToken as string)
    applications.value = result.items
  } catch {
    applications.value = []
  }
}

function switchRole(value: 'tutor' | 'class_teacher') {
  role.value = value
  identityType.value = value === 'tutor' ? '校内教师' : '辅导员'
}

function pickIdentity() {
  uni.showActionSheet({
    itemList: identityOptions.value,
    success: (res) => { identityType.value = identityOptions.value[res.tapIndex] ?? identityType.value },
  })
}

async function submit() {
  if (!auth.isAuthenticated) return navigateToLogin('/pages-course/apply')
  if (auth.user?.real_name_status !== 'verified') {
    uni.showToast({ title: '请先完成实名认证', icon: 'none' })
    setTimeout(() => uni.navigateTo({ url: '/pages/identity-verification/index' }), 800)
    return
  }
  if (!realName.value.trim()) return uni.showToast({ title: '请填写真实姓名', icon: 'none' })
  const materials = materialsText.value.split('\n').map((item) => item.trim()).filter(Boolean)
  if (!materials.length) return uni.showToast({ title: '请至少填写一项资质材料', icon: 'none' })

  submitting.value = true
  try {
    await applyCourseRole({
      role: role.value,
      real_name: realName.value.trim(),
      identity_type: identityType.value,
      materials,
      intro: intro.value.trim() || undefined,
    }, auth.accessToken as string)
    uni.showToast({ title: '已提交审核', icon: 'success' })
    realName.value = ''
    intro.value = ''
    materialsText.value = ''
    await loadMine()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '提交失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-course/apply')
    return
  }
  await loadMine()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_course_apply" />
    <template v-else>
      <view class="roles">
        <view :class="['role', role === 'tutor' ? 'on' : '']" @click="switchRole('tutor')">
          <text class="role-title">导师</text>
          <text class="role-desc">建课 · 授课 · 答疑</text>
        </view>
        <view :class="['role', role === 'class_teacher' ? 'on' : '']" @click="switchRole('class_teacher')">
          <text class="role-title">班主任</text>
          <text class="role-desc">带班 · 督学 · 批作业</text>
        </view>
      </view>

      <view class="card">
        <view class="field">
          <text class="label">真实姓名</text>
          <input v-model="realName" class="input" placeholder="与实名认证一致" />
        </view>
        <view class="field" @click="pickIdentity">
          <text class="label">身份类型</text>
          <text class="picker">{{ identityType }}</text>
        </view>
        <view class="field column">
          <text class="label">资质材料</text>
          <textarea v-model="materialsText" class="textarea" placeholder="每行一个教师证 / 学生证 / 作品链接，至少 1 项" />
        </view>
        <view class="field column">
          <text class="label">个人简介 / 带班计划</text>
          <textarea v-model="intro" class="textarea" placeholder="不超过 500 字" maxlength="500" />
        </view>
        <view class="btn" :class="{ disabled: submitting }" @click="submit">提交审核</view>
        <text class="tip">审核时效 48 小时，通过后有效期 1 年；需先完成实名认证。</text>
      </view>

      <view v-if="applications.length" class="card">
        <text class="sec-title">申请记录</text>
        <view v-for="item in applications" :key="item.id" class="record">
          <view class="record-main">
            <text class="record-role">{{ item.role === 'tutor' ? '导师认证' : '班主任认证' }}</text>
            <text class="record-meta">{{ item.real_name }} · {{ item.identity_type }}</text>
            <text v-if="item.review_remark" class="record-meta">备注：{{ item.review_remark }}</text>
          </view>
          <text :class="['status', item.status]">{{ statusText[item.status] }}</text>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding: 24rpx 24rpx 60rpx; }
.roles { display: flex; }
.role { flex: 1; margin-right: 18rpx; padding: 24rpx; background: #fff; border: 2rpx solid transparent; border-radius: 18rpx; }
.role:last-child { margin-right: 0; }
.role.on { border-color: var(--green); background: #E7F9EF; }
.role-title { display: block; font-size: 30rpx; font-weight: 800; color: var(--ink); }
.role-desc { display: block; margin-top: 6rpx; font-size: 22rpx; color: var(--muted); }
.card { margin-top: 20rpx; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.field { display: flex; align-items: center; padding: 20rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.field.column { display: block; }
.label { width: 200rpx; font-size: 26rpx; color: var(--ink); font-weight: 600; }
.input { flex: 1; font-size: 26rpx; }
.picker { flex: 1; font-size: 26rpx; color: #42526A; }
.textarea { width: 100%; height: 160rpx; margin-top: 12rpx; font-size: 25rpx; color: #42526A; }
.btn { margin-top: 28rpx; height: 88rpx; line-height: 88rpx; text-align: center; border-radius: 44rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 28rpx; font-weight: 800; }
.btn.disabled { opacity: .6; }
.tip { display: block; margin-top: 16rpx; font-size: 21rpx; color: var(--muted); line-height: 1.6; }
.sec-title { display: block; font-size: 28rpx; font-weight: 800; color: var(--ink); margin-bottom: 16rpx; }
.record { display: flex; align-items: flex-start; padding: 18rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.record-main { flex: 1; }
.record-role { display: block; font-size: 26rpx; font-weight: 700; color: var(--ink); }
.record-meta { display: block; margin-top: 6rpx; font-size: 21rpx; color: var(--muted); }
.status { font-size: 22rpx; font-weight: 700; }
.status.pending { color: #B77B12; }
.status.approved { color: var(--green-deep); }
.status.rejected { color: #F04438; }
</style>
