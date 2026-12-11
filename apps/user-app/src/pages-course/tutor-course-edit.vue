<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { resolveApiAssetUrl } from '@/api/http'
import {
  createTutorCourse,
  getCourseMeta,
  getTutorCourse,
  saveTutorOutline,
  submitTutorCourse,
  updateTutorCourse,
  uploadTutorCourseMedia,
  type CourseMeta,
  type CourseType,
  type CourseAccessType,
} from '@/api/courses'

interface LessonDraft {
  type: 'video' | 'article' | 'quiz'
  title: string
  media_url: string
  duration_seconds: number
  content: string
  is_trial: boolean
  quizText: string
  uploading: boolean
}
interface ChapterDraft { title: string; lessons: LessonDraft[] }

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course_tutor'))
const courseId = ref('')
const meta = ref<CourseMeta | null>(null)
const loading = ref(false)
const saving = ref(false)
const coverUploading = ref(false)
const form = reactive({
  title: '',
  subtitle: '',
  cover: '',
  intro: '',
  category_id: '',
  categoryName: '',
  type: 'video' as CourseType,
  access_type: 'free' as CourseAccessType,
  access_rules: [] as string[],
  sale_type: 'free',
  priceYuan: '0',
  originalPriceYuan: '0',
  points: 0,
  visible_scope: 'campus',
})
const chapters = ref<ChapterDraft[]>([])

const typeLabel = computed(() => (form.type === 'column' ? '图文专栏' : '录播课'))
const accessLabel = computed(() => ({ free: '免费课程', paid: '收费课程', permission: '权限课程' }[form.access_type] ?? '免费课程'))
const saleLabel = computed(() => ({ free: '免费', points: '积分', cash: '付费' }[form.sale_type] ?? '免费'))
const scopeLabel = computed(() => (form.visible_scope === 'all' ? '允许跨校区售卖' : '仅本校可见'))
const accessRuleOptions = computed(() => meta.value?.access_rules ?? [])

function addChapter() {
  chapters.value.push({ title: `第 ${chapters.value.length + 1} 章`, lessons: [] })
}

function removeChapter(index: number) {
  chapters.value.splice(index, 1)
}

function addLesson(chapter: ChapterDraft) {
  chapter.lessons.push({
    type: 'video',
    title: '新课时',
    media_url: '',
    duration_seconds: 0,
    content: '',
    is_trial: false,
    quizText: '[]',
    uploading: false,
  })
}

function removeLesson(chapter: ChapterDraft, index: number) {
  chapter.lessons.splice(index, 1)
}

function setLessonType(lesson: LessonDraft, index: number) {
  lesson.type = (['video', 'article', 'quiz'][index] as LessonDraft['type']) ?? 'video'
}

function showUploadError(error: unknown) {
  uni.showToast({ title: error instanceof Error ? error.message : '上传失败', icon: 'none' })
}

function pickAndUploadCover() {
  if (!auth.isAuthenticated) return navigateToLogin('/pages-course/tutor-course-edit')
  if (coverUploading.value) return
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    success: async (selected) => {
      const path = selected.tempFilePaths[0]
      if (!path) return
      coverUploading.value = true
      try {
        const asset = await uploadTutorCourseMedia(auth.accessToken as string, path)
        form.cover = asset.url
        uni.showToast({ title: '封面已上传', icon: 'success' })
      } catch (error) {
        showUploadError(error)
      } finally {
        coverUploading.value = false
      }
    },
    fail: (error) => {
      if (!/cancel/i.test(error.errMsg || '')) showUploadError(new Error(error.errMsg || '选择图片失败'))
    },
  })
}

function pickAndUploadLessonVideo(lesson: LessonDraft) {
  if (!auth.isAuthenticated) return navigateToLogin('/pages-course/tutor-course-edit')
  if (lesson.uploading) return
  uni.chooseVideo({
    sourceType: ['album', 'camera'],
    compressed: true,
    extension: ['mp4', 'mov', 'webm'],
    success: async (selected) => {
      if (selected.size > 100 * 1024 * 1024) {
        uni.showToast({ title: '视频不能超过 100MB', icon: 'none' })
        return
      }
      lesson.uploading = true
      try {
        const asset = await uploadTutorCourseMedia(auth.accessToken as string, selected.tempFilePath)
        lesson.media_url = asset.url
        if (!lesson.duration_seconds && selected.duration) lesson.duration_seconds = Math.round(selected.duration)
        uni.showToast({ title: '视频已上传', icon: 'success' })
      } catch (error) {
        showUploadError(error)
      } finally {
        lesson.uploading = false
      }
    },
    fail: (error) => {
      if (!/cancel/i.test(error.errMsg || '')) showUploadError(new Error(error.errMsg || '选择视频失败'))
    },
  })
}

