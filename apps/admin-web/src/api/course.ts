import { adminRequest } from './admin'

export interface CourseCategoryRow {
  id: string
  name: string
  sort_order: number
  status: 'active' | 'disabled'
  course_count: number
}

export interface ManagedCourse {
  id: string
  title: string
  subtitle: string | null
  cover: string | null
  type: 'video' | 'column'
  sale_type: 'free' | 'points' | 'cash'
  price_cents: number
  original_price_cents: number
  points_price: number
  visible_scope: 'campus' | 'all'
  rating: number
  student_count: number
  lesson_count: number
  category: { id: string; name: string } | null
  tutor: { id: string; name: string | null } | null
  status: 'draft' | 'pending' | 'published' | 'rejected' | 'suspended' | 'archived'
  reject_reason: string | null
  intro: string | null
  created_at: string | null
  updated_at: string | null
  chapters?: Array<{
    id: number
    title: string
    lessons: Array<{
      id: number
      type: 'video' | 'article' | 'quiz'
      title: string
      duration_seconds: number
      is_trial: boolean
      quiz: { id: number; pass_score: number; max_attempts: number; questions: Array<{ question: string; options: string[]; answer?: number }> } | null
    }>
  }>
}

export interface ManagedCourseSummary {
  total: number
  tab_counts: Record<string, number>
  pending_review: number
}

export interface CourseListResult {
  items: ManagedCourse[]
  summary: ManagedCourseSummary
  pagination: { page: number; page_size: number; total: number }
}

export interface CourseApplicationRow {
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
  user: { id: string; nickname: string | null } | null
  reviewer: string | null
}

export async function listCourseCategories(): Promise<{ items: CourseCategoryRow[] }> {
  return adminRequest('/admin/course/categories')
}

export async function createCourseCategory(input: { name: string; sort_order?: number }) {
  return adminRequest<{ category: CourseCategoryRow }>('/admin/course/categories', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export async function updateCourseCategory(
  id: string,
  input: { name?: string; sort_order?: number; status?: 'active' | 'disabled' },
) {
  return adminRequest<{ category: CourseCategoryRow }>(`/admin/course/categories/${encodeURIComponent(id)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export async function deleteCourseCategory(id: string) {
  return adminRequest<{ deleted: boolean }>(`/admin/course/categories/${encodeURIComponent(id)}`, {
    method: 'DELETE',
  })
}

export async function listManagedCourses(
  filters: { status?: string; type?: string; keyword?: string; page?: number; page_size?: number } = {},
): Promise<CourseListResult> {
  const query = new URLSearchParams()
  if (filters.status) query.set('status', filters.status)
  if (filters.type) query.set('type', filters.type)
  if (filters.keyword) query.set('keyword', filters.keyword)
  if (filters.page) query.set('page', String(filters.page))
  if (filters.page_size) query.set('page_size', String(filters.page_size))
  const suffix = query.toString()

  return adminRequest(`/admin/courses${suffix ? `?${suffix}` : ''}`)
}

export async function getManagedCourse(id: string) {
  return adminRequest<ManagedCourse>(`/admin/courses/${encodeURIComponent(id)}`)
}

export async function reviewManagedCourse(id: string, input: { decision: 'approve' | 'reject'; remark?: string }) {
  return adminRequest<{ course: ManagedCourse }>(`/admin/courses/${encodeURIComponent(id)}/review`, {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export async function changeCourseStatus(id: string, status: 'published' | 'suspended') {
  return adminRequest<{ course: ManagedCourse }>(`/admin/courses/${encodeURIComponent(id)}/status`, {
    method: 'POST',
    body: JSON.stringify({ status }),
  })
}

export async function listCourseApplications(
  filters: { role?: string; status?: string; keyword?: string; page?: number; page_size?: number } = {},
): Promise<{ items: CourseApplicationRow[]; pagination: { page: number; page_size: number; total: number } }> {
  const query = new URLSearchParams()
  if (filters.role) query.set('role', filters.role)
  if (filters.status) query.set('status', filters.status)
  if (filters.keyword) query.set('keyword', filters.keyword)
  if (filters.page) query.set('page', String(filters.page))
  if (filters.page_size) query.set('page_size', String(filters.page_size))
  const suffix = query.toString()

  return adminRequest(`/admin/course-applications${suffix ? `?${suffix}` : ''}`)
}

export async function reviewCourseApplication(id: string, input: { decision: 'approve' | 'reject'; remark?: string }) {
  return adminRequest<{ application: CourseApplicationRow }>(
    `/admin/course-applications/${encodeURIComponent(id)}/review`,
    { method: 'POST', body: JSON.stringify(input) },
  )
}
