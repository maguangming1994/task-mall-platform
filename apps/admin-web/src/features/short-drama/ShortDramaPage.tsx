import {
  ApiOutlined,
  CheckOutlined,
  CloseOutlined,
  CloudUploadOutlined,
  DashboardOutlined,
  DownloadOutlined,
  EditOutlined,
  EyeOutlined,
  FolderOpenOutlined,
  PlayCircleOutlined,
  PlusOutlined,
  ProjectOutlined,
  RedoOutlined,
  ReloadOutlined,
  RocketOutlined,
  SafetyCertificateOutlined,
  StopOutlined,
  TeamOutlined,
  VideoCameraOutlined,
  WalletOutlined,
} from '@ant-design/icons'
import {
  Alert,
  App as AntApp,
  AutoComplete,
  Button,
  Col,
  ConfigProvider,
  Descriptions,
  Drawer,
  Empty,
  Form,
  Input,
  InputNumber,
  Modal,
  Pagination,
  Progress,
  Row,
  Select,
  Space,
  Spin,
  Table,
  Tabs,
  Tag,
  Typography,
  Upload,
  theme,
  type TableColumnsType,
  type UploadFile,
  type UploadProps,
} from 'antd'
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react'
import { ApiError } from '../../api/admin'
import {
  cancelShortDramaJob,
  cancelShortDramaProject,
  createShortDramaProject,
  createShortDramaProvider,
  createShortDramaTenant,
  getShortDramaDashboard,
  getShortDramaProject,
  listShortDramaJobs,
  listShortDramaLedger,
  listShortDramaLibrary,
  listShortDramaProjects,
  listShortDramaProviders,
  listShortDramaReviews,
  listShortDramaTenants,
  retryShortDramaProject,
  reviewShortDramaProject,
  updateShortDramaProvider,
  updateShortDramaTenant,
  uploadShortDramaSourceFile,
  type ShortDramaDashboard,
  type ShortDramaJob,
  type ShortDramaLedger,
  type ShortDramaProject,
  type ShortDramaProjectInput,
  type ShortDramaProvider,
  type ShortDramaProviderInput,
  type ShortDramaReview,
  type ShortDramaSourceFile,
  type ShortDramaTenant,
  type ShortDramaTenantInput,
} from '../../api/shortDrama'
import './shortDrama.css'

const dateTime = (value?: string | null) => value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'
const numberText = (value?: number | null) => typeof value === 'number' ? new Intl.NumberFormat('zh-CN').format(value) : '—'
const percent = (value?: number | null) => Math.max(0, Math.min(100, Number(value ?? 0)))

const statusLabels: Record<string, string> = {
  draft: '草稿', queued: '排队中', pending: '待处理', processing: '生成中', running: '运行中',
  finalizing: '合成中', reviewing: '审核中', pending_review: '待审核', completed: '已完成',
  succeeded: '已成功', failed: '失败', canceled: '已取消', cancelled: '已取消', approved: '已通过',
  rejected: '已驳回', active: '启用', disabled: '停用', inactive: '停用', suspended: '已暂停',
  settled: '已结算', refunded: '已退款', held: '预扣中',
}

const typeLabels: Record<string, string> = {
  story: '故事创作', script: '剧本扩写', adaptation: '小说改编', douyin: '抖音', kuaishou: '快手',
  wechat: '微信视频号', other: '其他平台', realistic: '真人写实', anime: '国风动漫', cinematic: '电影质感',
  ai: 'AI 配音', original: '保留原声', none: '无配音', embedded: '内嵌字幕', external: '独立字幕',
  purchase: '充值入账', recharge: '充值入账', hold: '积分预扣', reserve: '额度预占', settle: '生成结算', consume: '生成消耗', refund: '失败退款',
  allocate_in: '分配转入', allocate_out: '分配转出', adjust: '后台调整', agent: '代理商', tenant: '租户', direct: '平台直营', campus: '校园租户',
  enterprise: '企业租户', video: '视频生成', text: '文本模型', tts: '语音合成', llm: '文本模型', image: '图像生成', compose: '成片合成',
  script_analysis: '剧本拆解', storyboard: '分镜生成', voice: '配音合成', subtitle: '字幕处理', review: '内容审核',
  low: '低风险', medium: '中风险', high: '高风险', critical: '严重风险',
}

const labelOf = (value?: string | null) => value ? (typeLabels[value] ?? statusLabels[value] ?? value) : '—'

function StatusTag({ value }: { value?: string | null }) {
  if (!value) return <Tag>—</Tag>
  const color = ['completed', 'succeeded', 'approved', 'active'].includes(value)
    ? 'green'
    : ['failed', 'rejected', 'critical'].includes(value)
      ? 'red'
      : ['queued', 'pending', 'pending_review', 'reviewing', 'medium'].includes(value)
        ? 'gold'
        : ['processing', 'running', 'finalizing'].includes(value) ? 'processing' : 'default'
  return <Tag color={color}>{statusLabels[value] ?? labelOf(value)}</Tag>
}

const errorText = (cause: unknown, fallback: string) => {
  if (cause instanceof ApiError || cause instanceof Error) return cause.message
  return fallback
}

function RequestError({ error, onRetry }: { error: unknown; onRetry: () => void }) {
  if (!error) return null
  const forbidden = error instanceof ApiError && error.status === 403
  return (
    <Alert
      className="sd-request-error"
      type={forbidden ? 'warning' : 'error'}
      showIcon
      message={forbidden ? '当前账号没有此功能的访问权限' : '数据加载失败'}
      description={forbidden ? '请联系管理员配置 short_drama.view 或相应的短剧工场操作权限。' : errorText(error, '请求未完成，请稍后重试。')}
      action={<Button size="small" onClick={onRetry}>重新加载</Button>}
    />
  )
}