function pickType() {
  uni.showActionSheet({
    itemList: ['录播课', '图文专栏'],
    success: (res) => { form.type = res.tapIndex === 1 ? 'column' : 'video' },
  })
}

function pickSale() {
  uni.showActionSheet({
    itemList: ['免费', '积分', '付费'],
    success: (res) => { form.sale_type = ['free', 'points', 'cash'][res.tapIndex] ?? 'free' },
  })
}

function pickAccess() {
  uni.showActionSheet({
    itemList: ['免费课程', '收费课程', '权限课程'],
    success: (res) => {
      form.access_type = (['free', 'paid', 'permission'][res.tapIndex] as CourseAccessType) ?? 'free'
      if (form.access_type === 'paid' && form.sale_type === 'free') form.sale_type = 'cash'
      if (form.access_type !== 'permission') form.access_rules = []
    },
  })
}

function toggleRule(rule: string) {
  const index = form.access_rules.indexOf(rule)
  if (index >= 0) {
    form.access_rules.splice(index, 1)
  } else {
    form.access_rules.push(rule)
  }
}

function pickScope() {
  const items = ['仅本校可见']
  if (meta.value?.cross_campus_enabled !== false) items.push('允许跨校区售卖')
  uni.showActionSheet({
    itemList: items,
    success: (res) => { form.visible_scope = res.tapIndex === 1 ? 'all' : 'campus' },
  })
}

function pickCategory() {
  const categories = meta.value?.categories ?? []
  const items = ['不分类', ...categories.map((item) => item.name)]
  uni.showActionSheet({
    itemList: items,
    success: (res) => {
      if (res.tapIndex === 0) {
        form.category_id = ''
        form.categoryName = ''
        return
      }
      const category = categories[res.tapIndex - 1]
      form.category_id = category?.id ?? ''
      form.categoryName = category?.name ?? ''
    },
  })
}

function basicPayload() {
  return {
    title: form.title.trim(),
    subtitle: form.subtitle.trim() || null,
    cover: form.cover.trim() || null,
    intro: form.intro.trim() || null,
    category_id: form.category_id || null,
    type: form.type,
    access_type: form.access_type,
    access_rules: form.access_type === 'permission' ? form.access_rules : [],
    sale_type: form.sale_type,
    price_cents: form.access_type === 'paid' ? Math.round(Number(form.priceYuan || 0) * 100) : 0,
    original_price_cents: form.access_type === 'paid' ? Math.round(Number(form.originalPriceYuan || 0) * 100) : 0,
    points_price: form.access_type === 'paid' ? Math.max(0, Math.floor(Number(form.points || 0))) : 0,
    visible_scope: form.visible_scope,
  }
}

function outlinePayload() {
  return chapters.value.map((chapter) => ({
    title: chapter.title,
    lessons: chapter.lessons.map((lesson) => {
      let quiz: Record<string, unknown> | null = null
      if (lesson.type === 'quiz') {
        try {
          quiz = { pass_score: 60, max_attempts: 3, questions: JSON.parse(lesson.quizText || '[]') }
        } catch {
          throw new Error('测验题目 JSON 格式不正确')
        }
      }
      return {
        type: lesson.type,
        title: lesson.title,
        media_url: lesson.media_url || null,
        duration_seconds: Math.max(0, Math.floor(Number(lesson.duration_seconds || 0))),
        content: lesson.content || null,
        is_trial: lesson.is_trial,
        quiz,
      }
    }),
  }))
}

