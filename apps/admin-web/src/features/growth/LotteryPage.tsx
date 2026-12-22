import { Activities } from './MealDraws'
import { useCallback, useEffect, useState } from 'react'
import { Button, DatePicker, Form, Input, InputNumber, Modal, Select, Switch, Table, Tabs, Tag, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { ApiError } from '../../api/admin'
import {
  createLotteryPrize,
  deleteLotteryPrize,
  getLotteryConfig,
  listLotteryCouponTemplates,
  listLotteryPrizes,
  listLotteryRecords,
  shipLotteryRecord,
  toggleLotteryPrize,
  updateLotteryConfig,
  updateLotteryPrize,
  type LotteryConfig,
  type LotteryCouponTemplateOption,
  type LotteryPrize,
  type LotteryPrizeInput,
  type LotteryPrizeType,
  type LotteryRecord,
  type LotteryRecordFilters,
  type LotteryRecordStatus,
} from '../../api/lottery'
import { Links, PageHead, Pill } from '../../components/xq'

const PRIZE_TYPE_META: Record<LotteryPrizeType, { label: string; color: string }> = {
  points: { label: '积分', color: 'gold' },
  coupon: { label: '优惠券', color: 'blue' },
  physical: { label: '实物', color: 'purple' },
  none: { label: '谢谢参与', color: 'default' },
}

const STATUS_META: Record<LotteryRecordStatus, { label: string; color: string }> = {
  issued: { label: '已发放', color: 'green' },
  pending_address: { label: '待填地址', color: 'orange' },
  pending_shipment: { label: '待发货', color: 'orange' },
  shipped: { label: '已发货', color: 'blue' },
  completed: { label: '已完成', color: 'green' },
  failed: { label: '发放失败', color: 'red' },
}

function errorText(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.message : fallback
}

function formatTime(value?: string | null): string {
  if (!value) return '—'
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString('zh-CN', { hour12: false })
}

function prettyJson(value: Record<string, unknown> | null): string {
  if (!value) return '—'
  try {
    return JSON.stringify(value, null, 2)
  } catch {
    return String(value)
  }
}

interface PrizeFormValues {
  name: string
  prize_type: LotteryPrizeType
  points_amount?: number | null
  coupon_template_id?: number | null
  image?: string
  weight: number
  sort?: number | null
  stock?: number | null
  is_enabled: boolean
}

export function LotteryPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [activeTab, setActiveTab] = useState('prizes')

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="幸运大转盘" />
      <Tabs
        activeKey={activeTab}
        onChange={setActiveTab}
        items={[
          { key: 'meal', label: '霸王餐抽奖任务', children: <Activities /> },
          { key: 'prizes', label: '奖项管理', children: <PrizesTab messageApi={messageApi} /> },
          { key: 'config', label: '活动配置', children: <ConfigTab messageApi={messageApi} /> },
          { key: 'records', label: '中奖记录', children: <RecordsTab messageApi={messageApi} /> },
        ]}
      />
    </div>
  )
}

/* ---------------- 奖项管理 ---------------- */

