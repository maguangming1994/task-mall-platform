import { Button, Modal, Table, Tabs, Tag, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  downloadAdminCardKeyTemplate,
  getAdminCardKey,
  importAdminCardKeys,
  importAdminCardKeysText,
  listAdminCardKeyAuditLogs,
  listAdminCardKeyItems,
  listAdminCardKeys,
  listAdminCardKeyViewLogs,
  revealAdminCardKeyItem,
  revokeAdminCardKeyBatch,
  updateAdminCardKeyFields,
  voidAdminCardKeyItem,
  type AdminCardKeyAuditLog,
  type AdminCardKeyViewLog,
} from '../../api/admin'
import { PageHead } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { CardKeyPoolsPanel, type CardKeyAdapter } from './CardKeyPoolsPanel'

const auditActionLabels: Record<string, string> = {
  import: '批量导入',
  revoke_batch: '撤回批次',
  void_item: '作废卡密',
  deliver: '自动发放',
  stockout: '缺货告警',
  decrypt_view: '解密查看',
  field_config: '字段配置',
  export: '导出',
}

const actorLabels: Record<string, string> = {
  admin: '平台管理员',
  store_member: '门店成员',
  system: '系统',
}

export function CardKeysPage() {
  const { admin } = useAdminAuth()
  const canManage = admin?.permissions.includes('card_key.manage') ?? false
  const canDecrypt = admin?.permissions.includes('card_key.decrypt') ?? false
  const [auditOpen, setAuditOpen] = useState(false)

  const adapter = useMemo<CardKeyAdapter>(() => ({
    list: (keyword) => listAdminCardKeys(keyword || undefined),
    detail: (skuId) => getAdminCardKey(skuId),
    importFile: (skuId, file, note) => importAdminCardKeys(skuId, file, note),
    importText: (skuId, text, note) => importAdminCardKeysText(skuId, text, note),
    downloadTemplate: (skuId) => downloadAdminCardKeyTemplate(skuId),
    items: (skuId, filters) => listAdminCardKeyItems(skuId, filters),
    saveFields: (skuId, input) => updateAdminCardKeyFields(skuId, input),
    revokeBatch: (batchId, note) => revokeAdminCardKeyBatch(batchId, note),
    voidItem: (itemId, reason) => voidAdminCardKeyItem(itemId, reason),
    reveal: (itemId, reason, confirmed) => revealAdminCardKeyItem(itemId, reason, confirmed),
  }), [])

  return (
    <div className="xq-page">
      <PageHead
        title="卡密池管理"
        extra={<Button onClick={() => setAuditOpen(true)}>解密与查看记录</Button>}
      />
      <CardKeyPoolsPanel
        adapter={adapter}
        canManage={canManage}
        canDecrypt={canDecrypt}
        onOpenAudit={() => setAuditOpen(true)}
      />
      <CardKeyAuditModal open={auditOpen} onClose={() => setAuditOpen(false)} />
    </div>
  )
}

function CardKeyAuditModal({ open, onClose }: { open: boolean; onClose: () => void }) {
  const [tab, setTab] = useState('audit')
  const [logs, setLogs] = useState<AdminCardKeyAuditLog[]>([])
  const [views, setViews] = useState<AdminCardKeyViewLog[]>([])
  const [loading, setLoading] = useState(false)
  const [auditPage, setAuditPage] = useState(1)
  const [auditTotal, setAuditTotal] = useState(0)
  const auditPageSize = 20

  const load = useCallback(async (nextTab = tab) => {
    setLoading(true)
    try {
      if (nextTab === 'audit') {
        // 解密审计按服务端分页拉取，避免只能看到最近 50 条记录。
        const result = await listAdminCardKeyAuditLogs({ page: auditPage, page_size: auditPageSize })
        setLogs(result.items)
        setAuditTotal(result.pagination.total)
      } else {
        const result = await listAdminCardKeyViewLogs({ page: 1, page_size: 50 })
        setViews(result.items)
      }
    } catch (error) {
      message.error(error instanceof ApiError ? error.message : '记录加载失败。')
    } finally {
      setLoading(false)
    }
  }, [tab, auditPage])

  useEffect(() => {
    if (open) void load(tab)
  }, [open, tab, auditPage]) // eslint-disable-line react-hooks/exhaustive-deps

  const auditColumns: ColumnsType<AdminCardKeyAuditLog> = [
    {
      title: '操作',
      dataIndex: 'action',
      width: 120,
      render: (value: string) => <Tag>{auditActionLabels[value] ?? value}</Tag>,
    },
    { title: '操作人', dataIndex: 'actor_name', width: 140, render: (value: string | null, row) => value || actorLabels[row.actor_type] || row.actor_type },
    {
      title: '详情',
      dataIndex: 'detail',
      ellipsis: true,
      render: (value: Record<string, unknown> | null) => (
        <Typography.Text type="secondary" style={{ fontSize: 12 }}>
          {value ? JSON.stringify(value) : '—'}
        </Typography.Text>
      ),
    },
    { title: 'IP', dataIndex: 'ip', width: 130, render: (value: string | null) => value || '—' },
    { title: '时间', dataIndex: 'created_at', width: 170, render: (value: string | null) => (value ? new Date(value).toLocaleString('zh-CN') : '—') },
  ]

  const viewColumns: ColumnsType<AdminCardKeyViewLog> = [
    { title: '卡密 ID', dataIndex: 'item_id', width: 100 },
    { title: '订单 ID', dataIndex: 'order_id', width: 100, render: (value: number | null) => value ?? '—' },
    { title: '查看方', dataIndex: 'viewer_type', width: 120, render: (value: string) => (value === 'admin' ? '后台' : value === 'user' ? '用户' : value) },
    { title: '查看类型', dataIndex: 'view_type', width: 120, render: (value: string) => (value === 'reveal' ? '解密查看' : '订单详情') },
    { title: '时间', dataIndex: 'created_at', width: 170, render: (value: string | null) => (value ? new Date(value).toLocaleString('zh-CN') : '—') },
  ]

  return (
    <Modal open={open} title="卡密操作与查看记录" width={960} footer={null} onCancel={onClose} destroyOnHidden>
      <Tabs
        activeKey={tab}
        onChange={setTab}
        items={[
          {
            key: 'audit',
            label: '操作日志',
            children: (
              <Table<AdminCardKeyAuditLog>
                rowKey="id"
                size="small"
                loading={loading}
                columns={auditColumns}
                dataSource={logs}
                pagination={{
                  current: auditPage,
                  pageSize: auditPageSize,
                  total: auditTotal,
                  showTotal: (count) => `共 ${count} 条`,
                  onChange: (page) => setAuditPage(page),
                }}
              />
            ),
          },
          {
            key: 'views',
            label: '查看记录',
            children: (
              <Table<AdminCardKeyViewLog>
                rowKey={(_, index) => String(index)}
                size="small"
                loading={loading}
                columns={viewColumns}
                dataSource={views}
                pagination={{ pageSize: 10 }}
              />
            ),
          },
        ]}
      />
    </Modal>
  )
}
