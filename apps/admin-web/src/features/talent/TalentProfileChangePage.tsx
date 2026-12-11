import { Button, Form, Input, Modal, Select, Table, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  listTalentProfileChangeRequests,
  reviewTalentProfileChangeRequest,
  type TalentProfileChangeRequestRow,
} from '../../api/talent'
import { ApiError } from '../../api/admin'
import { PageHead, Pill, UCell, type PillTone } from '../../components/xq'

const formatDate = (value: string | null | undefined) =>
  value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

const statusMeta: Record<string, { label: string; tone: PillTone }> = {
  pending: { label: '待复核', tone: 'orange' },
  approved: { label: '已通过', tone: 'green' },
  rejected: { label: '已驳回', tone: 'red' },
  withdrawn: { label: '已撤回', tone: 'gray' },
}

const fieldLabels: Record<string, string> = {
  display_name: '达人昵称',
  gender: '性别',
  wechat: '微信',
  phone: '手机号',
  intro: '简介',
  avatar_url: '头像',
}

export function TalentProfileChangePage() {
  const [items, setItems] = useState<TalentProfileChangeRequestRow[]>([])
  const [status, setStatus] = useState('pending')
  const [loading, setLoading] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [rejectTarget, setRejectTarget] = useState<TalentProfileChangeRequestRow | null>(null)
  const [rejectForm] = Form.useForm<{ note: string }>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listTalentProfileChangeRequests(status)
      setItems(result.items)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '资料变更加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi, status])

  useEffect(() => { void load() }, [load])

  const review = async (item: TalentProfileChangeRequestRow, decision: 'approve' | 'reject', note: string) => {
    setSubmitting(true)
    try {
      await reviewTalentProfileChangeRequest(item.id, decision, note)
      messageApi.success(decision === 'approve' ? '已通过并写入达人主档。' : '已驳回该变更。')
      await load()
      return true
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '复核操作失败。')
      return false
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="达人资料变更复核" />
      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={status}
          style={{ minWidth: 140 }}
          onChange={setStatus}
          options={[
            { value: 'pending', label: '待复核' },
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
              title: '达人',
              render: (_: unknown, item: TalentProfileChangeRequestRow) => (
                <UCell name={item.talent.display_name || '—'} sub={`用户:${item.user.nickname || item.user.id || '—'}`} />
              ),
            },
            {
              title: '变更内容',
              render: (_: unknown, item: TalentProfileChangeRequestRow) => (
                <div style={{ display: 'flex', flexDirection: 'column', gap: 2 }}>
                  {Object.entries(item.changes ?? {}).map(([key, value]) => (
                    <span key={key} style={{ fontSize: 12 }}>
                      {fieldLabels[key] ?? key}：{String(value ?? '') || '—'}
                    </span>
                  ))}
                </div>
              ),
            },
            {
              title: '状态',
              render: (_: unknown, item: TalentProfileChangeRequestRow) => {
                const meta = statusMeta[item.status] ?? { label: item.status, tone: 'gray' as PillTone }
                return <Pill tone={meta.tone}>{meta.label}</Pill>
              },
            },
            { title: '提交时间', dataIndex: 'submitted_at', render: (value: string | null) => formatDate(value) },
            { title: '复核意见', dataIndex: 'review_note', render: (value: string | null) => value || '—' },
            {
              title: '操作',
              render: (_: unknown, item: TalentProfileChangeRequestRow) => {
                if (item.status !== 'pending') return '—'
                return (
                  <div style={{ display: 'flex', gap: 8 }}>
                    <Button size="small" type="primary" loading={submitting} onClick={() => {
                      Modal.confirm({
                        title: '通过资料变更',
                        content: '通过后变更将立即写入达人主档，并影响后续任务与结算展示。',
                        okText: '确认通过',
                        cancelText: '取消',
                        onOk: () => review(item, 'approve', '资料核验通过。'),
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
        title="驳回资料变更"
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
            <Input.TextArea rows={3} maxLength={500} placeholder="说明驳回原因，达人会看到该说明" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}