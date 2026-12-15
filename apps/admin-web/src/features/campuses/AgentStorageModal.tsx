import { Alert, Button, Form, Input, Modal, Spin, Switch, message } from 'antd'
import { useEffect, useState } from 'react'
import { ApiError, verifyAdminRecent } from '../../api/admin'
import {
  getAgentStorage,
  testAgentStorage,
  updateAgentStorage,
  type AgentStorageConfig,
  type AgentStorageInput,
  type AgentStorageScope,
} from '../../api/agentStorage'
import { SecretRevealButton } from '../settings/SecretRevealButton'

export interface AgentStorageTarget {
  id: string
  display_name: string
}

type StorageForm = {
  enabled: boolean
  endpoint?: string
  region?: string
  bucket?: string
  private_bucket?: string
  public_base_url?: string
  access_key?: string
  secret_key?: string
  current_password: string
  mfa_code?: string
}

const scopeHints: Record<AgentStorageScope, { title: string; description: string }> = {
  region: {
    title: '启用后，该经销商负责学校的小程序与后台图片会写入其独立 COS。',
    description: '未配置或未启用的经销商，会按区县→市→省回退到上级代理的 COS，仍无可用配置时使用平台默认存储。密钥仅平台超管可维护，留空表示沿用已保存的密钥；启用保存时会自动做一次连通性校验。',
  },
  campus: {
    title: '启用后，该校园代理负责学校的小程序与后台图片会写入其独立 COS。',
    description: '未配置或未启用的校园代理，会继续回退到所属市级→省级经销商 COS（不经过区县级），仍无可用配置时使用平台默认存储。密钥仅平台超管可维护，留空表示沿用已保存的密钥；启用保存时会自动做一次连通性校验。',
  },
}