function useTabRequest<T>(active: boolean, loader: () => Promise<T>) {
  const [data, setData] = useState<T | null>(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const sequence = useRef(0)

  const reload = useCallback(async () => {
    const requestId = ++sequence.current
    setLoading(true)
    setError(null)
    try {
      const result = await loader()
      if (requestId === sequence.current) setData(result)
      return result
    } catch (cause) {
      if (requestId === sequence.current) setError(cause)
      throw cause
    } finally {
      if (requestId === sequence.current) setLoading(false)
    }
  }, [loader])

  useEffect(() => {
    if (!active) return
    void reload().catch(() => undefined)
    return () => { sequence.current += 1 }
  }, [active, reload])

  return { data, loading, error, reload }
}

const emptyTable = (description: string) => ({ emptyText: <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={description} /> })

function SectionHead({ eyebrow, title, description, extra }: { eyebrow?: string; title: string; description?: string; extra?: ReactNode }) {
  return (
    <div className="sd-section-head">
      <div>
        {eyebrow ? <span className="sd-eyebrow">{eyebrow}</span> : null}
        <h2>{title}</h2>
        {description ? <p>{description}</p> : null}
      </div>
      {extra ? <div className="sd-section-actions">{extra}</div> : null}
    </div>
  )
}

function dashboardMetric(data: ShortDramaDashboard | null, keys: string[]) {
  if (!data) return '—'
  for (const key of keys) {
    const value = data[key]
    if (typeof value === 'number') return numberText(value)
  }
  return '—'
}

function DashboardPanel({ active, onNavigate }: { active: boolean; onNavigate: (key: string) => void }) {
  const loader = useCallback(() => getShortDramaDashboard(), [])
  const { data, loading, error, reload } = useTabRequest(active, loader)
  const statusEntries = Object.entries(data?.status_counts ?? {}).filter(([, value]) => typeof value === 'number')
  const statusTotal = statusEntries.reduce((sum, [, value]) => sum + Number(value), 0)

  const recentColumns: TableColumnsType<ShortDramaProject> = [
    { title: '项目', dataIndex: 'title', render: (value, row) => <><div className="sd-primary-cell">{value}</div><small>{row.tenant_name}</small></> },
    { title: '状态', dataIndex: 'status', width: 100, render: (value) => <StatusTag value={value} /> },
    { title: '进度', dataIndex: 'progress', width: 130, render: (value) => <Progress percent={percent(value)} size="small" /> },
    { title: '创建时间', dataIndex: 'created_at', width: 165, render: dateTime },
  ]

  return (
    <Spin spinning={loading && !data}>
      <RequestError error={error} onRetry={() => void reload().catch(() => undefined)} />
      <div className="sd-kpi-grid">
        {[
          { label: '项目总数', value: dashboardMetric(data, ['project_count', 'total_projects', 'projects_total']), note: '全部短剧创作项目', icon: <ProjectOutlined /> },
          { label: '正在生成', value: dashboardMetric(data, ['processing_project_count', 'processing_projects', 'running_project_count']), note: '排队与生产中项目', icon: <VideoCameraOutlined /> },
          { label: '已完成成片', value: dashboardMetric(data, ['completed_project_count', 'completed_projects']), note: '已进入成片库的项目', icon: <PlayCircleOutlined /> },
          { label: '待内容审核', value: dashboardMetric(data, ['pending_review_count', 'pending_reviews']), note: '等待人工复核', icon: <SafetyCertificateOutlined /> },
        ].map((item) => (
          <div className="sd-kpi" key={item.label}>
            <div className="sd-kpi-top"><span>{item.label}</span><i>{item.icon}</i></div>
            <strong>{item.value}</strong>
            <small>{item.note}</small>
          </div>
        ))}
      </div>

      <div className="sd-ops-strip">
        <span>代理 / 租户 <b>{dashboardMetric(data, ['tenant_count', 'total_tenants'])}</b></span>
        <span>本月消耗额度 <b>{dashboardMetric(data, ['monthly_used_credits', 'monthly_credits', 'month_credits'])}</b></span>
        <span>运行中任务 <b>{dashboardMetric(data, ['running_job_count', 'running_jobs'])}</b></span>
        <span>租户额度余额 <b>{dashboardMetric(data, ['credit_balance', 'total_credit_balance'])}</b></span>
      </div>

      <Row gutter={[18, 18]}>
        <Col xs={24} xl={15}>
          <section className="sd-panel sd-panel-fill">
            <SectionHead
              eyebrow="RECENT PRODUCTIONS"
              title="最近创作"
              description="项目状态与进度来自短剧工场实时接口。"
              extra={<Button size="small" onClick={() => onNavigate('projects')}>全部项目</Button>}
            />
            <Table<ShortDramaProject>
              rowKey="public_id"
              size="small"
              columns={recentColumns}
              dataSource={data?.recent_projects ?? []}
              pagination={false}
              locale={emptyTable(data ? '暂无创作项目，从一键创作开始。' : '暂无统计数据')}
            />
          </section>
        </Col>
        <Col xs={24} xl={9}>
          <section className="sd-panel sd-panel-fill">
            <SectionHead eyebrow="PIPELINE" title="项目状态分布" />
            {statusEntries.length ? (
              <div className="sd-status-list">
                {statusEntries.map(([status, count]) => (
                  <div key={status}>
                    <div><StatusTag value={status} /><b>{numberText(Number(count))}</b></div>
                    <Progress percent={statusTotal ? (Number(count) / statusTotal) * 100 : 0} showInfo={false} strokeColor="#c9ff70" />
                  </div>
                ))}
              </div>
            ) : <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="暂无状态分布数据" />}
          </section>
        </Col>
      </Row>

      <section className="sd-panel sd-jobs-panel">
        <SectionHead
          eyebrow="LIVE JOBS"
          title="最近执行任务"
          description="供应商、模型和失败原因均取自真实任务记录。"
          extra={<Button size="small" icon={<ReloadOutlined />} onClick={() => void reload().catch(() => undefined)}>刷新</Button>}
        />
        <Table<ShortDramaJob>
          rowKey="public_id"
          size="small"
          dataSource={data?.recent_jobs ?? []}
          pagination={false}
          locale={emptyTable('暂无执行任务')}
          columns={[
            { title: '项目 / 阶段', render: (_, row) => <><div className="sd-primary-cell">{row.project_title}</div><small>{labelOf(row.stage)}</small></> },
            { title: '供应商 / 模型', render: (_, row) => <>{row.provider || '—'}<small className="sd-block">{row.provider_model || '未指定模型'}</small></> },
            { title: '状态', dataIndex: 'status', render: (value) => <StatusTag value={value} /> },
            { title: '进度', dataIndex: 'progress', render: (value) => <Progress percent={percent(value)} size="small" /> },
            { title: '创建时间', dataIndex: 'created_at', render: dateTime },
          ]}
        />
      </section>
    </Spin>
  )
}

function CreatePanel({ active, onCreated }: { active: boolean; onCreated: () => void }) {
  const [form] = Form.useForm<ShortDramaProjectInput>()
  const { message } = AntApp.useApp()
  const [submitting, setSubmitting] = useState(false)
  const [uploading, setUploading] = useState(false)
  const [sourceFile, setSourceFile] = useState<ShortDramaSourceFile | null>(null)
  const [fileList, setFileList] = useState<UploadFile[]>([])
  const tenantLoader = useCallback(() => listShortDramaTenants({ page: 1, page_size: 100, status: 'active' }), [])
  const providerLoader = useCallback(() => listShortDramaProviders({ page: 1, page_size: 100, status: 'active', capability: 'video' }), [])
  const tenants = useTabRequest(active, tenantLoader)
  const providers = useTabRequest(active, providerLoader)
  const modelOptions = Array.from(new Set((providers.data?.items ?? []).map((item) => item.model).filter(Boolean)))
    .map((value) => ({ value, label: value }))

  const submit = async (values: ShortDramaProjectInput) => {
    setSubmitting(true)
    try {
      const project = await createShortDramaProject({
        ...values,
        source_path: sourceFile?.source_path,
        source_name: sourceFile?.source_name,
      })
      message.success(`项目「${project.title}」已提交，生成任务已进入项目中心。`)
      form.resetFields()
      setSourceFile(null)
      setFileList([])
      onCreated()
    } catch (cause) {
      message.error(errorText(cause, '项目创建失败，请检查创作参数。'))
    } finally {
      setSubmitting(false)
    }
  }

  const customRequest: UploadProps['customRequest'] = async (options) => {
    const file = options.file as File
    setUploading(true)
    try {
      const uploaded = await uploadShortDramaSourceFile(file)
      setSourceFile(uploaded)
      setFileList([{ uid: uploaded.source_path, name: file.name, status: 'done' }])
      options.onSuccess?.(uploaded)
      message.success('补充素材已上传。')
    } catch (cause) {
      setSourceFile(null)
      setFileList([{ uid: file.name, name: file.name, status: 'error' }])
      options.onError?.(cause instanceof Error ? cause : new Error('上传失败'))
      message.error(errorText(cause, '素材上传失败。'))
    } finally {
      setUploading(false)
    }
  }

  return (
    <div className="sd-create-layout">
      <section className="sd-panel sd-create-main">
        <SectionHead
          eyebrow="ONE-CLICK PRODUCTION"
          title="把一个故事，交给生产流水线"
          description="提交故事与规格后，系统会创建真实生成任务；是否产出成片取决于视频供应商的实际执行结果。"
        />
        <Alert
          className="sd-notice"
          type="warning"
          showIcon
          message="真实生成与失败退款"
          description="短剧视频由已配置的真实视频供应商生成，不使用模拟结果。若未配置可用供应商，任务会失败，预扣额度将按失败退款流程退回。提交成功不代表全部剧集已经生成。"
        />
        <RequestError error={tenants.error} onRetry={() => void tenants.reload().catch(() => undefined)} />
        <RequestError error={providers.error} onRetry={() => void providers.reload().catch(() => undefined)} />
        <Form<ShortDramaProjectInput>
          form={form}
          layout="vertical"
          onFinish={submit}
          initialValues={{
            creation_type: 'story', target_platform: 'douyin', style: 'realistic', ratio: '9:16',
            episodes: 6, episode_duration: 90, voice_mode: 'ai', subtitle_mode: 'embedded',
          }}
        >
          <Row gutter={16}>
            <Col xs={24} md={14}>
              <Form.Item name="title" label="项目名称" rules={[{ required: true, message: '请输入项目名称' }, { max: 120, message: '项目名称不能超过 120 字' }]}>
                <Input placeholder="例如：雾港来信" showCount maxLength={120} />
              </Form.Item>
            </Col>
            <Col xs={24} md={10}>
              <Form.Item name="tenant_id" label="归属代理 / 租户" rules={[{ required: true, message: '请选择额度扣费租户' }]}>
                <Select
                  allowClear
                  showSearch
                  optionFilterProp="label"
                  loading={tenants.loading}
                  placeholder="选择额度扣费租户"
                  options={(tenants.data?.items ?? []).map((item) => ({ value: item.public_id, label: `${item.name} · 余额 ${numberText(item.credit_balance)}` }))}
                />
              </Form.Item>
            </Col>
          </Row>
          <Form.Item name="story" label="故事 / 剧本" rules={[{ required: true, message: '请输入故事或剧本内容' }, { min: 20, message: '请至少输入 20 个字，便于拆解剧情' }]}>
            <Input.TextArea rows={8} showCount maxLength={20000} placeholder="写下故事梗概、人物关系、关键冲突与结局。也可在下方补充 TXT、DOCX 或 PDF 素材。" />
          </Form.Item>
          <Form.Item label="补充素材（可选）" extra="支持 TXT、DOCX、PDF；文件会先上传到短剧工场，再随项目提交。">
            <Upload
              accept=".txt,.docx,.pdf"
              maxCount={1}
              fileList={fileList}
              disabled={uploading}
              customRequest={customRequest}
              beforeUpload={(file) => {
                if (!/\.(txt|docx|pdf)$/i.test(file.name)) {
                  message.error('仅支持 TXT、DOCX、PDF 文件。')
                  return Upload.LIST_IGNORE
                }
                return true
              }}
              onChange={(info) => setFileList(info.fileList.slice(-1))}
              onRemove={() => { setSourceFile(null); setFileList([]); return true }}
            >
              <Button icon={<CloudUploadOutlined />} loading={uploading}>上传补充素材</Button>
            </Upload>
          </Form.Item>
          <Row gutter={16}>
            <Col xs={24} md={8}>
              <Form.Item name="creation_type" label="创作类型" rules={[{ required: true }]}>
                <Select options={['story', 'script', 'adaptation'].map((value) => ({ value, label: labelOf(value) }))} />
              </Form.Item>
            </Col>
            <Col xs={24} md={8}>
              <Form.Item name="target_platform" label="目标平台" rules={[{ required: true }]}>
                <Select options={['douyin', 'kuaishou', 'wechat', 'other'].map((value) => ({ value, label: labelOf(value) }))} />
              </Form.Item>
            </Col>
            <Col xs={24} md={8}>
              <Form.Item name="style" label="视觉风格" rules={[{ required: true }]}>
                <Select options={['realistic', 'anime', 'cinematic'].map((value) => ({ value, label: labelOf(value) }))} />
              </Form.Item>
            </Col>
            <Col xs={12} md={6}>
              <Form.Item name="ratio" label="画面比例" rules={[{ required: true }]}>
                <Select options={['9:16', '16:9', '1:1'].map((value) => ({ value, label: value }))} />
              </Form.Item>
            </Col>
            <Col xs={12} md={6}>
              <Form.Item name="episodes" label="计划集数" rules={[{ required: true, message: '请输入计划集数' }]}>
                <InputNumber min={1} max={12} precision={0} style={{ width: '100%' }} addonAfter="集" />
              </Form.Item>
            </Col>
            <Col xs={12} md={6}>
              <Form.Item name="episode_duration" label="单集时长" rules={[{ required: true, message: '请输入单集时长' }]}>
                <InputNumber min={5} max={600} precision={0} style={{ width: '100%' }} addonAfter="秒" />
              </Form.Item>
            </Col>
            <Col xs={12} md={6}>
              <Form.Item name="voice_mode" label="配音方式" rules={[{ required: true }]}>
                <Select options={['ai', 'original', 'none'].map((value) => ({ value, label: labelOf(value) }))} />
              </Form.Item>
            </Col>
            <Col xs={24} md={12}>
              <Form.Item name="video_model" label="视频模型" rules={[{ required: true, message: '请输入或选择视频模型' }]} extra="可选择已启用供应商模型，也可输入由后端支持的模型标识。">
                <AutoComplete options={modelOptions} placeholder="输入视频模型标识" />
              </Form.Item>
            </Col>
            <Col xs={24} md={12}>
              <Form.Item name="subtitle_mode" label="字幕方式" rules={[{ required: true }]}>
                <Select options={['embedded', 'external', 'none'].map((value) => ({ value, label: labelOf(value) }))} />
              </Form.Item>
            </Col>
          </Row>
          <div className="sd-submit-bar">
            <span>提交后可在项目中心查看每一阶段的真实状态、失败原因与额度变化。</span>
            <Button type="primary" size="large" htmlType="submit" icon={<RocketOutlined />} loading={submitting}>创建项目并开始生成</Button>
          </div>
        </Form>
      </section>
      <aside className="sd-create-aside">
        <span className="sd-eyebrow">PRODUCTION PIPELINE</span>
        <h3>从文本到镜头</h3>
        {[
          ['01', '故事拆解', '识别人物、场景与剧情节拍'],
          ['02', '分镜生成', '按集数和画幅组织镜头'],
          ['03', '视频与配音', '调用已配置的供应商和模型'],
          ['04', '合成与审核', '字幕合成后进入内容复核'],
        ].map(([index, title, text]) => (
          <div className="sd-pipeline-step" key={index}><i>{index}</i><div><b>{title}</b><span>{text}</span></div></div>
        ))}
        <p>流程展示仅说明生产能力，不代表当前项目进度。实际执行记录以项目详情与任务监控为准。</p>
      </aside>
    </div>
  )
}

function ProjectDetailDrawer({ open, project, loading, onClose }: { open: boolean; project: ShortDramaProject | null; loading: boolean; onClose: () => void }) {
  return (
    <Drawer open={open} onClose={onClose} width={760} title="项目详情" extra={project ? <StatusTag value={project.status} /> : null}>
      <Spin spinning={loading}>
        {project ? (
          <>
            <Descriptions column={2} size="small" bordered items={[
              { key: 'title', label: '项目名称', children: project.title, span: 2 },
              { key: 'tenant', label: '归属租户', children: project.tenant_name },
              { key: 'id', label: '项目 ID', children: <Typography.Text copyable>{project.public_id}</Typography.Text> },
              { key: 'type', label: '创作类型', children: labelOf(project.creation_type) },
              { key: 'platform', label: '目标平台', children: labelOf(project.target_platform) },
              { key: 'style', label: '视觉风格', children: labelOf(project.style) },
              { key: 'ratio', label: '画面比例', children: project.ratio },
              { key: 'episodes', label: '计划集数', children: `${project.episodes} 集` },
              { key: 'duration', label: '单集时长', children: `${project.episode_duration} 秒` },
              { key: 'voice', label: '配音', children: labelOf(project.voice_mode) },
              { key: 'subtitle', label: '字幕', children: labelOf(project.subtitle_mode) },
              { key: 'model', label: '视频模型', children: project.video_model, span: 2 },
              { key: 'progress', label: '整体进度', children: <Progress percent={percent(project.progress)} size="small" />, span: 2 },
              { key: 'credits', label: '预估 / 实际额度', children: `${numberText(project.estimated_credits)} / ${numberText(project.actual_credits)}` },
              { key: 'created', label: '创建时间', children: dateTime(project.created_at) },
            ]} />
            <div className="sd-detail-block"><h3>故事 / 剧本</h3><p>{project.story || '—'}</p></div>
            {project.error_message ? <Alert type="error" showIcon message="项目执行失败" description={project.error_message} /> : null}
            {project.review_note ? <Alert type="info" showIcon message="审核意见" description={project.review_note} /> : null}
            <div className="sd-detail-block">
              <h3>创作规格</h3>
              {project.spec && Object.keys(project.spec).length ? <pre>{JSON.stringify(project.spec, null, 2)}</pre> : <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="没有扩展规格" />}
            </div>
            <div className="sd-detail-block">
              <h3>成片输出</h3>
              {project.output_url ? <Button type="primary" icon={<PlayCircleOutlined />} href={project.output_url} target="_blank">打开成片</Button> : <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="成片尚未生成；单条供应商结果不代表全部剧集完成。" />}
            </div>
            <div className="sd-detail-block">
              <h3>执行任务</h3>
              <Table<ShortDramaJob>
                rowKey="public_id"
                size="small"
                dataSource={project.jobs ?? []}
                pagination={false}
                locale={emptyTable('暂无任务记录')}
                columns={[
                  { title: '阶段', dataIndex: 'stage', render: labelOf },
                  { title: '状态', dataIndex: 'status', render: (value) => <StatusTag value={value} /> },
                  { title: '进度', dataIndex: 'progress', render: (value) => <Progress percent={percent(value)} size="small" /> },
                  { title: '供应商', render: (_, row) => row.provider ? `${row.provider} / ${row.provider_model ?? '—'}` : '—' },
                ]}
              />
            </div>
          </>
        ) : !loading ? <Empty description="未加载到项目详情" /> : null}
      </Spin>
    </Drawer>
  )
}

function ProjectsPanel({ active }: { active: boolean }) {
  const { message, modal } = AntApp.useApp()
  const [filters, setFilters] = useState({ status: '', keyword: '', page: 1, page_size: 10 })
  const loader = useCallback(() => listShortDramaProjects(filters), [filters])
  const { data, loading, error, reload } = useTabRequest(active, loader)
  const [detailOpen, setDetailOpen] = useState(false)
  const [detail, setDetail] = useState<ShortDramaProject | null>(null)
  const [detailLoading, setDetailLoading] = useState(false)

  const refresh = () => void reload().catch(() => undefined)
  const openDetail = async (project: ShortDramaProject) => {
    setDetail(project)
    setDetailOpen(true)
    setDetailLoading(true)
    try { setDetail(await getShortDramaProject(project.public_id)) }
    catch (cause) { message.error(errorText(cause, '项目详情加载失败。')) }
    finally { setDetailLoading(false) }
  }

  const act = (project: ShortDramaProject, action: 'cancel' | 'retry') => {
    modal.confirm({
      title: action === 'cancel' ? '取消短剧项目？' : '重试短剧项目？',
      content: action === 'cancel' ? `将停止「${project.title}」的可取消任务，实际额度以取消后的流水为准。` : `将按原创作规格重新提交「${project.title}」，请以新的任务状态为准。`,
      okText: action === 'cancel' ? '确认取消' : '确认重试',
      okButtonProps: action === 'cancel' ? { danger: true } : undefined,
      onOk: async () => {
        try {
          if (action === 'cancel') await cancelShortDramaProject(project.public_id)
          else await retryShortDramaProject(project.public_id)
          message.success(action === 'cancel' ? '项目已取消。' : '项目已重新提交。')
          refresh()
        } catch (cause) { message.error(errorText(cause, '项目操作失败。')); throw cause }
      },
    })
  }

  const columns: TableColumnsType<ShortDramaProject> = [
    { title: '项目', dataIndex: 'title', fixed: 'left', width: 210, render: (value, row) => <><div className="sd-primary-cell">{value}</div><small>{row.public_id}</small></> },
    { title: '租户', dataIndex: 'tenant_name', width: 130 },
    { title: '创作规格', width: 190, render: (_, row) => <>{row.episodes} 集 · {row.ratio}<small className="sd-block">{row.video_model} / {labelOf(row.style)}</small></> },
    { title: '状态', dataIndex: 'status', width: 105, render: (value) => <StatusTag value={value} /> },
    { title: '进度', dataIndex: 'progress', width: 150, render: (value) => <Progress percent={percent(value)} size="small" /> },
    { title: '额度（预估 / 实际）', width: 150, render: (_, row) => `${numberText(row.estimated_credits)} / ${numberText(row.actual_credits)}` },
    { title: '创建时间', dataIndex: 'created_at', width: 165, render: dateTime },
    {
      title: '操作', fixed: 'right', width: 190, render: (_, row) => (
        <Space size={2} wrap>
          <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => void openDetail(row)}>详情</Button>
          {['failed', 'canceled', 'cancelled'].includes(row.status) ? <Button type="link" size="small" icon={<RedoOutlined />} onClick={() => act(row, 'retry')}>重试</Button> : null}
          {['queued', 'pending', 'processing', 'running'].includes(row.status) ? <Button type="link" danger size="small" icon={<StopOutlined />} onClick={() => act(row, 'cancel')}>取消</Button> : null}
        </Space>
      ),
    },
  ]

  return (
    <section className="sd-panel">
      <SectionHead eyebrow="PROJECT CENTER" title="项目中心" description="筛选项目、跟踪真实生成进度，并处理取消和失败重试。" extra={<Button icon={<ReloadOutlined />} onClick={refresh}>刷新</Button>} />
      <RequestError error={error} onRetry={refresh} />
      <div className="sd-toolbar">
        <Select allowClear placeholder="项目状态" style={{ width: 150 }} value={filters.status || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, status: value ?? '', page: 1 }))}
          options={['queued', 'processing', 'pending_review', 'completed', 'failed', 'canceled'].map((value) => ({ value, label: statusLabels[value] }))} />
        <Input.Search allowClear placeholder="搜索项目名称" style={{ width: 260 }} onSearch={(value) => setFilters((prev) => ({ ...prev, keyword: value, page: 1 }))} />
      </div>
      <Table<ShortDramaProject>
        rowKey="public_id"
        loading={loading}
        columns={columns}
        dataSource={data?.items ?? []}
        locale={emptyTable('没有符合条件的短剧项目')}
        scroll={{ x: 1250 }}
        pagination={{ current: filters.page, pageSize: filters.page_size, total: data?.pagination.total ?? 0, showSizeChanger: true, showTotal: (total) => `共 ${total} 个项目` }}
        onChange={(pagination) => setFilters((prev) => ({ ...prev, page: pagination.current ?? 1, page_size: pagination.pageSize ?? 10 }))}
      />
      <ProjectDetailDrawer open={detailOpen} project={detail} loading={detailLoading} onClose={() => setDetailOpen(false)} />
    </section>
  )
}

