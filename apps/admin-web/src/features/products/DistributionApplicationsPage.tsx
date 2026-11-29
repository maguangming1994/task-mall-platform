import { useCallback, useEffect, useState } from 'react'
import { Button, Form, Input, Modal, Select, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import {
  listAdminDistributionApplications,
  reviewAdminDistributionApplication,
  type AdminDistributionApplication,
} from '../../api/admin'
import { Links, PageHead, Pill, type PillTone } from '../../components/xq'

const fmtTime = (v?: string | null) => (v ? new Date(v).toLocaleString('zh-CN', { hour12: false }) : '—')
const REVIEW_REASON = '后台分销员申请审核'
const statusPills: Record<string, { tone: PillTone; label: string }> = {
  pending: { tone: 'orange', label: '待审核' },
  approved: { tone: 'green', label: '已通过' },
  rejected: { tone: 'red', label: '已驳回' },
}

export function DistributionApplicationsPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [status, setStatus] = useState('pending')
  const [keyword, setKeyword] = useState('')
  const [debouncedKeyword, flushKeyword] = useDebouncedValue(keyword, 400)
  const [items, setItems] = useState<AdminDistributionApplication[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [rejectTarget, setRejectTarget] = useState<AdminDistributionApplication | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [rejectForm] = Form.useForm<{ remark: string }>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminDistributionApplications({
        status: status ? (status as 'pending' | 'approved' | 'rejected') : undefined,
        keyword: debouncedKeyword.trim() || undefined,
        page,
        page_size: 10,
      })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('分销员申请加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [status, debouncedKeyword, page, messageApi])

  useEffect(() => { void load() }, [load])

  const approve = (row: AdminDistributionApplication) => {
    Modal.confirm({
      title: `通过「${row.real_name}」的分销员申请？`,
      content: '通过后该用户立即可生成分销分享，并按平台等级规则计佣。',
      okText: '确认通过',
      cancelText: '取消',
      onOk: async () => {
        try {
          await reviewAdminDistributionApplication(row.id, { decision: 'approve', reason: REVIEW_REASON })
          messageApi.success('已通过申请。')
          await load()
        } catch {
          messageApi.error('操作失败，请稍后重试。')
        }
      },
    })
  }

  const submitReject = async (values: { remark: string }) => {
    if (!rejectTarget) return
    setSubmitting(true)
    try {
      await reviewAdminDistributionApplication(rejectTarget.id, {
        decision: 'reject',
        remark: values.remark.trim(),
        reason: REVIEW_REASON,
      })
      messageApi.success('已驳回该申请。')
      setRejectTarget(null)
      await load()
    } catch {
      messageApi.error('驳回失败，请稍后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const columns: ColumnsType<AdminDistributionApplication> = [
    {
      title: '申请人',
      render: (_, r) => (
        <div>
          <div style={{ fontWeight: 600 }}>{r.real_name}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{r.user?.nickname ?? '—'}</div>
        </div>
      ),
    },
    { title: '联系电话', width: 140, dataIndex: 'contact_phone' },
    { title: '邀请码', width: 120, render: (_, r) => r.invite_code ?? '—' },
    {
      title: '状态',
      width: 100,
      render: (_, r) => {
        const p = statusPills[r.status] ?? { tone: 'gray' as PillTone, label: r.status }
        return <Pill tone={p.tone}>{p.label}</Pill>
      },
    },
    { title: '提交时间', width: 170, render: (_, r) => fmtTime(r.created_at) },
    {
      title: '操作',
      width: 160,
      render: (_, r) => (
        <Links items={[
          r.status === 'pending' && { label: '通过', onClick: () => approve(r) },
          r.status === 'pending' && { label: '驳回', danger: true, onClick: () => { rejectForm.resetFields(); setRejectTarget(r) } },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="分销员审核" extra={<Button onClick={() => void load()}>刷新</Button>} />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={status || undefined}
          onChange={(v) => { setStatus(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部状态"
          style={{ minWidth: 130 }}
          options={[
            { value: 'pending', label: '待审核' },
            { value: 'approved', label: '已通过' },
            { value: 'rejected', label: '已驳回' },
          ]}
        />
        <Input.Search
          placeholder="姓名 / 手机号 / 昵称"
          value={keyword}
          onChange={(e) => setKeyword(e.target.value)}
          onSearch={() => { flushKeyword(); setPage(1) }}
          style={{ maxWidth: 240 }}
          allowClear
        />
      </div>

      <div className="xq-card xq-table">
        <Table
          rowKey="id"
          size="middle"
          loading={loading}
          columns={columns}
          dataSource={items}
          pagination={{ current: page, pageSize: 10, total, onChange: setPage, showTotal: (t) => `共 ${t} 条` }}
        />
      </div>

      <Modal
        title="驳回分销员申请"
        open={!!rejectTarget}
        onCancel={() => setRejectTarget(null)}
        onOk={() => rejectForm.submit()}
        confirmLoading={submitting}
        okText="确认驳回"
        cancelText="取消"
      >
        <p style={{ color: '#6b7280', fontSize: 13 }}>申请人：{rejectTarget?.real_name}</p>
        <Form form={rejectForm} layout="vertical" onFinish={submitReject}>
          <Form.Item name="remark" label="驳回原因" rules={[{ required: true, message: '请填写驳回原因' }]}>
            <Input.TextArea rows={3} placeholder="将展示给申请人" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}
