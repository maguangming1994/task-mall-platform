import { SubmissionEvidenceGallery } from './SubmissionEvidenceGallery'
import { CheckOutlined, CloseOutlined, DownloadOutlined, EditOutlined, HistoryOutlined, PlusOutlined, RocketOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Checkbox, Divider, Form, Image, Input, InputNumber, Modal, Radio, Select, Space, Spin, Table, Tabs, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import {
  ApiError,
  addTaskBlacklist,
  cancelManagedTaskClaim,
  createManagedTask,
  createRewardBudgetPool,
  downloadTaskClaimMaterials,
  downloadTaskOrders,
  getTaskOrderExportOptions,
  getTaskPublicDataCollector,
  listManagedTaskClaims,
  listManagedTasks,
  listManagedTaskVersions,
  listRewardCouponTemplates,
  listRewardBudgetPools,
  listTaskBlacklist,
  listTaskSubmissions,
  listTaskRewardDeliveries,
  listTaskAppeals,
  listTaskCategoryQualificationOptions,
  listTaskCategoryQualifications,
  listTaskRiskCases,
  listTaskDataBatches,
  listTaskMaterialBatches,
  listTaskReviewReasons,
  publishManagedTask,
  removeTaskCategoryQualification,
  reviewManagedTaskPublish,
  reviewTaskSubmission,
  retryTaskRewardDelivery,
  reviewTaskAppeal,
  reviewTaskRiskCase,
  revokeTaskBlacklist,
  rollbackManagedTaskVersion,
  releaseTaskSubmissionReview,
  saveTaskCategoryQualification,
  searchTaskBlacklistUsers,
  startTaskSubmissionReview,
  transferTaskSubmissionReview,
  transitionManagedTask,
  updateManagedTask,
  updateTaskPublicDataCollector,
  verifyAdminRecent,
  adminRequest,
  type ManagedTask,
  type ManagedCouponTemplate,
  type ManagedTaskBlacklist,
  type ManagedTaskClaim,
  type ManagedTaskSubmission,
  type ManagedTaskRewardDelivery,
  type ManagedTaskAppeal,
  type ManagedTaskRiskCase,
  type RewardBudgetPool,
  type ManagedTaskStep,
  type ManagedTaskVersionSummary,
  type ManagedPublicDataVerification,
  type TaskBlacklistUserCandidate,
  type TaskCategoryQualificationItem,
  type TaskCategoryQualificationOptions,
  type TaskDataBatch,
  type TaskMaterialBatch,
  type TaskOrderExportOptions,
  type TaskPublicDataCollectorState,
  type TaskReviewReason,
} from '../../api/admin'
import { StatCard } from '../../components/xq'
import type { ListTab } from '../../components/ListPageHeader'
import { listCircles, type CircleRow } from '../../api/campusServices'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { RichTextEditor } from '../../components/RichTextEditor'
import { MediaGalleryInput, type GalleryImageValue } from '../../components/MediaGalleryInput'
import { TaskStepBuilder } from './TaskStepBuilder'
import { TaskDataBatchPanel } from './TaskDataBatchPanel'
import { TaskMaterialBatchPanel } from './TaskMaterialBatchPanel'
import { businessLabel, riskLevelLabels, taskRiskSourceLabels } from '../../constants/businessLabels'

interface PoolForm { name: string; asset_type: 'points' | 'wallet_cash' | 'coupon'; coupon_template_id?: string; total_amount: number; reason: string; password: string; mfa_code?: string }
interface TaskForm { dispatch_strategy?: ManagedTask['dispatch_strategy']; dispatch_accept?: ManagedTask['dispatch_accept']; dispatch_mode?: 'public' | 'assigned'; assignee_ids?: string[]; batch_platform?: string; batch_limit?: number; batch_followers?: number; project_name?: string; cover_images: GalleryImageValue[]; title: string; description: string; category: string; tags: string[]; task_type: string; supported_devices: string[]; points: number; points_pool_id: string; wallet_amount?: number; wallet_pool_id?: string; coupon_template_id?: string; coupon_quantity?: number; coupon_pool_id?: string; quota: number; virtual_view_count: number; public_data_verification_enabled?: boolean; public_data_relative_threshold?: number; public_data_absolute_threshold?: number; progress_target?: number; progress_event_type?: string; data_batch_id?: string; material_batch_id?: string; material_release_policy?: 'usage_based' | 'always_release' | 'always_void'; completion_window_hours: number; submission_limit: number; review_deadline_hours: number; starts_at: string; claim_ends_at: string; submit_ends_at: string; steps: ManagedTaskStep[]; circle_id?: string | null; is_platform_wide: boolean; talent_only?: boolean; talent_category_code?: string | null; min_level_code?: string | null; publisher_alias?: string; hide_material_pack_before_claim?: boolean }
interface ApprovalForm { note: string; password: string; mfa_code?: string }
interface SubmissionReviewForm { decision?: 'approve' | 'reject'; reason_code?: string; note: string; play_count?: number; view_count?: number; step_results?: Record<string, { decision: 'approve' | 'reject'; reason_code?: string; note?: string }> }
interface ReviewTransferForm { target_admin_id: string; reason: string }
interface TaskTransitionForm { reason: string; existing_claim_policy?: 'continue' | 'terminate_without_compensation' | 'terminate_with_compensation' }
interface RewardRetryForm { reason: string }
interface ClaimCancelForm { reason: string }
interface BlacklistForm { user_id: string; reason: string; ends_at?: string }
interface BlacklistRevokeForm { reason: string }
interface QualificationForm { course_id: string; paper_id: string; validity_days?: number | null }

const taskCategoryOptions = [
  { value: 'onboarding', label: '新手任务' },
  { value: 'daily', label: '日常任务' },
  { value: 'community', label: '社区任务' },
  { value: 'commerce', label: '商城任务' },
  { value: 'research', label: '调研任务' },
  { value: 'campaign', label: '活动任务' },
  { value: 'errand', label: '跑腿代办' },
  { value: 'study', label: '学习助力' },
  { value: 'skill', label: '技能服务' },
  { value: 'lost_found', label: '失物招领' },
  { value: 'teamup', label: '组队拼单' },
]

const taskCategoryLabels = Object.fromEntries(taskCategoryOptions.map((item) => [item.value, item.label])) as Record<string, string>

const defaultTaskSteps: ManagedTaskStep[] = [{ id: 'step-result', kind: 'verification_image', title: '上传完成截图', description: '请上传能够证明任务已完成的清晰截图，敏感信息可先打码。', input_type: 'image', required: true, min_files: 1, max_files: 3 }]

function validTaskStepUrl(value: string, httpsOnly = false) {
  try {
    const parsed = new URL(value.trim())
    const validProtocol = httpsOnly ? parsed.protocol === 'https:' : ['http:', 'https:'].includes(parsed.protocol)
    return validProtocol && !parsed.username && !parsed.password && value.trim().length <= 2048
  } catch {
    return false
  }
}

function validateTaskSteps(steps: ManagedTaskStep[] = []) {
  if (!steps.length) return Promise.reject(new Error('至少添加一个任务步骤'))
  for (let index = 0; index < steps.length; index += 1) {
    const step = steps[index]
    if (!step.title.trim() || !(step.description ?? '').trim()) return Promise.reject(new Error(`请完整填写第 ${index + 1} 步的标题和说明`))
    if (step.kind === 'link' && (!step.link_url || !validTaskStepUrl(step.link_url, true))) return Promise.reject(new Error(`第 ${index + 1} 步必须填写 HTTPS 地址`))
    if (step.kind !== 'link' && step.link_url && !validTaskStepUrl(step.link_url)) return Promise.reject(new Error(`第 ${index + 1} 步的参考链接仅支持 HTTP(S) 地址`))
    if (step.example_video_url && !validTaskStepUrl(step.example_video_url)) return Promise.reject(new Error(`第 ${index + 1} 步的案例视频仅支持 HTTP(S) 地址`))
    if (step.kind === 'copy_text' && !step.copy_text?.trim()) return Promise.reject(new Error(`第 ${index + 1} 步必须填写复制内容`))
    if (['qr_code', 'image_guide'].includes(step.kind) && !step.example_image_url) return Promise.reject(new Error(`第 ${index + 1} 步必须上传图片`))
    if (step.kind === 'verification_image' && (step.min_files ?? 1) > (step.max_files ?? 3)) return Promise.reject(new Error(`第 ${index + 1} 步的最少上传数不能大于最多上传数`))
  }
  return Promise.resolve()
}

const taskStatusMeta: Record<string, { label: string; color: string }> = {
  draft: { label: '草稿', color: 'default' },
  pending_approval: { label: '待财务复核', color: 'processing' },
  scheduled: { label: '已排期', color: 'blue' },
  published: { label: '已发布', color: 'success' },
  paused: { label: '已暂停', color: 'warning' },
  ended: { label: '已结束', color: 'default' },
  cancelled: { label: '已取消', color: 'error' },
  closed: { label: '已关闭', color: 'default' },
  expired: { label: '已到期', color: 'default' },
  archived: { label: '已归档', color: 'default' },
}

const taskTabs: ListTab[] = [
  { key: 'all', label: '全部' },
  { key: 'active', label: '进行中' },
  { key: 'todo', label: '待处理' },
  { key: 'done', label: '已结束' },
]
const taskTabStatuses: Record<string, string[]> = {
  active: ['published', 'scheduled', 'paused'],
  todo: ['draft', 'pending_approval'],
  done: ['ended', 'cancelled', 'closed', 'expired', 'archived'],
}

const approvalStatusLabels: Record<string, string> = {
  pending: '待复核', approved: '已批准', rejected: '已拒绝', cancelled: '已取消',
}

const taskClaimStatusLabels: Record<string, string> = {
  claimed: '进行中', withdrawn: '已撤回待提交', submitted: '待审核', reviewing: '审核中',
  rejected: '待补交', approved: '已完成', cancelled: '已取消', expired: '已过期', appeal_rejected: '最终驳回',
}

const taskVersionChangeTypeLabels: Record<string, string> = {
  initial: '初始版本',
  minor: '一般调整',
  major: '重要调整',
  rollback: '历史回滚',
  content: '内容调整',
  reward: '奖励调整',
  schedule: '时间调整',
  workflow: '步骤调整',
}

function PublicDataEvidencePanel({ submission }: { submission: ManagedTaskSubmission }) {
  const evidence: ManagedPublicDataVerification | null | undefined = submission.public_data_verification
  if (!evidence) return null
  const sourceLabels: Record<string, string> = { pending: '采集识别中', dual_source: '双来源已比对', link_only: '仅链接来源', ocr_only: '仅截图来源', unavailable: '暂无可用来源' }
  const statusLabels: Record<string, string> = { pending: '等待处理', running: '处理中', succeeded: '已完成', failed: '处理失败', unavailable: '未启用' }
  const metricLabels: Record<string, string> = { like: '点赞', comment: '评论', collect: '收藏', share: '分享', play: '播放', view: '浏览' }
  const rows = (Object.keys(metricLabels) as Array<keyof typeof evidence.link.metrics>).map((key) => {
    const comparison = evidence.comparisons[key]
    const linkValue = evidence.link.metrics[key] ?? null
    const ocrValue = evidence.ocr.metrics[key] ?? null
    return {
      key, label: metricLabels[key], linkValue, ocrValue,
      absolute: comparison?.absolute_difference ?? null,
      relative: comparison?.relative_difference_percent ?? null,
      warning: Boolean(comparison?.warning),
    }
  }).filter((row) => row.linkValue !== null || row.ocrValue !== null || row.warning)
  const valueText = (value: number | null) => value === null ? '—' : value.toLocaleString('zh-CN')

  return <Card size="small" style={{ marginBottom: 16 }} title={<Space wrap><span>公开数据证据</span><Tag color={evidence.source_state === 'dual_source' ? 'success' : evidence.source_state === 'pending' ? 'processing' : 'warning'}>{sourceLabels[evidence.source_state] ?? evidence.source_state}</Tag>{evidence.warning_count > 0 && <Tag color="error">{evidence.warning_count} 项预警</Tag>}</Space>}>
    <Space direction="vertical" style={{ width: '100%' }}>
      <Space wrap><Typography.Text type="secondary">原链接</Typography.Text><Typography.Link href={evidence.original_url} target="_blank" rel="noreferrer" style={{ wordBreak: 'break-all' }}>{evidence.original_url}</Typography.Link></Space>
      {evidence.normalized_url && <Space wrap><Typography.Text type="secondary">规范链接</Typography.Text><Typography.Link href={evidence.normalized_url} target="_blank" rel="noreferrer" style={{ wordBreak: 'break-all' }}>{evidence.normalized_url}</Typography.Link></Space>}
      <Typography.Text type="secondary">预警阈值：相对差 ≥ {evidence.threshold_snapshot.relative_threshold_percent}% 且绝对差 ≥ {evidence.threshold_snapshot.absolute_threshold}；仅提醒人工复核，不自动驳回。</Typography.Text>
      <div><Typography.Text type="secondary">公开页面截图</Typography.Text><SubmissionEvidenceGallery submissionId={submission.id} fileIds={[evidence.screenshot_file_id]} /></div>
      <Space wrap>
        <Tag color={evidence.link.status === 'succeeded' ? 'success' : evidence.link.status === 'failed' ? 'error' : 'processing'}>链接采集：{statusLabels[evidence.link.status] ?? evidence.link.status}</Tag>
        <Tag color={evidence.ocr.status === 'succeeded' ? 'success' : evidence.ocr.status === 'failed' ? 'error' : 'processing'}>截图识别：{statusLabels[evidence.ocr.status] ?? evidence.ocr.status}</Tag>
        {evidence.compared_at && <Typography.Text type="secondary">比对时间 {new Date(evidence.compared_at).toLocaleString()}</Typography.Text>}
      </Space>
      {evidence.link.error && <Alert showIcon type="warning" message={`链接采集：${evidence.link.error}`} />}
      {evidence.ocr.error && <Alert showIcon type="warning" message={`截图识别：${evidence.ocr.error}`} />}
      {rows.length > 0 ? <Table rowKey="key" size="small" pagination={false} dataSource={rows} columns={[
        { title: '指标', dataIndex: 'label' },
        { title: '链接采集', dataIndex: 'linkValue', render: (value: number | null) => valueText(value) },
        { title: '截图识别', dataIndex: 'ocrValue', render: (value: number | null) => valueText(value) },
        { title: '绝对差', dataIndex: 'absolute', render: (value: number | null) => valueText(value) },
        { title: '相对差', dataIndex: 'relative', render: (value: number | null) => value === null ? '—' : `${value}%` },
        { title: '预警', dataIndex: 'warning', render: (value: boolean) => value ? <Tag color="error">超阈值</Tag> : <Typography.Text type="secondary">—</Typography.Text> },
      ]} /> : <Typography.Text type="secondary">暂未识别到公开互动数据；缺失字段保持为空，不会按 0 计算。</Typography.Text>}
      {evidence.warning_count > 0
        ? <Alert showIcon type="warning" message="存在逐字段差异超阈值，请结合原链接、原图和识别原文人工复核。" />
        : evidence.source_state === 'dual_source' ? <Alert showIcon type="success" message="双来源已完成逐字段比对，当前未触发差异预警。" /> : null}
      {evidence.ocr_text && <details><summary style={{ cursor: 'pointer', color: 'var(--xq-green-deep)' }}>查看 OCR 识别原文</summary><pre style={{ marginTop: 8, padding: 12, maxHeight: 220, overflow: 'auto', background: '#F7F9F8', borderRadius: 8, whiteSpace: 'pre-wrap', wordBreak: 'break-all' }}>{evidence.ocr_text}</pre></details>}
    </Space>
  </Card>
}

import { DispatchPicker } from './DispatchPicker'

export function TaskManagementPage() {
  const { admin } = useAdminAuth()
  const [tasks, setTasks] = useState<ManagedTask[]>([])
  const [taskFilter, setTaskFilter] = useState('all')
  const [pools, setPools] = useState<RewardBudgetPool[]>([])
  const [couponTemplates, setCouponTemplates] = useState<ManagedCouponTemplate[]>([])
  const [submissions, setSubmissions] = useState<ManagedTaskSubmission[]>([])
  const [rewardFailures, setRewardFailures] = useState<ManagedTaskRewardDelivery[]>([])
  const [appeals, setAppeals] = useState<ManagedTaskAppeal[]>([])
  const [riskCases, setRiskCases] = useState<ManagedTaskRiskCase[]>([])
  const [dataBatches, setDataBatches] = useState<TaskDataBatch[]>([])
  const [materialBatches, setMaterialBatches] = useState<TaskMaterialBatch[]>([])
  const [reviewReasons, setReviewReasons] = useState<TaskReviewReason[]>([])
  const [reviewAdmins, setReviewAdmins] = useState<Array<{ id: string; account: string; display_name: string }>>([])
  const [loading, setLoading] = useState(false)
  const [poolOpen, setPoolOpen] = useState(false)
  const [taskOpen, setTaskOpen] = useState(false)
  const [editingTask, setEditingTask] = useState<ManagedTask | null>(null)
  const [versionTask, setVersionTask] = useState<ManagedTask | null>(null)
  const [taskVersions, setTaskVersions] = useState<ManagedTaskVersionSummary[]>([])
  const [approvalTask, setApprovalTask] = useState<ManagedTask | null>(null)
  const [approvalDecision, setApprovalDecision] = useState<'approve' | 'reject'>('approve')
  const [reviewSubmission, setReviewSubmission] = useState<ManagedTaskSubmission | null>(null)
  const [transferSubmission, setTransferSubmission] = useState<ManagedTaskSubmission | null>(null)
  const [transitionTask, setTransitionTask] = useState<ManagedTask | null>(null)
  const [transitionAction, setTransitionAction] = useState<'pause' | 'resume' | 'close' | 'archive'>('pause')
  const [retryDelivery, setRetryDelivery] = useState<ManagedTaskRewardDelivery | null>(null)
  const [claimsTask, setClaimsTask] = useState<ManagedTask | null>(null)
  const [taskClaims, setTaskClaims] = useState<ManagedTaskClaim[]>([])
  const [claimsLoading, setClaimsLoading] = useState(false)
  const [cancelClaim, setCancelClaim] = useState<ManagedTaskClaim | null>(null)
  const [blacklist, setBlacklist] = useState<ManagedTaskBlacklist[]>([])
  const [blacklistStatus, setBlacklistStatus] = useState<'active' | 'revoked' | 'all'>('active')
  const [blacklistOpen, setBlacklistOpen] = useState(false)
  const [blacklistCandidates, setBlacklistCandidates] = useState<TaskBlacklistUserCandidate[]>([])
  const [blacklistSearching, setBlacklistSearching] = useState(false)
  const [revokeBlacklistTarget, setRevokeBlacklistTarget] = useState<ManagedTaskBlacklist | null>(null)
  const [qualifications, setQualifications] = useState<TaskCategoryQualificationItem[]>([])
  const [qualificationModuleEnabled, setQualificationModuleEnabled] = useState(true)
  const [qualificationOptions, setQualificationOptions] = useState<TaskCategoryQualificationOptions>({ courses: [], papers: [] })
  const [talentCategories, setTalentCategories] = useState<Array<{ code: string; name: string }>>([])
  const [talentLevels, setTalentLevels] = useState<Array<{ code: string; name: string }>>([])
  const [circles, setCircles] = useState<CircleRow[]>([])
  const [qualificationTarget, setQualificationTarget] = useState<TaskCategoryQualificationItem | null>(null)
  const [removeQualificationTarget, setRemoveQualificationTarget] = useState<TaskCategoryQualificationItem | null>(null)
  const blacklistSearchTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [collectorMode, setCollectorMode] = useState<TaskPublicDataCollectorState | null>(null)
  const [collectorModeDraft, setCollectorModeDraft] = useState<'server' | 'local_agent'>('server')
  const [collectorModeSaving, setCollectorModeSaving] = useState(false)
  const [exportingTaskId, setExportingTaskId] = useState<string | null>(null)
  const [exportTask, setExportTask] = useState<ManagedTask | null>(null)
  const [exportOptions, setExportOptions] = useState<TaskOrderExportOptions | null>(null)
  const [exportFields, setExportFields] = useState<string[]>([])
  const [exportOptionsLoading, setExportOptionsLoading] = useState(false)
  const [poolForm] = Form.useForm<PoolForm>()
  const [taskForm] = Form.useForm<TaskForm>()
  const [approvalForm] = Form.useForm<ApprovalForm>()
  const [submissionReviewForm] = Form.useForm<SubmissionReviewForm>()
  const [reviewTransferForm] = Form.useForm<ReviewTransferForm>()
  const [taskTransitionForm] = Form.useForm<TaskTransitionForm>()
  const [rewardRetryForm] = Form.useForm<RewardRetryForm>()
  const [cancelClaimForm] = Form.useForm<ClaimCancelForm>()
  const [blacklistForm] = Form.useForm<BlacklistForm>()
  const [blacklistRevokeForm] = Form.useForm<BlacklistRevokeForm>()
  const [qualificationForm] = Form.useForm<QualificationForm>()
  const [messageApi, contextHolder] = message.useMessage()
  const canManage = admin?.permissions.includes('task.manage') ?? false
  const canView = admin?.permissions.includes('task.view') ?? false
  const canReview = admin?.permissions.includes('task.review') ?? false
  const canFinance = admin?.permissions.includes('finance.manage') ?? false
  const canPlatformWide = admin?.roles.includes('super_admin') ?? false
  // 校区账号继承平台规则但不能删除，只能配置校区规则覆盖。
  const campusScoped = (admin?.campuses.length ?? 0) > 0

  const taskStats = useMemo(() => {
    const count = (keys: string[]) => tasks.filter((task) => keys.includes(task.status)).length
    const active = count(['published', 'scheduled', 'paused'])
    const todo = count(['draft', 'pending_approval'])
    const done = count(['ended', 'cancelled', 'closed', 'expired', 'archived'])
    return {
      total: tasks.length,
      active,
      todo,
      done,
      pending_approval: count(['pending_approval']),
      has_unpublished: tasks.filter((task) => task.has_unpublished_changes).length,
      tab_counts: { all: tasks.length, active, todo, done } as Record<string, number>,
    }
  }, [tasks])

  const filteredTasks = useMemo(
    () => (taskFilter === 'all' ? tasks : tasks.filter((task) => taskTabStatuses[taskFilter]?.includes(task.status))),
    [tasks, taskFilter],
  )

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [taskResult, poolResult, couponTemplateResult, submittedResult, reviewingResult, rewardFailureResult, appealResult, riskResult, batchResult, reasonResult, blacklistResult, qualificationResult, materialBatchResult] = await Promise.all([listManagedTasks(), listRewardBudgetPools(), listRewardCouponTemplates(), canReview ? listTaskSubmissions('submitted') : Promise.resolve({ items: [] }), canReview ? listTaskSubmissions('reviewing') : Promise.resolve({ items: [] }), canReview ? listTaskRewardDeliveries('failed') : Promise.resolve({ items: [] }), canReview ? listTaskAppeals() : Promise.resolve({ items: [] }), canReview ? listTaskRiskCases() : Promise.resolve({ items: [] }), canManage ? listTaskDataBatches() : Promise.resolve({ items: [] }), canReview ? listTaskReviewReasons() : Promise.resolve({ items: [], reviewers: [] }), canView ? listTaskBlacklist(blacklistStatus) : Promise.resolve({ items: [] }), canView ? listTaskCategoryQualifications() : Promise.resolve({ module_enabled: true, items: [] }), canManage ? listTaskMaterialBatches() : Promise.resolve({ items: [] })])
      setTasks(taskResult.items)
      setPools(poolResult.items)
      setCouponTemplates(couponTemplateResult.items)
      setSubmissions([...reviewingResult.items, ...submittedResult.items])
      setRewardFailures(rewardFailureResult.items)
      setAppeals(appealResult.items)
      setRiskCases(riskResult.items)
      setDataBatches(batchResult.items)
      setMaterialBatches(materialBatchResult.items)
      setReviewReasons(reasonResult.items)
      setReviewAdmins(reasonResult.reviewers)
      setBlacklist(blacklistResult.items)
      setQualifications(qualificationResult.items)
      setQualificationModuleEnabled(qualificationResult.module_enabled)
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '任务数据加载失败。') }
    finally { setLoading(false) }
  }, [blacklistStatus, canManage, canReview, canView, messageApi])
  useEffect(() => { void load() }, [load])
  const loadCollectorMode = useCallback(async () => {
    if (!canView) return
    try {
      const state = await getTaskPublicDataCollector()
      setCollectorMode(state)
      setCollectorModeDraft(state.mode)
    } catch {
      // 采集模式是辅助信息，加载失败不阻塞任务管理主流程。
    }
  }, [canView])
  useEffect(() => { void loadCollectorMode() }, [loadCollectorMode])
  const applyCollectorMode = async () => {
    if (!collectorMode || collectorModeDraft === collectorMode.mode) return
    setCollectorModeSaving(true)
    try {
      const label = collectorModeDraft === 'local_agent' ? '本地 Agent' : '线上服务器'
      const state = await updateTaskPublicDataCollector(collectorModeDraft, `管理员在任务管理页切换公开数据采集模式为${label}。`)
      setCollectorMode(state)
      setCollectorModeDraft(state.mode)
      messageApi.success(state.dispatched ? `已切换到${label}，并重新投递 ${state.dispatched} 条待采集任务。` : `已切换到${label}。`)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '切换采集模式失败。')
    } finally {
      setCollectorModeSaving(false)
    }
  }
  useEffect(() => {
    void import('../../api/talent').then(({ getTalentMeta }) => getTalentMeta())
      .then((meta) => {
        setTalentCategories(meta.task_categories.map((item) => ({ code: item.code, name: item.name })))
        setTalentLevels(meta.levels.map((item) => ({ code: item.code, name: item.name })))
      })
      .catch(() => { setTalentCategories([]); setTalentLevels([]) })
  }, [])
  useEffect(() => {
    if (!canManage) return
    void listCircles().then(({ items }) => setCircles(items)).catch(() => setCircles([]))
  }, [canManage])

  const openCreateTask = () => {
    if (!canManage) {
      messageApi.warning('当前角色没有任务管理权限，不能新建任务。')
      return
    }
    setEditingTask(null)
    taskForm.resetFields()
    setTaskOpen(true)
  }

  const openEditTask = (task: ManagedTask) => {
    if (!canManage) {
      messageApi.warning('当前角色没有任务管理权限，不能编辑任务。')
      return
    }
    const pointsIndex = task.rewards.findIndex((reward) => reward.type === 'points')
    const walletIndex = task.rewards.findIndex((reward) => reward.type === 'wallet_balance')
    const couponIndex = task.rewards.findIndex((reward) => reward.type === 'coupon')
    const bindingFor = (sequence: number) => task.reward_budget_bindings?.find((binding) => binding.reward_sequence === sequence)?.budget_pool_id
    const localDateTime = (value: string) => value ? new Date(value).toISOString().slice(0, 16) : ''
    setEditingTask(task)
    taskForm.setFieldsValue({
      project_name: task.project_name ?? undefined,
      cover_images: task.cover_image_url ? [{ url: task.cover_image_url, alt: task.title, sort_order: 0 }] : [],
      title: task.title,
      description: task.description,
      category: task.category,
      circle_id: task.circle_id ?? undefined,
      is_platform_wide: task.is_platform_wide,
      dispatch_accept: task.dispatch_accept ?? 'race',
      dispatch_strategy: task.dispatch_strategy ?? 'user',
      dispatch_mode: task.dispatch_mode ?? 'public',
      assignee_ids: task.assignee_ids ?? [],
      talent_only: task.talent_only ?? false,
      talent_category_code: task.talent_category_code ?? undefined,
      min_level_code: task.min_level_code ?? undefined,
      publisher_alias: task.publisher_alias ?? '',
      hide_material_pack_before_claim: task.hide_material_pack_before_claim ?? false,
      tags: task.tags ?? [],
      task_type: task.task_type,
      supported_devices: task.supported_devices ?? ['android', 'ios'],
      points: task.rewards[pointsIndex]?.points ?? 1,
      points_pool_id: pointsIndex >= 0 ? bindingFor(pointsIndex + 1) : undefined,
      wallet_amount: walletIndex >= 0 ? task.rewards[walletIndex]?.balance_amount : undefined,
      wallet_pool_id: walletIndex >= 0 ? bindingFor(walletIndex + 1) : undefined,
      coupon_template_id: couponIndex >= 0 ? task.rewards[couponIndex]?.coupon_template_id : undefined,
      coupon_quantity: couponIndex >= 0 ? task.rewards[couponIndex]?.quantity ?? 1 : undefined,
      coupon_pool_id: couponIndex >= 0 ? bindingFor(couponIndex + 1) : undefined,
      quota: task.reward_quota_total,
      virtual_view_count: task.virtual_view_count ?? 0,
      public_data_verification_enabled: task.public_data_verification?.enabled ?? false,
      public_data_relative_threshold: task.public_data_verification?.relative_threshold_percent ?? 20,
      public_data_absolute_threshold: task.public_data_verification?.absolute_threshold ?? 10,
      progress_target: task.progress_target ?? 1,
      progress_event_type: task.progress_event_type ?? undefined,
      data_batch_id: task.data_batch?.id,
      batch_platform: task.account_batch?.platform,
      batch_limit: task.account_batch?.limit ?? 10,
      batch_followers: task.account_batch?.followers ?? 0,
      material_batch_id: task.material_batch?.id,
      material_release_policy: (task.material_batch?.release_policy as 'usage_based' | 'always_release' | 'always_void' | undefined) ?? 'usage_based',
      completion_window_hours: task.completion_window_hours,
      submission_limit: task.submission_limit,
      review_deadline_hours: task.review_deadline_hours,
      starts_at: localDateTime(task.claim_starts_at),
      claim_ends_at: localDateTime(task.claim_ends_at),
      submit_ends_at: localDateTime(task.submit_ends_at),
      steps: task.steps,
    })
    setTaskOpen(true)
  }

  const openVersions = async (task: ManagedTask) => {
    setVersionTask(task)
    try { setTaskVersions(await listManagedTaskVersions(task.id)) }
    catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '版本记录加载失败。') }
  }

  const createPool = async (values: PoolForm) => {
    if (!canFinance) {
      messageApi.warning('当前角色没有财务管理权限，不能新建预算池。')
      return
    }
    if (values.asset_type === 'coupon' && !values.coupon_template_id) {
      messageApi.error('优惠券预算池必须选择优惠券模板。')
      return
    }
    setSubmitting(true)
    try {
      await verifyAdminRecent(values.password, values.mfa_code)
      await createRewardBudgetPool(values)
      setPoolOpen(false); poolForm.resetFields(); await load(); messageApi.success('预算池已创建。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '预算池创建失败。') }
    finally { setSubmitting(false) }
  }

  const saveTask = async (values: TaskForm) => {
    if (!canManage) {
      messageApi.warning('当前角色没有任务管理权限，不能保存任务。')
      return
    }
    if (values.wallet_amount && !values.wallet_pool_id) {
      messageApi.error('填写余额奖励后，必须选择余额预算池；如不发放余额，请清空“每次余额”。')
      return
    }
    if (!values.wallet_amount && values.wallet_pool_id) {
      messageApi.error('选择余额预算池后，必须填写每次余额奖励。')
      return
    }
    const hasCouponReward = !!(values.coupon_template_id || values.coupon_pool_id)
    if (hasCouponReward && (!values.coupon_template_id || !values.coupon_pool_id || !values.coupon_quantity)) {
      messageApi.error('发放优惠券时必须同时选择模板、填写每次数量并绑定同模板预算池。')
      return
    }

    const startsAt = new Date(values.starts_at)
    const claimEndsAt = new Date(values.claim_ends_at)
    const submitEndsAt = new Date(values.submit_ends_at)
    if ([startsAt, claimEndsAt, submitEndsAt].some((value) => Number.isNaN(value.getTime()))) {
      messageApi.error('请完整填写领取开始、领取截止和提交截止时间。')
      return
    }
    if (!(startsAt < claimEndsAt && claimEndsAt <= submitEndsAt)) {
      messageApi.error('时间必须满足：领取开始 < 领取截止 ≤ 提交截止。')
      return
    }

    try {
      await validateTaskSteps(values.steps)
    } catch (cause) {
      messageApi.error(cause instanceof Error ? cause.message : '请检查任务步骤配置。')
      return
    }
    const rewards: Array<Record<string, unknown>> = [{ type: 'points', points: values.points }]
    const rewardBudgets = [{ reward_sequence: 1, budget_pool_id: values.points_pool_id }]
    if (values.wallet_amount && values.wallet_pool_id) {
      rewards.push({ type: 'wallet_balance', balance_amount: values.wallet_amount })
      rewardBudgets.push({ reward_sequence: 2, budget_pool_id: values.wallet_pool_id })
    }
    if (hasCouponReward && values.coupon_template_id && values.coupon_pool_id && values.coupon_quantity) {
      rewards.push({ type: 'coupon', coupon_template_id: values.coupon_template_id, quantity: values.coupon_quantity })
      rewardBudgets.push({ reward_sequence: rewards.length, budget_pool_id: values.coupon_pool_id })
    }
    setSubmitting(true)
    const payload = {
        business_scenario: 'platform_task', project_name: values.project_name?.trim() || null, cover_image_url: values.cover_images[0]?.url ?? null,
        supported_devices: values.supported_devices, visibility: 'public', category: values.category, task_type: values.task_type, participation_mode: 'claim_and_submit',
        verification_mode: 'manual', title: values.title, description: values.description,
        tags: [...new Set((values.tags ?? []).map((tag) => tag.trim()).filter(Boolean))], rewards,
        reward_budgets: rewardBudgets, reward_quota_total: values.quota, reward_quota_per_cycle: values.task_type === 'one_time' ? null : values.quota,
        virtual_view_count: values.virtual_view_count, is_platform_wide: values.is_platform_wide, talent_only: Boolean(values.talent_only),
        dispatch_strategy: values.dispatch_mode === 'assigned' ? values.dispatch_strategy : undefined,
        dispatch_accept: values.dispatch_mode === 'assigned' ? values.dispatch_accept : undefined,
        dispatch_mode: values.dispatch_mode ?? 'public',
        assignee_ids: values.dispatch_mode === 'assigned' ? values.assignee_ids : undefined,
        circle_id: values.circle_id || null,
        public_data_verification: {
          enabled: Boolean(values.public_data_verification_enabled),
          relative_threshold_percent: values.public_data_relative_threshold ?? 20,
          absolute_threshold: values.public_data_absolute_threshold ?? 10,
        },
        talent_category_code: values.talent_only ? (values.talent_category_code ?? null) : null,
        min_level_code: values.talent_only ? (values.min_level_code ?? null) : null,
        publisher_alias: values.publisher_alias?.trim() || null,
        hide_material_pack_before_claim: Boolean(values.hide_material_pack_before_claim),
        progress_target: values.progress_target || 1, progress_event_type: values.progress_event_type?.trim() || null,
        data_batch_id: values.data_batch_id || null,
        ...(values.batch_platform ? {batch_platform:values.batch_platform,batch_limit:values.batch_limit??10,batch_followers:values.batch_followers??0} : {}),
        material_batch_id: values.material_batch_id || null,
        material_release_policy: values.material_batch_id ? (values.material_release_policy ?? null) : null,
        review_deadline_hours: values.review_deadline_hours, appeal_deadline_days: 7, appeal_limit: 1,
        completion_window_hours: values.completion_window_hours, submission_limit: values.submission_limit,
        attachment_rules: { max_count: 20, max_images: 20, max_image_bytes: 10485760 }, steps: values.steps,
        claim_starts_at: startsAt.toISOString(), claim_ends_at: claimEndsAt.toISOString(),
        submit_ends_at: submitEndsAt.toISOString(), rules: [],
    }
    try {
      if (editingTask) await updateManagedTask(editingTask.id, payload, editingTask.version)
      else await createManagedTask(payload)
      setTaskOpen(false); setEditingTask(null); taskForm.resetFields(); await load(); messageApi.success(editingTask ? '已生成新的任务草稿版本。' : '任务草稿已创建。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : editingTask ? '任务版本保存失败。' : '任务草稿创建失败。') }
    finally { setSubmitting(false) }
  }

  const publish = async (task: ManagedTask) => {
    if (!canManage) {
      messageApi.warning('当前角色没有任务管理权限，不能发布任务。')
      return
    }
    Modal.confirm({
      title: `发布“${task.title}”`, content: '发布会原子锁定所有奖励预算；任一组件不足都会整体失败。',
      onOk: async () => {
        const result = await publishManagedTask(task.id, '后台确认内容与预算后发布。'); await load()
        messageApi.success(result.status === 'pending_approval' ? '已提交财务二次复核，暂未锁定预算。' : '任务已发布或进入排期。')
      },
    })
  }

  const reviewApproval = async (values: ApprovalForm) => {
    if (!approvalTask) return
    if (!canFinance) {
      messageApi.warning('当前角色没有财务管理权限，不能复核任务发布。')
      return
    }
    setSubmitting(true)
    try {
      await verifyAdminRecent(values.password, values.mfa_code)
      await reviewManagedTaskPublish(approvalTask.id, approvalDecision, values.note)
      setApprovalTask(null); approvalForm.resetFields(); await load()
      messageApi.success(approvalDecision === 'approve' ? '财务复核已批准，任务可继续发布。' : '财务复核已拒绝。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '财务复核失败。') }
    finally { setSubmitting(false) }
  }

  const submitReview = async (values: SubmissionReviewForm) => {
    if (!reviewSubmission) return
    if (!canReview) {
      messageApi.warning('当前角色没有任务审核权限，不能处理任务提交。')
      return
    }
    setSubmitting(true)
    try {
      const scope = reviewSubmission.revision_step_ids?.length ? reviewSubmission.revision_step_ids : reviewSubmission.task_steps.map((step) => step.id)
      const stepResults = scope.map((stepId) => ({ step_id: stepId, decision: values.step_results?.[stepId]?.decision ?? 'approve', reason_code: values.step_results?.[stepId]?.reason_code ?? null, note: values.step_results?.[stepId]?.note ?? null }))
      const decision = scope.length ? (stepResults.some((item) => item.decision === 'reject') ? 'reject' : 'approve') : values.decision
      if (!decision) return messageApi.warning('请先选择审核结论。')
      const reason = !scope.length && decision === 'reject' ? values.reason_code ?? null : null
      await reviewTaskSubmission(reviewSubmission.id, decision, reason, values.note?.trim() || '', stepResults, { play_count: values.play_count ?? null, view_count: values.view_count ?? null })
      setReviewSubmission(null); submissionReviewForm.resetFields(); await load()
      messageApi.success(decision === 'approve' ? '审核通过，奖励进入独立发放流程。' : scope.length ? '已驳回失败步骤，补交时会复用其他已通过材料。' : '已驳回，用户可按说明补交材料。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '任务提交审核失败。') }
    finally { setSubmitting(false) }
  }

  const releaseReview = (item: ManagedTaskSubmission) => Modal.confirm({ title: '释放审核任务', content: '释放后该提交回到待接单队列，操作会写入审计日志。', okText: '确认释放', cancelText: '取消', onOk: async () => { await releaseTaskSubmissionReview(item.id, '当前审核员释放任务，由其他审核员继续处理。'); await load(); messageApi.success('审核任务已释放。') } })

  const transferReview = async (values: ReviewTransferForm) => {
    if (!transferSubmission) return
    setSubmitting(true)
    try { await transferTaskSubmissionReview(transferSubmission.id, values.target_admin_id, values.reason); setTransferSubmission(null); reviewTransferForm.resetFields(); await load(); messageApi.success('审核任务已转派。') }
    catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '审核任务转派失败。') }
    finally { setSubmitting(false) }
  }

  const openSubmissionReview = async (item: ManagedTaskSubmission) => {
    if (!canReview) return messageApi.warning('当前角色没有任务审核权限。')
    setSubmitting(true)
    try {
      const reviewing = await startTaskSubmissionReview(item.id)
      setReviewSubmission(reviewing)
      submissionReviewForm.resetFields()
      submissionReviewForm.setFieldsValue({ play_count: reviewing.play_count, view_count: reviewing.view_count })
      setSubmissions((current) => current.map((submission) => submission.id === item.id ? { ...submission, ...reviewing } : submission))
      if (item.status === 'submitted') {
        messageApi.success('已接单并开始审核，用户不能再撤回本次提交。')
      }
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '开始审核失败，请刷新队列后重试。') }
    finally { setSubmitting(false) }
  }

  const openTaskTransition = (task: ManagedTask, action: 'pause' | 'resume' | 'close' | 'archive') => {
    setTransitionTask(task)
    setTransitionAction(action)
    taskTransitionForm.setFieldsValue({
      reason: '',
      existing_claim_policy: action === 'close' ? 'continue' : undefined,
    })
  }

  const submitTaskTransition = async (values: TaskTransitionForm) => {
    if (!transitionTask) return
    setSubmitting(true)
    try {
      await transitionManagedTask(transitionTask.id, transitionAction, values.reason, transitionAction === 'close' ? values.existing_claim_policy : undefined)
      setTransitionTask(null); taskTransitionForm.resetFields(); await load()
      messageApi.success(({ pause: '任务已暂停领取。', resume: '任务已恢复。', close: '任务已关闭，未分配预算已释放。', archive: '任务已归档。' } as const)[transitionAction])
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '任务状态变更失败。') }
    finally { setSubmitting(false) }
  }

  const submitRewardRetry = async (values: RewardRetryForm) => {
    if (!retryDelivery) return
    setSubmitting(true)
    try {
      const result = await retryTaskRewardDelivery(retryDelivery.id, values.reason)
      setRetryDelivery(null); rewardRetryForm.resetFields(); await load()
      messageApi.success(result.status === 'delivered' ? '奖励已补发到账。' : '已重新进入奖励发放队列。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '奖励重试失败。') }
    finally { setSubmitting(false) }
  }

  const systemExportKeys = new Set(exportOptions?.system_fields.map((field) => field.key) ?? [])
  const submissionExportKeys = new Set(exportOptions?.submission_fields.map((field) => field.key) ?? [])
  const openExport = async (task: ManagedTask) => {
    setExportTask(task)
    setExportOptions(null)
    setExportFields([])
    setExportOptionsLoading(true)
    try {
      const options = await getTaskOrderExportOptions(task.id)
      setExportOptions(options)
      setExportFields(options.default_fields)
    } catch (error) {
      setExportTask(null)
      messageApi.error(error instanceof ApiError ? error.message : '导出字段加载失败。')
    } finally {
      setExportOptionsLoading(false)
    }
  }
  const confirmExport = async () => {
    if (!exportTask || exportingTaskId) return
    if (!exportFields.length) {
      messageApi.warning('请至少选择一个导出字段。')
      return
    }
    const task = exportTask
    const selectedFields = [...exportFields]
    setExportingTaskId(task.id)
    const loadingKey = `task-orders-export-${task.id}`
    messageApi.open({ key: loadingKey, type: 'loading', content: `正在导出「${task.title}」的订单，请稍候…`, duration: 0 })
    try {
      const blob = await downloadTaskOrders(task.id, selectedFields)
      const url = URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `任务订单-${task.title.replace(/[\\/:*?"<>|]/g, '_')}-${new Date().toISOString().slice(0, 10)}.csv`
      document.body.appendChild(link)
      link.click()
      link.remove()
      URL.revokeObjectURL(url)
      messageApi.destroy(loadingKey)
      setExportTask(null)
      messageApi.success('任务订单已导出。')
    } catch (error) {
      messageApi.destroy(loadingKey)
      messageApi.error(error instanceof ApiError ? error.message : '任务订单导出失败。')
    } finally {
      setExportingTaskId(null)
    }
  }

  const openTaskClaims = async (task: ManagedTask) => {
    setClaimsTask(task)
    setTaskClaims([])
    setClaimsLoading(true)
    try {
      setTaskClaims((await listManagedTaskClaims({ task_id: task.id, page_size: 100 })).items)
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '任务领取记录加载失败。') }
    finally { setClaimsLoading(false) }
  }

  const refreshTaskClaims = async () => {
    if (!claimsTask) return
    try { setTaskClaims((await listManagedTaskClaims({ task_id: claimsTask.id, page_size: 100 })).items) }
    catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '任务领取记录刷新失败。') }
  }

  const exportClaimMaterials = async (task: ManagedTask) => {
    const loadingKey = `task-claims-export-${task.id}`
    setExportingTaskId(task.id)
    messageApi.open({ key: loadingKey, type: 'loading', content: `正在导出「${task.title}」的账号与素材对照表…`, duration: 0 })
    try {
      const blob = await downloadTaskClaimMaterials(task.id)
      const url = URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `任务素材对照-${task.title.replace(/[\\/:*?"<>|]/g, '_')}-${new Date().toISOString().slice(0, 10)}.csv`
      document.body.appendChild(link)
      link.click()
      link.remove()
      URL.revokeObjectURL(url)
      messageApi.destroy(loadingKey)
      messageApi.success('账号与素材对照表已导出。')
    } catch (cause) {
      messageApi.destroy(loadingKey)
      messageApi.error(cause instanceof ApiError ? cause.message : '对照表导出失败。')
    } finally { setExportingTaskId(null) }
  }

  const submitCancelClaim = async (values: ClaimCancelForm) => {
    if (!cancelClaim) return
    if (!canManage) { messageApi.warning('当前角色没有任务管理权限，不能取消用户任务。'); return }
    setSubmitting(true)
    try {
      await cancelManagedTaskClaim(cancelClaim.id, values.reason)
      setCancelClaim(null); cancelClaimForm.resetFields()
      await refreshTaskClaims(); await load()
      messageApi.success('已取消该用户任务，奖励预留与名额已释放。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '取消用户任务失败。') }
    finally { setSubmitting(false) }
  }

  const searchBlacklistUsers = async (keyword: string) => {
    setBlacklistSearching(true)
    try { setBlacklistCandidates((await searchTaskBlacklistUsers(keyword.trim())).items.filter((user) => !user.blacklisted)) }
    catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '用户搜索失败。') }
    finally { setBlacklistSearching(false) }
  }

  const scheduleBlacklistSearch = (keyword: string) => {
    if (blacklistSearchTimer.current) clearTimeout(blacklistSearchTimer.current)
    blacklistSearchTimer.current = setTimeout(() => { void searchBlacklistUsers(keyword) }, 300)
  }

  const openBlacklistModal = () => {
    if (!canManage) { messageApi.warning('当前角色没有任务管理权限，不能维护任务黑名单。'); return }
    blacklistForm.resetFields()
    setBlacklistCandidates([])
    setBlacklistOpen(true)
    void searchBlacklistUsers('')
  }

  const submitBlacklist = async (values: BlacklistForm) => {
    setSubmitting(true)
    try {
      await addTaskBlacklist({
        user_id: values.user_id,
        reason: values.reason,
        ends_at: values.ends_at ? new Date(values.ends_at).toISOString() : null,
      })
      setBlacklistOpen(false); blacklistForm.resetFields(); setBlacklistCandidates([])
      await load()
      messageApi.success('已加入任务黑名单，该用户不能继续领取任务。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '加入任务黑名单失败。') }
    finally { setSubmitting(false) }
  }

  const submitRevokeBlacklist = async (values: BlacklistRevokeForm) => {
    if (!revokeBlacklistTarget) return
    setSubmitting(true)
    try {
      await revokeTaskBlacklist(revokeBlacklistTarget.id, values.reason)
      setRevokeBlacklistTarget(null); blacklistRevokeForm.resetFields(); await load()
      messageApi.success('已解除该用户的任务黑名单。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '解除任务黑名单失败。') }
    finally { setSubmitting(false) }
  }

  const openQualificationModal = async (item: TaskCategoryQualificationItem) => {
    if (!canManage) { messageApi.warning('当前角色没有任务管理权限，不能配置分类接单门槛。'); return }
    setQualificationTarget(item)
    qualificationForm.setFieldsValue({
      course_id: item.requirement?.course?.id,
      paper_id: item.requirement?.paper?.id,
      validity_days: item.requirement?.validity_days ?? undefined,
    })
    if (qualificationOptions.courses.length === 0 && qualificationOptions.papers.length === 0) {
      try { setQualificationOptions(await listTaskCategoryQualificationOptions()) }
      catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '课程包与试卷选项加载失败。') }
    }
  }

  const submitQualification = async (values: QualificationForm) => {
    if (!qualificationTarget) return
    setSubmitting(true)
    try {
      await saveTaskCategoryQualification(qualificationTarget.category, {
        course_id: values.course_id,
        paper_id: values.paper_id,
        validity_days: values.validity_days ?? null,
      })
      setQualificationTarget(null); qualificationForm.resetFields(); await load()
      messageApi.success('已保存该分类的课程学习与考试要求。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '保存分类接单门槛失败。') }
    finally { setSubmitting(false) }
  }

  const submitRemoveQualification = async () => {
    if (!removeQualificationTarget) return
    setSubmitting(true)
    try {
      await removeTaskCategoryQualification(removeQualificationTarget.category)
      setRemoveQualificationTarget(null); await load()
      messageApi.success('已解除该分类的课程与考试关联，该分类任务恢复直接接单。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '解除分类关联失败。') }
    finally { setSubmitting(false) }
  }

  return <>
    {contextHolder}
    <Spin spinning={exportingTaskId !== null} fullscreen tip="正在导出订单，请稍候…" />
    <div className="page-heading"><div><Typography.Text className="eyebrow">校园任务管理</Typography.Text><Typography.Title level={2}>任务与奖励预算</Typography.Title><Typography.Paragraph type="secondary">草稿版本不可覆盖；发布时由服务端重新计算并全量锁定积分、优惠券和余额预算。</Typography.Paragraph></div><Space>{canFinance && <Button icon={<PlusOutlined />} onClick={() => setPoolOpen(true)}>新建预算池</Button>}{canManage && <Button type="primary" icon={<PlusOutlined />} onClick={openCreateTask}>新建任务</Button>}</Space></div>
    <Alert showIcon type="info" message="单次余额奖励超过 200 元或任务余额总预算超过 5000 元时，先由另一位财务管理员复核；批准后再次发布才会原子锁定全部预算。" />
    {canView && collectorMode && <Card bordered={false} style={{ marginTop: 16 }} title={<Space wrap><span>公开数据采集模式</span><Tag color={collectorMode.mode === 'server' ? 'blue' : 'purple'}>{collectorMode.mode === 'server' ? '线上服务器' : '本地 Agent'}</Tag></Space>} extra={<Typography.Text type="secondary">切换只影响后续采集，不改变已完成的证据</Typography.Text>}>
      <Space direction="vertical" size={12} style={{ width: '100%' }}>
        <Radio.Group value={collectorModeDraft} onChange={(event) => setCollectorModeDraft(event.target.value as 'server' | 'local_agent')} disabled={!canManage}>
          <Radio.Button value="server">线上服务器采集</Radio.Button>
          <Radio.Button value="local_agent">本地 Agent 采集</Radio.Button>
        </Radio.Group>
        {collectorModeDraft === 'local_agent' && !collectorMode.agent_configured && <Alert showIcon type="warning" message="尚未配置 TASK_PUBLIC_DATA_AGENT_TOKEN，本地 Agent 启动后会收到 503，暂时不能切换。" />}
        {collectorModeDraft === 'server' && !collectorMode.server_enabled && <Alert showIcon type="warning" message="线上采集总开关 TASK_PUBLIC_DATA_COLLECTOR_ENABLED 当前为关闭状态，切回线上后任务会标记为未启用采集。" />}
        <Typography.Text type="secondary">{collectorModeDraft === 'local_agent' ? `任务只下发给本地 Agent，线上服务器不访问小红书；租约 ${collectorMode.agent_lease_seconds} 秒，最多重试 ${collectorMode.agent_max_attempts} 次。` : '由线上队列访问小红书公开页面，并受全局限流、单用户限流和失败率熔断保护。'}</Typography.Text>
        <Space wrap>
          <Tag>待采集 {collectorMode.stats.pending}</Tag>
          <Tag color="processing">采集中 {collectorMode.stats.running}</Tag>
          <Tag color={collectorMode.stats.failed_24h > 0 ? 'warning' : 'default'}>24 小时失败 {collectorMode.stats.failed_24h}</Tag>
          {collectorMode.updated_at && <Typography.Text type="secondary">最近切换：{new Date(collectorMode.updated_at).toLocaleString()}</Typography.Text>}
        </Space>
        {canManage && <Button type="primary" loading={collectorModeSaving} disabled={collectorModeDraft === collectorMode.mode} onClick={() => void applyCollectorMode()}>应用切换</Button>}
      </Space>
    </Card>}
    <TaskDataBatchPanel canManage={canManage} onChanged={load} />
    <TaskMaterialBatchPanel canManage={canManage} onChanged={load} />
    <Card bordered={false} style={{ marginTop: 16 }} title="平台预算池">
      <Table rowKey="id" loading={loading} dataSource={pools} pagination={false} columns={[
        { title: '名称', dataIndex: 'name' }, { title: '类型', dataIndex: 'asset_type', render: (value: string) => ({ points: '积分', wallet_cash: '余额', coupon: '优惠券' } as Record<string, string>)[value] ?? value },
        { title: '优惠券模板', dataIndex: 'coupon_template_id', render: (value: string | null) => value ? couponTemplates.find((item) => item.id === value)?.name ?? value : '—' }, { title: '总量', dataIndex: 'total_amount' },
        { title: '已锁定', dataIndex: 'locked_amount' }, { title: '可用', dataIndex: 'available_amount' }, { title: '版本', dataIndex: 'version' },
      ]} />
    </Card>
    <div className="xq-stats" style={{ gridTemplateColumns: 'repeat(4, 1fr)', margin: '16px 0 0' }}>
      <StatCard title="任务总数" value={taskStats.total} delta="全部任务" />
      <StatCard title="进行中" value={taskStats.active} delta="发布/排期/暂停" valueColor="var(--xq-green-deep)" />
      <StatCard title="待财务复核" value={taskStats.pending_approval} delta="等待二次复核" valueColor="var(--xq-warning)" />
      <StatCard title="待发布版本" value={taskStats.has_unpublished} delta="编辑后未发布" valueColor="var(--xq-danger)" />
    </div>
    <Card bordered={false} style={{ marginTop: 16 }} title="任务生命周期与版本">
      <Tabs
        activeKey={taskFilter}
        onChange={(key) => setTaskFilter(key)}
        style={{ marginBottom: 16 }}
        items={taskTabs.map((tab) => ({ key: tab.key, label: `${tab.label} ${taskStats.tab_counts[tab.key] ?? 0}` }))}
      />
      <Table rowKey="id" loading={loading} dataSource={filteredTasks} pagination={false} columns={[
        { title: '任务', dataIndex: 'title', render: (value: string, item: ManagedTask) => <Space direction="vertical" size={0}><strong>{value}</strong>{item.dispatch_mode === 'assigned' && <Tag color="blue">指定派发 · {item.assignee_ids?.length} 人</Tag>}
          {canManage && item.status === 'published' && item.declined_ids?.map(from => <Button key={from} size="small" onClick={()=>{
            let to = ''
            Modal.confirm({ title:'补派已拒绝的名额', content:<Space direction="vertical"><span>已拒绝 UID {from}</span>
              <Input placeholder="替补用户 UID" onChange={e=>{to=e.target.value.trim().toUpperCase()}}/></Space>,
              okText:'确认补派', cancelText:'取消', onOk:async()=>{
                try {
                  await adminRequest('/admin/tasks/'+item.id+'/replace-invite',{method:'POST',body:JSON.stringify({from,to})})
                  messageApi.success('补派成功')
                  await load()
                } catch (error) { messageApi.error(error instanceof Error ? error.message : '补派失败'); throw error }
              }})
          }}>已拒绝 · 补派 {from.slice(-6)}</Button>)}
          <Typography.Text type="secondary">v{item.task_version.version_no} · {businessLabel(taskVersionChangeTypeLabels, item.task_version.change_type)}</Typography.Text></Space> },
        { title: '分类', dataIndex: 'category', render: (value: string) => taskCategoryLabels[value] ?? value }, { title: '奖励次数', dataIndex: 'reward_quota_total' },
        { title: '状态', dataIndex: 'status', render: (value: string, item: ManagedTask) => { const meta = taskStatusMeta[value] ?? { label: '未识别状态', color: 'default' }; return <Space direction="vertical" size={0}><Space size={4}><Tag color={meta.color}>{meta.label}</Tag>{item.is_platform_wide && <Tag color="blue">平台投放</Tag>}{item.circle && <Tag color="purple">圈子 · {item.circle.name}</Tag>}{item.has_unpublished_changes && <Tag color="gold">待发布版本</Tag>}</Space>{item.publish_approval && <Typography.Text type="secondary">财务复核：{businessLabel(approvalStatusLabels, item.publish_approval.status)}</Typography.Text>}</Space> } },
        { title: '操作', render: (_: unknown, item: ManagedTask) => <Space wrap>
          {canManage && <Button icon={<EditOutlined />} disabled={!['draft', 'pending_approval', 'published', 'scheduled', 'paused'].includes(item.status)} onClick={() => openEditTask(item)}>编辑新版本</Button>}
          <Button icon={<HistoryOutlined />} onClick={() => void openVersions(item)}>版本记录</Button>
          {(canView || canManage) && <Button onClick={() => void openTaskClaims(item)}>领取记录</Button>}
          {canView && <Button icon={<DownloadOutlined />} loading={exportingTaskId === item.id} onClick={() => void openExport(item)}>{exportingTaskId === item.id ? '导出中…' : '导出订单'}</Button>}
          {canManage && <Button icon={<RocketOutlined />} disabled={item.status !== 'draft' && item.publish_approval?.status !== 'approved'} onClick={() => void publish(item)}>{item.publish_approval?.status === 'approved' ? '复核后发布' : '发布并锁定预算'}</Button>}
          {canManage && ['published', 'scheduled'].includes(item.status) && <Button onClick={() => openTaskTransition(item, 'pause')}>暂停发布</Button>}
          {canManage && item.status === 'paused' && <Button type="primary" ghost onClick={() => openTaskTransition(item, 'resume')}>恢复发布</Button>}
          {canManage && ['draft', 'scheduled', 'published', 'paused'].includes(item.status) && <Button danger onClick={() => openTaskTransition(item, 'close')}>结束任务</Button>}
          {canManage && ['closed', 'expired'].includes(item.status) && <Button onClick={() => openTaskTransition(item, 'archive')}>归档</Button>}
          {canFinance && item.publish_approval?.status === 'pending' && <><Button icon={<CheckOutlined />} onClick={() => { setApprovalDecision('approve'); setApprovalTask(item) }}>批准</Button><Button danger icon={<CloseOutlined />} onClick={() => { setApprovalDecision('reject'); setApprovalTask(item) }}>拒绝</Button></>}
        </Space> },
      ]} />
    </Card>
    {canView && <Card bordered={false} style={{ marginTop: 16 }} title="任务分类接单门槛（学习 + 考试）" extra={canManage ? <Typography.Text type="secondary">按需配置，未关联的分类不影响接单</Typography.Text> : null}>
      <Alert showIcon type="info" message="关联课程包和试题后，该分类的所有任务需先完成课程包全部课时学习并通过考试才能接单；解除关联后恢复直接接单。" style={{ marginBottom: 16 }} />
      {!qualificationModuleEnabled && <Alert showIcon type="warning" message="培训考核模块当前未开启，已关联的学习与考试要求不会生效，请先在模块管理中开启。" style={{ marginBottom: 16 }} />}
      <Table rowKey="category" loading={loading} dataSource={qualifications} pagination={false} columns={[
        { title: '任务分类', render: (_: unknown, item: TaskCategoryQualificationItem) => <Space direction="vertical" size={0}><strong>{item.label}</strong><Typography.Text type="secondary">{item.category}</Typography.Text></Space> },
        {
          title: '规则状态',
          render: (_: unknown, item: TaskCategoryQualificationItem) => {
            if (!item.requirement) return <Typography.Text type="secondary">未配置</Typography.Text>
            const meta = item.requirement.status === 'published'
              ? { color: 'green', label: '生效中' }
              : item.requirement.status === 'disabled' ? { color: 'default', label: '已停用' } : { color: 'orange', label: '草稿' }
            return <Space size={4} wrap><Tag color={meta.color}>{meta.label}</Tag>{item.requirement.scope === 'platform' && <Tag color="blue">{campusScoped ? '平台规则（本校区继承）' : '平台规则'}</Tag>}</Space>
          },
        },
        {
          title: '关联课程包',
          render: (_: unknown, item: TaskCategoryQualificationItem) => {
            if (!item.requirement) return <Typography.Text type="secondary">未关联</Typography.Text>
            if (!item.requirement.course) return <Tag color="error">课程包已失效</Tag>
            return <Space direction="vertical" size={0}><Space size={4}><span>{item.requirement.course.title}</span>{item.requirement.course.status !== 'published' && <Tag color="warning">课程包已下线</Tag>}</Space><Typography.Text type="secondary">{item.requirement.course.lesson_count} 个课时</Typography.Text></Space>
          },
        },
        { title: '关联试题', render: (_: unknown, item: TaskCategoryQualificationItem) => item.requirement?.paper ? <Space direction="vertical" size={0}><Space size={4}><span>{item.requirement.paper.title}</span>{item.requirement.paper.status !== 'published' && <Tag color="warning">试卷已下线</Tag>}</Space><Typography.Text type="secondary">{item.requirement.paper.question_count} 题 · {item.requirement.paper.pass_score} 分及格</Typography.Text></Space> : <Typography.Text type="secondary">未关联</Typography.Text> },
        { title: '已通过人数', dataIndex: ['requirement', 'qualified_count'], render: (value: number | undefined) => value ?? '—' },
        { title: '资格有效期', render: (_: unknown, item: TaskCategoryQualificationItem) => item.requirement ? (item.requirement.validity_days ? `${item.requirement.validity_days} 天` : '长期有效') : '—' },
        {
          title: '操作',
          render: (_: unknown, item: TaskCategoryQualificationItem) => {
            if (!canManage) return <Typography.Text type="secondary">仅查看</Typography.Text>
            // 校区管理员继承的平台规则不可删除，只能新增校区规则覆盖。
            const inherited = item.requirement?.scope === 'platform' && campusScoped
            return <Space wrap>
              <Button onClick={() => void openQualificationModal(item)}>{item.requirement ? (inherited ? '配置校区规则' : '调整配置') : '关联课程与试题'}</Button>
              {item.requirement && !inherited && <Button danger onClick={() => setRemoveQualificationTarget(item)}>解除关联</Button>}
            </Space>
          },
        },
      ]} />
    </Card>}
    {canView && <Card bordered={false} style={{ marginTop: 16 }} title={`任务黑名单（${blacklist.length}）`} extra={<Space><Radio.Group size="small" optionType="button" value={blacklistStatus} onChange={(event) => setBlacklistStatus(event.target.value)} options={[{ value: 'active', label: '生效中' }, { value: 'revoked', label: '已解除' }, { value: 'all', label: '全部' }]} />{canManage && <Button icon={<PlusOutlined />} onClick={openBlacklistModal}>加入黑名单</Button>}</Space>}>
      <Alert showIcon type="warning" message="被加入黑名单的用户不能领取任何任务；已领取的任务需要单独在“领取记录”中取消。到时自动失效，也可人工解除。" style={{ marginBottom: 16 }} />
      <Table rowKey="id" loading={loading} dataSource={blacklist} pagination={false} locale={{ emptyText: blacklistStatus === 'revoked' ? '当前没有已解除的任务黑名单' : '当前没有生效中的任务黑名单' }} columns={[
        { title: '用户', render: (_: unknown, item: ManagedTaskBlacklist) => <Space direction="vertical" size={0}><strong>{item.user_nickname || '未知用户'}</strong><Typography.Text type="secondary">{item.user_id}</Typography.Text></Space> },
        { title: '状态', render: (_: unknown, item: ManagedTaskBlacklist) => item.status === 'active' ? <Tag color="red">生效中</Tag> : <Space direction="vertical" size={0}><Tag>已解除</Tag><Typography.Text type="secondary">{item.revoked_at ? new Date(item.revoked_at).toLocaleString() : '—'}{item.revoked_by ? ` · ${item.revoked_by}` : ''}</Typography.Text></Space> },
        { title: '原因', render: (_: unknown, item: ManagedTaskBlacklist) => <Space direction="vertical" size={0}><span>{item.reason}</span>{item.status === 'revoked' && item.revoked_reason && <Typography.Text type="secondary">解除原因：{item.revoked_reason}</Typography.Text>}</Space> },
        { title: '生效时间', render: (_: unknown, item: ManagedTaskBlacklist) => <Space direction="vertical" size={0}><span>{item.starts_at ? new Date(item.starts_at).toLocaleString() : '立即生效'}</span><Typography.Text type="secondary">{item.ends_at ? `至 ${new Date(item.ends_at).toLocaleString()}` : '长期有效'}</Typography.Text></Space> },
        { title: '操作人', render: (_: unknown, item: ManagedTaskBlacklist) => <Space direction="vertical" size={0}><span>{item.created_by || '—'}</span><Typography.Text type="secondary">{item.created_at ? new Date(item.created_at).toLocaleString() : '—'}</Typography.Text></Space> },
        { title: '操作', render: (_: unknown, item: ManagedTaskBlacklist) => item.status !== 'active' ? <Typography.Text type="secondary">已解除</Typography.Text> : canManage ? <Button onClick={() => { setRevokeBlacklistTarget(item); blacklistRevokeForm.setFieldsValue({ reason: '' }) }}>解除</Button> : <Typography.Text type="secondary">仅查看</Typography.Text> },
      ]} />
    </Card>}
    {canReview && <Card bordered={false} style={{ marginTop: 16 }} title={`任务提交审核队列（待接单 ${submissions.filter((item) => item.status === 'submitted').length} / 审核中 ${submissions.filter((item) => item.status === 'reviewing').length}）`}>
      <Alert showIcon type="info" message="打开审核即接单并切换为“审核中”，此后用户不能撤回；审核期限逾期只提醒，不会自动通过。" style={{ marginBottom: 16 }} />
      <Table rowKey="id" loading={loading} dataSource={submissions} pagination={false} columns={[
        { title: '任务', dataIndex: 'task_title' },
        { title: '用户', dataIndex: 'user_id' },
        { title: '提交', render: (_: unknown, item: ManagedTaskSubmission) => <Space direction="vertical" size={0}><span>第 {item.submission_no} 次</span><Typography.Text type="secondary">{item.content?.text || `${item.file_ids.length} 个附件`}</Typography.Text></Space> },
        { title: '公开数据', render: (_: unknown, item: ManagedTaskSubmission) => item.public_data_verification ? <Space wrap size={4}><Tag color={item.public_data_verification.source_state === 'dual_source' ? 'success' : item.public_data_verification.source_state === 'pending' ? 'processing' : 'warning'}>{({ pending: '识别中', dual_source: '双来源', link_only: '仅链接', ocr_only: '仅截图', unavailable: '无来源' } as Record<string, string>)[item.public_data_verification.source_state] ?? item.public_data_verification.source_state}</Tag>{item.public_data_verification.warning_count > 0 && <Tag color="error">{item.public_data_verification.warning_count} 项预警</Tag>}</Space> : <Typography.Text type="secondary">—</Typography.Text> },
        { title: '执行 / 审核状态', render: (_: unknown, item: ManagedTaskSubmission) => <Space direction="vertical" size={2}><Space wrap size={4}><Tag color="blue">执行：{item.execution_status_label || '审核中'}</Tag><Tag color={item.status === 'reviewing' ? 'processing' : 'warning'}>审核：{item.review_status_label || (item.status === 'reviewing' ? '审核中' : '待接单')}</Tag></Space>{item.reviewer && <Typography.Text type="secondary">审核员：{item.reviewer.display_name}</Typography.Text>}{item.review_lock_expires_at && <Typography.Text type="secondary">占用至 {new Date(item.review_lock_expires_at).toLocaleTimeString()}</Typography.Text>}</Space> },
        { title: '审核期限', dataIndex: 'review_due_at', render: (value: string, item: ManagedTaskSubmission) => <Tag color={item.overdue ? 'error' : 'processing'}>{new Date(value).toLocaleString()}</Tag> },
        { title: '操作', render: (_: unknown, item: ManagedTaskSubmission) => <Space wrap><Button type="primary" icon={<CheckOutlined />} loading={submitting && reviewSubmission?.id === item.id} onClick={() => void openSubmissionReview(item)}>{item.status === 'submitted' ? '接单并审核' : '继续审核'}</Button>{item.status === 'reviewing' && <><Button onClick={() => releaseReview(item)}>释放</Button><Button onClick={() => { setTransferSubmission(item); reviewTransferForm.resetFields() }}>转派</Button></>}</Space> },
      ]} />
    </Card>}
    {canReview && <Card bordered={false} style={{ marginTop: 16 }} title={`奖励发放失败队列（${rewardFailures.length}）`}>
      <Alert showIcon type={rewardFailures.length ? 'warning' : 'success'} message={rewardFailures.length ? '任务审核结果与奖励发放相互独立。请先查看失败原因，确认依赖恢复后再人工重试，重试具有幂等保护。' : '当前没有待处理的奖励发放失败记录。'} style={{ marginBottom: 16 }} />
      <Table rowKey="id" loading={loading} dataSource={rewardFailures} pagination={false} locale={{ emptyText: '暂无失败奖励' }} columns={[
        { title: '任务 / 用户', render: (_: unknown, item: ManagedTaskRewardDelivery) => <Space direction="vertical" size={0}><strong>{item.task_title || '任务奖励'}</strong><Typography.Text type="secondary">用户 {item.user_id || '—'} · 领取 {item.claim_id || '—'}</Typography.Text></Space> },
        { title: '奖励组件', render: (_: unknown, item: ManagedTaskRewardDelivery) => <Space direction="vertical" size={0}><Tag>{({ points: '积分', wallet_cash: '余额', coupon: '优惠券' } as Record<string, string>)[item.asset_type] ?? item.asset_type}</Tag><strong>{item.asset_type === 'wallet_cash' ? `¥${(item.amount / 100).toFixed(2)}` : item.asset_type === 'coupon' ? `${item.amount} 张` : `${item.amount} 积分`}</strong></Space> },
        { title: '失败详情', render: (_: unknown, item: ManagedTaskRewardDelivery) => <Space direction="vertical" size={0} style={{ maxWidth: 360 }}><Typography.Text type="danger">{item.last_error_message || '发放组件返回未知错误'}</Typography.Text><Typography.Text type="secondary">错误码：{item.last_error_code || 'UNKNOWN'} · 已尝试 {item.attempt_count} 次</Typography.Text><Typography.Text type="secondary">下次自动重试：{item.next_retry_at ? new Date(item.next_retry_at).toLocaleString() : '等待调度'}</Typography.Text></Space> },
        { title: '操作', render: (_: unknown, item: ManagedTaskRewardDelivery) => <Button type="primary" onClick={() => { setRetryDelivery(item); rewardRetryForm.setFieldsValue({ reason: '' }) }}>人工重试</Button> },
      ]} />
    </Card>}
    {canReview && <Card bordered={false} style={{ marginTop: 16 }} title="任务申诉（原审核人不可复核）">
      <Table rowKey="id" dataSource={appeals} pagination={false} columns={[
        { title: '领取记录', dataIndex: 'claim_id' }, { title: '申诉原因', dataIndex: 'reason' }, { title: '提交时间', dataIndex: 'created_at', render: (value: string) => new Date(value).toLocaleString() },
        { title: '操作', render: (_: unknown, item: ManagedTaskAppeal) => <Space><Button type="primary" onClick={async () => { await reviewTaskAppeal(item.id, 'approve', '异人复核确认原结论需纠正'); await load() }}>通过</Button><Button danger onClick={async () => { await reviewTaskAppeal(item.id, 'reject', '异人复核维持原审核结论'); await load() }}>驳回</Button></Space> },
      ]} />
    </Card>}
    {canReview && <Card bordered={false} style={{ marginTop: 16 }} title="任务风险案件">
      <Table rowKey="id" dataSource={riskCases} pagination={false} columns={[
        { title: '案件编号', dataIndex: 'id', render: (value: string) => <Typography.Text copyable>{value}</Typography.Text> },
        { title: '任务', dataIndex: 'task_id' }, { title: '来源', dataIndex: 'source', render: (value: string) => businessLabel(taskRiskSourceLabels, value) }, { title: '等级', dataIndex: 'risk_level', render: (value: string) => <Tag color={value === 'high' ? 'error' : value === 'medium' ? 'warning' : 'success'}>{businessLabel(riskLevelLabels, value)}</Tag> },
        { title: '响应期限', dataIndex: 'response_due_at', render: (value: string, item: ManagedTaskRiskCase) => <Tag color={item.overdue ? 'error' : 'processing'}>{new Date(value).toLocaleString()}</Tag> },
        { title: '操作', render: (_: unknown, item: ManagedTaskRiskCase) => <Space><Button onClick={async () => { await reviewTaskRiskCase(item.id, 'clear', ['restore'], '人工核查未发现违规'); await load() }}>解除</Button><Button danger onClick={async () => { await reviewTaskRiskCase(item.id, 'confirm_violation', ['stop_claiming', 'freeze_reward'], '确认违规并暂停领取'); await load() }}>确认违规</Button></Space> },
      ]} />
    </Card>}
    {canFinance && <Modal title="新建平台预算池" open={poolOpen} onCancel={() => setPoolOpen(false)} onOk={() => poolForm.submit()} confirmLoading={submitting} destroyOnHidden><Form form={poolForm} layout="vertical" onFinish={createPool} initialValues={{ asset_type: 'points' }}><Form.Item name="name" label="名称" rules={[{ required: true }]}><Input /></Form.Item><Form.Item name="asset_type" label="资产类型" rules={[{ required: true }]}><Select onChange={() => poolForm.setFieldValue('coupon_template_id', undefined)} options={[{ value: 'points', label: '积分' }, { value: 'wallet_cash', label: '余额（分）' }, { value: 'coupon', label: '优惠券（张）' }]} /></Form.Item><Form.Item noStyle shouldUpdate>{({ getFieldValue }) => getFieldValue('asset_type') === 'coupon' ? <Form.Item name="coupon_template_id" label="优惠券模板" rules={[{ required: true, message: '请选择优惠券模板' }]} extra="预算总量不能超过模板剩余发行量，也不能与其他预算池重复占用。"><Select options={couponTemplates.filter((item) => item.status === 'active' && item.remaining_quantity > 0).map((item) => ({ value: item.id, label: `${item.name}（剩余 ${item.remaining_quantity} 张）` }))} /></Form.Item> : null}</Form.Item><Form.Item name="total_amount" label="总预算" rules={[{ required: true }]}><InputNumber min={1} style={{ width: '100%' }} /></Form.Item><Form.Item name="reason" label="创建原因" rules={[{ required: true }]}><Input /></Form.Item><Form.Item name="password" label="管理员密码（二次验证）" rules={[{ required: true }]}><Input.Password /></Form.Item><Form.Item name="mfa_code" label="MFA 动态码"><Input /></Form.Item></Form></Modal>}
    {canManage && <Modal title={editingTask ? `编辑任务 · 生成 v${editingTask.task_version.version_no + 1}` : '新建任务草稿'} width={1080} open={taskOpen} onCancel={() => { setTaskOpen(false); setEditingTask(null) }} onOk={() => taskForm.submit()} okText={editingTask ? '保存新版本' : '创建草稿'} cancelText="取消" confirmLoading={submitting} destroyOnHidden styles={{ body: { maxHeight: '76vh', overflowY: 'auto', paddingRight: 10 } }}>
      <Form form={taskForm} layout="vertical" onFinish={saveTask} initialValues={{ category: 'campaign', tags: [], task_type: 'one_time', supported_devices: ['android', 'ios'], quota: 100, points: 10, virtual_view_count: 0, public_data_verification_enabled: false, public_data_relative_threshold: 20, public_data_absolute_threshold: 10, progress_target: 1, completion_window_hours: 24, submission_limit: 3, review_deadline_hours: 48, cover_images: [], steps: defaultTaskSteps, is_platform_wide: false, talent_only: false, publisher_alias: '', hide_material_pack_before_claim: false }}>
        <Alert showIcon type="info" message="任务说明负责整体背景，任务步骤负责可执行流程和审核材料。发布后步骤会进入不可变版本快照，已领取用户不会受后续修改影响。" style={{ marginBottom: 18 }} />
        <Divider titlePlacement="start">一、基础信息</Divider>
        <Space align="start" wrap style={{ width: '100%' }}><Form.Item name="project_name" label="项目名称"><Input style={{ width: 250 }} maxLength={120} placeholder="用于后台归类，可选" /></Form.Item><Form.Item name="title" label="任务标题" rules={[{ required: true }]}><Input style={{ width: 420 }} maxLength={160} /></Form.Item><Form.Item name="category" label="任务分类" rules={[{ required: true }]}><Select style={{ width: 180 }} options={taskCategoryOptions} /></Form.Item></Space>
        <Form.Item name="is_platform_wide" label="投放范围" extra={canPlatformWide ? '平台投放任务将在所有学校（含严格隔离校区）的任务大厅展示。' : '当前账号无平台投放权限，仅可创建校本任务。'}>
          <Radio.Group disabled={!canPlatformWide} options={[{ label: '校本任务', value: false }, { label: '平台投放（全校可见）', value: true }]} />
        </Form.Item>
        <Form.Item name="circle_id" label="归属圈子（选填）" extra="选择后任务只在对应圈子的任务列表内展示，不进入学校任务大厅；圈子任务与校区归属相互独立。">
          <Select allowClear showSearch optionFilterProp="label" style={{ width: 320 }} placeholder="不绑定圈子（普通任务）" options={circles.map((circle) => ({ value: circle.id, label: `${circle.name}${circle.access_mode === 'code' ? '（口令圈）' : ''}` }))} />
        </Form.Item>
        <Form.Item name="dispatch_mode" label="发布方式" initialValue="public">
                <Radio.Group optionType="button" buttonStyle="solid" options={[{ label: '公开领取', value: 'public' }, { label: '派发任务', value: 'assigned' }]} />
              </Form.Item>
              <Form.Item noStyle shouldUpdate={(prev, next) => prev.dispatch_mode !== next.dispatch_mode}>
                {({ getFieldValue }) => getFieldValue('dispatch_mode') === 'assigned' && (
                  <>
                  <DispatchPicker levels={talentLevels}/>
                  <Form.Item name="assignee_ids" label="指定用户或达人 UID"
                    extra="从用户列表复制 UID，按回车添加，或用逗号、空格、换行批量粘贴。仅名单内用户可见并领取，仍受达人资格、校区和任务名额限制。"
                    normalize={(ids: string[]) => [...new Set(ids.map(id => id.trim().toUpperCase()).filter(Boolean))]}
                    rules={[{ required: true, type: 'array', min: 1, max: 200, message: '请添加 1 至 200 个用户 UID' },
                      { validator: async (_, ids: string[] = []) => {
                        if (ids.some(id => !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(id))) throw new Error('请使用用户列表中的 26 位 UID，不能填写昵称或手机号')
                      } }]}>
                    <Select mode="tags" open={false} tokenSeparators={[',', '，', ' ', '\n', '\r', '\t', '、']} placeholder="输入或粘贴用户 UID，按回车确认" />
                  </Form.Item>
                  </>
                )}
              </Form.Item>
              <Form.Item name="talent_only" label="达人专属" extra="开启后仅拥有达人身份的用户可在任务大厅看到并领取该任务。">
          <Radio.Group options={[{ label: '所有人可参与', value: false }, { label: '仅达人可参与', value: true }]} />
        </Form.Item>
        <Form.Item name="public_data_verification_enabled" label="公开数据核验" extra="开启后达人每次提交必须填写小红书链接并上传公开页面截图；系统并行采集链接与 OCR 识别，逐字段对比后仅做差异预警，不自动驳回。">
          <Radio.Group options={[{ label: '不启用', value: false }, { label: '启用链接 + 截图核验', value: true }]} />
        </Form.Item>
        <Space wrap align="start">
          <Form.Item name="public_data_relative_threshold" label="相对差阈值（%）" extra="与绝对差同时满足才预警。">
            <InputNumber min={0} max={1000} />
          </Form.Item>
          <Form.Item name="public_data_absolute_threshold" label="绝对差阈值" extra="如点赞差至少 10 个才预警。">
            <InputNumber min={0} max={100000000} />
          </Form.Item>
        </Space>
        <Space align="start" wrap>
          <Form.Item name="talent_category_code" label="达人任务类目" extra="仅达人专属任务使用，发布方与任务大厅按该分类筛选。">
            <Select allowClear style={{ width: 200 }} placeholder="不指定" options={talentCategories.map((item) => ({ value: item.code, label: item.name }))} />
          </Form.Item>
          <Form.Item name="min_level_code" label="最低参与等级" extra="设置后，达人等级达到该门槛才可领取；任务大厅会展示等级标签并支持按等级筛选。">
            <Select allowClear style={{ width: 180 }} placeholder="不限等级" options={talentLevels.map((item) => ({ value: item.code, label: `${item.code.replace('L', 'Lv.')} ${item.name}` }))} />
          </Form.Item>
        </Space>
        <Form.Item name="publisher_alias" label="发布人代称" extra="接单前发布人昵称、头像与认证标识强制隐藏，此处填写对外展示的模糊代称，如「某知名奶茶」；不填则显示「某知名品牌方」。">
          <Input style={{ width: 320 }} maxLength={40} placeholder="如：某知名奶茶" />
        </Form.Item>
        <Form.Item name="hide_material_pack_before_claim" label="未接单隐藏素材包" extra="开启后，接单前隐藏步骤示例图、示例视频、外链与复制内容，接单后自动展示。">
          <Radio.Group options={[{ label: '展示素材包', value: false }, { label: '接单后才展示', value: true }]} />
        </Form.Item>
        <Form.Item name="tags" label="任务标签（选填）" extra="用于搜索、筛选和运营分组；输入后按回车创建标签，最多 10 个。" rules={[{ validator: async (_, tags: string[] = []) => { if (tags.length > 10) throw new Error('最多添加 10 个任务标签'); if (tags.some((tag) => tag.trim().length > 30)) throw new Error('每个标签不能超过 30 个字符') } }]}><Select mode="tags" tokenSeparators={[',', '，']} placeholder="例如：新手、限时、调研" style={{ width: '100%' }} /></Form.Item>
        <Form.Item name="cover_images" label="任务封面图" required extra="支持本地上传、HTTPS 链接转存和直接外链；长期使用的图片建议转存到当前素材存储。" rules={[{ validator: async (_, images) => { if (!images?.length) throw new Error('请上传任务封面图') } }]}><MediaGalleryInput max={1} primaryLabel="任务封面" itemLabel="任务图片" /></Form.Item>
        <Form.Item name="description" label="任务说明" rules={[{ required: true, message: '请输入任务说明' }]}><RichTextEditor placeholder="填写参与条件、整体背景、注意事项和审核原则；具体操作请放到任务步骤中。" minHeight={240} /></Form.Item>
        <Space align="start" wrap><Form.Item name="task_type" label="参与频率" rules={[{ required: true }]}><Select style={{ width: 180 }} options={[{ value: 'one_time', label: '每人一次' }, { value: 'daily', label: '每日成长' }, { value: 'weekly', label: '每周成长' }, { value: 'monthly', label: '每月成长' }, { value: 'milestone', label: '永久里程碑' }, { value: 'repeatable', label: '可重复领取' }]} /></Form.Item><Form.Item name="progress_target" label="周期目标次数" rules={[{ required: true }]}><InputNumber min={1} max={100000} /></Form.Item><Form.Item name="progress_event_type" label="自动进度事件（选填）" extra="例如 forum_post、comment、profile_complete；留空则人工提交。"><Input style={{ width: 240 }} /></Form.Item><Form.Item name="supported_devices" label="支持设备" rules={[{ required: true, type: 'array', min: 1 }]}><Checkbox.Group options={[{ label: 'Android', value: 'android' }, { label: 'iOS / 微信', value: 'ios' }]} /></Form.Item></Space>
        <Divider titlePlacement="start">二、奖励、名额与时限</Divider>
        <Space align="start" wrap><Form.Item name="points" label="每次积分"><InputNumber min={1} /></Form.Item><Form.Item name="points_pool_id" label="积分预算池" rules={[{ required: true }]}><Select style={{ width: 240 }} options={pools.filter((pool) => pool.asset_type === 'points').map((pool) => ({ value: pool.id, label: `${pool.name}（可用 ${pool.available_amount}）` }))} /></Form.Item><Form.Item name="wallet_amount" label="每次余额（分，选填）" dependencies={['wallet_pool_id']} rules={[({ getFieldValue }) => ({ validator: async (_, value) => { if (value && !getFieldValue('wallet_pool_id')) throw new Error('请选择余额预算池') } })]}><InputNumber min={1} placeholder="不发余额请留空" /></Form.Item><Form.Item name="wallet_pool_id" label="余额预算池（选填）" dependencies={['wallet_amount']} rules={[({ getFieldValue }) => ({ validator: async (_, value) => { if (value && !getFieldValue('wallet_amount')) throw new Error('请填写每次余额奖励') } })]}><Select allowClear placeholder={pools.some((pool) => pool.asset_type === 'wallet_cash') ? '发余额时必选' : '暂无余额预算池'} disabled={!pools.some((pool) => pool.asset_type === 'wallet_cash')} style={{ width: 240 }} options={pools.filter((pool) => pool.asset_type === 'wallet_cash').map((pool) => ({ value: pool.id, label: `${pool.name}（可用 ${pool.available_amount}）` }))} /></Form.Item><Form.Item name="quota" label="奖励总名额" rules={[{ required: true }]}><InputNumber min={1} /></Form.Item><Form.Item name="virtual_view_count" label="虚拟浏览数" extra="只作为前端热度基数，不影响真实领取、完成、名额和财务统计。" rules={[{ required: true }]}><InputNumber min={0} max={100000000} precision={0} style={{ width: 150 }} /></Form.Item></Space>
        <Card size="small" title="优惠券奖励（选填）" style={{ marginBottom: 16 }}><Alert showIcon type="info" message="优惠券按每次完成数量 × 奖励总名额锁定预算；模板与预算池必须一致，任一预算不足都会阻止整项任务发布。" style={{ marginBottom: 12 }} /><Space align="start" wrap><Form.Item name="coupon_template_id" label="优惠券模板"><Select allowClear placeholder="不发优惠券请留空" style={{ width: 260 }} onChange={() => taskForm.setFieldValue('coupon_pool_id', undefined)} options={couponTemplates.filter((item) => item.status === 'active' && item.remaining_quantity > 0).map((item) => ({ value: item.id, label: `${item.name}（剩 ${item.remaining_quantity} 张）` }))} /></Form.Item><Form.Item name="coupon_quantity" label="每次发放数量" dependencies={['coupon_template_id']} rules={[({ getFieldValue }) => ({ validator: async (_, value) => { if (getFieldValue('coupon_template_id') && !value) throw new Error('请填写每次优惠券数量') } })]}><InputNumber min={1} max={100} placeholder="默认 1 张" /></Form.Item><Form.Item noStyle shouldUpdate>{({ getFieldValue }) => { const templateId = getFieldValue('coupon_template_id'); const options = pools.filter((pool) => pool.asset_type === 'coupon' && pool.coupon_template_id === templateId); return <Form.Item name="coupon_pool_id" label="优惠券预算池" dependencies={['coupon_template_id']} rules={[({ getFieldValue: read }) => ({ validator: async (_, value) => { if (read('coupon_template_id') && !value) throw new Error('请选择同模板优惠券预算池') } })]}><Select allowClear disabled={!templateId} placeholder={templateId ? (options.length ? '选择同模板预算池' : '暂无同模板预算池，请先新建') : '请先选择模板'} style={{ width: 280 }} options={options.map((pool) => ({ value: pool.id, label: `${pool.name}（可用 ${pool.available_amount} 张）` }))} /></Form.Item> }}</Form.Item></Space></Card>
        <Space wrap align="start"><Form.Item name="completion_window_hours" label="领取后完成时限（小时）" rules={[{ required: true }]}><InputNumber min={1} max={720} /></Form.Item><Form.Item name="submission_limit" label="最多提交次数" rules={[{ required: true }]}><InputNumber min={1} max={20} /></Form.Item><Form.Item name="review_deadline_hours" label="审核期限（小时）" rules={[{ required: true }]}><InputNumber min={1} max={720} /></Form.Item></Space>
        <Form.Item name="data_batch_id" label="绑定批量数据（选填）" extra="仅能选择预检通过且未被锁定的批次；发布时批次有效行数必须不少于奖励总名额。"><Select allowClear showSearch optionFilterProp="label" placeholder="普通任务无需选择" options={dataBatches.filter((item) => item.status === 'ready' && item.invalid_count === 0).map((item) => ({ value: item.id, label: `${item.name}（${item.available_count} 条可用）` }))} /></Form.Item>
        <Space align="start" wrap>
          <Form.Item label="任务类型" extra="多账号任务按平台账号逐份领取，每份独立素材与奖励；单账号任务一人一份。">
            <Form.Item noStyle shouldUpdate={(prev, next) => prev.batch_platform !== next.batch_platform || prev.dispatch_mode !== next.dispatch_mode}>
              {({ getFieldValue, setFieldValue }) => {
                const multi = !!getFieldValue('batch_platform')
                const assigned = getFieldValue('dispatch_mode') === 'assigned'
                return <Space direction="vertical" size={4}>
                  <Space align="start">
                  <Radio.Group value={multi ? 'multi' : 'single'} onChange={(event) => {
                    if (event.target.value === 'multi') {
                      if (!getFieldValue('batch_platform')) setFieldValue('batch_platform', 'xiaohongshu')
                      if (!getFieldValue('batch_limit')) setFieldValue('batch_limit', 10)
                      if (getFieldValue('batch_followers') === undefined) setFieldValue('batch_followers', 0)
                      // 多账号任务一号一份，与预留/直达的一人一份冲突，自动切回抢单。
                      if (getFieldValue('dispatch_mode') === 'assigned') setFieldValue('dispatch_accept', 'race')
                      return
                    }
                    setFieldValue('batch_platform', undefined)
                    setFieldValue('batch_limit', undefined)
                    setFieldValue('batch_followers', undefined)
                    setFieldValue('material_batch_id', undefined)
                    setFieldValue('material_release_policy', undefined)
                  }} options={[{ label: '单账号任务', value: 'single' }, { label: '多账号任务（一号一份）', value: 'multi' }]} />
                  {multi && <Select value={getFieldValue('batch_platform')} onChange={(value) => setFieldValue('batch_platform', value)} style={{ width: 150 }} options={[{value:'xiaohongshu',label:'小红书'},{value:'douyin',label:'抖音'},{value:'kuaishou',label:'快手'},{value:'wechat_channels',label:'视频号'}]} />}
                  </Space>
                  {multi && assigned && <Alert showIcon type="warning" message="多账号任务只支持抢单派发：预留与直达要求一人一份，与一人多份冲突，保存会被拦截。" />}
                </Space>
              }}
            </Form.Item>
          </Form.Item>
          <Form.Item name="batch_platform" hidden><Input /></Form.Item>
          <Form.Item noStyle shouldUpdate={(prev,next)=>prev.batch_platform!==next.batch_platform}>
            {({getFieldValue})=>getFieldValue('batch_platform')?<Space>
              <Form.Item name="batch_limit" label="每人每周期上限" initialValue={10}><InputNumber min={1} max={100} precision={0}/></Form.Item>
              <Form.Item name="batch_followers" label="最低粉丝数" initialValue={0}><InputNumber min={0} precision={0}/></Form.Item>
            </Space>:null}
          </Form.Item>
          <Form.Item name="material_batch_id" label="绑定任务素材组（选填）" dependencies={['batch_platform']} rules={[({ getFieldValue }) => ({ validator: async (_, value) => { if (getFieldValue('batch_platform') && !value) throw new Error('多账号任务必须绑定素材组') } })]} extra="按槽位配对的唯一图片组：发布时打乱组序，每单独占一组，已查看或已提交的组不再发放。发布时素材组数必须不少于奖励总名额。">
            <Select allowClear showSearch optionFilterProp="label" onChange={() => taskForm.setFieldValue('material_release_policy', undefined)} style={{ width: 320 }} placeholder="单账号任务无需选择"  options={materialBatches.filter((item) => item.status === 'ready' || item.id === taskForm.getFieldValue('material_batch_id')).map((item) => ({ value: item.id, label: `${item.name}（${item.valid_set_count} 组 × ${item.slot_definitions.length} 张）${item.status === 'ready' ? '' : ' · 已随任务锁定'}`, disabled: item.status !== 'ready' && item.id !== taskForm.getFieldValue('material_batch_id') }))} />
          </Form.Item>
          <Form.Item noStyle shouldUpdate={(prev, next) => prev.material_batch_id !== next.material_batch_id}>
            {({ getFieldValue }) => getFieldValue('material_batch_id') ? <Form.Item name="material_release_policy" label="领取未完成时素材处理" extra="留空沿用素材包策略，发布后锁定。">
              <Select allowClear placeholder={materialBatches.find(b => b.id === getFieldValue('material_batch_id'))?.release_policy === 'always_void' ? '继承素材包：一律作废' : '继承素材包：未看未提交可回收'} style={{ width: 260 }} options={[
                { value: 'usage_based', label: '按使用情况（未看未提交则回收）' },

                { value: 'always_void', label: '一律作废' },
              ]} />
            </Form.Item> : null}
          </Form.Item>
        </Space>
        <Space wrap><Form.Item name="starts_at" label="领取开始" rules={[{ required: true }]}><Input type="datetime-local" /></Form.Item><Form.Item name="claim_ends_at" label="领取截止" rules={[{ required: true }]}><Input type="datetime-local" /></Form.Item><Form.Item name="submit_ends_at" label="全局最晚提交" rules={[{ required: true }]}><Input type="datetime-local" /></Form.Item></Space>
        <Divider titlePlacement="start">三、自定义任务步骤</Divider>
        <Form.Item name="steps"><TaskStepBuilder /></Form.Item>
      </Form>
    </Modal>}
    <Modal title={versionTask ? `“${versionTask.title}”的版本记录` : '任务版本记录'} width={820} open={versionTask !== null} footer={null} onCancel={() => { setVersionTask(null); setTaskVersions([]) }} destroyOnHidden>
      <Alert showIcon type="info" message="每次编辑或回滚都会生成新草稿版本，已经领取任务的用户继续使用原发布快照。" style={{ marginBottom: 16 }} />
      <Table rowKey="version_no" dataSource={taskVersions} pagination={false} columns={[
        { title: '版本', dataIndex: 'version_no', render: (value: number) => `v${value}` },
        { title: '变更类型', dataIndex: 'change_type', render: (value: string) => businessLabel(taskVersionChangeTypeLabels, value, '综合调整') },
        { title: '变更字段', dataIndex: 'changed_fields', render: (value: string[]) => value?.length ? value.join('、') : '—' },
        { title: '创建时间', dataIndex: 'created_at', render: (value: string | null) => value ? new Date(value).toLocaleString() : '—' },
        { title: '操作', render: (_: unknown, item: ManagedTaskVersionSummary) => canManage ? <Button disabled={!versionTask || item.version_no === versionTask.task_version.version_no || !['draft', 'pending_approval'].includes(versionTask.status)} onClick={() => versionTask && Modal.confirm({ title: `回滚到 v${item.version_no}`, content: '系统不会覆盖历史记录，而是基于该版本生成一个新的草稿版本。', okText: '确认回滚', cancelText: '取消', onOk: async () => { await rollbackManagedTaskVersion(versionTask.id, item.version_no, versionTask.version, `后台选择回滚到 v${item.version_no}`); setVersionTask(null); setTaskVersions([]); await load(); messageApi.success('已生成回滚草稿版本。') } })}>回滚为新草稿</Button> : <Typography.Text type="secondary">仅查看</Typography.Text> },
      ]} />
    </Modal>
    {canFinance && <Modal title={approvalDecision === 'approve' ? '批准任务发布' : '拒绝任务发布'} open={approvalTask !== null} onCancel={() => setApprovalTask(null)} onOk={() => approvalForm.submit()} confirmLoading={submitting} destroyOnHidden><Form form={approvalForm} layout="vertical" onFinish={reviewApproval}><Alert showIcon type="warning" message="必须由非申请人的财务管理员完成，并进行密码/MFA 二次验证。" style={{ marginBottom: 16 }} /><Form.Item name="note" label="复核意见" rules={[{ required: true }]}><Input.TextArea rows={3} /></Form.Item><Form.Item name="password" label="管理员密码" rules={[{ required: true }]}><Input.Password /></Form.Item><Form.Item name="mfa_code" label="MFA 动态码"><Input /></Form.Item></Form></Modal>}
    {canReview && <Modal title={reviewSubmission?.task_steps.length ? "逐步骤审核任务提交" : "审核任务提交"} width={900} open={reviewSubmission !== null} onCancel={() => setReviewSubmission(null)} onOk={() => submissionReviewForm.submit()} okText="提交审核结论" confirmLoading={submitting} destroyOnHidden>
      <Form form={submissionReviewForm} layout="vertical" onFinish={submitReview}>
        {reviewSubmission?.material_set && <Card size="small" title={'专属素材核验 · 第 ' + reviewSubmission.material_set.set_no + ' 组'} style={{ marginBottom: 16 }}>
          <Alert type="info" showIcon message="比对结果仅供参考。无法比对或疑似重复时，请人工核对原图和凭证。" />
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 16, marginTop: 12 }}>
            <div><Typography.Title level={5}>分配原图</Typography.Title>
              <Space wrap align="start">{reviewSubmission.material_set.slots.map(slot => {
                const match = reviewSubmission.material_match?.slots.find(item => item.slot_key === slot.slot_key)
                const state = match?.status ?? 'unavailable'
                return <Space direction="vertical" key={slot.slot_key}>
                  {slot.url && <Image src={slot.url} width={96} height={96} style={{ objectFit: 'contain', borderRadius: 8 }} />}
                  <strong>{slot.slot_label}</strong>
                  <Tag color={{ pass: 'green', suspect: 'orange', mismatch: 'red', unavailable: 'default' }[state]}>
                    {{ pass: '匹配', suspect: '存疑', mismatch: '不匹配', unavailable: '无法比对' }[state]}
                  </Tag>
                </Space>
              })}</Space>
            </div>
            <div><Typography.Title level={5}>用户凭证</Typography.Title>
              {!reviewSubmission.file_ids.length && '未提交图片附件'}
              {!!reviewSubmission.file_ids.length && <SubmissionEvidenceGallery submissionId={reviewSubmission.id} fileIds={reviewSubmission.file_ids} />}
            </div>
          </div>
        </Card>}
        {reviewSubmission && <PublicDataEvidencePanel submission={reviewSubmission} />}
        {reviewSubmission && <Card size="small" title={reviewSubmission.task_steps.length ? "按步骤核验材料" : "整单审核"} style={{ marginBottom: 16 }}><Space direction="vertical" style={{ width: '100%' }}>
          {reviewSubmission.content?.text && <Typography.Paragraph style={{ whiteSpace: 'pre-wrap' }}>{reviewSubmission.content.text}</Typography.Paragraph>}
          {!reviewSubmission.task_steps.length && <>
            <Form.Item name="decision" label="审核结论" rules={[{ required: true, message: '请选择审核结论' }]}>
              <Select placeholder="请选择审核结论" options={[{ value: 'approve', label: '整单通过' }, { value: 'reject', label: '驳回并要求补交' }]} />
            </Form.Item>
            <Form.Item noStyle shouldUpdate>{({ getFieldValue }) => getFieldValue('decision') === 'reject' &&
              <Form.Item name="reason_code" label="驳回原因" preserve={false} rules={[{ required: true, message: '请选择驳回原因' }]}>
                <Select placeholder="请选择驳回原因" options={reviewReasons.map(reason => ({ value: reason.code, label: reason.label }))} />
              </Form.Item>}
            </Form.Item>
          </>}
          {reviewSubmission.task_steps.map((step, index) => {
            const fields = reviewSubmission.content?.fields ?? {}
            const answers = (fields.steps ?? {}) as Record<string, string>
            const checks = (fields.completed_steps ?? {}) as Record<string, boolean>
            const stepFiles = (fields.step_files ?? {}) as Record<string, string[]>
            const evidenceIds = stepFiles[step.id] ?? []
            const evidenceNumbers = evidenceIds.map(id => reviewSubmission.file_ids.indexOf(id) + 1)
            const shownAbove = reviewSubmission.material_set && evidenceNumbers.length > 0 && evidenceNumbers.every(n => n > 0)
            const disabled = !!reviewSubmission.revision_step_ids?.length && !reviewSubmission.revision_step_ids.includes(step.id)
            return <div key={step.id} style={{ paddingBottom: 16, borderBottom: '1px solid #f0f0f0', opacity: disabled ? 0.55 : 1 }}><Space><Tag>{index + 1}</Tag><strong>{step.title}</strong>{step.required && <Tag color="red">必填</Tag>}{disabled && <Tag color="success">上次已通过</Tag>}</Space><Typography.Paragraph style={{ margin: '6px 0 0' }}>{answers[step.id] || (checks[step.id] ? '用户已确认完成' : '无文字结果')}</Typography.Paragraph><Typography.Text type="secondary">{shownAbove ? '见上方用户凭证 ' + evidenceNumbers.join('、') : '凭证 ' + evidenceIds.length + ' 个'}</Typography.Text>{!shownAbove && <SubmissionEvidenceGallery submissionId={reviewSubmission.id} fileIds={evidenceIds} />}{!disabled && <Form.Item name={['step_results', step.id, 'decision']} label="本步骤结论" initialValue="approve" rules={[{ required: true }]} style={{ marginTop: 10 }}><Select options={[{ value: 'approve', label: '通过本步骤' }, { value: 'reject', label: '驳回并要求补交' }]} /></Form.Item>}<Form.Item noStyle shouldUpdate>{({ getFieldValue }) => !disabled && getFieldValue(['step_results', step.id, 'decision']) === 'reject' ? <Space align="start" wrap><Form.Item name={['step_results', step.id, 'reason_code']} label="驳回原因" rules={[{ required: true }]}><Select style={{ width: 220 }} options={reviewReasons.map((reason) => ({ value: reason.code, label: reason.label }))} /></Form.Item><Form.Item name={['step_results', step.id, 'note']} label="补交说明" rules={[{ required: true }]}><Input.TextArea style={{ width: 430 }} rows={2} maxLength={500} /></Form.Item></Space> : null}</Form.Item></div>
          })}
          {!reviewSubmission.material_set && <div><Typography.Text strong>全部提交附件（{reviewSubmission.file_ids.length}）</Typography.Text><SubmissionEvidenceGallery submissionId={reviewSubmission.id} fileIds={reviewSubmission.file_ids} /></div>}
          <Typography.Text type="secondary">请逐项核对步骤说明、文字结果与原始凭证，预览失败时不得直接判定通过。</Typography.Text>
        </Space></Card>}
        {reviewSubmission?.talent_only && <Alert showIcon type="info" style={{ marginBottom: 16 }} message={`达人填写数据：播放量 ${(reviewSubmission.play_count ?? 0).toLocaleString()} · 浏览量 ${(reviewSubmission.view_count ?? 0).toLocaleString()}`} description="审核通过后按播放量每 1 万计 15 分、浏览量每 1 万计 8 分入账；如需修正请在下方填写最终值。" />}
        {reviewSubmission?.talent_only && <Space align="start" wrap>
          <Form.Item name="play_count" label="修正播放量（选填）" extra="仅达人任务成长积分入账使用，留空则沿用达人填写值。">
            <InputNumber min={0} max={100000000000} style={{ width: 200 }} />
          </Form.Item>
          <Form.Item name="view_count" label="修正浏览量（选填）">
            <InputNumber min={0} max={100000000000} style={{ width: 200 }} />
          </Form.Item>
        </Space>}
        <Form.Item noStyle shouldUpdate>{({ getFieldValue }) => {
          const reject = !reviewSubmission?.task_steps.length && getFieldValue('decision') === 'reject'
          return <Form.Item name="note" label={reject ? '补交说明' : '整单审核备注（可选）'} rules={reject ? [{ required: true, whitespace: true, message: '请填写补交说明' }] : []}>
            <Input.TextArea rows={3} maxLength={500} />
          </Form.Item>
        }}</Form.Item>
      </Form>
    </Modal>}
    {canReview && <Modal title="转派审核任务" open={transferSubmission !== null} onCancel={() => setTransferSubmission(null)} onOk={() => reviewTransferForm.submit()} okText="确认转派" confirmLoading={submitting} destroyOnHidden><Form form={reviewTransferForm} layout="vertical" onFinish={transferReview}><Alert showIcon type="info" message="转派后当前审核员立即失去占用权，新审核员获得 30 分钟处理锁。" style={{ marginBottom: 16 }} /><Form.Item name="target_admin_id" label="目标审核员" rules={[{ required: true }]}><Select options={reviewAdmins.filter((item) => item.id !== admin?.id).map((item) => ({ value: item.id, label: `${item.display_name}（${item.account}）` }))} /></Form.Item><Form.Item name="reason" label="转派原因" rules={[{ required: true, min: 2 }]}><Input.TextArea rows={3} /></Form.Item></Form></Modal>}
    {canManage && <Modal title={`${({ pause: '暂停发布', resume: '恢复发布', close: '结束', archive: '归档' } as const)[transitionAction]}任务`} open={transitionTask !== null} onCancel={() => { setTransitionTask(null); taskTransitionForm.resetFields() }} onOk={() => taskTransitionForm.submit()} okText="确认执行" cancelText="取消" confirmLoading={submitting} destroyOnHidden>
      <Form form={taskTransitionForm} layout="vertical" onFinish={submitTaskTransition}>
        {transitionTask && <Alert showIcon type={transitionAction === 'close' ? 'warning' : 'info'} message={`当前任务：${transitionTask.title}`} description={transitionAction === 'close' ? '关闭后停止新领取并释放未分配预算；必须明确已有领取记录的处理方式，操作会写入审计日志。' : transitionAction === 'archive' ? '只有已关闭或已到期且不存在奖励预留的任务可以归档。' : '该操作不会改写已领取用户看到的任务版本快照。'} style={{ marginBottom: 16 }} />}
        <Form.Item name="reason" label="操作原因" rules={[{ required: true, min: 2, message: '请填写操作原因' }]}><Input.TextArea rows={3} maxLength={500} showCount placeholder="说明本次状态变更的业务原因" /></Form.Item>
        {transitionAction === 'close' && <Form.Item name="existing_claim_policy" label="已有领取记录处理方式" rules={[{ required: true, message: '请选择已有领取记录处理方式' }]}><Select options={[
          { value: 'continue', label: '继续履约：允许已领取用户按原截止时间完成并发奖' },
          { value: 'terminate_without_compensation', label: '终止且不补偿：停止已有领取记录（高风险）' },
          { value: 'terminate_with_compensation', label: '终止并补偿：停止已有领取记录并进入补偿流程' },
        ]} /></Form.Item>}
      </Form>
    </Modal>}
    {canReview && <Modal title="人工重试奖励发放" open={retryDelivery !== null} onCancel={() => { setRetryDelivery(null); rewardRetryForm.resetFields() }} onOk={() => rewardRetryForm.submit()} okText="确认重试" cancelText="取消" confirmLoading={submitting} destroyOnHidden>
      <Form form={rewardRetryForm} layout="vertical" onFinish={submitRewardRetry}>
        {retryDelivery && <Alert showIcon type="warning" message={`${({ points: '积分', wallet_cash: '余额', coupon: '优惠券' } as Record<string, string>)[retryDelivery.asset_type] ?? '奖励'}发放失败`} description={retryDelivery.last_error_message || '未返回详细错误，请确认奖励依赖服务状态。'} style={{ marginBottom: 16 }} />}
        <Form.Item name="reason" label="重试原因 / 处理记录" rules={[{ required: true, min: 2, message: '请填写重试原因' }]}><Input.TextArea rows={4} maxLength={500} showCount placeholder="例如：优惠券模板已重新启用，确认执行补发" /></Form.Item>
      </Form>
    </Modal>}
    <Modal title={claimsTask ? `“${claimsTask.title}”的用户领取记录` : '用户领取记录'} width={1080} open={claimsTask !== null} footer={null} onCancel={() => { setClaimsTask(null); setTaskClaims([]) }} destroyOnHidden>
      <Alert showIcon type="info" message="后台取消会立即终止该用户任务：释放奖励预留与名额，并把待审核或审核中的提交移出审核队列；该用户本周期内不能重新领取。" style={{ marginBottom: 16 }} />
      <Space wrap style={{ marginBottom: 12 }}>
        <Button icon={<DownloadOutlined />} loading={claimsTask !== null && exportingTaskId === claimsTask.id} onClick={() => { if (claimsTask) void exportClaimMaterials(claimsTask) }}>导出素材对照表</Button>
        <Typography.Text type="secondary">含领取账号、素材组号与提交状态，可直接与提交的截图逐条核对。</Typography.Text>
      </Space>
      <Table rowKey="id" loading={claimsLoading} dataSource={taskClaims} pagination={false} locale={{ emptyText: '该任务暂无人领取' }} columns={[
        { title: '用户', render: (_: unknown, item: ManagedTaskClaim) => <Space direction="vertical" size={0}><strong>{item.user?.nickname || '未知用户'}</strong><Typography.Text type="secondary">{item.user?.id || '—'}</Typography.Text></Space> },
        { title: '平台账号', render: (_: unknown, item: ManagedTaskClaim) => item.selected_account ? <Space direction="vertical" size={0}><strong>{item.selected_account.handle}</strong><Typography.Text type="secondary">{item.selected_account.nickname}</Typography.Text></Space> : <Typography.Text type="secondary">—</Typography.Text> },
        { title: '素材组', render: (_: unknown, item: ManagedTaskClaim) => item.material_set ? <Tag color="purple">第 {item.material_set.set_no} 组 · {item.material_set.slot_count} 张</Tag> : <Typography.Text type="secondary">未分配</Typography.Text> },
        { title: '执行 / 审核状态', render: (_: unknown, item: ManagedTaskClaim) => <Space wrap size={4}><Tag color="blue">{taskClaimStatusLabels[item.status] ?? item.status}</Tag>{item.review_status_label && <Tag>{item.review_status_label}</Tag>}</Space> },
        { title: '最近提交', render: (_: unknown, item: ManagedTaskClaim) => item.latest_submission ? <Space direction="vertical" size={0}><span>第 {item.latest_submission.submission_no} 次 · {item.latest_submission.status === 'withdrawn' ? '已撤回' : item.latest_submission.status === 'approved' ? '已通过' : item.latest_submission.status === 'rejected' ? '已驳回' : '审核中'}</span><Typography.Text type="secondary">{item.latest_submission.submitted_at ? new Date(item.latest_submission.submitted_at).toLocaleString() : '—'}</Typography.Text></Space> : <Typography.Text type="secondary">未提交</Typography.Text> },
        { title: '领取 / 截止', render: (_: unknown, item: ManagedTaskClaim) => <Space direction="vertical" size={0}><span>{item.created_at ? new Date(item.created_at).toLocaleString() : '—'}</span><Typography.Text type="secondary">{item.completion_deadline_at ? `截止 ${new Date(item.completion_deadline_at).toLocaleString()}` : '—'}</Typography.Text></Space> },
        { title: '操作', render: (_: unknown, item: ManagedTaskClaim) => canManage ? <Button danger disabled={!item.cancellable} onClick={() => { setCancelClaim(item); cancelClaimForm.setFieldsValue({ reason: '' }) }}>取消任务</Button> : <Typography.Text type="secondary">仅查看</Typography.Text> },
      ]} />
    </Modal>
    {canManage && <Modal title="取消用户任务" open={cancelClaim !== null} onCancel={() => { setCancelClaim(null); cancelClaimForm.resetFields() }} onOk={() => cancelClaimForm.submit()} okText="确认取消任务" okButtonProps={{ danger: true }} confirmLoading={submitting} destroyOnHidden>
      <Form form={cancelClaimForm} layout="vertical" onFinish={submitCancelClaim}>
        {cancelClaim && <Alert showIcon type="warning" message={`即将取消 ${cancelClaim.user?.nickname || '该用户'} 的任务`} description="取消后立即释放名额与奖励预留，待审核提交将从审核队列移除，且本次操作写入审计日志。" style={{ marginBottom: 16 }} />}
        <Form.Item name="reason" label="取消原因" rules={[{ required: true, min: 2, message: '请填写取消原因' }]}><Input.TextArea rows={3} maxLength={500} showCount placeholder="例如：用户提交材料与任务要求不符，确认取消" /></Form.Item>
      </Form>
    </Modal>}
    {canManage && <Modal title="加入任务黑名单" open={blacklistOpen} onCancel={() => { setBlacklistOpen(false); blacklistForm.resetFields(); setBlacklistCandidates([]) }} onOk={() => blacklistForm.submit()} okText="确认加入" confirmLoading={submitting} destroyOnHidden>
      <Form form={blacklistForm} layout="vertical" onFinish={submitBlacklist}>
        <Alert showIcon type="warning" message="加入后该用户不能领取任何任务；已领取的任务需要在上方“领取记录”中单独取消。" style={{ marginBottom: 16 }} />
        <Form.Item name="user_id" label="用户" rules={[{ required: true, message: '请选择用户' }]} extra="输入昵称或完整用户 ID 搜索。">
          <Select showSearch filterOption={false} loading={blacklistSearching} onSearch={scheduleBlacklistSearch} notFoundContent={blacklistSearching ? '搜索中…' : '未找到匹配用户'} placeholder="搜索用户" options={blacklistCandidates.map((user) => ({ value: user.id, label: `${user.nickname || '未设置昵称'}（${user.id}）` }))} />
        </Form.Item>
        <Form.Item name="reason" label="加入原因" rules={[{ required: true, min: 2, message: '请填写加入原因' }]}><Input.TextArea rows={3} maxLength={500} showCount placeholder="说明违规或风险情况，供后续审计追溯" /></Form.Item>
        <Form.Item name="ends_at" label="到期时间（选填）" extra="留空表示长期有效。"><Input type="datetime-local" /></Form.Item>
      </Form>
    </Modal>}
    {canManage && <Modal title="解除任务黑名单" open={revokeBlacklistTarget !== null} onCancel={() => { setRevokeBlacklistTarget(null); blacklistRevokeForm.resetFields() }} onOk={() => blacklistRevokeForm.submit()} okText="确认解除" confirmLoading={submitting} destroyOnHidden>
      <Form form={blacklistRevokeForm} layout="vertical" onFinish={submitRevokeBlacklist}>
        {revokeBlacklistTarget && <Alert showIcon type="info" message={`解除后 ${revokeBlacklistTarget.user_nickname || '该用户'} 可重新领取任务。`} style={{ marginBottom: 16 }} />}
        <Form.Item name="reason" label="解除原因" rules={[{ required: true, min: 2, message: '请填写解除原因' }]}><Input.TextArea rows={3} maxLength={500} showCount /></Form.Item>
      </Form>
    </Modal>}
    {canManage && <Modal title={qualificationTarget ? `配置接单门槛 · ${qualificationTarget.label}` : '配置接单门槛'} width={640} open={qualificationTarget !== null} onCancel={() => { setQualificationTarget(null); qualificationForm.resetFields() }} onOk={() => qualificationForm.submit()} okText="保存配置" confirmLoading={submitting} destroyOnHidden>
      <Form form={qualificationForm} layout="vertical" onFinish={submitQualification}>
        {qualificationTarget?.requirement?.scope === 'platform' && <Alert showIcon type="warning" message="当前分类继承的是平台统一规则，保存后会生成本校区规则并覆盖平台设置，不影响其他校区。" style={{ marginBottom: 16 }} />}
        <Alert showIcon type="info" message="保存后该分类的任务需先完成所选课程包全部课时学习，并通过所选试卷考试才能接单。变更课程包或试卷会清除已通过的旧资格。" style={{ marginBottom: 16 }} />
        <Form.Item name="course_id" label="课程包" rules={[{ required: true, message: '请选择课程包' }]} extra="仅可选择已发布且包含课时的课程包。">
          <Select showSearch optionFilterProp="label" placeholder="选择已发布课程包" options={qualificationOptions.courses.map((course) => ({ value: course.id, label: `${course.title}（${course.lesson_count} 课时）` }))} />
        </Form.Item>
        <Form.Item name="paper_id" label="试题（试卷）" rules={[{ required: true, message: '请选择试卷' }]} extra="用户学完课程后参加该试卷考试，及格后获得该分类接单资格。">
          <Select showSearch optionFilterProp="label" placeholder="选择已发布试卷" options={qualificationOptions.papers.map((paper) => ({ value: paper.id, label: `${paper.title}（${paper.question_count} 题 · ${paper.pass_score} 分及格）` }))} />
        </Form.Item>
        <Form.Item name="validity_days" label="资格有效期（天）" extra="留空表示长期有效；到期后需重新学习并通过考试。"><InputNumber min={1} max={3650} style={{ width: 200 }} placeholder="长期有效" /></Form.Item>
      </Form>
    </Modal>}
    {canManage && <Modal title="解除分类课程与考试关联" open={removeQualificationTarget !== null} onCancel={() => setRemoveQualificationTarget(null)} onOk={() => void submitRemoveQualification()} okText="确认解除" okButtonProps={{ danger: true }} confirmLoading={submitting} destroyOnHidden>
      <Alert showIcon type="warning" message={removeQualificationTarget ? `解除后「${removeQualificationTarget.label}」分类的任务恢复无需学习与考试即可接单；同时会删除考试模块中该考核规则的学习资料与全部已通过资格，操作不可恢复。` : ''} />
    </Modal>}
    <Modal title={exportTask ? `导出订单 - ${exportTask.title}` : '导出订单'} open={exportTask !== null} onCancel={() => { if (!exportingTaskId) setExportTask(null) }} width={760} okText={exportingTaskId ? '导出中…' : '开始导出'} cancelText="取消" onOk={() => void confirmExport()} confirmLoading={exportingTaskId !== null} closable={exportingTaskId === null} maskClosable={exportingTaskId === null} cancelButtonProps={{ disabled: exportingTaskId !== null }} okButtonProps={{ disabled: exportOptionsLoading || exportFields.length === 0 || exportingTaskId !== null }} destroyOnHidden>
      {exportOptionsLoading ? <div style={{ padding: 32, textAlign: 'center' }}><Spin /><div style={{ marginTop: 12 }}>正在加载导出字段…</div></div> : exportOptions ? <Space direction="vertical" size={12} style={{ width: '100%' }}>
        {exportingTaskId !== null && <Alert showIcon type="info" message="正在生成导出文件，请稍候…" />}
        <Alert showIcon type="info" message={`截图与附件会导出为 ${exportOptions.file_ttl_days} 天有效的限时下载链接；链接过期后重新导出即可。`} />
        <Space wrap><Typography.Text strong>基础字段</Typography.Text><Button size="small" onClick={() => setExportFields([...exportOptions.system_fields, ...exportOptions.submission_fields].map((field) => field.key))}>全选</Button><Button size="small" onClick={() => setExportFields([])}>清空</Button></Space>
        <Checkbox.Group value={exportFields.filter((key) => systemExportKeys.has(key))} onChange={(values) => setExportFields([...exportFields.filter((key) => !systemExportKeys.has(key)), ...(values as string[])])} style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }} options={exportOptions.system_fields.map((field) => ({ value: field.key, label: field.label }))} />
        <Divider style={{ margin: '4px 0' }} />
        <Typography.Text strong>任务提交内容</Typography.Text>
        <Checkbox.Group value={exportFields.filter((key) => submissionExportKeys.has(key))} onChange={(values) => setExportFields([...exportFields.filter((key) => !submissionExportKeys.has(key)), ...(values as string[])])} style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }} options={exportOptions.submission_fields.map((field) => ({ value: field.key, label: field.label }))} />
        {exportOptions.submission_fields.length === 0 && <Typography.Text type="secondary">该任务暂无可选择的提交内容字段。</Typography.Text>}
        <Typography.Text type="secondary">每行对应一个已提交订单，内容取用户最近一次提交。</Typography.Text>
      </Space> : null}
    </Modal>
  </>
}