async function saveBasic() {
  if (!auth.isAuthenticated) return navigateToLogin('/pages-course/tutor-course-edit')
  if (!form.title.trim()) return uni.showToast({ title: '请填写课程标题', icon: 'none' })
  saving.value = true
  try {
    if (!courseId.value) {
      const created = await createTutorCourse(basicPayload(), auth.accessToken as string)
      courseId.value = created.course.id
      uni.showToast({ title: '草稿已保存', icon: 'success' })
    } else {
      await updateTutorCourse(courseId.value, basicPayload(), auth.accessToken as string)
      uni.showToast({ title: '已保存', icon: 'success' })
    }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '保存失败', icon: 'none' })
  } finally {
    saving.value = false
  }
}

async function saveAll() {
  if (!auth.isAuthenticated) return navigateToLogin('/pages-course/tutor-course-edit')
  if (!form.title.trim()) return uni.showToast({ title: '请填写课程标题', icon: 'none' })
  saving.value = true
  try {
    if (!courseId.value) {
      const created = await createTutorCourse(basicPayload(), auth.accessToken as string)
      courseId.value = created.course.id
    } else {
      await updateTutorCourse(courseId.value, basicPayload(), auth.accessToken as string)
    }
    await saveTutorOutline(courseId.value, outlinePayload(), auth.accessToken as string)
    uni.showToast({ title: '已保存', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '保存失败', icon: 'none' })
  } finally {
    saving.value = false
  }
}

async function submitForReview() {
  if (!courseId.value) {
    await saveAll()
    if (!courseId.value) return
  }
  saving.value = true
  try {
    await saveTutorOutline(courseId.value, outlinePayload(), auth.accessToken as string)
    await submitTutorCourse(courseId.value, auth.accessToken as string)
    uni.showToast({ title: '已提交审核', icon: 'success' })
    setTimeout(() => uni.navigateBack(), 800)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '提交失败', icon: 'none' })
  } finally {
    saving.value = false
  }
}

