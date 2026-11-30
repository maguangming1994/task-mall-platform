import {
  EnvironmentOutlined,
  MinusCircleOutlined,
  PlusOutlined,
} from '@ant-design/icons'
import {
  Alert,
  Button,
  Card,
  Form,
  Input,
  InputNumber,
  Modal,
  Select,
  Space,
  Statistic,
  Table,
  Tag,
  Typography,
  message,
} from 'antd'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  createManagedAdmin,
  verifyAdminRecent,
} from '../../api/admin'
import {
  getRegionDealerDiscounts,
  listRegionAgentRegions,
  listRegionAgents,
  updateRegionDealerDiscounts,
  updateRegionAgentAssignments,
  type RegionAgentItem,
  type RegionAgentListResult,
  type RegionDealerDiscounts,
  type RegionLevel,
  type RegionOption,
} from '../../api/regionAgent'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { AgentStorageModal } from './AgentStorageModal'

const levelLabels: Record<RegionLevel, string> = {
  province: '省级经销商',
  city: '市级经销商',
  district: '区县级经销商',
}

const levelColors: Record<RegionLevel, string> = {
  province: 'purple',
  city: 'blue',
  district: 'green',
}

type Filters = {
  keyword: string
  status: string
  level: string
  assignment: string
  page: number
  page_size: number
}

type CreateForm = {
  account: string
  display_name: string
  email?: string
  password: string
  current_password: string
  mfa_code?: string
}

type DiscountForm = {
  province: number
  city: number
  district: number
  reason: string
  current_password: string
  mfa_code?: string
}

type ScopeForm = {
  assignments?: Array<{
    level: RegionLevel
    province?: string
    city?: string
    district?: string
  }>
  reason: string
  current_password: string
  mfa_code?: string
}

const initialFilters: Filters = {
  keyword: '', status: '', level: '', assignment: '', page: 1, page_size: 20,
}

function uniqueValues(values: Array<string | null | undefined>) {
  return Array.from(new Set(values.filter((value): value is string => Boolean(value)))).sort((a, b) => a.localeCompare(b, 'zh-CN'))
}

function formatTime(value: string | null) {
  return value ? new Date(value).toLocaleString('zh-CN') : '尚无记录'
}

