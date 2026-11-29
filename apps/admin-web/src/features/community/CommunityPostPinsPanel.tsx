import { CheckOutlined, CloseOutlined, ReloadOutlined } from '@ant-design/icons'
import { Alert, Button, Form, Input, Modal, Select, Space, Table, Tag, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  listCommunityPostPins,
  reviewCommunityPostPin,
  type CommunityPostPin,
  type CommunityPostPinStatus,
} from '../../api/admin'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { useRobotRecentVerification } from '../robot/useRobotRecentVerification'
import { formatMoney, formatPromotionTime, paymentMethodLabel, pinStatusMeta } from './communityPromotionShared'

const statusOptions: Array<{ value: CommunityPostPinStatus; label: string }> = [
  { value: 'pending_review', label: '待审核' },
  { value: 'active', label: '生效中' },
  { value: 'rejected', label: '已驳回' },
  { value: 'expired', label: '已过期' },
]

interface ReviewFormValues { note?: string }

export function CommunityPostPinsPanel() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const { runWrite, verificationContext } = useRobotRecentVerification(
    admin?.requires_mfa ?? false,
    '审核帖子置顶属于高敏感操作，请输入当前管理员密码以继续。',
  )
  const [status, setStatus] = useState<CommunityPostPinStatus>('pending_review')
  const [items, setItems] = useState<CommunityPostPin[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [loading, setLoading] = useState(false)
  const [target, setTarget] = useState<CommunityPostPin | null>(null)
  // 弹窗关闭动画期间 target 已置空，保留最近一次决策，避免标题与按钮闪成“驳回”。
  const [decision, setDecision] = useState<'approve' | 'reject'>('approve')
  const [submitting, setSubmitting] = useState(false)
  const [reviewForm] = Form.useForm<ReviewFormValues>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCommunityPostPins({ status, page, page_size: pageSize })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '置顶申请加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [status, page, pageSize, messageApi])

  useEffect(() => { void load() }, [load])

  const openReview = (pin: CommunityPostPin, next: 'approve' | 'reject') => {
    setDecision(next)
    reviewForm.resetFields()
    setTarget(pin)
  }

  const submitReview = async (values: ReviewFormValues) => {
    if (!target) return
    setSubmitting(true)
    const note = values.note?.trim() || undefined
    const result = await runWrite(
      () => reviewCommunityPostPin(target.id, decision, note),
      decision === 'approve' ? '通过置顶申请失败，请稍后重试。' : '驳回置顶申请失败，请稍后重试。',
    )
    setSubmitting(false)
    if (!result) return
    messageApi.success(decision === 'approve' ? '置顶申请已通过，帖子将按套餐天数置顶。' : '置顶申请已驳回。')
    setTarget(null)
    reviewForm.resetFields()
    await load()
  }

  const columns: ColumnsType<CommunityPostPin> = [
    {
      title: '帖子 ID',
      dataIndex: 'post_id',
      width: 210,
      render: (value: string | null) => value ? <Typography.Text copyable={{ text: value }}>{value}</Typography.Text> : '—',
    },
    { title: '天数', dataIndex: 'days', width: 90, render: (value: number) => `${value} 天` },
    { title: '金额', dataIndex: 'amount_cents', width: 110, render: (value: number) => formatMoney(value) },
    { title: '支付方式', dataIndex: 'payment_method', width: 130, render: (value: string | null) => paymentMethodLabel(value) },
    { title: '申请时间', dataIndex: 'created_at', width: 175, render: (value: string | null) => formatPromotionTime(value) },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (value: string) => {
        const meta = pinStatusMeta[value] ?? { label: value || '未知', color: 'default' }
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
        onChange={(value: CommunityPostPinStatus) => { setStatus(value); setPage(1) }}
        options={statusOptions}
        style={{ minWidth: 140 }}
      />
      <span className="grow" />
      <Button icon={<ReloadOutlined />} loading={loading} onClick={() => void load()}>刷新</Button>
    </div>

    <div className="xq-card xq-table">
      <Table<CommunityPostPin>
        rowKey="id"
        size="middle"
        loading={loading}
        columns={columns}
        dataSource={items}
        locale={{ emptyText: '没有符合当前状态的置顶申请。' }}
        scroll={{ x: 960 }}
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
      title={decision === 'approve' ? '通过置顶申请' : '驳回置顶申请'}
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
          message={`帖子 ID：${target.post_id ?? '—'} · ${target.days} 天 · ${formatMoney(target.amount_cents)}`}
          description={decision === 'approve' ? '通过后帖子将按套餐天数开始置顶展示。' : '驳回后置顶申请将终止，建议填写驳回原因以便回溯。'}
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
