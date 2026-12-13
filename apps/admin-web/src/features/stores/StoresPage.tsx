import {
  CheckCircleOutlined,
  CopyOutlined,
  EditOutlined,
  EyeOutlined,
  PlusOutlined,
  ReloadOutlined,
  SettingOutlined,
  UploadOutlined,
} from '@ant-design/icons'
import { navigate } from '../../routes'
import {
  Alert,
  Button,
  DatePicker,
  Descriptions,
  Divider,
  Drawer,
  Form,
  Image,
  Input,
  InputNumber,
  Modal,
  Popconfirm,
  Radio,
  Rate,
  Select,
  Space,
  Statistic,
  Switch,
  Table,
  Tabs,
  Tag,
  Typography,
  message,
} from 'antd'
import type { ColumnsType } from 'antd/es/table'
import type { MessageInstance } from 'antd/es/message/interface'
import { useCallback, useEffect, useState } from 'react'
import {
  ADMIN_STORE_PRODUCT_STATUS_OPTIONS,
  ADMIN_STORE_SETTLEMENT_STATUS_OPTIONS,
  ADMIN_STORE_STATUS_OPTIONS,
  ApiError,
  batchAdminStores,
  confirmAdminStoreSettlement,
  createAdminStoreActivity,
  createAdminStoreSettlement,
  deleteAdminStoreActivity,
  downloadAdminStoreProductTemplate,
  getAdminStoreDetail,
  getAdminStoreSettlement,
  getAdminStoreStats,
  listAdminStoreActivities,
  listAdminStoreCustomers,
  listAdminStoreProducts,
  listAdminStoreReviews,
  listAdminStoreSettlements,
  listAdminStoreOptions,
  listAdminStores,
  listCampusOptions,
  payAdminStoreSettlement,
  previewAdminStoreSettlement,
  replyAdminStoreReview,
  reviewAdminStore,
  updateAdminStoreActivity,
  updateAdminStoreCampus,
  updateAdminStoreOwnerLimit,
  batchAdminStoreProductStatus,
  updateAdminStoreProductStatus,
  updateAdminStoreReviewStatus,
  updateAdminStoreSettings,
  updateAdminStoreStatus,
  type AdminStore,
  type AdminStoreActivity,
  type AdminStoreCampus,
  type AdminStoreCustomer,
  type AdminStoreDetail,
  type AdminStoreMember,
  type AdminStoreProduct,
  type AdminStoreReview,
  type AdminStoreSettlement,
  type AdminStoreSettlementDetail,
  type AdminStoreSettlementPreview,
  type AdminStoreStats,
} from '../../api/admin'
import { StorePrintersTab } from './StorePrintersTab'
import { StoreProductBatchModal, StoreProductImportModal } from './StoreProductImportModals'
import { StoreBulkImportModal } from './StoreBulkImportModal'
import { StoreMembersTab } from './StoreMembersTab'
import { useCampusOptions } from './useCampusOptions'
import { PageHead, PCell, Pill } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'

const money = (cents: number | null | undefined) => (cents === null || cents === undefined ? '—' : `¥${(cents / 100).toFixed(2)}`)
const timeText = (value?: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—')
const percentText = (bps: number) => `${(bps / 100).toFixed(2)}%`
const storeStatusMeta = (status: string) => ADMIN_STORE_STATUS_OPTIONS.find((item) => item.value === status) ?? { label: status, color: 'default' }
const productStatusMeta = (status: string) => ADMIN_STORE_PRODUCT_STATUS_OPTIONS.find((item) => item.value === status) ?? { label: status, color: 'default' }
const settlementStatusMeta = (status: string) => ADMIN_STORE_SETTLEMENT_STATUS_OPTIONS.find((item) => item.value === status) ?? { label: status, color: 'default' }
const memberRoleText: Record<string, string> = { owner: '店主', manager: '店长', staff: '店员' }
const businessStatusText = (status: string) => (status === 'resting' ? '打烊' : '营业中')
const levelText: Record<string, string> = { normal: '普通会员', silver: '银卡会员', gold: '金卡会员', diamond: '钻石会员' }
const activityTypeText: Record<string, string> = { full_reduction: '满减', new_customer: '新客立减', pickup_discount: '自提立减' }

function StoreStatusTag({ status }: { status: string }) {
  const meta = storeStatusMeta(status)
  return <Tag color={meta.color}>{meta.label}</Tag>
}

function ProductStatusTag({ status }: { status: string }) {
  const meta = productStatusMeta(status)
  return <Tag color={meta.color}>{meta.label}</Tag>
}

function SettlementStatusTag({ status }: { status: string }) {
  const meta = settlementStatusMeta(status)
  return <Tag color={meta.color}>{meta.label}</Tag>
}

function priceRange(from: number | null, to: number | null): string {
  if (from === null && to === null) return '—'
  if (from !== null && to !== null && from !== to) return `${money(from)} ~ ${money(to)}`
  return money(from ?? to)
}

function failText(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.message : fallback
}

interface StoreSettingsForm {
  name: string
  contact_phone: string
  logo_url?: string
  description?: string
  address?: string
  business_hours?: string
  commission_rate: number
  shipping_fee: number
  free_shipping_threshold?: number | null
  business_status: 'open' | 'resting'
  announcement?: string
  tags_text?: string
  is_recommended: boolean
  heat: number
  sort_weight: number
  min_order: number
  package_fee: number
  delivery_minutes: number
  delivery_radius: number
  support_delivery: boolean
  support_pickup: boolean
  service_phone?: string
  license_no?: string
  license_expire_at?: string | null
  food_license_no?: string
  food_license_expire_at?: string | null
}

export function StoresPage() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const permissions = admin?.permissions ?? []
  const canReview = permissions.includes('store.review')
  const canManage = permissions.includes('store.manage')
  const canSettle = permissions.includes('store.settle')
  const canPrinter = permissions.includes('store.printer_manage')
  const isCampusAgent = Boolean((admin?.roles.includes('campus_agent') || admin?.roles.includes('region_agent')) && !admin.roles.includes('super_admin'))
  const isPlatformAdmin = !isCampusAgent

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="门店管理" extra={<Pill tone="blue">门店审核 · 运营配置 · 经营统计 · 营销活动 · 结算 · 小票机</Pill>} />
      <Tabs
        defaultActiveKey="stores"
        items={[
          { key: 'stores', label: '门店审核', children: <StoresTab messageApi={messageApi} canReview={canReview} canManage={canManage} isPlatformAdmin={isPlatformAdmin} /> },
          { key: 'members', label: '店员管理', children: <StoreMembersTab canManage={canManage} messageApi={messageApi} /> },
          { key: 'products', label: '门店商品监督', children: <ProductsTab messageApi={messageApi} canManage={canManage} /> },
          { key: 'printers', label: '小票机', children: <StorePrintersTab messageApi={messageApi} canManage={canPrinter} /> },
          { key: 'analytics', label: '经营统计', children: <StoresAnalyticsTab messageApi={messageApi} /> },
          { key: 'activities', label: '营销活动', children: <StoreActivitiesTab messageApi={messageApi} canManage={canManage} /> },
          { key: 'settlements', label: '门店结算', children: <SettlementsTab messageApi={messageApi} canSettle={canSettle} /> },
        ]}
      />
    </div>
  )
}

