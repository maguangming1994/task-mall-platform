import {
  Alert,
  Button,
  Descriptions,
  Drawer,
  Empty,
  Form,
  Input,
  InputNumber,
  Modal,
  Select,
  Space,
  Table,
  Tabs,
  Typography,
  message,
} from 'antd'
import { useCallback, useEffect, useState } from 'react'
import { ApiError, verifyAdminRecent } from '../../api/admin'
import {
  cancelAiLabTask,
  capabilityLabels,
  createAiLabTemplate,
  decideAiLabReview,
  formatMicros,
  getAiLabCapabilities,
  getAiLabTask,
  getAiLabUsage,
  listAiLabQuotas,
  listAiLabReviews,
  listAiLabTasks,
  listAiLabTemplates,
  retryAiLabTask,
  reviewStatusLabels,
  taskStatusLabels,
  updateAiLabQuota,
  updateAiLabTemplate,
  type AiLabCapability,
  type AiLabQuotaRow,
  type AiLabReview,
  type AiLabTask,
  type AiLabTemplate,
  type AiLabUsageSummary,
} from '../../api/aiLab'
import { PageHead, Pill, type PillTone } from '../../components/xq'

const formatDate = (value: string | null | undefined) =>
  value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

const capabilityTone: Record<string, PillTone> = { copy: 'blue', image: 'green', video: 'orange' }

const statusTone = (status: string): PillTone => {
  if (status === 'succeeded' || status === 'approved') return 'green'
  if (status === 'failed' || status === 'rejected') return 'red'
  if (status === 'queued' || status === 'pending') return 'orange'
  return 'gray'
}

function RecentVerifyModal({
  open,
  onCancel,
  onVerified,
}: {
  open: boolean
  onCancel: () => void
  onVerified: () => void
}) {
  const [form] = Form.useForm<{ password: string; mfa_code?: string }>()
  const [loading, setLoading] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const submit = async (values: { password: string; mfa_code?: string }) => {
    setLoading(true)
    try {
      await verifyAdminRecent(values.password, values.mfa_code?.trim() || undefined)
      form.resetFields()
      onVerified()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '近期验证失败。')
    } finally {
      setLoading(false)
    }
  }

  return (
    <Modal
      open={open}
      title="安全验证"
      onCancel={() => {
        form.resetFields()
        onCancel()
      }}
      onOk={() => form.submit()}
      confirmLoading={loading}
      okText="验证并继续"
      destroyOnClose
    >
      {contextHolder}
      <Typography.Paragraph type="secondary">
        该操作会写入审计日志，需要验证当前管理员密码。
      </Typography.Paragraph>
      <Form form={form} layout="vertical" onFinish={submit}>
        <Form.Item name="password" label="登录密码" rules={[{ required: true, message: '请输入密码' }]}>
          <Input.Password autoComplete="current-password" />
        </Form.Item>
        <Form.Item name="mfa_code" label="动态验证码（如已开启）">
          <Input maxLength={6} />
        </Form.Item>
      </Form>
    </Modal>
  )
}

const CapabilityAlert = ({ items }: { items: AiLabCapability[] }) => {
  const problems = items.filter((item) => item.status !== 'ready')
  if (problems.length === 0) return null
  return (
    <Alert
      type="warning"
      showIcon
      style={{ marginBottom: 16 }}
      message="部分 AI 能力尚未就绪"
      description={problems.map((item) => `${capabilityLabels[item.code] ?? item.code}：${item.reason ?? item.status}`).join('；')}
    />
  )
}