function PrizesTab({ messageApi }: { messageApi: ReturnType<typeof message.useMessage>[0] }) {
  const [prizes, setPrizes] = useState<LotteryPrize[]>([])
  const [couponTemplates, setCouponTemplates] = useState<LotteryCouponTemplateOption[]>([])
  const [loading, setLoading] = useState(false)
  const [open, setOpen] = useState(false)
  const [editing, setEditing] = useState<LotteryPrize | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<PrizeFormValues>()
  const prizeType = Form.useWatch('prize_type', form)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [prizeResult, templateResult] = await Promise.all([listLotteryPrizes(), listLotteryCouponTemplates()])
      setPrizes(prizeResult.items)
      setCouponTemplates(templateResult.items)
    } catch (error) {
      messageApi.error(errorText(error, '奖项加载失败，请稍后重试。'))
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => {
    void load()
  }, [load])

  const openCreate = () => {
    setEditing(null)
    form.setFieldsValue({ name: '', prize_type: 'points', weight: 1, sort: prizes.length + 1, stock: null, image: '', is_enabled: true })
    setOpen(true)
  }

  const openEdit = (row: LotteryPrize) => {
    setEditing(row)
    form.setFieldsValue({
      name: row.name,
      prize_type: row.prize_type,
      points_amount: row.points_amount,
      coupon_template_id: row.coupon_template_id,
      image: row.image ?? '',
      weight: row.weight,
      sort: row.sort,
      stock: row.stock,
      is_enabled: row.is_enabled,
    })
    setOpen(true)
  }

  const submit = async (values: PrizeFormValues) => {
    const input: LotteryPrizeInput = {
      name: values.name.trim(),
      prize_type: values.prize_type,
      weight: values.weight,
      sort: values.sort ?? 0,
      stock: values.stock ?? null,
      image: values.image?.trim() || null,
      is_enabled: values.is_enabled,
      points_amount: values.prize_type === 'points' ? values.points_amount ?? null : null,
      coupon_template_id: values.prize_type === 'coupon' ? values.coupon_template_id ?? null : null,
    }
    if (input.prize_type === 'points' && !input.points_amount) {
      messageApi.error('积分类奖项必须设置大于 0 的面值。')
      return
    }
    if (input.prize_type === 'coupon' && !input.coupon_template_id) {
      messageApi.error('优惠券类奖项必须关联优惠券模板。')
      return
    }
    setSaving(true)
    try {
      if (editing) {
        await updateLotteryPrize(editing.public_id, input)
        messageApi.success('奖项已更新。')
      } else {
        await createLotteryPrize(input)
        messageApi.success('奖项已创建。')
      }
      setOpen(false)
      await load()
    } catch (error) {
      messageApi.error(errorText(error, '保存失败，请稍后重试。'))
    } finally {
      setSaving(false)
    }
  }

  const toggle = async (row: LotteryPrize, enabled: boolean) => {
    try {
      await toggleLotteryPrize(row.public_id, enabled)
      messageApi.success(enabled ? '已启用。' : '已停用。')
      await load()
    } catch (error) {
      messageApi.error(errorText(error, '操作失败，请稍后重试。'))
    }
  }

  const remove = (row: LotteryPrize) => {
    Modal.confirm({
      title: `删除奖项「${row.name}」？`,
      content: '删除后不可恢复，且至少需要保留一个启用的奖项。',
      okText: '确认删除',
      okButtonProps: { danger: true },
      cancelText: '取消',
      onOk: async () => {
        try {
          await deleteLotteryPrize(row.public_id)
          messageApi.success('已删除。')
          await load()
        } catch (error) {
          messageApi.error(errorText(error, '删除失败，请稍后重试。'))
        }
      },
    })
  }

  const columns: ColumnsType<LotteryPrize> = [
    {
      title: '奖项',
      dataIndex: 'name',
      render: (_, r) => (
        <span>
          {r.name}
          {r.image ? <img src={r.image} alt="" style={{ width: 28, height: 28, objectFit: 'cover', marginLeft: 8, borderRadius: 4, verticalAlign: 'middle' }} /> : null}
        </span>
      ),
    },
    { title: '类型', width: 110, dataIndex: 'prize_type', render: (value: LotteryPrizeType) => <Tag color={PRIZE_TYPE_META[value].color}>{PRIZE_TYPE_META[value].label}</Tag> },
    {
      title: '面值 / 关联',
      width: 180,
      render: (_, r) => {
        if (r.prize_type === 'points') return `${r.points_amount ?? 0} 积分`
        if (r.prize_type === 'coupon') return r.coupon_template?.name ?? `模板 #${r.coupon_template_id}`
        return '—'
      },
    },
    { title: '权重', width: 80, dataIndex: 'weight' },
    { title: '排序', width: 80, dataIndex: 'sort' },
    { title: '库存', width: 90, dataIndex: 'stock', render: (value: number | null) => (value === null ? '无限' : value) },
    { title: '状态', width: 100, render: (_, r) => (r.is_enabled ? <Pill tone="green">启用中</Pill> : <Pill tone="gray">已停用</Pill>) },
    { title: '启用', width: 80, render: (_, r) => <Switch checked={r.is_enabled} size="small" onChange={(v) => void toggle(r, v)} /> },
    {
      title: '操作',
      width: 140,
      render: (_, r) => (
        <Links items={[
          { label: '编辑', onClick: () => openEdit(r) },
          { label: '删除', danger: true, onClick: () => remove(r) },
        ]} />
      ),
    },
  ]

  return (
    <>
      <PageHead title="奖项管理" extra={<Button type="primary" onClick={openCreate}>新增奖项</Button>} />
      <div className="xq-card xq-table" style={{ marginTop: 16 }}>
        <Table rowKey="public_id" size="middle" loading={loading} columns={columns} dataSource={prizes} pagination={false} scroll={{ x: 1100 }} />
      </div>

      <Modal
        title={editing ? '编辑奖项' : '新增奖项'}
        open={open}
        onCancel={() => setOpen(false)}
        onOk={() => form.submit()}
        confirmLoading={saving}
        okText="保存"
        cancelText="取消"
        width={560}
      >
        <Form form={form} layout="vertical" onFinish={submit}>
          <Form.Item name="name" label="奖项名称" rules={[{ required: true, message: '请输入奖项名称' }]}>
            <Input maxLength={50} placeholder="如：100 积分" />
          </Form.Item>
          <Form.Item name="prize_type" label="奖项类型" rules={[{ required: true, message: '请选择奖项类型' }]}>
            <Select options={(Object.keys(PRIZE_TYPE_META) as LotteryPrizeType[]).map((value) => ({ value, label: PRIZE_TYPE_META[value].label }))} />
          </Form.Item>
          {prizeType === 'points' ? (
            <Form.Item name="points_amount" label="积分面值" rules={[{ required: true, message: '请输入积分面值' }]}>
              <InputNumber min={1} max={1000000} style={{ width: '100%' }} placeholder="中奖后发放的积分数" />
            </Form.Item>
          ) : null}
          {prizeType === 'coupon' ? (
            <Form.Item name="coupon_template_id" label="关联优惠券模板" rules={[{ required: true, message: '请选择优惠券模板' }]}>
              <Select
                placeholder="选择启用中的优惠券模板"
                options={couponTemplates.map((t) => ({ value: t.id, label: t.name }))}
                notFoundContent="暂无启用中的优惠券模板"
              />
            </Form.Item>
          ) : null}
          <Form.Item name="weight" label="中奖权重" rules={[{ required: true, message: '请输入权重' }]} extra="权重越大中奖概率越高，0 表示永不中将。">
            <InputNumber min={0} max={1000000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="sort" label="排序（越小越靠前）">
            <InputNumber min={0} max={9999} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="stock" label="库存" extra="留空表示无限库存；中奖后自动扣减。">
            <InputNumber min={0} max={100000000} style={{ width: '100%' }} placeholder="不填 = 无限" />
          </Form.Item>
          <Form.Item name="image" label="奖品图片地址">
            <Input maxLength={500} placeholder="https://... （可选）" />
          </Form.Item>
          <Form.Item name="is_enabled" label="启用" valuePropName="checked">
            <Switch />
          </Form.Item>
        </Form>
      </Modal>
    </>
  )
}