function StoresTab({ messageApi, canReview, canManage, isPlatformAdmin }: { messageApi: MessageInstance; canReview: boolean; canManage: boolean; isPlatformAdmin: boolean }) {
  const [items, setItems] = useState<AdminStore[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [status, setStatus] = useState<string | undefined>(undefined)
  const [businessStatus, setBusinessStatus] = useState<string | undefined>(undefined)
  const [campusFilter, setCampusFilter] = useState<string | undefined>(undefined)
  const [recommendedOnly, setRecommendedOnly] = useState<string | undefined>(undefined)
  const [credentialFilter, setCredentialFilter] = useState<string | undefined>(undefined)
  const [sortBy, setSortBy] = useState<string>('default')
  const [keyword, setKeyword] = useState('')
  const [appliedKeyword, setAppliedKeyword] = useState('')
  const [loading, setLoading] = useState(false)
  const [busyId, setBusyId] = useState<string | null>(null)
  const [switchBusyId, setSwitchBusyId] = useState<string | null>(null)
  const [selectedStoreIds, setSelectedStoreIds] = useState<string[]>([])
  const [batchBusy, setBatchBusy] = useState<string | null>(null)
  const [detailOpen, setDetailOpen] = useState(false)
  const [detail, setDetail] = useState<AdminStoreDetail | null>(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detailTab, setDetailTab] = useState('overview')
  const [campusOptions, setCampusOptions] = useState<Array<{ value: string; label: string }>>([])
  const [campusOptionsLoading, setCampusOptionsLoading] = useState(false)
  const [selectedCampusId, setSelectedCampusId] = useState<string | undefined>(undefined)
  const [campusBusyId, setCampusBusyId] = useState<string | null>(null)
  const [reviewTarget, setReviewTarget] = useState<AdminStore | null>(null)
  const [reviewAction, setReviewAction] = useState<'approve' | 'reject'>('approve')
  const [reviewRate, setReviewRate] = useState(5)
  const [reviewReason, setReviewReason] = useState('')
  const [reviewBusy, setReviewBusy] = useState(false)
  const [statusTarget, setStatusTarget] = useState<AdminStore | null>(null)
  const [statusAction, setStatusAction] = useState<'suspend' | 'close'>('suspend')
  const [statusReason, setStatusReason] = useState('')
  const [statusBusy, setStatusBusy] = useState(false)
  const [editTarget, setEditTarget] = useState<AdminStore | null>(null)
  const [savingSettings, setSavingSettings] = useState(false)
  const [settingsForm] = Form.useForm<StoreSettingsForm>()
  const [bulkImportOpen, setBulkImportOpen] = useState(false)
  const [ownerStoreLimit, setOwnerStoreLimit] = useState(50)
  const [ownerLimitDraft, setOwnerLimitDraft] = useState(50)
  const [ownerLimitOpen, setOwnerLimitOpen] = useState(false)
  const [ownerLimitSaving, setOwnerLimitSaving] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminStores({
        status,
        keyword: appliedKeyword,
        business_status: businessStatus,
        campus_id: campusFilter,
        recommended: recommendedOnly === 'yes' ? true : undefined,
        credential: credentialFilter,
        sort: sortBy,
        page,
        page_size: pageSize,
      })
      setItems(result.items)
      setTotal(result.pagination.total)
      setOwnerStoreLimit(result.owner_store_limit)
      setSelectedStoreIds([])
    } catch (error) {
      messageApi.error(failText(error, '门店列表加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [appliedKeyword, businessStatus, campusFilter, credentialFilter, messageApi, page, pageSize, recommendedOnly, sortBy, status])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    if (!editTarget) return
    settingsForm.setFieldsValue({
      name: editTarget.name,
      contact_phone: editTarget.contact_phone ?? '',
      logo_url: editTarget.logo_url ?? '',
      description: editTarget.description ?? '',
      address: editTarget.address ?? '',
      business_hours: editTarget.business_hours ?? '',
      commission_rate: editTarget.commission_rate_bps / 100,
      shipping_fee: editTarget.shipping_fee_amount / 100,
      free_shipping_threshold: editTarget.free_shipping_threshold === null ? null : editTarget.free_shipping_threshold / 100,
      business_status: editTarget.business_status,
      announcement: editTarget.announcement ?? '',
      tags_text: (editTarget.tags ?? []).join(','),
      is_recommended: editTarget.is_recommended,
      heat: editTarget.heat,
      sort_weight: editTarget.sort_weight,
      min_order: editTarget.min_order_amount / 100,
      package_fee: editTarget.package_fee_amount / 100,
      delivery_minutes: editTarget.delivery_minutes,
      delivery_radius: editTarget.delivery_radius_meters,
      support_delivery: editTarget.support_delivery,
      support_pickup: editTarget.support_pickup,
      service_phone: editTarget.service_phone ?? '',
      license_no: editTarget.license_no ?? '',
      license_expire_at: editTarget.license_expire_at ?? null,
      food_license_no: editTarget.food_license_no ?? '',
      food_license_expire_at: editTarget.food_license_expire_at ?? null,
    })
  }, [editTarget, settingsForm])

  const loadCampusOptions = useCallback(async () => {
    if (!isPlatformAdmin) return
    setCampusOptionsLoading(true)
    try {
      const result = await listCampusOptions({ limit: 5000 })
      setCampusOptions(result.items.map((campus) => ({ value: campus.id, label: campus.name })))
    } catch (error) {
      messageApi.error(failText(error, '学校候选加载失败。'))
    } finally {
      setCampusOptionsLoading(false)
    }
  }, [isPlatformAdmin, messageApi])

  useEffect(() => {
    if (isPlatformAdmin) void loadCampusOptions()
  }, [isPlatformAdmin, loadCampusOptions])

  const openDetail = async (record: AdminStore) => {
    setDetailOpen(true)
    setDetail(null)
    setDetailTab('overview')
    setSelectedCampusId(undefined)
    setDetailLoading(true)
    void loadCampusOptions()
    try {
      setDetail(await getAdminStoreDetail(record.id))
    } catch (error) {
      messageApi.error(failText(error, '门店详情加载失败。'))
    } finally {
      setDetailLoading(false)
    }
  }

  const copyStoreId = async (id: string) => {
    try {
      await navigator.clipboard.writeText(id)
      messageApi.success('门店 ID 已复制。')
    } catch {
      messageApi.info(`门店 ID：${id}`)
    }
  }

  const updateCampus = async (campusId: string, action: 'enable' | 'disable') => {
    if (!detail) return
    setCampusBusyId(campusId)
    try {
      await updateAdminStoreCampus(detail.id, campusId, action)
      messageApi.success(action === 'enable' ? '校区已启用。' : '校区已停用。')
      setSelectedCampusId(undefined)
      setDetail(await getAdminStoreDetail(detail.id))
    } catch (error) {
      messageApi.error(failText(error, action === 'enable' ? '校区启用失败。' : '校区停用失败。'))
    } finally {
      setCampusBusyId(null)
    }
  }

  const openReview = (record: AdminStore, action: 'approve' | 'reject') => {
    setReviewTarget(record)
    setReviewAction(action)
    setReviewRate(record.commission_rate_bps / 100)
    setReviewReason('')
  }

  const submitReview = async () => {
    if (!reviewTarget) return
    if (reviewAction === 'reject' && !reviewReason.trim()) {
      messageApi.warning('请填写驳回原因。')
      return
    }
    setReviewBusy(true)
    try {
      await reviewAdminStore(reviewTarget.id, reviewAction === 'approve'
        ? { action: 'approve', commission_rate_bps: Math.round(reviewRate * 100) }
        : { action: 'reject', reason: reviewReason.trim() })
      messageApi.success(reviewAction === 'approve' ? '门店已通过审核。' : '门店申请已驳回。')
      setReviewTarget(null)
      void load()
    } catch (error) {
      messageApi.error(failText(error, reviewAction === 'approve' ? '通过审核失败。' : '驳回失败。'))
    } finally {
      setReviewBusy(false)
    }
  }

  const openStatus = (record: AdminStore, action: 'suspend' | 'close') => {
    setStatusTarget(record)
    setStatusAction(action)
    setStatusReason('')
  }

  const submitStatus = async () => {
    if (!statusTarget) return
    if (!statusReason.trim()) {
      messageApi.warning('请填写原因。')
      return
    }
    setStatusBusy(true)
    try {
      await updateAdminStoreStatus(statusTarget.id, { action: statusAction, reason: statusReason.trim() })
      messageApi.success(statusAction === 'suspend' ? '门店已暂停营业。' : '门店已关闭。')
      setStatusTarget(null)
      void load()
    } catch (error) {
      messageApi.error(failText(error, statusAction === 'suspend' ? '暂停失败。' : '关闭失败。'))
    } finally {
      setStatusBusy(false)
    }
  }

  const activate = async (record: AdminStore) => {
    setBusyId(record.id)
    try {
      await updateAdminStoreStatus(record.id, { action: 'activate' })
      messageApi.success('门店已恢复营业。')
      void load()
    } catch (error) {
      messageApi.error(failText(error, '恢复营业失败。'))
    } finally {
      setBusyId(null)
    }
  }

  type StoreSwitchField = 'is_visible' | 'is_pinned' | 'is_good_store'
  const switchMessages: Record<StoreSwitchField, { on: string; off: string; fail: string }> = {
    is_visible: { on: '门店已在用户端显示。', off: '门店已在用户端隐藏。', fail: '显示开关更新失败。' },
    is_pinned: { on: '门店已置顶。', off: '门店已取消置顶。', fail: '置顶开关更新失败。' },
    is_good_store: { on: '已标记为好店。', off: '已取消好店标记。', fail: '好店开关更新失败。' },
  }

  const toggleSwitch = async (record: AdminStore, field: StoreSwitchField, value: boolean) => {
    setSwitchBusyId(`${record.id}:${field}`)
    try {
      await updateAdminStoreSettings(record.id, { [field]: value })
      setItems((current) => current.map((item) => (item.id === record.id ? { ...item, [field]: value } : item)))
      messageApi.success(value ? switchMessages[field].on : switchMessages[field].off)
    } catch (error) {
      messageApi.error(failText(error, switchMessages[field].fail))
    } finally {
      setSwitchBusyId(null)
    }
  }

  const runBatch = (action: 'approve' | 'visible' | 'hidden') => {
    if (selectedStoreIds.length === 0) return
    const label = action === 'approve' ? '审核通过' : action === 'visible' ? '显示' : '隐藏'
    Modal.confirm({
      title: `批量${label}`,
      content: action === 'approve'
        ? `已选择 ${selectedStoreIds.length} 家门店，仅待审核门店会被通过，其余将自动跳过。`
        : `已选择 ${selectedStoreIds.length} 家门店，仅营业中门店会生效，其余将自动跳过。`,
      okText: '确认',
      cancelText: '取消',
      onOk: async () => {
        setBatchBusy(action)
        try {
          const result = await batchAdminStores(selectedStoreIds, action)
          messageApi.success(`批量${label}完成：成功 ${result.succeeded} 家${result.skipped ? `，跳过 ${result.skipped} 家` : ''}。`)
          setSelectedStoreIds([])
          await load()
        } catch (error) {
          messageApi.error(failText(error, `批量${label}失败。`))
        } finally {
          setBatchBusy(null)
        }
      },
    })
  }

  const openSettings = (record: AdminStore) => {
    setEditTarget(record)
  }

  const submitSettings = async (values: StoreSettingsForm) => {
    if (!editTarget) return
    setSavingSettings(true)
    try {
      await updateAdminStoreSettings(editTarget.id, {
        name: values.name.trim(),
        contact_phone: values.contact_phone.trim() || null,
        logo_url: values.logo_url?.trim() || null,
        description: values.description?.trim() || null,
        address: values.address?.trim() || null,
        business_hours: values.business_hours?.trim() || null,
        commission_rate_bps: Math.round(values.commission_rate * 100),
        shipping_fee_amount: Math.round(values.shipping_fee * 100),
        free_shipping_threshold: values.free_shipping_threshold === null || values.free_shipping_threshold === undefined
          ? null
          : Math.round(values.free_shipping_threshold * 100),
        business_status: values.business_status,
        announcement: values.announcement?.trim() || null,
        tags: (values.tags_text ?? '').split(',').map((tag) => tag.trim()).filter(Boolean).slice(0, 6),
        is_recommended: values.is_recommended,
        heat: values.heat,
        sort_weight: values.sort_weight,
        min_order_amount: Math.round(values.min_order * 100),
        package_fee_amount: Math.round(values.package_fee * 100),
        delivery_minutes: values.delivery_minutes,
        delivery_radius_meters: values.delivery_radius,
        support_delivery: values.support_delivery,
        support_pickup: values.support_pickup,
        service_phone: values.service_phone?.trim() || null,
        license_no: values.license_no?.trim() || null,
        license_expire_at: values.license_expire_at || null,
        food_license_no: values.food_license_no?.trim() || null,
        food_license_expire_at: values.food_license_expire_at || null,
      })
      messageApi.success('门店设置已保存。')
      setEditTarget(null)
      void load()
    } catch (error) {
      messageApi.error(failText(error, '保存门店设置失败。'))
    } finally {
      setSavingSettings(false)
    }
  }

  const saveOwnerLimit = async () => {
    setOwnerLimitSaving(true)
    try {
      const result = await updateAdminStoreOwnerLimit(ownerLimitDraft)
      setOwnerStoreLimit(result.owner_store_limit)
      setOwnerLimitOpen(false)
      messageApi.success(`已发布生效：每人最多运营 ${result.owner_store_limit} 家门店。`)
    } catch (error) {
      messageApi.error(failText(error, '保存门店运营上限失败。'))
    } finally {
      setOwnerLimitSaving(false)
    }
  }

  const columns: ColumnsType<AdminStore> = [
    {
      title: '门店', width: 280,
      render: (_, record) => <div>
        <PCell name={record.name} sub={record.contact_phone ?? '暂无联系电话'} img={record.logo_url} />
        <Space size={4} wrap style={{ marginTop: 6 }}>
          {record.is_recommended ? <Tag color="blue">推荐</Tag> : null}
          {(record.tags ?? []).map((tag) => <Tag key={tag}>{tag}</Tag>)}
        </Space>
      </div>,
    },
    {
      title: '营业', width: 150,
      render: (_, record) => <div>
        <Tag color={record.business_status === 'resting' ? 'default' : 'green'}>{businessStatusText(record.business_status)}</Tag>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12, marginTop: 4 }}>{record.business_hours ?? '未设置营业时间'}</Typography.Text>
      </div>,
    },
    {
      title: '评分 / 月售', width: 140,
      render: (_, record) => <div>
        <Typography.Text>{record.rating_avg.toFixed(1)} 分</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12, marginTop: 4 }}>{record.rating_count} 评价 · 月售 {record.monthly_sales}</Typography.Text>
      </div>,
    },
    { title: '热度 / 排序', width: 110, render: (_, record) => `${record.heat} / ${record.sort_weight}` },
    {
      title: '资质', width: 210,
      render: (_, record) => <Space size={4} wrap>
        <Tag color={record.credential_status.has_business_license ? 'green' : 'error'}>
          {record.credential_status.has_business_license ? '执照已传' : '缺执照'}
        </Tag>
        <Tag color={record.credential_status.has_food_license ? (record.credential_status.expiring_soon ? 'warning' : 'green') : 'error'}>
          {record.credential_status.has_food_license ? (record.credential_status.expiring_soon ? '许可证到期' : '许可证已传') : '缺许可证'}
        </Tag>
        <Tag color={record.credential_status.has_environment ? 'green' : 'error'}>
          {record.credential_status.has_environment ? `${record.environment_images.length} 张实拍` : '缺实拍'}
        </Tag>
      </Space>,
    },
    { title: '校区', width: 120, render: (_, record) => record.campus_name ?? '—' },
    {
      title: '状态', width: 130,
      render: (_, record) => <div>
        <StoreStatusTag status={record.status} />
        {record.reject_reason
          ? <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12, marginTop: 4 }} ellipsis={{ tooltip: record.reject_reason }}>{record.reject_reason}</Typography.Text>
          : null}
      </div>,
    },
    { title: '在售 / 抽成', width: 110, render: (_, record) => `${record.product_count} / ${percentText(record.commission_rate_bps)}` },
    {
      title: '显示', width: 124,
      render: (_, record) => <Space size={6}>
        <Typography.Text type={record.is_visible ? 'secondary' : 'danger'} style={{ fontSize: 12 }}>隐藏中</Typography.Text>
        <Switch
          size="small"
          checked={record.is_visible}
          disabled={!canManage}
          loading={switchBusyId === `${record.id}:is_visible`}
          onChange={(checked) => void toggleSwitch(record, 'is_visible', checked)}
        />
        <Typography.Text type={record.is_visible ? undefined : 'secondary'} style={{ fontSize: 12 }}>显示</Typography.Text>
      </Space>,
    },
    {
      title: '置顶', width: 124,
      render: (_, record) => <Space size={6}>
        <Typography.Text type={record.is_pinned ? 'secondary' : undefined} style={{ fontSize: 12 }}>不置顶</Typography.Text>
        <Switch
          size="small"
          checked={record.is_pinned}
          disabled={!canManage}
          loading={switchBusyId === `${record.id}:is_pinned`}
          onChange={(checked) => void toggleSwitch(record, 'is_pinned', checked)}
        />
        <Typography.Text type={record.is_pinned ? undefined : 'secondary'} style={{ fontSize: 12 }}>置顶</Typography.Text>
      </Space>,
    },
    {
      title: '好店', width: 124,
      render: (_, record) => <Space size={6}>
        <Typography.Text type={record.is_good_store ? 'secondary' : undefined} style={{ fontSize: 12 }}>普通</Typography.Text>
        <Switch
          size="small"
          checked={record.is_good_store}
          disabled={!canManage}
          loading={switchBusyId === `${record.id}:is_good_store`}
          onChange={(checked) => void toggleSwitch(record, 'is_good_store', checked)}
        />
        <Typography.Text type={record.is_good_store ? undefined : 'secondary'} style={{ fontSize: 12 }}>好店</Typography.Text>
      </Space>,
    },
    { title: '申请时间', width: 170, render: (_, record) => timeText(record.applied_at ?? record.created_at) },
    {
      title: '操作', width: 300, fixed: 'right',
      render: (_, record) => <Space size={0} wrap>
        <Button type="link" size="small" icon={<SettingOutlined />} disabled={!canManage} onClick={() => navigate(`/store-console?store=${encodeURIComponent(record.id)}`)}>管理</Button>
        <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => void openDetail(record)}>详情</Button>
        <Button type="link" size="small" icon={<CopyOutlined />} onClick={() => void copyStoreId(record.id)}>复制 ID</Button>
        {record.status === 'pending' ? <>
          <Button type="link" size="small" disabled={!canReview} onClick={() => openReview(record, 'approve')}>通过</Button>
          <Button type="link" size="small" danger disabled={!canReview} onClick={() => openReview(record, 'reject')}>驳回</Button>
        </> : null}
        {record.status === 'active' ? <>
          <Button type="link" size="small" icon={<EditOutlined />} disabled={!canManage} onClick={() => openSettings(record)}>编辑</Button>
          <Button type="link" size="small" disabled={!canManage} onClick={() => openStatus(record, 'suspend')}>暂停</Button>
          <Button type="link" size="small" danger disabled={!canManage} onClick={() => openStatus(record, 'close')}>关闭</Button>
        </> : null}
        {record.status === 'suspended'
          ? <Popconfirm title="确认恢复该门店营业？" onConfirm={() => void activate(record)} disabled={!canManage}>
            <Button type="link" size="small" disabled={!canManage || busyId === record.id} loading={busyId === record.id}>恢复营业</Button>
          </Popconfirm>
          : null}
      </Space>,
    },
  ]

  const memberColumns: ColumnsType<AdminStoreMember> = [
    { title: '成员', width: 160, render: (_, record) => record.nickname ?? '—' },
    { title: '角色', width: 90, render: (_, record) => <Tag>{memberRoleText[record.role] ?? record.role}</Tag> },
    { title: '手机号', width: 130, render: (_, record) => record.phone ?? '—' },
    { title: '状态', width: 90, render: (_, record) => record.status === 'active' ? <Tag color="success">正常</Tag> : <Tag>{record.status}</Tag> },
    { title: '加入时间', width: 170, render: (_, record) => timeText(record.joined_at) },
  ]

  const campusColumns: ColumnsType<AdminStoreCampus> = [
    { title: '校区', width: 150, render: (_, record) => record.campus_name },
    { title: '主校区', width: 80, render: (_, record) => record.is_primary ? <Tag color="blue">主校区</Tag> : '—' },
    { title: '状态', width: 80, render: (_, record) => record.status === 'active' ? <Tag color="success">启用</Tag> : <Tag>停用</Tag> },
    { title: '待结算净额', width: 120, render: (_, record) => money(record.unbilled?.net_amount) },
    ...(isPlatformAdmin ? [{
      title: '操作', width: 90,
      render: (_: unknown, record: AdminStoreCampus) => {
        if (record.is_primary && record.status === 'active') return '—'
        const action = record.status === 'active' ? 'disable' : 'enable'
        return <Popconfirm
          title={action === 'disable' ? `确认停用「${record.campus_name}」？` : `确认启用「${record.campus_name}」？`}
          onConfirm={() => void updateCampus(record.campus_id, action)}
          disabled={!canManage}
        >
          <Button type="link" size="small" danger={action === 'disable'} disabled={!canManage} loading={campusBusyId === record.campus_id}>
            {action === 'disable' ? '停用' : '启用'}
          </Button>
        </Popconfirm>
      },
    }] : []),
  ]

  return (
    <>
      <Space wrap style={{ marginBottom: 12 }}>
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 130 }}
          value={status}
          onChange={(value) => { setStatus(value); setPage(1) }}
          options={ADMIN_STORE_STATUS_OPTIONS.map((item) => ({ value: item.value, label: item.label }))}
        />
        <Select
          allowClear
          placeholder="全部营业状态"
          style={{ width: 140 }}
          value={businessStatus}
          onChange={(value) => { setBusinessStatus(value); setPage(1) }}
          options={[{ value: 'open', label: '营业中' }, { value: 'resting', label: '打烊' }]}
        />
        {isPlatformAdmin ? <Select
          allowClear
          showSearch
          optionFilterProp="label"
          placeholder="全部学校"
          style={{ width: 180 }}
          value={campusFilter}
          onChange={(value) => { setCampusFilter(value); setPage(1) }}
          loading={campusOptionsLoading}
          options={campusOptions}
        /> : null}
        <Select
          allowClear
          placeholder="是否推荐"
          style={{ width: 120 }}
          value={recommendedOnly}
          onChange={(value) => { setRecommendedOnly(value); setPage(1) }}
          options={[{ value: 'yes', label: '仅推荐' }]}
        />
        <Select
          allowClear
          placeholder="资质检测"
          style={{ width: 150 }}
          value={credentialFilter}
          onChange={(value) => { setCredentialFilter(value); setPage(1) }}
          options={[
            { value: 'missing_business_license', label: '缺营业执照' },
            { value: 'missing_food_license', label: '缺食品许可证' },
            { value: 'missing_environment', label: '缺店内环境' },
            { value: 'expiring', label: '30 天内到期' },
          ]}
        />
        <Select
          style={{ width: 140 }}
          value={sortBy}
          onChange={(value) => { setSortBy(value); setPage(1) }}
          options={[
            { value: 'default', label: '默认排序' },
            { value: 'sales', label: '按月售' },
            { value: 'rating', label: '按评分' },
            { value: 'heat', label: '按热度' },
          ]}
        />
        <Input.Search
          placeholder="门店名 / 联系电话"
          allowClear
          style={{ width: 230 }}
          value={keyword}
          onChange={(event) => setKeyword(event.target.value)}
          onSearch={(value) => { setAppliedKeyword(value.trim()); setPage(1) }}
        />
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
        <Button icon={<UploadOutlined />} disabled={!canManage} onClick={() => setBulkImportOpen(true)}>批量建店</Button>
        {isPlatformAdmin ? <Button
          icon={<SettingOutlined />}
          disabled={!canManage}
          onClick={() => { setOwnerLimitDraft(ownerStoreLimit); setOwnerLimitOpen(true) }}
        >运营上限</Button> : null}
      </Space>
      {selectedStoreIds.length > 0 ? (
        <Space wrap style={{ marginBottom: 12, padding: '8px 12px', background: '#f6ffed', border: '1px solid #b7eb8f', borderRadius: 8 }}>
          <Typography.Text strong>已选 {selectedStoreIds.length} 家门店</Typography.Text>
          <Button size="small" type="primary" icon={<CheckCircleOutlined />} loading={batchBusy === 'approve'} disabled={!canReview} onClick={() => runBatch('approve')}>批量审核通过</Button>
          <Button size="small" loading={batchBusy === 'visible'} disabled={!canManage} onClick={() => runBatch('visible')}>批量显示</Button>
          <Button size="small" danger loading={batchBusy === 'hidden'} disabled={!canManage} onClick={() => runBatch('hidden')}>批量隐藏</Button>
          <Button size="small" type="link" onClick={() => setSelectedStoreIds([])}>取消选择</Button>
        </Space>
      ) : null}
      <Table
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        rowSelection={{
          selectedRowKeys: selectedStoreIds,
          onChange: (keys) => setSelectedStoreIds(keys.map(String)),
        }}
        scroll={{ x: 1840 }}
        pagination={{ current: page, pageSize, total, showTotal: (value) => `共 ${value} 家门店`, onChange: (nextPage, nextSize) => { setPage(nextSize !== pageSize ? 1 : nextPage); setPageSize(nextSize) } }}
      />

      <Drawer open={detailOpen} width={880} title={detail?.name ?? '门店详情'} onClose={() => setDetailOpen(false)} loading={detailLoading}>
        {detail ? <Tabs
          activeKey={detailTab}
          onChange={setDetailTab}
          items={[
            {
              key: 'overview', label: '概览',
              children: <Space direction="vertical" size={16} style={{ width: '100%' }}>
                <Descriptions column={2} size="small" bordered items={[
                  { key: 'status', label: '门店状态', children: <Space><StoreStatusTag status={detail.status} />{detail.reject_reason ? <Typography.Text type="secondary">{detail.reject_reason}</Typography.Text> : null}</Space> },
                  { key: 'business', label: '营业状态', children: <Tag color={detail.business_status === 'resting' ? 'default' : 'green'}>{businessStatusText(detail.business_status)}</Tag> },
                  { key: 'contact', label: '联系电话', children: detail.contact_phone ?? '—' },
                  { key: 'service', label: '客服电话', children: detail.service_phone ?? '—' },
                  { key: 'address', label: '门店地址', children: detail.address ?? '—' },
                  { key: 'hours', label: '营业时间', children: detail.business_hours ?? '—' },
                  { key: 'campus', label: '所属校区', children: detail.campus_name ?? '—' },
                  { key: 'owner', label: '店主', children: detail.owner ? `${detail.owner.nickname} · ${detail.owner.phone ?? '未绑定手机号'}` : '—' },
                  { key: 'rating', label: '评分 / 评价数', children: `${detail.rating_avg.toFixed(1)} / ${detail.rating_count}` },
                  { key: 'sales', label: '近 30 天销量', children: detail.monthly_sales },
                  { key: 'pay', label: '收款方式', children: '平台统一收款（余额 / 微信）' },
                  { key: 'description', label: '门店简介', children: detail.description || '—' },
                ]} />
                <Descriptions title="近 7 天经营" column={3} size="small" bordered items={[
                  { key: 'gross', label: '营业额', children: money(detail.stats.gross_amount) },
                  { key: 'fee', label: '费用收入', children: money(detail.stats.fee_amount) },
                  { key: 'net', label: '净收入', children: money(detail.stats.net_amount) },
                  { key: 'income', label: '商户实收', children: money(detail.stats.merchant_income) },
                  { key: 'valid', label: '有效订单', children: detail.stats.valid_order_count },
                  { key: 'avg', label: '客单价', children: money(detail.stats.avg_order_amount) },
                  { key: 'invalid', label: '无效订单', children: detail.stats.invalid_order_count },
                ]} />
                <Space>
                  <Button type="primary" icon={<EditOutlined />} disabled={!canManage} onClick={() => openSettings(detail)}>编辑门店设置</Button>
                  <Button icon={<CopyOutlined />} onClick={() => void copyStoreId(detail.id)}>复制门店 ID</Button>
                </Space>
              </Space>,
            },
            {
              key: 'operations', label: '营业与配送',
              children: <Descriptions column={2} size="small" bordered items={[
                { key: 'business', label: '营业状态', children: businessStatusText(detail.business_status) },
                { key: 'announcement', label: '店铺公告', children: detail.announcement || '—' },
                { key: 'min', label: '起送金额', children: money(detail.min_order_amount) },
                { key: 'packaging', label: '餐盒费', children: money(detail.package_fee_amount) },
                { key: 'delivery', label: '配送费 / 包邮门槛', children: `${money(detail.shipping_fee_amount)} / ${detail.free_shipping_threshold === null ? '未设置' : money(detail.free_shipping_threshold)}` },
                { key: 'minutes', label: '预计送达', children: `${detail.delivery_minutes} 分钟` },
                { key: 'radius', label: '配送范围', children: detail.delivery_radius_meters > 0 ? `${detail.delivery_radius_meters} 米` : '不限' },
                { key: 'support', label: '配送 / 自提', children: `${detail.support_delivery ? '支持配送' : '不配送'} · ${detail.support_pickup ? '支持自提' : '不自提'}` },
                { key: 'heat', label: '热度 / 排序权重', children: `${detail.heat} / ${detail.sort_weight}` },
                { key: 'recommended', label: '平台推荐', children: detail.is_recommended ? <Tag color="blue">推荐</Tag> : '否' },
                { key: 'tags', label: '门店标签', children: (detail.tags ?? []).length ? <Space wrap>{detail.tags.map((tag) => <Tag key={tag}>{tag}</Tag>)}</Space> : '—' },
                { key: 'commission', label: '平台抽成', children: percentText(detail.commission_rate_bps) },
              ]} />,
            },
            {
              key: 'license', label: '资质证照',
              children: <Space direction="vertical" size={16} style={{ width: '100%' }}>
                <Descriptions column={3} size="small" bordered items={[
                  { key: 'business', label: '营业执照', children: detail.credential_status.has_business_license ? <Tag color="green">已上传</Tag> : <Tag color="error">缺失</Tag> },
                  { key: 'food', label: '食品经营许可证', children: detail.credential_status.has_food_license ? <Tag color={detail.credential_status.expiring_soon ? 'warning' : 'green'}>{detail.credential_status.expiring_soon ? '即将到期' : '已上传'}</Tag> : <Tag color="error">缺失</Tag> },
                  { key: 'environment', label: '店内环境', children: detail.credential_status.has_environment ? <Tag color="green">{detail.environment_images.length} 张</Tag> : <Tag color="error">缺失</Tag> },
                ]} />
                <div>
                  <Typography.Text strong>营业执照</Typography.Text>
                  <div style={{ marginTop: 8 }}>
                    {detail.business_license_url
                      ? <Image src={detail.business_license_url} width={180} />
                      : <Typography.Text type="secondary">未上传营业执照图片</Typography.Text>}
                  </div>
                  <Descriptions column={2} size="small" bordered style={{ marginTop: 8 }} items={[
                    { key: 'license_no', label: '证照编号', children: detail.license_no ?? '—' },
                    { key: 'license_expire', label: '有效期至', children: detail.license_expire_at ?? '—' },
                    { key: 'updated', label: '更新时间', children: timeText(detail.credentials_updated_at) },
                  ]} />
                </div>
                <div>
                  <Typography.Text strong>食品经营许可证</Typography.Text>
                  <div style={{ marginTop: 8 }}>
                    {detail.food_license_url
                      ? <Image src={detail.food_license_url} width={180} />
                      : <Typography.Text type="secondary">未上传食品经营许可证图片</Typography.Text>}
                  </div>
                  <Descriptions column={2} size="small" bordered style={{ marginTop: 8 }} items={[
                    { key: 'food_no', label: '许可证编号', children: detail.food_license_no ?? '—' },
                    { key: 'food_expire', label: '有效期至', children: <Space>{detail.food_license_expire_at ?? '—'}{detail.license_expiring ? <Tag color="error">30 天内到期</Tag> : null}</Space> },
                  ]} />
                </div>
                <div>
                  <Typography.Text strong>店内环境（{detail.environment_images.length}）</Typography.Text>
                  <div style={{ marginTop: 8 }}>
                    {detail.environment_images.length
                      ? <Space wrap>{detail.environment_images.map((url) => <Image key={url} src={url} width={120} />)}</Space>
                      : <Typography.Text type="secondary">未上传店内环境图片</Typography.Text>}
                  </div>
                </div>
              </Space>,
            },
            { key: 'reviews', label: '评价', children: <StoreReviewManager storeId={detail.id} messageApi={messageApi} canManage={canManage} /> },
            { key: 'activities', label: '营销活动', children: <StoreActivityManager storeId={detail.id} messageApi={messageApi} canManage={canManage} /> },
            { key: 'customers', label: '会员', children: <StoreCustomerPanel storeId={detail.id} /> },
            {
              key: 'members', label: '成员与校区',
              children: <Space direction="vertical" size={16} style={{ width: '100%' }}>
                <div>
                  <Typography.Text strong>主校区未结算汇总</Typography.Text>
                  <Descriptions column={2} size="small" bordered style={{ marginTop: 8 }} items={[
                    { key: 'count', label: '待结算笔数', children: detail.unbilled.item_count },
                    { key: 'goods', label: '商品金额', children: money(detail.unbilled.goods_amount) },
                    { key: 'package', label: '餐盒费', children: money(detail.unbilled.package_fee_amount) },
                    { key: 'packing', label: '打包费', children: money(detail.unbilled.packing_fee_amount) },
                    { key: 'feeDiscount', label: '费用优惠', children: `-${money(detail.unbilled.fee_discount_amount)}` },
                    { key: 'feeRefunded', label: '费用退款', children: money(detail.unbilled.fee_refunded_amount) },
                    { key: 'refunded', label: '退款金额', children: money(detail.unbilled.refunded_amount) },
                    { key: 'commission', label: '平台抽成', children: money(detail.unbilled.commission_amount) },
                    { key: 'distribution', label: '分销佣金', children: money(detail.unbilled.distribution_amount) },
                    { key: 'net', label: '应结金额', children: <Typography.Text strong>{money(detail.unbilled.net_amount)}</Typography.Text> },
                  ]} />
                </div>
                <div>
                  <Typography.Text strong>开通校区（{detail.campuses.length}）</Typography.Text>
                  {isPlatformAdmin ? <Space.Compact style={{ width: '100%', marginTop: 8 }}>
                    <Select
                      showSearch
                      optionFilterProp="label"
                      placeholder="选择待开通校区"
                      style={{ flex: 1 }}
                      loading={campusOptionsLoading}
                      disabled={!canManage}
                      value={selectedCampusId}
                      onChange={setSelectedCampusId}
                      options={campusOptions.filter((option) => !detail.campuses.some((campus) => campus.campus_id === option.value))}
                    />
                    <Popconfirm title="确认为该门店开通所选校区？" onConfirm={() => selectedCampusId && void updateCampus(selectedCampusId, 'enable')} disabled={!canManage || !selectedCampusId}>
                      <Button type="primary" disabled={!canManage || !selectedCampusId} loading={campusBusyId !== null && campusBusyId === selectedCampusId}>开通校区</Button>
                    </Popconfirm>
                  </Space.Compact> : null}
                  <Table
                    rowKey="campus_id"
                    size="small"
                    style={{ marginTop: 8 }}
                    columns={campusColumns}
                    dataSource={detail.campuses}
                    pagination={false}
                    locale={{ emptyText: '暂无开通校区' }}
                  />
                </div>
                <div>
                  <Typography.Text strong>门店成员（{detail.members.length}）</Typography.Text>
                  <Table
                    rowKey="id"
                    size="small"
                    style={{ marginTop: 8 }}
                    columns={memberColumns}
                    dataSource={detail.members}
                    pagination={false}
                    locale={{ emptyText: '暂无成员' }}
                  />
                </div>
              </Space>,
            },
          ]}
        /> : null}
      </Drawer>

      <Modal
        open={ownerLimitOpen}
        title="门店运营上限"
        okText="保存并生效"
        confirmLoading={ownerLimitSaving}
        onOk={() => void saveOwnerLimit()}
        onCancel={() => setOwnerLimitOpen(false)}
      >
        <Alert
          type="info"
          showIcon
          style={{ marginBottom: 16 }}
          message="保存并发布后即时生效，无需重启服务。"
          description="统计同一店主名下待审核、营业中和已暂停的门店；已驳回、已关闭的门店不占名额。"
        />
        <Form layout="vertical">
          <Form.Item label="每人最多运营门店数" required>
            <InputNumber
              min={1}
              max={1000}
              precision={0}
              addonAfter="家"
              style={{ width: '100%' }}
              value={ownerLimitDraft}
              onChange={(value) => setOwnerLimitDraft(value ?? 1)}
            />
          </Form.Item>
        </Form>
      </Modal>

      <Modal
        open={reviewTarget !== null}
        title={`${reviewAction === 'approve' ? '通过' : '驳回'}门店申请 · ${reviewTarget?.name ?? ''}`}
        okText={reviewAction === 'approve' ? '确认通过' : '确认驳回'}
        okButtonProps={{ danger: reviewAction === 'reject' }}
        confirmLoading={reviewBusy}
        onOk={() => void submitReview()}
        onCancel={() => setReviewTarget(null)}
      >
        {reviewAction === 'approve'
          ? <Space direction="vertical" size={12} style={{ width: '100%' }}>
            <Alert type="info" showIcon message="通过后门店立即进入营业中状态，用户端可浏览下单。" />
            <div>
              <Typography.Text>平台抽成比例</Typography.Text>
              <InputNumber
                min={0}
                max={50}
                step={0.5}
                precision={2}
                addonAfter="%"
                style={{ width: '100%', marginTop: 6 }}
                value={reviewRate}
                onChange={(value) => setReviewRate(value ?? 0)}
              />
            </div>
          </Space>
          : <Input.TextArea rows={3} maxLength={500} placeholder="请填写驳回原因（必填，会展示给店主）" value={reviewReason} onChange={(event) => setReviewReason(event.target.value)} />}
      </Modal>

      <Modal
        open={statusTarget !== null}
        title={`${statusAction === 'suspend' ? '暂停' : '关闭'}门店 · ${statusTarget?.name ?? ''}`}
        okText="提交"
        okButtonProps={{ danger: true }}
        confirmLoading={statusBusy}
        onOk={() => void submitStatus()}
        onCancel={() => setStatusTarget(null)}
      >
        <Alert
          type="warning"
          showIcon
          style={{ marginBottom: 12 }}
          message={statusAction === 'suspend' ? '暂停后门店商品将不可下单，恢复营业后重新开放。' : '关闭后门店将停止营业，请谨慎操作。'}
        />
        <Input.TextArea rows={3} maxLength={500} placeholder="请填写原因（必填）" value={statusReason} onChange={(event) => setStatusReason(event.target.value)} />
      </Modal>

      <Modal
        open={editTarget !== null}
        title={`门店设置 · ${editTarget?.name ?? ''}`}
        okText="保存"
        confirmLoading={savingSettings}
        onOk={() => settingsForm.submit()}
        onCancel={() => setEditTarget(null)}
      >
        <Form form={settingsForm} layout="vertical" onFinish={submitSettings}>
          <Divider plain>门店资料</Divider>
          <Form.Item name="name" label="门店名称" rules={[{ required: true, min: 2, max: 80, message: '门店名称需 2-80 个字符' }]}>
            <Input maxLength={80} />
          </Form.Item>
          <Form.Item name="contact_phone" label="联系电话" rules={[{ required: true, message: '请填写联系电话' }, { pattern: /^1[3-9]\d{9}$|^0\d{2,3}-?\d{7,8}$/, message: '请填写正确的手机号或座机号' }]}>
            <Input maxLength={20} />
          </Form.Item>
          <Form.Item name="address" label="门店地址">
            <Input maxLength={255} />
          </Form.Item>
          <Form.Item name="business_hours" label="营业时间">
            <Input maxLength={60} placeholder="例如 09:00-22:00" />
          </Form.Item>
          <Form.Item name="logo_url" label="门店 Logo 链接">
            <Input maxLength={1500} placeholder="https://..." />
          </Form.Item>
          <Form.Item name="description" label="门店简介">
            <Input.TextArea rows={2} maxLength={500} />
          </Form.Item>
          <Divider plain>结算与抽成</Divider>
          <Form.Item name="commission_rate" label="平台抽成比例（%）" rules={[{ required: true, message: '请填写抽成比例' }]}>
            <InputNumber min={0} max={50} step={0.5} precision={2} addonAfter="%" style={{ width: '100%' }} />
          </Form.Item>
          <Divider plain>营业与配送</Divider>
          <Form.Item name="business_status" label="营业状态" rules={[{ required: true }]}>
            <Select options={[{ value: 'open', label: '营业中' }, { value: 'resting', label: '打烊' }]} />
          </Form.Item>
          <Form.Item name="announcement" label="店铺公告">
            <Input.TextArea rows={2} maxLength={500} placeholder="展示在门店主页的公告" />
          </Form.Item>
          <Form.Item name="tags_text" label="门店标签" extra="多个标签用英文逗号分隔，最多 6 个。">
            <Input placeholder="校园推荐,免配送费" />
          </Form.Item>
          <Space size={12} style={{ width: '100%' }} align="start">
            <Form.Item name="min_order" label="起送金额（元）" rules={[{ required: true }]}>
              <InputNumber min={0} max={100000} step={1} precision={2} addonBefore="¥" />
            </Form.Item>
            <Form.Item name="package_fee" label="餐盒费（元/单）" rules={[{ required: true }]}>
              <InputNumber min={0} max={1000} step={1} precision={2} addonBefore="¥" />
            </Form.Item>
            <Form.Item name="shipping_fee" label="配送费（元）" rules={[{ required: true }]}>
              <InputNumber min={0} max={1000} step={1} precision={2} addonBefore="¥" />
            </Form.Item>
          </Space>
          <Form.Item name="free_shipping_threshold" label="包邮门槛（元）" extra="留空表示不设置包邮门槛。">
            <InputNumber min={0} max={1000000} step={1} precision={2} addonBefore="¥" placeholder="留空表示不包邮" style={{ width: '100%' }} />
          </Form.Item>
          <Space size={12} style={{ width: '100%' }} align="start">
            <Form.Item name="delivery_minutes" label="预计送达（分钟）" rules={[{ required: true }]}>
              <InputNumber min={1} max={240} />
            </Form.Item>
            <Form.Item name="delivery_radius" label="配送范围（米）" rules={[{ required: true }]} extra="0 表示不限配送范围">
              <InputNumber min={0} max={50000} step={100} />
            </Form.Item>
            <Form.Item name="support_delivery" label="支持配送" valuePropName="checked">
              <Switch />
            </Form.Item>
            <Form.Item name="support_pickup" label="支持自提" valuePropName="checked">
              <Switch />
            </Form.Item>
          </Space>
          <Form.Item name="service_phone" label="客服电话">
            <Input maxLength={30} />
          </Form.Item>
          <Divider plain>运营位</Divider>
          <Space size={12} style={{ width: '100%' }} align="start">
            <Form.Item name="is_recommended" label="平台推荐" valuePropName="checked">
              <Switch />
            </Form.Item>
            <Form.Item name="heat" label="热度" rules={[{ required: true }]}>
              <InputNumber min={0} max={1000000} />
            </Form.Item>
            <Form.Item name="sort_weight" label="排序权重" rules={[{ required: true }]}>
              <InputNumber min={-100000} max={100000} />
            </Form.Item>
          </Space>
          <Divider plain>资质证照</Divider>
          <Space size={12} style={{ width: '100%' }} align="start">
            <Form.Item name="license_no" label="营业执照号">
              <Input maxLength={60} />
            </Form.Item>
            <Form.Item name="license_expire_at" label="执照到期日">
              <Input type="date" />
            </Form.Item>
          </Space>
          <Space size={12} style={{ width: '100%' }} align="start">
            <Form.Item name="food_license_no" label="食品经营许可证号">
              <Input maxLength={60} />
            </Form.Item>
            <Form.Item name="food_license_expire_at" label="食品许可证到期日">
              <Input type="date" />
            </Form.Item>
          </Space>
        </Form>
      </Modal>

      <StoreBulkImportModal
        open={bulkImportOpen}
        canManage={canManage}
        messageApi={messageApi}
        onClose={() => setBulkImportOpen(false)}
        onDone={() => void load()}
      />
    </>
  )
}

