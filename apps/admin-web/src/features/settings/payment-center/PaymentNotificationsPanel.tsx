import { Button, Card, Checkbox, Form, Input, Modal, Switch, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  listNotificationRules,
  listNotificationTemplates,
  saveNotificationTemplate,
  updateNotificationRule,
  type ManagedNotificationRule,
  type ManagedNotificationTemplate,
} from '../../../api/admin'

const channelLabels: Record<string, string> = {
  in_app: '站内信',
  wechat_mini: '小程序订阅',
  wechat_oa: '公众号订阅',
  sms: '短信',
  push: 'App 推送',
  email: '邮件',
}
const channelLabel = (value: string) => channelLabels[value] ?? value
const isPaymentScene = (sceneCode: string) => /pay|payment|refund|split/i.test(sceneCode)

type NotificationFormValues = {
  enabled: boolean
  channels: string[]
  provider_templates: Record<string, string>
  reason: string
}

export function PaymentNotificationsPanel() {
  const [rules, setRules] = useState<ManagedNotificationRule[]>([])
  const [templates, setTemplates] = useState<ManagedNotificationTemplate[]>([])
  const [editing, setEditing] = useState<ManagedNotificationRule | null>(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<NotificationFormValues>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [ruleData, templateData] = await Promise.all([listNotificationRules(), listNotificationTemplates()])
      setRules(ruleData.items)
      setTemplates(templateData.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '支付通知配置加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const paymentRules = useMemo(() => rules.filter((rule) => isPaymentScene(rule.scene_code)), [rules])

  const templateFor = (rule: ManagedNotificationRule, channel: string) => templates.find((template) => (
    template.scene_code === rule.scene_code && template.channel === channel
  ))

  const providerTemplateId = (rule: ManagedNotificationRule, channel: string) => (
    rule.templates[channel]?.provider_template_id ?? templateFor(rule, channel)?.current_version?.provider_template_id ?? ''
  )

  const openEditor = (rule: ManagedNotificationRule) => {
    form.setFieldsValue({
      enabled: rule.enabled,
      channels: rule.channels,
      provider_templates: Object.fromEntries(rule.allowed_channels.map((channel) => [channel, providerTemplateId(rule, channel)])),
      reason: '',
    })
    setEditing(rule)
  }

  const save = async () => {
    if (!editing) return
    const rule = editing
    try {
      const values = await form.validateFields()
      setSaving(true)
      await updateNotificationRule(rule.scene_code, {
        enabled: values.enabled,
        channels: values.channels,
        expected_version: rule.lock_version,
        reason: values.reason.trim(),
      })
      const changes = rule.allowed_channels.flatMap((channel) => {
        const previous = providerTemplateId(rule, channel)
        const next = (values.provider_templates[channel] ?? '').trim()
        if (previous === next) return []
        const currentTemplate = templateFor(rule, channel)
        return [{
          scene_code: rule.scene_code,
          channel,
          subject: currentTemplate?.current_version?.subject || rule.default_template.subject,
          body: currentTemplate?.current_version?.body || rule.default_template.body,
          allowed_variables: rule.allowed_variables,
          provider_template_id: next || null,
          publish: true,
        }]
      })
      await Promise.all(changes.map((input) => saveNotificationTemplate(input)))
      messageApi.success('支付通知渠道与模板已保存。')
      setEditing(null)
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '支付通知配置保存失败。')
    } finally {
      setSaving(false)
    }
  }

  return <Card title="支付通知模板" extra={<Button onClick={() => void load()}>刷新</Button>}>
    {contextHolder}
    <Typography.Paragraph type="secondary">仅展示支付、退款与分账相关通知场景；其他通知仍在「消息推送」中维护。</Typography.Paragraph>
    <Table<ManagedNotificationRule>
      rowKey="scene_code"
      loading={loading}
      dataSource={paymentRules}
      pagination={false}
      columns={[
        {
          title: '通知场景',
          render: (_, rule) => <><strong>{rule.name}</strong><div><Typography.Text type="secondary">{rule.scene_code}</Typography.Text></div></>,
        },
        {
          title: '通知渠道',
          render: (_, rule) => rule.channels.length ? rule.channels.map((channel) => <Tag key={channel}>{channelLabel(channel)}</Tag>) : '未启用',
        },
        {
          title: '模板 ID',
          render: (_, rule) => {
            const configured = rule.allowed_channels.filter((channel) => providerTemplateId(rule, channel))
            return configured.length ? configured.map((channel) => <Tag key={channel}>{channelLabel(channel)}：{providerTemplateId(rule, channel)}</Tag>) : <Typography.Text type="secondary">使用默认内容</Typography.Text>
          },
        },
        {
          title: '状态',
          dataIndex: 'enabled',
          width: 90,
          render: (enabled: boolean) => <Tag color={enabled ? 'success' : 'default'}>{enabled ? '启用' : '停用'}</Tag>,
        },
        { title: '操作', width: 90, render: (_, rule) => <Button type="link" onClick={() => openEditor(rule)}>编辑</Button> },
      ]}
    />
    <Modal
      title={editing ? `编辑通知：${editing.name}` : '编辑通知'}
      open={Boolean(editing)}
      onCancel={() => setEditing(null)}
      onOk={() => void save()}
      okText="保存"
      confirmLoading={saving}
      destroyOnHidden
    >
      {editing && <Form form={form} layout="vertical">
        <Form.Item name="enabled" label="启用通知场景" valuePropName="checked"><Switch /></Form.Item>
        <Form.Item name="channels" label="通知渠道">
          <Checkbox.Group options={editing.allowed_channels.map((channel) => ({ value: channel, label: channelLabel(channel) }))} />
        </Form.Item>
        {editing.allowed_channels.map((channel) => <Form.Item
          key={channel}
          name={['provider_templates', channel]}
          label={`${channelLabel(channel)}模板 ID`}
          extra={channel.startsWith('wechat') ? '填写微信后台的模板 ID；留空表示不绑定服务商模板。' : '无需服务商模板时可留空。'}
        >
          <Input maxLength={160} placeholder="留空使用默认通知内容" />
        </Form.Item>)}
        <Form.Item name="reason" label="修改原因" rules={[{ required: true, min: 4, max: 500, message: '请填写至少 4 个字的修改原因。' }]}>
          <Input.TextArea rows={2} maxLength={500} showCount />
        </Form.Item>
      </Form>}
    </Modal>
  </Card>
}
