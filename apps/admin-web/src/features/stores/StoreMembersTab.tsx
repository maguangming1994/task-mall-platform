import { KeyOutlined, PlusOutlined, ReloadOutlined } from '@ant-design/icons'
import { Alert, Button, Form, Input, Modal, Popconfirm, Select, Space, Table, Tag, Typography } from 'antd'
import type { MessageInstance } from 'antd/es/message/interface'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  bindAdminStoreStaff,
  createAdminStoreStaff,
  deleteAdminStoreStaff,
  listAdminStoreStaff,
  resetStoreManagerPassword,
  unbindAdminStoreStaff,
  type AdminStoreStaff,
  type AdminStoreStaffBinding,
  type AdminStoreStaffRole,
} from '../../api/admin'
import { useCampusOptions } from './useCampusOptions'

const roleOptions: Array<{ value: AdminStoreStaffRole; label: string }> = [
  { value: 'manager', label: '店长' },
  { value: 'staff', label: '店员' },
  { value: 'cashier', label: '收银员' },
  { value: 'finance', label: '财务' },
]
const roleLabel = (role: string) => roleOptions.find((item) => item.value === role)?.label ?? role
const failText = (error: unknown, fallback: string) => error instanceof ApiError ? error.message : fallback

interface StaffFormValues {
  phone?: string
  store_id: string
  role: AdminStoreStaffRole
}