function ProductsTab({ messageApi, canManage }: { messageApi: MessageInstance; canManage: boolean }) {
  const [items, setItems] = useState<AdminStoreProduct[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [status, setStatus] = useState<string | undefined>(undefined)
  const [storeId, setStoreId] = useState('')
  const [appliedStoreId, setAppliedStoreId] = useState('')
  const [keyword, setKeyword] = useState('')
  const [appliedKeyword, setAppliedKeyword] = useState('')
  const [campusFilter, setCampusFilter] = useState<string | undefined>(undefined)
  const [loading, setLoading] = useState(false)
  const [busyId, setBusyId] = useState<string | null>(null)
  const [offTarget, setOffTarget] = useState<AdminStoreProduct | null>(null)
  const [offReason, setOffReason] = useState('')
  const [offBusy, setOffBusy] = useState(false)
  const [selectedKeys, setSelectedKeys] = useState<Array<string | number>>([])
  const [selectedRows, setSelectedRows] = useState<AdminStoreProduct[]>([])
  const [importOpen, setImportOpen] = useState(false)
  const [batchOpen, setBatchOpen] = useState(false)
  const [batchOffOpen, setBatchOffOpen] = useState(false)
  const [batchOffReason, setBatchOffReason] = useState('')
  const [batchOffBusy, setBatchOffBusy] = useState(false)
  const [batchOffErrors, setBatchOffErrors] = useState<string[]>([])
  const campus = useCampusOptions(messageApi)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminStoreProducts({ store_id: appliedStoreId, status, keyword: appliedKeyword, campus_id: campusFilter, page, page_size: pageSize })
      setItems(result.items)
      setTotal(result.pagination.total)
      setSelectedKeys([])
      setSelectedRows([])
    } catch (error) {
      messageApi.error(failText(error, '门店商品加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [appliedKeyword, appliedStoreId, campusFilter, messageApi, page, pageSize, status])

  useEffect(() => { void load() }, [load])

  const downloadTemplate = async () => {
    try {
      const blob = await downloadAdminStoreProductTemplate()
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = '门店商品导入模板.xlsx'
      anchor.click()
      URL.revokeObjectURL(url)
    } catch (error) {
      messageApi.error(failText(error, '模板下载失败。'))
    }
  }

  const selectedStoreIds = Array.from(new Set(selectedRows.map((row) => row.store?.id).filter((id): id is string => Boolean(id))))
  const batchStoreId = selectedStoreIds.length === 1 ? selectedStoreIds[0] : null

  const openBatch = () => {
    if (selectedRows.length === 0) {
      messageApi.warning('请先勾选要批量修改的商品。')
      return
    }
    if (batchStoreId === null) {
      messageApi.error('请只勾选同一门店的商品后再批量修改。')
      return
    }
    setBatchOpen(true)
  }

  const submitOffShelf = async () => {
    if (!offTarget) return
    if (!offReason.trim()) {
      messageApi.warning('请填写平台下架原因。')
      return
    }
    setOffBusy(true)
    try {
      await updateAdminStoreProductStatus(offTarget.id, { action: 'off_shelf', reason: offReason.trim() })
      messageApi.success('商品已平台下架。')
      setOffTarget(null)
      setOffReason('')
      void load()
    } catch (error) {
      messageApi.error(failText(error, '平台下架失败。'))
    } finally {
      setOffBusy(false)
    }
  }

  const clearBlock = async (record: AdminStoreProduct) => {
    setBusyId(record.id)
    try {
      await updateAdminStoreProductStatus(record.id, { action: 'clear_block' })
      messageApi.success('已解除平台下架限制。')
      void load()
    } catch (error) {
      messageApi.error(failText(error, '解除下架限制失败。'))
    } finally {
      setBusyId(null)
    }
  }

  const submitBatchOffShelf = async () => {
    if (selectedKeys.length === 0) return
    if (selectedKeys.length > 200) {
      messageApi.warning('一次最多批量下架 200 个商品，请减少选择后重试。')
      return
    }
    if (!batchOffReason.trim()) {
      messageApi.warning('请填写平台下架原因。')
      return
    }
    setBatchOffBusy(true)
    try {
      const result = await batchAdminStoreProductStatus(selectedKeys.map(String), { action: 'off_shelf', reason: batchOffReason.trim() })
      setBatchOffOpen(false)
      setBatchOffReason('')
      void load()
      if (result.errors.length > 0) {
        setBatchOffErrors(result.errors)
      } else if (result.succeeded > 0) {
        messageApi.success(`已批量下架 ${result.succeeded} 个商品${result.skipped > 0 ? `，跳过 ${result.skipped} 个（已处于平台下架状态）` : ''}。`)
      } else {
        messageApi.warning('没有商品被下架（所选商品可能已处于平台下架状态）。')
      }
    } catch (error) {
      messageApi.error(failText(error, '批量下架失败。'))
    } finally {
      setBatchOffBusy(false)
    }
  }

  const columns: ColumnsType<AdminStoreProduct> = [
    {
      title: '商品', width: 280,
      render: (_, record) => <PCell name={record.name} sub={record.id} img={record.cover_url} />,
    },
    { title: '所属门店', width: 160, render: (_, record) => record.store?.name ?? '—' },
    { title: '学校（主校区）', width: 160, render: (_, record) => record.campus?.name ?? '—' },
    { title: '价格区间', width: 150, render: (_, record) => priceRange(record.price_from, record.price_to) },
    { title: '规格数', width: 90, render: (_, record) => record.sku_count },
    { title: '状态', width: 100, render: (_, record) => <ProductStatusTag status={record.status} /> },
    {
      title: '平台下架原因', width: 200,
      render: (_, record) => record.admin_off_shelf_reason
        ? <Typography.Text type="secondary" style={{ fontSize: 12 }}>{record.admin_off_shelf_reason}</Typography.Text>
        : '—',
    },
    { title: '创建时间', width: 180, render: (_, record) => timeText(record.created_at) },
    {
      title: '操作', width: 220, fixed: 'right',
      render: (_, record) => <Space size={0} wrap>
        <Button
          type="link"
          size="small"
          danger
          disabled={!canManage || record.status !== 'on_sale'}
          onClick={() => { setOffTarget(record); setOffReason('') }}
        >平台下架</Button>
        {record.admin_off_shelf_reason
          ? <Popconfirm title="解除平台下架限制？解除后门店可自行重新上架。" onConfirm={() => void clearBlock(record)} disabled={!canManage}>
            <Button type="link" size="small" disabled={!canManage || busyId === record.id} loading={busyId === record.id}>解除下架限制</Button>
          </Popconfirm>
          : null}
      </Space>,
    },
  ]

  return (
    <>
      <Space wrap style={{ marginBottom: 12 }}>
        <Select
          allowClear
          showSearch
          optionFilterProp="label"
          placeholder="全部学校"
          style={{ width: 200 }}
          value={campusFilter}
          loading={campus.loading}
          onChange={(value) => { setCampusFilter(value); setPage(1) }}
          options={campus.options}
        />
        <Input
          placeholder="门店 ID（public_id）"
          allowClear
          style={{ width: 220 }}
          value={storeId}
          onChange={(event) => setStoreId(event.target.value)}
          onPressEnter={() => { setAppliedStoreId(storeId.trim()); setPage(1) }}
        />
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 140 }}
          value={status}
          onChange={(value) => { setStatus(value); setPage(1) }}
          options={ADMIN_STORE_PRODUCT_STATUS_OPTIONS.map((item) => ({ value: item.value, label: item.label }))}
        />
        <Input.Search
          placeholder="商品名称"
          allowClear
          style={{ width: 220 }}
          value={keyword}
          onChange={(event) => setKeyword(event.target.value)}
          onSearch={(value) => { setAppliedKeyword(value.trim()); setPage(1) }}
        />
        <Button type="primary" onClick={() => { setAppliedStoreId(storeId.trim()); setAppliedKeyword(keyword.trim()); setPage(1) }}>查询</Button>
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
        <Button onClick={() => void downloadTemplate()}>下载模板</Button>
        <Button icon={<UploadOutlined />} disabled={!canManage} onClick={() => setImportOpen(true)}>导入商品</Button>
        <Button type="primary" ghost disabled={!canManage || selectedKeys.length === 0} onClick={openBatch}>
          批量改商品{selectedKeys.length ? `（${selectedKeys.length}）` : ''}
        </Button>
        <Button
          danger
          disabled={!canManage || selectedKeys.length === 0 || selectedKeys.length > 200}
          title={selectedKeys.length > 200 ? '一次最多批量下架 200 个商品，请减少选择' : undefined}
          onClick={() => { setBatchOffReason(''); setBatchOffOpen(true) }}
        >
          批量下架{selectedKeys.length ? `（${selectedKeys.length}）` : ''}
        </Button>
      </Space>
      <Table
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        rowSelection={{
          selectedRowKeys: selectedKeys,
          preserveSelectedRowKeys: true,
          onChange: (keys, rows) => {
            setSelectedKeys(keys as Array<string | number>)
            setSelectedRows(rows as AdminStoreProduct[])
          },
        }}
        scroll={{ x: 1560 }}
        pagination={{ current: page, pageSize, total, showTotal: (value) => `共 ${value} 个商品`, onChange: (nextPage, nextSize) => { setPage(nextSize !== pageSize ? 1 : nextPage); setPageSize(nextSize) } }}
      />

      <Modal
        open={offTarget !== null}
        title={`平台下架 · ${offTarget?.name ?? ''}`}
        okText="确认下架"
        okButtonProps={{ danger: true }}
        confirmLoading={offBusy}
        onOk={() => void submitOffShelf()}
        onCancel={() => setOffTarget(null)}
      >
        <Alert type="warning" showIcon style={{ marginBottom: 12 }} message="平台下架后商品立即停止售卖，原因会展示给门店，门店需由平台解除限制后才能重新上架。" />
        <Input.TextArea rows={3} maxLength={500} placeholder="请填写平台下架原因（必填）" value={offReason} onChange={(event) => setOffReason(event.target.value)} />
      </Modal>

      <Modal
        open={batchOffOpen}
        title={`批量平台下架（已选 ${selectedKeys.length} 个商品）`}
        okText="确认下架"
        okButtonProps={{ danger: true }}
        confirmLoading={batchOffBusy}
        onOk={() => void submitBatchOffShelf()}
        onCancel={() => setBatchOffOpen(false)}
      >
        <Alert type="warning" showIcon style={{ marginBottom: 12 }} message="批量下架后所选商品立即停止售卖，原因会展示给门店，门店需由平台解除限制后才能重新上架。已处于平台下架状态的商品会被自动跳过。" />
        <Input.TextArea rows={3} maxLength={500} placeholder="请填写平台下架原因（必填）" value={batchOffReason} onChange={(event) => setBatchOffReason(event.target.value)} />
      </Modal>

      <Modal
        open={batchOffErrors.length > 0}
        title={`以下 ${batchOffErrors.length} 个商品未能下架`}
        footer={<Button type="primary" onClick={() => setBatchOffErrors([])}>知道了</Button>}
        onCancel={() => setBatchOffErrors([])}
      >
        <Alert type="warning" showIcon style={{ marginBottom: 12 }} message="其余商品已正常处理；以下商品因状态校验或异常未下架，请核对原因后单独处理。" />
        <ul style={{ maxHeight: 320, overflow: 'auto', paddingLeft: 20, marginBottom: 0 }}>
          {batchOffErrors.map((error, index) => <li key={index} style={{ marginBottom: 4 }}>{error}</li>)}
        </ul>
      </Modal>

      <StoreProductImportModal
        open={importOpen}
        onClose={() => setImportOpen(false)}
        onDone={() => void load()}
        messageApi={messageApi}
        canManage={canManage}
      />
      <StoreProductBatchModal
        open={batchOpen}
        onClose={() => setBatchOpen(false)}
        onDone={() => void load()}
        messageApi={messageApi}
        canManage={canManage}
        storeId={batchStoreId}
        products={selectedRows}
      />
    </>
  )
}

function SettlementsTab({ messageApi, canSettle }: { messageApi: MessageInstance; canSettle: boolean }) {
  const [items, setItems] = useState<AdminStoreSettlement[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [status, setStatus] = useState<string | undefined>(undefined)
  const [storeId, setStoreId] = useState('')
  const [appliedStoreId, setAppliedStoreId] = useState('')
  const [campusFilter, setCampusFilter] = useState<string | undefined>(undefined)
  const [campusFilterOptions, setCampusFilterOptions] = useState<Array<{ value: string; label: string }>>([])
  const [campusFilterOptionsLoading, setCampusFilterOptionsLoading] = useState(false)
  const [loading, setLoading] = useState(false)
  const [busyId, setBusyId] = useState<string | null>(null)
  const [createOpen, setCreateOpen] = useState(false)
  const [storeOptions, setStoreOptions] = useState<Array<{ value: string; label: string }>>([])
  const [storeOptionsLoading, setStoreOptionsLoading] = useState(false)
  const [createStore, setCreateStore] = useState<string | undefined>(undefined)
  const [createCampus, setCreateCampus] = useState<string | undefined>(undefined)
  const [createStoreCampuses, setCreateStoreCampuses] = useState<AdminStoreCampus[]>([])
  const [createCampusLoading, setCreateCampusLoading] = useState(false)
  const [periodStart, setPeriodStart] = useState<string | null>(null)
  const [periodEnd, setPeriodEnd] = useState<string | null>(null)
  const [rangeKey, setRangeKey] = useState(0)
  const [remark, setRemark] = useState('')
  const [preview, setPreview] = useState<AdminStoreSettlementPreview | null>(null)
  const [previewing, setPreviewing] = useState(false)
  const [creating, setCreating] = useState(false)
  const [detail, setDetail] = useState<AdminStoreSettlementDetail | null>(null)
  const [detailLoading, setDetailLoading] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminStoreSettlements({ status, store_id: appliedStoreId, campus_id: campusFilter, page, page_size: pageSize })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch (error) {
      messageApi.error(failText(error, '结算批次加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [appliedStoreId, campusFilter, messageApi, page, pageSize, status])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    const loadCampusFilterOptions = async () => {
      setCampusFilterOptionsLoading(true)
      try {
        const result = await listCampusOptions({ limit: 5000 })
        setCampusFilterOptions(result.items.map((campus) => ({ value: campus.id, label: campus.name })))
      } catch (error) {
        messageApi.error(failText(error, '校区筛选项加载失败。'))
      } finally {
        setCampusFilterOptionsLoading(false)
      }
    }
    void loadCampusFilterOptions()
  }, [messageApi])

  const openCreate = async () => {
    setCreateOpen(true)
    setCreateStore(undefined)
    setCreateCampus(undefined)
    setCreateStoreCampuses([])
    setPeriodStart(null)
    setPeriodEnd(null)
    setRangeKey((current) => current + 1)
    setRemark('')
    setPreview(null)
    setStoreOptionsLoading(true)
    try {
      const result = await listAdminStores({ status: 'active', page: 1, page_size: 50 })
      setStoreOptions(result.items.map((store) => ({ value: store.id, label: `${store.name}${store.campus_name ? ` · ${store.campus_name}` : ''}` })))
    } catch (error) {
      messageApi.error(failText(error, '门店候选加载失败。'))
    } finally {
      setStoreOptionsLoading(false)
    }
  }

  const loadCreateStoreCampuses = async (storeId: string) => {
    setCreateCampus(undefined)
    setCreateStoreCampuses([])
    setCreateCampusLoading(true)
    try {
      const storeDetail = await getAdminStoreDetail(storeId)
      setCreateStoreCampuses(storeDetail.campuses)
      const activeCampuses = storeDetail.campuses.filter((campus) => campus.status === 'active')
      setCreateCampus((activeCampuses.find((campus) => campus.is_primary) ?? activeCampuses[0])?.campus_id)
    } catch (error) {
      messageApi.error(failText(error, '门店结算校区加载失败。'))
    } finally {
      setCreateCampusLoading(false)
    }
  }

  const runPreview = async () => {
    if (!createStore || !createCampus || !periodStart || !periodEnd) {
      messageApi.warning('请选择门店、结算校区与结算周期。')
      return
    }
    setPreviewing(true)
    try {
      setPreview(await previewAdminStoreSettlement(createStore, { period_start: periodStart, period_end: periodEnd }, createCampus))
    } catch (error) {
      messageApi.error(failText(error, '结算预览失败。'))
    } finally {
      setPreviewing(false)
    }
  }

  const submitCreate = async () => {
    if (!createStore || !createCampus || !periodStart || !periodEnd || !preview) return
    setCreating(true)
    try {
      const created = await createAdminStoreSettlement(createStore, {
        period_start: periodStart,
        period_end: periodEnd,
        ...(remark.trim() ? { remark: remark.trim() } : {}),
      }, createCampus)
      messageApi.success(`结算批次 ${created.batch_no} 已生成。`)
      setCreateOpen(false)
      void load()
    } catch (error) {
      messageApi.error(failText(error, '生成结算批次失败。'))
    } finally {
      setCreating(false)
    }
  }

  const openDetail = async (record: AdminStoreSettlement) => {
    setDetailLoading(true)
    setDetail({ ...record, items: [] })
    try {
      setDetail(await getAdminStoreSettlement(record.id))
    } catch (error) {
      messageApi.error(failText(error, '结算明细加载失败。'))
    } finally {
      setDetailLoading(false)
    }
  }

  const act = async (record: AdminStoreSettlement, action: 'confirm' | 'pay') => {
    setBusyId(record.id)
    try {
      if (action === 'confirm') await confirmAdminStoreSettlement(record.id)
      else await payAdminStoreSettlement(record.id)
      messageApi.success(action === 'confirm' ? '结算批次已确认。' : '已标记打款完成。')
      void load()
    } catch (error) {
      messageApi.error(failText(error, action === 'confirm' ? '确认失败。' : '标记打款失败。'))
    } finally {
      setBusyId(null)
    }
  }

  const columns: ColumnsType<AdminStoreSettlement> = [
    { title: '批次号', width: 220, render: (_, record) => <Typography.Text strong copyable>{record.batch_no}</Typography.Text> },
    { title: '门店', width: 160, render: (_, record) => record.store?.name ?? '—' },
    { title: '校区', width: 140, render: (_, record) => record.campus_name ?? '—' },
    { title: '结算周期', width: 200, render: (_, record) => `${record.period_start} ~ ${record.period_end}` },
    { title: '商品金额', width: 120, render: (_, record) => money(record.goods_amount) },
    { title: '费用', width: 160, render: (_, record) => `餐盒 ${money(record.package_fee_amount)} / 打包 ${money(record.packing_fee_amount)}` },
    { title: '退款', width: 110, render: (_, record) => money(record.refunded_amount) },
    { title: '平台抽成', width: 120, render: (_, record) => money(record.commission_amount) },
    { title: '分销佣金', width: 120, render: (_, record) => money(record.distribution_amount) },
    { title: '应结金额', width: 120, render: (_, record) => <Typography.Text strong>{money(record.net_amount)}</Typography.Text> },
    { title: '笔数', width: 80, render: (_, record) => record.item_count },
    { title: '状态', width: 100, render: (_, record) => <SettlementStatusTag status={record.status} /> },
    {
      title: '确认 / 打款时间', width: 200,
      render: (_, record) => <div>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>确认 {timeText(record.confirmed_at)}</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>打款 {timeText(record.paid_at)}</Typography.Text>
      </div>,
    },
    {
      title: '操作', width: 220, fixed: 'right',
      render: (_, record) => <Space size={0} wrap>
        <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => void openDetail(record)}>查看明细</Button>
        {record.status === 'pending'
          ? <Popconfirm title="确认该结算批次？确认后不可修改金额。" onConfirm={() => void act(record, 'confirm')} disabled={!canSettle}>
            <Button type="link" size="small" disabled={!canSettle || busyId === record.id} loading={busyId === record.id}>确认</Button>
          </Popconfirm>
          : null}
        {record.status === 'confirmed'
          ? <Popconfirm title={`确认已将 ${money(record.net_amount)} 打款给门店？`} onConfirm={() => void act(record, 'pay')} disabled={!canSettle}>
            <Button type="link" size="small" disabled={!canSettle || busyId === record.id} loading={busyId === record.id}>标记打款完成</Button>
          </Popconfirm>
          : null}
      </Space>,
    },
  ]

  const detailItemColumns: ColumnsType<AdminStoreSettlementDetail['items'][number]> = [
    { title: '订单明细 ID', width: 130, render: (_, record) => record.order_item_id },
    { title: '订单 ID', width: 130, render: (_, record) => record.order_id },
    { title: '商品金额', width: 110, render: (_, record) => money(record.goods_amount) },
    { title: '餐盒费', width: 100, render: (_, record) => money(record.package_fee_amount) },
    { title: '打包费', width: 100, render: (_, record) => money(record.packing_fee_amount) },
    { title: '费用优惠', width: 100, render: (_, record) => `-${money(record.fee_discount_amount)}` },
    { title: '退款', width: 100, render: (_, record) => money(record.refunded_amount) },
    { title: '平台抽成', width: 110, render: (_, record) => money(record.commission_amount) },
    { title: '分销佣金', width: 110, render: (_, record) => money(record.distribution_amount) },
    { title: '应结金额', width: 110, render: (_, record) => money(record.net_amount) },
  ]

  return (
    <>
      <Space wrap style={{ marginBottom: 12 }}>
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 140 }}
          value={status}
          onChange={(value) => { setStatus(value); setPage(1) }}
          options={ADMIN_STORE_SETTLEMENT_STATUS_OPTIONS.map((item) => ({ value: item.value, label: item.label }))}
        />
        <Select
          allowClear
          showSearch
          optionFilterProp="label"
          placeholder="全部校区"
          style={{ width: 180 }}
          loading={campusFilterOptionsLoading}
          value={campusFilter}
          onChange={(value) => { setCampusFilter(value); setPage(1) }}
          options={campusFilterOptions}
        />
        <Input
          placeholder="门店 ID（public_id）"
          allowClear
          style={{ width: 220 }}
          value={storeId}
          onChange={(event) => setStoreId(event.target.value)}
          onPressEnter={() => { setAppliedStoreId(storeId.trim()); setPage(1) }}
        />
        <Button onClick={() => { setAppliedStoreId(storeId.trim()); setPage(1) }}>查询</Button>
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
        <Button type="primary" icon={<PlusOutlined />} disabled={!canSettle} onClick={() => void openCreate()}>新建结算批次</Button>
      </Space>
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 12 }}
        message="结算批次按门店与校区归集已完成且未结算的订单商品，平台抽成按门店当前比例计算，分销佣金按订单快照与退款冲回后的净额扣除；确认后才能标记打款完成。"
      />
      <Table
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        scroll={{ x: 1700 }}
        pagination={{ current: page, pageSize, total, showTotal: (value) => `共 ${value} 个批次`, onChange: (nextPage, nextSize) => { setPage(nextSize !== pageSize ? 1 : nextPage); setPageSize(nextSize) } }}
      />

      <Modal
        open={createOpen}
        width={620}
        title="新建结算批次"
        okText="生成结算批次"
        okButtonProps={{ disabled: preview === null }}
        confirmLoading={creating}
        onOk={() => void submitCreate()}
        onCancel={() => setCreateOpen(false)}
      >
        <Space direction="vertical" size={12} style={{ width: '100%' }}>
          <Select
            showSearch
            optionFilterProp="label"
            placeholder="选择门店"
            style={{ width: '100%' }}
            loading={storeOptionsLoading}
            value={createStore}
            onChange={(value) => { setCreateStore(value); setPreview(null); void loadCreateStoreCampuses(value) }}
            options={storeOptions}
          />
          <Select
            showSearch
            optionFilterProp="label"
            placeholder="结算校区"
            style={{ width: '100%' }}
            disabled={!createStore}
            loading={createCampusLoading}
            value={createCampus}
            onChange={(value) => { setCreateCampus(value); setPreview(null) }}
            options={createStoreCampuses.filter((campus) => campus.status === 'active').map((campus) => ({
              value: campus.campus_id,
              label: `${campus.campus_name}${campus.is_primary ? '（主校区）' : ''}`,
            }))}
          />
          <DatePicker.RangePicker
            key={rangeKey}
            style={{ width: '100%' }}
            onChange={(_, dateStrings) => {
              setPeriodStart(dateStrings[0] || null)
              setPeriodEnd(dateStrings[1] || null)
              setPreview(null)
            }}
          />
          <Input.TextArea rows={2} maxLength={500} placeholder="备注（选填）" value={remark} onChange={(event) => setRemark(event.target.value)} />
          <Space>
            <Button loading={previewing} disabled={!createStore || !createCampus || !periodStart || !periodEnd} onClick={() => void runPreview()}>预览汇总</Button>
            <Typography.Text type="secondary" style={{ fontSize: 12 }}>先预览所选周期内的应结金额，再确认生成批次。</Typography.Text>
          </Space>
          {preview
            ? <Descriptions column={2} size="small" bordered items={[
              { key: 'period', label: '结算周期', children: `${preview.period_start} ~ ${preview.period_end}` },
              { key: 'campus', label: '结算校区', children: preview.campus_name },
              { key: 'rate', label: '抽成比例', children: percentText(preview.commission_rate_bps) },
              { key: 'count', label: '待结算笔数', children: preview.item_count },
              { key: 'goods', label: '商品金额', children: money(preview.goods_amount) },
              { key: 'package', label: '餐盒费', children: money(preview.package_fee_amount) },
              { key: 'packing', label: '打包费', children: money(preview.packing_fee_amount) },
              { key: 'feeDiscount', label: '费用优惠', children: `-${money(preview.fee_discount_amount)}` },
              { key: 'feeRefunded', label: '费用退款', children: money(preview.fee_refunded_amount) },
              { key: 'refunded', label: '退款金额', children: money(preview.refunded_amount) },
              { key: 'commission', label: '平台抽成', children: money(preview.commission_amount) },
              { key: 'distribution', label: '分销佣金', children: money(preview.distribution_amount) },
              { key: 'net', label: '应结金额', children: <Typography.Text strong>{money(preview.net_amount)}</Typography.Text> },
            ]} />
            : null}
        </Space>
      </Modal>

      <Modal
        open={detail !== null}
        width={820}
        title={detail ? `结算明细 · ${detail.batch_no}` : '结算明细'}
        footer={<Button type="primary" onClick={() => setDetail(null)}>关闭</Button>}
        onCancel={() => setDetail(null)}
      >
        {detail ? <Space direction="vertical" size={12} style={{ width: '100%' }}>
          <Descriptions column={2} size="small" bordered items={[
            { key: 'store', label: '门店', children: detail.store?.name ?? '—' },
            { key: 'campus', label: '校区', children: detail.campus_name ?? '—' },
            { key: 'status', label: '状态', children: <SettlementStatusTag status={detail.status} /> },
            { key: 'period', label: '结算周期', children: `${detail.period_start} ~ ${detail.period_end}` },
            { key: 'count', label: '结算笔数', children: detail.item_count },
            { key: 'goods', label: '商品金额', children: money(detail.goods_amount) },
            { key: 'package', label: '餐盒费', children: money(detail.package_fee_amount) },
            { key: 'packing', label: '打包费', children: money(detail.packing_fee_amount) },
            { key: 'feeDiscount', label: '费用优惠', children: `-${money(detail.fee_discount_amount)}` },
            { key: 'feeRefunded', label: '费用退款', children: money(detail.fee_refunded_amount) },
            { key: 'refunded', label: '退款金额', children: money(detail.refunded_amount) },
            { key: 'commission', label: '平台抽成', children: money(detail.commission_amount) },
            { key: 'distribution', label: '分销佣金', children: money(detail.distribution_amount) },
            { key: 'net', label: '应结金额', children: <Typography.Text strong>{money(detail.net_amount)}</Typography.Text> },
            { key: 'remark', label: '备注', children: detail.remark || '—' },
            { key: 'paid', label: '打款时间', children: timeText(detail.paid_at) },
          ]} />
          <Table
            rowKey="id"
            size="small"
            loading={detailLoading}
            columns={detailItemColumns}
            dataSource={detail.items}
            pagination={false}
            locale={{ emptyText: '暂无明细' }}
          />
        </Space> : null}
      </Modal>
    </>
  )
}

