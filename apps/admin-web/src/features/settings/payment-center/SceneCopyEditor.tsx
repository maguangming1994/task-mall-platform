import { Button, Card, Form, Input, Select, Space, Table, Typography, message } from 'antd'
import { useEffect, useState } from 'react'
import {
  getPaymentScenes,
  savePaymentScene,
  type PaymentScene,
  type PaymentSceneChannel,
} from '../../../api/admin'
import { PaymentRecentFields, paymentRecentPayload, type PaymentRecentValues } from './RecentFields'

export function SceneCopyEditor() {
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
      messageApi.error(error instanceof Error ? error.message : '支付场景文案加载失败。')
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
      messageApi.success(`「${updated.name}」选项文案已保存。`)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '选项文案保存失败。')
    } finally {
      setSaving(false)
    }
  }

  return <Card
    title="支付选项文案"
    extra={<Select
      aria-label="选择文案场景"
      style={{ width: 280 }}
      value={selected || undefined}
      placeholder="选择支付场景"
      onChange={setSelected}
      options={scenes.map((scene) => ({ value: scene.scene, label: `${scene.name}（${scene.scene}）` }))}
    />}
  >
    {contextHolder}
    <Typography.Paragraph type="secondary">留空时使用系统默认文案；保存会提交当前场景的完整渠道配置。</Typography.Paragraph>
    <Table<PaymentSceneChannel>
      rowKey="channel"
      loading={loading}
      pagination={false}
      dataSource={currentScene?.channels ?? []}
      columns={[
        {
          title: '支付渠道',
          dataIndex: 'default_label',
          width: 180,
          render: (label: string, row) => <Space direction="vertical" size={0}>
            <span>{label || row.channel}</span>
            <Typography.Text type="secondary">{row.channel}</Typography.Text>
          </Space>,
        },
        {
          title: '选项名称',
          dataIndex: 'label',
          render: (label: string, row) => <Input
            value={label}
            placeholder={row.default_label}
            maxLength={80}
            onChange={(event) => updateChannel(row, { label: event.target.value })}
          />,
        },
        {
          title: '补充说明',
          dataIndex: 'subtitle',
          render: (subtitle: string, row) => <Input
            value={subtitle}
            placeholder="选填，展示在支付选项下方"
            maxLength={160}
            onChange={(event) => updateChannel(row, { subtitle: event.target.value })}
          />,
        },
        {
          title: '不可用原因',
          dataIndex: 'unavailable_reason',
          render: (reason: string, row) => <Input
            value={reason}
            placeholder="选填，渠道不可用时展示"
            maxLength={160}
            onChange={(event) => updateChannel(row, { unavailable_reason: event.target.value })}
          />,
        },
      ]}
    />
    <Form form={form} layout="vertical" style={{ maxWidth: 760, marginTop: 16 }}>
      <PaymentRecentFields />
    </Form>
    <Button type="primary" loading={saving} disabled={!currentScene} onClick={() => void save()}>保存当前场景文案</Button>
  </Card>
}