async function init() {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-course/tutor-course-edit')
    return
  }
  loading.value = true
  try {
    meta.value = await getCourseMeta()
    if (courseId.value) {
      const result = await getTutorCourse(courseId.value, auth.accessToken as string)
      const course = result.course
      Object.assign(form, {
        title: course.title,
        subtitle: course.subtitle ?? '',
        cover: course.cover ?? '',
        intro: course.intro ?? '',
        category_id: course.category?.id ?? '',
        categoryName: course.category?.name ?? '',
        type: course.type,
        access_type: course.access_type,
        access_rules: course.access_rules ?? [],
        sale_type: course.sale_type,
        priceYuan: (course.price_cents / 100).toFixed(2),
        originalPriceYuan: (course.original_price_cents / 100).toFixed(2),
        points: course.points_price,
        visible_scope: course.visible_scope,
      })
      chapters.value = (course.chapters ?? []).map((chapter) => ({
        title: chapter.title,
        lessons: chapter.lessons.map((lesson) => ({
          type: lesson.type,
          title: lesson.title,
          media_url: lesson.media_url ?? '',
          duration_seconds: lesson.duration_seconds ?? 0,
          content: lesson.content ?? '',
          is_trial: Boolean(lesson.is_trial),
          quizText: JSON.stringify(lesson.quiz?.questions ?? [], null, 2),
          uploading: false,
        })),
      }))
    }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

onLoad(async (query) => {
  courseId.value = typeof query?.id === 'string' ? query.id : ''
  await init()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_course_tutor" />
    <view v-else-if="loading" class="hint">加载中…</view>
    <template v-else>
      <view class="card">
        <text class="sec-title">基本信息</text>
        <view class="field"><text class="label">课程标题</text><input v-model="form.title" class="input" placeholder="如：四六级写作 7 天突破" /></view>
        <view class="field"><text class="label">副标题</text><input v-model="form.subtitle" class="input" placeholder="一句话说明课程价值" /></view>
        <view class="field column">
          <view class="media-head">
            <text class="label">课程封面</text>
            <text class="upload-link" @click="pickAndUploadCover">{{ coverUploading ? '上传中…' : '上传图片' }}</text>
          </view>
          <input v-model="form.cover" class="input" placeholder="上传后自动填入，也可粘贴图片 URL" />
          <image v-if="form.cover" :src="resolveApiAssetUrl(form.cover)" class="cover-preview" mode="aspectFill" />
        </view>
        <view class="field" @click="pickCategory"><text class="label">课程分类</text><text class="picker">{{ form.categoryName || '不分类' }}</text></view>
        <view class="field" @click="pickType"><text class="label">课程形态</text><text class="picker">{{ typeLabel }}</text></view>
        <view class="field" @click="pickAccess"><text class="label">课程类型</text><text class="picker">{{ accessLabel }}</text></view>
        <view v-if="form.access_type === 'permission'" class="field column">
          <text class="label">准入条件（满足任一即可）</text>
          <view class="rule-list">
            <view v-for="rule in accessRuleOptions" :key="rule.value" class="rule" @click="toggleRule(rule.value)">
              <text :class="['rule-check', form.access_rules.includes(rule.value) ? 'on' : '']">{{ form.access_rules.includes(rule.value) ? '✓' : '○' }}</text>
              <text class="rule-label">{{ rule.label }}</text>
            </view>
          </view>
        </view>
        <view v-if="form.access_type === 'paid'" class="field" @click="pickSale"><text class="label">售卖方式</text><text class="picker">{{ saleLabel }}</text></view>
        <view v-if="form.access_type === 'paid' && form.sale_type === 'points'" class="field"><text class="label">积分价格</text><input v-model.number="form.points" class="input" type="number" placeholder="报名所需积分" /></view>
        <view v-if="form.access_type === 'paid' && form.sale_type === 'cash'" class="field"><text class="label">现金价格（元）</text><input v-model="form.priceYuan" class="input" type="digit" placeholder="0.00" /></view>
        <view v-if="form.access_type === 'paid' && form.sale_type === 'cash'" class="field"><text class="label">原价（元）</text><input v-model="form.originalPriceYuan" class="input" type="digit" placeholder="0.00" /></view>
        <view class="field" @click="pickScope"><text class="label">可见范围</text><text class="picker">{{ scopeLabel }}</text></view>
        <view class="field column"><text class="label">课程介绍</text><textarea v-model="form.intro" class="textarea" placeholder="支持 HTML 富文本" /></view>
      </view>

      <view class="card">
        <view class="sec-head">
          <text class="sec-title">课程大纲</text>
          <text class="add" @click="addChapter">+ 添加章节</text>
        </view>
        <view v-if="!chapters.length" class="empty-outline">还没有章节，先添加一章再补充课时。</view>
        <view v-for="(chapter, cIndex) in chapters" :key="cIndex" class="chapter">
          <view class="chapter-head">
            <input v-model="chapter.title" class="chapter-input" placeholder="章节标题" />
            <text class="remove" @click="removeChapter(cIndex)">删除</text>
          </view>
          <view v-for="(lesson, lIndex) in chapter.lessons" :key="lIndex" class="lesson">
            <view class="lesson-row">
              <picker :range="['视频', '图文', '测验']" @change="setLessonType(lesson, Number($event.detail.value))">
                <text class="lesson-type">{{ lesson.type === 'video' ? '视频' : lesson.type === 'article' ? '图文' : '测验' }}</text>
              </picker>
              <input v-model="lesson.title" class="lesson-input" placeholder="课时标题" />
              <text class="remove" @click="removeLesson(chapter, lIndex)">×</text>
            </view>
            <view v-if="lesson.type === 'video'" class="lesson-row">
              <input v-model="lesson.media_url" class="sub-input" placeholder="视频地址 URL" />
              <text class="upload-link" @click="pickAndUploadLessonVideo(lesson)">{{ lesson.uploading ? '上传中…' : '上传视频' }}</text>
            </view>
            <text v-if="lesson.type === 'video' && lesson.media_url" class="media-ready">已接入云存储，学员打开即可播放</text>
            <view v-if="lesson.type === 'video'" class="lesson-row">
              <input v-model.number="lesson.duration_seconds" class="sub-input" type="number" placeholder="时长（秒）" />
              <text class="trial" @click="lesson.is_trial = !lesson.is_trial">{{ lesson.is_trial ? '✓ 可试看' : '设为试看' }}</text>
            </view>
            <textarea v-if="lesson.type === 'article'" v-model="lesson.content" class="sub-textarea" placeholder="图文内容（HTML）" />
            <textarea v-if="lesson.type === 'quiz'" v-model="lesson.quizText" class="sub-textarea mono" placeholder="测验题目 JSON，如 [{ question: 题目, options: [A, B], answer: 0, explain: 解析 }]" />
          </view>
          <text class="add-lesson" @click="addLesson(chapter)">+ 添加课时</text>
        </view>
      </view>

      <view class="footer">
        <view class="btn ghost" :class="{ disabled: saving }" @click="saveBasic">保存基础信息</view>
        <view class="btn ghost" :class="{ disabled: saving }" @click="saveAll">保存全部</view>
        <view class="btn" :class="{ disabled: saving }" @click="submitForReview">提交审核</view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding: 20rpx 24rpx 200rpx; }
.card { margin-bottom: 20rpx; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.sec-head { display: flex; align-items: center; justify-content: space-between; }
.sec-title { display: block; font-size: 29rpx; font-weight: 800; color: var(--ink); margin-bottom: 12rpx; }
.add { font-size: 23rpx; color: var(--green-deep); font-weight: 700; }
.field { display: flex; align-items: center; padding: 18rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.field.column { display: block; }
.label { width: 210rpx; font-size: 25rpx; color: var(--ink); font-weight: 600; }
.input { flex: 1; font-size: 25rpx; }
.picker { flex: 1; font-size: 25rpx; color: #42526A; }
.rule-list { margin-top: 12rpx; }
.rule { display: flex; align-items: center; padding: 12rpx 0; }
.rule-check { width: 40rpx; font-size: 26rpx; color: #9AA6B8; }
.rule-check.on { color: var(--green-deep); }
.rule-label { font-size: 25rpx; color: #42526A; }
.textarea { width: 100%; height: 180rpx; margin-top: 12rpx; font-size: 24rpx; color: #42526A; }
.chapter { margin-top: 18rpx; padding: 18rpx; border-radius: 14rpx; background: #F7F9FA; }
.chapter-head { display: flex; align-items: center; }
.chapter-input { flex: 1; font-size: 26rpx; font-weight: 700; }
.remove { padding: 0 12rpx; font-size: 22rpx; color: #F04438; }
.lesson { margin-top: 14rpx; padding: 14rpx; border-radius: 12rpx; background: #fff; }
.lesson-row { display: flex; align-items: center; }
.lesson-type { padding: 6rpx 14rpx; margin-right: 12rpx; border-radius: 8rpx; background: #E7F9EF; color: var(--green-deep); font-size: 21rpx; }
.lesson-input { flex: 1; font-size: 24rpx; }
.sub-input { flex: 1; margin-top: 10rpx; font-size: 23rpx; color: #42526A; }
.sub-textarea { width: 100%; height: 140rpx; margin-top: 10rpx; padding: 10rpx; box-sizing: border-box; background: #F7F9FA; border-radius: 8rpx; font-size: 22rpx; }
.sub-textarea.mono { font-family: monospace; }
.trial { margin-left: 16rpx; font-size: 21rpx; color: var(--green-deep); }
.media-head { display: flex; align-items: center; justify-content: space-between; }
.upload-link { display: inline-flex; align-items: center; margin-left: 16rpx; padding: 8rpx 20rpx; border-radius: 999rpx; background: #E7F9EF; color: var(--green-deep); font-size: 22rpx; font-weight: 700; }
.cover-preview { width: 220rpx; height: 140rpx; margin-top: 12rpx; border-radius: 10rpx; background: #F7F9FA; }
.media-ready { display: block; margin-top: 8rpx; font-size: 21rpx; color: var(--muted); }
.add-lesson { display: block; margin-top: 14rpx; font-size: 22rpx; color: var(--green-deep); font-weight: 700; }
.empty-outline { padding: 30rpx 0; font-size: 23rpx; color: var(--muted); }
.footer { position: fixed; left: 0; right: 0; bottom: 0; display: flex; padding: 16rpx 20rpx calc(16rpx + env(safe-area-inset-bottom)); background: #fff; border-top: 1rpx solid #E7ECF0; }
.btn { flex: 1; margin-left: 12rpx; height: 82rpx; line-height: 82rpx; text-align: center; border-radius: 41rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 25rpx; font-weight: 800; }
.btn:first-child { margin-left: 0; }
.btn.ghost { background: #fff; color: var(--ink); border: 1rpx solid #E7ECF0; }
.btn.disabled { opacity: .6; }
.hint { padding: 120rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
</style>
