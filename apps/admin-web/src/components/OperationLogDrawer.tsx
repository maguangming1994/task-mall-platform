import { Drawer, Table, Tag, Typography, message } from 'antd'
import { useEffect, useState } from 'react'
import { listAdminAuditLogs, type AdminAuditLog } from '../api/admin'

const actionLabels: Record<string, string> = {
  'talent_application.approve': '通过达人入驻',
  'talent_application.reject': '驳回达人入驻',
  'task.publish_approval.approve': '批准任务发布',
  'task.publish_approval.reject': '驳回任务发布',
}

const actionColor = (action: string) => (action.endsWith('.approve') ? 'green' : action.endsWith('.reject') ? 'red' : 'blue')

const formatTime = (value: string) => new Date(value).toLocaleString('zh-CN', { hour12: false })

interface OperationLogDrawerProps {
  open: boolean
  onClose: () => void
  subjectType: string
  subjectId?: string | null
  title?: string
}

/** 通用操作日志抽屉：按业务对象读取后台审计日志。 */
export function OperationLogDrawer({ open, onClose, subjectType, subjectId, title = '操作日志' }: OperationLogDrawerProps) {
  const [items, setItems] = useState<AdminAuditLog[]>([])
  const [loading, setLoading] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  useEffect(() => {
    if (!open || !subjectId) return
    setLoading(true)
    listAdminAuditLogs({ subject_type: subjectType, subject_id: subjectId, page_size: 50 })
      .then((result) => setItems(result.items))
      .catch(() => messageApi.error('操作日志加载失败，请确认当前账号具备审计查看权限。'))
      .finally(() => setLoading(false))
  }, [open, subjectType, subjectId, messageApi])

  return (
    <Drawer title={title} open={open} onClose={onClose} width={640}>
      {contextHolder}
      <Table
        rowKey="id"
        size="small"
        loading={loading}
        dataSource={items}
        pagination={false}
        locale={{ emptyText: '暂无操作日志' }}
        columns={[
          { title: '时间', width: 170, dataIndex: 'created_at', render: (value: string) => formatTime(value) },
          {
            title: '操作人',
            width: 140,
            render: (_: unknown, log: AdminAuditLog) => (
              <Typography.Text>{log.actor?.display_name || log.actor?.account || '系统'}</Typography.Text>
            ),
          },
          {
            title: '操作',
            width: 130,
            render: (_: unknown, log: AdminAuditLog) => (
              <Tag color={actionColor(log.action)}>{actionLabels[log.action] ?? log.action}</Tag>
            ),
          },
          {
            title: '说明',
            render: (_: unknown, log: AdminAuditLog) => log.reason || '—',
          },
        ]}
      />
    </Drawer>
  )
}