import { DownloadOutlined, InboxOutlined, PlusOutlined, ReloadOutlined } from '@ant-design/icons'
import {
  Alert,
  Button,
  Descriptions,
  Drawer,
  Input,
  Modal,
  Popconfirm,
  Select,
  Space,
  Statistic,
  Switch,
  Table,
  Tabs,
  Tag,
  Typography,
  Upload,
  message,
} from 'antd'
import type { UploadFile, UploadProps } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { ApiError } from '../../api/admin'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { useRobotRecentVerification } from '../robot/useRobotRecentVerification'

export interface CardKeyPagination {
  page: number
  page_size: number
  total: number
  last_page: number
}

export interface CardKeyPoolRow {
  sku_id: string
  sku_name: string
  product_name: string | null
  status: string
  available_count: number
  sold_count: number
  voided_count?: number
  total_count: number
  last_imported_at: string | null
}

export interface CardKeyField {
  field_key: string
  field_label: string
  is_sensitive: boolean
  include_in_copy_all: boolean
}

export interface CardKeyBatch {
  id: string
  batch_no: string
  source_type: string
  source_name: string | null
  total_count: number
  available_count: number
  sold_count: number
  voided_count: number
  status: string
  imported_by_name: string | null
  revoked_at: string | null
  note: string | null
  created_at: string | null
}

export interface CardKeyItemRow {
  id: string
  masked_preview: string
  status: string
  order_id?: number | null
  sold_at?: string | null
  voided_at?: string | null
  void_reason?: string | null
  created_at: string | null
}

export interface CardKeyDetail {
  sku: { sku_id: string; sku_name: string; copy_template: string | null; delivery_note: string | null }
  stock: {
    available_count: number
    sold_count: number
    voided_count: number
    total_count: number
    last_imported_at: string | null
  } | null
  fields: CardKeyField[]
  batches: CardKeyBatch[]
}

export interface CardKeyImportResult {
  imported: number
  duplicates: number
  invalid: number
}

export interface CardKeyAdapter {
  list(keyword: string): Promise<{ items: CardKeyPoolRow[] }>
  detail(skuId: string): Promise<CardKeyDetail>
  importFile(skuId: string, file: File, note?: string): Promise<CardKeyImportResult>
  importText(skuId: string, text: string, note?: string): Promise<CardKeyImportResult>
  downloadTemplate?(skuId: string): Promise<Blob>
  items(skuId: string, filters: { status?: string; page: number; page_size: number }): Promise<{ items: CardKeyItemRow[]; pagination: CardKeyPagination }>
  saveFields(skuId: string, input: { fields: CardKeyField[]; copy_template: string | null; delivery_note: string | null }): Promise<{ fields: CardKeyField[] }>
  revokeBatch?(batchId: string, note?: string): Promise<unknown>
  voidItem?(itemId: string, reason: string): Promise<unknown>
  reveal?(itemId: string, reason: string, confirmed: boolean): Promise<{ fields: Record<string, string> }>
}

const fail = (error: unknown, fallback: string) => (error instanceof ApiError ? error.message : fallback)
const formatTime = (value: string | null | undefined) => (value ? new Date(value).toLocaleString('zh-CN') : '—')

const itemStatusMeta: Record<string, { label: string; color: string }> = {
  available: { label: '待售', color: 'green' },
  sold: { label: '已售出', color: 'blue' },
  voided: { label: '已作废', color: 'red' },
}

const batchStatusMeta: Record<string, { label: string; color: string }> = {
  active: { label: '已生效', color: 'green' },
  revoked: { label: '已撤回', color: 'default' },
}

/** 明文自动隐藏时，仅当剪贴板内容仍是该明文才清空，避免覆盖用户后来复制的其他内容。 */
async function clearClipboardIfMatches(text: string) {
  try {
    if (!navigator.clipboard?.readText) return
    const current = await navigator.clipboard.readText()
    if (current === text) await navigator.clipboard.writeText('')
  } catch {
    // 浏览器未授权读取剪贴板时无法校验，保留剪贴板内容。
  }
}

