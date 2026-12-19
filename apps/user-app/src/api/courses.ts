import { apiRequest, apiUrl, toQueryString } from '@/api/http'

export type CourseType = 'video' | 'column'
export type CourseSaleType = 'free' | 'points' | 'cash'
export type CourseAccessType = 'free' | 'paid' | 'permission'
export type CourseStatus = 'draft' | 'pending' | 'published' | 'rejected' | 'suspended' | 'archived'

export interface CourseMeta {
  categories: Array<{ id: string; name: string }>
  types: Array<{ value: CourseType; label: string }>
  sale_types: Array<{ value: CourseSaleType; label: string }>
  access_types: Array<{ value: CourseAccessType; label: string }>
  access_rules: Array<{ value: string; label: string }>
  cross_campus_enabled: boolean
}

export interface CourseCard {
  id: string
  title: string
  subtitle: string | null
  cover: string | null
  type: CourseType
  sale_type: CourseSaleType
  access_type: CourseAccessType
  access_label: string
  access_rules: string[]
  access_rule_labels: string[]
  access_granted: boolean
  access_hint: string
  price_cents: number
  original_price_cents: number
  points_price: number
  visible_scope: 'campus' | 'all'
  rating: number
  student_count: number
  lesson_count: number
  category: { id: string; name: string } | null
  tutor: { id: string; name: string | null }
  published_at: string | null
}

export interface CourseQuiz {
  id: number
  pass_score: number
  max_attempts: number
  questions: Array<{ question: string; options: string[]; answer?: number; explain?: string }>
  passed?: boolean
}

export interface CourseLesson {
  id: number
  type: 'video' | 'article' | 'quiz'
  title: string
  duration_seconds: number
  is_trial?: boolean
  locked?: boolean
  media_url: string | null
  content: string | null
  quiz: CourseQuiz | null
  completed?: boolean
  position_seconds?: number
}

export interface CourseChapter {
  id: number
  title: string
  lessons: CourseLesson[]
}

export interface CourseDetail extends CourseCard {
  intro: string | null
  is_enrolled: boolean
  chapters: CourseChapter[]
}

export interface CourseEnrollment {
  id: string
  status: 'pending_payment' | 'active' | 'learning' | 'completed' | 'cancelled'
  source: CourseSaleType | 'permission' | 'package'
  progress: number
  price_cents: number
  paid_amount_cents: number
  payment_method: string | null
  paid_at: string | null
  completed_at: string | null
  created_at: string | null
  course: CourseCard | null
}

export interface CoursePaymentResult {
  enrollment: CourseEnrollment
  payment: {
    id: string
    channel: string
    scene: string
    cash_amount: number
    status: string
    client_payload: Record<string, unknown> | null
  } | null
}

export function getCourseMeta() {
  return apiRequest<CourseMeta>({ path: '/courses/meta' })
}

export function listCourses(filters: {
  type?: string
  access_type?: string
  sale_type?: string
  category_id?: string
  keyword?: string
  sort?: string
  page?: number
  page_size?: number
} = {}) {
  const qs = toQueryString(filters)
  return apiRequest<{ items: CourseCard[]; pagination: { page: number; page_size: number; total: number } }>({
    path: `/courses${qs ? `?${qs}` : ''}`,
  })
}

export function getCourse(id: string, accessToken?: string) {
  return apiRequest<{ course: CourseDetail; enrollment: CourseEnrollment | null }>({
    path: `/courses/${id}`,
    accessToken,
  })
}

