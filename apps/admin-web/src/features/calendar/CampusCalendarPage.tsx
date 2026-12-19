import { DeleteOutlined, EditOutlined, PlusOutlined } from '@ant-design/icons'
import { Button, Card, Col, Form, Input, InputNumber, Modal, Popconfirm, Row, Select, Space, Switch, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import { listDecorationCampuses } from '../../api/admin'
import {
  createCampusCalendar,
  deleteCampusCalendar,
  listCampusCalendar,
  updateCampusCalendar,
  type CampusCalendarEventInput,
  type CampusCalendarEventRow,
  type CalendarEventType,
} from '../../api/campusServices'

interface CampusOption { id: number; name: string }

interface FormValues {
  campus_id?: number | null
  title: string
  type: CalendarEventType
  start_date: string
  start_time?: string
  end_date?: string
  semester?: string
  week_no?: number
  location?: string
  description?: string
  is_published: boolean
  sort_order?: number
}

const typeMeta: Record<CalendarEventType, { label: string; color: string }> = {
  semester: { label: '学期', color: 'blue' },
  holiday: { label: '假期', color: 'orange' },
  exam: { label: '考试', color: 'red' },
  activity: { label: '活动', color: 'green' },
  other: { label: '其他', color: 'default' },
}

export function CampusCalendarPage() {
  const [items, setItems] = useState<CampusCalendarEventRow[]>([])
  const [campuses, setCampuses] = useState<CampusOption[]>([])
  const [loading, setLoading] = useState(false)
  const [keyword, setKeyword] = useState('')
  const [type, setType] = useState<string>('')
  const [campusId, setCampusId] = useState<number | undefined>()
  const [editing, setEditing] = useState<CampusCalendarEventRow | null>(null)
  const [modalOpen, setModalOpen] = useState(false)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<FormValues>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCampusCalendar({ keyword: keyword.trim() || undefined, type: type || undefined, campus_id: campusId })
      setItems(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '校历加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [keyword, type, campusId, messageApi])

  useEffect(() => { void load() }, [load])
  useEffect(() => {
    void listDecorationCampuses({ limit: 200 }).then((result) => setCampuses(result.items)).catch(() => setCampuses([]))
  }, [])

  const openCreate = () => {
    setEditing(null)
    form.setFieldsValue({ campus_id: null, title: '', type: 'other', start_date: '', start_time: '', end_date: '', semester: '', week_no: undefined, location: '', description: '', is_published: true, sort_order: 0 })
    setModalOpen(true)
  }

  const openEdit = (row: CampusCalendarEventRow) => {
    setEditing(row)
    form.setFieldsValue({
      campus_id: row.campus_id,
      title: row.title,
      type: row.type,
      start_date: row.start_date,
      start_time: row.start_time ?? '',
      end_date: row.end_date ?? '',
      semester: row.semester ?? '',
      week_no: row.week_no ?? undefined,
      location: row.location ?? '',
      description: row.description ?? '',
      is_published: row.is_published,
      sort_order: row.sort_order,
    })
    setModalOpen(true)
  }

  const submit = async () => {
    const values = await form.validateFields()
    const payload: CampusCalendarEventInput = {
      ...values,
      campus_id: values.campus_id ?? null,
      start_time: values.start_time || null,
      end_date: values.end_date?.trim() ? values.end_date.trim() : null,
      semester: values.semester?.trim() ? values.semester.trim() : null,
      week_no: values.week_no ?? null,
      location: values.location?.trim() ? values.location.trim() : null,
      description: values.description?.trim() ? values.description.trim() : null,
    }
    setSaving(true)
    try {
      if (editing) {
        await updateCampusCalendar(editing.id, payload)
        messageApi.success('校历事件已更新')
      } else {
        await createCampusCalendar(payload)
        messageApi.success('校历事件已创建')
      }
      setModalOpen(false)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败，请稍后重试。')
    } finally {
      setSaving(false)
    }
  }

  const remove = async (row: CampusCalendarEventRow) => {
    try {
      await deleteCampusCalendar(row.id)
      messageApi.success('已删除')
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '删除失败。')
    }
  }

  const togglePublish = async (row: CampusCalendarEventRow, published: boolean) => {
    try {
      await updateCampusCalendar(row.id, { is_published: published })
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '状态更新失败。')
    }
  }

  return (
    <Card>
      {contextHolder}
      <Space direction="vertical" size="large" style={{ width: '100%' }}>
        <Space wrap>
          <Typography.Title level={4} style={{ margin: 0 }}>校历与学期事件</Typography.Title>
          <Input.Search allowClear placeholder="搜索事件标题" style={{ width: 240 }} value={keyword} onChange={(e) => setKeyword(e.target.value)} onSearch={() => void load()} />
          <Select
            allowClear
            placeholder="全部类型"
            style={{ width: 140 }}
            value={type || undefined}
            onChange={(value) => setType(value ?? '')}
            options={Object.entries(typeMeta).map(([value, meta]) => ({ value, label: meta.label }))}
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
          <Button icon={<PlusOutlined />} type="primary" onClick={openCreate}>新增事件</Button>
        </Space>

        <Table
          rowKey="id"
          loading={loading}
          dataSource={items}
          pagination={{ pageSize: 20, showSizeChanger: false }}
          columns={[
            { title: '标题', dataIndex: 'title', width: 220 },
            {
              title: '类型', dataIndex: 'type', width: 100,
              render: (value: CalendarEventType) => <Tag color={typeMeta[value]?.color}>{typeMeta[value]?.label ?? value}</Tag>,
            },
            {
              title: '日期', dataIndex: 'start_date', width: 200,
              render: (_: string, row) => `${row.start_date} ${row.start_time ?? ''}${row.end_date ? ` ~ ${row.end_date}` : ''}`,
            },
            {
              title: '学期 / 周次', width: 180,
              render: (_: unknown, row) => [row.semester, row.week_no ? `第 ${row.week_no} 周` : null].filter(Boolean).join(' · ') || '-',
            },
            {
              title: '校区', dataIndex: 'campus_id', width: 160,
              render: (value: number | null) => (value === null ? '全校通用' : campuses.find((campus) => campus.id === value)?.name ?? `#${value}`),
            },
            {
              title: '发布', dataIndex: 'is_published', width: 100,
              render: (value: boolean, row) => <Switch checked={value} size="small" onChange={(checked) => void togglePublish(row, checked)} />,
            },
            { title: '排序', dataIndex: 'sort_order', width: 80 },
            {
              title: '操作', width: 150,
              render: (_: unknown, row) => (
                <Space>
                  <Button size="small" icon={<EditOutlined />} onClick={() => openEdit(row)}>编辑</Button>
                  <Popconfirm title="确认删除该事件？" onConfirm={() => void remove(row)}>
                    <Button size="small" danger icon={<DeleteOutlined />} />
                  </Popconfirm>
                </Space>
              ),
            },
          ]}
        />
      </Space>

      <Modal
        open={modalOpen}
        title={editing ? '编辑校历事件' : '新增校历事件'}
        onCancel={() => setModalOpen(false)}
        onOk={() => void submit()}
        confirmLoading={saving}
        destroyOnClose
        width={640}
      >
        <Form form={form} layout="vertical">
          <Form.Item name="title" label="事件标题" rules={[{ required: true, message: '请输入事件标题' }]}>
            <Input placeholder="例如：期末考试周 / 国庆假期" maxLength={120} />
          </Form.Item>
          <Row gutter={16}>
            <Col span={12}>
              <Form.Item name="type" label="类型" rules={[{ required: true }]}>
                <Select options={Object.entries(typeMeta).map(([value, meta]) => ({ value, label: meta.label }))} />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item name="campus_id" label="所属校区">
                <Select allowClear placeholder="留空为全校通用" options={campuses.map((campus) => ({ value: campus.id, label: campus.name }))} />
              </Form.Item>
            </Col>
          </Row>
          <Row gutter={16}>
            <Col span={12}>
              <Form.Item name="start_date" label="开始日期" rules={[{ required: true, message: '请输入开始日期' }]}>
                <Input placeholder="YYYY-MM-DD" />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item name="end_date" label="结束日期">
                <Input placeholder="YYYY-MM-DD（可留空）" />
              </Form.Item>
            </Col>
          </Row>
          <Row gutter={16}>
            <Col span={12}>
              <Form.Item name="semester" label="学期">
                <Input placeholder="例如：2026 秋季学期" maxLength={32} />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item name="week_no" label="教学周">
                <InputNumber min={1} max={60} style={{ width: '100%' }} />
              </Form.Item>
            </Col>
          </Row>
          <Row gutter={16}>
            <Col span={12}>
              <Form.Item name="start_time" label="开始时间（北京时间）" extra="填写后，用户可设置活动前的站内提醒。">
                <Input type="time" step={60} />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item name="sort_order" label="排序">
                <InputNumber min={0} max={9999} style={{ width: '100%' }} />
              </Form.Item>
            </Col>
          </Row>
          <Form.Item name="location" label="地点">
            <Input placeholder="例如：教学楼 A 区" maxLength={120} />
          </Form.Item>
          <Form.Item name="description" label="说明">
            <Input.TextArea rows={3} maxLength={2000} placeholder="补充说明（选填）" />
          </Form.Item>
          <Form.Item name="is_published" label="立即发布" valuePropName="checked">
            <Switch />
          </Form.Item>
        </Form>
      </Modal>
    </Card>
  )
}
