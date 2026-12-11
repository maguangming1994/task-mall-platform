import { useCallback, useEffect, useState } from 'react'
import { Button, Form, Input, Modal, Select, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import {
  createPushAdminAccount,
  listPushAdminAccounts,
  listPushAdminCampusOptions,
  resetPushAdminAccountPassword,
  updatePushAdminAccountRoles,
  updatePushAdminAccountStatus,
  type PushAdminAccount,
  type PushAdminAccountList,
  type PushAdminCampusOption,
} from '../../api/admin'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { Links, PageHead, Pill } from '../../components/xq'

interface CreateFormValue {
  account: string
  display_name: string
  email?: string
  password: string
  scope: 'campus' | 'region'
  campus_id?: string
}

interface ScopeFormValue {
  scope: 'campus' | 'region'
  campus_id?: string
  reason: string
}

interface StatusFormValue {
  reason: string
}

interface PasswordFormValue {
  password: string
  reason: string
}

const provinceLabel = (campus: PushAdminCampusOption) =>
  [campus.province, campus.city, campus.district].filter(Boolean).join(' / ')

export function PushAdminsPage() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const [data, setData] = useState<PushAdminAccountList | null>(null)
  const [campuses, setCampuses] = useState<PushAdminCampusOption[]>([])
  const [loading, setLoading] = useState(false)
  const [keyword, setKeyword] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [createOpen, setCreateOpen] = useState(false)
  const [scopeTarget, setScopeTarget] = useState<PushAdminAccount | null>(null)
  const [statusTarget, setStatusTarget] = useState<PushAdminAccount | null>(null)
  const [passwordTarget, setPasswordTarget] = useState<PushAdminAccount | null>(null)
  const [createForm] = Form.useForm<CreateFormValue>()
  const [scopeForm] = Form.useForm<ScopeFormValue>()
  const [statusForm] = Form.useForm<StatusFormValue>()
  const [passwordForm] = Form.useForm<PasswordFormValue>()

  const canRegion = (admin?.roles ?? []).some((role) => role === 'region_agent' || role === 'region_push_operator')

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [accounts, campusList] = await Promise.all([
        listPushAdminAccounts({ keyword, status, page, page_size: 20 }),
        listPushAdminCampusOptions(),
      ])
      setData(accounts)
      setCampuses(campusList.items)
    } catch {
      messageApi.error('地推运营账号加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [keyword, status, page, messageApi])

  useEffect(() => { void load() }, [load])

  const scopeOptions = canRegion
    ? [{ value: 'campus', label: '本校范围' }, { value: 'region', label: '区域范围（继承我的负责区域）' }]
    : [{ value: 'campus', label: '本校范围' }]

  const openCreate = () => {
    createForm.setFieldsValue({ scope: 'campus', campus_id: campuses[0]?.id })
    setCreateOpen(true)
  }

  const submitCreate = async () => {
    const values = await createForm.validateFields()
    try {
      await createPushAdminAccount(values)
      messageApi.success('地推运营账号已创建。')
      setCreateOpen(false)
      await load()
    } catch {
      messageApi.error('创建失败，请检查账号、密码与学校范围。')
    }
  }

  const openScope = (account: PushAdminAccount) => {
    setScopeTarget(account)
    scopeForm.setFieldsValue({
      scope: account.role_scope === 'region' ? 'region' : 'campus',
      campus_id: account.campuses[0]?.id,
      reason: '',
    })
  }

  const submitScope = async () => {
    if (!scopeTarget) return
    const values = await scopeForm.validateFields()
    try {
      await updatePushAdminAccountRoles(scopeTarget.id, values)
      messageApi.success('管理范围已更新。')
      setScopeTarget(null)
      await load()
    } catch {
      messageApi.error('范围调整失败，请确认学校在权限范围内。')
    }
  }

  const openStatus = (account: PushAdminAccount) => {
    setStatusTarget(account)
    statusForm.setFieldsValue({ reason: '' })
  }

  const submitStatus = async () => {
    if (!statusTarget) return
    const values = await statusForm.validateFields()
    try {
      await updatePushAdminAccountStatus(statusTarget.id, {
        status: statusTarget.status === 'active' ? 'disabled' : 'active',
        reason: values.reason,
      })
      messageApi.success(statusTarget.status === 'active' ? '账号已停用。' : '账号已启用。')
      setStatusTarget(null)
      await load()
    } catch {
      messageApi.error('状态更新失败。')
    }
  }

  const openPassword = (account: PushAdminAccount) => {
    setPasswordTarget(account)
    passwordForm.setFieldsValue({ password: '', reason: '' })
  }

  const submitPassword = async () => {
    if (!passwordTarget) return
    const values = await passwordForm.validateFields()
    try {
      await resetPushAdminAccountPassword(passwordTarget.id, values)
      messageApi.success('密码已重置，旧会话已失效。')
      setPasswordTarget(null)
    } catch {
      messageApi.error('密码重置失败，请确认密码包含字母和数字。')
    }
  }

  const columns: ColumnsType<PushAdminAccount> = [
    {
      title: '地推运营账号',
      render: (_, row) => (
        <span>
          <span style={{ fontWeight: 600 }}>{row.display_name}</span>
          <span style={{ display: 'block', color: '#9ca3af', fontSize: 11 }}>{row.account}{row.email ? ` · ${row.email}` : ''}</span>
        </span>
      ),
    },
    {
      title: '管理范围',
      render: (_, row) => row.role_scope === 'region'
        ? (row.regions.length ? row.regions.map((region) => region.label).join('、') : '未分配区域')
        : (row.campuses.length ? row.campuses.map((campus) => campus.name).join('、') : '未绑定学校'),
    },
    { title: '角色', width: 150, render: (_, row) => row.role_name },
    {
      title: '状态',
      width: 90,
      render: (_, row) => <Pill tone={row.status === 'active' ? 'green' : 'gray'}>{row.status === 'active' ? '启用中' : '已停用'}</Pill>,
    },
    {
      title: '最近登录',
      width: 170,
      render: (_, row) => row.last_login_at ? new Date(row.last_login_at).toLocaleString('zh-CN') : '—',
    },
    {
      title: '操作',
      width: 240,
      render: (_, row) => (
        <Links items={[
          { label: '调整范围', onClick: () => openScope(row) },
          { label: '重置密码', onClick: () => openPassword(row) },
          { label: row.status === 'active' ? '停用' : '启用', danger: row.status === 'active', onClick: () => openStatus(row) },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="地推运营账号"
        extra={<Button type="primary" onClick={openCreate} disabled={campuses.length === 0}>新建本区域地推账号</Button>}
      />
      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Input.Search
          allowClear
          placeholder="搜索账号或姓名"
          style={{ width: 240 }}
          onSearch={(value) => { setKeyword(value); setPage(1) }}
        />
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 140 }}
          value={status || undefined}
          onChange={(value) => { setStatus(value ?? ''); setPage(1) }}
          options={[{ value: 'active', label: '启用中' }, { value: 'disabled', label: '已停用' }]}
        />
      </div>
      <div className="xq-card xq-table">
        <Table<PushAdminAccount>
          rowKey="id"
          loading={loading}
          columns={columns}
          dataSource={data?.items ?? []}
          pagination={{
            current: page,
            pageSize: 20,
            total: data?.pagination.total ?? 0,
            onChange: setPage,
            showSizeChanger: false,
          }}
        />
      </div>

      <Modal title="新建本区域地推账号" open={createOpen} onOk={() => void submitCreate()} onCancel={() => setCreateOpen(false)} destroyOnClose>
        <Form form={createForm} layout="vertical">
          <Form.Item name="account" label="登录账号" rules={[{ required: true, message: '请输入登录账号' }, { pattern: /^[a-zA-Z0-9._-]{3,100}$/, message: '仅支持字母、数字、点、下划线和横线' }]}>
            <Input maxLength={100} autoComplete="off" />
          </Form.Item>
          <Form.Item name="display_name" label="姓名 / 备注" rules={[{ required: true, message: '请输入姓名或备注' }]}>
            <Input maxLength={80} />
          </Form.Item>
          <Form.Item name="email" label="邮箱（可选）" rules={[{ type: 'email', message: '邮箱格式不正确' }]}>
            <Input maxLength={191} />
          </Form.Item>
          <Form.Item name="password" label="初始密码" extra="至少 12 位，需同时包含字母和数字" rules={[{ required: true, min: 12, message: '密码至少 12 位' }]}>
            <Input.Password autoComplete="new-password" />
          </Form.Item>
          <Form.Item name="scope" label="管理范围" rules={[{ required: true }]}>
            <Select options={scopeOptions} />
          </Form.Item>
          <Form.Item noStyle shouldUpdate={(prev, next) => prev.scope !== next.scope}>
            {({ getFieldValue }) => getFieldValue('scope') === 'campus' && (
              <Form.Item name="campus_id" label="负责学校" rules={[{ required: true, message: '请选择负责学校' }]}>
                <Select
                  showSearch
                  optionFilterProp="label"
                  placeholder="选择学校"
                  options={campuses.map((campus) => ({ value: campus.id, label: `${campus.name}（${provinceLabel(campus)}）` }))}
                />
              </Form.Item>
            )}
          </Form.Item>
        </Form>
      </Modal>

      <Modal title={`调整「${scopeTarget?.display_name ?? ''}」的管理范围`} open={scopeTarget !== null} onOk={() => void submitScope()} onCancel={() => setScopeTarget(null)} destroyOnClose>
        <Form form={scopeForm} layout="vertical">
          <Form.Item name="scope" label="管理范围" rules={[{ required: true }]}>
            <Select options={scopeOptions} />
          </Form.Item>
          <Form.Item noStyle shouldUpdate={(prev, next) => prev.scope !== next.scope}>
            {({ getFieldValue }) => getFieldValue('scope') === 'campus' && (
              <Form.Item name="campus_id" label="负责学校" rules={[{ required: true, message: '请选择负责学校' }]}>
                <Select
                  showSearch
                  optionFilterProp="label"
                  placeholder="选择学校"
                  options={campuses.map((campus) => ({ value: campus.id, label: `${campus.name}（${provinceLabel(campus)}）` }))}
                />
              </Form.Item>
            )}
          </Form.Item>
          <Form.Item name="reason" label="调整原因" rules={[{ required: true, min: 4, message: '请填写至少 4 个字的调整原因' }]}>
            <Input.TextArea rows={3} maxLength={500} />
          </Form.Item>
        </Form>
      </Modal>

      <Modal
        title={`${statusTarget?.status === 'active' ? '停用' : '启用'}「${statusTarget?.display_name ?? ''}」`}
        open={statusTarget !== null}
        onOk={() => void submitStatus()}
        onCancel={() => setStatusTarget(null)}
        destroyOnClose
      >
        <Form form={statusForm} layout="vertical">
          <Form.Item name="reason" label="操作原因" rules={[{ required: true, min: 4, message: '请填写至少 4 个字的原因' }]}>
            <Input.TextArea rows={3} maxLength={500} />
          </Form.Item>
        </Form>
      </Modal>

      <Modal title={`重置「${passwordTarget?.display_name ?? ''}」的密码`} open={passwordTarget !== null} onOk={() => void submitPassword()} onCancel={() => setPasswordTarget(null)} destroyOnClose>
        <Form form={passwordForm} layout="vertical">
          <Form.Item name="password" label="新密码" extra="至少 12 位，需同时包含字母和数字" rules={[{ required: true, min: 12, message: '密码至少 12 位' }]}>
            <Input.Password autoComplete="new-password" />
          </Form.Item>
          <Form.Item name="reason" label="操作原因" rules={[{ required: true, min: 4, message: '请填写至少 4 个字的原因' }]}>
            <Input.TextArea rows={3} maxLength={500} />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}