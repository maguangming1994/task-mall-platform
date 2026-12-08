import { EditOutlined, EyeOutlined, PlusOutlined, ReloadOutlined } from '@ant-design/icons'
import { Button, Col, DatePicker, Descriptions, Drawer, Form, Input, Modal, Popconfirm, Row, Select, Space, Statistic, Table, Tabs, Tag, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import type { MessageInstance } from 'antd/es/message/interface'
import dayjs, { type Dayjs } from 'dayjs'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  assignCateringCompanyStore,
  createCateringCompany,
  exportCateringCompanySettlements,
  getCateringCompany,
  getCateringCompanySettlements,
  listAdminStores,
  listCateringCompanies,
  listManagedCampuses,
  removeCateringCompanyStore,
  updateCateringCompany,
  type AdminStore,
  type CateringCompany as CateringCompanyType,
  type CateringCompanyDetail,
  type ChainBrandStore,
} from '../../api/admin'
import { PageHead, Pill } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { ChainSettlementPanel } from '../chain-store/ChainSettlementPanel'

const money = (cents: number | null | undefined) => (cents === null || cents === undefined ? '—' : `¥${(cents / 100).toFixed(2)}`)
const timeText = (value?: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—')
const failText = (error: unknown, fallback: string) => (error instanceof ApiError ? error.message : fallback)
const businessStatusText = (s: string) => (s === 'resting' ? '打烊' : '营业中')

interface CompanyForm {
  name: string
  campus_id: string
  contact_name?: string
  contact_phone?: string
  license_no?: string
  license_expire_at?: Dayjs | null
  status: 'active' | 'suspended'
}

export function CateringCompaniesPage() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const permissions = admin?.permissions ?? []
  const canView = permissions.includes('catering.view')
  const canManage = permissions.includes('catering.manage')
  const canSettle = permissions.includes('catering.settle')

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="餐饮公司" extra={<Pill tone="blue">同校区档口归组 · 统一结算与财务汇总</Pill>} />
      <CompanyList messageApi={messageApi} canView={canView} canManage={canManage} canSettle={canSettle} />
    </div>
  )
}

