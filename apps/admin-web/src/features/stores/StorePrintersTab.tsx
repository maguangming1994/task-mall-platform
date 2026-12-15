import { DeleteOutlined, EditOutlined, PlusOutlined, ReloadOutlined } from '@ant-design/icons'
import {
  Alert,
  Button,
  Divider,
  Form,
  Input,
  Modal,
  Popconfirm,
  Select,
  Space,
  Switch,
  Table,
  Tag,
  Typography,
} from 'antd'
import type { ColumnsType } from 'antd/es/table'
import type { MessageInstance } from 'antd/es/message/interface'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  createAdminStorePrinter,
  deleteAdminStorePrinter,
  listAdminStorePrintJobs,
  listAdminStorePrinters,
  listAdminStores,
  previewAdminStorePrinter,
  reprintAdminStorePrintJob,
  testAdminStorePrinter,
  revealAdminStorePrinterSecret,
  updateAdminStorePrinter,
  type AdminStore,
  type AdminStorePrintJob,
  type AdminStorePrinter,
  type AdminStorePrinterList,
} from '../../api/admin'
import { printerVendorFields } from '../../constants/printerVendors'
import { PRINTER_SECRET_FIELDS, SecretRevealButton } from '../settings/SecretRevealButton'

const timeText = (value?: string | null) =>
  value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

const printStatusMeta: Record<string, { label: string; color: string }> = {
  pending: { label: '打印中', color: 'processing' },
  printed: { label: '已打印', color: 'success' },
  failed: { label: '打印失败', color: 'error' },
}

interface PrinterFormValues {
  name: string
  vendor: AdminStorePrinter['vendor']
  sn: string
  username?: string | null
  secret?: string | null
  paper_width?: number
  template?: string | null
  status?: AdminStorePrinter['status']
  is_default?: boolean
}

