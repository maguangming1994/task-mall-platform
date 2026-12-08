import { CopyOutlined, EditOutlined, EyeOutlined, PlusOutlined, ReloadOutlined } from '@ant-design/icons'
import { Alert, Button, Checkbox, Col, Descriptions, Drawer, Form, Input, InputNumber, Modal, Row, Select, Space, Statistic, Table, Tabs, Tag, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import type { MessageInstance } from 'antd/es/message/interface'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  cloneChainBrand,
  createChainBrand,
  exportChainBrandSettlements,
  getChainBrand,
  getChainBrandSettlements,
  listAdminStores,
  listChainBrandCloneLogs,
  listChainBrands,
  listManagedCampuses,
  updateChainBrand,
  type AdminStore,
  type ChainBrand as ChainBrandType,
  type ChainBrandCloneLog,
  type ChainBrandDetail,
  type ChainBrandStore,
} from '../../api/admin'
import { PageHead, PCell, Pill } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { ChainSettlementPanel } from '../chain-store/ChainSettlementPanel'

const money = (cents: number | null | undefined) => (cents === null || cents === undefined ? '—' : `¥${(cents / 100).toFixed(2)}`)
const timeText = (value?: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—')
const failText = (error: unknown, fallback: string) => (error instanceof ApiError ? error.message : fallback)
const businessStatusText = (s: string) => (s === 'resting' ? '打烊' : '营业中')

interface BrandForm {
  name: string
  logo_url?: string
  description?: string
  contact_name?: string
  contact_phone?: string
  commission_rate?: number | null
  status: 'active' | 'suspended'
  template_store_id?: string
}

export function ChainBrandsPage() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const permissions = admin?.permissions ?? []
  const canView = permissions.includes('chain_brand.view')
  const canManage = permissions.includes('chain_brand.manage')
  const canSettle = permissions.includes('chain_brand.settle')

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="连锁品牌" extra={<Pill tone="blue">跨校区复制 · 模板店管理 · 多校区汇总结算</Pill>} />
      <BrandList messageApi={messageApi} canView={canView} canManage={canManage} canSettle={canSettle} />
    </div>
  )
}