function LibraryPanel({ active }: { active: boolean }) {
  const { message } = AntApp.useApp()
  const [filters, setFilters] = useState({ keyword: '', page: 1, page_size: 12 })
  const loader = useCallback(() => listShortDramaLibrary(filters), [filters])
  const { data, loading, error, reload } = useTabRequest(active, loader)
  const [preview, setPreview] = useState<ShortDramaProject | null>(null)
  const refresh = () => void reload().catch(() => undefined)

  const openPreview = (project: ShortDramaProject) => {
    if (!project.output_url) { message.info('该项目尚未提供成片地址。'); return }
    setPreview(project)
  }

  return (
    <section className="sd-panel">
      <SectionHead eyebrow="FINAL CUT LIBRARY" title="成片库" description="仅展示后端返回的已完成成片，可在线预览或打开原始下载地址。" extra={<Button icon={<ReloadOutlined />} onClick={refresh}>刷新</Button>} />
      <RequestError error={error} onRetry={refresh} />
      <div className="sd-toolbar"><Input.Search allowClear placeholder="搜索成片或项目" style={{ width: 280 }} onSearch={(value) => setFilters((prev) => ({ ...prev, keyword: value, page: 1 }))} /></div>
      <Spin spinning={loading}>
        {(data?.items.length ?? 0) > 0 ? (
          <Row gutter={[18, 18]}>
            {data?.items.map((project) => (
              <Col xs={24} sm={12} xl={8} xxl={6} key={project.public_id}>
                <article className="sd-film-card">
                  <button className="sd-film-visual" onClick={() => openPreview(project)} aria-label={`预览 ${project.title}`}>
                    <span className="sd-frame-corners" />
                    <PlayCircleOutlined />
                    <small>{project.ratio} · {project.episodes} 集</small>
                  </button>
                  <div className="sd-film-copy">
                    <div><StatusTag value={project.status} /><span>{dateTime(project.updated_at || project.created_at)}</span></div>
                    <h3 title={project.title}>{project.title}</h3>
                    <p>{project.tenant_name} · {project.video_model}</p>
                    <div className="sd-film-actions">
                      <Button size="small" icon={<PlayCircleOutlined />} onClick={() => openPreview(project)}>预览</Button>
                      {project.output_url ? <Button size="small" icon={<DownloadOutlined />} href={project.output_url} target="_blank" download>下载</Button> : null}
                    </div>
                  </div>
                </article>
              </Col>
            ))}
          </Row>
        ) : !loading ? <Empty description="暂无已完成成片" /> : <div className="sd-loading-space" />}
        <Pagination
          className="sd-pagination"
          current={filters.page}
          pageSize={filters.page_size}
          total={data?.pagination.total ?? 0}
          showSizeChanger
          showTotal={(total) => `共 ${total} 部成片`}
          onChange={(page, pageSize) => setFilters((prev) => ({ ...prev, page, page_size: pageSize }))}
        />
      </Spin>
      <Modal open={Boolean(preview)} onCancel={() => setPreview(null)} footer={null} width={860} title={preview?.title ?? '成片预览'} destroyOnHidden>
        {preview?.output_url ? <video className="sd-video" src={preview.output_url} controls preload="metadata">当前浏览器不支持视频预览，请使用下载地址。</video> : null}
      </Modal>
    </section>
  )
}

