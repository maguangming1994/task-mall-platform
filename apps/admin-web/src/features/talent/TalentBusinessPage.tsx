import { useCallback, useEffect, useState } from 'react'
import { Button, Form, Input, InputNumber, Modal, Select, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import {
  advanceTalentBusinessRecord,
  createTalentBusinessRecord,
  getTalentMeta,
  listTalentBusinessRecords,
  listTalentProfiles,
  updateTalentBusinessRecord,
  type TalentBusinessRecord,
  type TalentOption,
  type TalentProfileRow,
} from '../../api/talent'
import { Links, PageHead, Pill, type PillTone } from '../../components/xq'

const fmtDate = (v?: string | null) => (v ? new Date(v).toLocaleDateString('zh-CN') : '—')
const stagePills: Record<string, { tone: PillTone; label: string }> = {
  contacted: { tone: 'gray', label: '已建联' },
  reported: { tone: 'blue', label: '已提报' },
  cooperating: { tone: 'orange', label: '合作中' },
  completed: { tone: 'green', label: '已完成' },
  cancelled: { tone: 'red', label: '已取消' },
}
const nextStage: Record<string, { stage: string; label: string } | null> = {
  contacted: { stage: 'reported', label: '标记已提报' },
  reported: { stage: 'cooperating', label: '开始合作' },
  cooperating: { stage: 'completed', label: '完成合作' },
  completed: null,
  cancelled: null,
}

interface BusinessFormValues {
  talent_profile_id: string
  title: string
  stage?: string
  report_platform_code?: string
  cooperation_start_at?: string
  cooperation_end_at?: string
  pricing_mode: 'fixed' | 'commission'
  price_yuan?: number
  commission_percent?: number
  settlement_basis_yuan?: number
  bd_wechat?: string
  internal_remark?: string
}

export function TalentBusinessPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [stage, setStage] = useState('')
  const [keyword, setKeyword] = useState('')
  const [debouncedKeyword, flushKeyword] = useDebouncedValue(keyword, 400)
  const [items, setItems] = useState<TalentBusinessRecord[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [platforms, setPlatforms] = useState<TalentOption[]>([])
  const [profiles, setProfiles] = useState<TalentProfileRow[]>([])
  const [editing, setEditing] = useState<TalentBusinessRecord | null>(null)
  const [modalOpen, setModalOpen] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [form] = Form.useForm<BusinessFormValues>()
  const pricingMode = Form.useWatch('pricing_mode', form)

  useEffect(() => {
    getTalentMeta().then((result) => setPlatforms(result.platforms)).catch(() => setPlatforms([]))
  }, [])

  const loadProfiles = useCallback(async (search?: string) => {
    try {
      const result = await listTalentProfiles({ keyword: search?.trim() || undefined, page: 1, page_size: 30 })
      setProfiles(result.items)
    } catch {
      setProfiles([])
    }
  }, [])

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listTalentBusinessRecords({
        stage: stage || undefined,
        keyword: debouncedKeyword.trim() || undefined,
        page,
        page_size: 10,
      })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('商务合作加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [stage, debouncedKeyword, page, messageApi])

  useEffect(() => { void load() }, [load])

  const openCreate = () => {
    setEditing(null)
    form.resetFields()
    form.setFieldsValue({ pricing_mode: 'fixed', stage: 'contacted' })
    void loadProfiles()
    setModalOpen(true)
  }

  const openEdit = (record: TalentBusinessRecord) => {
    setEditing(record)
    form.setFieldsValue({
      talent_profile_id: record.talent?.id ?? '',
      title: record.title,
      stage: record.stage,
      report_platform_code: record.report_platform_code ?? undefined,
      cooperation_start_at: record.cooperation_start_at?.slice(0, 10),
      cooperation_end_at: record.cooperation_end_at?.slice(0, 10),
      pricing_mode: record.pricing_mode,
      price_yuan: record.pricing_mode === 'fixed' ? record.price_cents / 100 : undefined,
      commission_percent: record.pricing_mode === 'commission' ? record.commission_rate_bps / 100 : undefined,
      settlement_basis_yuan: record.settlement_basis_cents ? record.settlement_basis_cents / 100 : undefined,
      bd_wechat: record.bd_wechat && !record.bd_wechat.includes('*') ? record.bd_wechat : undefined,
      internal_remark: record.internal_remark ?? undefined,
    })
    setModalOpen(true)
  }

  const submit = async (values: BusinessFormValues) => {
    setSubmitting(true)
    try {
      const payload: Record<string, unknown> = {
        talent_profile_id: values.talent_profile_id,
        title: values.title.trim(),
        stage: values.stage,
        report_platform_code: values.report_platform_code,
        cooperation_start_at: values.cooperation_start_at || null,
        cooperation_end_at: values.cooperation_end_at || null,
        pricing_mode: values.pricing_mode,
        price_cents: values.pricing_mode === 'fixed' ? Math.round((values.price_yuan ?? 0) * 100) : 0,
        commission_rate_bps: values.pricing_mode === 'commission' ? Math.round((values.commission_percent ?? 0) * 100) : 0,
        settlement_basis_cents: Math.round((values.settlement_basis_yuan ?? 0) * 100),
        bd_wechat: values.bd_wechat,
        internal_remark: values.internal_remark,
      }
      if (editing) {
        await updateTalentBusinessRecord(editing.id, payload)
        messageApi.success('合作记录已更新。')
      } else {
        await createTalentBusinessRecord(payload)
        messageApi.success('合作记录已创建。')
      }
      setModalOpen(false)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败，请稍后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const advance = async (record: TalentBusinessRecord, next: string) => {
    try {
      await advanceTalentBusinessRecord(record.id, next)
      messageApi.success('合作阶段已更新。')
      await load()
    } catch {
      messageApi.error('阶段更新失败，请稍后重试。')
    }
  }

  const columns: ColumnsType<TalentBusinessRecord> = [
    {
      title: '合作主题',
      render: (_, r) => (
        <div>
          <div style={{ fontWeight: 600 }}>{r.title}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{r.talent?.display_name ?? '—'}</div>
        </div>
      ),
    },
    {
      title: '阶段',
      width: 100,
      render: (_, r) => {
        const p = stagePills[r.stage] ?? { tone: 'gray' as PillTone, label: r.stage }
        return <Pill tone={p.tone}>{p.label}</Pill>
      },
    },
    {
      title: '结算方式',
      width: 170,
      render: (_, r) => r.pricing_mode === 'fixed'
        ? `一口价 ¥${(r.price_cents / 100).toFixed(2)}`
        : `分成 ${(r.commission_rate_bps / 100).toFixed(2)}% · 基数 ¥${(r.settlement_basis_cents / 100).toFixed(2)}`,
    },
    {
      title: '合作周期',
      width: 190,
      render: (_, r) => `${fmtDate(r.cooperation_start_at)} ~ ${fmtDate(r.cooperation_end_at)}`,
    },
    { title: '提报时间', width: 120, render: (_, r) => fmtDate(r.report_at) },
    { title: 'BD 微信', width: 130, render: (_, r) => r.bd_wechat || '—' },
    {
      title: '操作',
      width: 220,
      render: (_, r) => {
        const next = nextStage[r.stage]
        return (
          <Links items={[
            { label: '编辑', onClick: () => openEdit(r) },
            next && { label: next.label, onClick: () => advance(r, next.stage) },
            r.stage !== 'completed' && r.stage !== 'cancelled' && {
              label: '取消', danger: true, onClick: () => advance(r, 'cancelled'),
            },
          ]} />
        )
      },
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="商务合作"
        extra={<div style={{ display: 'flex', gap: 8 }}>
          <Button onClick={() => void load()}>刷新</Button>
          <Button type="primary" onClick={openCreate}>新建合作</Button>
        </div>}
      />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={stage || undefined}
          onChange={(v) => { setStage(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部阶段"
          style={{ minWidth: 130 }}
          options={Object.entries(stagePills).map(([value, item]) => ({ value, label: item.label }))}
        />
        <Input.Search
          placeholder="合作主题 / 达人昵称"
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
        title={editing ? '编辑合作记录' : '新建合作记录'}
        open={modalOpen}
        onCancel={() => setModalOpen(false)}
        onOk={() => form.submit()}
        confirmLoading={submitting}
        okText="保存"
        cancelText="取消"
        width={640}
      >
        <Form form={form} layout="vertical" onFinish={submit}>
          <Form.Item name="talent_profile_id" label="达人" rules={[{ required: true, message: '请选择达人' }]}>
            <Select
              showSearch
              filterOption={false}
              onSearch={(value) => void loadProfiles(value)}
              placeholder="搜索达人昵称"
              options={profiles.map((item) => ({ value: item.id, label: `${item.display_name}（${item.primary_platform_name ?? item.primary_platform_code}）` }))}
            />
          </Form.Item>
          <Form.Item name="title" label="合作主题" rules={[{ required: true, message: '请填写合作主题' }]}>
            <Input maxLength={120} placeholder="如：小红书双十一图文合作" />
          </Form.Item>
          <div style={{ display: 'flex', gap: 12 }}>
            <Form.Item name="stage" label="阶段" style={{ flex: 1 }}>
              <Select options={Object.entries(stagePills).map(([value, item]) => ({ value, label: item.label }))} />
            </Form.Item>
            <Form.Item name="report_platform_code" label="提报平台" style={{ flex: 1 }}>
              <Select allowClear options={platforms.map((item) => ({ value: item.code, label: item.name }))} />
            </Form.Item>
          </div>
          <div style={{ display: 'flex', gap: 12 }}>
            <Form.Item name="cooperation_start_at" label="合作开始" style={{ flex: 1 }}>
              <Input placeholder="YYYY-MM-DD" />
            </Form.Item>
            <Form.Item name="cooperation_end_at" label="合作结束" style={{ flex: 1 }}>
              <Input placeholder="YYYY-MM-DD" />
            </Form.Item>
          </div>
          <Form.Item name="pricing_mode" label="结算方式" rules={[{ required: true }]}>
            <Select options={[{ value: 'fixed', label: '一口价' }, { value: 'commission', label: '按比例分成' }]} />
          </Form.Item>
          {pricingMode === 'commission' ? (
            <div style={{ display: 'flex', gap: 12 }}>
              <Form.Item name="commission_percent" label="分成比例（%）" style={{ flex: 1 }} rules={[{ required: true, message: '请填写分成比例' }]}>
                <InputNumber min={0} max={100} precision={2} style={{ width: '100%' }} />
              </Form.Item>
              <Form.Item name="settlement_basis_yuan" label="结算基数（元）" style={{ flex: 1 }}>
                <InputNumber min={0} precision={2} style={{ width: '100%' }} />
              </Form.Item>
            </div>
          ) : (
            <Form.Item name="price_yuan" label="一口价（元）" rules={[{ required: true, message: '请填写一口价' }]}>
              <InputNumber min={0} precision={2} style={{ width: '100%' }} />
            </Form.Item>
          )}
          <Form.Item name="bd_wechat" label="建联微信号（内部）">
            <Input maxLength={64} placeholder="仅后台可见" />
          </Form.Item>
          <Form.Item name="internal_remark" label="内部备注（内部）">
            <Input.TextArea rows={2} maxLength={500} placeholder="不会展示给达人" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}