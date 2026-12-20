<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { resolveApiAssetUrl } from '@/api/http'
import {
  getEnrollmentOutline,
  saveLessonProgress,
  submitQuiz,
  type CourseChapter,
  type CourseLesson,
} from '@/api/courses'

interface OutlineCourse {
  id: string
  title: string
  type: string
  chapters: CourseChapter[]
}

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course'))
const enrollmentId = ref('')
const course = ref<OutlineCourse | null>(null)
const progress = ref(0)
const current = ref<CourseLesson | null>(null)
const showCatalog = ref(false)
const loading = ref(true)
const errorText = ref('')
const answers = ref<number[]>([])
const quizResult = ref<null | { score: number; status: string; correct: number; total: number; detail: Array<{ correct: boolean; explain: string | null }> }>(null)
const saving = ref(false)
let lastReport = 0

const lessons = computed<CourseLesson[]>(() => (course.value?.chapters ?? []).flatMap((chapter) => chapter.lessons))

function selectLesson(lesson: CourseLesson) {
  current.value = lesson
  showCatalog.value = false
  answers.value = (lesson.quiz?.questions ?? []).map(() => -1)
  quizResult.value = null
}

async function load() {
  loading.value = true
  errorText.value = ''
  try {
    const result = await getEnrollmentOutline(enrollmentId.value, auth.accessToken as string)
    course.value = result.course
    progress.value = result.enrollment.progress
    const first = lessons.value.find((lesson) => !lesson.completed) ?? lessons.value[0] ?? null
    if (first) selectLesson(first)
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '课程加载失败'
  } finally {
    loading.value = false
  }
}

async function report(lesson: CourseLesson, position: number, duration: number) {
  if (saving.value) return
  saving.value = true
  try {
    const result = await saveLessonProgress(enrollmentId.value, lesson.id, position, duration, auth.accessToken as string)
    progress.value = result.progress
    if (result.completed) {
      lesson.completed = true
    }
  } catch {
    if (lesson.type === 'article') uni.showToast({ title: '进度保存失败，请重试', icon: 'none' })
  } finally {
    saving.value = false
  }
}

// uni-app 的 <video> 事件在 @dcloudio/types 中声明为 (payload: Event) => void，
// 运行时 detail 携带 { currentTime, duration }，这里收窄为 Event 并在内部安全取值。
function onTimeUpdate(event: Event) {
  const now = Date.now()
  if (now - lastReport < 5000 || !current.value) return
  lastReport = now
  const { currentTime, duration } = (event as unknown as { detail: { currentTime: number; duration: number } }).detail
  void report(current.value, Math.floor(currentTime), Math.floor(duration))
}

function onVideoEnded(event: Event) {
  if (!current.value) return
  const duration = Math.floor((event as unknown as { detail: { duration: number } }).detail.duration)
  void report(current.value, duration, duration)
}

function pickAnswer(index: number, option: number) {
  answers.value[index] = option
}

async function doSubmitQuiz() {
  if (!current.value?.quiz) return
  if (answers.value.some((value) => value < 0)) {
    uni.showToast({ title: '请完成全部题目', icon: 'none' })
    return
  }
  try {
    const result = await submitQuiz(enrollmentId.value, current.value.quiz.id, answers.value, auth.accessToken as string)
    quizResult.value = result
    if (result.status === 'passed') current.value.completed = true
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '提交失败', icon: 'none' })
  }
}