function TenantsPanel({ active }: { active: boolean }) {
  const { message } = AntApp.useApp()
  const [form] = Form.useForm<ShortDramaTenantInput>()
  const [filters, setFilters] = useState({ status: '', keyword: '', page: 1, page_size: 10 })
  const loader = useCallback(() => listShortDramaTenants(filters), [filters])
  const { data, loading, error, reload } = useTabRequest(active, loader)
  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<ShortDramaTenant | null>(null)
  const [saving, setSaving] = useState(false)
  const refresh = () => void reload().catch(() => undefined)

  useEffect(() => {
    if (!editorOpen) return
    if (editing) form.setFieldsValue({
      name: editing.name, type: editing.type, status: editing.status, credit_balance: editing.credit_balance,
      monthly_quota: editing.monthly_quota, revenue_share: editing.revenue_share, region: editing.region,
    })
    else form.setFieldsValue({ name: '', type: 'agent', status: 'active', credit_balance: 0, monthly_quota: 0, revenue_share: 0, region: '' })
  }, [editorOpen, editing, form])

  const save = async () => {
    const values = await form.validateFields().catch(() => null)
    if (!values) return
    setSaving(true)
    try {
      if (editing) await updateShortDramaTenant(editing.public_id, values)
      else await createShortDramaTenant(values)
      message.success(editing ? '租户配置已更新。' : '代理 / 租户已创建。')
      setEditorOpen(false)
      refresh()
    } catch (cause) { message.error(errorText(cause, '租户保存失败。')) }
    finally { setSaving(false) }
  }

  const columns: TableColumnsType<ShortDramaTenant> = [
    { title: '代理 / 租户', dataIndex: 'name', width: 200, render: (value, row) => <><div className="sd-primary-cell">{value}</div><small>{row.public_id}</small></> },
    { title: '类型', dataIndex: 'type', width: 110, render: labelOf },
    { title: '区域', dataIndex: 'region', width: 120, render: (value) => value || '—' },
    { title: '额度余额', dataIndex: 'credit_balance', width: 120, render: numberText },
    { title: '本月配额', width: 210, render: (_, row) => <><Progress percent={row.monthly_quota > 0 ? (row.monthly_used / row.monthly_quota) * 100 : 0} size="small" /><small>{numberText(row.monthly_used)} / {numberText(row.monthly_quota)}</small></> },
    { title: '分成比例', dataIndex: 'revenue_share', width: 110, render: (value) => `${numberText(value)}%` },
    { title: '项目数', dataIndex: 'project_count', width: 90, render: numberText },
    { title: '状态', dataIndex: 'status', width: 90, render: (value) => <StatusTag value={value} /> },
    { title: '操作', fixed: 'right', width: 90, render: (_, row) => <Button type="link" size="small" icon={<EditOutlined />} onClick={() => { setEditing(row); setEditorOpen(true) }}>编辑</Button> },
  ]

  return (
    <section className="sd-panel">
      <SectionHead eyebrow="AGENTS & TENANTS" title="代理 / 租户" description="维护归属主体、额度余额、月度配额与分成比例。" extra={<><Button icon={<ReloadOutlined />} onClick={refresh}>刷新</Button><Button type="primary" icon={<PlusOutlined />} onClick={() => { setEditing(null); setEditorOpen(true) }}>新增租户</Button></>} />
      <RequestError error={error} onRetry={refresh} />
      <div className="sd-toolbar">
        <Select allowClear placeholder="状态" style={{ width: 130 }} value={filters.status || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, status: value ?? '', page: 1 }))} options={[{ value: 'active', label: '启用' }, { value: 'disabled', label: '停用' }]} />
        <Input.Search allowClear placeholder="搜索租户名称" style={{ width: 250 }} onSearch={(value) => setFilters((prev) => ({ ...prev, keyword: value, page: 1 }))} />
      </div>
      <Table<ShortDramaTenant> rowKey="public_id" loading={loading} columns={columns} dataSource={data?.items ?? []} locale={emptyTable('暂无代理或租户')} scroll={{ x: 1150 }}
        pagination={{ current: filters.page, pageSize: filters.page_size, total: data?.pagination.total ?? 0, showTotal: (total) => `共 ${total} 个租户` }}
        onChange={(pagination) => setFilters((prev) => ({ ...prev, page: pagination.current ?? 1, page_size: pagination.pageSize ?? 10 }))} />
      <Modal open={editorOpen} title={editing ? '编辑代理 / 租户' : '新增代理 / 租户'} onCancel={() => setEditorOpen(false)} onOk={() => void save()} confirmLoading={saving} okText="保存" destroyOnHidden>
        <Form form={form} layout="vertical">
          <Form.Item name="name" label="名称" rules={[{ required: true, message: '请输入名称' }]}><Input maxLength={120} /></Form.Item>
          <Row gutter={12}>
            <Col span={12}><Form.Item name="type" label="类型" rules={[{ required: true }]}><Select options={['agent', 'tenant', 'direct'].map((value) => ({ value, label: labelOf(value) }))} /></Form.Item></Col>
            <Col span={12}><Form.Item name="status" label="状态" rules={[{ required: true }]}><Select options={[{ value: 'active', label: '启用' }, { value: 'disabled', label: '停用' }]} /></Form.Item></Col>
            <Col span={12}><Form.Item name="credit_balance" label="额度余额" rules={[{ required: true }]}><InputNumber min={0} precision={0} style={{ width: '100%' }} /></Form.Item></Col>
            <Col span={12}><Form.Item name="monthly_quota" label="月度配额" rules={[{ required: true }]}><InputNumber min={0} precision={0} style={{ width: '100%' }} /></Form.Item></Col>
            <Col span={12}><Form.Item name="revenue_share" label="分成比例（%）" rules={[{ required: true }]}><InputNumber min={0} max={100} precision={2} style={{ width: '100%' }} /></Form.Item></Col>
            <Col span={12}><Form.Item name="region" label="区域"><Input maxLength={120} placeholder="例如：华东" /></Form.Item></Col>
          </Row>
        </Form>
      </Modal>
    </section>
  )
}