/* ---------------- 活动配置 ---------------- */

function ConfigTab({ messageApi }: { messageApi: ReturnType<typeof message.useMessage>[0] }) {
  const [config, setConfig] = useState<LotteryConfig | null>(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<{ daily_free_times: number; point_cost_per_spin: number; rule_text?: string }>()
  const [startsAt, setStartsAt] = useState<string | null>(null)
  const [endsAt, setEndsAt] = useState<string | null>(null)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await getLotteryConfig()
      setConfig(result)
      form.setFieldsValue({ daily_free_times: result.daily_free_times, point_cost_per_spin: result.point_cost_per_spin, rule_text: result.rule_text ?? '' })
      setStartsAt(result.starts_at)
      setEndsAt(result.ends_at)
    } catch (error) {
      messageApi.error(errorText(error, '活动配置加载失败，请稍后重试。'))
    } finally {
      setLoading(false)
    }
  }, [form, messageApi])

  useEffect(() => {
    void load()
  }, [load])

  const save = async (values: { daily_free_times: number; point_cost_per_spin: number; rule_text?: string }) => {
    setSaving(true)
    try {
      const result = await updateLotteryConfig({
        daily_free_times: values.daily_free_times,
        point_cost_per_spin: values.point_cost_per_spin,
        starts_at: startsAt,
        ends_at: endsAt,
        rule_text: values.rule_text?.trim() || null,
      })
      setConfig(result)
      messageApi.success('活动配置已保存。')
    } catch (error) {
      messageApi.error(errorText(error, '保存失败，请稍后重试。'))
    } finally {
      setSaving(false)
    }
  }

  return (
    <>
      <PageHead title="活动配置" />
      <div className="xq-card" style={{ marginTop: 16, maxWidth: 640 }}>
        <Form form={form} layout="vertical" onFinish={save} disabled={loading}>
          <Form.Item name="daily_free_times" label="每日免费抽奖次数" rules={[{ required: true, message: '请输入每日免费次数' }]} extra="0 表示不提供免费次数，全部消耗积分。">
            <InputNumber min={0} max={100} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="point_cost_per_spin" label="每次抽奖消耗积分" rules={[{ required: true, message: '请输入单次消耗积分' }]} extra="免费次数用完后，每次抽奖消耗该积分数。">
            <InputNumber min={0} max={1000000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item label="活动开始时间" extra={config?.starts_at ? `当前：${formatTime(config.starts_at)}` : '当前：未设置（不限制）'}>
            <DatePicker showTime style={{ width: '100%' }} placeholder="选择开始时间（留空不限制）" onChange={(_, s) => setStartsAt(typeof s === 'string' && s ? s : null)} />
          </Form.Item>
          <Form.Item label="活动结束时间" extra={config?.ends_at ? `当前：${formatTime(config.ends_at)}` : '当前：未设置（不限制）'}>
            <DatePicker showTime style={{ width: '100%' }} placeholder="选择结束时间（留空不限制）" onChange={(_, s) => setEndsAt(typeof s === 'string' && s ? s : null)} />
          </Form.Item>
          <Form.Item name="rule_text" label="活动规则文案" extra="展示在转盘页底部，最长 2000 字。">
            <Input.TextArea rows={4} maxLength={2000} showCount placeholder="活动规则说明（可选）" />
          </Form.Item>
          <Form.Item>
            <Button type="primary" htmlType="submit" loading={saving}>保存配置</Button>
          </Form.Item>
        </Form>
      </div>
    </>
  )
}