function CompanyList({ messageApi, canManage, canSettle }: { messageApi: MessageInstance; canView: boolean; canManage: boolean; canSettle: boolean }) {
  const [items, setItems] = useState<CateringCompanyType[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [keyword, setKeyword] = useState('')
  const [appliedKeyword, setAppliedKeyword] = useState('')
  const [status, setStatus] = useState<string | undefined>(undefined)
  const [campusId, setCampusId] = useState<string | undefined>(undefined)
  const [loading, setLoading] = useState(false)

  const [formOpen, setFormOpen] = useState(false)
  const [editing, setEditing] = useState<CateringCompanyType | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<CompanyForm>()
  const [campusOptions, setCampusOptions] = useState<Array<{ value: string; label: string }>>([])

  const [detail, setDetail] = useState<CateringCompanyDetail | null>(null)
  const [detailOpen, setDetailOpen] = useState(false)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detailTab, setDetailTab] = useState('overview')
  const [assignStoreId, setAssignStoreId] = useState('')
  const [storeOptions, setStoreOptions] = useState<Array<{ value: string; label: string }>>([])
  const [assignBusy, setAssignBusy] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCateringCompanies({ keyword: appliedKeyword, status, campus_id: campusId, page, page_size: 20 })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch (error) {
      messageApi.error(failText(error, '餐饮公司列表加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [appliedKeyword, campusId, messageApi, page, status])

  useEffect(() => { void load() }, [load])

  const loadCampusOptions = useCallback(async () => {
    try {
      const result = await listManagedCampuses({ status: 'active', page: 1, page_size: 200 })
      setCampusOptions(result.items.map((c) => ({ value: c.id, label: c.name })))
    } catch { /* 忽略 */ }
  }, [])

  const loadStoreOptions = useCallback(async () => {
    try {
      const result = await listAdminStores({ status: 'active', page: 1, page_size: 200 })
      setStoreOptions(result.items.map((s: AdminStore) => ({ value: s.id, label: `${s.name}（${s.campus_name ?? '未知校区'}）` })))
    } catch { /* 忽略 */ }
  }, [])

  useEffect(() => { void loadCampusOptions() }, [loadCampusOptions])

  const openCreate = () => {
    setEditing(null)
    form.resetFields()
    form.setFieldsValue({ status: 'active' })
    setFormOpen(true)
  }
  const openEdit = (record: CateringCompanyType) => {
    setEditing(record)
    form.setFieldsValue({
      name: record.name,
      campus_id: record.campus?.id ?? String(record.campus_id),
      contact_name: record.contact_name ?? '',
      contact_phone: record.contact_phone ?? '',
      license_no: record.license_no ?? '',
      license_expire_at: record.license_expire_at ? dayjs(record.license_expire_at) : null,
      status: record.status,
    })
    setFormOpen(true)
  }

  const submitForm = async (values: CompanyForm) => {
    setSaving(true)
    try {
      const payload: Record<string, unknown> = {
        name: values.name.trim(),
        campus_id: values.campus_id,
        contact_name: values.contact_name?.trim() || null,
        contact_phone: values.contact_phone?.trim() || null,
        license_no: values.license_no?.trim() || null,
        license_expire_at: values.license_expire_at ? values.license_expire_at.format('YYYY-MM-DD') : null,
        status: values.status,
      }
      if (editing) {
        await updateCateringCompany(editing.id, payload)
        messageApi.success('餐饮公司已更新。')
      } else {
        await createCateringCompany(payload)
        messageApi.success('餐饮公司已创建。')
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

  const openDetail = async (record: CateringCompanyType) => {
    setDetailOpen(true)
    setDetail(null)
    setDetailTab('overview')
    setAssignStoreId('')
    setDetailLoading(true)
    try {
      setDetail(await getCateringCompany(record.id))
      void loadStoreOptions()
    } catch (error) {
      messageApi.error(failText(error, '餐饮公司详情加载失败。'))
    } finally {
      setDetailLoading(false)
    }
  }

  const doAssign = async () => {
    if (!detail || !assignStoreId.trim()) return
    setAssignBusy(true)
    try {
      await assignCateringCompanyStore(detail.company.id, assignStoreId.trim())
      messageApi.success('档口已归组。')
      setAssignStoreId('')
      setDetail(await getCateringCompany(detail.company.id))
    } catch (error) {
      messageApi.error(failText(error, '归组失败。'))
    } finally {
      setAssignBusy(false)
    }
  }

  const doRemove = async (storeId: string) => {
    if (!detail) return
    try {
      await removeCateringCompanyStore(detail.company.id, storeId)
      messageApi.success('档口已移出。')
      setDetail(await getCateringCompany(detail.company.id))
    } catch (error) {
      messageApi.error(failText(error, '移出失败。'))
    }
  }

  const columns: ColumnsType<CateringCompanyType> = [
    { title: '餐饮公司', width: 220, render: (_, r) => <div><strong>{r.name}</strong>{r.contact_phone ? <div style={{ fontSize: 12, color: '#888' }}>{r.contact_phone}</div> : null}</div> },
    { title: '校区', width: 140, render: (_, r) => r.campus?.name ?? '—' },
    { title: '联系人', width: 120, render: (_, r) => r.contact_name ?? '—' },
    { title: '档口数', width: 90, render: (_, r) => r.stores_count ?? 0 },
    { title: '本月营业额', width: 130, render: (_, r) => money(r.month_gross_amount) },
    { title: '待结算净额', width: 130, render: (_, r) => money(r.pending_amount) },
    { title: '状态', width: 90, render: (_, r) => <Tag color={r.status === 'active' ? 'green' : 'default'}>{r.status === 'active' ? '启用' : '停用'}</Tag> },
    { title: '创建时间', width: 170, render: (_, r) => timeText(r.created_at) },
    {
      title: '操作', width: 160, fixed: 'right',
      render: (_, record) => <Space size={0} wrap>
        <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => void openDetail(record)}>详情</Button>
        <Button type="link" size="small" icon={<EditOutlined />} disabled={!canManage} onClick={() => openEdit(record)}>编辑</Button>
      </Space>,
    },
  ]

  return (
    <>
      <Space wrap style={{ marginBottom: 12 }}>
        <Select
          allowClear
          placeholder="全部校区"
          style={{ width: 160 }}
          value={campusId}
          onChange={(value) => { setCampusId(value); setPage(1) }}
          options={campusOptions}
          showSearch
          optionFilterProp="label"
        />
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 130 }}
          value={status}
          onChange={(value) => { setStatus(value); setPage(1) }}
          options={[{ value: 'active', label: '启用' }, { value: 'suspended', label: '停用' }]}
        />
        <Input.Search
          placeholder="公司名 / 联系人 / 电话"
          allowClear
          style={{ width: 240 }}
          value={keyword}
          onChange={(e) => setKeyword(e.target.value)}
          onSearch={(v) => { setAppliedKeyword(v.trim()); setPage(1) }}
        />
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
        <Button type="primary" icon={<PlusOutlined />} disabled={!canManage} onClick={openCreate}>新建餐饮公司</Button>
      </Space>

      <Table
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        scroll={{ x: 1500 }}
        pagination={{ current: page, pageSize: 20, total, showSizeChanger: false, showTotal: (v) => `共 ${v} 家公司`, onChange: setPage }}
      />

      <Modal
        open={formOpen}
        title={editing ? `编辑餐饮公司 · ${editing.name}` : '新建餐饮公司'}
        okText="保存"
        confirmLoading={saving}
        onOk={() => form.submit()}
        onCancel={() => setFormOpen(false)}
        width={560}
      >
        <Form form={form} layout="vertical" onFinish={submitForm}>
          <Form.Item name="name" label="公司名称" rules={[{ required: true, message: '请填写公司名称' }, { max: 120 }]}>
            <Input maxLength={120} placeholder="例如：第一食堂餐饮管理公司" />
          </Form.Item>
          <Form.Item name="campus_id" label="所属校区" rules={[{ required: true, message: '请选择校区' }]} extra="档口只能归组到同校区的餐饮公司。">
            <Select showSearch optionFilterProp="label" placeholder="选择校区" options={campusOptions} />
          </Form.Item>
          <Space size={12} style={{ width: '100%' }} align="start">
            <Form.Item name="contact_name" label="联系人"><Input maxLength={60} /></Form.Item>
            <Form.Item name="contact_phone" label="联系电话"><Input maxLength={40} /></Form.Item>
            <Form.Item name="status" label="状态" rules={[{ required: true }]}>
              <Select options={[{ value: 'active', label: '启用' }, { value: 'suspended', label: '停用' }]} style={{ width: 140 }} />
            </Form.Item>
          </Space>
          <Space size={12} style={{ width: '100%' }} align="start">
            <Form.Item name="license_no" label="营业执照号"><Input maxLength={80} /></Form.Item>
            <Form.Item name="license_expire_at" label="执照到期日">
              <DatePicker style={{ width: 180 }} format="YYYY-MM-DD" placeholder="选择到期日" />
            </Form.Item>
          </Space>
        </Form>
      </Modal>

      <Drawer open={detailOpen} width={960} title={detail?.company.name ?? '餐饮公司详情'} onClose={() => setDetailOpen(false)} loading={detailLoading}>
        {detail ? <Tabs
          activeKey={detailTab}
          onChange={setDetailTab}
          items={[
            { key: 'overview', label: '概览', children: <CompanyOverview detail={detail} /> },
            {
              key: 'stores', label: '档口',
              children: detailTab === 'stores' ? (
                <Space direction="vertical" size={12} style={{ width: '100%' }}>
                  {canManage ? <Space.Compact style={{ width: '100%' }}>
                    <Select
                      showSearch
                      optionFilterProp="label"
                      placeholder="选择要归组的档口门店（同校区）"
                      style={{ flex: 1 }}
                      value={assignStoreId || undefined}
                      onChange={setAssignStoreId}
                      options={storeOptions}
                    />
                    <Button type="primary" loading={assignBusy} disabled={!assignStoreId} onClick={() => void doAssign()}>归组</Button>
                  </Space.Compact> : null}
                  <CompanyStores stores={detail.stores} canManage={canManage} onRemove={doRemove} />
                </Space>
              ) : null,
            },
            {
              key: 'settlements', label: '汇总结算',
              children: detailTab === 'settlements'
                ? <ChainSettlementPanel
                    id={detail.company.id}
                    breakdownKey="store_breakdown"
                    breakdownLabel="档口"
                    canSettle={canSettle}
                    messageApi={messageApi}
                    fetch={(filters) => getCateringCompanySettlements(detail.company.id, filters)}
                    exportBlob={(filters) => exportCateringCompanySettlements(detail.company.id, filters)}
                  />
                : null,
            },
          ]}
        /> : null}
      </Drawer>
    </>
  )
}

function CompanyOverview({ detail }: { detail: CateringCompanyDetail }) {
  const summary = detail.summary
  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <Descriptions column={2} size="small" bordered items={[
        { key: 'name', label: '餐饮公司', children: detail.company.name },
        { key: 'status', label: '状态', children: <Tag color={detail.company.status === 'active' ? 'green' : 'default'}>{detail.company.status === 'active' ? '启用' : '停用'}</Tag> },
        { key: 'campus', label: '所属校区', children: detail.company.campus?.name ?? '—' },
        { key: 'stores', label: '档口数', children: detail.stores.length },
        { key: 'contact', label: '联系人 / 电话', children: `${detail.company.contact_name ?? '—'} / ${detail.company.contact_phone ?? '—'}` },
        { key: 'license', label: '营业执照', children: `${detail.company.license_no ?? '未录入'}${detail.company.license_expire_at ? `（到期 ${detail.company.license_expire_at}）` : ''}` },
      ]} />
      <Row gutter={12}>
        <Col xs={12} md={6}><Statistic title="营业额" value={money(summary.gross_amount)} /></Col>
        <Col xs={12} md={6}><Statistic title="净额" value={money(summary.net_amount)} valueStyle={{ color: '#16a34a' }} /></Col>
        <Col xs={12} md={6}><Statistic title="平台佣金" value={money(summary.commission_amount)} /></Col>
        <Col xs={12} md={6}><Statistic title="结算笔数" value={summary.settlement_count} /></Col>
        <Col xs={12} md={6}><Statistic title="待结算笔数" value={summary.pending_count} valueStyle={{ color: '#ea580c' }} /></Col>
      </Row>
      <div>
        <div style={{ fontWeight: 600, marginBottom: 8 }}>按档口汇总</div>
        <Table
          rowKey="dimension_id"
          size="small"
          columns={[
            { title: '档口', dataIndex: 'label', render: (v: string) => v || '—' },
            { title: '结算笔数', dataIndex: 'settlement_count', width: 110 },
            { title: '营业额', width: 120, render: (_, r) => money(r.gross_amount) },
            { title: '净额', width: 120, render: (_, r) => <strong>{money(r.net_amount)}</strong> },
            { title: '平台佣金', width: 120, render: (_, r) => money(r.commission_amount) },
          ]}
          dataSource={detail.store_breakdown}
          pagination={false}
          locale={{ emptyText: '暂无档口结算数据' }}
        />
      </div>
    </Space>
  )
}

function CompanyStores({ stores, canManage, onRemove }: { stores: ChainBrandStore[]; canManage: boolean; onRemove: (id: string) => void }) {
  const columns: ColumnsType<ChainBrandStore> = [
    { title: '档口', width: 240, render: (_, r) => <div><strong>{r.name}</strong>{r.chain_brand ? <Tag style={{ marginLeft: 8 }}>{r.chain_brand.name}</Tag> : null}</div> },
    { title: '商品数', width: 90, render: (_, r) => r.products_count },
    { title: '营业状态', width: 100, render: (_, r) => <Tag color={r.business_status === 'resting' ? 'default' : 'green'}>{businessStatusText(r.business_status)}</Tag> },
    { title: '加入时间', width: 170, render: (_, r) => timeText(r.created_at) },
    {
      title: '操作', width: 100,
      render: (_, r) => canManage ? (
        <Popconfirm title={`确认将「${r.name}」移出该餐饮公司？`} onConfirm={() => onRemove(r.id)}>
          <Button type="link" size="small" danger>移出</Button>
        </Popconfirm>
      ) : '—',
    },
  ]
  return <Table rowKey="id" size="small" columns={columns} dataSource={stores} pagination={false} locale={{ emptyText: '暂无档口' }} />
}
