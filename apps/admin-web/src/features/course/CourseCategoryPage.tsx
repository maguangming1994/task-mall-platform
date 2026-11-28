import { useCallback, useEffect, useState } from 'react'
import { Button, Form, Input, InputNumber, Modal, Switch, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import {
  createCourseCategory,
  deleteCourseCategory,
  listCourseCategories,
  updateCourseCategory,
  type CourseCategoryRow,
} from '../../api/course'
import { Links, PageHead, Pill } from '../../components/xq'

export function CourseCategoryPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<CourseCategoryRow[]>([])
  const [loading, setLoading] = useState(false)
  const [editing, setEditing] = useState<CourseCategoryRow | null>(null)
  const [open, setOpen] = useState(false)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<{ name: string; sort_order: number }>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCourseCategories()
      setItems(result.items)
    } catch {
      messageApi.error('课程分类加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const openCreate = () => {
    setEditing(null)
    form.setFieldsValue({ name: '', sort_order: items.length + 1 })
    setOpen(true)
  }

  const openEdit = (row: CourseCategoryRow) => {
    setEditing(row)
    form.setFieldsValue({ name: row.name, sort_order: row.sort_order })
    setOpen(true)
  }

  const submit = async (values: { name: string; sort_order: number }) => {
    setSaving(true)
    try {
      if (editing) {
        await updateCourseCategory(editing.id, values)
        messageApi.success('分类已更新。')
      } else {
        await createCourseCategory(values)
        messageApi.success('分类已创建。')
      }
      setOpen(false)
      await load()
    } catch {
      messageApi.error('保存失败，请稍后重试。')
    } finally {
      setSaving(false)
    }
  }

  const toggle = async (row: CourseCategoryRow, active: boolean) => {
    try {
      await updateCourseCategory(row.id, { status: active ? 'active' : 'disabled' })
      messageApi.success(active ? '已启用。' : '已停用。')
      await load()
    } catch {
      messageApi.error('操作失败，请稍后重试。')
    }
  }

  const remove = (row: CourseCategoryRow) => {
    Modal.confirm({
      title: `删除分类「${row.name}」？`,
      content: '仅当分类下没有课程时才可删除；否则请先调整课程分类。',
      okText: '确认删除',
      okButtonProps: { danger: true },
      cancelText: '取消',
      onOk: async () => {
        try {
          await deleteCourseCategory(row.id)
          messageApi.success('已删除。')
          await load()
        } catch {
          messageApi.error('删除失败：该分类下可能仍有课程。')
        }
      },
    })
  }

  const columns: ColumnsType<CourseCategoryRow> = [
    { title: '分类名称', dataIndex: 'name' },
    { title: '排序', dataIndex: 'sort_order', width: 90 },
    { title: '已发布课程', dataIndex: 'course_count', width: 110 },
    {
      title: '状态',
      width: 100,
      render: (_, r) => (r.status === 'active' ? <Pill tone="green">启用中</Pill> : <Pill tone="gray">已停用</Pill>),
    },
    {
      title: '启用',
      width: 90,
      render: (_, r) => <Switch checked={r.status === 'active'} size="small" onChange={(v) => void toggle(r, v)} />,
    },
    {
      title: '操作',
      width: 150,
      render: (_, r) => (
        <Links items={[
          { label: '编辑', onClick: () => openEdit(r) },
          { label: '删除', danger: true, onClick: () => remove(r) },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="课程分类"
        extra={<Button type="primary" onClick={openCreate}>新增分类</Button>}
      />

      <div className="xq-card xq-table">
        <Table rowKey="id" size="middle" loading={loading} columns={columns} dataSource={items} pagination={false} />
      </div>

      <Modal
        title={editing ? '编辑分类' : '新增分类'}
        open={open}
        onCancel={() => setOpen(false)}
        onOk={() => form.submit()}
        confirmLoading={saving}
        okText="保存"
        cancelText="取消"
      >
        <Form form={form} layout="vertical" onFinish={submit}>
          <Form.Item name="name" label="分类名称" rules={[{ required: true, message: '请输入分类名称' }]}>
            <Input maxLength={40} placeholder="如：考研考证" />
          </Form.Item>
          <Form.Item name="sort_order" label="排序（越小越靠前）">
            <InputNumber min={0} max={9999} style={{ width: '100%' }} />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}