export function RegionAgentsPage() {
  const { admin } = useAdminAuth()
  const [filters, setFilters] = useState<Filters>(initialFilters)
  const [keyword, setKeyword] = useState('')
  const [data, setData] = useState<RegionAgentListResult | null>(null)
  const [regions, setRegions] = useState<RegionOption[]>([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [creating, setCreating] = useState(false)
  const [discounts, setDiscounts] = useState<{ value: RegionDealerDiscounts; version: number | null } | null>(null)
  const [editingDiscounts, setEditingDiscounts] = useState(false)
  const [discountForm] = Form.useForm<DiscountForm>()
  const canEditDiscounts = admin?.permissions.includes('dealer.settings_manage') ?? false
  const [scopeTarget, setScopeTarget] = useState<RegionAgentItem | null>(null)
  const [createForm] = Form.useForm<CreateForm>()
  const [scopeForm] = Form.useForm<ScopeForm>()
  const watchedAssignments = Form.useWatch('assignments', scopeForm) ?? []
  const [storageTarget, setStorageTarget] = useState<RegionAgentItem | null>(null)
  const canManageStorage = admin?.permissions.includes('rbac.manage') ?? false
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setData(await listRegionAgents(filters))
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '省市区经销商数据加载失败。')
    } finally {
      setLoading(false)
    }
  }, [filters, messageApi])

  useEffect(() => { void load() }, [load])
  useEffect(() => {
    listRegionAgentRegions()
      .then((result) => setRegions(result.items))
      .catch((error) => messageApi.error(error instanceof ApiError ? error.message : '区域选项加载失败。'))
  }, [messageApi])

  useEffect(() => {
    if (!canEditDiscounts) return
    getRegionDealerDiscounts()
      .then((result) => setDiscounts({ value: result.value, version: result.version }))
      .catch((error) => messageApi.error(error instanceof ApiError ? error.message : '进货折扣加载失败。'))
  }, [canEditDiscounts, messageApi])

  const provinceOptions = useMemo(
    () => uniqueValues(regions.map((region) => region.province)).map((value) => ({ value, label: value })),
    [regions],
  )

  const openScopes = (agent: RegionAgentItem) => {
    setScopeTarget(agent)
    scopeForm.setFieldsValue({
      assignments: agent.assignments.map(({ level, province, city, district }) => ({
        level,
        province,
        city: city ?? undefined,
        district: district ?? undefined,
      })),
      reason: '调整省市区经销商负责范围',
      current_password: '',
      mfa_code: '',
    })
  }

  const createAgent = async (values: CreateForm) => {
    setSaving(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code || undefined)
      await createManagedAdmin({
        account: values.account,
        display_name: values.display_name,
        email: values.email,
        password: values.password,
        role_codes: ['region_agent'],
      })
      messageApi.success('省市区经销商账号已创建，请在列表中配置负责区域。')
      setCreating(false)
      createForm.resetFields()
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '省市区经销商账号创建失败。')
    } finally {
      setSaving(false)
    }
  }

  const saveScopes = async (values: ScopeForm) => {
    if (!scopeTarget) return
    setSaving(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code || undefined)
      await updateRegionAgentAssignments(scopeTarget.id, {
        assignments: (values.assignments ?? []).map((assignment) => ({
          level: assignment.level,
          province: assignment.province ?? '',
          city: assignment.level === 'province' ? null : (assignment.city ?? null),
          district: assignment.level === 'district' ? (assignment.district ?? null) : null,
        })),
        reason: values.reason,
      })
      messageApi.success('省市区经销商负责范围已更新。')
      setScopeTarget(null)
      scopeForm.resetFields()
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '负责区域保存失败。')
    } finally {
      setSaving(false)
    }
  }

  const saveDiscounts = async (values: DiscountForm) => {
    setSaving(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code || undefined)
      const result = await updateRegionDealerDiscounts({
        province_bps: Math.round(values.province * 100),
        city_bps: Math.round(values.city * 100),
        district_bps: Math.round(values.district * 100),
        reason: values.reason,
      })
      setDiscounts({ value: result.value, version: result.version })
      setEditingDiscounts(false)
      discountForm.resetFields()
      messageApi.success('经销商进货折扣已发布，仅影响新进货单。')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '进货折扣保存失败。')
    } finally {
      setSaving(false)
    }
  }

  return <>
    {contextHolder}
    <div className="page-heading">
      <div>
        <Typography.Text className="eyebrow">REGIONAL OPERATIONS</Typography.Text>
        <Typography.Title level={2}>省市区经销商</Typography.Title>
        <Typography.Paragraph type="secondary">按省、市、区县管理区域内学校，与按单校分配的校园代理完全独立。</Typography.Paragraph>
      </div>
      <Button type="primary" icon={<PlusOutlined />} onClick={() => { setCreating(true); createForm.resetFields() }}>新增省市区经销商</Button>
    </div>

    {canEditDiscounts && <Card
      variant="borderless"
      title="经销商进货折扣"
      extra={<Button onClick={() => {
        if (!discounts) return
        discountForm.setFieldsValue({
          province: discounts.value.province_bps / 100,
          city: discounts.value.city_bps / 100,
          district: discounts.value.district_bps / 100,
          reason: '调整省市区经销商进货折扣',
          current_password: '',
          mfa_code: '',
        })
        setEditingDiscounts(true)
      }}>编辑折扣</Button>}
      style={{ marginBottom: 16 }}
    >
      <Space size="large" wrap>
        <Statistic title="省级经销商" value={(discounts?.value.province_bps ?? 9000) / 1000} precision={2} suffix="折" />
        <Statistic title="市级经销商" value={(discounts?.value.city_bps ?? 9300) / 1000} precision={2} suffix="折" />
        <Statistic title="区县级经销商" value={(discounts?.value.district_bps ?? 9500) / 1000} precision={2} suffix="折" />
        <Typography.Text type="secondary">配置版本：{discounts?.version ?? '默认值'}；折扣改动不影响已创建进货单。</Typography.Text>
      </Space>
    </Card>}

    <Alert
      showIcon
      type="info"
      title="区域范围由学校的省市区资料自动匹配"
      description="省级覆盖全省学校，市级覆盖全市学校，区县级仅覆盖指定区县。省市区经销商不具备校园代理交流板身份，也不会写入校园代理的学校绑定关系。"
      style={{ marginBottom: 16 }}
    />

    <div className="campus-agent-stat-grid">
      <Card variant="borderless"><Statistic title="省市区经销商" value={data?.summary.total ?? 0} suffix="人" /></Card>
      <Card variant="borderless"><Statistic title="正常账号" value={data?.summary.active ?? 0} suffix="人" /></Card>
      <Card variant="borderless"><Statistic title="待分配区域" value={data?.summary.unassigned ?? 0} suffix="人" /></Card>
      <Card variant="borderless"><Statistic title="省级经销商" value={data?.summary.province_agents ?? 0} suffix="人" /></Card>
      <Card variant="borderless"><Statistic title="市级经销商" value={data?.summary.city_agents ?? 0} suffix="人" /></Card>
      <Card variant="borderless"><Statistic title="区县级经销商" value={data?.summary.district_agents ?? 0} suffix="人" /></Card>
    </div>

    <Card variant="borderless" className="campus-filter-card">
      <div className="campus-filter-bar">
        <Input.Search
          allowClear
          value={keyword}
          onChange={(event) => setKeyword(event.target.value)}
          onSearch={(value) => setFilters((current) => ({ ...current, keyword: value.trim(), page: 1 }))}
          placeholder="经销商姓名 / 账号 / 邮箱"
          style={{ width: 280 }}
        />
        <Select allowClear placeholder="经销商层级" value={filters.level || undefined} onChange={(value) => setFilters((current) => ({ ...current, level: value ?? '', page: 1 }))} options={Object.entries(levelLabels).map(([value, label]) => ({ value, label }))} style={{ width: 135 }} />
        <Select allowClear placeholder="账号状态" value={filters.status || undefined} onChange={(value) => setFilters((current) => ({ ...current, status: value ?? '', page: 1 }))} options={[{ value: 'active', label: '正常' }, { value: 'disabled', label: '已停用' }]} style={{ width: 125 }} />
        <Select allowClear placeholder="分配状态" value={filters.assignment || undefined} onChange={(value) => setFilters((current) => ({ ...current, assignment: value ?? '', page: 1 }))} options={[{ value: 'assigned', label: '已分配区域' }, { value: 'unassigned', label: '未分配区域' }]} style={{ width: 135 }} />
        <Button onClick={() => { setKeyword(''); setFilters(initialFilters) }}>重置</Button>
      </div>
    </Card>

    <Card variant="borderless" className="campus-table-card">
      <Table
        rowKey="id"
        loading={loading}
        dataSource={data?.items ?? []}
        scroll={{ x: 1180 }}
        pagination={{
          current: data?.pagination.page ?? 1,
          pageSize: data?.pagination.page_size ?? 20,
          total: data?.pagination.total ?? 0,
          showTotal: (total) => `共 ${total} 名省市区经销商`,
          onChange: (page, pageSize) => setFilters((current) => ({ ...current, page, page_size: pageSize })),
        }}
        columns={[
          { title: '经销商账号', width: 220, render: (_, row) => <><Typography.Text strong>{row.display_name}</Typography.Text><span className="table-subline">{row.account}</span><span className="table-subline">{row.email ?? '未填写邮箱'}</span></> },
          { title: '经销商层级', width: 130, render: (_, row) => row.assignments.length ? <Space wrap>{Array.from(new Set(row.assignments.map((item) => item.level))).map((level) => <Tag key={level} color={levelColors[level]}>{levelLabels[level]}</Tag>)}</Space> : <Tag color="warning">待分配</Tag> },
          { title: '负责区域', width: 350, render: (_, row) => row.assignments.length ? <Space wrap>{row.assignments.slice(0, 4).map((item) => <Tag key={`${item.level}:${item.label}`} icon={<EnvironmentOutlined />}>{item.label}</Tag>)}{row.assignments.length > 4 && <Tag>另 {row.assignments.length - 4} 个</Tag>}</Space> : <Typography.Text type="secondary">尚未配置负责区域</Typography.Text> },
          { title: '运营覆盖', width: 130, render: (_, row) => <><span>{row.campuses_count} 所学校</span><span className="table-subline">{row.covered_users_count} 名用户</span></> },
          { title: '账号状态', width: 100, render: (_, row) => <Tag color={row.status === 'active' ? 'success' : 'error'}>{row.status === 'active' ? '正常' : '已停用'}</Tag> },
          { title: '最近登录', width: 165, render: (_, row) => formatTime(row.last_login_at) },
          { title: '操作', fixed: 'right', width: canManageStorage ? 210 : 110, render: (_, row) => <Space size={4}>
            <Button size="small" type="primary" ghost disabled={row.status !== 'active'} onClick={() => openScopes(row)}>配置区域</Button>
            {canManageStorage && <Button size="small" disabled={row.status !== 'active'} onClick={() => setStorageTarget(row)}>COS 存储</Button>}
          </Space> },
        ]}
      />
    </Card>

    <Modal title="编辑经销商进货折扣" open={editingDiscounts} onCancel={() => setEditingDiscounts(false)} onOk={() => discountForm.submit()} confirmLoading={saving} okText="验证并发布" width={620} destroyOnHidden>
      <Alert showIcon type="warning" title="折扣按零售价的百分比计算，例如 9 折填写 9；发布后仅影响新进货单。" style={{ marginBottom: 16 }} />
      <Form form={discountForm} layout="vertical" onFinish={saveDiscounts}>
        <div className="campus-form-grid">
          <Form.Item name="province" label="省级进货折扣（折）" rules={[{ required: true }]}><InputNumber min={0.01} max={10} step={0.01} precision={2} style={{ width: '100%' }} /></Form.Item>
          <Form.Item name="city" label="市级进货折扣（折）" rules={[{ required: true }]}><InputNumber min={0.01} max={10} step={0.01} precision={2} style={{ width: '100%' }} /></Form.Item>
          <Form.Item name="district" label="区县级进货折扣（折）" rules={[{ required: true }]}><InputNumber min={0.01} max={10} step={0.01} precision={2} style={{ width: '100%' }} /></Form.Item>
        </div>
        <Form.Item name="reason" label="调整原因" rules={[{ required: true, min: 4 }]}><Input.TextArea rows={2} /></Form.Item>
        <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true }]}><Input.Password autoComplete="current-password" /></Form.Item>
        {admin?.requires_mfa && <Form.Item name="mfa_code" label="动态验证码或恢复码" rules={[{ required: true }]}><Input autoComplete="one-time-code" /></Form.Item>}
      </Form>
    </Modal>

    <Modal title="新增省市区经销商账号" open={creating} onCancel={() => setCreating(false)} onOk={() => createForm.submit()} confirmLoading={saving} okText="验证并创建" width={620} destroyOnHidden>
      <Alert showIcon type="warning" title="账号只授予独立的“省市区经销商”角色，创建后必须配置省、市或区县负责范围才能进入业务页面。" style={{ marginBottom: 16 }} />
      <Form form={createForm} layout="vertical" onFinish={createAgent}>
        <div className="campus-form-grid">
          <Form.Item name="account" label="登录账号" rules={[{ required: true, min: 3, pattern: /^[a-zA-Z0-9._-]+$/ }]}><Input autoComplete="off" /></Form.Item>
          <Form.Item name="display_name" label="经销商姓名" rules={[{ required: true }]}><Input /></Form.Item>
        </div>
        <Form.Item name="email" label="邮箱"><Input type="email" /></Form.Item>
        <Form.Item name="password" label="初始密码" rules={[{ required: true, min: 12, message: '初始密码至少 12 位' }]}><Input.Password autoComplete="new-password" /></Form.Item>
        <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true }]}><Input.Password autoComplete="current-password" /></Form.Item>
        {admin?.requires_mfa && <Form.Item name="mfa_code" label="动态验证码或恢复码" rules={[{ required: true }]}><Input autoComplete="one-time-code" /></Form.Item>}
      </Form>
    </Modal>

    <Modal title={`配置负责区域${scopeTarget ? ` · ${scopeTarget.display_name}` : ''}`} open={Boolean(scopeTarget)} onCancel={() => setScopeTarget(null)} onOk={() => scopeForm.submit()} confirmLoading={saving} okText="验证并保存" width={900} destroyOnHidden>
      <Alert showIcon type="info" title="一个账号可负责多个区域；省级、市级和区县级可组合配置，覆盖学校自动取并集。移除全部区域后账号将无法访问业务数据。" style={{ marginBottom: 16 }} />
      <Form form={scopeForm} layout="vertical" onFinish={saveScopes}>
        <Form.List name="assignments">
          {(fields, { add, remove }) => <>
            {fields.map(({ key, name, ...field }) => {
              const current = watchedAssignments[name]
              const level = current?.level ?? 'province'
              const cities = uniqueValues(regions.filter((region) => region.province === current?.province).map((region) => region.city))
              const districts = uniqueValues(regions.filter((region) => region.province === current?.province && region.city === current?.city).map((region) => region.district))
              return <Card key={key} size="small" style={{ marginBottom: 12 }} variant="outlined">
                <Space align="baseline" wrap>
                  <Form.Item {...field} name={[name, 'level']} label="经销商层级" rules={[{ required: true, message: '请选择层级' }]} style={{ width: 150 }}>
                    <Select options={Object.entries(levelLabels).map(([value, label]) => ({ value, label }))} onChange={() => {
                      scopeForm.setFieldValue(['assignments', name, 'city'], undefined)
                      scopeForm.setFieldValue(['assignments', name, 'district'], undefined)
                    }} />
                  </Form.Item>
                  <Form.Item {...field} name={[name, 'province']} label="省份" rules={[{ required: true, message: '请选择省份' }]} style={{ width: 190 }}>
                    <Select showSearch options={provinceOptions} placeholder="选择省份" onChange={() => {
                      scopeForm.setFieldValue(['assignments', name, 'city'], undefined)
                      scopeForm.setFieldValue(['assignments', name, 'district'], undefined)
                    }} />
                  </Form.Item>
                  {level !== 'province' && <Form.Item {...field} name={[name, 'city']} label="城市" rules={[{ required: true, message: '请选择城市' }]} style={{ width: 190 }}>
                    <Select showSearch options={cities.map((value) => ({ value, label: value }))} placeholder="选择城市" onChange={() => scopeForm.setFieldValue(['assignments', name, 'district'], undefined)} />
                  </Form.Item>}
                  {level === 'district' && <Form.Item {...field} name={[name, 'district']} label="区 / 县" rules={[{ required: true, message: '请选择区县' }]} style={{ width: 190 }}>
                    <Select showSearch options={districts.map((value) => ({ value, label: value }))} placeholder="选择区县" />
                  </Form.Item>}
                  <Button type="text" danger aria-label="删除负责区域" icon={<MinusCircleOutlined />} onClick={() => remove(name)} />
                </Space>
              </Card>
            })}
            <Button block type="dashed" icon={<PlusOutlined />} onClick={() => add({ level: 'province' })}>添加负责区域</Button>
          </>}
        </Form.List>
        <Form.Item name="reason" label="调整原因" rules={[{ required: true, min: 4 }]} style={{ marginTop: 16 }}><Input.TextArea rows={2} /></Form.Item>
        <div className="campus-form-grid">
          <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true }]}><Input.Password autoComplete="current-password" /></Form.Item>
          {admin?.requires_mfa && <Form.Item name="mfa_code" label="动态验证码或恢复码" rules={[{ required: true }]}><Input autoComplete="one-time-code" /></Form.Item>}
        </div>
      </Form>
    </Modal>

    <AgentStorageModal
      scope="region"
      agent={storageTarget}
      requiresMfa={Boolean(admin?.requires_mfa)}
      onClose={() => setStorageTarget(null)}
    />
  </>
}