function downloadBlob(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}

export function CardKeyPoolsPanel({
  adapter,
  canManage,
  canDecrypt,
  onOpenAudit,
  readOnly = false,
}: {
  adapter: CardKeyAdapter
  canManage: boolean
  canDecrypt: boolean
  onOpenAudit?: () => void
  /** 只读预览（门店停业）：隐藏导入、撤回、作废等写操作，后端仍会拦截。 */
  readOnly?: boolean
}) {
  const [items, setItems] = useState<CardKeyPoolRow[]>([])
  const [loading, setLoading] = useState(false)
  const [keyword, setKeyword] = useState('')
  const [activeSku, setActiveSku] = useState<string>()
  const effectiveCanManage = canManage && !readOnly

  const load = useCallback(async (nextKeyword = keyword) => {
    setLoading(true)
    try {
      const result = await adapter.list(nextKeyword.trim())
      setItems(result.items)
    } catch (error) {
      message.error(fail(error, '卡密池加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [adapter, keyword])

  useEffect(() => { void load('') }, [adapter]) // eslint-disable-line react-hooks/exhaustive-deps

  const stats = useMemo(() => ({
    pools: items.length,
    available: items.reduce((sum, item) => sum + item.available_count, 0),
    sold: items.reduce((sum, item) => sum + item.sold_count, 0),
    voided: items.reduce((sum, item) => sum + (item.voided_count ?? 0), 0),
    low: items.filter((item) => item.available_count <= 0).length,
  }), [items])

  const columns: ColumnsType<CardKeyPoolRow> = [
    {
      title: '商品 / 规格',
      key: 'sku',
      render: (_, row) => (
        <Space direction="vertical" size={0}>
          <Typography.Text strong>{row.product_name ?? row.sku_name}</Typography.Text>
          <Typography.Text type="secondary" style={{ fontSize: 12 }}>{row.sku_name} · {row.sku_id}</Typography.Text>
        </Space>
      ),
    },
    {
      title: '待售',
      dataIndex: 'available_count',
      width: 100,
      render: (value: number) => <Typography.Text type={value <= 0 ? 'danger' : undefined} strong>{value}</Typography.Text>,
    },
    { title: '已售', dataIndex: 'sold_count', width: 90 },
    { title: '已作废', dataIndex: 'voided_count', width: 90, render: (value?: number) => value ?? 0 },
    { title: '最近导入', dataIndex: 'last_imported_at', width: 170, render: formatTime },
    {
      title: '状态',
      key: 'status',
      width: 100,
      render: (_, row) => (row.available_count > 0 ? <Tag color="green">可售</Tag> : <Tag color="orange">已售罄</Tag>),
    },
    {
      title: '操作',
      key: 'action',
      width: 120,
      render: (_, row) => <Button size="small" type="primary" onClick={() => setActiveSku(row.sku_id)}>卡密池</Button>,
    },
  ]

  return (
    <>
      {readOnly && (
        <Alert
          type="warning"
          showIcon
          style={{ marginBottom: 12 }}
          title="门店当前不是营业状态，卡密为只读预览"
          description="导入、撤回批次与作废卡密已禁用，恢复营业后可继续操作。"
        />
      )}
      <Space wrap style={{ marginBottom: 12 }}>
        <Input.Search
          allowClear
          placeholder="搜索商品名称 / 规格"
          style={{ width: 260 }}
          value={keyword}
          onChange={(event) => setKeyword(event.target.value)}
          onSearch={(value) => void load(value)}
        />
        <Button icon={<ReloadOutlined />} loading={loading} onClick={() => void load()}>刷新</Button>
        {onOpenAudit && <Button onClick={onOpenAudit}>解密与查看记录</Button>}
      </Space>

      <Space wrap size="large" style={{ marginBottom: 12 }}>
        <Statistic title="卡密池" value={stats.pools} suffix="个" />
        <Statistic title="待售卡密" value={stats.available} suffix="条" />
        <Statistic title="累计已售" value={stats.sold} suffix="条" />
        <Statistic title="已作废" value={stats.voided} suffix="条" />
        <Statistic title="售罄池" value={stats.low} valueStyle={{ color: stats.low ? '#d97706' : undefined }} suffix="个" />
      </Space>

      <Table<CardKeyPoolRow>
        rowKey="sku_id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        pagination={false}
      />

      <Drawer
        open={Boolean(activeSku)}
        width={860}
        destroyOnHidden
        title="卡密池管理"
        onClose={() => setActiveSku(undefined)}
      >
        {activeSku && (
          <CardKeyDetailPanel
            adapter={adapter}
            skuId={activeSku}
            canManage={effectiveCanManage}
            canDecrypt={canDecrypt}
            onPoolChanged={() => void load()}
          />
        )}
      </Drawer>
    </>
  )
}

function CardKeyDetailPanel({
  adapter,
  skuId,
  canManage,
  canDecrypt,
  onPoolChanged,
}: {
  adapter: CardKeyAdapter
  skuId: string
  canManage: boolean
  canDecrypt: boolean
  onPoolChanged?: () => void
}) {
  const [detail, setDetail] = useState<CardKeyDetail | null>(null)
  const [loading, setLoading] = useState(false)
  const [activeTab, setActiveTab] = useState('batches')

  const reload = useCallback(async () => {
    setLoading(true)
    try {
      setDetail(await adapter.detail(skuId))
    } catch (error) {
      message.error(fail(error, '卡密池详情加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [adapter, skuId])

  useEffect(() => { void reload() }, [reload])

  if (!detail) return <div style={{ padding: 24 }}><Typography.Text type="secondary">{loading ? '加载中…' : '暂无卡密池数据'}</Typography.Text></div>

  const stock = detail.stock

  return (
    <Space direction="vertical" style={{ width: '100%' }} size="middle">
      <Descriptions bordered size="small" column={4}>
        <Descriptions.Item label="规格" span={2}>{detail.sku.sku_name}</Descriptions.Item>
        <Descriptions.Item label="待售">{stock?.available_count ?? 0}</Descriptions.Item>
        <Descriptions.Item label="已售">{stock?.sold_count ?? 0}</Descriptions.Item>
        <Descriptions.Item label="已作废">{stock?.voided_count ?? 0}</Descriptions.Item>
        <Descriptions.Item label="累计导入">{stock?.total_count ?? 0}</Descriptions.Item>
        <Descriptions.Item label="最近导入" span={2}>{formatTime(stock?.last_imported_at)}</Descriptions.Item>
      </Descriptions>

      <Tabs
        activeKey={activeTab}
        onChange={setActiveTab}
        items={[
          {
            key: 'batches',
            label: '批次管理',
            children: (
              <BatchPanel
                batches={detail.batches}
                canManage={canManage && Boolean(adapter.revokeBatch)}
                onRevoke={async (batch, note) => {
                  await adapter.revokeBatch?.(batch.id, note)
                  message.success('批次已撤回，未售出卡密已作废。')
                  await reload()
                }}
              />
            ),
          },
          {
            key: 'import',
            label: '批量导入',
            children: (
              <ImportPanel
                adapter={adapter}
                skuId={skuId}
                canManage={canManage}
                onImported={async (result) => {
                  message.success(`导入完成：成功 ${result.imported} 条，重复 ${result.duplicates} 条，失败 ${result.invalid} 条。`)
                  // 同时刷新详情与本层卡密池列表/统计，避免待售数量停留在导入前的值。
                  await reload()
                  onPoolChanged?.()
                }}
              />
            ),
          },
          {
            key: 'fields',
            label: '字段与复制模板',
            children: (
              <FieldsPanel
                detail={detail}
                canManage={canManage}
                onSave={async (input) => {
                  await adapter.saveFields(skuId, input)
                  message.success('字段配置已保存。')
                  await reload()
                }}
              />
            ),
          },
          {
            key: 'items',
            label: '卡密明细',
            children: (
              <ItemsPanel
                adapter={adapter}
                skuId={skuId}
                active={activeTab === 'items'}
                canManage={canManage}
                canDecrypt={canDecrypt}
              />
            ),
          },
        ]}
      />
    </Space>
  )
}

function BatchPanel({
  batches,
  canManage,
  onRevoke,
}: {
  batches: CardKeyBatch[]
  canManage: boolean
  onRevoke: (batch: CardKeyBatch, note?: string) => Promise<void>
}) {
  const [note, setNote] = useState('')
  const [busyId, setBusyId] = useState<string>()

  const columns: ColumnsType<CardKeyBatch> = [
    { title: '批次号', dataIndex: 'batch_no', width: 190 },
    {
      title: '来源',
      key: 'source',
      width: 180,
      render: (_, row) => row.source_name || (row.source_type === 'text' ? '文本粘贴' : row.source_type),
    },
    { title: '导入人', dataIndex: 'imported_by_name', width: 120, render: (value: string | null) => value || '—' },
    {
      title: '成功 / 失败',
      key: 'counts',
      width: 130,
      render: (_, row) => `${row.available_count + row.sold_count} / ${Math.max(0, row.total_count - row.available_count - row.sold_count - row.voided_count)}`,
    },
    { title: '导入时间', dataIndex: 'created_at', width: 170, render: formatTime },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (value: string) => <Tag color={batchStatusMeta[value]?.color}>{batchStatusMeta[value]?.label ?? value}</Tag>,
    },
    {
      title: '操作',
      key: 'action',
      width: 120,
      render: (_, row) => (
        row.status === 'active' && canManage
          ? (
            <Popconfirm
              title="撤回该批次？"
              description={<Input placeholder="撤回备注（选填）" value={note} onChange={(event) => setNote(event.target.value)} />}
              okText="确认撤回"
              okButtonProps={{ danger: true, loading: busyId === row.id }}
              onConfirm={async () => {
                setBusyId(row.id)
                try {
                  await onRevoke(row, note.trim() || undefined)
                  setNote('')
                } catch (error) {
                  message.error(fail(error, '批次撤回失败，请稍后重试。'))
                } finally {
                  setBusyId(undefined)
                }
              }}
            >
              <Button size="small" danger>撤回未售</Button>
            </Popconfirm>
          )
          : <Typography.Text type="secondary">—</Typography.Text>
      ),
    },
  ]

  return (
    <Space direction="vertical" style={{ width: '100%' }}>
      <Alert type="info" showIcon title="撤回批次只会作废该批次中未售出的卡密，已售出卡密不受影响。" />
      <Table<CardKeyBatch>
        rowKey="id"
        size="small"
        columns={columns}
        dataSource={batches}
        pagination={false}
        locale={{ emptyText: '暂无导入批次' }}
      />
    </Space>
  )
}

function ImportPanel({
  adapter,
  skuId,
  canManage,
  onImported,
}: {
  adapter: CardKeyAdapter
  skuId: string
  canManage: boolean
  onImported: (result: CardKeyImportResult) => Promise<void>
}) {
  const [mode, setMode] = useState<'file' | 'text'>('file')
  const [file, setFile] = useState<File | null>(null)
  const [fileList, setFileList] = useState<UploadFile[]>([])
  const [text, setText] = useState('')
  const [note, setNote] = useState('')
  const [submitting, setSubmitting] = useState(false)

  const beforeUpload: UploadProps['beforeUpload'] = (nextFile) => {
    setFile(nextFile)
    setFileList([nextFile])
    return false
  }

  const submit = async () => {
    if (!canManage) return
    setSubmitting(true)
    try {
      if (mode === 'file') {
        if (!file) { message.warning('请先选择 Excel / CSV 文件。'); return }
        await onImported(await adapter.importFile(skuId, file, note.trim() || undefined))
      } else {
        if (!text.trim()) { message.warning('请粘贴卡密文本，首行为表头。'); return }
        await onImported(await adapter.importText(skuId, text, note.trim() || undefined))
      }
      setFile(null)
      setFileList([])
      setText('')
      setNote('')
    } catch (error) {
      message.error(fail(error, '导入失败，请检查文件格式。'))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <Space direction="vertical" style={{ width: '100%' }} size="middle">
      <Alert
        type="info"
        showIcon
        title="首行表头即字段名，系统会自动同步为卡密字段；密码、密钥等列默认标记为敏感字段。"
        description="单次最多 5000 条；重复卡密自动跳过，缺首个字段的行标记失败不导入。"
      />
      <Space wrap>
        <Select
          value={mode}
          style={{ width: 150 }}
          onChange={setMode}
          options={[{ value: 'file', label: '上传 Excel / CSV' }, { value: 'text', label: '粘贴文本' }]}
        />
        {adapter.downloadTemplate && (
          <Button
            icon={<DownloadOutlined />}
            onClick={async () => {
              try {
                downloadBlob(await adapter.downloadTemplate!(skuId), 'card-key-template.csv')
              } catch (error) {
                message.error(fail(error, '模板下载失败。'))
              }
            }}
          >
            下载模板
          </Button>
        )}
      </Space>

      {mode === 'file' ? (
        <Upload.Dragger
          accept=".xlsx,.csv,.txt"
          maxCount={1}
          fileList={fileList}
          beforeUpload={beforeUpload}
          onRemove={() => { setFile(null); setFileList([]) }}
        >
          <p className="ant-upload-drag-icon"><InboxOutlined /></p>
          <p className="ant-upload-text">点击或拖拽文件到此处</p>
          <p className="ant-upload-hint">支持 .xlsx / .csv / .txt，单文件不超过 10MB</p>
        </Upload.Dragger>
      ) : (
        <Input.TextArea
          rows={8}
          value={text}
          onChange={(event) => setText(event.target.value)}
          placeholder={'账号,密码,到期时间\nuser@example.com,Pass1234,2027-01-01'}
        />
      )}

      <Input placeholder="导入备注（选填，例如供应商批次）" value={note} onChange={(event) => setNote(event.target.value)} maxLength={200} />
      <Button type="primary" loading={submitting} disabled={!canManage} onClick={() => void submit()}>确认导入</Button>
    </Space>
  )
}

function FieldsPanel({
  detail,
  canManage,
  onSave,
}: {
  detail: CardKeyDetail
  canManage: boolean
  onSave: (input: { fields: CardKeyField[]; copy_template: string | null; delivery_note: string | null }) => Promise<void>
}) {
  const [fields, setFields] = useState<CardKeyField[]>(detail.fields)
  const [copyTemplate, setCopyTemplate] = useState(detail.sku.copy_template ?? '')
  const [deliveryNote, setDeliveryNote] = useState(detail.sku.delivery_note ?? '')
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    setFields(detail.fields)
    setCopyTemplate(detail.sku.copy_template ?? '')
    setDeliveryNote(detail.sku.delivery_note ?? '')
  }, [detail])

  const update = (index: number, patch: Partial<CardKeyField>) => {
    setFields((prev) => prev.map((field, i) => (i === index ? { ...field, ...patch } : field)))
  }

  const save = async () => {
    const rows = fields
      .map((field) => ({
        ...field,
        field_key: field.field_key.trim(),
        field_label: (field.field_label || field.field_key).trim(),
      }))
      .filter((field) => field.field_key !== '')
    if (!rows.length) { message.warning('至少需要保留一个字段。'); return }
    setSaving(true)
    try {
      await onSave({ fields: rows, copy_template: copyTemplate.trim() || null, delivery_note: deliveryNote.trim() || null })
    } catch (error) {
      message.error(fail(error, '字段配置保存失败。'))
    } finally {
      setSaving(false)
    }
  }

  const columns: ColumnsType<CardKeyField> = [
    {
      title: '字段名（导入表头）',
      dataIndex: 'field_key',
      render: (value: string, _row, index) => (
        <Input value={value} disabled={!canManage} onChange={(event) => update(index, { field_key: event.target.value })} maxLength={40} />
      ),
    },
    {
      title: '展示名称',
      dataIndex: 'field_label',
      render: (value: string, _row, index) => (
        <Input value={value} disabled={!canManage} onChange={(event) => update(index, { field_label: event.target.value })} maxLength={60} />
      ),
    },
    {
      title: '敏感字段',
      dataIndex: 'is_sensitive',
      width: 100,
      render: (value: boolean, _row, index) => (
        <Switch checked={value} disabled={!canManage} onChange={(checked) => update(index, { is_sensitive: checked })} />
      ),
    },
    {
      title: '整条复制',
      dataIndex: 'include_in_copy_all',
      width: 100,
      render: (value: boolean, _row, index) => (
        <Switch checked={value} disabled={!canManage} onChange={(checked) => update(index, { include_in_copy_all: checked })} />
      ),
    },
    {
      title: '操作',
      width: 80,
      render: (_value, _row, index) => (
        <Button size="small" danger disabled={!canManage || fields.length <= 1} onClick={() => setFields((prev) => prev.filter((_, i) => i !== index))}>删除</Button>
      ),
    },
  ]

  return (
    <Space direction="vertical" style={{ width: '100%' }} size="middle">
      <Alert type="info" showIcon title="字段用于生成用户端「一键复制」文本；敏感字段在用户端默认打码，需点击显示。" />
      <Table<CardKeyField>
        rowKey={(_, index) => String(index)}
        size="small"
        columns={columns}
        dataSource={fields}
        pagination={false}
      />
      <Space wrap>
        <Button icon={<PlusOutlined />} disabled={!canManage || fields.length >= 20} onClick={() => setFields((prev) => [...prev, { field_key: '', field_label: '', is_sensitive: false, include_in_copy_all: true }])}>新增字段</Button>
        <Button type="primary" loading={saving} disabled={!canManage} onClick={() => void save()}>保存字段配置</Button>
      </Space>
      <div>
        <Typography.Text strong>整条复制模板</Typography.Text>
        <Typography.Paragraph type="secondary" style={{ marginBottom: 4, fontSize: 12 }}>
          支持 {'{字段名}'} 占位，例如「账号：{'{账号}'}」。留空时按参与整条复制的字段自动生成。
        </Typography.Paragraph>
        <Input.TextArea rows={4} value={copyTemplate} disabled={!canManage} onChange={(event) => setCopyTemplate(event.target.value)} maxLength={500} />
      </div>
      <div>
        <Typography.Text strong>交付说明</Typography.Text>
        <Typography.Paragraph type="secondary" style={{ marginBottom: 4, fontSize: 12 }}>展示在商品详情「交付说明」区块与订单卡密卡片底部。</Typography.Paragraph>
        <Input.TextArea rows={3} value={deliveryNote} disabled={!canManage} onChange={(event) => setDeliveryNote(event.target.value)} maxLength={500} />
      </div>
    </Space>
  )
}

function ItemsPanel({
  adapter,
  skuId,
  active,
  canManage,
  canDecrypt,
}: {
  adapter: CardKeyAdapter
  skuId: string
  active: boolean
  canManage: boolean
  canDecrypt: boolean
}) {
  const [items, setItems] = useState<CardKeyItemRow[]>([])
  const [pagination, setPagination] = useState<CardKeyPagination>({ page: 1, page_size: 20, total: 0, last_page: 1 })
  const [status, setStatus] = useState<string>()
  const [loading, setLoading] = useState(false)
  const [revealTarget, setRevealTarget] = useState<CardKeyItemRow | null>(null)
  const [revealReason, setRevealReason] = useState('')
  const [revealed, setRevealed] = useState<Record<string, string> | null>(null)
  const [voidTarget, setVoidTarget] = useState<CardKeyItemRow | null>(null)
  const [voidReason, setVoidReason] = useState('')
  const [busy, setBusy] = useState(false)
  const { admin } = useAdminAuth()
  const { runWrite, ensureVerified, verificationContext } = useRobotRecentVerification(
    admin?.requires_mfa ?? false,
    '解密查看会展示完整卡密明文并全程留痕，请输入当前管理员密码完成二次验证。',
  )
  const hideTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null)
  // 记录最近复制的明文，自动隐藏时仅在剪贴板仍是它时清空。
  const copiedPlainRef = useRef<string | null>(null)

  const clearHideTimer = useCallback(() => {
    if (hideTimerRef.current) {
      clearTimeout(hideTimerRef.current)
      hideTimerRef.current = null
    }
  }, [])

  const scheduleAutoHide = useCallback(() => {
    clearHideTimer()
    hideTimerRef.current = setTimeout(() => {
      hideTimerRef.current = null
      const copied = copiedPlainRef.current
      copiedPlainRef.current = null
      setRevealed(null)
      if (copied) void clearClipboardIfMatches(copied)
    }, 60_000)
  }, [clearHideTimer])

  useEffect(() => () => clearHideTimer(), [clearHideTimer])

  const load = useCallback(async (page = 1, pageSize = pagination.page_size, nextStatus = status) => {
    setLoading(true)
    try {
      const result = await adapter.items(skuId, { status: nextStatus, page, page_size: pageSize })
      setItems(result.items)
      setPagination(result.pagination)
    } catch (error) {
      message.error(fail(error, '卡密明细加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [adapter, pagination.page_size, skuId, status])

  useEffect(() => {
    if (active) void load(1, pagination.page_size)
  }, [active]) // eslint-disable-line react-hooks/exhaustive-deps

  const copyRevealed = (value: string) => {
    void navigator.clipboard?.writeText(value).then(
      () => {
        copiedPlainRef.current = value
        message.success('已复制，60 秒后自动隐藏明文')
      },
      () => message.warning('浏览器未授权剪贴板，请手动复制'),
    )
  }

  const submitReveal = async () => {
    if (!revealTarget || !adapter.reveal) return
    if (!revealReason.trim()) { message.warning('请填写解密查看原因。'); return }
    // 先完成真实的近期验证，核验通过后才带着 confirmed 调用解密接口。
    const verified = await ensureVerified()
    if (!verified) { message.warning('未完成身份核验，已取消解密查看。'); return }
    setBusy(true)
    try {
      const result = await runWrite(
        () => adapter.reveal!(revealTarget.id, revealReason.trim(), true),
        '解密查看失败，请稍后重试。',
      )
      if (!result) return
      setRevealed(result.fields)
      setRevealReason('')
      scheduleAutoHide()
      message.success('解密成功，明文 60 秒后自动隐藏。')
    } finally {
      setBusy(false)
    }
  }

  const submitVoid = async () => {
    if (!voidTarget || !adapter.voidItem) return
    if (!voidReason.trim()) { message.warning('请填写作废原因。'); return }
    setBusy(true)
    try {
      await adapter.voidItem(voidTarget.id, voidReason.trim())
      message.success('卡密已作废。')
      setVoidTarget(null)
      setVoidReason('')
      await load(pagination.page, pagination.page_size)
    } catch (error) {
      message.error(fail(error, '作废失败。'))
    } finally {
      setBusy(false)
    }
  }

  const columns: ColumnsType<CardKeyItemRow> = [
    { title: '卡密（脱敏）', dataIndex: 'masked_preview', ellipsis: true },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (value: string) => <Tag color={itemStatusMeta[value]?.color}>{itemStatusMeta[value]?.label ?? value}</Tag>,
    },
    { title: '绑定订单', dataIndex: 'order_id', width: 110, render: (value: number | null | undefined) => value ?? '—' },
    { title: '售出时间', dataIndex: 'sold_at', width: 170, render: formatTime },
    { title: '作废原因', dataIndex: 'void_reason', width: 160, render: (value: string | null | undefined) => value || '—' },
    { title: '导入时间', dataIndex: 'created_at', width: 170, render: formatTime },
    {
      title: '操作',
      key: 'action',
      width: 160,
      render: (_, row) => (
        <Space size={4}>
          {canDecrypt && adapter.reveal && <Button size="small" danger onClick={() => { setRevealed(null); setRevealTarget(row) }}>解密查看</Button>}
          {canManage && adapter.voidItem && row.status === 'available' && (
            <Button size="small" onClick={() => { setVoidReason(''); setVoidTarget(row) }}>作废</Button>
          )}
        </Space>
      ),
    },
  ]

  return (
    <Space direction="vertical" style={{ width: '100%' }} size="middle">
      <Space wrap>
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 140 }}
          value={status}
          onChange={(value) => { setStatus(value); void load(1, pagination.page_size, value) }}
          options={Object.entries(itemStatusMeta).map(([value, meta]) => ({ value, label: meta.label }))}
        />
        <Button icon={<ReloadOutlined />} loading={loading} onClick={() => void load(pagination.page, pagination.page_size)}>刷新</Button>
      </Space>
      <Table<CardKeyItemRow>
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        pagination={{
          current: pagination.page,
          pageSize: pagination.page_size,
          total: pagination.total,
          showTotal: (count) => `共 ${count} 条卡密`,
          onChange: (page, pageSize) => void load(page, pageSize),
        }}
      />

      <Modal
        open={Boolean(revealTarget)}
        title="解密查看卡密明文"
        okText="我已了解，解密查看"
        okButtonProps={{ danger: true }}
        confirmLoading={busy}
        onOk={() => void submitReveal()}
        onCancel={() => {
          setRevealTarget(null)
          setRevealed(null)
          setRevealReason('')
          copiedPlainRef.current = null
          clearHideTimer()
        }}
        destroyOnHidden
      >
        <Space direction="vertical" style={{ width: '100%' }} size="middle">
          <Alert
            type="error"
            showIcon
            title="该操作会完整留痕（操作人、时间、IP、卡密编号），请确认用途为纠纷排查或异常核验。"
          />
          <Input placeholder="请输入解密查看原因（必填）" value={revealReason} onChange={(event) => setRevealReason(event.target.value)} maxLength={200} />
          {revealed && (
            <>
              <Alert
                type="warning"
                showIcon
                title="明文将在 60 秒后自动隐藏；若剪贴板里仍是该明文，也会一并清空。"
              />
              <Descriptions bordered size="small" column={1}>
                {Object.entries(revealed).map(([key, value]) => (
                  <Descriptions.Item key={key} label={key}>
                    <Space>
                      <Typography.Text>{value}</Typography.Text>
                      <Button size="small" type="link" onClick={() => copyRevealed(value)}>复制</Button>
                    </Space>
                  </Descriptions.Item>
                ))}
              </Descriptions>
            </>
          )}
        </Space>
      </Modal>

      <Modal
        open={Boolean(voidTarget)}
        title="作废卡密"
        okText="确认作废"
        okButtonProps={{ danger: true }}
        confirmLoading={busy}
        onOk={() => void submitVoid()}
        onCancel={() => setVoidTarget(null)}
        destroyOnHidden
      >
        <Space direction="vertical" style={{ width: '100%' }} size="middle">
          <Typography.Text type="secondary">作废后该卡密不会回池，也不会再发放给用户。</Typography.Text>
          <Input placeholder="作废原因（必填）" value={voidReason} onChange={(event) => setVoidReason(event.target.value)} maxLength={200} />
        </Space>
      </Modal>

      {verificationContext}
    </Space>
  )
}