function BillingPanel({ active }: { active: boolean }) {
  const [filters, setFilters] = useState({ type: '', status: '', page: 1, page_size: 10 })
  const ledgerLoader = useCallback(() => listShortDramaLedger(filters), [filters])
  const tenantLoader = useCallback(() => listShortDramaTenants({ page: 1, page_size: 8 }), [])
  const ledger = useTabRequest(active, ledgerLoader)
  const tenants = useTabRequest(active, tenantLoader)
  const items = ledger.data?.items ?? []
  const summary = ledger.data?.summary
  const local = {
    income: items.filter((item) => item.credits > 0).reduce((sum, item) => sum + item.credits, 0),
    consumed: items.filter((item) => item.type === 'settle').reduce((sum, item) => sum + Math.abs(item.credits), 0),
    refunded: items.filter((item) => item.type === 'refund').reduce((sum, item) => sum + Math.abs(item.credits), 0),
    pending: items.filter((item) => item.type === 'hold' && item.status === 'held').reduce((sum, item) => sum + Math.abs(item.credits), 0),
  }
  const metrics = [
    { label: '入账额度', value: summary?.total_income_credits ?? local.income },
    { label: '消耗额度', value: summary?.total_consumed_credits ?? local.consumed },
    { label: '退款额度', value: summary?.total_refunded_credits ?? local.refunded },
    { label: '待处理额度', value: summary?.pending_credits ?? local.pending },
  ]

  return (
    <>
      <RequestError error={tenants.error} onRetry={() => void tenants.reload().catch(() => undefined)} />
      <section className="sd-panel sd-quota-panel">
        <SectionHead eyebrow="QUOTA CONTROL" title="租户额度与月度配额" description="余额与配额直接来自租户接口，进度为月度已用量 / 月度配额。" />
        <Table<ShortDramaTenant> rowKey="public_id" size="small" loading={tenants.loading} dataSource={tenants.data?.items ?? []} pagination={false} locale={emptyTable('暂无租户配额数据')} scroll={{ x: 760 }} columns={[
          { title: '租户', dataIndex: 'name', width: 170 },
          { title: '余额', dataIndex: 'credit_balance', width: 120, render: numberText },
          { title: '本月已用 / 配额', width: 240, render: (_, row) => <><Progress percent={row.monthly_quota > 0 ? (row.monthly_used / row.monthly_quota) * 100 : 0} size="small" /><small>{numberText(row.monthly_used)} / {numberText(row.monthly_quota)}</small></> },
          { title: '状态', dataIndex: 'status', width: 90, render: (value) => <StatusTag value={value} /> },
        ]} />
      </section>
      <section className="sd-panel">
        <SectionHead eyebrow="BILLING LEDGER" title="计费流水" description={summary ? '以下汇总来自计费接口。' : '接口未返回汇总时，下列数字仅按当前页流水正负值计算，不代表全量财务汇总。'} extra={<Button icon={<ReloadOutlined />} onClick={() => void ledger.reload().catch(() => undefined)}>刷新</Button>} />
        <RequestError error={ledger.error} onRetry={() => void ledger.reload().catch(() => undefined)} />
        <div className="sd-billing-grid">
          {metrics.map((metric) => <div key={metric.label}><span>{metric.label}</span><strong>{numberText(metric.value)}</strong><small>{summary ? '接口汇总' : '本页计算'}</small></div>)}
        </div>
        <div className="sd-toolbar">
          <Select allowClear placeholder="流水类型" style={{ width: 150 }} value={filters.type || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, type: value ?? '', page: 1 }))} options={['hold', 'settle', 'refund'].map((value) => ({ value, label: labelOf(value) }))} />
          <Select allowClear placeholder="流水状态" style={{ width: 140 }} value={filters.status || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, status: value ?? '', page: 1 }))} options={['held', 'settled', 'refunded'].map((value) => ({ value, label: statusLabels[value] }))} />
        </div>
        <Table<ShortDramaLedger> rowKey="public_id" loading={ledger.loading} dataSource={items} locale={emptyTable('暂无计费流水')} scroll={{ x: 980 }}
          pagination={{ current: filters.page, pageSize: filters.page_size, total: ledger.data?.pagination.total ?? 0, showTotal: (total) => `共 ${total} 条流水` }}
          onChange={(pagination) => setFilters((prev) => ({ ...prev, page: pagination.current ?? 1, page_size: pagination.pageSize ?? 10 }))}
          columns={[
            { title: '租户 / 项目', width: 230, render: (_, row) => <><div className="sd-primary-cell">{row.tenant_name}</div><small>{row.project_title || '非项目流水'}</small></> },
            { title: '类型', dataIndex: 'type', width: 120, render: labelOf },
            { title: '额度', dataIndex: 'credits', width: 130, render: (value: number, row) => {
              const outgoing = row.type === 'hold' || row.type === 'settle'
              return <span className={outgoing ? 'sd-credit-out' : 'sd-credit-in'}>{outgoing ? '-' : '+'}{numberText(Math.abs(value))}</span>
            } },
            { title: '状态', dataIndex: 'status', width: 100, render: (value) => <StatusTag value={value} /> },
            { title: '备注', dataIndex: 'note', ellipsis: true, render: (value) => value || '—' },
            { title: '时间', dataIndex: 'created_at', width: 170, render: dateTime },
          ]} />
      </section>
    </>
  )
}