function BrandList({ messageApi, canManage, canSettle }: { messageApi: MessageInstance; canView: boolean; canManage: boolean; canSettle: boolean }) {
  const [items, setItems] = useState<ChainBrandType[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [keyword, setKeyword] = useState('')
  const [appliedKeyword, setAppliedKeyword] = useState('')
  const [status, setStatus] = useState<string | undefined>(undefined)
  const [loading, setLoading] = useState(false)

  const [formOpen, setFormOpen] = useState(false)
  const [editing, setEditing] = useState<ChainBrandType | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<BrandForm>()
  const [storeOptions, setStoreOptions] = useState<Array<{ value: string; label: string }>>([])

  const [cloneTarget, setCloneTarget] = useState<ChainBrandType | null>(null)
  const [cloneOpen, setCloneOpen] = useState(false)
  const [cloneBusy, setCloneBusy] = useState(false)
  const [cloneForm] = Form.useForm()
  const [campusOptions, setCampusOptions] = useState<Array<{ value: string; label: string }>>([])

  const [detail, setDetail] = useState<ChainBrandDetail | null>(null)
  const [detailOpen, setDetailOpen] = useState(false)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detailTab, setDetailTab] = useState('overview')
  const [logs, setLogs] = useState<ChainBrandCloneLog[]>([])

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listChainBrands({ keyword: appliedKeyword, status, page, page_size: 20 })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch (error) {
      messageApi.error(failText(error, '连锁品牌列表加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [appliedKeyword, messageApi, page, status])

  useEffect(() => { void load() }, [load])

  const loadCampusOptions = useCallback(async () => {
    try {
      const result = await listManagedCampuses({ status: 'active', page: 1, page_size: 200 })
      setCampusOptions(result.items.map((c) => ({ value: c.id, label: c.name })))
    } catch { /* 非关键路径 */ }
  }, [])

  const loadStoreOptions = useCallback(async () => {
    try {
      const result = await listAdminStores({ status: 'active', page: 1, page_size: 200 })
      setStoreOptions(result.items.map((s: AdminStore) => ({ value: s.id, label: s.name })))
    } catch { /* 非关键路径 */ }
  }, [])

  const openCreate = () => {
    setEditing(null)
    form.resetFields()
    form.setFieldsValue({ status: 'active', commission_rate: null })
    setFormOpen(true)
    void loadStoreOptions()
  }
  const openEdit = (record: ChainBrandType) => {
    setEditing(record)
    form.setFieldsValue({
      name: record.name,
      logo_url: record.logo_url ?? '',
      description: record.description ?? '',
      contact_name: record.contact_name ?? '',
      contact_phone: record.contact_phone ?? '',
      commission_rate: record.commission_rate_bps === null ? null : record.commission_rate_bps / 100,
      status: record.status,
      template_store_id: record.template_store?.id ?? undefined,
    })
    setFormOpen(true)
    void loadStoreOptions()
  }

  const submitForm = async (values: BrandForm) => {
    setSaving(true)
    try {
      const payload: Record<string, unknown> = {
        name: values.name.trim(),
        logo_url: values.logo_url?.trim() || null,
        description: values.description?.trim() || null,
        contact_name: values.contact_name?.trim() || null,
        contact_phone: values.contact_phone?.trim() || null,
        status: values.status,
        template_store_id: values.template_store_id || null,
      }
      if (values.commission_rate === null || values.commission_rate === undefined) payload.commission_rate_bps = null
      else payload.commission_rate_bps = Math.round(values.commission_rate * 100)

      if (editing) {
        await updateChainBrand(editing.id, payload)
        messageApi.success('连锁品牌已更新。')
      } else {
        await createChainBrand(payload)
        messageApi.success('连锁品牌已创建。')
      }
      setFormOpen(false)
      setEditing(null)
      void load()
    } catch (error) {
      messageApi.error(failText(error, editing ? '保存失败。' : '创建失败。'))
    } finally {
      setSaving(false)
    }
  }

  const openClone = (record: ChainBrandType) => {
    if (!record.template_store) {
      messageApi.warning('请先为该品牌指定模板门店后再复制。')
      return
    }
    setCloneTarget(record)
    cloneForm.resetFields()
    cloneForm.setFieldsValue({ new_store_name: `${record.name}·分店`, copy: { categories: true, products: true, home_sections: true, settings: true } })
    setCloneOpen(true)
    void loadCampusOptions()
  }

  const submitClone = async (values: { target_campus_id: string; new_store_name: string; copy?: Record<string, boolean> }) => {
    if (!cloneTarget) return
    setCloneBusy(true)
    try {
      await cloneChainBrand(cloneTarget.id, {
        target_campus_id: values.target_campus_id,
        new_store_name: values.new_store_name.trim(),
        copy: values.copy,
      })
      messageApi.success('门店已复制到目标校区。')
      setCloneOpen(false)
      setCloneTarget(null)
      void load()
    } catch (error) {
      messageApi.error(failText(error, '复制失败。'))
    } finally {
      setCloneBusy(false)
    }
  }

  const openDetail = async (record: ChainBrandType) => {
    setDetailOpen(true)
    setDetail(null)
    setDetailTab('overview')
    setLogs([])
    setDetailLoading(true)
    try {
      setDetail(await getChainBrand(record.id))
    } catch (error) {
      messageApi.error(failText(error, '品牌详情加载失败。'))
    } finally {
      setDetailLoading(false)
    }
  }

  const loadLogs = useCallback(async (brandId: string) => {
    try {
      const result = await listChainBrandCloneLogs(brandId)
      setLogs(result.items)
    } catch { /* 忽略 */ }
  }, [])

  const columns: ColumnsType<ChainBrandType> = [
    {
      title: '品牌', width: 280,
      render: (_, record) => <div>
        <PCell name={record.name} sub={record.contact_phone ?? '暂无联系电话'} img={record.logo_url ?? undefined} />
        {record.description ? <div style={{ fontSize: 12, color: '#888', marginTop: 4 }}>{record.description}</div> : null}
      </div>,
    },
    { title: '联系人', width: 130, render: (_, r) => r.contact_name ?? '—' },
    { title: '门店数', width: 90, render: (_, r) => r.stores_count ?? 0 },
    { title: '覆盖校区', width: 100, render: (_, r) => r.campus_count ?? 0 },
    { title: '本月营业额', width: 130, render: (_, r) => money(r.month_gross_amount) },
    { title: '默认抽成', width: 100, render: (_, r) => r.commission_rate_bps === null ? '—' : `${(r.commission_rate_bps / 100).toFixed(2)}%` },
    { title: '状态', width: 90, render: (_, r) => <Tag color={r.status === 'active' ? 'green' : 'default'}>{r.status === 'active' ? '启用' : '停用'}</Tag> },
    { title: '创建时间', width: 170, render: (_, r) => timeText(r.created_at) },
    {
      title: '操作', width: 220, fixed: 'right',
      render: (_, record) => <Space size={0} wrap>
        <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => void openDetail(record)}>详情</Button>
        <Button type="link" size="small" icon={<EditOutlined />} disabled={!canManage} onClick={() => openEdit(record)}>编辑</Button>
        <Button type="link" size="small" disabled={!canManage} onClick={() => openClone(record)}>复制到校区</Button>
      </Space>,
    },
  ]

  return (
    <>
      <Space wrap style={{ marginBottom: 12 }}>
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 130 }}
          value={status}
          onChange={(value) => { setStatus(value); setPage(1) }}
          options={[{ value: 'active', label: '启用' }, { value: 'suspended', label: '停用' }]}
        />
        <Input.Search
          placeholder="品牌名 / 联系人 / 电话"
          allowClear
          style={{ width: 240 }}
          value={keyword}
          onChange={(e) => setKeyword(e.target.value)}
          onSearch={(v) => { setAppliedKeyword(v.trim()); setPage(1) }}
        />
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
        <Button type="primary" icon={<PlusOutlined />} disabled={!canManage} onClick={openCreate}>新建连锁品牌</Button>
      </Space>

      <Table
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        scroll={{ x: 1500 }}
        pagination={{ current: page, pageSize: 20, total, showSizeChanger: false, showTotal: (v) => `共 ${v} 个品牌`, onChange: setPage }}
      />

      <Modal
        open={formOpen}
        title={editing ? `编辑品牌 · ${editing.name}` : '新建连锁品牌'}
        okText="保存"
        confirmLoading={saving}
        onOk={() => form.submit()}
        onCancel={() => setFormOpen(false)}
        width={560}
      >
        <Form form={form} layout="vertical" onFinish={submitForm}>
          <Form.Item name="name" label="品牌名称" rules={[{ required: true, message: '请填写品牌名称' }, { max: 120 }]}>
            <Input maxLength={120} placeholder="例如：校园轻食连锁" />
          </Form.Item>
          <Form.Item name="template_store_id" label="模板门店" extra="作为复制源的门店，指定后该门店也归入本品牌。">
            <Select allowClear showSearch optionFilterProp="label" placeholder="选择一个已营业门店作为模板" options={storeOptions} />
          </Form.Item>
          <Space size={12} style={{ width: '100%' }} align="start">
            <Form.Item name="commission_rate" label="默认抽成（%）" extra="留空则沿用模板门店抽成">
              <InputNumber min={0} max={100} step={0.5} precision={2} addonAfter="%" style={{ width: 160 }} />
            </Form.Item>
            <Form.Item name="status" label="状态" rules={[{ required: true }]}>
              <Select options={[{ value: 'active', label: '启用' }, { value: 'suspended', label: '停用' }]} style={{ width: 140 }} />
            </Form.Item>
          </Space>
          <Form.Item name="contact_name" label="联系人"><Input maxLength={60} /></Form.Item>
          <Form.Item name="contact_phone" label="联系电话"><Input maxLength={40} /></Form.Item>
          <Form.Item name="logo_url" label="品牌 Logo 链接"><Input maxLength={500} placeholder="https://..." /></Form.Item>
          <Form.Item name="description" label="品牌简介"><Input.TextArea rows={2} maxLength={2000} /></Form.Item>
        </Form>
      </Modal>

      <Modal
        open={cloneOpen}
        title={`复制到校区 · ${cloneTarget?.name ?? ''}`}
        okText="确认复制"
        confirmLoading={cloneBusy}
        onOk={() => cloneForm.submit()}
        onCancel={() => setCloneOpen(false)}
        width={520}
      >
        <Alert type="info" showIcon style={{ marginBottom: 12 }} message="将在目标校区新建一家独立门店：复制分类与商品（商品默认草稿、库存清零），各校区门店独立经营与结算。" />
        <Form form={cloneForm} layout="vertical" onFinish={submitClone}>
          <Form.Item name="target_campus_id" label="目标校区" rules={[{ required: true, message: '请选择目标校区' }]}>
            <Select showSearch optionFilterProp="label" placeholder="选择要复制到的校区" options={campusOptions} />
          </Form.Item>
          <Form.Item name="new_store_name" label="新门店名称" rules={[{ required: true, message: '请填写新门店名称' }, { max: 120 }]}>
            <Input maxLength={120} />
          </Form.Item>
          <Form.Item name={['copy', 'categories']} label="复制内容" valuePropName="checked">
            <Checkbox>商品分类</Checkbox>
          </Form.Item>
          <Form.Item name={['copy', 'products']} valuePropName="checked">
            <Checkbox>商品与 SKU（复制后为草稿，库存清零）</Checkbox>
          </Form.Item>
          <Form.Item name={['copy', 'home_sections']} valuePropName="checked">
            <Checkbox>首页装修配置</Checkbox>
          </Form.Item>
          <Form.Item name={['copy', 'settings']} valuePropName="checked">
            <Checkbox>营业与配送设置</Checkbox>
          </Form.Item>
        </Form>
      </Modal>

      <Drawer open={detailOpen} width={960} title={detail?.brand.name ?? '品牌详情'} onClose={() => setDetailOpen(false)} loading={detailLoading}>
        {detail ? <Tabs
          activeKey={detailTab}
          onChange={(key) => {
            setDetailTab(key)
            if (key === 'logs') void loadLogs(detail.brand.id)
          }}
          items={[
            { key: 'overview', label: '概览', children: <BrandOverview detail={detail} /> },
            { key: 'stores', label: '门店', children: <BrandStores stores={detail.stores} canManage={canManage} /> },
            {
              key: 'settlements', label: '汇总结算',
              children: detailTab === 'settlements'
                ? <ChainSettlementPanel
                    id={detail.brand.id}
                    breakdownKey="campus_breakdown"
                    breakdownLabel="校区"
                    canSettle={canSettle}
                    messageApi={messageApi}
                    fetch={(filters) => getChainBrandSettlements(detail.brand.id, filters)}
                    exportBlob={(filters) => exportChainBrandSettlements(detail.brand.id, filters)}
                  />
                : null,
            },
            { key: 'logs', label: '克隆日志', children: <CloneLogs logs={logs} /> },
          ]}
        /> : null}
      </Drawer>
    </>
  )
}