export function AiLabTasksPage() {
  const [capabilities, setCapabilities] = useState<AiLabCapability[]>([])
  const [tasks, setTasks] = useState<AiLabTask[]>([])
  const [total, setTotal] = useState(0)
  const [loading, setLoading] = useState(false)
  const [filters, setFilters] = useState<Record<string, string>>({ page: '1', page_size: '20' })
  const [detail, setDetail] = useState<AiLabTask | null>(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [pendingAction, setPendingAction] = useState<{ type: 'retry' | 'cancel'; task: AiLabTask } | null>(null)
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAiLabTasks({
        capability: filters.capability,
        status: filters.status,
        review_status: filters.review_status,
        keyword: filters.keyword,
        page: Number(filters.page ?? 1),
        page_size: Number(filters.page_size ?? 20),
      })
      setTasks(result.items)
      setTotal(result.pagination.total)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '任务列表加载失败。')
    } finally {
      setLoading(false)
    }
  }, [filters, messageApi])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    getAiLabCapabilities()
      .then((result) => setCapabilities(result.capabilities as AiLabCapability[]))
      .catch(() => setCapabilities([]))
  }, [])

  const openDetail = async (task: AiLabTask) => {
    setDetail(task)
    setDetailLoading(true)
    try {
      setDetail(await getAiLabTask(task.id))
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '任务详情加载失败。')
    } finally {
      setDetailLoading(false)
    }
  }

  const executeAction = async () => {
    if (!pendingAction) return
    try {
      if (pendingAction.type === 'retry') {
        await retryAiLabTask(pendingAction.task.id)
        messageApi.success('已重新提交任务。')
      } else {
        await cancelAiLabTask(pendingAction.task.id)
        messageApi.success('任务已取消，额度已退回。')
      }
      setPendingAction(null)
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '操作失败。')
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="AI 生成任务" extra={<Button onClick={() => void load()}>刷新</Button>} />
      <CapabilityAlert items={capabilities} />

      <div className="xq-card" style={{ marginBottom: 16, display: 'flex', gap: 12, flexWrap: 'wrap' }}>
        <Select
          allowClear
          placeholder="能力"
          style={{ width: 140 }}
          value={filters.capability || undefined}
          onChange={(value) => setFilters((prev) => ({ ...prev, capability: value ?? '', page: '1' }))}
          options={Object.entries(capabilityLabels).map(([value, label]) => ({ value, label }))}
        />
        <Select
          allowClear
          placeholder="任务状态"
          style={{ width: 140 }}
          value={filters.status || undefined}
          onChange={(value) => setFilters((prev) => ({ ...prev, status: value ?? '', page: '1' }))}
          options={Object.entries(taskStatusLabels).map(([value, label]) => ({ value, label }))}
        />
        <Select
          allowClear
          placeholder="审核状态"
          style={{ width: 140 }}
          value={filters.review_status || undefined}
          onChange={(value) => setFilters((prev) => ({ ...prev, review_status: value ?? '', page: '1' }))}
          options={Object.entries(reviewStatusLabels).map(([value, label]) => ({ value, label }))}
        />
        <Input.Search
          allowClear
          placeholder="任务标题"
          style={{ width: 220 }}
          onSearch={(value) => setFilters((prev) => ({ ...prev, keyword: value, page: '1' }))}
        />
      </div>

      <div className="xq-card">
        <Table<AiLabTask>
          rowKey="id"
          loading={loading}
          dataSource={tasks}
          pagination={{
            current: Number(filters.page ?? 1),
            pageSize: Number(filters.page_size ?? 20),
            total,
            showSizeChanger: false,
            onChange: (page) => setFilters((prev) => ({ ...prev, page: String(page) })),
          }}
          columns={[
            { title: '任务号', dataIndex: 'id', width: 210, ellipsis: true },
            {
              title: '能力',
              dataIndex: 'capability',
              width: 100,
              render: (value: string) => (
                <Pill tone={capabilityTone[value] ?? 'gray'}>{capabilityLabels[value] ?? value}</Pill>
              ),
            },
            { title: '标题', dataIndex: 'title', ellipsis: true },
            {
              title: '状态',
              dataIndex: 'status',
              width: 100,
              render: (value: string) => <Pill tone={statusTone(value)}>{taskStatusLabels[value] ?? value}</Pill>,
            },
            {
              title: '审核',
              dataIndex: 'review_status',
              width: 100,
              render: (value: string) => <Pill tone={statusTone(value)}>{reviewStatusLabels[value] ?? value}</Pill>,
            },
            {
              title: '成本',
              dataIndex: 'actual_cost_micros',
              width: 110,
              render: (value: number, row) => formatMicros(value || row.estimated_cost_micros),
            },
            { title: '创建时间', dataIndex: 'created_at', width: 170, render: formatDate },
            {
              title: '操作',
              width: 190,
              render: (_, row) => (
                <Space>
                  <Button size="small" onClick={() => void openDetail(row)}>详情</Button>
                  {['queued', 'running', 'finalizing'].includes(row.status) && (
                    <Button size="small" danger onClick={() => setPendingAction({ type: 'cancel', task: row })}>取消</Button>
                  )}
                  {['failed', 'canceled', 'succeeded'].includes(row.status) && (
                    <Button size="small" onClick={() => setPendingAction({ type: 'retry', task: row })}>重试</Button>
                  )}
                </Space>
              ),
            },
          ]}
        />
      </div>

      <Drawer
        open={detail !== null}
        width={620}
        title={detail ? `任务详情 · ${detail.title}` : '任务详情'}
        onClose={() => setDetail(null)}
      >
        {detailLoading && <Typography.Paragraph type="secondary">加载中…</Typography.Paragraph>}
        {detail && !detailLoading && (
          <>
            <Descriptions column={1} size="small" bordered>
              <Descriptions.Item label="任务号">{detail.id}</Descriptions.Item>
              <Descriptions.Item label="能力">{capabilityLabels[detail.capability] ?? detail.capability}</Descriptions.Item>
              <Descriptions.Item label="状态">{taskStatusLabels[detail.status] ?? detail.status}（{detail.progress}%）</Descriptions.Item>
              <Descriptions.Item label="审核">{reviewStatusLabels[detail.review_status] ?? detail.review_status}</Descriptions.Item>
              <Descriptions.Item label="模型">{detail.provider_model ?? '—'}</Descriptions.Item>
              <Descriptions.Item label="上游任务号">{detail.provider_task_id ?? '—'}</Descriptions.Item>
              <Descriptions.Item label="预估成本">{formatMicros(detail.estimated_cost_micros)}</Descriptions.Item>
              <Descriptions.Item label="实际成本">{formatMicros(detail.actual_cost_micros)}</Descriptions.Item>
              <Descriptions.Item label="创建时间">{formatDate(detail.created_at)}</Descriptions.Item>
              <Descriptions.Item label="完成时间">{formatDate(detail.finished_at)}</Descriptions.Item>
            </Descriptions>

            {detail.error_message && (
              <Alert
                style={{ marginTop: 16 }}
                type="error"
                showIcon
                message={detail.error_code ?? '任务失败'}
                description={detail.error_message}
              />
            )}

            {detail.result?.content && (
              <>
                <Typography.Title level={5} style={{ marginTop: 20 }}>生成文案</Typography.Title>
                <Typography.Paragraph style={{ whiteSpace: 'pre-wrap' }}>{detail.result.content}</Typography.Paragraph>
              </>
            )}

            {detail.result?.asset && (
              <>
                <Typography.Title level={5} style={{ marginTop: 20 }}>生成结果</Typography.Title>
                {detail.result.asset.kind === 'video' ? (
                  <video src={detail.result.asset.url} controls style={{ width: '100%', borderRadius: 8 }} />
                ) : (
                  <img src={detail.result.asset.url} alt="AI 生成结果" style={{ width: '100%', borderRadius: 8 }} />
                )}
              </>
            )}

            {detail.prompt_snapshot && (
              <>
                <Typography.Title level={5} style={{ marginTop: 20 }}>提示词快照</Typography.Title>
                <Typography.Paragraph type="secondary" style={{ whiteSpace: 'pre-wrap' }}>{detail.prompt_snapshot}</Typography.Paragraph>
              </>
            )}

            {detail.events && detail.events.length > 0 && (
              <>
                <Typography.Title level={5} style={{ marginTop: 20 }}>时间线</Typography.Title>
                <Space direction="vertical" style={{ width: '100%' }}>
                  {detail.events.map((event, index) => (
                    <div key={`${event.to_status}-${index}`} className="xq-card" style={{ padding: 10 }}>
                      <Space>
                        <Pill tone={statusTone(event.to_status)}>{taskStatusLabels[event.to_status] ?? event.to_status}</Pill>
                        <Typography.Text>{event.message}</Typography.Text>
                      </Space>
                      <div><Typography.Text type="secondary">{formatDate(event.created_at)} · {event.source}</Typography.Text></div>
                    </div>
                  ))}
                </Space>
              </>
            )}
          </>
        )}
      </Drawer>

      <RecentVerifyModal
        open={pendingAction !== null}
        onCancel={() => setPendingAction(null)}
        onVerified={() => void executeAction()}
      />
    </div>
  )
}