export function StoreMembersTab({ canManage, messageApi }: { canManage: boolean; messageApi: MessageInstance }) {
  const [form] = Form.useForm<StaffFormValues>()
  const [items, setItems] = useState<AdminStoreStaff[]>([])
  const [storeOptions, setStoreOptions] = useState<Array<{ id: string; name: string; status: string; campus_id: string | null; campus_name: string | null; campus_ids: string[] }>>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [keywordInput, setKeywordInput] = useState('')
  const [keyword, setKeyword] = useState('')
  const [storeId, setStoreId] = useState<string>()
  const [role, setRole] = useState<AdminStoreStaffRole>()
  const { options: campusOptions, loading: campusOptionsLoading } = useCampusOptions(messageApi)
  const [campusId, setCampusId] = useState<string>()
  const [loading, setLoading] = useState(false)
  const [modalOpen, setModalOpen] = useState(false)
  const [target, setTarget] = useState<AdminStoreStaff | null>(null)
  const [saving, setSaving] = useState(false)
  const [busyId, setBusyId] = useState<string>()
  const [resetOpen, setResetOpen] = useState(false)
  const [resetSaving, setResetSaving] = useState(false)
  const [resetForm] = Form.useForm<{ phone: string }>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminStoreStaff({
        keyword: keyword || undefined,
        store_id: storeId,
        campus_id: campusId,
        role,
        page,
        page_size: pageSize,
      })
      setItems(result.items)
      setTotal(result.pagination.total)
      setStoreOptions(result.store_options)
    } catch (error) {
      messageApi.error(failText(error, '店员列表加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [campusId, keyword, messageApi, page, pageSize, role, storeId])

  useEffect(() => { void load() }, [load])

  const visibleStoreOptions = campusId ? storeOptions.filter((store) => store.campus_ids.includes(campusId)) : storeOptions

  useEffect(() => {
    if (!modalOpen) return
    form.resetFields()
    form.setFieldsValue({ role: 'staff', store_id: undefined, phone: undefined })
  }, [form, modalOpen, target])

  const submit = async () => {
    const values = await form.validateFields().catch(() => null)
    if (!values) return
    setSaving(true)
    try {
      if (target) {
        await bindAdminStoreStaff({ user_id: target.user_id, store_id: values.store_id, role: values.role })
        messageApi.success('店铺绑定成功。')
      } else {
        await createAdminStoreStaff({ phone: values.phone!, store_id: values.store_id, role: values.role })
        messageApi.success('店员已新增并绑定门店。')
      }
      setModalOpen(false)
      await load()
    } catch (error) {
      messageApi.error(failText(error, '保存店员失败。'))
    } finally {
      setSaving(false)
    }
  }

  const unbind = async (memberId: string) => {
    setBusyId(memberId)
    try {
      await unbindAdminStoreStaff(memberId)
      messageApi.success('已解绑店铺，该店的工作台会话已失效。')
      await load()
    } catch (error) {
      messageApi.error(failText(error, '解绑店铺失败。'))
    } finally {
      setBusyId(undefined)
    }
  }

  const remove = async (staff: AdminStoreStaff) => {
    setBusyId(staff.user_id)
    try {
      const result = await deleteAdminStoreStaff(staff.user_id)
      messageApi.success(`店员已删除，已解除 ${result.unbound_count} 个店铺绑定。`)
      await load()
    } catch (error) {
      messageApi.error(failText(error, '删除店员失败。'))
    } finally {
      setBusyId(undefined)
    }
  }

  const submitReset = async () => {
    const values = await resetForm.validateFields().catch(() => null)
    if (!values) return
    setResetSaving(true)
    try {
      await resetStoreManagerPassword(values.phone)
      messageApi.success('店长PC登录密码已重置为 123456，首次登录需修改密码。')
      setResetOpen(false)
    } catch (error) {
      messageApi.error(failText(error, '重置店长PC密码失败。'))
    } finally {
      setResetSaving(false)
    }
  }

  const bindingColumns: ColumnsType<AdminStoreStaffBinding> = [
    { title: '绑定店铺', dataIndex: 'store_name' },
    { title: '门店角色', dataIndex: 'role', width: 120, render: (value: string) => <Tag>{roleLabel(value)}</Tag> },
    { title: '绑定时间', dataIndex: 'joined_at', width: 190, render: (value: string | null) => value ? new Date(value).toLocaleString('zh-CN') : '—' },
    {
      title: '操作',
      key: 'action',
      width: 110,
      render: (_, binding) => (
        <Popconfirm
          title={`确定解绑“${binding.store_name}”？`}
          description="解绑后，该门店的工作台登录会立即失效。"
          okText="确认解绑"
          okButtonProps={{ danger: true, disabled: !canManage }}
          onConfirm={() => void unbind(binding.member_id)}
        >
          <Button size="small" danger disabled={!canManage} loading={busyId === binding.member_id}>解绑店铺</Button>
        </Popconfirm>
      ),
    },
  ]

  const columns: ColumnsType<AdminStoreStaff> = [
    {
      title: '店员',
      key: 'staff',
      render: (_, staff) => (
        <Space direction="vertical" size={0}>
          <Typography.Text strong>{staff.nickname || '未设置昵称'}</Typography.Text>
          <Typography.Text type="secondary" copyable style={{ fontSize: 12 }}>{staff.user_id}</Typography.Text>
        </Space>
      ),
    },
    { title: '手机号', dataIndex: 'phone_masked', width: 150, render: (value: string | null) => value || '—' },
    {
      title: '门店角色',
      dataIndex: 'roles',
      width: 210,
      render: (roles: string[]) => <Space size={4} wrap>{roles.map((item) => <Tag key={item}>{roleLabel(item)}</Tag>)}</Space>,
    },
    { title: '绑定店铺数', dataIndex: 'store_count', width: 110 },
    {
      title: '操作',
      key: 'action',
      width: 210,
      render: (_, staff) => (
        <Space size={4}>
          <Button size="small" disabled={!canManage} onClick={() => { setTarget(staff); setModalOpen(true) }}>绑定店铺</Button>
          <Popconfirm
            title="确定删除该店员？"
            description="将解除其全部门店绑定并注销工作台会话，不会删除平台用户账号。"
            okText="确认删除"
            okButtonProps={{ danger: true, disabled: !canManage }}
            onConfirm={() => void remove(staff)}
          >
            <Button size="small" danger disabled={!canManage} loading={busyId === staff.user_id}>删除店员</Button>
          </Popconfirm>
        </Space>
      ),
    },
  ]

  return (
    <>
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="店员使用现有平台用户账号，可绑定多家门店。"
        description="新增店员需输入已注册且状态正常的手机号；展开行可逐店解绑。删除店员仅解除全部门店绑定，不删除平台用户。所有操作均记录管理员日志。"
      />
      <Space wrap style={{ marginBottom: 16 }}>
        <Input.Search
          allowClear
          placeholder="昵称 / 完整手机号 / UID"
          style={{ width: 240 }}
          value={keywordInput}
          onChange={(event) => setKeywordInput(event.target.value)}
          onSearch={(value) => { setPage(1); setKeyword(value.trim()) }}
        />
        <Select
          allowClear
          showSearch
          optionFilterProp="label"
          placeholder="全部学校"
          style={{ width: 200 }}
          value={campusId}
          loading={campusOptionsLoading}
          onChange={(value) => { setPage(1); setCampusId(value); setStoreId(undefined) }}
          options={campusOptions}
        />
        <Select
          allowClear
          showSearch
          optionFilterProp="label"
          placeholder="筛选店铺"
          style={{ width: 220 }}
          value={storeId}
          onChange={(value) => { setPage(1); setStoreId(value) }}
          options={visibleStoreOptions.map((store) => ({ value: store.id, label: store.name }))}
        />
        <Select
          allowClear
          placeholder="筛选角色"
          style={{ width: 140 }}
          value={role}
          onChange={(value) => { setPage(1); setRole(value) }}
          options={roleOptions}
        />
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
        <Button icon={<KeyOutlined />} disabled={!canManage} onClick={() => { resetForm.resetFields(); setResetOpen(true) }}>重置店长PC密码</Button>
        <Button type="primary" icon={<PlusOutlined />} disabled={!canManage} onClick={() => { setTarget(null); setModalOpen(true) }}>新增店员</Button>
      </Space>
      <Table<AdminStoreStaff>
        rowKey="user_id"
        loading={loading}
        columns={columns}
        dataSource={items}
        expandable={{
          expandedRowRender: (staff) => (
            <Table<AdminStoreStaffBinding>
              rowKey="member_id"
              size="small"
              columns={bindingColumns}
              dataSource={staff.stores}
              pagination={false}
            />
          ),
          rowExpandable: (staff) => staff.stores.length > 0,
        }}
        pagination={{ current: page, pageSize, total, showTotal: (count) => `共 ${count} 名店员`, onChange: (nextPage, nextSize) => { setPage(nextSize !== pageSize ? 1 : nextPage); setPageSize(nextSize) } }}
      />

      <Modal
        open={modalOpen}
        title={target ? '绑定店铺' : '新增店员'}
        okText="保存"
        confirmLoading={saving}
        onOk={() => void submit()}
        onCancel={() => setModalOpen(false)}
        destroyOnHidden
      >
        <Form form={form} layout="vertical" initialValues={{ role: 'staff' }}>
          {target ? (
            <Form.Item label="店员">
              <Typography.Text>{target.nickname || '未设置昵称'}（{target.phone_masked || target.user_id}）</Typography.Text>
            </Form.Item>
          ) : (
            <Form.Item name="phone" label="平台用户手机号" rules={[{ required: true, message: '请输入已注册用户的手机号。' }, { pattern: /^1[3-9]\d{9}$/, message: '手机号格式不正确。' }]}>
              <Input placeholder="请输入完整手机号" maxLength={11} />
            </Form.Item>
          )}
          <Form.Item name="store_id" label="绑定店铺" rules={[{ required: true, message: '请选择店铺。' }]}>
            <Select
              showSearch
              optionFilterProp="label"
              placeholder="请选择店铺"
              options={visibleStoreOptions.map((store) => ({ value: store.id, label: store.status === 'active' ? store.name : `${store.name}（${store.status}）` }))}
            />
          </Form.Item>
          <Form.Item name="role" label="门店角色" rules={[{ required: true }]}>
            <Select options={roleOptions} />
          </Form.Item>
        </Form>
      </Modal>

      <Modal
        open={resetOpen}
        title="重置店长PC登录密码"
        okText="重置为 123456"
        confirmLoading={resetSaving}
        onOk={() => void submitReset()}
        onCancel={() => setResetOpen(false)}
        destroyOnHidden
      >
        <Alert
          type="warning"
          showIcon
          style={{ marginBottom: 16 }}
          message="仅门店店主或店长可开通PC工作台。"
          description="重置后密码为 123456，店长下次登录时必须先修改密码才能进入工作台；已登录的PC会话会立即失效。"
        />
        <Form form={resetForm} layout="vertical">
          <Form.Item
            name="phone"
            label="店长手机号"
            rules={[
              { required: true, message: '请输入店长手机号。' },
              { pattern: /^1[3-9]\d{9}$/, message: '手机号格式不正确。' },
            ]}
          >
            <Input placeholder="请输入完整手机号" maxLength={11} />
          </Form.Item>
        </Form>
      </Modal>
    </>
  )
}