function ProvidersPanel({ active }: { active: boolean }) {
  const { message } = AntApp.useApp()
  const [form] = Form.useForm<ShortDramaProviderInput>()
  const [filters, setFilters] = useState({ capability: '', status: '', keyword: '', page: 1, page_size: 10 })
  const loader = useCallback(() => listShortDramaProviders(filters), [filters])
  const { data, loading, error, reload } = useTabRequest(active, loader)
  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<ShortDramaProvider | null>(null)
  const [saving, setSaving] = useState(false)
  const refresh = () => void reload().catch(() => undefined)

  useEffect(() => {
    if (!editorOpen) return
    if (editing) form.setFieldsValue({ name: editing.name, vendor: editing.vendor, driver: editing.driver, capability: editing.capability, model: editing.model, status: editing.status, priority: editing.priority })
    else form.setFieldsValue({ name: '', vendor: 'dashscope', driver: 'dashscope', capability: 'video', model: '', status: 'active', priority: 100 })
  }, [editorOpen, editing, form])

  const save = async () => {
    const values = await form.validateFields().catch(() => null)
    if (!values) return
    setSaving(true)
    try {
      if (editing) await updateShortDramaProvider(editing.public_id, values)
      else await createShortDramaProvider(values)
      message.success(editing ? '供应商配置已更新。' : '模型供应商已新增。')
      setEditorOpen(false)
      refresh()
    } catch (cause) { message.error(errorText(cause, '供应商保存失败。')) }
    finally { setSaving(false) }
  }

  return (
    <section className="sd-panel">
      <SectionHead eyebrow="MODELS & PROVIDERS" title="模型与供应商" description="维护真实上游供应商、驱动、能力和模型标识；不可用配置会直接影响生成任务。" extra={<><Button icon={<ReloadOutlined />} onClick={refresh}>刷新</Button><Button type="primary" icon={<PlusOutlined />} onClick={() => { setEditing(null); setEditorOpen(true) }}>新增供应商</Button></>} />
      <Alert className="sd-notice" type="info" showIcon message="访问凭据由服务端安全配置，本页面不收集、不回显任何供应商密钥。" />
      <RequestError error={error} onRetry={refresh} />
      <div className="sd-toolbar">
        <Select allowClear placeholder="能力" style={{ width: 140 }} value={filters.capability || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, capability: value ?? '', page: 1 }))} options={['video', 'llm', 'tts', 'image', 'compose'].map((value) => ({ value, label: labelOf(value) }))} />
        <Select allowClear placeholder="状态" style={{ width: 130 }} value={filters.status || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, status: value ?? '', page: 1 }))} options={[{ value: 'active', label: '启用' }, { value: 'disabled', label: '停用' }]} />
        <Input.Search allowClear placeholder="搜索供应商或模型" style={{ width: 240 }} onSearch={(value) => setFilters((prev) => ({ ...prev, keyword: value, page: 1 }))} />
      </div>
      <Table<ShortDramaProvider> rowKey="public_id" loading={loading} dataSource={data?.items ?? []} locale={emptyTable('尚未配置模型供应商，真实视频任务将无法执行')} scroll={{ x: 1080 }}
        pagination={{ current: filters.page, pageSize: filters.page_size, total: data?.pagination.total ?? 0, showTotal: (total) => `共 ${total} 个供应商` }}
        onChange={(pagination) => setFilters((prev) => ({ ...prev, page: pagination.current ?? 1, page_size: pagination.pageSize ?? 10 }))}
        columns={[
          { title: '供应商', dataIndex: 'name', width: 180, render: (value, row) => <><div className="sd-primary-cell">{value}</div><small>{row.public_id}</small></> },
          { title: '厂商', dataIndex: 'vendor', width: 120 },
          { title: '驱动', dataIndex: 'driver', width: 130 },
          { title: '能力', dataIndex: 'capability', width: 110, render: labelOf },
          { title: '模型', dataIndex: 'model', width: 190, render: (value) => <Typography.Text code>{value}</Typography.Text> },
          { title: '优先级', dataIndex: 'priority', width: 90, sorter: (a, b) => a.priority - b.priority },
          { title: '状态', dataIndex: 'status', width: 100, render: (value) => <StatusTag value={value} /> },
          { title: '操作', fixed: 'right', width: 90, render: (_, row) => <Button type="link" size="small" icon={<EditOutlined />} onClick={() => { setEditing(row); setEditorOpen(true) }}>编辑</Button> },
        ]} />
      <Modal open={editorOpen} title={editing ? '编辑模型供应商' : '新增模型供应商'} onCancel={() => setEditorOpen(false)} onOk={() => void save()} confirmLoading={saving} okText="保存" destroyOnHidden>
        <Form form={form} layout="vertical">
          <Row gutter={12}>
            <Col span={12}><Form.Item name="name" label="供应商名称" rules={[{ required: true, message: '请输入供应商名称' }]}><Input maxLength={120} /></Form.Item></Col>
            <Col span={12}><Form.Item name="vendor" label="厂商标识" rules={[{ required: true, message: '请输入厂商标识' }]}><Input maxLength={80} /></Form.Item></Col>
            <Col span={12}><Form.Item name="driver" label="驱动标识" rules={[{ required: true, message: '请输入驱动标识' }]}><Input maxLength={80} /></Form.Item></Col>
            <Col span={12}><Form.Item name="capability" label="能力类型" rules={[{ required: true }]}><Select options={['video', 'text', 'image', 'voice'].map((value) => ({ value, label: labelOf(value) }))} /></Form.Item></Col>
            <Col span={24}><Form.Item name="model" label="模型标识" rules={[{ required: true, message: '请输入模型标识' }]}><Input maxLength={160} placeholder="与上游供应商实际模型标识保持一致" /></Form.Item></Col>
            <Col span={12}><Form.Item name="priority" label="调度优先级" rules={[{ required: true }]}><InputNumber min={0} max={9999} precision={0} style={{ width: '100%' }} /></Form.Item></Col>
            <Col span={12}><Form.Item name="status" label="状态" rules={[{ required: true }]}><Select options={[{ value: 'active', label: '启用' }, { value: 'disabled', label: '停用' }]} /></Form.Item></Col>
          </Row>
        </Form>
      </Modal>
    </section>
  )
}

