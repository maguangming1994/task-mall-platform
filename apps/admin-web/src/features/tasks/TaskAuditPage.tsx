import { Button, Checkbox, Form, Input, InputNumber, Modal, Select, Table, message } from 'antd'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  listTaskSubmissions,
  listTaskReviewReasons,
  type TaskReviewReason,
  reviewTaskSubmission,
  type ManagedTaskSubmission,
} from '../../api/admin'
import { Links, PageHead, Pill, UCell, type PillTone } from '../../components/xq'
import { SubmissionEvidenceGallery } from './SubmissionEvidenceGallery'

function submissionLabels(item: ManagedTaskSubmission) {
  const files = item.content?.fields?.step_files as Record<string, unknown> | undefined
  const labels: Record<string, string> = {}
  for (const step of item.task_steps) {
    const ids = files?.[step.id]
    if (!Array.isArray(ids)) continue
    for (const id of ids) {
      if (typeof id === 'string' && item.file_ids.includes(id)) labels[id] = step.title
    }
  }
  return labels
}

type Measurements = { play_count?: number; view_count?: number }

function WorkText({ value }: { value: string }) {
  return <span style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>
    {value.split(/(https?:\/\/[^\s<>"，。；]+)/gi).map((part, i) => i % 2
      ? <a key={i} href={part} target="_blank" rel="noopener noreferrer">{part}</a> : part)}
  </span>
}

type Rejection = { reason: string; note: string; steps?: string[] }

function reviewScope(item: ManagedTaskSubmission) {
  return item.revision_step_ids?.length ? item.revision_step_ids : item.task_steps.map(step => step.id)
}

function StepDetails({ item }: { item: ManagedTaskSubmission }) {
  const fields = item.content?.fields
  const answers = fields?.steps as Record<string, unknown> | undefined
  const checks = fields?.completed_steps as Record<string, boolean> | undefined
  return <>
    {item.task_steps.map(step => {
      const value = answers?.[step.id]
      const result = item.latest_review?.step_results?.find(r => r.step_id === step.id)
      return <div key={step.id} style={{ padding: '8px 0', borderTop: '1px solid #eee', overflowWrap: 'anywhere' }}>
        <b>{step.title}</b>
        {item.supersedes_submission_id && item.revision_step_ids?.length && !reviewScope(item).includes(step.id) ? ' · 沿用已通过材料' : null}
        {typeof value === 'string' && <div><WorkText value={value} /></div>}
        {checks?.[step.id] && <div>已确认</div>}
        {result && <div>{result.decision === 'approve' ? '已通过' : '需补交'} {result.reason_code && (' · ' + result.reason_code)} {result.note}</div>}
      </div>
    })}
    {item.latest_review && <div>审核记录 · {formatDate(item.latest_review.reviewed_at)} · {item.latest_review.note || statusMeta[item.status]?.label}</div>}
  </>
}

const formatDate = (value: string | null | undefined) =>
  value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

const statusMeta: Record<string, { label: string; tone: PillTone }> = {
  submitted: { label: '待审核', tone: 'orange' },
  reviewing: { label: '审核中', tone: 'blue' },
  approved: { label: '已通过', tone: 'green' },
  rejected: { label: '已驳回', tone: 'red' },
  withdrawn: { label: '已撤回', tone: 'gray' },
  cancelled: { label: '后台取消', tone: 'gray' },
}

const frequencies: Record<string, string> = {
  one_time: '每人一次', daily: '每日成长', weekly: '每周成长', monthly: '每月成长',
  milestone: '永久里程碑', repeatable: '可重复领取',
}
const canApprove = (item: ManagedTaskSubmission) =>
  !item.blocking_case && (!item.supplier_stage || item.supplier_stage === 'first_approve') &&
  (item.status === 'submitted' || item.status === 'reviewing')
const supplierStage = { pending: '等待供应商初审', first_approve: '供应商初审通过', first_reject: '供应商建议退回' }
const queueStatuses = ['submitted', 'reviewing', 'approved', 'rejected']

export function TaskAuditPage({ talentOnly = false }: { talentOnly?: boolean } = {}) {
  const [items, setItems] = useState<ManagedTaskSubmission[]>([])
  const [loading, setLoading] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<string[]>([])
  const [taskType, setTaskType] = useState('')
  const [keywordInput, setKeywordInput] = useState('')
  const [keyword, setKeyword] = useState('')
  const [detail, setDetail] = useState<ManagedTaskSubmission | null>(null)
  const [rejectTarget, setRejectTarget] = useState<ManagedTaskSubmission | null>(null)
  const [rejectForm] = Form.useForm<Rejection>()
  const [reasons, setReasons] = useState<TaskReviewReason[]>([])
  const openReject = async (item: ManagedTaskSubmission) => {
    try {
      const { items } = await listTaskReviewReasons()
      if (!items.length) return messageApi.warning('请先配置启用中的驳回原因。')
      setReasons(items)
      setRejectTarget(item)
    } catch {
      messageApi.error('驳回原因加载失败，请重试。')
    }
  }
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const { items: rows } = await listTaskSubmissions('', talentOnly)
      const merged = rows.filter(item => queueStatuses.includes(item.status))
      merged.sort((a, b) => (b.submitted_at || '').localeCompare(a.submitted_at || ''))
      setItems(merged)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '任务审核列表加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi, talentOnly])

  useEffect(() => { void load() }, [load])

  const filtered = useMemo(() => items.filter((item) => {
    if (taskType && item.task_type !== taskType) return false
    if (status && item.status !== status) return false
    if (keyword && ![item.task_title, item.id, item.task_claim_id, item.batch_ref,
      item.selected_account?.handle, item.selected_account?.nickname]
      .some(value => value?.toLowerCase().includes(keyword.toLowerCase()))) return false
    return true
  }), [items, status, keyword, taskType])

  useEffect(() => { setPage(1); setSelected([]) }, [filtered])
  const pendingItems = filtered.slice((page - 1) * 10, page * 10)
    .filter(item => selected.includes(item.id) && canApprove(item))

  const review = async (item: ManagedTaskSubmission, decision: 'approve' | 'reject', note: string, rejection?: Rejection, measurements?: Measurements) => {
    setSubmitting(true)
    try {
      const stepResults = reviewScope(item).map(step_id => {
        const failed = rejection?.steps?.includes(step_id)
        return { step_id, decision: failed ? 'reject' as const : 'approve' as const,
          reason_code: failed ? rejection?.reason : null, note: failed ? note : null }
      })
      // The review endpoint takes ownership and validates within one transaction.
      await reviewTaskSubmission(item.id, decision, rejection?.reason ?? null, note, stepResults, measurements)
      messageApi.success(decision === 'approve' ? '已通过该任务提交。' : '已驳回该任务提交。')
      await load()
      return true
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '审核操作失败。')
      return false
    } finally {
      setSubmitting(false)
    }
  }

  const batchApprove = () => {
    if (!pendingItems.length) return messageApi.info('请先勾选本页待审核任务。')
    Modal.confirm({
      title: `批量通过 ${pendingItems.length} 条待审核任务`,
      content: '仅处理本页勾选的任务，按本次待审步骤逐条通过，操作会写入审计日志。',
      okText: '确认批量通过',
      cancelText: '取消',
      onOk: async () => {
        setSubmitting(true)
        let succeeded = 0
        for (const item of pendingItems) {
          try {
            const target = item
            const scope = target.revision_step_ids?.length ? target.revision_step_ids : target.task_steps.map((step) => step.id)
            await reviewTaskSubmission(target.id, 'approve', null, '后台批量通过。', scope.map((stepId) => ({ step_id: stepId, decision: 'approve' as const })))
            succeeded += 1
          } catch { /* 单条失败不阻断后续 */ }
        }
        setSubmitting(false)
        messageApi.success(`批量通过完成：成功 ${succeeded} 条，失败 ${pendingItems.length - succeeded} 条。`)
        await load()
      },
    })
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title={talentOnly ? '达人任务审核' : '任务审核'} extra={<Button type="primary" loading={submitting} disabled={loading || !pendingItems.length} onClick={batchApprove}>批量通过（{pendingItems.length}）</Button>} />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={status || 'all'}
          style={{ minWidth: 130 }}
          onChange={(value) => setStatus(value === 'all' ? '' : value)}
          options={[
            { value: 'all', label: '全部状态' },
            { value: 'submitted', label: '待审核' },
            { value: 'reviewing', label: '审核中' },
            { value: 'approved', label: '已通过' },
            { value: 'rejected', label: '已驳回' },
          ]}
        />
        <Select
          value={taskType || 'all'}
          style={{ minWidth: 130 }}
          onChange={(value) => setTaskType(value === 'all' ? '' : value)}
          options={[
            { value: 'all', label: '全部参与频率' },
            ...Object.entries(frequencies).map(([value, label]) => ({ value, label })),
          ]}
        />
        <Input
          placeholder="标题、账号、批次号或交单号"
          style={{ maxWidth: 220 }}
          value={keywordInput}
          onChange={(event) => setKeywordInput(event.target.value)}
          onPressEnter={() => setKeyword(keywordInput.trim())}
          allowClear
        />
        <Button loading={loading} onClick={() => void load()}>刷新</Button>
        <Button type="primary" onClick={() => setKeyword(keywordInput.trim())}>查询</Button>
        <Button onClick={() => { setPage(1); setSelected([]); setStatus(''); setTaskType(''); setKeywordInput(''); setKeyword('') }}>重置</Button>
      </div>

      <div className="xq-card xq-table">
        <Table
          rowKey="id"
          size="middle"
          loading={loading}
          dataSource={filtered}
          rowSelection={{
            selectedRowKeys: selected,
            onChange: keys => setSelected(keys.map(String)),
            getCheckboxProps: item => ({ disabled: submitting || !canApprove(item) }),
          }}
          pagination={{ current: page, pageSize: 10, showSizeChanger: false,
            onChange: next => { setPage(next); setSelected([]) }, showTotal: (total) => `共 ${total} 条` }}
          columns={[
            { title: '任务标题', dataIndex: 'task_title', render: (value: string) => <span style={{ fontWeight: 600 }}>{value || '—'}</span> },
            {
              title: '提交用户',
              render: (_: unknown, item: ManagedTaskSubmission) => (
                <div style={{ overflowWrap: 'anywhere' }}>
                  <UCell name={`用户 ${item.user_id.slice(-4) || '—'}`} sub={`ID:${item.user_id}`} />
                  {item.selected_account && <div>{item.batch_position ? `第 ${item.batch_position} 份 · ` : ''}{item.selected_account.handle}</div>}
                </div>
              ),
            },
            { title: '参与频率', render: (_, item) => frequencies[item.task_type] || item.task_type },
            { title: '类目', render: (_: unknown, item: ManagedTaskSubmission) => item.talent_category_name || '—' },
            {
              title: '播放 / 浏览',
              width: 130,
              render: (_: unknown, item: ManagedTaskSubmission) => item.talent_only
                ? `${(item.play_count ?? 0).toLocaleString()} / ${(item.view_count ?? 0).toLocaleString()}`
                : '—',
            },
            {
              title: '提交附件',
              width: 100,
              render: (_, item: ManagedTaskSubmission) => item.file_ids.length
                ? <Button type="link" size="small" onClick={() => setDetail(item)}>查看 {item.file_ids.length} 个</Button>
                : '—',
            },
            {
              title: '状态',
              render: (_: unknown, item: ManagedTaskSubmission) => {
                const meta = statusMeta[item.status] ?? { label: item.status, tone: 'gray' as PillTone }
                return <><Pill tone={meta.tone}>{meta.label}</Pill>
                  {item.supplier_stage && <div>{supplierStage[item.supplier_stage]}</div>}</>
              },
            },
            { title: '提交时间', dataIndex: 'submitted_at', render: (value: string) => formatDate(value) },
            {
              title: '操作',
              render: (_: unknown, item: ManagedTaskSubmission) => {
                const pending = item.status === 'submitted' || item.status === 'reviewing'
                return (
                  <Links items={[
                    { label: '查看', onClick: () => setDetail(item) },
                    pending && Boolean(item.blocking_case) && { label: '风险冻结', onClick: () => setDetail(item) },
                    canApprove(item) && (item.talent_only
                      ? { label: '核对并通过', onClick: () => setDetail(item) }
                      : { label: '通过', onClick: () => { void review(item, 'approve', '后台审核通过。') } }),
                    pending && item.supplier_stage !== 'pending' && { label: '驳回', danger: true, onClick: () => { void openReject(item) } },
                  ]} />
                )
              },
            },
          ]}
        />
      </div>

      <Modal destroyOnHidden width={720} title="任务提交详情" open={detail !== null} footer={null} onCancel={() => setDetail(null)}>
        {detail && (
          <div style={{ lineHeight: 2 }}>
            <p><b>任务：</b>{detail.task_title}</p>
            <p><b>提交用户：</b>{detail.user_id}（第 {detail.submission_no} 次提交）</p>
            {detail.selected_account && <div style={{ overflowWrap: 'anywhere' }}>
              <p><b>交单账号：</b>{detail.selected_account.nickname}（{detail.selected_account.handle}）</p>
              <p><b>领取批次：</b>{detail.batch_ref}{detail.batch_position ? ` · 第 ${detail.batch_position} 份` : ''}</p>
            </div>}
            <p><b>状态：</b>{statusMeta[detail.status]?.label ?? detail.status} · 提交于 {formatDate(detail.submitted_at)}</p>
            {detail.supplier_stage && <p><b>供应商初审：</b>{supplierStage[detail.supplier_stage]}</p>}
            <p><b>文字说明：</b><WorkText value={detail.content?.text || '无'} /></p>
            {detail.public_data_verification && <div>
              <b>作品原链接 </b><WorkText value={detail.public_data_verification.original_url} />
              <div>公开数据比对预警 {detail.public_data_verification.warning_count} 项</div>
            </div>}
            {detail.blocking_case && <p role="alert" style={{ color: '#ad4e00' }}>
              风险案件已冻结奖励，暂不能通过或发奖。请到<a href="#/tasks/list">任务管理</a>核查案件 {detail.blocking_case}，处理后刷新列表。
            </p>}
            <StepDetails item={detail} />
            <div style={{ borderTop: '1px solid #eee', marginTop: 16, paddingTop: 12 }}>
              <b>提交附件（{detail.file_ids.length}）</b>
              <div><SubmissionEvidenceGallery submissionId={detail.id} fileIds={detail.file_ids} labels={submissionLabels(detail)} /></div>
            </div>
            {detail.talent_only && <div style={{ borderTop: '1px solid #eee', marginTop: 16, paddingTop: 12 }}>
              <b>作品数据</b>　播放 {detail.play_count ?? 0} · 浏览 {detail.view_count ?? 0}
              {canApprove(detail) &&
                <Form<Measurements> key={detail.id} layout="vertical" preserve={false}
                  onFinish={async values => {
                    if (await review(detail, 'approve', '后台核对达人作品通过。', undefined, values)) setDetail(null)
                  }}>
                  <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap' }}>
                    {(['play_count', 'view_count'] as const).map(field =>
                      <Form.Item key={field} name={field} label={field === 'play_count' ? '修正播放量' : '修正浏览量'}
                        rules={[{ type: 'integer', min: 0, max: 100000000000, message: '请填写有效的非负整数' }]}>
                        <InputNumber style={{ width: 200 }} placeholder="留空沿用提交值" />
                      </Form.Item>)}
                  </div>
                  <Button type="primary" htmlType="submit" loading={submitting}>确认数据并通过</Button>
                </Form>}
            </div>}
          </div>
        )}
      </Modal>

      <Modal
        title="驳回任务提交"
        open={rejectTarget !== null}
        onCancel={() => setRejectTarget(null)}
        onOk={() => rejectForm.submit()}
        okText="确认驳回"
        cancelText="取消"
        confirmLoading={submitting}
        destroyOnHidden
      >
        <Form
          key={rejectTarget?.id}
          preserve={false}
          initialValues={{ steps: rejectTarget && reviewScope(rejectTarget).length === 1 ? reviewScope(rejectTarget) : [] }}
          form={rejectForm}
          layout="vertical"
          onFinish={async (values) => {
            if (!rejectTarget) return
            const ok = await review(rejectTarget, 'reject', values.note.trim(), values)
            if (ok) setRejectTarget(null)
          }}
        >
          {rejectTarget && reviewScope(rejectTarget).length > 0 && (
            <Form.Item name="steps" label="需补交的步骤" extra="本次审核范围内未勾选的步骤将通过，已通过的材料不会要求重交。"
              rules={[{ type: 'array', required: true, min: 1, message: '请选择需补交的步骤' }]}>
              <Checkbox.Group options={reviewScope(rejectTarget).map(id => ({
                value: id, label: rejectTarget.task_steps.find(step => step.id === id)?.title ?? id,
              }))} />
            </Form.Item>
          )}
          <Form.Item name="reason" label="驳回原因" rules={[{ required: true, message: '请选择驳回原因' }]}>
            <Select placeholder="选择驳回原因" options={reasons.map(r => ({ value: r.code, label: r.label }))} />
          </Form.Item>
          <Form.Item name="note" label="补交说明" rules={[{ required: true, min: 2, transform: (v: string) => v?.trim(), message: '请填写至少两个字的补交说明' }]}>
            <Input.TextArea rows={3} maxLength={500} placeholder="说明驳回原因，用户补交时会看到该说明" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}
