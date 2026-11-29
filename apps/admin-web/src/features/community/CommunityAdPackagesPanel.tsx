import { PlusOutlined } from '@ant-design/icons'
import { Button, Form, Input, InputNumber, Modal, Popconfirm, Select, Space, Switch, Table, Tag, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  createCommunityAdPackage,
  disableCommunityAdPackage,
  listCommunityAdPackages,
  updateCommunityAdPackage,
  type CommunityAdPackage,
  type CommunityAdScene,
} from '../../api/admin'
import { formatMoney, sceneOptions } from './communityPromotionShared'

interface PackageFormValues {
  scene: CommunityAdScene
  name: string
  days: number
  price_yuan: number
  enabled: boolean
  sort_order: number
}

export function CommunityAdPackagesPanel() {
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<CommunityAdPackage[]>([])
  const [sceneFilter, setSceneFilter] = useState<CommunityAdScene | undefined>(undefined)
  const [loading, setLoading] = useState(false)
  const [busyId, setBusyId] = useState('')
  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<CommunityAdPackage | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<PackageFormValues>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCommunityAdPackages(sceneFilter)
      setItems(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '套餐列表加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [sceneFilter, messageApi])

  useEffect(() => { void load() }, [load])

  const openCreate = () => {
    setEditing(null)
    form.resetFields()
    form.setFieldsValue({ scene: sceneFilter ?? 'post_pin', name: '', days: 7, price_yuan: 9.9, enabled: true, sort_order: 0 })
    setModalOpen(true)
  }

  const openEdit = (item: CommunityAdPackage) => {
    setEditing(item)
    form.resetFields()
    form.setFieldsValue({
      scene: item.scene,
      name: item.name,
      days: item.days,
      price_yuan: item.price_cents / 100,
      enabled: item.enabled,
      sort_order: item.sort_order,
    })
    setModalOpen(true)
  }

  const submit = async (values: PackageFormValues) => {
    setSaving(true)
    try {
      const input = {
        scene: values.scene,
        name: values.name.trim(),
        days: values.days,
        price_cents: Math.round(values.price_yuan * 100),
        enabled: values.enabled,
        sort_order: values.sort_order,
      }
      if (editing) await updateCommunityAdPackage(editing.id, input)
      else await createCommunityAdPackage(input)
      messageApi.success(editing ? '套餐已更新。' : '套餐已创建。')
      setModalOpen(false)
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '保存套餐失败，请稍后重试。')
    } finally {
      setSaving(false)
    }
  }

  const toggle = async (item: CommunityAdPackage) => {
    setBusyId(item.id)
    try {
      if (item.enabled) {
        await disableCommunityAdPackage(item.id)
      } else {
        await updateCommunityAdPackage(item.id, {
          scene: item.scene,
          name: item.name,
          days: item.days,
          price_cents: item.price_cents,
          enabled: true,
          sort_order: item.sort_order,
        })
      }
      messageApi.success(item.enabled ? '套餐已停用。' : '套餐已启用。')
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '操作失败，请稍后重试。')
    } finally {
      setBusyId('')
    }
  }

  const columns: ColumnsType<CommunityAdPackage> = [
    {
      title: '场景',
      dataIndex: 'scene',
      width: 160,
      render: (_, item) => <Tag color={item.scene === 'post_pin' ? 'blue' : 'purple'}>{item.scene_label}</Tag>,
    },
    { title: '套餐名称', dataIndex: 'name' },
    { title: '天数', dataIndex: 'days', width: 90, render: (value: number) => `${value} 天` },
    { title: '价格', dataIndex: 'price_cents', width: 120, render: (value: number) => formatMoney(value) },
    {
      title: '状态',
      dataIndex: 'enabled',
      width: 100,
      render: (value: boolean) => value ? <Tag color="green">启用中</Tag> : <Tag>已停用</Tag>,
    },
    { title: '排序', dataIndex: 'sort_order', width: 80 },
    {
      title: '操作',
      width: 160,
      render: (_, item) => <Space size={0}>
        <Button type="link" size="small" onClick={() => openEdit(item)}>编辑</Button>
        <Popconfirm
          title={item.enabled ? '停用后用户端将不再展示该套餐，确认停用？' : '确认启用该套餐？'}
          okText="确认"
          cancelText="取消"
          onConfirm={() => void toggle(item)}
        >
          <Button type="link" size="small" danger={item.enabled} loading={busyId === item.id}>
            {item.enabled ? '停用' : '启用'}
          </Button>
        </Popconfirm>
      </Space>,
    },
  ]

  return <>
    {contextHolder}
    <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
      <Select
        allowClear
        placeholder="全部场景"
        value={sceneFilter}
        onChange={(value?: CommunityAdScene) => setSceneFilter(value)}
        options={sceneOptions}
        style={{ minWidth: 160 }}
      />
      <span className="grow" />
      <Button type="primary" icon={<PlusOutlined />} onClick={openCreate}>新增套餐</Button>
    </div>

    <div className="xq-card xq-table">
      <Table<CommunityAdPackage>
        rowKey="id"
        size="middle"
        loading={loading}
        columns={columns}
        dataSource={items}
        pagination={false}
        locale={{ emptyText: '暂无套餐，点击「新增套餐」创建。' }}
      />
    </div>

    <Modal
      title={editing ? '编辑套餐' : '新增套餐'}
      open={modalOpen}
      onCancel={() => setModalOpen(false)}
      onOk={() => form.submit()}
      confirmLoading={saving}
      okText="保存"
      cancelText="取消"
      width={620}
      forceRender
    >
      <Form form={form} layout="vertical" onFinish={submit}>
        <Form.Item name="scene" label="场景" rules={[{ required: true, message: '请选择场景' }]}>
          <Select options={sceneOptions} />
        </Form.Item>
        <Form.Item name="name" label="套餐名称" rules={[{ required: true, whitespace: true, message: '请输入套餐名称' }, { max: 60, message: '套餐名称不能超过 60 个字' }]}>
          <Input maxLength={60} placeholder="例如：7 天帖子置顶" />
        </Form.Item>
        <Space size={16} style={{ display: 'flex' }} wrap>
          <Form.Item name="days" label="天数" rules={[{ required: true, message: '请输入天数' }]}>
            <InputNumber min={1} max={365} precision={0} style={{ width: 160 }} addonAfter="天" />
          </Form.Item>
          <Form.Item name="price_yuan" label="价格（元）" extra="提交时自动转换为分" rules={[{ required: true, message: '请输入价格' }]}>
            <InputNumber min={0.01} max={1000000} precision={2} step={0.01} addonBefore="¥" style={{ width: 200 }} />
          </Form.Item>
          <Form.Item name="sort_order" label="排序" extra="越小越靠前">
            <InputNumber min={0} max={9999} precision={0} style={{ width: 140 }} />
          </Form.Item>
        </Space>
        <Form.Item name="enabled" label="启用状态" valuePropName="checked">
          <Switch checkedChildren="启用" unCheckedChildren="停用" />
        </Form.Item>
      </Form>
    </Modal>
  </>
}
