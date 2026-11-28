import { ApartmentOutlined, DownloadOutlined, PlusOutlined, UploadOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Form, Input, InputNumber, Modal, Popconfirm, Select, Space, Switch, Table, Tag, Typography, Upload, message } from 'antd'
import { useCallback, useEffect, useMemo, useState } from 'react'
import { ApiError, getAdminCampusScope, listManagedCampuses, setAdminCampusScope, type ManagedCampus } from '../../api/admin'
import {
  batchCreateCampusAddressNodes,
  commitCampusAddressFees,
  createCampusAddressNode,
  downloadCampusAddressFeeTemplate,
  getCampusAddressOverview,
  previewCampusAddressFees,
  saveCampusAddressSettings,
  updateCampusAddressNode,
  type CampusAddressFeePreview,
  type CampusAddressNode,
  type CampusAddressOverview,
  type CampusAddressSettings,
} from '../../api/campusAddress'
import { PageHead, StatCard } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'

type NodeForm = {
  name: string
  parent_id?: string | null
  delivery_fee?: number | null
  runner_fee?: number | null
  status: 'active' | 'disabled'
  sort_order: number
}
type BatchForm = { parent_id?: string | null; names: string; delivery_fee?: number | null; runner_fee?: number | null }

const defaults: CampusAddressSettings = { address_mode: 'default', delivery_fee_mode: 'default', runner_fee_mode: 'default' }
const cents = (value?: number | null) => value === null || value === undefined ? null : Math.round(value * 100)
const money = (value: number | null) => value === null ? '未设置' : `¥${(value / 100).toFixed(2)}`