function BrandOverview({ detail }: { detail: ChainBrandDetail }) {
  const summary = detail.summary
  const copyId = async (id: string) => {
    try { await navigator.clipboard.writeText(id); message.success('品牌 ID 已复制。') } catch { message.info(`品牌 ID：${id}`) }
  }
  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <Descriptions column={2} size="small" bordered items={[
        { key: 'name', label: '品牌', children: detail.brand.name },
        { key: 'status', label: '状态', children: <Tag color={detail.brand.status === 'active' ? 'green' : 'default'}>{detail.brand.status === 'active' ? '启用' : '停用'}</Tag> },
        { key: 'template', label: '模板门店', children: detail.template_store ? `${detail.template_store.name}（${detail.template_store.campus?.name ?? '—'}，${detail.template_store.products_count} 个商品）` : '未指定' },
        { key: 'commission', label: '默认抽成', children: detail.brand.commission_rate_bps === null ? '沿用模板店' : `${(detail.brand.commission_rate_bps / 100).toFixed(2)}%` },
        { key: 'contact', label: '联系人 / 电话', children: `${detail.brand.contact_name ?? '—'} / ${detail.brand.contact_phone ?? '—'}` },
        { key: 'id', label: '品牌 ID', children: <Space>{detail.brand.id}<Button type="link" size="small" icon={<CopyOutlined />} onClick={() => void copyId(detail.brand.id)}>复制</Button></Space> },
        { key: 'desc', label: '简介', children: detail.brand.description || '—' },
      ]} />
      <Row gutter={12}>
        <Col xs={12} md={6}><Statistic title="营业额" value={money(summary.gross_amount)} /></Col>
        <Col xs={12} md={6}><Statistic title="净额" value={money(summary.net_amount)} valueStyle={{ color: '#16a34a' }} /></Col>
        <Col xs={12} md={6}><Statistic title="平台佣金" value={money(summary.commission_amount)} /></Col>
        <Col xs={12} md={6}><Statistic title="结算笔数" value={summary.settlement_count} /></Col>
      </Row>
      <div>
        <div style={{ fontWeight: 600, marginBottom: 8 }}>按校区汇总</div>
        <Table
          rowKey="dimension_id"
          size="small"
          columns={[
            { title: '校区', dataIndex: 'label', render: (v: string) => v || '—' },
            { title: '结算笔数', dataIndex: 'settlement_count', width: 110 },
            { title: '营业额', width: 120, render: (_, r) => money(r.gross_amount) },
            { title: '净额', width: 120, render: (_, r) => <strong>{money(r.net_amount)}</strong> },
          ]}
          dataSource={detail.campus_breakdown}
          pagination={false}
          locale={{ emptyText: '暂无校区结算数据' }}
        />
      </div>
    </Space>
  )
}