export function AgentStorageModal({ scope, agent, requiresMfa, onClose }: {
  scope: AgentStorageScope
  agent: AgentStorageTarget | null
  requiresMfa: boolean
  onClose: () => void
}) {
  const [form] = Form.useForm<StorageForm>()
  const [data, setData] = useState<AgentStorageConfig | null>(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const applyData = (result: AgentStorageConfig) => {
    setData(result)
    form.setFieldsValue({
      enabled: result.enabled,
      endpoint: result.endpoint ?? undefined,
      region: result.region ?? undefined,
      bucket: result.bucket ?? undefined,
      private_bucket: result.private_bucket ?? undefined,
      public_base_url: result.public_base_url ?? undefined,
      access_key: undefined,
      secret_key: undefined,
      current_password: '',
      mfa_code: '',
    })
  }

  useEffect(() => {
    if (!agent) return
    setData(null)
    form.resetFields()
    setLoading(true)
    getAgentStorage(scope, agent.id)
      .then((result) => applyData(result))
      .catch((error) => messageApi.error(error instanceof ApiError ? error.message : '代理 COS 存储配置加载失败。'))
      .finally(() => setLoading(false))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [agent?.id, scope])

  const buildInput = (values: StorageForm): AgentStorageInput => ({
    enabled: values.enabled ?? false,
    endpoint: values.endpoint?.trim() || null,
    region: values.region?.trim() || null,
    bucket: values.bucket?.trim() || null,
    private_bucket: values.private_bucket?.trim() || null,
    public_base_url: values.public_base_url?.trim() || null,
    ...(values.access_key?.trim() ? { access_key: values.access_key.trim() } : {}),
    ...(values.secret_key?.trim() ? { secret_key: values.secret_key.trim() } : {}),
  })

  const save = async (values: StorageForm) => {
    if (!agent) return
    setSaving(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code || undefined)
      applyData(await updateAgentStorage(scope, agent.id, buildInput(values)))
      messageApi.success('代理 COS 存储配置已保存。')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '代理 COS 存储配置保存失败。')
    } finally {
      setSaving(false)
    }
  }

  const runTest = async () => {
    if (!agent) return
    let values: Partial<StorageForm>
    try {
      values = await form.validateFields(['current_password', 'mfa_code'])
    } catch {
      return
    }
    setSaving(true)
    try {
      await verifyAdminRecent(values.current_password ?? '', values.mfa_code || undefined)
      const result = await testAgentStorage(scope, agent.id)
      messageApi.success(result.message || '代理 COS 连接正常。')
      applyData(await getAgentStorage(scope, agent.id))
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '代理 COS 连接测试失败。')
    } finally {
      setSaving(false)
    }
  }

  const close = () => {
    setData(null)
    form.resetFields()
    onClose()
  }

  const hint = scopeHints[scope]

  return <>
    {contextHolder}
    <Modal
      title={`代理 COS 存储${agent ? ` · ${agent.display_name}` : ''}`}
      open={Boolean(agent)}
      onCancel={close}
      width={760}
      destroyOnHidden
      footer={[
        <Button key="test" onClick={() => void runTest()} loading={saving} disabled={loading || !data?.configured || !data?.enabled}>测试连接</Button>,
        <Button key="cancel" onClick={close}>取消</Button>,
        <Button key="save" type="primary" loading={saving} disabled={loading} onClick={() => form.submit()}>验证并保存</Button>,
      ]}
    >
      <Alert showIcon type="info" title={hint.title} description={hint.description} style={{ marginBottom: 16 }} />
      {data?.last_test_message && <Alert
        showIcon
        type={data.last_test_status === 'success' ? 'success' : 'warning'}
        title={`最近测试：${data.last_tested_at ? new Date(data.last_tested_at).toLocaleString('zh-CN') : '尚未测试'}`}
        description={data.last_test_message}
        style={{ marginBottom: 16 }}
      />}
      <Spin spinning={loading}>
        <Form form={form} layout="vertical" onFinish={save}>
          <Form.Item name="enabled" label="启用独立 COS 存储" valuePropName="checked"><Switch /></Form.Item>
          <div className="campus-form-grid">
            <Form.Item name="endpoint" label="Endpoint" rules={[{ type: 'url', message: '请输入 HTTPS 地址' }]}><Input placeholder="https://cos.ap-guangzhou.myqcloud.com" /></Form.Item>
            <Form.Item name="region" label="Region"><Input placeholder="ap-guangzhou" /></Form.Item>
            <Form.Item name="bucket" label="公共素材桶"><Input placeholder="agent-public-1250000000" /></Form.Item>
            <Form.Item name="private_bucket" label="私有文件桶"><Input placeholder="agent-private-1250000000" /></Form.Item>
          </div>
          <Form.Item name="public_base_url" label="公共访问域名" rules={[{ type: 'url', message: '请输入合法访问地址' }]}><Input placeholder="https://agent-public-1250000000.cos.ap-guangzhou.myqcloud.com" /></Form.Item>
          <div className="campus-form-grid">
            <Form.Item name="access_key" label={`SecretId${data?.access_key_configured ? `（已配置 ${data.access_key_masked ?? ''}）` : ''}`}><Input autoComplete="off" placeholder={data?.access_key_configured ? '留空则不修改' : '请输入 SecretId'} /></Form.Item>
            <Form.Item name="secret_key" label={`SecretKey${data?.secret_key_configured ? '（已配置）' : ''}`}><Input.Password autoComplete="new-password" placeholder={data?.secret_key_configured ? '留空则不修改' : '请输入 SecretKey'} /></Form.Item>
          </div>
          <div className="campus-form-grid">
            <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true }]}><Input.Password autoComplete="current-password" /></Form.Item>
            {requiresMfa && <Form.Item name="mfa_code" label="动态验证码或恢复码" rules={[{ required: true }]}><Input autoComplete="one-time-code" /></Form.Item>}
          </div>
          {agent && <SecretRevealButton
            provider="agent_cos"
            agent={agent.id}
            label="查看已保存的完整 COS 参数"
            fields={[
              { key: 'access_key', label: 'SecretId' },
              { key: 'secret_key', label: 'SecretKey' },
              { key: 'endpoint', label: 'Endpoint' },
              { key: 'region', label: 'Region' },
              { key: 'bucket', label: '公共素材桶' },
              { key: 'private_bucket', label: '私有文件桶' },
              { key: 'public_base_url', label: '公共访问域名' },
            ]}
          />}
        </Form>
      </Spin>
    </Modal>
  </>
}