export function enrollCourse(
  courseId: string,
  input: { method?: 'wallet' | 'wechat' | 'saobei'; scene?: string },
  accessToken: string,
  idempotencyKey: string,
) {
  return apiRequest<CoursePaymentResult>({
    path: `/courses/${courseId}/enrollments`,
    method: 'POST',
    data: { ...input, idempotency_key: idempotencyKey },
    accessToken,
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function listMyEnrollments(status?: string, accessToken?: string) {
  const qs = toQueryString({ status })
  return apiRequest<{ items: CourseEnrollment[] }>({
    path: `/course-enrollments${qs ? `?${qs}` : ''}`,
    accessToken,
  })
}

export function getEnrollment(id: string, accessToken: string) {
  return apiRequest<CourseEnrollment>({ path: `/course-enrollments/${id}`, accessToken })
}

export function payEnrollment(
  id: string,
  input: { method: 'wallet' | 'wechat' | 'saobei'; scene?: string },
  accessToken: string,
  idempotencyKey: string,
) {
  return apiRequest<CoursePaymentResult>({
    path: `/course-enrollments/${id}/payments`,
    method: 'POST',
    data: input,
    accessToken,
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function cancelEnrollment(id: string, accessToken: string) {
  return apiRequest<{ enrollment: CourseEnrollment }>({
    path: `/course-enrollments/${id}/cancel`,
    method: 'POST',
    data: {},
    accessToken,
  })
}

export function getEnrollmentOutline(id: string, accessToken: string) {
  return apiRequest<{
    enrollment: { id: string; status: string; progress: number; resume_lesson_id?: number | null }
    course: { id: string; title: string; type: CourseType; chapters: CourseChapter[] }
  }>({ path: `/course-enrollments/${id}/outline`, accessToken })
}

export function saveLessonProgress(
  enrollmentId: string,
  lessonId: number,
  positionSeconds: number,
  durationSeconds: number,
  accessToken: string,
) {
  return apiRequest<{ lesson_id: number; completed: boolean; progress: number; status: string }>({
    path: `/course-enrollments/${enrollmentId}/lessons/${lessonId}/progress`,
    method: 'PUT',
    data: { position_seconds: positionSeconds, duration_seconds: durationSeconds },
    accessToken,
  })
}

export interface LessonNote {
  id: number
  content: string
  created_at: string | null
}

export function listLessonNotes(enrollmentId: string, lessonId: number, accessToken: string) {
  return apiRequest<{ items: LessonNote[] }>({
    path: `/course-enrollments/${enrollmentId}/lessons/${lessonId}/notes`,
    accessToken,
  })
}

export function createLessonNote(enrollmentId: string, lessonId: number, content: string, accessToken: string) {
  return apiRequest<{ note: LessonNote }>({
    path: `/course-enrollments/${enrollmentId}/lessons/${lessonId}/notes`,
    method: 'POST',
    data: { content },
    accessToken,
  })
}

export function submitQuiz(enrollmentId: string, quizId: number, answers: number[], accessToken: string) {
  return apiRequest<{
    attempt_id: number
    score: number
    status: 'passed' | 'failed'
    correct: number
    total: number
    remaining_attempts: number
    detail: Array<{ index: number; picked: number | null; answer: number; correct: boolean; explain: string | null }>
  }>({
    path: `/course-enrollments/${enrollmentId}/quizzes/${quizId}/attempts`,
    method: 'POST',
    data: { answers },
    accessToken,
  })
}

export interface CourseApplication {
  id: string
  role: 'tutor' | 'class_teacher'
  real_name: string
  identity_type: string
  materials: string[]
  intro: string | null
  status: 'pending' | 'approved' | 'rejected'
  review_remark: string | null
  expires_at: string | null
  created_at: string | null
}

export function getMyCourseApplications(accessToken: string) {
  return apiRequest<{ items: CourseApplication[] }>({ path: '/me/course-role-applications', accessToken })
}

export function applyCourseRole(
  input: { role: 'tutor' | 'class_teacher'; real_name: string; identity_type: string; materials: string[]; intro?: string },
  accessToken: string,
) {
  return apiRequest<{ application: CourseApplication }>({
    path: '/me/course-role-applications',
    method: 'POST',
    data: input,
    accessToken,
  })
}

export interface TutorCourse extends CourseCard {
  status: CourseStatus
  reject_reason: string | null
  updated_at: string | null
}

export function getTutorDashboard(accessToken: string) {
  return apiRequest<{
    course_count: number
    published_count: number
    pending_count: number
    rejected_count: number
    student_count: number
    is_tutor: boolean
  }>({ path: '/course-tutor/dashboard', accessToken })
}

export function listTutorCourses(accessToken: string) {
  return apiRequest<{ items: TutorCourse[] }>({ path: '/course-tutor/courses', accessToken })
}

export function createTutorCourse(input: Record<string, unknown>, accessToken: string) {
  return apiRequest<{ course: TutorCourse }>({
    path: '/course-tutor/courses',
    method: 'POST',
    data: input,
    accessToken,
  })
}

export function getTutorCourse(id: string, accessToken: string) {
  return apiRequest<{ course: TutorCourse & { intro: string | null; chapters: CourseChapter[] } }>({
    path: `/course-tutor/courses/${id}`,
    accessToken,
  })
}

export function updateTutorCourse(id: string, input: Record<string, unknown>, accessToken: string) {
  return apiRequest<{ course: TutorCourse }>({
    path: `/course-tutor/courses/${id}`,
    method: 'PUT',
    data: input,
    accessToken,
  })
}

export function saveTutorOutline(id: string, chapters: Array<Record<string, unknown>>, accessToken: string) {
  return apiRequest<{ course: TutorCourse }>({
    path: `/course-tutor/courses/${id}/outline`,
    method: 'PUT',
    data: { chapters },
    accessToken,
  })
}

export function submitTutorCourse(id: string, accessToken: string) {
  return apiRequest<{ course: TutorCourse }>({
    path: `/course-tutor/courses/${id}/submit`,
    method: 'POST',
    data: {},
    accessToken,
  })
}

export function listTutorStudents(id: string, accessToken: string) {
  return apiRequest<{
    items: Array<{ id: string; status: string; source: string; progress: number; nickname: string | null; created_at: string | null }>
  }>({ path: `/course-tutor/courses/${id}/students`, accessToken })
}

export interface CoursePackageCard {
  id: string
  title: string
  subtitle: string | null
  cover: string | null
  access_type: CourseAccessType
  access_label: string
  access_rules: string[]
  access_rule_labels: string[]
  access_granted: boolean
  access_hint: string
  sale_type: CourseSaleType
  price_cents: number
  original_price_cents: number
  points_price: number
  visible_scope: 'campus' | 'all'
  course_count: number
  student_count: number
  category: { id: string; name: string } | null
  published_at: string | null
}

export interface CoursePackageChapterSummary {
  id: number
  title: string
  lesson_count: number
}

export interface CoursePackageCourse extends CourseCard {
  chapters: CoursePackageChapterSummary[]
}

export interface CoursePackageDetail extends CoursePackageCard {
  intro: string | null
  is_enrolled: boolean
  courses: CoursePackageCourse[]
}

export interface CoursePackageEnrollment {
  id: string
  status: 'pending_payment' | 'active' | 'cancelled'
  source: CoursePackageSaleSource
  price_cents: number
  paid_amount_cents: number
  payment_method: string | null
  paid_at: string | null
  cancelled_at: string | null
  created_at: string | null
  package: CoursePackageCard | null
  courses?: Array<{ id: string; title: string; cover: string | null; status: string }>
}

export type CoursePackageSaleSource = 'free' | 'points' | 'cash' | 'permission'

export interface CoursePackagePaymentResult {
  enrollment: CoursePackageEnrollment
  payment: {
    id: string
    channel: string
    scene: string
    cash_amount: number
    status: string
    client_payload: Record<string, unknown> | null
  } | null
}

export interface CourseCatalogGroup {
  category: { id: string | null; name: string }
  packages: CoursePackageCard[]
  courses: CoursePackageCourse[]
}

export function listCoursePackages(filters: {
  access_type?: string
  sale_type?: string
  category_id?: string
  keyword?: string
  sort?: string
  page?: number
  page_size?: number
} = {}) {
  const qs = toQueryString(filters)
  return apiRequest<{ items: CoursePackageCard[]; pagination: { page: number; page_size: number; total: number } }>({
    path: `/course-packages${qs ? `?${qs}` : ''}`,
  })
}

export function getCoursePackage(id: string, accessToken?: string) {
  return apiRequest<{ package: CoursePackageDetail; enrollment: CoursePackageEnrollment | null }>({
    path: `/course-packages/${id}`,
    accessToken,
  })
}

export function enrollCoursePackage(
  packageId: string,
  input: { method?: 'wallet' | 'wechat' | 'saobei'; scene?: string },
  accessToken: string,
  idempotencyKey: string,
) {
  return apiRequest<CoursePackagePaymentResult>({
    path: `/course-packages/${packageId}/enrollments`,
    method: 'POST',
    data: { ...input, idempotency_key: idempotencyKey },
    accessToken,
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function listMyCoursePackageEnrollments(status?: string, accessToken?: string) {
  const qs = toQueryString({ status })
  return apiRequest<{ items: CoursePackageEnrollment[] }>({
    path: `/course-package-enrollments${qs ? `?${qs}` : ''}`,
    accessToken,
  })
}

export function payCoursePackageEnrollment(
  id: string,
  input: { method: 'wallet' | 'wechat' | 'saobei'; scene?: string },
  accessToken: string,
  idempotencyKey: string,
) {
  return apiRequest<CoursePackagePaymentResult>({
    path: `/course-package-enrollments/${id}/payments`,
    method: 'POST',
    data: input,
    accessToken,
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function cancelCoursePackageEnrollment(id: string, accessToken: string) {
  return apiRequest<{ enrollment: CoursePackageEnrollment }>({
    path: `/course-package-enrollments/${id}/cancel`,
    method: 'POST',
    data: {},
    accessToken,
  })
}

export function getCourseCatalog(categoryId?: string, accessToken?: string) {
  const qs = toQueryString({ category_id: categoryId })
  return apiRequest<{
    categories: Array<{ id: string; name: string; package_count: number; course_count: number }>
    groups: CourseCatalogGroup[]
  }>({ path: `/course-catalog${qs ? `?${qs}` : ''}`, accessToken })
}

export interface CourseMediaAsset {
  id: string
  url: string
  name: string
  mime_type: string | null
  size_bytes: number | null
  provider: string
}

/** 课程封面 / 视频直传云存储，返回可直接在小程序播放的地址。 */
export function uploadTutorCourseMedia(accessToken: string, filePath: string): Promise<CourseMediaAsset> {
  return new Promise((resolve, reject) => {
    uni.uploadFile({
      url: apiUrl('/course-tutor/media/assets/upload'),
      filePath,
      name: 'file',
      header: { Accept: 'application/json', Authorization: `Bearer ${accessToken}` },
      success(response) {
        let payload: { data?: CourseMediaAsset; message?: string } | null = null
        try {
          payload = typeof response.data === 'string' ? JSON.parse(response.data) : response.data
        } catch {
          reject(new Error('上传响应无法解析。'))
          return
        }
        if (response.statusCode >= 200 && response.statusCode < 300 && payload?.data) {
          resolve(payload.data)
          return
        }
        reject(new Error(payload?.message || '上传失败，请确认已启用云存储。'))
      },
      fail(error) {
        reject(new Error(error.errMsg || '上传网络连接失败。'))
      },
    })
  })
}