/* ---------------- 中奖记录 ---------------- */

interface RecordFilterState {
  q: string
  prize_type: LotteryPrizeType | undefined
  status: LotteryRecordStatus | undefined
  date_from: string
  date_to: string
}

const emptyFilters: RecordFilterState = { q: '', prize_type: undefined, status: undefined, date_from: '', date_to: '' }

function RecordsTab({ messageApi }: { messageApi: ReturnType<typeof message.useMessage>[0] }) {
  const [items, setItems] = useState<LotteryRecord[]>([])
  const [loading, setLoading] = useState(false)
  const [filters, setFilters] = useState<RecordFilterState>(emptyFilters)
  const [applied, setApplied] = useState<RecordFilterState>(emptyFilters)
  const [page, setPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [shipTarget, setShipTarget] = useState<LotteryRecord | null>(null)
  const [shipForm] = Form.useForm<{ logistics_company: string; tracking_no: string }>()
  const [shipping, setShipping] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const params: LotteryRecordFilters = { page }
      if (applied.q) params.q = applied.q
      if (applied.prize_type) params.prize_type = applied.prize_type
      if (applied.status) params.status = applied.status
      if (applied.date_from) params.date_from = applied.date_from
      if (applied.date_to) params.date_to = applied.date_to
      const result = await listLotteryRecords(params)
      setItems(result.data)
      setTotal(result.total)
      if (page > result.last_page && result.last_page > 0) setPage(result.last_page)
    } catch (error) {
      messageApi.error(errorText(error, '中奖记录加载失败，请稍后重试。'))
    } finally {
      setLoading(false)
    }
  }, [applied, messageApi, page])

  useEffect(() => {
    void load()
  }, [load])

  const applyFilters = () => {
    setApplied({ ...filters, q: filters.q.trim() })
    setPage(1)
  }

  const resetFilters = () => {
    setFilters({ ...emptyFilters })
    setApplied({ ...emptyFilters })
    setPage(1)
  }

  const openShip = (row: LotteryRecord) => {
    setShipTarget(row)
    shipForm.setFieldsValue({ logistics_company: '', tracking_no: '' })
  }

  const submitShip = async (values: { logistics_company: string; tracking_no: string }) => {
    if (!shipTarget) return
    setShipping(true)
    try {
      await shipLotteryRecord(shipTarget.public_id, { logistics_company: values.logistics_company.trim(), tracking_no: values.tracking_no.trim() })
      messageApi.success('已登记发货。')
      setShipTarget(null)
      await load()
    } catch (error) {
      messageApi.error(errorText(error, '发货失败，请稍后重试。'))
    } finally {
      setShipping(false)
    }
  }

  const columns: ColumnsType<LotteryRecord> = [
    {
      title: '用户',
      width: 160,
      render: (_, r) => r.user ? (
        <span>
          <div>{r.user.nickname ?? '未命名用户'}</div>
          <Typography.Text type="secondary" style={{ fontSize: 12 }}>{r.user.public_id}</Typography.Text>
        </span>
      ) : <Typography.Text type="secondary">—</Typography.Text>,
    },
    {
      title: '奖品',
      width: 200,
      render: (_, r) => (
        <span>
          <div>{r.prize?.name ?? '（已删除）'}</div>
          <Tag color={PRIZE_TYPE_META[r.prize_type].color} style={{ marginTop: 4 }}>{PRIZE_TYPE_META[r.prize_type].label}</Tag>
        </span>
      ),
    },
    {
      title: '消耗',
      width: 110,
      render: (_, r) => (r.cost_type === 'free' ? <Tag>免费</Tag> : <Tag color="gold">{r.cost_points ?? 0} 积分</Tag>),
    },
    { title: '状态', width: 110, dataIndex: 'status', render: (value: LotteryRecordStatus) => <Tag color={STATUS_META[value].color}>{STATUS_META[value].label}</Tag> },
    {
      title: '物流',
      width: 200,
      render: (_, r) => r.logistics_company ? (
        <span>
          <div>{r.logistics_company}</div>
          <Typography.Text type="secondary" style={{ fontSize: 12 }} copyable={r.tracking_no ? { text: r.tracking_no } : false}>{r.tracking_no ?? '—'}</Typography.Text>
        </span>
      ) : <Typography.Text type="secondary">—</Typography.Text>,
    },
    { title: '中奖时间', width: 170, dataIndex: 'created_at', render: (value: string | null) => formatTime(value) },
    {
      title: '操作',
      width: 100,
      render: (_, r) => r.status === 'pending_shipment' ? <Button size="small" type="link" onClick={() => openShip(r)}>发货</Button> : <Typography.Text type="secondary">—</Typography.Text>,
    },
  ]

  return (
    <>
      <PageHead title="中奖记录" />
      <div className="xq-card" style={{ marginTop: 16, marginBottom: 16 }}>
        <Form layout="inline" onFinish={applyFilters} style={{ rowGap: 12 }}>
          <Form.Item label="关键词" style={{ marginInlineEnd: 12 }}>
            <Input
              value={filters.q}
              onChange={(event) => setFilters((current) => ({ ...current, q: event.target.value }))}
              placeholder="用户昵称 / 用户 ID"
              allowClear
              style={{ width: 220 }}
            />
          </Form.Item>
          <Form.Item label="奖品类型" style={{ marginInlineEnd: 12 }}>
            <Select
              value={filters.prize_type}
              onChange={(value?: LotteryPrizeType) => setFilters((current) => ({ ...current, prize_type: value }))}
              options={(Object.keys(PRIZE_TYPE_META) as LotteryPrizeType[]).map((value) => ({ value, label: PRIZE_TYPE_META[value].label }))}
              placeholder="全部类型"
              allowClear
              style={{ width: 130 }}
            />
          </Form.Item>
          <Form.Item label="状态" style={{ marginInlineEnd: 12 }}>
            <Select
              value={filters.status}
              onChange={(value?: LotteryRecordStatus) => setFilters((current) => ({ ...current, status: value }))}
              options={(Object.keys(STATUS_META) as LotteryRecordStatus[]).map((value) => ({ value, label: STATUS_META[value].label }))}
              placeholder="全部状态"
              allowClear
              style={{ width: 140 }}
            />
          </Form.Item>
          <Form.Item label="中奖日期" style={{ marginInlineEnd: 12 }}>
            <span style={{ display: 'inline-flex', gap: 8 }}>
              <DatePicker
                value={undefined}
                placeholder="开始日期"
                onChange={(_, s) => setFilters((current) => ({ ...current, date_from: typeof s === 'string' ? s : '' }))}
              />
              <DatePicker
                placeholder="结束日期"
                onChange={(_, s) => setFilters((current) => ({ ...current, date_to: typeof s === 'string' ? s : '' }))}
              />
            </span>
          </Form.Item>
          <Form.Item>
            <span style={{ display: 'inline-flex', gap: 8 }}>
              <Button type="primary" htmlType="submit">查询</Button>
              <Button onClick={resetFilters}>重置</Button>
            </span>
          </Form.Item>
        </Form>
      </div>

      <div className="xq-card xq-table">
        <Table
          rowKey="public_id"
          size="middle"
          loading={loading}
          columns={columns}
          dataSource={items}
          scroll={{ x: 1200 }}
          expandable={{
            expandedRowRender: (record) => (
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 16 }}>
                <div>
                  <Typography.Text strong>收货地址快照</Typography.Text>
                  <pre style={{ background: '#fafafa', padding: 8, borderRadius: 4, marginTop: 4, whiteSpace: 'pre-wrap', wordBreak: 'break-all' }}>{prettyJson(record.shipping_address)}</pre>
                </div>
                <div>
                  <Typography.Text strong>奖品快照</Typography.Text>
                  <pre style={{ background: '#fafafa', padding: 8, borderRadius: 4, marginTop: 4, whiteSpace: 'pre-wrap', wordBreak: 'break-all' }}>{prettyJson(record.prize_snapshot)}</pre>
                </div>
              </div>
            ),
          }}
          pagination={{
            current: page,
            pageSize: 20,
            total,
            showSizeChanger: false,
            showTotal: (value) => `共 ${value} 条`,
            onChange: (nextPage) => setPage(nextPage),
          }}
        />
      </div>

      <Modal
        title="登记发货"
        open={!!shipTarget}
        onCancel={() => setShipTarget(null)}
        onOk={() => shipForm.submit()}
        confirmLoading={shipping}
        okText="确认发货"
        cancelText="取消"
      >
        {shipTarget ? (
          <>
            <p style={{ marginBottom: 12 }}>
              奖品：<b>{shipTarget.prize?.name ?? '—'}</b>　用户：<b>{shipTarget.user?.nickname ?? '—'}</b>
            </p>
            <Typography.Paragraph style={{ marginBottom: 16 }}>
              收货地址：<pre style={{ margin: '4px 0 0', whiteSpace: 'pre-wrap', wordBreak: 'break-all' }}>{prettyJson(shipTarget.shipping_address)}</pre>
            </Typography.Paragraph>
            <Form form={shipForm} layout="vertical" onFinish={submitShip}>
              <Form.Item name="logistics_company" label="物流公司" rules={[{ required: true, message: '请输入物流公司' }]}>
                <Input maxLength={100} placeholder="如：顺丰速运" />
              </Form.Item>
              <Form.Item name="tracking_no" label="物流单号" rules={[{ required: true, message: '请输入物流单号' }]}>
                <Input maxLength={100} placeholder="运单编号" />
              </Form.Item>
            </Form>
          </>
        ) : null}
      </Modal>
    </>
  )
}
