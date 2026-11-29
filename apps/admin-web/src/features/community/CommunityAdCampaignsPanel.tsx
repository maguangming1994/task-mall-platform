import { CheckOutlined, CloseOutlined, ReloadOutlined } from '@ant-design/icons'
import { Alert, Button, Form, Input, Modal, Select, Space, Table, Tag, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  listCommunityAdCampaigns,
  reviewCommunityAdCampaign,
  type CommunityAdCampaign,
  type CommunityAdCampaignStatus,
} from '../../api/admin'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { useRobotRecentVerification } from '../robot/useRobotRecentVerification'
import { campaignStatusMeta, formatMoney, formatPromotionTime, paymentMethodLabel } from './communityPromotionShared'

const statusOptions: Array<{ value: CommunityAdCampaignStatus; label: string }> = [
  { value: 'pending_review', label: '待审核' },
  { value: 'queued', label: '待投放' },
  { value: 'running', label: '投放中' },
  { value: 'finished', label: '已结束' },
  { value: 'rejected', label: '已驳回' },
]

interface ReviewFormValues { note?: string }

export function CommunityAdCampaignsPanel() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const { runWrite, verificationContext } = useRobotRecentVerification(
    admin?.requires_mfa ?? false,
    '审核社区广告投放属于高敏感操作，请输入当前管理员密码以继续。',
  )
  const [status, setStatus] = useState<CommunityAdCampaignStatus>('pending_review')
  const [items, setItems] = useState<CommunityAdCampaign[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [loading, setLoading] = useState(false)
  const [target, setTarget] = useState<CommunityAdCampaign | null>(null)
  // 弹窗关闭动画期间 target 已置空，保留最近一次决策，避免标题与按钮闪成“驳回”。
  const [decision, setDecision] = useState<'approve' | 'reject'>('approve')
  const [submitting, setSubmitting] = useState(false)
  const [reviewForm] = Form.useForm<ReviewFormValues>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCommunityAdCampaigns({ status, page, page_size: pageSize })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '广告投放加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [status, page, pageSize, messageApi])

  useEffect(() => { void load() }, [load])

  const openReview = (campaign: CommunityAdCampaign, next: 'approve' | 'reject') => {
    setDecision(next)
    reviewForm.resetFields()
    setTarget(campaign)
  }

  const submitReview = async (values: ReviewFormValues) => {
    if (!target) return
    setSubmitting(true)
    const note = values.note?.trim() || undefined
    const result = await runWrite(
      () => reviewCommunityAdCampaign(target.id, decision, note),
      decision === 'approve' ? '通过广告投放失败，请稍后重试。' : '驳回广告投放失败，请稍后重试。',
    )
    setSubmitting(false)
    if (!result) return
    messageApi.success(decision === 'approve' ? '广告投放已通过，将按所选学校进入投放。' : '广告投放已驳回。')
    setTarget(null)
    reviewForm.resetFields()
    await load()
  }

  const columns: ColumnsType<CommunityAdCampaign> = [
    {
      title: '学校数量',
      width: 100,
      render: (_, item) => `${item.schools.length} 所`,
    },
    {
      title: '投放学校',
      width: 280,
      render: (_, item) => item.schools.length ? <Space direction="vertical" size={2}>
        {item.schools.map((school) => <Typography.Text key={school.id} style={{ fontSize: 12 }}>
          {school.name}（{school.city || '未填写城市'} · {school.days} 天）
        </Typography.Text>)}
      </Space> : <Typography.Text type="secondary">—</Typography.Text>,
    },
    {
      title: '内容摘要',
      dataIndex: 'content',
      render: (value: string) => <Typography.Paragraph ellipsis={{ rows: 2, tooltip: value }} style={{ marginBottom: 0, maxWidth: 320 }}>{value}</Typography.Paragraph>,
    },
    { title: '总金额', dataIndex: 'amount_cents', width: 110, render: (value: number) => formatMoney(value) },
    { title: '支付方式', dataIndex: 'payment_method', width: 120, render: (value: string | null) => paymentMethodLabel(value) },
    {
      title: '提交时间',
      width: 175,
      render: (_, item) => formatPromotionTime(item.submitted_at ?? item.created_at),
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (value: string) => {
        const meta = campaignStatusMeta[value] ?? { label: value || '未知', color: 'default' }
        return <Tag color={meta.color}>{meta.label}</Tag>
      },
    },
    {
      title: '操作',
      width: 150,
      fixed: 'right',
      render: (_, item) => item.status === 'pending_review' ? <Space size={0}>
        <Button type="link" size="small" icon={<CheckOutlined />} onClick={() => openReview(item, 'approve')}>通过</Button>
        <Button type="link" size="small" danger icon={<CloseOutlined />} onClick={() => openReview(item, 'reject')}>驳回</Button>
      </Space> : <Typography.Text type="secondary">—</Typography.Text>,
    },
  ]

  return <>
    {contextHolder}
    <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
      <Select
        value={status}
        onChange={(value: CommunityAdCampaignStatus) => { setStatus(value); setPage(1) }}
        options={statusOptions}
        style={{ minWidth: 140 }}
      />
      <span className="grow" />
      <Button icon={<ReloadOutlined />} loading={loading} onClick={() => void load()}>刷新</Button>
    </div>

    <div className="xq-card xq-table">
      <Table<CommunityAdCampaign>
        rowKey="id"
        size="middle"
        loading={loading}
        columns={columns}
        dataSource={items}
        locale={{ emptyText: '没有符合当前状态的广告投放。' }}
        scroll={{ x: 1280 }}
        pagination={{
          current: page,
          pageSize,
          total,
          showSizeChanger: true,
          pageSizeOptions: [10, 20, 50],
          showTotal: (value) => `共 ${value} 条`,
          onChange: (nextPage, nextPageSize) => {
            if (nextPageSize !== pageSize) {
              setPageSize(nextPageSize)
              setPage(1)
            } else {
              setPage(nextPage)
            }
          },
        }}
      />
    </div>

    <Modal
      title={decision === 'approve' ? '通过广告投放' : '驳回广告投放'}
      open={target !== null}
      onOk={() => reviewForm.submit()}
      onCancel={() => { if (!submitting) { setTarget(null); reviewForm.resetFields() } }}
      confirmLoading={submitting}
      okText={decision === 'approve' ? '确认通过' : '确认驳回'}
      okButtonProps={{ danger: decision === 'reject' }}
      cancelText="取消"
      forceRender
    >
      {target && <Form form={reviewForm} layout="vertical" onFinish={(values) => void submitReview(values)}>
        <Alert
          type={decision === 'approve' ? 'info' : 'warning'}
          showIcon
          message={`投放学校 ${target.schools.length} 所 · 总金额 ${formatMoney(target.amount_cents)}`}
          description={decision === 'approve' ? '通过后广告将进入投放队列，并按各学校的投放天数展示。' : '驳回后投放申请将终止，建议填写驳回原因以便回溯。'}
          style={{ marginBottom: 16 }}
        />
        <Form.Item name="note" label="审核备注（选填）" rules={[{ max: 500, message: '审核备注不能超过 500 字' }]}>
          <Input.TextArea rows={4} maxLength={500} showCount placeholder={decision === 'approve' ? '可填写审核说明' : '可填写驳回原因'} />
        </Form.Item>
      </Form>}
    </Modal>
    {verificationContext}
  </>
}
