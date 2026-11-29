import { useCallback, useEffect, useState } from 'react'
import { Alert, Button, Form, Input, InputNumber, Switch, message } from 'antd'
import {
  getAdminDistributionSettings,
  saveAdminDistributionSettings,
} from '../../api/admin'
import { PageHead } from '../../components/xq'

interface DistributionSettingsForm {
  enabled: boolean
  require_application_review: boolean
  levels_enabled: boolean
  share_requires_distributor: boolean
  invite_bind_required: boolean
  default_l1_bps: number
  default_l2_bps: number
  validity_days: number
  reason: string
}

const toForm = (values: Record<string, unknown>): Omit<DistributionSettingsForm, 'reason'> => ({
  enabled: Boolean(values['distribution.enabled'] ?? true),
  require_application_review: Boolean(values['distribution.require_application_review'] ?? true),
  levels_enabled: Boolean(values['distribution.levels_enabled'] ?? true),
  share_requires_distributor: Boolean(values['distribution.share_requires_distributor'] ?? false),
  invite_bind_required: Boolean(values['distribution.invite_bind_required'] ?? true),
  default_l1_bps: Number(values['distribution.default_l1_bps'] ?? 1000),
  default_l2_bps: Number(values['distribution.default_l2_bps'] ?? 500),
  validity_days: Number(values['distribution.validity_days'] ?? 0),
})

export function DistributionSettingsPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<DistributionSettingsForm>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await getAdminDistributionSettings()
      form.setFieldsValue({ ...toForm(result.values), reason: '' })
    } catch {
      messageApi.error('分销配置加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [form, messageApi])

  useEffect(() => { void load() }, [load])

  const submit = async (values: DistributionSettingsForm) => {
    setSaving(true)
    try {
      const result = await saveAdminDistributionSettings({
        enabled: values.enabled,
        require_application_review: values.require_application_review,
        levels_enabled: values.levels_enabled,
        share_requires_distributor: values.share_requires_distributor,
        invite_bind_required: values.invite_bind_required,
        default_l1_bps: values.default_l1_bps,
        default_l2_bps: values.default_l2_bps,
        validity_days: values.validity_days,
        reason: values.reason.trim(),
      })
      form.setFieldsValue({ ...toForm(result.values), reason: '' })
      messageApi.success('分销配置已保存并发布。')
    } catch {
      messageApi.error('保存失败，请稍后重试。')
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="分销配置" extra={<Button onClick={() => void load()} loading={loading}>刷新</Button>} />

      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="模块门禁与业务总开关"
        description="功能开关决定分销能力对哪些校区与端可见；这里的总开关决定分销业务是否开展。关闭总开关后，分享与领取会被拒绝，新订单不再产生分销佣金。"
      />

      <div className="xq-card" style={{ maxWidth: 620 }}>
        <Form form={form} layout="vertical" onFinish={submit}>
          <Form.Item name="enabled" label="分销业务总开关" valuePropName="checked">
            <Switch checkedChildren="开启" unCheckedChildren="关闭" />
          </Form.Item>
          <Form.Item name="require_application_review" label="分销员申请需人工审核" valuePropName="checked" extra="关闭后提交申请即自动成为分销员">
            <Switch checkedChildren="需要" unCheckedChildren="免审" />
          </Form.Item>
          <Form.Item name="invite_bind_required" label="申请必须填写邀请码绑定上级" valuePropName="checked">
            <Switch checkedChildren="必须" unCheckedChildren="可选" />
          </Form.Item>
          <Form.Item name="share_requires_distributor" label="仅分销员可生成分销分享" valuePropName="checked" extra="关闭时普通用户分享仍按推荐关系计佣">
            <Switch checkedChildren="仅分销员" unCheckedChildren="所有人" />
          </Form.Item>
          <Form.Item name="levels_enabled" label="启用分销等级系数" valuePropName="checked" extra="关闭后所有分销员按商品原始比例计佣">
            <Switch checkedChildren="启用" unCheckedChildren="停用" />
          </Form.Item>
          <Form.Item name="default_l1_bps" label="商品默认一级佣金比例（万分比）" rules={[{ required: true, message: '请填写一级比例' }]}>
            <InputNumber min={0} max={10000} step={50} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="default_l2_bps" label="商品默认二级佣金比例（万分比）" rules={[{ required: true, message: '请填写二级比例' }]}>
            <InputNumber min={0} max={10000} step={50} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="validity_days" label="分销员有效期（天）" extra="0 表示永久有效">
            <InputNumber min={0} max={3650} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="reason" label="变更原因" rules={[{ required: true, min: 4, message: '请填写至少 4 个字的变更原因' }]}>
            <Input.TextArea rows={2} placeholder="写入系统配置审计日志" />
          </Form.Item>
          <Button type="primary" htmlType="submit" loading={saving}>保存并发布</Button>
        </Form>
      </div>
    </div>
  )
}