function useActiveStoreOptions(messageApi: MessageInstance, campusId?: string) {
  const [options, setOptions] = useState<Array<{ value: string; label: string }>>([])
  const [loading, setLoading] = useState(false)
  useEffect(() => {
    let active = true
    setLoading(true)
    listAdminStoreOptions({ campus_id: campusId })
      .then((result) => {
        if (active) setOptions(result.items.map((store) => ({ value: store.id, label: `${store.name}${store.campus_name ? ` · ${store.campus_name}` : ''}` })))
      })
      .catch((error) => messageApi.error(failText(error, '门店候选加载失败。')))
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [campusId, messageApi])
  return { options, loading }
}

function StoresAnalyticsTab({ messageApi }: { messageApi: MessageInstance }) {
  const campus = useCampusOptions(messageApi)
  const [campusId, setCampusId] = useState<string | undefined>(undefined)
  const { options: storeOptions, loading: storeLoading } = useActiveStoreOptions(messageApi, campusId)
  const [storeId, setStoreId] = useState<string | undefined>(undefined)
  const [range, setRange] = useState<'7' | '30'>('7')
  const [stats, setStats] = useState<AdminStoreStats | null>(null)
  const [loading, setLoading] = useState(false)

  useEffect(() => {
    if (!storeId) { setStats(null); return }
    let active = true
    setLoading(true)
    getAdminStoreStats(storeId, range)
      .then((result) => { if (active) setStats(result) })
      .catch((error) => messageApi.error(failText(error, '经营统计加载失败。')))
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [messageApi, range, storeId])

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <Space wrap>
        <Select
          allowClear
          showSearch
          optionFilterProp="label"
          placeholder="全部学校"
          style={{ width: 200 }}
          value={campusId}
          loading={campus.loading}
          onChange={(value) => { setCampusId(value); setStoreId(undefined) }}
          options={campus.options}
        />
        <Select
          showSearch
          optionFilterProp="label"
          placeholder="选择门店"
          style={{ width: 280 }}
          value={storeId}
          loading={storeLoading}
          onChange={setStoreId}
          options={storeOptions}
        />
        <Radio.Group value={range} onChange={(event) => setRange(event.target.value)} optionType="button" buttonStyle="solid">
          <Radio.Button value="7">近 7 天</Radio.Button>
          <Radio.Button value="30">近 30 天</Radio.Button>
        </Radio.Group>
      </Space>
      {!storeId ? <Alert type="info" showIcon message="请选择门店查看经营统计。" /> : null}
      {stats ? <Space direction="vertical" size={16} style={{ width: '100%' }}>
        <Space wrap size={32}>
          <Statistic title="营业额" value={stats.summary.gross_amount / 100} precision={2} prefix="¥" />
          <Statistic title="商户实收" value={stats.summary.merchant_income / 100} precision={2} prefix="¥" />
          <Statistic title="有效订单" value={stats.summary.valid_order_count} />
          <Statistic title="客单价" value={stats.summary.avg_order_amount / 100} precision={2} prefix="¥" />
          <Statistic title="无效订单" value={stats.summary.invalid_order_count} />
          <Statistic title="退款金额" value={stats.summary.refunded_amount / 100} precision={2} prefix="¥" />
        </Space>
        <Table
          rowKey="date"
          size="small"
          loading={loading}
          pagination={false}
          dataSource={stats.trend}
          columns={[
            { title: '日期', dataIndex: 'date' },
            { title: '营业额', render: (_, record) => money(record.gross_amount) },
            { title: '订单数', dataIndex: 'order_count' },
          ] as ColumnsType<AdminStoreStats['trend'][number]>}
          locale={{ emptyText: '暂无趋势数据' }}
        />
        <Table
          rowKey="product_name"
          size="small"
          pagination={false}
          dataSource={stats.items}
          columns={[
            { title: '商品', dataIndex: 'product_name' },
            { title: '销量', dataIndex: 'quantity' },
            { title: '营业额', render: (_, record) => money(record.gross_amount) },
          ] as ColumnsType<AdminStoreStats['items'][number]>}
          locale={{ emptyText: '暂无商品销量数据' }}
        />
      </Space> : null}
    </Space>
  )
}

function StoreActivitiesTab({ messageApi, canManage }: { messageApi: MessageInstance; canManage: boolean }) {
  const campus = useCampusOptions(messageApi)
  const [campusId, setCampusId] = useState<string | undefined>(undefined)
  const { options: storeOptions, loading: storeLoading } = useActiveStoreOptions(messageApi, campusId)
  const [storeId, setStoreId] = useState<string | undefined>(undefined)

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <Space wrap>
        <Select
          allowClear
          showSearch
          optionFilterProp="label"
          placeholder="全部学校"
          style={{ width: 200 }}
          value={campusId}
          loading={campus.loading}
          onChange={(value) => { setCampusId(value); setStoreId(undefined) }}
          options={campus.options}
        />
        <Select
          showSearch
          optionFilterProp="label"
          placeholder="选择门店"
          style={{ width: 280 }}
          value={storeId}
          loading={storeLoading}
          onChange={setStoreId}
          options={storeOptions}
        />
      </Space>
      {storeId
        ? <StoreActivityManager storeId={storeId} messageApi={messageApi} canManage={canManage} />
        : <Alert type="info" showIcon message="请选择门店管理营销活动。" />}
    </Space>
  )
}

