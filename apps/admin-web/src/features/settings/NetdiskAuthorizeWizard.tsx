import { Alert, Button, Form, Input, Modal, Space, Steps, message } from 'antd'
import { useState } from 'react'
import {
  ApiError, exchangeNetdiskCode, getNetdiskAuthorizeUrl, verifyAdminRecent,
  type NetdiskAccount, type NetdiskAuthorizeLink,
} from '../../api/admin'

/**
 * 网盘授权向导：打开阿里云盘官方登录页扫码/登录 → 粘贴回调链接 → 自动换 token 入库。
 * 过期后重复一遍即可，不需要再去开发者工具里抓 token。
 */
export function NetdiskAuthorizeWizard({ onSuccess }: { onSuccess: (account: NetdiskAccount) => void }) {
  const [open, setOpen] = useState(false)
  const [link, setLink] = useState<NetdiskAuthorizeLink | null>(null)
  const [code, setCode] = useState('')
  const [reason, setReason] = useState('网盘素材导入授权')
  const [password, setPassword] = useState('')
  const [mfa, setMfa] = useState('')
  const [loading, setLoading] = useState(false)

  const start = async () => {
    setOpen(true)
    setLoading(true)
    try {
      setLink(await getNetdiskAuthorizeUrl())
    } catch (error) {
      message.error(error instanceof ApiError ? error.message : '授权链接生成失败。')
    } finally {
      setLoading(false)
    }
  }

  const submit = async () => {
    if (!link) return
    if (!code.trim()) {
      message.warning('请粘贴登录成功后的回调链接或 code。')

      return
    }
    setLoading(true)
    try {
      await verifyAdminRecent(password, mfa.trim() || undefined)
      const account = await exchangeNetdiskCode({ state: link.state, code: code.trim(), reason: reason.trim() })
      onSuccess(account)
      setOpen(false)
      setCode('')
      setPassword('')
      setMfa('')
      message.success('网盘授权成功，token 已加密保存。')
    } catch (error) {
      message.error(error instanceof ApiError ? error.message : '授权失败，请重试。')
    } finally {
      setLoading(false)
    }
  }

  return <>
    <Button type="primary" onClick={() => void start()}>扫码 / 登录授权</Button>
    <Modal
      open={open}
      title="阿里云盘授权（免审核）"
      onCancel={() => setOpen(false)}
      footer={<Space>
        <Button onClick={() => setOpen(false)}>取消</Button>
        <Button type="primary" loading={loading} onClick={() => void submit()}>完成授权</Button>
      </Space>}
      destroyOnHidden
    >
      <Steps
        size="small" current={link ? 1 : 0} style={{ marginBottom: 16 }}
        items={[{ title: '登录阿里云盘' }, { title: '粘贴回调链接' }, { title: '完成授权' }]}
      />
      <Space direction="vertical" style={{ width: '100%' }} size={12}>
        <Button block disabled={!link} href={link?.authorize_url} target="_blank">① 在新窗口打开阿里云盘登录页（可扫码）</Button>
        <Alert
          type="info" showIcon
          message="② 登录成功后，把新窗口地址栏的整段链接粘贴到下面"
          description="链接形如 https://www.alipan.com/sign/callback?code=xxxx&state=yyyy，直接全选复制即可，我们会自动取出 code 换取 token。"
        />
        <Input.TextArea rows={3} value={code} onChange={(e) => setCode(e.target.value)} placeholder="粘贴回调链接，或单独的 code" />
        <Form layout="vertical" style={{ marginTop: 4 }}>
          <Form.Item label="操作原因" style={{ marginBottom: 8 }}><Input value={reason} onChange={(e) => setReason(e.target.value)} maxLength={500} /></Form.Item>
          <Form.Item label="当前管理员密码" style={{ marginBottom: 8 }}><Input.Password value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" /></Form.Item>
          <Form.Item label="MFA 验证码（如已开启）" style={{ marginBottom: 0 }}><Input value={mfa} onChange={(e) => setMfa(e.target.value)} maxLength={12} /></Form.Item>
        </Form>
        <Alert type="warning" showIcon message="建议使用素材专用小号；token 加密存储，可随时解绑删除。" />
      </Space>
    </Modal>
  </>
}
