import { useCallback, useEffect, useState } from 'react'
import { Button, Descriptions, Form, Input, Modal, Select, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import {
  confirmTalentSettlement,
  createTalentSettlement,
  listTalentBusinessRecords,
  listTalentSettlements,
  type TalentBusinessRecord,
  type TalentSettlementRow,
} from '../../api/talent'
import { Links, PageHead, Pill, type PillTone } from '../../components/xq'

const fmtTime = (v?: string | null) => (v ? new Date(v).toLocaleString('zh-CN', { hour12: false }) : '—')
const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const statusPills: Record<string, { tone: PillTone; label: string }> = {
  pending: { tone: 'orange', label: '待复核' },
  approved: { tone: 'blue', label: '待入账' },
  credited: { tone: 'green', label: '已到账' },
  rejected: { tone: 'red', label: '已驳回' },
  cancelled: { tone: 'gray', label: '已取消' },
}
const pricingLabel: Record<string, string> = { fixed: '一口价', commission: '按比例分成' }

export function TalentSettlementPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [status, setStatus] = useState('')
  const [keyword, setKeyword] = useState('')
  const [debouncedKeyword, flushKeyword] = useDebouncedValue(keyword, 400)
  const [items, setItems] = useState<TalentSettlementRow[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [detail, setDetail] = useState<TalentSettlementRow | null>(null)
  const [createOpen, setCreateOpen] = useState(false)
  const [records, setRecords] = useState<TalentBusinessRecord[]>([])
  const [recordId, setRecordId] = useState<string>('')
  const [submitting, setSubmitting] = useState(false)
  const [rejectTarget, setRejectTarget] = useState<TalentSettlementRow | null>(null)
  const [rejectForm] = Form.useForm<{ remark: string }>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listTalentSettlements({
        status: status || undefined,
        keyword: debouncedKeyword.trim() || undefined,
        page,
        page_size: 10,
      })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('结算单加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [status, debouncedKeyword, page, messageApi])

  useEffect(() => { void load() }, [load])

  const openCreate = async () => {
    setRecordId('')
    setCreateOpen(true)
    try {
      const result = await listTalentBusinessRecords({ page: 1, page_size: 50 })
      setRecords(result.items)
    } catch {
      setRecords([])
    }
  }

  const submitCreate = async () => {
    if (!recordId) {
      messageApi.warning('请选择合作记录。')
      return
    }
    setSubmitting(true)
    try {
      await createTalentSettlement(recordId)
      messageApi.success('结算单已创建。')
      setCreateOpen(false)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '创建结算失败，请检查实名与默认银行卡。')
    } finally {
      setSubmitting(false)
    }
  }

  const confirm = async (row: TalentSettlementRow, action: 'approve' | 'reject' | 'credit', remark?: string) => {
    try {
      await confirmTalentSettlement(row.id, action, remark)
      messageApi.success(action === 'approve' ? '已复核通过。' : action === 'credit' ? '已入账到达人钱包。' : '已驳回。')
      setDetail(null)
      setRejectTarget(null)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '操作失败，请稍后重试。')
    }
  }

  const submitReject = async (values: { remark: string }) => {
    if (!rejectTarget) return
    setSubmitting(true)
    try {
      await confirm(rejectTarget, 'reject', values.remark.trim())
    } finally {
      setSubmitting(false)
    }
  }

  const columns: ColumnsType<TalentSettlementRow> = [
    {
      title: '结算单号',
      render: (_, r) => (
        <div>
          <div style={{ fontWeight: 600 }}>{r.settlement_no}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{r.business_record?.title ?? '—'}</div>
        </div>
      ),
    },
    { title: '达人', width: 130, render: (_, r) => r.talent?.display_name ?? '—' },
    { title: '结算方式', width: 110, render: (_, r) => pricingLabel[r.pricing_mode] ?? r.pricing_mode },
    { title: '结算金额', width: 120, render: (_, r) => money(r.amount_cents) },
    {
      title: '状态',
      width: 100,
      render: (_, r) => {
        const p = statusPills[r.status] ?? { tone: 'gray' as PillTone, label: r.status }
        return <Pill tone={p.tone}>{p.label}</Pill>
      },
    },
    { title: '创建时间', width: 170, render: (_, r) => fmtTime(r.created_at) },
    { title: '到账时间', width: 170, render: (_, r) => fmtTime(r.credited_at) },
    {
      title: '操作',
      width: 220,
      render: (_, r) => (
        <Links items={[
          { label: '查看', onClick: () => setDetail(r) },
          r.status === 'pending' && { label: '复核通过', onClick: () => confirm(r, 'approve') },
          r.status === 'approved' && { label: '确认入账', onClick: () => confirm(r, 'credit') },
          (r.status === 'pending' || r.status === 'approved') && {
            label: '驳回', danger: true, onClick: () => { rejectForm.resetFields(); setRejectTarget(r) },
          },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="达人结算"
        extra={<div style={{ display: 'flex', gap: 8 }}>
          <Button onClick={() => void load()}>刷新</Button>
          <Button type="primary" onClick={() => void openCreate()}>创建结算</Button>
        </div>}
      />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={status || undefined}
          onChange={(v) => { setStatus(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部状态"
          style={{ minWidth: 140 }}
          options={Object.entries(statusPills).map(([value, item]) => ({ value, label: item.label }))}
        />
        <Input.Search
          placeholder="结算单号 / 达人昵称"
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
        title="创建结算单"
        open={createOpen}
        onCancel={() => setCreateOpen(false)}
        onOk={() => void submitCreate()}
        confirmLoading={submitting}
        okText="创建"
        cancelText="取消"
        width={560}
      >
        <p style={{ color: '#6b7280', fontSize: 13 }}>
          创建前会校验达人已实名、状态正常且已绑定默认银行卡；金额按合作记录快照计算。
        </p>
        <Select
          showSearch
          style={{ width: '100%' }}
          placeholder="选择合作记录"
          value={recordId || undefined}
          onChange={(value) => setRecordId(value)}
          filterOption={(input, option) => String(option?.label ?? '').includes(input)}
          options={records.map((item) => ({
            value: item.id,
            label: `${item.title} · ${item.talent?.display_name ?? '—'} · ${pricingLabel[item.pricing_mode] ?? item.pricing_mode}`,
          }))}
        />
      </Modal>

      <Modal title="结算单详情" open={!!detail} width={640} onCancel={() => setDetail(null)}
        footer={detail ? (
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            {detail.status === 'pending' && <Button type="primary" onClick={() => confirm(detail, 'approve')}>复核通过</Button>}
            {detail.status === 'approved' && <Button type="primary" onClick={() => confirm(detail, 'credit')}>确认入账</Button>}
            {(detail.status === 'pending' || detail.status === 'approved') && (
              <Button danger onClick={() => { rejectForm.resetFields(); setRejectTarget(detail) }}>驳回</Button>
            )}
            <Button onClick={() => setDetail(null)}>关闭</Button>
          </div>
        ) : null}
      >
        {detail && (
          <Descriptions
            column={1}
            size="small"
            bordered
            items={[
              { key: 'no', label: '结算单号', children: detail.settlement_no },
              { key: 'talent', label: '达人', children: detail.talent?.display_name ?? '—' },
              { key: 'user', label: '平台用户', children: detail.user?.nickname ?? '—' },
              { key: 'record', label: '关联合作', children: detail.business_record?.title ?? '—' },
              { key: 'mode', label: '结算方式', children: pricingLabel[detail.pricing_mode] ?? detail.pricing_mode },
              { key: 'amount', label: '结算金额', children: money(detail.amount_cents) },
              ...(detail.pricing_mode === 'commission'
                ? [{ key: 'rate', label: '分成比例 / 基数', children: `${(detail.rate_bps / 100).toFixed(2)}% · ${money(detail.basis_cents)}` }]
                : []),
              { key: 'identity', label: '实名状态', children: detail.identity_status ?? '—' },
              {
                key: 'card',
                label: '收款银行卡',
                children: detail.bank_card
                  ? `${detail.bank_card.bank_name ?? '—'} · ${detail.bank_card.card_tail ?? '—'} · ${detail.bank_card.cardholder_name ?? '—'}`
                  : '—',
              },
              { key: 'status', label: '状态', children: statusPills[detail.status]?.label ?? detail.status },
              ...(detail.remark ? [{ key: 'remark', label: '备注', children: detail.remark }] : []),
              { key: 'reviewed', label: '复核时间', children: fmtTime(detail.reviewed_at) },
              { key: 'credited', label: '到账时间', children: fmtTime(detail.credited_at) },
            ]}
          />
        )}
      </Modal>

      <Modal
        title="驳回结算单"
        open={!!rejectTarget}
        onCancel={() => setRejectTarget(null)}
        onOk={() => rejectForm.submit()}
        confirmLoading={submitting}
        okText="确认驳回"
        cancelText="取消"
      >
        <p style={{ color: '#6b7280', fontSize: 13 }}>结算单号：{rejectTarget?.settlement_no}</p>
        <Form form={rejectForm} layout="vertical" onFinish={submitReject}>
          <Form.Item name="remark" label="驳回原因" rules={[{ required: true, message: '请填写驳回原因' }]}>
            <Input.TextArea rows={3} placeholder="填写驳回原因" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}