onLoad(async (query) => {
  enrollmentId.value = typeof query?.id === 'string' ? query.id : ''
  await modules.ensureReady()
  if (!moduleEnabled.value || !enrollmentId.value) { loading.value = false; return }
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin(`/pages-course/learn?id=${enrollmentId.value}`)
    return
  }
  await load()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_course" />
    <view v-else-if="loading" class="hint">加载中…</view>
    <view v-else-if="errorText" class="empty">
      <text class="empty-title">{{ errorText }}</text>
      <button class="btn ghost" @click="load">重新加载</button>
    </view>
    <template v-else-if="course">
      <view class="head">
        <view class="head-main">
          <text class="course-title">{{ course.title }}</text>
          <text class="course-progress">已学 {{ progress }}%</text>
        </view>
        <view class="catalog-btn" @click="showCatalog = !showCatalog">{{ showCatalog ? '收起' : '目录' }}</view>
      </view>
      <view v-if="showCatalog" class="catalog">
        <view v-for="chapter in course.chapters" :key="chapter.id" class="chapter">
          <text class="chapter-title">{{ chapter.title }}</text>
          <view
            v-for="lesson in chapter.lessons"
            :key="lesson.id"
            :class="['lesson', current?.id === lesson.id ? 'on' : '']"
            @click="selectLesson(lesson)"
          >
            <text class="lesson-name">{{ lesson.title }}</text>
            <text class="lesson-done">{{ lesson.completed ? '✓' : '' }}</text>
          </view>
        </view>
      </view>

      <view v-if="current" class="content">
        <text class="lesson-title">{{ current.title }}</text>

        <template v-if="current.type === 'video'">
          <video
            v-if="current.media_url"
            class="video"
            :src="resolveApiAssetUrl(current.media_url)"
            controls
            @timeupdate="onTimeUpdate"
            @ended="onVideoEnded"
          />
          <view v-else class="media-missing">视频暂未上传</view>
          <text class="tip">完整观看 90% 即计入完成进度</text>
        </template>

        <template v-else-if="current.type === 'article'">
          <rich-text class="rich" :nodes="current.content || '<p>暂无内容</p>'" />
          <text v-if="current.completed" class="tip">本节已完成</text>
          <button v-else class="btn" :disabled="saving" :loading="saving" @click="report(current, 0, 0)">已读完，完成本节</button>
        </template>

        <template v-else>
          <view v-if="current.quiz" class="quiz">
            <view v-for="(question, qIndex) in current.quiz.questions" :key="qIndex" class="question">
              <text class="q-title">{{ qIndex + 1 }}. {{ question.question }}</text>
              <view
                v-for="(option, oIndex) in question.options"
                :key="oIndex"
                :class="['option', answers[qIndex] === oIndex ? 'on' : '']"
                @click="pickAnswer(qIndex, oIndex)"
              >{{ option }}</view>
              <text v-if="quizResult?.detail?.[qIndex]" :class="['explain', quizResult.detail[qIndex].correct ? 'ok' : 'bad']">
                {{ quizResult.detail[qIndex].correct ? '回答正确' : '回答错误' }}{{ quizResult.detail[qIndex].explain ? `：${quizResult.detail[qIndex].explain}` : '' }}
              </text>
            </view>
            <view v-if="quizResult" class="quiz-result">
              得分 {{ quizResult.score }} · {{ quizResult.status === 'passed' ? '通过' : '未通过' }}
            </view>
            <view class="btn" @click="doSubmitQuiz">{{ quizResult ? '再次提交' : '提交答案' }}</view>
          </view>
          <view v-else class="media-missing">该课时暂无测验</view>
        </template>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding-bottom: 60rpx; }
.head { display: flex; align-items: center; padding: 24rpx 28rpx; background: #fff; }
.head-main { flex: 1; min-width: 0; }
.course-title { display: block; font-size: 30rpx; font-weight: 800; color: var(--ink); }
.course-progress { display: block; margin-top: 6rpx; font-size: 22rpx; color: var(--green-deep); }
.catalog-btn { padding: 12rpx 24rpx; border-radius: 28rpx; background: #E7F9EF; color: var(--green-deep); font-size: 24rpx; font-weight: 700; }
.catalog { margin: 16rpx 24rpx; padding: 20rpx; background: #fff; border-radius: 18rpx; max-height: 560rpx; overflow: auto; }
.chapter { margin-bottom: 14rpx; }
.chapter-title { display: block; font-size: 25rpx; font-weight: 700; color: var(--ink); margin-bottom: 8rpx; }
.lesson { display: flex; align-items: center; padding: 14rpx 12rpx; border-radius: 10rpx; }
.lesson.on { background: #E7F9EF; }
.lesson-name { flex: 1; font-size: 24rpx; color: #42526A; }
.lesson-done { font-size: 22rpx; color: var(--green-deep); }
.content { margin: 16rpx 24rpx 0; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.lesson-title { display: block; font-size: 30rpx; font-weight: 800; color: var(--ink); margin-bottom: 18rpx; }
.video { width: 100%; height: 400rpx; border-radius: 14rpx; background: #000; }
.media-missing { padding: 80rpx 0; text-align: center; color: var(--muted); font-size: 24rpx; background: #F7F9FA; border-radius: 14rpx; }
.rich { font-size: 27rpx; line-height: 1.8; color: #42526A; }
.tip { display: block; margin-top: 16rpx; font-size: 22rpx; color: var(--muted); }
.question { margin-bottom: 26rpx; }
.q-title { display: block; font-size: 27rpx; font-weight: 700; color: var(--ink); margin-bottom: 12rpx; }
.option { padding: 18rpx 20rpx; margin-bottom: 12rpx; border: 1rpx solid #E7ECF0; border-radius: 12rpx; font-size: 25rpx; color: #42526A; }
.option.on { border-color: var(--green); background: #E7F9EF; color: var(--green-deep); font-weight: 700; }
.explain { display: block; font-size: 22rpx; }
.explain.ok { color: var(--green-deep); }
.explain.bad { color: #F04438; }
.quiz-result { margin: 18rpx 0; font-size: 26rpx; font-weight: 700; color: var(--ink); }
.btn { height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 28rpx; font-weight: 800; }
.btn.ghost { background: #fff; color: var(--ink); border: 1rpx solid #E7ECF0; }
.hint, .empty { padding: 120rpx 40rpx; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty-title { display: block; font-size: 28rpx; color: var(--ink); margin-bottom: 24rpx; }
</style>