function ReviewsPanel({ active }: { active: boolean }) {
  const { message } = AntApp.useApp()
  const [form] = Form.useForm<{ note?: string }>()
  const [filters, setFilters] = useState({ status: '', risk_level: '', page: 1, page_size: 10 })
  const loader = useCallback(() => listShortDramaReviews(filters), [filters])
  const { data, loading, error, reload } = useTabRequest(active, loader)
  const [decision, setDecision] = useState<{ review: ShortDramaReview; status: 'approved' | 'rejected' } | null>(null)
  const [saving, setSaving] = useState(false)
  const [detailOpen, setDetailOpen] = useState(false)
  const [detail, setDetail] = useState<ShortDramaProject | null>(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const refresh = () => void reload().catch(() => undefined)

  useEffect(() => { if (decision) form.setFieldsValue({ note: '' }) }, [decision, form])

  const openDetail = async (review: ShortDramaReview) => {
    setDetail(null)
    setDetailOpen(true)
    setDetailLoading(true)
    try { setDetail(await getShortDramaProject(review.project_id)) }
    catch (cause) { message.error(errorText(cause, '审核内容加载失败。')) }
    finally { setDetailLoading(false) }
  }

  const submitDecision = async () => {
    if (!decision) return
    const values = await form.validateFields().catch(() => null)
    if (!values) return
    setSaving(true)
    try {
      await reviewShortDramaProject(decision.review.project_id, { status: decision.status, note: values.note?.trim() || undefined })
      message.success(decision.status === 'approved' ? '内容审核已通过。' : '内容已驳回并记录审核意见。')
      setDecision(null)
      refresh()
    } catch (cause) { message.error(errorText(cause, '审核提交失败。')) }
    finally { setSaving(false) }
  }

  const decisionButtons = (row: ShortDramaReview) => ['pending', 'pending_review', 'reviewing'].includes(row.status) ? (
    <>
      <Button type="link" size="small" icon={<CheckOutlined />} onClick={() => setDecision({ review: row, status: 'approved' })}>通过</Button>
      <Button type="link" danger size="small" icon={<CloseOutlined />} onClick={() => setDecision({ review: row, status: 'rejected' })}>驳回</Button>
    </>
  ) : null

  return (
    <section className="sd-panel">
      <SectionHead eyebrow="CONTENT REVIEW" title="内容审核" description="查看原始故事与项目规格，再提交通过或驳回决定；驳回必须填写审核意见。" extra={<Button icon={<ReloadOutlined />} onClick={refresh}>刷新</Button>} />
      <RequestError error={error} onRetry={refresh} />
      <div className="sd-toolbar">
        <Select allowClear placeholder="审核状态" style={{ width: 140 }} value={filters.status || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, status: value ?? '', page: 1 }))} options={['pending', 'approved', 'rejected'].map((value) => ({ value, label: statusLabels[value] }))} />
        <Select allowClear placeholder="风险等级" style={{ width: 140 }} value={filters.risk_level || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, risk_level: value ?? '', page: 1 }))} options={['low', 'medium', 'high', 'critical'].map((value) => ({ value, label: labelOf(value) }))} />
      </div>
      <Table<ShortDramaReview> rowKey="public_id" loading={loading} dataSource={data?.items ?? []} locale={emptyTable('当前没有内容审核记录')} scroll={{ x: 1100 }}
        pagination={{ current: filters.page, pageSize: filters.page_size, total: data?.pagination.total ?? 0, showTotal: (total) => `共 ${total} 条审核` }}
        onChange={(pagination) => setFilters((prev) => ({ ...prev, page: pagination.current ?? 1, page_size: pagination.pageSize ?? 10 }))}
        columns={[
          { title: '项目', dataIndex: 'project_title', width: 210, render: (value, row) => <><div className="sd-primary-cell">{value}</div><small>{row.public_id}</small></> },
          { title: '租户', dataIndex: 'tenant_name', width: 140 },
          { title: '风险等级', dataIndex: 'risk_level', width: 110, render: (value) => <Tag color={['high', 'critical'].includes(value) ? 'red' : value === 'medium' ? 'gold' : 'green'}>{labelOf(value)}</Tag> },
          { title: '审核状态', dataIndex: 'status', width: 110, render: (value) => <StatusTag value={value} /> },
          { title: '审核意见', dataIndex: 'note', ellipsis: true, render: (value) => value || '—' },
          { title: '提交时间', dataIndex: 'created_at', width: 170, render: dateTime },
          { title: '操作', fixed: 'right', width: 230, render: (_, row) => <Space size={0} wrap><Button type="link" size="small" icon={<EyeOutlined />} onClick={() => void openDetail(row)}>查看内容</Button>{decisionButtons(row)}</Space> },
        ]} />
      <ProjectDetailDrawer open={detailOpen} project={detail} loading={detailLoading} onClose={() => setDetailOpen(false)} />
      <Modal open={Boolean(decision)} title={decision?.status === 'approved' ? '通过内容审核' : '驳回内容审核'} onCancel={() => setDecision(null)} onOk={() => void submitDecision()} confirmLoading={saving} okText={decision?.status === 'approved' ? '确认通过' : '确认驳回'} okButtonProps={{ danger: decision?.status === 'rejected' }} destroyOnHidden>
        <p className="sd-modal-description">项目：{decision?.review.project_title}</p>
        <Form form={form} layout="vertical">
          <Form.Item name="note" label="审核意见" rules={[{ required: decision?.status === 'rejected', message: '驳回时必须填写审核意见' }]}>
            <Input.TextArea rows={5} maxLength={1000} showCount placeholder={decision?.status === 'approved' ? '可填写通过说明（可选）' : '请说明违规内容、风险位置和修改建议'} />
          </Form.Item>
        </Form>
      </Modal>
    </section>
  )
}

