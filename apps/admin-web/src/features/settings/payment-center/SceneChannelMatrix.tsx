import { Button, Card, Form, InputNumber, Radio, Select, Space, Switch, Table, Typography, message } from 'antd'
import { useEffect, useState } from 'react'
import {
  getPaymentScenes,
  savePaymentScene,
  type PaymentScene,
  type PaymentSceneChannel,
} from '../../../api/admin'
import { PaymentRecentFields, paymentRecentPayload, type PaymentRecentValues } from './RecentFields'

export function SceneChannelMatrix() {
  const [form] = Form.useForm<PaymentRecentValues>()
  const [scenes, setScenes] = useState<PaymentScene[]>([])
  const [selected, setSelected] = useState('')
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const load = async () => {
    setLoading(true)
    try {
      const result = await getPaymentScenes()
      setScenes(result.scenes)
      setSelected((current) => result.scenes.some((scene) => scene.scene === current) ? current : result.scenes[0]?.scene ?? '')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '支付场景加载失败。')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void load()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const currentScene = scenes.find((scene) => scene.scene === selected)

  const updateChannel = (target: PaymentSceneChannel, patch: Partial<PaymentSceneChannel>) => {
    setScenes((current) => current.map((scene) => scene.scene === selected ? {
      ...scene,
      channels: scene.channels.map((channel) => channel.channel === target.channel ? { ...channel, ...patch } : channel),
    } : scene))
  }

  const selectDefault = (channelCode: string) => {
    setScenes((current) => current.map((scene) => scene.scene === selected ? {
      ...scene,
      channels: scene.channels.map((channel) => ({ ...channel, is_default: channel.channel === channelCode })),
    } : scene))
  }

  const save = async () => {
    if (!currentScene) return
    try {
      const values = await form.validateFields()
      setSaving(true)
      const updated = await savePaymentScene(currentScene.scene, {
        channels: currentScene.channels.map((channel) => ({
          channel: channel.channel,
          enabled: channel.enabled,
          is_default: channel.is_default,
          sort_order: channel.sort_order,
          label: channel.label,
          subtitle: channel.subtitle,
          unavailable_reason: channel.unavailable_reason,
        })),
        ...paymentRecentPayload(values),
      })
      setScenes((current) => current.map((scene) => scene.scene === updated.scene ? updated : scene))
      form.setFieldsValue({ reason: '', current_password: '', mfa_code: '' })
      messageApi.success(`「${updated.name}」支付渠道已保存。`)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '支付渠道保存失败。')
    } finally {
      setSaving(false)
    }
  }

  return <Card
    title="场景支付渠道"
    extra={<Select
      aria-label="选择支付场景"
      style={{ width: 280 }}
      value={selected || undefined}
      placeholder="选择支付场景"
      onChange={setSelected}
      options={scenes.map((scene) => ({ value: scene.scene, label: `${scene.name}（${scene.scene}）` }))}
    />}
  >
    {contextHolder}
    <Table<PaymentSceneChannel>
      rowKey="channel"
      loading={loading}
      pagination={false}
      dataSource={currentScene?.channels ?? []}
      columns={[
        {
          title: '支付渠道',
          dataIndex: 'default_label',
          render: (label: string, row) => <Space direction="vertical" size={0}>
            <span>{label || row.channel}</span>
            <Typography.Text type="secondary">{row.channel}</Typography.Text>
          </Space>,
        },
        {
          title: '启用',
          dataIndex: 'enabled',
          width: 100,
          render: (enabled: boolean, row) => <Switch checked={enabled} onChange={(checked) => updateChannel(row, { enabled: checked })} />,
        },
        {
          title: '默认渠道',
          dataIndex: 'is_default',
          width: 110,
          render: (isDefault: boolean, row) => <Radio checked={isDefault} onChange={() => selectDefault(row.channel)} aria-label={`设为默认${row.default_label}`} />,
        },
        {
          title: '排序',
          dataIndex: 'sort_order',
          width: 130,
          render: (sortOrder: number, row) => <InputNumber min={0} value={sortOrder} onChange={(value) => updateChannel(row, { sort_order: Number(value ?? 0) })} />,
        },
      ]}
    />
    <Form form={form} layout="vertical" style={{ maxWidth: 760, marginTop: 16 }}>
      <PaymentRecentFields />
    </Form>
    <Button type="primary" loading={saving} disabled={!currentScene} onClick={() => void save()}>保存当前场景</Button>
  </Card>
}