export function AiLabTemplatesPage() {
  const [templates, setTemplates] = useState<AiLabTemplate[]>([])
  const [capability, setCapability] = useState<string>('')
  const [loading, setLoading] = useState(false)
  const [editing, setEditing] = useState<AiLabTemplate | null>(null)
  const [formOpen, setFormOpen] = useState(false)
  const [saving, setSaving] = useState(false)
  const [verifyOpen, setVerifyOpen] = useState(false)
  const [form] = Form.useForm<Partial<AiLabTemplate>>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAiLabTemplates({ capability: capability || undefined })
      setTemplates(result.items)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '模板加载失败。')
    } finally {
      setLoading(false)
    }
  }, [capability, messageApi])

  useEffect(() => { void load() }, [load])

  const openCreate = () => {
    setEditing(null)
    form.resetFields()
    form.setFieldsValue({ capability: 'copy', status: 'draft', sort_weight: 0 })
    setFormOpen(true)
  }

  const openEdit = (template: AiLabTemplate) => {
    setEditing(template)
    form.setFieldsValue({
      ...template,
      variables: (template.variables ?? []) as unknown as string[],
      options: template.options ?? {},
    })
    setFormOpen(true)
  }

  const save = async () => {
    const values = await form.validateFields()
    setSaving(true)
    try {
      if (editing) {
        await updateAiLabTemplate(editing.id, values)
        messageApi.success('模板已更新，版本号已递增。')
      } else {
        await createAiLabTemplate(values)
        messageApi.success('模板已创建。')
      }
      setFormOpen(false)
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '保存失败。')
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="AI 模板与提示词"
        extra={(
          <Space>
            <Select
              allowClear
              placeholder="能力"
              style={{ width: 140 }}
              value={capability || undefined}
              onChange={(value) => setCapability(value ?? '')}
              options={Object.entries(capabilityLabels).map(([value, label]) => ({ value, label }))}
            />
            <Button onClick={() => void load()}>刷新</Button>
            <Button type="primary" onClick={openCreate}>新建模板</Button>
          </Space>
        )}
      />

      <div className="xq-card">
        <Table<AiLabTemplate>
          rowKey="id"
          loading={loading}
          dataSource={templates}
          pagination={false}
          columns={[
            { title: '名称', dataIndex: 'name' },
            {
              title: '能力',
              dataIndex: 'capability',
              width: 110,
              render: (value: string) => <Pill tone={capabilityTone[value] ?? 'gray'}>{capabilityLabels[value] ?? value}</Pill>,
            },
            { title: 'Code', dataIndex: 'code', width: 150 },
            { title: '版本', dataIndex: 'version', width: 80 },
            {
              title: '状态',
              dataIndex: 'status',
              width: 100,
              render: (value: string) => (
                <Pill tone={value === 'active' ? 'green' : value === 'archived' ? 'gray' : 'orange'}>
                  {value === 'active' ? '启用' : value === 'archived' ? '归档' : '草稿'}
                </Pill>
              ),
            },
            { title: '排序', dataIndex: 'sort_weight', width: 80 },
            { title: '更新时间', dataIndex: 'updated_at', width: 180, render: formatDate },
            {
              title: '操作',
              width: 100,
              render: (_, row) => <Button size="small" onClick={() => openEdit(row)}>编辑</Button>,
            },
          ]}
        />
      </div>

      <Modal
        open={formOpen}
        title={editing ? `编辑模板 · ${editing.name}` : '新建模板'}
        width={760}
        onCancel={() => setFormOpen(false)}
        onOk={() => setVerifyOpen(true)}
        confirmLoading={saving}
        okText="保存"
        destroyOnClose
      >
        <Form form={form} layout="vertical">
          <Space style={{ width: '100%' }} size={16}>
            <Form.Item name="capability" label="能力" rules={[{ required: true }]} style={{ width: 200 }}>
              <Select
                disabled={Boolean(editing)}
                options={Object.entries(capabilityLabels).map(([value, label]) => ({ value, label }))}
              />
            </Form.Item>
            <Form.Item name="code" label="模板 Code" rules={[{ required: true, pattern: /^[a-z0-9_]+$/ }]} style={{ width: 220 }}>
              <Input disabled={Boolean(editing)} placeholder="dish_preview" />
            </Form.Item>
            <Form.Item name="status" label="状态" style={{ width: 140 }}>
              <Select options={[
                { value: 'draft', label: '草稿' },
                { value: 'active', label: '启用' },
                { value: 'archived', label: '归档' },
              ]} />
            </Form.Item>
            <Form.Item name="sort_weight" label="排序" style={{ width: 100 }}>
              <InputNumber min={0} max={100000} style={{ width: '100%' }} />
            </Form.Item>
          </Space>
          <Form.Item name="name" label="模板名称" rules={[{ required: true }]}>
            <Input maxLength={80} />
          </Form.Item>
          <Form.Item name="description" label="说明">
            <Input maxLength={255} />
          </Form.Item>
          <Form.Item name="prompt_template" label="提示词模板" rules={[{ required: true }]}>
            <Input.TextArea rows={5} placeholder="支持 {topic}、{keywords}、{tone} 变量" />
          </Form.Item>
          <Form.Item name="negative_prompt" label="负向提示词">
            <Input.TextArea rows={2} />
          </Form.Item>
          <Form.Item name="system_prompt" label="System Prompt（仅文案）">
            <Input.TextArea rows={2} />
          </Form.Item>
        </Form>
      </Modal>

      <RecentVerifyModal
        open={verifyOpen}
        onCancel={() => setVerifyOpen(false)}
        onVerified={() => {
          setVerifyOpen(false)
          void save()
        }}
      />
    </div>
  )
}

