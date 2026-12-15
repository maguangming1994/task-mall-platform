import { CopyOutlined, EyeOutlined } from '@ant-design/icons'
import { Alert, Button, Modal, Space, Tag, Typography, message } from 'antd'
import { useState } from 'react'
import {
  ApiError,
  revealSettingsSecrets,
  type RevealedSecrets,
  type RevealableSecretProvider,
} from '../../api/admin'

export interface SecretFieldMeta {
  key: string
  label: string
  /** 复制为本地 .env 时使用的变量名；证书等文件类字段留空。 */
  env?: string
}

/** 小票机/打印机类记录共用的回显字段。 */
export const PRINTER_SECRET_FIELDS: SecretFieldMeta[] = [
  { key: 'vendor', label: '厂商' },
  { key: 'sn', label: '设备 SN' },
  { key: 'username', label: '账号 user' },
  { key: 'paper_width', label: '纸宽' },
  { key: 'secret', label: '密钥（ukey / APPKEY / appsecret）' },
]

interface SecretRevealButtonProps {
  provider?: RevealableSecretProvider
  fields: SecretFieldMeta[]
  storageProvider?: string
  agent?: string
  /** 记录级密钥（如打印机）使用自定义读取器，替代统一 provider 接口。 */
  loader?: () => Promise<RevealedSecrets>
  label?: string
}

const sourceLabels: Record<string, string> = {
  backend: '后台保存',
  env: '环境变量',
  configuration: '配置项',
  none: '未配置',
}

/**
 * 第三方服务密钥明文回显。
 *
 * 设置页默认只展示掩码；点击后由超级管理员主动读取明文，用于把线上参数
 * 复制到本地 .env 测试。后端每次调用都会写审计日志，且日志不含密钥值。
 */
export function SecretRevealButton({ provider, fields, storageProvider, agent, loader, label = '查看完整密钥' }: SecretRevealButtonProps) {
  const [open, setOpen] = useState(false)
  const [loading, setLoading] = useState(false)
  const [data, setData] = useState<RevealedSecrets | null>(null)
  const [messageApi, contextHolder] = message.useMessage()

  const load = async () => {
    if (!loader && !provider) {
      messageApi.error('缺少密钥读取配置。')
      return
    }
    setLoading(true)
    try {
      setData(loader
        ? await loader()
        : await revealSettingsSecrets({ provider: provider as RevealableSecretProvider, storage_provider: storageProvider, agent }))
      setOpen(true)
    } catch (error) {
      const denied = error instanceof ApiError && error.status === 403
      messageApi.error(denied ? '仅超级管理员可查看完整密钥。' : '读取失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }

  const copy = async (value: string, tip = '已复制') => {
    try {
      await navigator.clipboard.writeText(value)
      messageApi.success(tip)
    } catch {
      messageApi.error('复制失败，请手动选中文本复制。')
    }
  }

  const envSnippet = () => fields
    .filter((field) => field.env)
    .map((field) => {
      const value = data?.fields[field.key]?.value ?? ''
      return `${field.env}=${value}`
    })
    .join('\n')

  return (
    <>
      {contextHolder}
      <Button size="small" icon={<EyeOutlined />} loading={loading} onClick={() => void load()}>{label}</Button>
      <Modal
        open={open}
        onCancel={() => setOpen(false)}
        width={720}
        title="已保存的完整参数"
        footer={<Space>
          <Button onClick={() => void copy(envSnippet(), '已复制 .env 片段')}>复制 .env 片段</Button>
          <Button type="primary" onClick={() => setOpen(false)}>关闭</Button>
        </Space>}
      >
        <Alert
          type="warning"
          showIcon
          style={{ marginBottom: 16 }}
          message="仅超级管理员可见，本次查看已写入审计日志。请勿在共享屏幕或录屏环境下展开。"
        />
        <Space direction="vertical" size={14} style={{ width: '100%' }}>
          {fields.map((field) => {
            const item = data?.fields[field.key]
            const value = item?.value ?? ''
            return (
              <div key={field.key}>
                <Space size={8} style={{ marginBottom: 6 }} wrap>
                  <Typography.Text strong>{field.label}</Typography.Text>
                  <Tag color={value ? 'success' : 'default'}>{sourceLabels[item?.source ?? 'none'] ?? item?.source}</Tag>
                  {field.env && <Typography.Text type="secondary" code>{field.env}</Typography.Text>}
                </Space>
                {value ? (
                  <Space.Compact style={{ width: '100%' }} block>
                    <Typography.Text
                      copyable={false}
                      style={{
                        flex: 1,
                        display: 'block',
                        padding: '5px 11px',
                        border: '1px solid #d9d9d9',
                        borderRight: 'none',
                        borderRadius: '6px 0 0 6px',
                        background: '#fafafa',
                        fontFamily: 'monospace',
                        fontSize: 12,
                        wordBreak: 'break-all',
                        maxHeight: 120,
                        overflow: 'auto',
                        whiteSpace: field.key === 'merchant_certificate' || field.key === 'merchant_private_key' || field.key === 'platform_certificate' ? 'pre' : 'normal',
                      }}
                    >
                      {value}
                    </Typography.Text>
                    <Button icon={<CopyOutlined />} onClick={() => void copy(value)}>复制</Button>
                  </Space.Compact>
                ) : (
                  <Typography.Text type="secondary">未配置</Typography.Text>
                )}
              </div>
            )
          })}
        </Space>
      </Modal>
    </>
  )
}