export function CampusAddressesPage() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const [campuses, setCampuses] = useState<ManagedCampus[]>([])
  const [campusId, setCampusId] = useState<string>(() => getAdminCampusScope() ?? admin?.campuses.find((item) => item.is_primary)?.id ?? admin?.campuses[0]?.id ?? '')
  const [overview, setOverview] = useState<CampusAddressOverview | null>(null)
  const [settings, setSettings] = useState<CampusAddressSettings>(defaults)
  const [loading, setLoading] = useState(false)
  const [savingSettings, setSavingSettings] = useState(false)
  const [nodeOpen, setNodeOpen] = useState(false)
  const [editingNode, setEditingNode] = useState<CampusAddressNode | null>(null)
  const [nodeSaving, setNodeSaving] = useState(false)
  const [batchOpen, setBatchOpen] = useState(false)
  const [batchSaving, setBatchSaving] = useState(false)
  const [importOpen, setImportOpen] = useState(false)
  const [file, setFile] = useState<File | null>(null)
  const [preview, setPreview] = useState<CampusAddressFeePreview | null>(null)
  const [importing, setImporting] = useState(false)
  const [nodeForm] = Form.useForm<NodeForm>()
  const [batchForm] = Form.useForm<BatchForm>()
  const scoped = Boolean(admin && !admin.roles.includes('super_admin') && (admin.roles.includes('campus_agent') || admin.roles.includes('region_agent')))

  useEffect(() => {
    void listManagedCampuses({ page: 1, page_size: 100 }).then((result) => {
      setCampuses(result.items)
      if (!campusId && result.items[0]) setCampusId(result.items[0].id)
    }).catch((error) => messageApi.error(error instanceof ApiError ? error.message : '校区列表加载失败。'))
  }, []) // eslint-disable-line react-hooks/exhaustive-deps

  const load = useCallback(async () => {
    if (!campusId) return
    setLoading(true)
    try {
      const result = await getCampusAddressOverview(campusId)
      setOverview(result)
      setSettings(result.settings)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '特定地址配置加载失败。')
    } finally {
      setLoading(false)
    }
  }, [campusId, messageApi])

  useEffect(() => { void load() }, [load])

  const rootNodes = useMemo(() => overview?.nodes ?? [], [overview])
  const nodeCount = useMemo(() => rootNodes.reduce((sum, node) => sum + 1 + (node.children?.length ?? 0), 0), [rootNodes])
  const specificCount = Object.values(settings).filter((value) => value === 'specific').length

  const selectCampus = (value: string) => {
    setCampusId(value)
    setOverview(null)
    setPreview(null)
    if (scoped) setAdminCampusScope(value)
  }

  const saveSettings = async () => {
    setSavingSettings(true)
    try {
      await saveCampusAddressSettings(campusId, settings)
      messageApi.success('模式配置已保存。')
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '保存失败。')
    } finally {
      setSavingSettings(false)
    }
  }

  const openCreate = (parentId?: string) => {
    setEditingNode(null)
    nodeForm.setFieldsValue({ name: '', parent_id: parentId ?? null, delivery_fee: null, runner_fee: null, status: 'active', sort_order: 0 })
    setNodeOpen(true)
  }
  const openEdit = (node: CampusAddressNode) => {
    setEditingNode(node)
    nodeForm.setFieldsValue({
      name: node.name, parent_id: node.parent_id,
      delivery_fee: node.delivery_fee_cents === null ? null : node.delivery_fee_cents / 100,
      runner_fee: node.runner_fee_cents === null ? null : node.runner_fee_cents / 100,
      status: node.status, sort_order: node.sort_order,
    })
    setNodeOpen(true)
  }
  const saveNode = async () => {
    const values = await nodeForm.validateFields()
    setNodeSaving(true)
    try {
      const input = {
        campus_id: campusId, name: values.name.trim(), parent_id: values.parent_id || null,
        delivery_fee_cents: cents(values.delivery_fee), runner_fee_cents: cents(values.runner_fee),
        status: values.status, sort_order: values.sort_order,
      }
      if (editingNode) await updateCampusAddressNode(editingNode.id, input)
      else await createCampusAddressNode(input)
      messageApi.success(editingNode ? '节点已更新。' : '节点已创建。')
      setNodeOpen(false)
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '节点保存失败。')
    } finally {
      setNodeSaving(false)
    }
  }
  const toggleNode = async (node: CampusAddressNode) => {
    try {
      await updateCampusAddressNode(node.id, {
        campus_id: campusId, name: node.name, parent_id: node.parent_id,
        delivery_fee_cents: node.delivery_fee_cents, runner_fee_cents: node.runner_fee_cents,
        status: node.status === 'active' ? 'disabled' : 'active', sort_order: node.sort_order,
      })
      messageApi.success(node.status === 'active' ? '节点已停用，历史订单快照不受影响。' : '节点已启用。')
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '状态更新失败。')
    }
  }

  const saveBatch = async () => {
    const values = await batchForm.validateFields()
    const names = values.names.split(/[\n,，]/).map((name) => name.trim()).filter(Boolean)
    if (!names.length) return
    setBatchSaving(true)
    try {
      const result = await batchCreateCampusAddressNodes({
        campus_id: campusId, parent_id: values.parent_id || null, names,
        delivery_fee_cents: cents(values.delivery_fee), runner_fee_cents: cents(values.runner_fee),
      })
      messageApi.success(`已新增 ${result.created_count} 个节点${result.skipped_names.length ? `，跳过 ${result.skipped_names.length} 个同名节点` : ''}。`)
      setBatchOpen(false)
      batchForm.resetFields()
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '批量新增失败。')
    } finally {
      setBatchSaving(false)
    }
  }

  const downloadTemplate = async () => {
    try {
      const blob = await downloadCampusAddressFeeTemplate(campusId)
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `${overview?.campus.name ?? '校区'}-地址费用模板.xlsx`
      anchor.click()
      URL.revokeObjectURL(url)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '模板下载失败。')
    }
  }
  const previewFees = async () => {
    if (!file) return
    setImporting(true)
    try {
      setPreview(await previewCampusAddressFees(campusId, file))
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '文件校验失败。')
    } finally {
      setImporting(false)
    }
  }
  const commitFees = async () => {
    if (!preview) return
    setImporting(true)
    try {
      const result = await commitCampusAddressFees(campusId, preview.preview_token)
      messageApi.success(`已更新 ${result.updated_count} 个节点的费用。`)
      setImportOpen(false)
      setPreview(null)
      setFile(null)
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '确认导入失败。')
    } finally {
      setImporting(false)
    }
  }

  const modeSelect = (key: keyof CampusAddressSettings, defaultLabel: string, specificLabel: string) => (
    <div>
      <Typography.Text strong>{key === 'address_mode' ? '收货地址' : key === 'delivery_fee_mode' ? '用户配送费' : '跑腿员跑腿费'}</Typography.Text>
      <Select
        style={{ width: '100%', marginTop: 8 }} value={settings[key]}
        onChange={(value) => setSettings((current) => ({ ...current, [key]: value }))}
        options={[{ value: 'default', label: defaultLabel }, { value: 'specific', label: specificLabel }]}
      />
    </div>
  )

  return <div className="xq-page">
    {contextHolder}
    <PageHead title="特定地址与费用" extra={<Select style={{ minWidth: 240 }} placeholder="选择校区" value={campusId || undefined} onChange={selectCampus} options={campuses.map((item) => ({ value: item.id, label: item.name }))} />} />
    <Alert type="info" showIcon message="校区作为第一级，下级可配置楼栋及点位；三项模式独立生效。被引用节点仅停用，历史订单继续使用下单时快照。" style={{ marginBottom: 16 }} />
    <div className="xq-stats" style={{ gridTemplateColumns: 'repeat(3, minmax(0, 1fr))', marginBottom: 16 }}>
      <StatCard title="地址节点" value={nodeCount} delta={`${rootNodes.length} 个楼栋`} />
      <StatCard title="特定模式" value={`${specificCount} / 3`} delta="地址、配送费、跑腿费独立配置" />
      <StatCard title="当前校区" value={overview?.campus.name ?? '—'} delta="所有配置按校区隔离" />
    </div>

    <Card title="模式配置" extra={<Button type="primary" loading={savingSettings} disabled={!campusId} onClick={() => void saveSettings()}>保存模式</Button>} style={{ marginBottom: 16 }}>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 16 }}>
        {modeSelect('address_mode', '默认地址（用户填写省市区与详细地址）', '特定地址（选择校区楼栋/点位）')}
        {modeSelect('delivery_fee_mode', '默认配送费（沿用原运费规则）', '特定配送费（替代原运费）')}
        {modeSelect('runner_fee_mode', '默认跑腿费（用户自行填写）', '特定跑腿费（按地址节点收取）')}
      </div>
    </Card>

    <Card title="地址节点与费用" extra={<Space wrap>
      <Button icon={<PlusOutlined />} disabled={!campusId} onClick={() => openCreate()}>新增楼栋</Button>
      <Button disabled={!campusId} onClick={() => setBatchOpen(true)}>批量新增</Button>
      <Button icon={<DownloadOutlined />} disabled={!campusId} onClick={() => void downloadTemplate()}>下载费用模板</Button>
      <Button type="primary" icon={<UploadOutlined />} disabled={!campusId} onClick={() => setImportOpen(true)}>批量导入费用</Button>
    </Space>}>
      <Table<CampusAddressNode>
        rowKey="id" loading={loading} dataSource={overview?.nodes ?? []} pagination={false}
        expandable={{ defaultExpandAllRows: true }}
        columns={[
          { title: '地址名称', dataIndex: 'name', render: (value: string, row) => <Space><ApartmentOutlined /><strong>{value}</strong><Tag>{row.level === 2 ? '楼栋' : '点位'}</Tag></Space> },
          { title: '完整路径', dataIndex: 'path', render: (value: string[]) => value.join(' / ') },
          { title: '用户配送费', dataIndex: 'delivery_fee_cents', width: 130, render: money },
          { title: '跑腿员跑腿费', dataIndex: 'runner_fee_cents', width: 140, render: money },
          { title: '状态', dataIndex: 'status', width: 90, render: (value: string) => value === 'active' ? <Tag color="green">启用</Tag> : <Tag>停用</Tag> },
          { title: '操作', width: 210, render: (_, row) => <Space>
            <Button type="link" size="small" onClick={() => openEdit(row)}>编辑</Button>
            {row.level === 2 && <Button type="link" size="small" onClick={() => openCreate(row.id)}>添加点位</Button>}
            <Popconfirm title={row.status === 'active' ? '确认停用该节点？' : '确认重新启用？'} onConfirm={() => void toggleNode(row)}><Button type="link" size="small" danger={row.status === 'active'}>{row.status === 'active' ? '停用' : '启用'}</Button></Popconfirm>
          </Space> },
        ]}
      />
    </Card>

    <Modal title={editingNode ? '编辑地址节点' : '新增地址节点'} open={nodeOpen} onCancel={() => setNodeOpen(false)} onOk={() => void saveNode()} confirmLoading={nodeSaving} destroyOnHidden>
      <Form<NodeForm> form={nodeForm} layout="vertical">
        <Form.Item name="parent_id" label="上级楼栋（留空表示新增楼栋）"><Select allowClear disabled={Boolean(editingNode)} options={rootNodes.map((node) => ({ value: node.id, label: node.name }))} /></Form.Item>
        <Form.Item name="name" label="名称" rules={[{ required: true, whitespace: true, message: '请输入名称。' }]}><Input maxLength={80} placeholder="如 1 栋、东门取件点" /></Form.Item>
        <Space size={16} style={{ display: 'flex' }}>
          <Form.Item name="delivery_fee" label="用户配送费（元）"><InputNumber min={0} max={10000} precision={2} style={{ width: 220 }} placeholder="留空表示未配置" /></Form.Item>
          <Form.Item name="runner_fee" label="跑腿员跑腿费（元）"><InputNumber min={0} max={10000} precision={2} style={{ width: 220 }} placeholder="0 元有效" /></Form.Item>
        </Space>
        <Form.Item name="sort_order" label="排序"><InputNumber min={-9999} max={9999} precision={0} /></Form.Item>
        <Form.Item name="status" label="启用状态" valuePropName="checked" getValueProps={(value) => ({ checked: value === 'active' })} getValueFromEvent={(checked) => checked ? 'active' : 'disabled'}><Switch checkedChildren="启用" unCheckedChildren="停用" /></Form.Item>
      </Form>
    </Modal>

    <Modal title="批量新增地址" open={batchOpen} onCancel={() => setBatchOpen(false)} onOk={() => void saveBatch()} confirmLoading={batchSaving} destroyOnHidden>
      <Form<BatchForm> form={batchForm} layout="vertical" initialValues={{ parent_id: null, delivery_fee: null, runner_fee: null }}>
        <Form.Item name="parent_id" label="上级楼栋（留空则批量新增楼栋）"><Select allowClear options={rootNodes.map((node) => ({ value: node.id, label: node.name }))} /></Form.Item>
        <Form.Item name="names" label="地址名称" rules={[{ required: true, message: '请输入地址名称。' }]} extra="每行一个，也支持逗号分隔；同层级同名节点自动跳过。"><Input.TextArea rows={8} placeholder={'1 栋\n2 栋\n3 栋'} /></Form.Item>
        <Space size={16}>
          <Form.Item name="delivery_fee" label="统一配送费（元）"><InputNumber min={0} max={10000} precision={2} placeholder="选填" /></Form.Item>
          <Form.Item name="runner_fee" label="统一跑腿费（元）"><InputNumber min={0} max={10000} precision={2} placeholder="选填" /></Form.Item>
        </Space>
      </Form>
    </Modal>

    <Modal title="批量导入地址费用" open={importOpen} width={1000} destroyOnHidden onCancel={() => { setImportOpen(false); setPreview(null); setFile(null) }} footer={[
      <Button key="cancel" onClick={() => { setImportOpen(false); setPreview(null); setFile(null) }}>取消</Button>,
      <Button key="preview" type="primary" loading={importing && !preview} disabled={!file} onClick={() => void previewFees()}>上传并预览</Button>,
      <Button key="commit" type="primary" loading={importing && Boolean(preview)} disabled={!preview || preview.error_count > 0} onClick={() => void commitFees()}>确认全量导入</Button>,
    ]}>
      <Alert type="warning" showIcon message="仅更新非空费用单元格；0 为有效金额。预览存在错误时不能导入，确认后按预览结果一次性更新。" style={{ marginBottom: 16 }} />
      <Upload accept=".xlsx" maxCount={1} beforeUpload={(value) => { setFile(value as File); setPreview(null); return false }} onRemove={() => { setFile(null); setPreview(null); return true }}>
        <Button icon={<UploadOutlined />}>选择 XLSX 文件</Button>
      </Upload>
      {preview && <div style={{ marginTop: 16 }}>
        <Alert type={preview.error_count ? 'error' : 'success'} showIcon message={`预览 ${preview.change_count} 行，错误 ${preview.error_count} 行`} style={{ marginBottom: 12 }} />
        <Table rowKey="row" size="small" pagination={{ pageSize: 8 }} dataSource={preview.rows} columns={[
          { title: '行号', dataIndex: 'row', width: 70 },
          { title: '地址', dataIndex: 'path', render: (value: string, row) => <>{value || row.node_name}{row.errors.length > 0 && <div style={{ color: '#dc2626' }}>{row.errors.join('；')}</div>}</> },
          { title: '配送费变化', width: 180, render: (_, row) => row.delivery_fee_cents === null ? '不修改' : `${money(row.old_delivery_fee_cents)} → ${money(row.delivery_fee_cents)}` },
          { title: '跑腿费变化', width: 180, render: (_, row) => row.runner_fee_cents === null ? '不修改' : `${money(row.old_runner_fee_cents)} → ${money(row.runner_fee_cents)}` },
        ]} />
      </div>}
    </Modal>
  </div>
}
