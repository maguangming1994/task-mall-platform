import { Button, Form, Input, Modal, Select, Table, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  listTalentPublisherApplications,
  reviewTalentPublisherApplication,
  updateTalentPublisherDepositExemption,
  type ManagedTalentPublisherApplication,
} from '../../api/admin'
import { PageHead, Pill, UCell, type PillTone } from '../../components/xq'

const formatDate = (value: string | null | undefined) =>
  value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

const statusMeta: Record<string, { label: string; tone: PillTone }> = {
  pending: { label: '待审核', tone: 'orange' },
  approved: { label: '已通过', tone: 'green' },
  rejected: { label: '已驳回', tone: 'red' },
}

export function TalentPublisherApplicationPage() {
  const [items, setItems] = useState<ManagedTalentPublisherApplication[]>([])
  const [status, setStatus] = useState('pending')
  const [loading, setLoading] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [rejectTarget, setRejectTarget] = useState<ManagedTalentPublisherApplication | null>(null)
  const [rejectForm] = Form.useForm<{ note: string }>()
  const [depositTarget, setDepositTarget] = useState<ManagedTalentPublisherApplication | null>(null)
  const [depositForm] = Form.useForm<{ reason: string }>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listTalentPublisherApplications(status)
      setItems(result.items)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '达人发布人申请加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi, status])

  useEffect(() => { void load() }, [load])

  const review = async (item: ManagedTalentPublisherApplication, decision: 'approve' | 'reject', note: string) => {
    setSubmitting(true)
    try {
      await reviewTalentPublisherApplication(item.id, decision, note)
      messageApi.success(decision === 'approve' ? '已通过该发布人申请。' : '已驳回该发布人申请。')
      await load()
      return true
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '审核操作失败。')
      return false
    } finally {
      setSubmitting(false)
    }
  }

  const saveDepositExemption = async (values: { reason: string }) => {
    if (!depositTarget) return
    const exempt = !depositTarget.deposit_exempt
    setSubmitting(true)
    try {
      await updateTalentPublisherDepositExemption(depositTarget.id, exempt, values.reason)
      messageApi.success(exempt ? '已设为免保证金。' : '已恢复收取保证金。')
      setDepositTarget(null)
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '保证金设置失败。')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="达人发布人审核" />
      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={status}
          style={{ minWidth: 140 }}
          onChange={setStatus}
          options={[
            { value: 'pending', label: '待审核' },
            { value: 'approved', label: '已通过' },
            { value: 'rejected', label: '已驳回' },
          ]}
        />
        <Button onClick={() => void load()}>刷新</Button>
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
              title: '申请人',
              render: (_: unknown, item: ManagedTalentPublisherApplication) => (
                <UCell name={item.user.nickname || '—'} sub={`ID:${item.user.id || '—'}`} />
              ),
            },
            {
              title: '入驻主体',
              render: (_: unknown, item: ManagedTalentPublisherApplication) => (
                <div>
                  <div>{item.applicant_type_label || (item.applicant_type === 'mcn' ? 'MCN 机构' : '个人任务主')}</div>
                  {item.applicant_type === 'mcn' && (
                    <div style={{ color: '#8a94a6', fontSize: 12 }}>
                      {item.organization_name || '未填机构名'} · {item.organization_code || '未填信用代码'}
                    </div>
                  )}
                  {(item.contact_name || item.contact_phone) && (
                    <div style={{ color: '#8a94a6', fontSize: 12 }}>
                      联系人 {item.contact_name || '—'} · {item.contact_phone || '—'}
                    </div>
                  )}
                </div>
              ),
            },
            { title: '申请理由', dataIndex: 'application_reason', render: (value: string | null) => value || '—' },
            {
              title: '状态',
              render: (_: unknown, item: ManagedTalentPublisherApplication) => {
                const meta = statusMeta[item.status] ?? { label: item.status, tone: 'gray' as PillTone }
                return <Pill tone={meta.tone}>{meta.label}</Pill>
              },
            },
            {
              title: '保证金',
              render: (_: unknown, item: ManagedTalentPublisherApplication) => (
                <Pill tone={item.deposit_exempt ? 'green' : 'gray'}>{item.deposit_exempt ? '免保证金' : '正常收取'}</Pill>
              ),
            },
            { title: '提交时间', dataIndex: 'submitted_at', render: (value: string | null) => formatDate(value) },
            { title: '审核意见', dataIndex: 'review_note', render: (value: string | null) => value || '—' },
            {
              title: '操作',
              render: (_: unknown, item: ManagedTalentPublisherApplication) => {
                if (item.status === 'approved') {
                  return (
                    <Button size="small" loading={submitting} onClick={() => { depositForm.resetFields(); setDepositTarget(item) }}>
                      {item.deposit_exempt ? '恢复收取' : '设为免保证金'}
                    </Button>
                  )
                }
                if (item.status !== 'pending') return '—'
                return (
                  <div style={{ display: 'flex', gap: 8 }}>
                    <Button size="small" type="primary" loading={submitting} onClick={() => {
                      Modal.confirm({
                        title: '通过达人任务发布人申请',
                        content: '通过后该用户将获得发布达人专属任务的资格，发布时需支付固定服务费并冻结保证金。',
                        okText: '确认通过',
                        cancelText: '取消',
                        onOk: () => review(item, 'approve', '符合达人任务付费发布条件。'),
                      })
                    }}>通过</Button>
                    <Button size="small" danger onClick={() => { rejectForm.resetFields(); setRejectTarget(item) }}>驳回</Button>
                  </div>
                )
              },
            },
          ]}
        />
      </div>

      <Modal
        title="驳回达人发布人申请"
        open={rejectTarget !== null}
        onCancel={() => setRejectTarget(null)}
        onOk={() => rejectForm.submit()}
        okText="确认驳回"
        cancelText="取消"
        confirmLoading={submitting}
        destroyOnHidden
      >
        <Form
          form={rejectForm}
          layout="vertical"
          onFinish={async (values) => {
            if (!rejectTarget) return
            const ok = await review(rejectTarget, 'reject', values.note)
            if (ok) setRejectTarget(null)
          }}
        >
          <Form.Item name="note" label="驳回原因" rules={[{ required: true, min: 2, message: '请填写驳回原因' }]}>
            <Input.TextArea rows={3} maxLength={500} placeholder="说明驳回原因，用户会看到该说明" />
          </Form.Item>
        </Form>
      </Modal>

      <Modal
        title={depositTarget?.deposit_exempt ? '恢复收取保证金' : '设为免保证金'}
        open={depositTarget !== null}
        onCancel={() => setDepositTarget(null)}
        onOk={() => depositForm.submit()}
        okText="确认"
        cancelText="取消"
        confirmLoading={submitting}
        destroyOnHidden
      >
        <p style={{ color: '#6b7280', fontSize: 13 }}>
          {depositTarget?.deposit_exempt ? '确认恢复向该发布人正常收取保证金吗？' : '确认将该发布人设为免保证金吗？'}
        </p>
        <Form form={depositForm} layout="vertical" onFinish={saveDepositExemption}>
          <Form.Item name="reason" label="设置原因" rules={[{ required: true, min: 2, message: '请填写设置原因' }]}>
            <Input.TextArea rows={3} maxLength={500} placeholder="请填写本次保证金设置原因" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}