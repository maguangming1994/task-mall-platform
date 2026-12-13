import { lazy, Suspense, type ComponentType } from 'react'
import { Spin, Tabs } from 'antd'
import { PageHead } from '../../components/xq'

const page = <K extends string>(loader: () => Promise<Record<K, ComponentType>>, name: K) =>
  lazy(() => loader().then((module) => ({ default: module[name] })))

const TaskAuditPage = page(() => import('../tasks/TaskAuditPage'), 'TaskAuditPage')
const TaskPublishApprovalPage = page(() => import('../tasks/TaskPublishApprovalPage'), 'TaskPublishApprovalPage')
const TalentPublisherApplicationPage = page(() => import('../tasks/TalentPublisherApplicationPage'), 'TalentPublisherApplicationPage')
const IdentityReviewPage = page(() => import('../identity/IdentityReviewPage'), 'IdentityReviewPage')
const PostManagePage = page(() => import('../content-audit/PostManagePage'), 'PostManagePage')
const CommentManagePage = page(() => import('../content-audit/CommentManagePage'), 'CommentManagePage')
const SecondHandAuditPage = page(() => import('../second-hand/SecondHandAuditPage'), 'SecondHandAuditPage')
const MaterialAuditPage = page(() => import('../material/MaterialAuditPage'), 'MaterialAuditPage')
const CourseReviewPage = page(() => import('../course/CourseReviewPage'), 'CourseReviewPage')
const CourseApplicationPage = page(() => import('../course/CourseApplicationPage'), 'CourseApplicationPage')
const TalentApplicationPage = page(() => import('../talent/TalentApplicationPage'), 'TalentApplicationPage')
const TalentTaskAuditPage = page(() => import('../talent/TalentTaskAuditPage'), 'TalentTaskAuditPage')
const TalentProfileChangePage = page(() => import('../talent/TalentProfileChangePage'), 'TalentProfileChangePage')
const RiderReviewPage = page(() => import('../rider/RiderReviewPage'), 'RiderReviewPage')
const AiLabReviewsPage = page(() => import('../ai-lab/AiLabPages'), 'AiLabReviewsPage')
const PushReviewsPage = page(() => import('../push/PushReviewsPage'), 'PushReviewsPage')

const queues = [
  { key: 'task', label: '任务审核', element: <TaskAuditPage /> },
  { key: 'task-publish', label: '发布审核', element: <TaskPublishApprovalPage /> },
  { key: 'talent-publisher', label: '达人发布人', element: <TalentPublisherApplicationPage /> },
  { key: 'identity', label: '实名认证', element: <IdentityReviewPage /> },
  { key: 'post', label: '帖子审核', element: <PostManagePage /> },
  { key: 'comment', label: '评论审核', element: <CommentManagePage /> },
  { key: 'second-hand', label: '闲置审核', element: <SecondHandAuditPage /> },
  { key: 'material', label: '资料审核', element: <MaterialAuditPage /> },
  { key: 'course', label: '课程审核', element: <CourseReviewPage /> },
  { key: 'course-apply', label: '导师认证', element: <CourseApplicationPage /> },
  { key: 'talent', label: '达人入驻', element: <TalentApplicationPage /> },
  { key: 'talent-task', label: '达人任务', element: <TalentTaskAuditPage /> },
  { key: 'talent-profile', label: '资料变更', element: <TalentProfileChangePage /> },
  { key: 'rider', label: '骑手认证', element: <RiderReviewPage /> },
  { key: 'ai', label: 'AI 内容', element: <AiLabReviewsPage /> },
  { key: 'push', label: '地推交单', element: <PushReviewsPage /> },
]

/** 审核中心：把分散在各模块的审核队列聚合到一页，避免侧栏堆积 */
export function ReviewCenterPage() {
  return (
    <div className="xq-page">
      <PageHead title="审核中心" />
      <p className="xq-page-desc" style={{ marginTop: -8, marginBottom: 16, color: '#6b7280' }}>
        任务、内容、认证与达人等审核队列集中处理；无权限的队列会自动隐藏。
      </p>
      <Tabs
        items={queues.map((queue) => ({
          key: queue.key,
          label: queue.label,
          children: (
            <Suspense fallback={<Spin style={{ display: 'block', margin: '48px auto' }} />}>
              {queue.element}
            </Suspense>
          ),
        }))}
      />
    </div>
  )
}