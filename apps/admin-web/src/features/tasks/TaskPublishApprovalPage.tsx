import { Button, Form, Input, Modal, Select, Table, Tag, message } from 'antd'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  listTaskPublishApprovals,
  reviewManagedTaskPublish,
  verifyAdminRecent,
  type ManagedTask,
} from '../../api/admin'
import { PageHead, Pill, type PillTone } from '../../components/xq'
import { OperationLogDrawer } from '../../components/OperationLogDrawer'

const formatDate = (value: string | null | undefined) =>
  value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

const statusMeta: Record<string, { label: string; tone: PillTone }> = {
  pending: { label: '待复核', tone: 'orange' },
  approved: { label: '已批准', tone: 'green' },
  rejected: { label: '已驳回', tone: 'red' },
  withdrawn: { label: '已撤回', tone: 'gray' },
}

const categoryLabels: Record<string, string> = {
  onboarding: '新人引导',
  daily: '日常任务',
  community: '社区互动',
  commerce: '商业推广',
  research: '调研',
  campaign: '活动',
  errand: '跑腿代办',
  study: '学习助力',
  skill: '技能服务',
  lost_found: '失物招领',
  teamup: '组队拼单',
}

export function TaskPublishApprovalPage() {
  const [tasks, setTasks] = useState<ManagedTask[]>([])
  const [status, setStatus] = useState<'pending' | 'approved' | 'rejected' | 'withdrawn'>('pending')
  const [loading, setLoading] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [reviewTarget, setReviewTarget] = useState<ManagedTask | null>(null)
  const [logTarget, setLogTarget] = useState<ManagedTask | null>(null)
  const [decision, setDecision] = useState<'approve' | 'reject'>('approve')
  const [form] = Form.useForm<{ note: string; password: string; mfa_code?: string }>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listTaskPublishApprovals()
      setTasks(result.items)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '任务发布申请加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const items = useMemo(
    () => tasks.filter((task) => task.publish_approval?.status === status),
    [tasks, status],
  )

  const openReview = (task: ManagedTask, next: 'approve' | 'reject') => {
    setDecision(next)
    setReviewTarget(task)
    form.resetFields()
  }

  const submitReview = async (values: { note: string; password: string; mfa_code?: string }) => {
    if (!reviewTarget) return
    setSubmitting(true)
    try {
      await verifyAdminRecent(values.password, values.mfa_code?.trim() || undefined)
      await reviewManagedTaskPublish(reviewTarget.id, decision, values.note.trim())
      messageApi.success(decision === 'approve' ? '已批准该任务发布，发布人可继续发布。' : '已驳回该任务发布。')
      setReviewTarget(null)
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '任务发布复核失败。')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="任务发布审核" extra={<Button onClick={() => void load()}>刷新</Button>} />

      <div className="xq-card" style={{ marginBottom: 16, display: 'flex', gap: 12, alignItems: 'center' }}>
        <Select
          value={status}
          style={{ width: 160 }}
          onChange={(value) => setStatus(value)}
          options={[
            { value: 'pending', label: '待复核' },
            { value: 'approved', label: '已批准' },
            { value: 'rejected', label: '已驳回' },
            { value: 'withdrawn', label: '已撤回' },
          ]}
        />
        <span style={{ color: '#8c8c8c' }}>共 {items.length} 条任务发布复核记录</span>
      </div>

      <div className="xq-card xq-table">
        <Table
          rowKey="id"
          size="middle"
          loading={loading}
          dataSource={items}
          pagination={{ pageSize: 10, showTotal: (total) => `共 ${total} 条` }}
          columns={[
            {
              title: '任务',
              render: (_: unknown, task: ManagedTask) => (
                <div>
                  <div style={{ fontWeight: 600 }}>{task.title}</div>
                  <div style={{ color: '#8c8c8c', fontSize: 12 }}>
                    v{task.task_version.version_no} · {task.is_platform_wide ? '平台任务' : '定向任务'}
                    {task.talent_only ? ' · 达人专属' : ''}
                  </div>
                </div>
              ),
            },
            { title: '分类', width: 110, render: (_: unknown, task: ManagedTask) => categoryLabels[task.category] ?? task.category },
            { title: '奖励次数', width: 100, dataIndex: 'reward_quota_total' },
            {
              title: '触发规则',
              render: (_: unknown, task: ManagedTask) => (
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                  {(task.publish_approval?.triggered_rules ?? []).length === 0
                    ? '—'
                    : task.publish_approval?.triggered_rules.map((rule) => <Tag key={rule}>{rule}</Tag>)}
                </div>
              ),
            },
            { title: '申请时间', width: 170, render: (_: unknown, task: ManagedTask) => formatDate(task.publish_approval?.created_at) },
            {
              title: '状态',
              width: 110,
              render: (_: unknown, task: ManagedTask) => {
                const value = task.publish_approval?.status ?? 'pending'
                const meta = statusMeta[value] ?? { label: value, tone: 'gray' as PillTone }
                return <Pill tone={meta.tone}>{meta.label}</Pill>
              },
            },
            { title: '复核意见', dataIndex: ['publish_approval', 'review_note'], render: (value: string | null) => value || '—' },
            {
              title: '操作',
              width: 150,
              render: (_: unknown, task: ManagedTask) => (
                <div style={{ display: 'flex', gap: 8 }}>
                  {task.publish_approval?.status === 'pending' && (
                    <>
                      <Button size="small" type="primary" onClick={() => openReview(task, 'approve')}>批准</Button>
                      <Button size="small" danger onClick={() => openReview(task, 'reject')}>驳回</Button>
                    </>
                  )}
                  <Button size="small" onClick={() => setLogTarget(task)}>日志</Button>
                </div>
              ),
            },
          ]}
        />
      </div>

      <Modal
        title={decision === 'approve' ? '批准任务发布' : '驳回任务发布'}
        open={reviewTarget !== null}
        onCancel={() => setReviewTarget(null)}
        onOk={() => form.submit()}
        okText={decision === 'approve' ? '确认批准' : '确认驳回'}
        cancelText="取消"
        confirmLoading={submitting}
        destroyOnHidden
      >
        {reviewTarget && (
          <div style={{ marginBottom: 16, padding: 12, borderRadius: 8, background: '#f7f8fa' }}>
            <div style={{ fontWeight: 600 }}>{reviewTarget.title}</div>
            <div style={{ color: '#8c8c8c', fontSize: 12 }}>奖励次数 {reviewTarget.reward_quota_total}</div>
          </div>
        )}
        <Form form={form} layout="vertical" onFinish={submitReview}>
          <Form.Item name="note" label="复核意见" rules={[{ required: true, min: 2, message: '请填写复核意见' }]}>
            <Input.TextArea rows={3} maxLength={500} placeholder="说明批准或驳回的原因" />
          </Form.Item>
          <Form.Item name="password" label="管理员密码" rules={[{ required: true, message: '请输入管理员密码' }]}>
            <Input.Password autoComplete="current-password" placeholder="用于二次身份确认" />
          </Form.Item>
          <Form.Item name="mfa_code" label="动态验证码（如已开启）">
            <Input maxLength={6} placeholder="选填" />
          </Form.Item>
        </Form>
      </Modal>

      <OperationLogDrawer
        open={logTarget !== null}
        onClose={() => setLogTarget(null)}
        subjectType="task"
        subjectId={logTarget?.id}
        title="任务发布审核日志"
      />
    </div>
  )
}