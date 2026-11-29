import { useCallback, useEffect, useState } from 'react'
import { Button, Form, Input, InputNumber, Modal, Select, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import {
  createAdminDistributionLevel,
  listAdminDistributionLevels,
  updateAdminDistributionLevel,
  type AdminDistributionLevel,
} from '../../api/admin'
import { Links, PageHead, Pill } from '../../components/xq'

const fmtYuan = (cents: number) => `¥${(cents / 100).toFixed(2)}`

export function DistributionLevelsPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<AdminDistributionLevel[]>([])
  const [loading, setLoading] = useState(false)
  const [editing, setEditing] = useState<AdminDistributionLevel | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<AdminDistributionLevel>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminDistributionLevels()
      setItems(result.items)
    } catch {
      messageApi.error('分销等级加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const openEditor = (row?: AdminDistributionLevel) => {
    setEditing(row ?? ({ code: '', name: '', coefficient: 1, min_commission_amount: 0, min_order_count: 0, sort_order: 0, status: 'active' } as AdminDistributionLevel))
    form.setFieldsValue(row ?? { code: '', name: '', coefficient: 1, min_commission_amount: 0, min_order_count: 0, sort_order: 0, status: 'active' })
  }

  const submit = async (values: AdminDistributionLevel) => {
    setSaving(true)
    try {
      if (editing?.code) {
        await updateAdminDistributionLevel(editing.code, {
          name: values.name,
          coefficient: Number(values.coefficient),
          min_commission_amount: Number(values.min_commission_amount),
          min_order_count: Number(values.min_order_count),
          sort_order: Number(values.sort_order),
          status: values.status,
        })
      } else {
        await createAdminDistributionLevel({
          code: values.code.trim().toUpperCase(),
          name: values.name,
          coefficient: Number(values.coefficient),
          min_commission_amount: Number(values.min_commission_amount),
          min_order_count: Number(values.min_order_count),
          sort_order: Number(values.sort_order),
          status: values.status,
        })
      }
      messageApi.success('等级已保存。')
      setEditing(null)
      await load()
    } catch {
      messageApi.error('保存失败，请检查等级编码与系数。')
    } finally {
      setSaving(false)
    }
  }

  const columns: ColumnsType<AdminDistributionLevel> = [
    { title: '等级编码', width: 110, dataIndex: 'code' },
    { title: '名称', dataIndex: 'name' },
    { title: '佣金系数', width: 110, render: (_, r) => Number(r.coefficient).toFixed(3) },
    { title: '升级佣金门槛', width: 140, render: (_, r) => fmtYuan(r.min_commission_amount) },
    { title: '升级单数门槛', width: 130, dataIndex: 'min_order_count' },
    { title: '排序', width: 80, dataIndex: 'sort_order' },
    {
      title: '状态',
      width: 100,
      render: (_, r) => <Pill tone={r.status === 'active' ? 'green' : 'gray'}>{r.status === 'active' ? '启用' : '停用'}</Pill>,
    },
    {
      title: '操作',
      width: 90,
      render: (_, r) => <Links items={[{ label: '编辑', onClick: () => openEditor(r) }]} />,
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="分销等级"
        extra={<Button type="primary" onClick={() => openEditor()}>新增等级</Button>}
      />

      <div className="xq-card xq-table">
        <Table
          rowKey="code"
          size="middle"
          loading={loading}
          columns={columns}
          dataSource={items}
          pagination={false}
        />
      </div>

      <Modal
        title={editing?.code ? `编辑等级 ${editing.code}` : '新增分销等级'}
        open={!!editing}
        onCancel={() => setEditing(null)}
        onOk={() => form.submit()}
        confirmLoading={saving}
        okText="保存"
        cancelText="取消"
      >
        <Form form={form} layout="vertical" onFinish={submit}>
          <Form.Item name="code" label="等级编码" rules={[{ required: true, message: '请填写等级编码' }, { pattern: /^[A-Za-z0-9]{1,16}$/, message: '仅支持字母与数字' }]}>
            <Input disabled={!!editing?.code} placeholder="如 D1" />
          </Form.Item>
          <Form.Item name="name" label="等级名称" rules={[{ required: true, message: '请填写等级名称' }]}>
            <Input placeholder="如 D1 推广员" />
          </Form.Item>
          <Form.Item name="coefficient" label="佣金系数" extra="1.100 表示商品比例基础上上浮 10%" rules={[{ required: true, message: '请填写佣金系数' }]}>
            <InputNumber min={0.1} max={5} step={0.05} precision={3} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="min_commission_amount" label="升级累计佣金门槛（分）">
            <InputNumber min={0} step={1000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="min_order_count" label="升级成交单数门槛">
            <InputNumber min={0} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="sort_order" label="排序">
            <InputNumber min={0} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="status" label="状态">
            <Select
              options={[
                { value: 'active', label: '启用' },
                { value: 'disabled', label: '停用' },
              ]}
            />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}
