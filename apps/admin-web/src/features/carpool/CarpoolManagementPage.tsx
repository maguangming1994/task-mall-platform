import { CloseCircleOutlined, ReloadOutlined } from '@ant-design/icons'
import { Button, Card, Input, Popconfirm, Select, Space, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import { listDecorationCampuses } from '../../api/admin'
import {
  closeCarpoolTrip,
  listCarpoolTrips,
  type CarpoolTripRow,
  type CarpoolTripStatus,
} from '../../api/campusServices'

interface CampusOption { id: number; name: string }

const statusMeta: Record<CarpoolTripStatus, { label: string; color: string }> = {
  open: { label: '招募中', color: 'green' },
  full: { label: '已满员', color: 'orange' },
  closed: { label: '已关闭', color: 'default' },
  cancelled: { label: '已取消', color: 'red' },
  completed: { label: '已完成', color: 'blue' },
}

export function CarpoolManagementPage() {
  const [items, setItems] = useState<CarpoolTripRow[]>([])
  const [campuses, setCampuses] = useState<CampusOption[]>([])
  const [loading, setLoading] = useState(false)
  const [keyword, setKeyword] = useState('')
  const [status, setStatus] = useState('')
  const [campusId, setCampusId] = useState<number | undefined>()
  const [date, setDate] = useState('')
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCarpoolTrips({
        keyword: keyword.trim() || undefined,
        status: status || undefined,
        campus_id: campusId,
        date: date.trim() || undefined,
      })
      setItems(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '拼车行程加载失败。')
    } finally {
      setLoading(false)
    }
  }, [keyword, status, campusId, date, messageApi])

  useEffect(() => { void load() }, [load])
  useEffect(() => {
    void listDecorationCampuses({ limit: 200 }).then((result) => setCampuses(result.items)).catch(() => setCampuses([]))
  }, [])

  const close = async (row: CarpoolTripRow) => {
    try {
      await closeCarpoolTrip(row.id, '后台管理员关闭行程')
      messageApi.success('行程已关闭')
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '关闭失败。')
    }
  }

  return (
    <Card>
      {contextHolder}
      <Space direction="vertical" size="large" style={{ width: '100%' }}>
        <Space wrap>
          <Typography.Title level={4} style={{ margin: 0 }}>校园拼车管理</Typography.Title>
          <Input.Search allowClear placeholder="搜索出发地 / 目的地" style={{ width: 220 }} value={keyword} onChange={(e) => setKeyword(e.target.value)} onSearch={() => void load()} />
          <Input allowClear placeholder="出发日期 YYYY-MM-DD" style={{ width: 190 }} value={date} onChange={(e) => setDate(e.target.value)} />
          <Select
            allowClear
            placeholder="全部状态"
            style={{ width: 140 }}
            value={status || undefined}
            onChange={(value) => setStatus(value ?? '')}
            options={Object.entries(statusMeta).map(([value, meta]) => ({ value, label: meta.label }))}
          />
          <Select
            allowClear
            showSearch
            optionFilterProp="label"
            placeholder="全部校区"
            style={{ width: 200 }}
            value={campusId}
            onChange={(value) => setCampusId(value)}
            options={campuses.map((campus) => ({ value: campus.id, label: campus.name }))}
          />
          <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
        </Space>

        <Table
          rowKey="id"
          loading={loading}
          dataSource={items}
          pagination={{ pageSize: 20, showSizeChanger: false }}
          columns={[
            {
              title: '路线', width: 260,
              render: (_: unknown, row) => (
                <Space direction="vertical" size={0}>
                  <Typography.Text strong>{row.origin} → {row.destination}</Typography.Text>
                  <Typography.Text type="secondary" style={{ fontSize: 12 }}>{row.vehicle_type || '未填写车型'}</Typography.Text>
                </Space>
              ),
            },
            { title: '出发时间', dataIndex: 'depart_at', width: 160 },
            { title: '车主', width: 140, render: (_: unknown, row) => row.creator?.nickname || '同学' },
            {
              title: '座位', width: 100,
              render: (_: unknown, row) => `${row.seats_taken}/${row.seats_total}`,
            },
            {
              title: '人均', width: 100,
              render: (_: unknown, row) => (row.price_per_person === null ? '面议' : `¥${row.price_per_person.toFixed(2)}`),
            },
            {
              title: '状态', dataIndex: 'status', width: 100,
              render: (value: CarpoolTripStatus) => <Tag color={statusMeta[value]?.color}>{statusMeta[value]?.label ?? value}</Tag>,
            },
            {
              title: '备注', dataIndex: 'contact_note', ellipsis: true,
              render: (value: string | null) => value || '-',
            },
            { title: '创建时间', dataIndex: 'created_at', width: 170 },
            {
              title: '操作', width: 120, fixed: 'right',
              render: (_: unknown, row) => (
                row.status === 'open' || row.status === 'full' ? (
                  <Popconfirm title="关闭后用户将无法继续报名，确认关闭？" onConfirm={() => void close(row)}>
                    <Button size="small" danger icon={<CloseCircleOutlined />}>关闭</Button>
                  </Popconfirm>
                ) : <Typography.Text type="secondary">-</Typography.Text>
              ),
            },
          ]}
        />
      </Space>
    </Card>
  )
}