export function AiLabQuotasPage() {
  const [quotas, setQuotas] = useState<AiLabQuotaRow[]>([])
  const [usage, setUsage] = useState<AiLabUsageSummary | null>(null)
  const [ledger, setLedger] = useState<Array<{ id: string; scope_type: string; scope_id: number; capability: string; type: string; units: number; cost_micros: number; reason: string | null; created_at: string | null }>>([])
  const [loading, setLoading] = useState(false)
  const [editing, setEditing] = useState<AiLabQuotaRow | null>(null)
  const [verifyOpen, setVerifyOpen] = useState(false)
  const [form] = Form.useForm<{ monthly_limit: number; bonus_units?: number; reason?: string }>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [quotaResult, usageResult] = await Promise.all([
        listAiLabQuotas({ page_size: 50 }),
        getAiLabUsage({ page_size: 50 }),
      ])
      setQuotas(quotaResult.items)
      setUsage(usageResult.summary)
      setLedger(usageResult.items)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '额度与成本加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const saveQuota = async () => {
    if (!editing) return
    const values = await form.validateFields()
    try {
      await updateAiLabQuota(editing.id, values)
      messageApi.success('额度已更新。')
      setEditing(null)
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '额度更新失败。')
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="AI 额度与成本" extra={<Button onClick={() => void load()}>刷新</Button>} />

      <Tabs
        items={[
          {
            key: 'quotas',
            label: '额度管理',
            children: (
              <div className="xq-card">
                <Table<AiLabQuotaRow>
                  rowKey="id"
                  loading={loading}
                  dataSource={quotas}
                  pagination={false}
                  columns={[
                    { title: '范围', width: 120, render: (_, row) => `${row.scope_type === 'store' ? '门店' : '用户'} #${row.scope_id}` },
                    {
                      title: '能力',
                      dataIndex: 'capability',
                      width: 110,
                      render: (value: string) => <Pill tone={capabilityTone[value] ?? 'gray'}>{capabilityLabels[value] ?? value}</Pill>,
                    },
                    { title: '账期', dataIndex: 'period', width: 100 },
                    { title: '月额度', dataIndex: 'limit', width: 90 },
                    { title: '加赠', dataIndex: 'bonus', width: 80 },
                    { title: '已用', dataIndex: 'used', width: 80 },
                    { title: '预留', dataIndex: 'reserved', width: 80 },
                    {
                      title: '可用',
                      dataIndex: 'available',
                      width: 80,
                      render: (value: number) => <Typography.Text strong>{value}</Typography.Text>,
                    },
                    {
                      title: '操作',
                      width: 100,
                      render: (_, row) => (
                        <Button
                          size="small"
                          onClick={() => {
                            setEditing(row)
                            form.setFieldsValue({ monthly_limit: row.limit, bonus_units: row.bonus, reason: '' })
                          }}
                        >
                          调整
                        </Button>
                      ),
                    },
                  ]}
                  locale={{ emptyText: <Empty description="暂无额度记录（用户首次生成后产生）" /> }}
                />
              </div>
            ),
          },
          {
            key: 'usage',
            label: '成本与流水',
            children: (
              <>
                <div className="xq-card" style={{ marginBottom: 16, display: 'flex', gap: 32 }}>
                  <div>
                    <Typography.Text type="secondary">今日成本</Typography.Text>
                    <Typography.Title level={3} style={{ margin: 0 }}>{formatMicros(usage?.today_cost_micros ?? 0)}</Typography.Title>
                  </div>
                  <div>
                    <Typography.Text type="secondary">本月成本</Typography.Text>
                    <Typography.Title level={3} style={{ margin: 0 }}>{formatMicros(usage?.month_cost_micros ?? 0)}</Typography.Title>
                  </div>
                  {(usage?.by_capability ?? []).map((item) => (
                    <div key={item.capability}>
                      <Typography.Text type="secondary">{capabilityLabels[item.capability] ?? item.capability} · {item.tasks} 单</Typography.Text>
                      <Typography.Title level={4} style={{ margin: 0 }}>{formatMicros(item.cost_micros)}</Typography.Title>
                    </div>
                  ))}
                </div>
                <div className="xq-card">
                  <Table
                    rowKey="id"
                    dataSource={ledger}
                    pagination={false}
                    columns={[
                      { title: '时间', dataIndex: 'created_at', width: 180, render: formatDate },
                      { title: '范围', width: 120, render: (_, row) => `${row.scope_type === 'store' ? '门店' : '用户'} #${row.scope_id}` },
                      { title: '能力', dataIndex: 'capability', width: 100, render: (value: string) => capabilityLabels[value] ?? value },
                      { title: '类型', dataIndex: 'type', width: 100 },
                      { title: '数量', dataIndex: 'units', width: 80 },
                      { title: '成本', dataIndex: 'cost_micros', width: 100, render: (value: number) => formatMicros(value) },
                      { title: '备注', dataIndex: 'reason', ellipsis: true },
                    ]}
                  />
                </div>
              </>
            ),
          },
        ]}
      />

      <Modal
        open={editing !== null}
        title={editing ? `调整额度 · ${capabilityLabels[editing.capability] ?? editing.capability} #${editing.scope_id}` : '调整额度'}
        onCancel={() => setEditing(null)}
        onOk={() => setVerifyOpen(true)}
        okText="保存"
        destroyOnClose
      >
        <Form form={form} layout="vertical">
          <Form.Item name="monthly_limit" label="月度额度" rules={[{ required: true }]}>
            <InputNumber min={0} max={100000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="bonus_units" label="运营加赠">
            <InputNumber min={0} max={100000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="reason" label="调整原因">
            <Input maxLength={255} />
          </Form.Item>
        </Form>
      </Modal>

      <RecentVerifyModal
        open={verifyOpen}
        onCancel={() => setVerifyOpen(false)}
        onVerified={() => {
          setVerifyOpen(false)
          void saveQuota()
        }}
      />
    </div>
  )
}

export function AiLabReviewsPage() {
  const [reviews, setReviews] = useState<AiLabReview[]>([])
  const [status, setStatus] = useState('pending')
  const [capability, setCapability] = useState('')
  const [loading, setLoading] = useState(false)
  const [viewing, setViewing] = useState<AiLabReview | null>(null)
  const [decision, setDecision] = useState<'approve' | 'reject'>('approve')
  const [reason, setReason] = useState('')
  const [verifyOpen, setVerifyOpen] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAiLabReviews({ status, capability: capability || undefined })
      setReviews(result.items)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '审核队列加载失败。')
    } finally {
      setLoading(false)
    }
  }, [capability, status, messageApi])

  useEffect(() => { void load() }, [load])

  const submitDecision = async () => {
    if (!viewing) return
    if (decision === 'reject' && reason.trim() === '') {
      messageApi.warning('驳回时请填写原因。')
      return
    }
    try {
      await decideAiLabReview(viewing.id, decision, reason.trim() || undefined)
      messageApi.success(decision === 'approve' ? '已通过审核。' : '已驳回。')
      setViewing(null)
      setReason('')
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '审核操作失败。')
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="AI 内容审核"
        extra={(
          <Space>
            <Select
              style={{ width: 140 }}
              value={status}
              onChange={setStatus}
              options={[
                { value: 'pending', label: '待审核' },
                { value: 'approved', label: '已通过' },
                { value: 'rejected', label: '已驳回' },
              ]}
            />
            <Select
              allowClear
              placeholder="能力"
              style={{ width: 140 }}
              value={capability || undefined}
              onChange={(value) => setCapability(value ?? '')}
              options={Object.entries(capabilityLabels).map(([value, label]) => ({ value, label }))}
            />
            <Button onClick={() => void load()}>刷新</Button>
          </Space>
        )}
      />

      <div className="xq-card">
        <Table<AiLabReview>
          rowKey="id"
          loading={loading}
          dataSource={reviews}
          pagination={false}
          columns={[
            {
              title: '能力',
              width: 100,
              render: (_, row) => (
                <Pill tone={capabilityTone[row.task?.capability ?? ''] ?? 'gray'}>
                  {capabilityLabels[row.task?.capability ?? ''] ?? '—'}
                </Pill>
              ),
            },
            { title: '任务标题', ellipsis: true, render: (_, row) => row.task?.title ?? '—' },
            {
              title: '风险',
              dataIndex: 'risk_level',
              width: 90,
              render: (value: string) => <Pill tone={value === 'high' ? 'red' : value === 'medium' ? 'orange' : 'green'}>{value}</Pill>,
            },
            {
              title: '命中规则',
              dataIndex: 'rule_hits',
              width: 180,
              ellipsis: true,
              render: (value: string[]) => (value.length ? value.join('、') : '—'),
            },
            {
              title: '状态',
              dataIndex: 'status',
              width: 100,
              render: (value: string) => <Pill tone={statusTone(value)}>{reviewStatusLabels[value] ?? value}</Pill>,
            },
            { title: '提交时间', dataIndex: 'created_at', width: 180, render: formatDate },
            {
              title: '操作',
              width: 120,
              render: (_, row) => (
                <Button size="small" onClick={() => { setViewing(row); setDecision('approve'); setReason(''); }}>
                  查看审核
                </Button>
              ),
            },
          ]}
          locale={{ emptyText: <Empty description="当前没有待处理内容" /> }}
        />
      </div>

      <Drawer
        open={viewing !== null}
        width={640}
        title="内容审核"
        onClose={() => setViewing(null)}
        extra={viewing?.status === 'pending' ? (
          <Space>
            <Button
              onClick={() => { setDecision('reject'); setVerifyOpen(true) }}
              danger
            >
              驳回
            </Button>
            <Button
              type="primary"
              onClick={() => { setDecision('approve'); setVerifyOpen(true) }}
            >
              通过
            </Button>
          </Space>
        ) : null}
      >
        {viewing && (
          <>
            <Descriptions column={1} size="small" bordered>
              <Descriptions.Item label="任务">{viewing.task?.title ?? '—'}</Descriptions.Item>
              <Descriptions.Item label="能力">{capabilityLabels[viewing.task?.capability ?? ''] ?? '—'}</Descriptions.Item>
              <Descriptions.Item label="风险等级">{viewing.risk_level}</Descriptions.Item>
              <Descriptions.Item label="命中规则">{viewing.rule_hits.length ? viewing.rule_hits.join('、') : '—'}</Descriptions.Item>
              <Descriptions.Item label="当前状态">{reviewStatusLabels[viewing.status] ?? viewing.status}</Descriptions.Item>
            </Descriptions>

            {viewing.task?.result?.content && (
              <>
                <Typography.Title level={5} style={{ marginTop: 20 }}>文案内容</Typography.Title>
                <Typography.Paragraph style={{ whiteSpace: 'pre-wrap' }}>{viewing.task.result.content}</Typography.Paragraph>
              </>
            )}

            {viewing.asset && (
              <>
                <Typography.Title level={5} style={{ marginTop: 20 }}>生成结果</Typography.Title>
                {viewing.asset.kind === 'video' ? (
                  <video src={viewing.asset.url} controls style={{ width: '100%', borderRadius: 8 }} />
                ) : (
                  <img src={viewing.asset.url} alt="待审核结果" style={{ width: '100%', borderRadius: 8 }} />
                )}
              </>
            )}

            {viewing.status === 'pending' && (
              <Input.TextArea
                style={{ marginTop: 20 }}
                rows={3}
                placeholder="审核意见（驳回时必填）"
                value={reason}
                onChange={(event) => setReason(event.target.value)}
              />
            )}
          </>
        )}
      </Drawer>

      <RecentVerifyModal
        open={verifyOpen}
        onCancel={() => setVerifyOpen(false)}
        onVerified={() => {
          setVerifyOpen(false)
          void submitDecision()
        }}
      />
    </div>
  )
}