interface ActivityFormValues {
  type: AdminStoreActivity['type']
  title: string
  threshold: number
  discount: number
  enabled: boolean
  starts_at?: string
  ends_at?: string
}

function StoreActivityManager({ storeId, messageApi, canManage }: { storeId: string; messageApi: MessageInstance; canManage: boolean }) {
  const [items, setItems] = useState<AdminStoreActivity[]>([])
  const [loading, setLoading] = useState(false)
  const [editing, setEditing] = useState<AdminStoreActivity | null>(null)
  const [modalOpen, setModalOpen] = useState(false)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<ActivityFormValues>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminStoreActivities(storeId)
      setItems(result.items)
    } catch (error) {
      messageApi.error(failText(error, '营销活动加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [messageApi, storeId])

  useEffect(() => { void load() }, [load])

  const openCreate = () => {
    setEditing(null)
    form.setFieldsValue({ type: 'full_reduction', title: '', threshold: 0, discount: 0, enabled: true, starts_at: '', ends_at: '' })
    setModalOpen(true)
  }

  const openEdit = (activity: AdminStoreActivity) => {
    setEditing(activity)
    form.setFieldsValue({
      type: activity.type,
      title: activity.title,
      threshold: activity.threshold_amount / 100,
      discount: activity.discount_amount / 100,
      enabled: activity.enabled,
      starts_at: activity.starts_at ? activity.starts_at.slice(0, 10) : '',
      ends_at: activity.ends_at ? activity.ends_at.slice(0, 10) : '',
    })
    setModalOpen(true)
  }

  const submit = async (values: ActivityFormValues) => {
    setSaving(true)
    const payload = {
      type: values.type,
      title: values.title.trim(),
      threshold_amount: Math.round((values.threshold ?? 0) * 100),
      discount_amount: Math.round((values.discount ?? 0) * 100),
      enabled: values.enabled,
      starts_at: values.starts_at || null,
      ends_at: values.ends_at || null,
    }
    try {
      if (editing) await updateAdminStoreActivity(editing.id, payload)
      else await createAdminStoreActivity(storeId, payload)
      messageApi.success(editing ? '活动已更新。' : '活动已创建。')
      setModalOpen(false)
      void load()
    } catch (error) {
      messageApi.error(failText(error, editing ? '活动更新失败。' : '活动创建失败。'))
    } finally {
      setSaving(false)
    }
  }

  const remove = async (activity: AdminStoreActivity) => {
    try {
      await deleteAdminStoreActivity(activity.id)
      messageApi.success('活动已删除。')
      void load()
    } catch (error) {
      messageApi.error(failText(error, '活动删除失败。'))
    }
  }

  const columns: ColumnsType<AdminStoreActivity> = [
    { title: '活动', width: 120, render: (_, record) => activityTypeText[record.type] ?? record.type },
    { title: '标题', width: 180, render: (_, record) => record.title },
    { title: '门槛', width: 100, render: (_, record) => (record.threshold_amount > 0 ? money(record.threshold_amount) : '—') },
    { title: '优惠', width: 100, render: (_, record) => money(record.discount_amount) },
    { title: '状态', width: 100, render: (_, record) => record.enabled ? <Tag color="success">启用</Tag> : <Tag>停用</Tag> },
    { title: '有效期', width: 200, render: (_, record) => `${record.starts_at ? record.starts_at.slice(0, 10) : '长期'} ~ ${record.ends_at ? record.ends_at.slice(0, 10) : '长期'}` },
    {
      title: '操作', width: 140,
      render: (_, record) => <Space size={0}>
        <Button type="link" size="small" disabled={!canManage} onClick={() => openEdit(record)}>编辑</Button>
        <Popconfirm title="确认删除该活动？" onConfirm={() => void remove(record)} disabled={!canManage}>
          <Button type="link" size="small" danger disabled={!canManage}>删除</Button>
        </Popconfirm>
      </Space>,
    },
  ]

  return (
    <>
      <Space style={{ marginBottom: 12 }}>
        <Button type="primary" icon={<PlusOutlined />} disabled={!canManage} onClick={openCreate}>新建活动</Button>
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
      </Space>
      <Table rowKey="id" size="small" loading={loading} columns={columns} dataSource={items} pagination={false} locale={{ emptyText: '暂无营销活动' }} />
      <Modal
        open={modalOpen}
        title={editing ? '编辑活动' : '新建活动'}
        okText="保存"
        confirmLoading={saving}
        onOk={() => form.submit()}
        onCancel={() => setModalOpen(false)}
      >
        <Form form={form} layout="vertical" onFinish={submit}>
          <Form.Item name="type" label="活动类型" rules={[{ required: true }]}>
            <Select options={[
              { value: 'full_reduction', label: '满减' },
              { value: 'new_customer', label: '新客立减' },
              { value: 'pickup_discount', label: '自提立减' },
            ]} />
          </Form.Item>
          <Form.Item name="title" label="活动标题" rules={[{ required: true, message: '请填写活动标题' }]}>
            <Input maxLength={80} />
          </Form.Item>
          <Space size={12}>
            <Form.Item name="threshold" label="门槛金额（元）" extra="满减必填，0 表示无门槛。">
              <InputNumber min={0} max={100000} precision={2} addonBefore="¥" />
            </Form.Item>
            <Form.Item name="discount" label="优惠金额（元）" rules={[{ required: true }]}>
              <InputNumber min={0.01} max={100000} precision={2} addonBefore="¥" />
            </Form.Item>
          </Space>
          <Space size={12}>
            <Form.Item name="starts_at" label="开始日期">
              <Input type="date" />
            </Form.Item>
            <Form.Item name="ends_at" label="结束日期">
              <Input type="date" />
            </Form.Item>
          </Space>
          <Form.Item name="enabled" label="启用" valuePropName="checked">
            <Switch />
          </Form.Item>
        </Form>
      </Modal>
    </>
  )
}

function StoreReviewManager({ storeId, messageApi, canManage }: { storeId: string; messageApi: MessageInstance; canManage: boolean }) {
  const [items, setItems] = useState<AdminStoreReview[]>([])
  const [status, setStatus] = useState<string | undefined>(undefined)
  const [loading, setLoading] = useState(false)
  const [replyTarget, setReplyTarget] = useState<AdminStoreReview | null>(null)
  const [replyText, setReplyText] = useState('')
  const [replying, setReplying] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminStoreReviews(storeId, { status, page: 1, page_size: 50 })
      setItems(result.items)
    } catch (error) {
      messageApi.error(failText(error, '评价加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [messageApi, status, storeId])

  useEffect(() => { void load() }, [load])

  const submitReply = async () => {
    if (!replyTarget) return
    if (!replyText.trim()) { messageApi.warning('请填写回复内容。'); return }
    setReplying(true)
    try {
      await replyAdminStoreReview(replyTarget.id, replyText.trim())
      messageApi.success('回复已保存。')
      setReplyTarget(null)
      setReplyText('')
      void load()
    } catch (error) {
      messageApi.error(failText(error, '回复失败。'))
    } finally {
      setReplying(false)
    }
  }

  const toggleStatus = async (review: AdminStoreReview) => {
    try {
      await updateAdminStoreReviewStatus(review.id, review.status === 'visible' ? 'hidden' : 'visible')
      messageApi.success(review.status === 'visible' ? '评价已隐藏。' : '评价已恢复展示。')
      void load()
    } catch (error) {
      messageApi.error(failText(error, '评价状态更新失败。'))
    }
  }

  const columns: ColumnsType<AdminStoreReview> = [
    { title: '用户', width: 120, render: (_, record) => record.nickname },
    { title: '评分', width: 140, render: (_, record) => <Rate disabled value={record.rating} style={{ fontSize: 14 }} /> },
    { title: '内容', width: 260, render: (_, record) => <Typography.Text ellipsis={{ tooltip: record.content }}>{record.content || '（无文字）'}</Typography.Text> },
    { title: '图片', width: 90, render: (_, record) => (record.images.length ? `${record.images.length} 张` : '—') },
    { title: '状态', width: 90, render: (_, record) => record.status === 'visible' ? <Tag color="success">展示中</Tag> : <Tag>已隐藏</Tag> },
    { title: '商家回复', width: 220, render: (_, record) => record.reply_content || '—' },
    { title: '时间', width: 160, render: (_, record) => timeText(record.created_at) },
    {
      title: '操作', width: 150,
      render: (_, record) => <Space size={0}>
        <Button type="link" size="small" disabled={!canManage} onClick={() => { setReplyTarget(record); setReplyText(record.reply_content ?? '') }}>回复</Button>
        <Popconfirm title={record.status === 'visible' ? '隐藏后用户端不再展示该评价，确认？' : '恢复展示该评价？'} onConfirm={() => void toggleStatus(record)} disabled={!canManage}>
          <Button type="link" size="small" danger={record.status === 'visible'} disabled={!canManage}>{record.status === 'visible' ? '隐藏' : '恢复'}</Button>
        </Popconfirm>
      </Space>,
    },
  ]

  return (
    <>
      <Space style={{ marginBottom: 12 }}>
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 130 }}
          value={status}
          onChange={setStatus}
          options={[{ value: 'visible', label: '展示中' }, { value: 'hidden', label: '已隐藏' }]}
        />
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
      </Space>
      <Table rowKey="id" size="small" loading={loading} columns={columns} dataSource={items} pagination={false} locale={{ emptyText: '暂无评价' }} />
      <Modal
        open={replyTarget !== null}
        title="回复评价"
        okText="保存回复"
        confirmLoading={replying}
        onOk={() => void submitReply()}
        onCancel={() => setReplyTarget(null)}
      >
        <Input.TextArea rows={3} maxLength={500} value={replyText} onChange={(event) => setReplyText(event.target.value)} placeholder="填写商家回复内容" />
      </Modal>
    </>
  )
}

function StoreCustomerPanel({ storeId }: { storeId: string }) {
  const [items, setItems] = useState<AdminStoreCustomer[]>([])
  const [level, setLevel] = useState<string | undefined>(undefined)
  const [keyword, setKeyword] = useState('')
  const [loading, setLoading] = useState(false)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [total, setTotal] = useState(0)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminStoreCustomers(storeId, { keyword, level, page, page_size: pageSize })
      setItems(result.items)
      setTotal(result.pagination.total)
    } finally {
      setLoading(false)
    }
  }, [keyword, level, page, pageSize, storeId])

  useEffect(() => { void load() }, [load])

  const columns: ColumnsType<AdminStoreCustomer> = [
    { title: '会员', width: 150, render: (_, record) => record.nickname },
    { title: '手机号', width: 140, render: (_, record) => record.phone_masked ?? '—' },
    { title: '等级', width: 110, render: (_, record) => <Tag color={record.level === 'normal' ? 'default' : 'blue'}>{levelText[record.level] ?? record.level}</Tag> },
    { title: '有效订单', width: 100, render: (_, record) => record.order_count },
    { title: '累计消费', width: 120, render: (_, record) => money(record.total_spent) },
    { title: '最近下单', width: 180, render: (_, record) => timeText(record.last_order_at) },
  ]

  return (
    <>
      <Space wrap style={{ marginBottom: 12 }}>
        <Select
          allowClear
          placeholder="全部等级"
          style={{ width: 130 }}
          value={level}
          onChange={(value) => { setLevel(value); setPage(1) }}
          options={[
            { value: 'normal', label: '普通会员' },
            { value: 'silver', label: '银卡会员' },
            { value: 'gold', label: '金卡会员' },
            { value: 'diamond', label: '钻石会员' },
          ]}
        />
        <Input.Search placeholder="昵称 / 手机号" allowClear style={{ width: 200 }} onSearch={(value) => { setKeyword(value.trim()); setPage(1) }} />
      </Space>
      <Table
        rowKey="user_id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        pagination={{ current: page, pageSize, total, showTotal: (value) => `共 ${value} 位会员`, onChange: (nextPage, nextSize) => { setPage(nextSize !== pageSize ? 1 : nextPage); setPageSize(nextSize) } }}
        locale={{ emptyText: '暂无会员消费记录' }}
      />
    </>
  )
}