function JobsPanel({ active }: { active: boolean }) {
  const { message, modal } = AntApp.useApp()
  const [filters, setFilters] = useState({ status: '', stage: '', keyword: '', page: 1, page_size: 10 })
  const loader = useCallback(() => listShortDramaJobs(filters), [filters])
  const { data, loading, error, reload } = useTabRequest(active, loader)
  const refresh = () => void reload().catch(() => undefined)

  const cancel = (job: ShortDramaJob) => {
    modal.confirm({
      title: '取消执行任务？',
      content: `将请求取消「${job.project_title}」的${labelOf(job.stage)}任务。上游已产生的费用与退款以实际流水为准。`,
      okText: '确认取消', okButtonProps: { danger: true },
      onOk: async () => {
        try { await cancelShortDramaJob(job.public_id); message.success('任务取消请求已提交。'); refresh() }
        catch (cause) { message.error(errorText(cause, '任务取消失败。')); throw cause }
      },
    })
  }

  return (
    <section className="sd-panel">
      <SectionHead eyebrow="JOB MONITOR" title="任务监控" description="追踪各生产阶段的供应商、模型、尝试次数、进度和错误信息。" extra={<Button icon={<ReloadOutlined />} onClick={refresh}>刷新任务</Button>} />
      <RequestError error={error} onRetry={refresh} />
      <div className="sd-toolbar">
        <Select allowClear placeholder="任务状态" style={{ width: 140 }} value={filters.status || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, status: value ?? '', page: 1 }))} options={['queued', 'running', 'finalizing', 'succeeded', 'failed', 'canceled'].map((value) => ({ value, label: statusLabels[value] }))} />
        <Select allowClear placeholder="生产阶段" style={{ width: 150 }} value={filters.stage || undefined} onChange={(value) => setFilters((prev) => ({ ...prev, stage: value ?? '', page: 1 }))} options={['script_analysis', 'storyboard', 'voice', 'video', 'subtitle', 'compose', 'review'].map((value) => ({ value, label: labelOf(value) }))} />
        <Input.Search allowClear placeholder="搜索项目或任务 ID" style={{ width: 250 }} onSearch={(value) => setFilters((prev) => ({ ...prev, keyword: value, page: 1 }))} />
      </div>
      <Table<ShortDramaJob> rowKey="public_id" loading={loading} dataSource={data?.items ?? []} locale={emptyTable('暂无执行任务')} scroll={{ x: 1420 }}
        pagination={{ current: filters.page, pageSize: filters.page_size, total: data?.pagination.total ?? 0, showSizeChanger: true, showTotal: (total) => `共 ${total} 个任务` }}
        onChange={(pagination) => setFilters((prev) => ({ ...prev, page: pagination.current ?? 1, page_size: pagination.pageSize ?? 10 }))}
        columns={[
          { title: '项目 / 任务 ID', width: 220, fixed: 'left', render: (_, row) => <><div className="sd-primary-cell">{row.project_title}</div><small>{row.public_id}</small></> },
          { title: '阶段', dataIndex: 'stage', width: 120, render: labelOf },
          { title: '状态', dataIndex: 'status', width: 100, render: (value) => <StatusTag value={value} /> },
          { title: '进度', dataIndex: 'progress', width: 150, render: (value) => <Progress percent={percent(value)} size="small" /> },
          { title: '尝试次数', width: 100, render: (_, row) => `${row.attempt} / ${row.max_attempts}` },
          { title: '供应商', dataIndex: 'provider', width: 130, render: (value) => value || '—' },
          { title: '模型', dataIndex: 'provider_model', width: 170, render: (value) => value || '—' },
          { title: '错误信息', dataIndex: 'error_message', width: 230, ellipsis: { showTitle: false }, render: (value) => value ? <Typography.Text type="danger" ellipsis={{ tooltip: value }}>{value}</Typography.Text> : '—' },
          { title: '创建时间', dataIndex: 'created_at', width: 170, render: dateTime },
          { title: '操作', fixed: 'right', width: 100, render: (_, row) => ['queued', 'pending', 'running', 'processing'].includes(row.status) ? <Button type="link" danger size="small" icon={<StopOutlined />} onClick={() => cancel(row)}>取消</Button> : <span className="sd-muted">—</span> },
        ]} />
    </section>
  )
}

const tabItems = [
  { key: 'dashboard', label: '工作台', icon: <DashboardOutlined /> },
  { key: 'create', label: '一键创作', icon: <RocketOutlined /> },
  { key: 'projects', label: '项目中心', icon: <ProjectOutlined /> },
  { key: 'library', label: '成片库', icon: <FolderOpenOutlined /> },
  { key: 'tenants', label: '代理 / 租户', icon: <TeamOutlined /> },
  { key: 'billing', label: '计费与配额', icon: <WalletOutlined /> },
  { key: 'providers', label: '模型与供应商', icon: <ApiOutlined /> },
  { key: 'reviews', label: '内容审核', icon: <SafetyCertificateOutlined /> },
  { key: 'jobs', label: '任务监控', icon: <VideoCameraOutlined /> },
]

function ShortDramaWorkspace() {
  const [active, setActive] = useState('dashboard')
  return (
    <div className="xq-page sd-page">
      <section className="sd-hero">
        <div className="sd-hero-copy">
          <span className="sd-eyebrow">SHORT DRAMA STUDIO · AI PRODUCTION</span>
          <h1>短剧工场<span>让故事，走向镜头。</span></h1>
          <p>从故事拆解、分镜与视频生成，到审核、计费和成片交付，在同一座数字片场管理真实生产链路。</p>
          <Space wrap>
            <Button type="primary" size="large" icon={<RocketOutlined />} onClick={() => setActive('create')}>开始一键创作</Button>
            <Button size="large" icon={<ProjectOutlined />} onClick={() => setActive('projects')}>查看项目进度</Button>
          </Space>
        </div>
        <div className="sd-clapper" aria-hidden="true">
          <div className="sd-clapper-top"><i /><i /><i /><i /><i /></div>
          <div className="sd-clapper-body"><VideoCameraOutlined /><span>SCENE 01</span><b>STORY → SCREEN</b><small>REAL MODEL · REAL OUTPUT</small></div>
        </div>
      </section>
      <div className="sd-truth-note"><i />真实供应商驱动 · 失败原因可追踪 · 未完成项目不进入成片库</div>
      <Tabs
        className="sd-tabs"
        activeKey={active}
        onChange={setActive}
        items={tabItems.map((tab) => ({
          key: tab.key,
          label: <span>{tab.icon}{tab.label}</span>,
          children: tab.key === 'dashboard' ? <DashboardPanel active={active === tab.key} onNavigate={setActive} />
            : tab.key === 'create' ? <CreatePanel active={active === tab.key} onCreated={() => setActive('projects')} />
              : tab.key === 'projects' ? <ProjectsPanel active={active === tab.key} />
                : tab.key === 'library' ? <LibraryPanel active={active === tab.key} />
                  : tab.key === 'tenants' ? <TenantsPanel active={active === tab.key} />
                    : tab.key === 'billing' ? <BillingPanel active={active === tab.key} />
                      : tab.key === 'providers' ? <ProvidersPanel active={active === tab.key} />
                        : tab.key === 'reviews' ? <ReviewsPanel active={active === tab.key} />
                          : <JobsPanel active={active === tab.key} />,
        }))}
      />
    </div>
  )
}

export function ShortDramaPage() {
  return (
    <ConfigProvider
      theme={{
        algorithm: theme.darkAlgorithm,
        token: {
          colorPrimary: '#9be15d',
          colorInfo: '#9be15d',
          colorSuccess: '#78dcca',
          colorWarning: '#e9c86c',
          colorBgBase: '#071c16',
          colorBgContainer: '#0d2920',
          colorBgElevated: '#12352a',
          colorText: '#edf8f1',
          colorTextSecondary: '#9ab8aa',
          colorBorder: '#29473b',
          borderRadius: 10,
        },
      }}
    >
      <AntApp>
        <ShortDramaWorkspace />
      </AntApp>
    </ConfigProvider>
  )
}
