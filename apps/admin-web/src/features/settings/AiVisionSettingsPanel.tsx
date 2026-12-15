import { Alert, Button, Checkbox, Form, Input, InputNumber, Space, Switch, Tag, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError, getAiVisionSettings, saveAiVisionSettings, testAiVisionSettings, verifyAdminRecent,
  type AiVisionSettings,
} from '../../api/admin'
import { SecretRevealButton } from './SecretRevealButton'

type FormValues = {
  enabled: boolean
  base_url: string
  model: string
  api_key?: string
  clear_secret: boolean
  timeout_seconds: number
  reason: string
  current_password: string
  mfa_code?: string
}

const defaults: FormValues = {
  enabled: false,
  base_url: 'https://dashscope.aliyuncs.com/compatible-mode/v1',
  model: 'qwen3-vl-plus',
  api_key: '',
  clear_secret: false,
  timeout_seconds: 45,
  reason: '',
  current_password: '',
  mfa_code: '',
}

/**
 * AI 视觉模型配置：素材包分析用它给图片自动分类。
 * 保存在后台即生效（热更新），密钥加密存库、默认只显示掩码。
 */
export function AiVisionSettingsPanel() {
  const [form] = Form.useForm<FormValues>()
  const [settings, setSettings] = useState<AiVisionSettings | null>(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [testing, setTesting] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const value = await getAiVisionSettings()
      setSettings(value)
      form.setFieldsValue({
        ...defaults,
        enabled: value.enabled,
        base_url: value.base_url || defaults.base_url,
        model: value.model || defaults.model,
        timeout_seconds: value.timeout_seconds,
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : 'AI 视觉配置加载失败。')
    } finally {
      setLoading(false)
    }
  }, [form, messageApi])

  useEffect(() => { void load() }, [load])

  const verify = async () => {
    const values = await form.validateFields(['current_password', 'mfa_code'])
    await verifyAdminRecent(values.current_password, values.mfa_code?.trim() || undefined)
  }

  const save = async () => {
    try {
      const values = await form.validateFields()
      setSaving(true)
      await verifyAdminRecent(values.current_password, values.mfa_code?.trim() || undefined)
      const input: Record<string, unknown> = {
        enabled: values.enabled,
        base_url: values.base_url.trim(),
        model: values.model.trim(),
        clear_secret: values.clear_secret,
        timeout_seconds: values.timeout_seconds,
        reason: values.reason.trim(),
      }
      if (values.api_key?.trim()) input.api_key = values.api_key.trim()
      const updated = await saveAiVisionSettings(input)
      setSettings(updated)
      form.setFieldsValue({ api_key: '', clear_secret: false, reason: '', current_password: '', mfa_code: '' })
      messageApi.success('AI 视觉配置已保存，素材包分析立即使用新配置。')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : 'AI 视觉配置保存失败。')
    } finally {
      setSaving(false)
    }
  }

  const test = async () => {
    try {
      await verify()
      setTesting(true)
      const result = await testAiVisionSettings()
      if (result.ok) messageApi.success(result.message)
      else messageApi.error(result.message)
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '测试失败，请稍后重试。')
    } finally {
      setTesting(false)
    }
  }

  return <Form form={form} layout="vertical" initialValues={defaults} disabled={loading}>
    {contextHolder}
    <Alert
      showIcon type="info"
      message="素材包分析用的多模态视觉模型"
      description="发布人给一批图片后，由该模型逐图判断类别（门头 / 菜单 / 收银台…）。保存后立即生效，不用改服务器环境变量或重启；留空则回退到环境变量 AI_VISION_*。"
    />
    <section className="third-party-section">
      <Space wrap style={{ marginBottom: 16 }}>
        <Tag color={settings?.ready ? 'success' : 'warning'}>{settings?.ready ? '可用于素材包分析' : '待配置'}</Tag>
        {settings?.api_key.configured && <Tag color="success">Key {settings.api_key.masked}（{settings.api_key.source === 'backend' ? '后台保存' : '环境变量'}）</Tag>}
        {settings?.last_test_status && <Tag color={settings.last_test_status === 'success' ? 'success' : 'error'}>最近测试：{settings.last_test_status === 'success' ? '成功' : '失败'}</Tag>}
      </Space>
      <Form.Item name="enabled" label="启用素材包 AI 自动分类" valuePropName="checked" extra="关闭后仍可在素材包分析里手动填写类别。"><Switch /></Form.Item>
      <Form.Item name="base_url" label="服务地址（OpenAI 兼容）" rules={[{ required: true, type: 'url', message: '请输入完整服务地址。' }]} extra="阿里云百炼：https://dashscope.aliyuncs.com/compatible-mode/v1"><Input maxLength={255} /></Form.Item>
      <div className="third-party-two-column">
        <Form.Item name="model" label="视觉模型名称" rules={[{ required: true, message: '请输入模型名称。' }]} extra="默认 qwen3-vl-plus（已实测可用）；若账号开通了 qwen-vl-max 系列也可填写。"><Input maxLength={120} /></Form.Item>
        <Form.Item name="timeout_seconds" label="请求超时" rules={[{ required: true }]}><InputNumber min={5} max={120} addonAfter="秒" style={{ width: '100%' }} /></Form.Item>
      </div>
      <Form.Item name="api_key" label="API Key" extra="密钥默认脱敏，留空表示保留当前值；超级管理员可点下方按钮核对明文。"><Input.Password autoComplete="new-password" maxLength={500} placeholder="sk-..." /></Form.Item>
      {settings?.api_key.configured && <Form.Item name="clear_secret" valuePropName="checked"><Checkbox>清除已保存的 API Key</Checkbox></Form.Item>}
      <SecretRevealButton
        provider="ai_vision"
        label="查看完整 AI 视觉参数"
        fields={[
          { key: 'base_url', label: '服务地址', env: 'AI_VISION_BASE_URL' },
          { key: 'model', label: '视觉模型', env: 'AI_VISION_MODEL' },
          { key: 'api_key', label: 'API Key', env: 'AI_VISION_API_KEY' },
        ]}
      />
      <Form.Item name="reason" label="变更原因" rules={[{ required: true, min: 4, message: '请填写至少 4 个字的变更原因。' }]}><Input maxLength={500} placeholder="如：接入百炼 qwen3-vl-plus 用于素材分类" /></Form.Item>
      <div className="third-party-two-column">
        <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true, message: '请输入当前管理员密码。' }]}><Input.Password autoComplete="current-password" /></Form.Item>
        <Form.Item name="mfa_code" label="MFA 验证码（如已开启）"><Input maxLength={12} /></Form.Item>
      </div>
      {settings?.last_test_message && <Alert showIcon type={settings.last_test_status === 'success' ? 'success' : 'warning'} message={settings.last_test_message} style={{ marginBottom: 16 }} />}
      <Space>
        <Button type="primary" loading={saving} onClick={() => void save()}>保存配置</Button>
        <Button loading={testing} onClick={() => void test()}>测试连接</Button>
      </Space>
    </section>
  </Form>
}