export function StorePrintersTab({ messageApi, canManage }: { messageApi: MessageInstance; canManage: boolean }) {
  const [form] = Form.useForm<PrinterFormValues>()
  const selectedVendor = Form.useWatch('vendor', form)
  const vendorFields = printerVendorFields(selectedVendor)
  const [stores, setStores] = useState<AdminStore[]>([])
  const [storeId, setStoreId] = useState('')
  const [data, setData] = useState<AdminStorePrinterList | null>(null)
  const [loading, setLoading] = useState(false)
  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<AdminStorePrinter | null>(null)
  const [saving, setSaving] = useState(false)
  const [testingId, setTestingId] = useState<string | null>(null)
  const [previewOpen, setPreviewOpen] = useState(false)
  const [previewContent, setPreviewContent] = useState('')
  const [previewing, setPreviewing] = useState(false)
  const [jobs, setJobs] = useState<AdminStorePrintJob[]>([])
  const [jobsLoading, setJobsLoading] = useState(false)
  const [jobStatus, setJobStatus] = useState('')
  const [jobKeywordInput, setJobKeywordInput] = useState('')
  const [jobKeyword, setJobKeyword] = useState('')
  const [jobDetail, setJobDetail] = useState<AdminStorePrintJob | null>(null)
  const [reprintingId, setReprintingId] = useState<string | null>(null)

  useEffect(() => {
    listAdminStores({ page: 1, page_size: 100 })
      .then((result) => {
        setStores(result.items)
        setStoreId((current) => current || result.items[0]?.id || '')
      })
      .catch(() => setStores([]))
  }, [])

  const loadPrinters = useCallback(async () => {
    if (!storeId) {
      setData(null)
      return
    }
    setLoading(true)
    try {
      setData(await listAdminStorePrinters({ store_id: storeId }))
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '小票机加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi, storeId])

  const loadJobs = useCallback(async () => {
    setJobsLoading(true)
    try {
      const result = await listAdminStorePrintJobs({
        store_id: storeId || undefined,
        order_no: jobKeyword || undefined,
        status: jobStatus || undefined,
        page: 1,
        page_size: 30,
      })
      setJobs(result.items)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '打印记录加载失败。')
    } finally {
      setJobsLoading(false)
    }
  }, [jobKeyword, jobStatus, messageApi, storeId])

  useEffect(() => { void loadPrinters() }, [loadPrinters])
  useEffect(() => { void loadJobs() }, [loadJobs])

  const openCreate = () => {
    setEditing(null)
    form.setFieldsValue({
      name: '',
      vendor: 'feie',
      sn: '',
      username: '',
      secret: '',
      paper_width: 58,
      template: data?.default_template ?? '',
      status: 'enabled',
      is_default: (data?.items.length ?? 0) === 0,
    })
    setModalOpen(true)
  }

  const openEdit = (printer: AdminStorePrinter) => {
    setEditing(printer)
    form.setFieldsValue({
      name: printer.name,
      vendor: printer.vendor,
      sn: printer.sn,
      username: printer.username,
      secret: '',
      paper_width: printer.paper_width,
      template: printer.template ?? data?.default_template ?? '',
      status: printer.status,
      is_default: printer.is_default,
    })
    setModalOpen(true)
  }

  const submit = async () => {
    if (!storeId) {
      messageApi.warning('请先选择门店。')
      return
    }
    const values = await form.validateFields()
    setSaving(true)
    try {
      if (editing) {
        await updateAdminStorePrinter(editing.id, values)
        messageApi.success('小票机已保存。')
      } else {
        await createAdminStorePrinter({ ...values, store_id: storeId })
        messageApi.success('小票机已创建。')
      }
      setModalOpen(false)
      await loadPrinters()
      await loadJobs()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '保存失败。')
    } finally {
      setSaving(false)
    }
  }

  const remove = async (printer: AdminStorePrinter) => {
    try {
      await deleteAdminStorePrinter(printer.id)
      messageApi.success('小票机已删除。')
      await loadPrinters()
      await loadJobs()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '删除失败。')
    }
  }

  const test = async (printer: AdminStorePrinter) => {
    setTestingId(printer.id)
    try {
      const result = await testAdminStorePrinter(printer.id)
      if (result.ok) {
        messageApi.success(result.message || '连接成功。')
      } else {
        messageApi.error(result.message || '连接失败。')
      }
      await loadPrinters()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '测试失败。')
    } finally {
      setTestingId(null)
    }
  }

  const preview = async () => {
    setPreviewing(true)
    try {
      const result = await previewAdminStorePrinter({
        template: form.getFieldValue('template'),
        paper_width: form.getFieldValue('paper_width'),
        store_id: storeId || undefined,
      })
      setPreviewContent(result.content)
      setPreviewOpen(true)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '预览失败。')
    } finally {
      setPreviewing(false)
    }
  }

  const reprint = async (job: AdminStorePrintJob) => {
    setReprintingId(job.id)
    try {
      await reprintAdminStorePrintJob(job.id)
      messageApi.success('小票已重打。')
      await loadJobs()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '重打失败。')
    } finally {
      setReprintingId(null)
    }
  }

  const printerColumns: ColumnsType<AdminStorePrinter> = [
    { title: '名称', dataIndex: 'name', render: (value: string, printer) => <span>{value}{printer.is_default ? <Tag color="blue" style={{ marginLeft: 6 }}>默认</Tag> : null}</span> },
    { title: '厂商', width: 100, render: (_, printer) => printer.vendor_label },
    { title: 'SN', dataIndex: 'sn', width: 160 },
    { title: '纸宽', width: 80, render: (_, printer) => `${printer.paper_width}mm` },
    { title: '密钥', width: 90, render: (_, printer) => printer.secret_configured ? <Tag color="green">已配置</Tag> : <Tag>未配置</Tag> },
    { title: '状态', width: 90, render: (_, printer) => printer.status === 'enabled' ? <Tag color="green">启用</Tag> : <Tag>停用</Tag> },
    { title: '最近测试', width: 170, render: (_, printer) => printer.last_test_at ? <span title={printer.last_test_message ?? ''}>{timeText(printer.last_test_at)}</span> : '—' },
    {
      title: '操作',
      width: 300,
      render: (_, printer) => (
        <Space size={6}>
          <SecretRevealButton loader={() => revealAdminStorePrinterSecret(printer.id)} fields={PRINTER_SECRET_FIELDS} label="查看密钥" />
          <Button size="small" loading={testingId === printer.id} onClick={() => void test(printer)} disabled={!canManage}>测试</Button>
          <Button size="small" icon={<EditOutlined />} onClick={() => openEdit(printer)} disabled={!canManage}>编辑</Button>
          <Popconfirm title="删除这台小票机？" onConfirm={() => void remove(printer)} disabled={!canManage}>
            <Button size="small" danger icon={<DeleteOutlined />} disabled={!canManage}>删除</Button>
          </Popconfirm>
        </Space>
      ),
    },
  ]

  const jobColumns: ColumnsType<AdminStorePrintJob> = [
    { title: '时间', width: 170, render: (_, job) => timeText(job.created_at) },
    { title: '订单号', width: 180, render: (_, job) => job.order_no || '—' },
    { title: '打印机', width: 140, render: (_, job) => job.printer?.name || '—' },
    { title: '来源', width: 80, render: (_, job) => job.source === 'manual' ? '手动' : '自动' },
    { title: '状态', width: 100, render: (_, job) => { const meta = printStatusMeta[job.status] ?? { label: job.status, color: 'default' }; return <Tag color={meta.color}>{meta.label}</Tag> } },
    { title: '次数', width: 70, dataIndex: 'attempts' },
    { title: '错误', render: (_, job) => job.error_message ? <Typography.Text type="danger" ellipsis={{ tooltip: job.error_message }} style={{ maxWidth: 220 }}>{job.error_message}</Typography.Text> : '—' },
    {
      title: '操作',
      width: 150,
      render: (_, job) => (
        <Space size={6}>
          <Button size="small" onClick={() => setJobDetail(job)}>查看</Button>
          <Button size="small" loading={reprintingId === job.id} onClick={() => void reprint(job)} disabled={!canManage}>重打</Button>
        </Space>
      ),
    },
  ]

  const activeStore = stores.find((store) => store.id === storeId)

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <div className="xq-card" style={{ padding: 16 }}>
        <Space wrap style={{ marginBottom: 12 }}>
          <Select
            value={storeId || undefined}
            placeholder="选择门店"
            style={{ minWidth: 240 }}
            showSearch
            optionFilterProp="label"
            onChange={(value) => setStoreId(value)}
            options={stores.map((store) => ({ value: store.id, label: store.name }))}
          />
          {activeStore ? <Tag color="blue">{activeStore.name}</Tag> : null}
          {canManage ? <Button type="primary" icon={<PlusOutlined />} onClick={openCreate} disabled={!storeId}>新增小票机</Button> : null}
          <Button icon={<ReloadOutlined />} onClick={() => { void loadPrinters(); void loadJobs() }}>刷新</Button>
        </Space>
        {stores.length === 0 ? <Alert type="warning" showIcon message="当前没有可管理的门店。" /> : null}
        <Table
          rowKey="id"
          size="middle"
          loading={loading}
          dataSource={data?.items ?? []}
          columns={printerColumns}
          pagination={false}
          locale={{ emptyText: '该门店还没有配置小票机' }}
        />
      </div>

      <div className="xq-card" style={{ padding: 16 }}>
        <Space wrap style={{ marginBottom: 12 }}>
          <Typography.Title level={5} style={{ margin: 0 }}>打印记录</Typography.Title>
          <Input
            placeholder="订单号"
            style={{ width: 200 }}
            value={jobKeywordInput}
            onChange={(event) => setJobKeywordInput(event.target.value)}
            onPressEnter={() => setJobKeyword(jobKeywordInput.trim())}
            allowClear
          />
          <Select
            value={jobStatus || 'all'}
            style={{ width: 130 }}
            onChange={(value) => setJobStatus(value === 'all' ? '' : value)}
            options={[
              { value: 'all', label: '全部状态' },
              { value: 'printed', label: '已打印' },
              { value: 'failed', label: '打印失败' },
              { value: 'pending', label: '打印中' },
            ]}
          />
          <Button onClick={() => setJobKeyword(jobKeywordInput.trim())}>查询</Button>
        </Space>
        <Table
          rowKey="id"
          size="small"
          loading={jobsLoading}
          dataSource={jobs}
          columns={jobColumns}
          pagination={false}
          locale={{ emptyText: '暂无打印记录' }}
        />
      </div>

      <Modal
        title={editing ? '编辑门店小票机' : '新增门店小票机'}
        open={modalOpen}
        onCancel={() => setModalOpen(false)}
        onOk={() => void submit()}
        confirmLoading={saving}
        width={720}
        forceRender
        destroyOnClose
      >
        <Form form={form} layout="vertical">
          <Space size={12} wrap>
            <Form.Item name="name" label="名称" rules={[{ required: true, message: '请输入名称' }]} style={{ width: 220 }}>
              <Input placeholder="如：前台小票机" />
            </Form.Item>
            <Form.Item name="vendor" label="厂商" rules={[{ required: true }]} style={{ width: 140 }}>
              <Select options={(data?.vendors ?? []).map((vendor) => ({ value: vendor.code, label: vendor.ready ? vendor.label : `${vendor.label}（待接入）`, disabled: !vendor.ready }))} />
            </Form.Item>
            <Form.Item name="paper_width" label="纸宽" style={{ width: 120 }}>
              <Select options={[{ value: 58, label: '58mm' }, { value: 80, label: '80mm' }]} />
            </Form.Item>
            <Form.Item name="status" label="状态" style={{ width: 120 }}>
              <Select options={[{ value: 'enabled', label: '启用' }, { value: 'disabled', label: '停用' }]} />
            </Form.Item>
            <Form.Item name="is_default" label="默认机" valuePropName="checked" style={{ width: 100 }}>
              <Switch />
            </Form.Item>
          </Space>
          <Alert type="info" showIcon message={vendorFields.tip} style={{ marginBottom: 12 }} />
          <Space size={12} wrap>
            <Form.Item name="sn" label={vendorFields.snLabel} rules={[{ required: true, message: '请输入 SN' }]} style={{ width: 280 }}>
              <Input placeholder={vendorFields.snPlaceholder} />
            </Form.Item>
            <Form.Item name="username" label={vendorFields.accountLabel} rules={[{ required: true, message: `请输入${vendorFields.label}账号` }]} style={{ width: 220 }}>
              <Input placeholder={vendorFields.accountPlaceholder} />
            </Form.Item>
            <Form.Item
              name="secret"
              label={editing ? `${vendorFields.secretLabel}（留空不修改）` : vendorFields.secretLabel}
              rules={editing ? [] : [{ required: true, message: `请输入${vendorFields.label}密钥` }]}
              style={{ width: 260 }}
            >
              <Input.Password placeholder={editing && editing.secret_configured ? '已配置，留空保持' : vendorFields.secretPlaceholder} />
            </Form.Item>
          </Space>
          <Divider plain>小票模板</Divider>
          <Space wrap size={[6, 6]} style={{ marginBottom: 8 }}>
            {(data?.variables ?? []).map((variable) => (
              <Button key={variable.key} size="small" onClick={() => {
                const current = (form.getFieldValue('template') as string | undefined) ?? ''
                form.setFieldValue('template', `${current}${variable.key}`)
              }}>{variable.label}</Button>
            ))}
            <Button size="small" loading={previewing} onClick={() => void preview()}>预览</Button>
            <Button size="small" onClick={() => form.setFieldValue('template', data?.default_template ?? '')}>恢复默认</Button>
          </Space>
          <Form.Item name="template" rules={[{ required: true, message: '请输入小票模板' }]}>
            <Input.TextArea rows={10} placeholder="支持 ${store_name}、${order_no}、${items_text} 等变量" />
          </Form.Item>
        </Form>
      </Modal>

      <Modal title="小票预览" open={previewOpen} onCancel={() => setPreviewOpen(false)} footer={null} width={520}>
        <pre style={{ whiteSpace: 'pre-wrap', fontFamily: 'monospace', background: '#fafafa', padding: 12, borderRadius: 6 }}>{previewContent}</pre>
      </Modal>

      <Modal title={jobDetail ? `打印内容 · ${jobDetail.order_no || jobDetail.id}` : '打印内容'} open={jobDetail !== null} onCancel={() => setJobDetail(null)} footer={null} width={560}>
        <pre style={{ whiteSpace: 'pre-wrap', fontFamily: 'monospace', background: '#fafafa', padding: 12, borderRadius: 6 }}>{jobDetail?.content ?? ''}</pre>
      </Modal>
    </Space>
  )
}