function BrandStores({ stores, canManage: _canManage }: { stores: ChainBrandStore[]; canManage: boolean }) {
  const columns: ColumnsType<ChainBrandStore> = [
    { title: '门店', width: 240, render: (_, r) => <div>{r.name}{r.is_template ? <Tag color="blue" style={{ marginLeft: 8 }}>模板</Tag> : null}</div> },
    { title: '校区', width: 140, render: (_, r) => r.campus?.name ?? '—' },
    { title: '商品数', width: 90, render: (_, r) => r.products_count },
    { title: '营业状态', width: 100, render: (_, r) => <Tag color={r.business_status === 'resting' ? 'default' : 'green'}>{businessStatusText(r.business_status)}</Tag> },
    { title: '创建时间', width: 170, render: (_, r) => timeText(r.created_at) },
  ]
  return <Table rowKey="id" size="small" columns={columns} dataSource={stores} pagination={false} locale={{ emptyText: '暂无门店' }} />
}

function CloneLogs({ logs }: { logs: ChainBrandCloneLog[] }) {
  const statusColor = (s: string) => s === 'success' ? 'green' : 'red'
  const columns: ColumnsType<ChainBrandCloneLog> = [
    { title: '状态', width: 90, render: (_, r) => <Tag color={statusColor(r.status)}>{r.status === 'success' ? '成功' : '失败'}</Tag> },
    { title: '源门店', width: 160, render: (_, r) => r.source_store?.name ?? '—' },
    { title: '新门店', width: 160, render: (_, r) => r.new_store?.name ?? '—' },
    { title: '目标校区', width: 140, render: (_, r) => r.target_campus?.name ?? '—' },
    { title: '操作人', width: 120, render: (_, r) => r.admin?.name ?? '—' },
    { title: '失败原因', render: (_, r) => r.error_message ?? '—' },
    { title: '时间', width: 170, render: (_, r) => timeText(r.created_at) },
  ]
  return <Table rowKey="id" size="small" columns={columns} dataSource={logs} pagination={false} locale={{ emptyText: '暂无克隆记录' }} />
}
