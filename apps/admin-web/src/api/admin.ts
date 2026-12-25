export interface AdminProfile {
  id: string
  account: string
  display_name: string
  email: string | null
  status: string
  requires_mfa: boolean
  /** 首次登录（店长PC账号）必须先修改默认密码。 */
  must_change_password: boolean
  user_id: string | null
  is_store_manager: boolean
  roles: string[]
  permissions: string[]
  campuses: Array<{ id: string; code: string; name: string; is_primary: boolean }>
}

export interface ManagedCampusAgent {
  id: string
  account: string
  display_name: string
  is_primary: boolean
  roles: string[]
}

export interface CampusAgentOption {
  id: string
  account: string
  display_name: string
  roles: string[]
}

export interface ManagedCampus {
  id: string
  code: string
  official_school_code: string | null
  name: string
  emblem_asset_id: string | null
  emblem_url: string | null
  logo_asset_id: string | null
  logo_url: string | null
  catalog_type: 'ordinary' | 'adult' | 'manual'
  education_level: string | null
  supervising_authority: string | null
  official_note: string | null
  catalog_status: 'listed' | 'unlisted' | 'manual'
  catalog_version: string | null
  province: string | null
  city: string | null
  district: string | null
  address: string | null
  latitude: number | null
  longitude: number | null
  reference_locations?: Array<{ name: string; address: string; district: string; latitude: number; longitude: number }>
  coordinate_system?: 'WGS84'
  status: 'active' | 'disabled'
  isolation_mode: 'legacy' | 'strict'
  sort_order: number
  users_count: number
  updated_at: string | null
  agents: ManagedCampusAgent[]
}

export interface CampusOperationSummary {
  total: number
  active: number
  disabled: number
  official_listed: number
  branding_configured: number
  branding_missing: number
  without_primary_agent: number
  agent_total: number
  user_total: number
  isolation_strict: number
  isolation_legacy: number
}

export interface CampusCatalogMetadata {
  source_name: string
  source_page_url: string
  published_on: string
  as_of: string
  excludes_hong_kong_macao_taiwan: boolean
  counts: { total: number; ordinary: number; adult: number; undergraduate: number; vocational: number }
  files: Array<{ catalog_type: 'ordinary' | 'adult'; url: string; sha256: string; records: number }>
  database: { listed: number; unlisted: number; last_synced_at: string | null }
}

export interface ManagedCampusList {
  items: ManagedCampus[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
  summary: CampusOperationSummary
  filters: { provinces: string[] }
  catalog: CampusCatalogMetadata
}

export interface ManagedCampusAgentOverview {
  id: string
  account: string
  display_name: string
  email: string | null
  status: 'active' | 'disabled'
  requires_mfa: boolean
  last_login_at: string | null
  campuses_count: number
  covered_users_count: number
  campuses: Array<{ id: string; code: string; name: string; status: 'active' | 'disabled'; is_primary: boolean }>
}

export interface ManagedCampusAgentList {
  items: ManagedCampusAgentOverview[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
  summary: { total: number; active: number; unassigned: number; campuses_covered: number; users_covered: number }
}

export interface NavigationItem {
  code: string
  label: string
  icon: string
  path: string
  permissions: string[]
}

export interface AdminTokens {
  access_token: string
  refresh_token?: string
  token_type: 'Bearer'
  expires_in: number
  remembered?: boolean
  refresh_expires_at?: string
  admin: AdminProfile
  navigation: NavigationItem[]
}

export interface AdminMfaChallenge {
  mfa_required: true
  challenge_id: string
  challenge_token: string
  expires_at: string
}

export interface ManagedAdmin extends AdminProfile {
  active_sessions_count: number
  last_login_at: string | null
}

export interface AdminRole {
  code: string
  name: string
  description: string | null
  system_role: boolean
  scope: 'global' | 'campus' | 'region'
  permissions: string[]
  permission_items: Array<{ code: string; name: string; group: string }>
}
export interface AdminPermission { code: string; name: string; group: string; description: string | null }

export type SettingValue = boolean | number | string | string[] | Record<string, unknown>

export interface SettingDraft {
  value: SettingValue
  reason: string
  review_status: 'not_required' | 'pending' | 'approved' | 'rejected'
  base_version: number | null
  rollback_source_version: number | null
  reviewed_by: string | null
  review_comment: string | null
  reviewed_at: string | null
  lock_version: number
  updated_at: string
}

export interface SystemSetting {
  key: string
  group: string
  name: string
  description: string | null
  value_type: 'boolean' | 'integer' | 'money' | 'decimal' | 'string' | 'time' | 'enum' | 'multi_enum' | 'object'
  unit: string | null
  options: string[] | null
  validation_rules: Record<string, unknown> | null
  risk_level: 'normal' | 'high'
  current_value: SettingValue
  current_version: number | null
  current_source: 'default' | 'published'
  draft: SettingDraft | null
  diff: { before: SettingValue; after: SettingValue; changed: boolean } | null
}

export interface SettingVersion {
  version: number
  value: SettingValue
  source: 'publish' | 'rollback'
  source_version: number | null
  reason: string
  published_at: string
}

export type DecorationPageKey = 'home' | 'community' | 'discover' | 'message' | 'mall' | 'account'

export type DecorationChannel = 'h5' | 'miniapp'

/** 页面视觉风格：v1 为经典版，v2 为社区新版；随装修方案一起保存，切换方案即可热更新。 */
export type DecorationStyleVersion = 'v1' | 'v2'

export interface DecorationSpacing {
  top: number
  right: number
  bottom: number
  left: number
}

export interface DecorationCorners {
  top_left: number
  top_right: number
  bottom_left: number
  bottom_right: number
}

export interface DecorationStyle {
  margin: DecorationSpacing
  padding: DecorationSpacing
  radius: number
  corner_radius: boolean
  radius_corners: DecorationCorners
  opacity: number
  display_daily_start: string
  display_daily_end: string
  background_type: 'none' | 'color' | 'image' | 'gradient'
  background_color: string
  background_image: string
  background_gradient: string
  border: boolean
  border_color: string
  shadow: boolean
  channels: DecorationChannel[]
  display_start: string
  display_end: string
}

export interface DecorationSection {
  id: string
  type: string
  enabled: boolean
  style: DecorationStyle
  props: Record<string, unknown>
}

export interface DecorationPageConfig {
  name: string
  title: string
  description: string
  cover_url: string
  background_color: string
  background_url: string
  style_version?: DecorationStyleVersion
  sections: DecorationSection[]
}

export interface PageDecorationConfig {
  schema_version: number
  pages: Record<DecorationPageKey, DecorationPageConfig>
  version: number | null
}

export interface PageDecorationOverview {
  config: PageDecorationConfig
  current_version: number | null
  draft: SettingDraft | null
  versions: SettingVersion[]
}

export interface DecorationScheme {
  id: string
  name: string
  page_key: DecorationPageKey | 'custom'
  /** null 表示全站方案，非空表示只对指定学校生效 */
  campus_id: number | null
  campus_name: string | null
  page: DecorationPageConfig
  created_at: string
  updated_at: string
  derived: boolean
  /** 小程序自定义页面路径，可复制用于装修跳转或公众号菜单 */
  mini_path: string
  /** 概览接口附带：该方案在所属区域内是否已生效 */
  active?: Record<DecorationChannel, boolean>
}

export interface DecorationSchemeOverview {
  schema_version: number
  /** 作用域键：all 为全站，其余为校区数据库 ID */
  pages: Record<string, Record<DecorationPageKey, { h5: string | null; miniapp: string | null }>>
  schemes: DecorationScheme[]
  page_types: Array<{ key: DecorationPageKey | 'custom'; label: string }>
  channels: Array<{ key: DecorationChannel; label: string; effective: boolean }>
  version: number | null
}

export interface DecorationTemplate {
  id: string
  name: string
  description: string
  page_key: DecorationPageKey
  page_label: string
  tags: string[]
  accent: string
  page: DecorationPageConfig
}

export type ReceiptBlockType = 'text' | 'product_header' | 'product_item' | 'qr_code' | 'distribution_code' | 'divider' | 'blank'

export type ReceiptAlign = 'left' | 'center' | 'right'

export interface ReceiptBlockProps {
  content: string
  align: ReceiptAlign
  font_size: number
  bold: number
}

export interface ReceiptBlock {
  id: string
  type: ReceiptBlockType
  props: ReceiptBlockProps
}

export interface ReceiptTemplate {
  id: string
  name: string
  campus_id: number | null
  campus_name: string
  paper_width: 58 | 80
  print_type: string
  status: 'enabled' | 'disabled'
  blocks: ReceiptBlock[]
  store_ids: number[]
  dealer_ids: number[]
  store_names: string[]
  dealer_names: string[]
  created_at: string
  updated_at: string
}

export interface ReceiptTemplateInput {
  name: string
  campus_id: number | null
  paper_width: 58 | 80
  print_type: string
  status: 'enabled' | 'disabled'
  blocks: ReceiptBlock[]
  store_ids?: number[]
  dealer_ids?: number[]
}

export interface ReceiptVariableGroup {
  scene: string
  label: string
  variables: Array<{ key: string; label: string }>
}

export interface ReceiptStarterBlock {
  id: string
  type: ReceiptBlockType
  props: ReceiptBlockProps
}

export interface ReceiptTemplateOverview {
  schema_version: number
  templates: ReceiptTemplate[]
  bindings: Record<string, Record<'receipt' | 'split' | 'label', string | null>>
  scenes: Array<{ code: string; label: string; status: 'active' | 'pending' }>
  slots: Array<{ code: 'receipt' | 'split' | 'label'; label: string }>
  block_types: Array<{ code: ReceiptBlockType; label: string }>
  variables: Array<{ key: string; label: string }>
  variable_groups: ReceiptVariableGroup[]
  starter_blocks: Record<string, ReceiptStarterBlock[]>
  version: number | null
}

export interface PrivacyRequestItem {
  id: string
  request_type: 'access' | 'copy' | 'correction' | 'deletion' | 'withdraw_consent'
  scope: string[]
  description: string | null
  status: 'submitted' | 'verifying' | 'processing' | 'completed' | 'partially_completed' | 'rejected'
  blockers: string[]
  result_file_id: string | null
  result_expires_at: string | null
  requested_at: string
  completed_at: string | null
  resolution_note: string | null
  user: { id: string; nickname: string; status: string }
}
export interface ManagedLegalDocument {
  id: string; document_type: string; version: string; title: string; content_format: 'markdown' | 'rich_text_html'; content: string;
  content_hash: string; effective_at: string; current: boolean; consent_required: boolean; withdrawal_allowed: boolean;
  change_summary: string | null; status: 'draft' | 'published'; published_at: string | null
}

export interface ProductionReadiness {
  ready: boolean
  checked_at: string
  checks: Array<{ code: string; label: string; ready: boolean; action: string | null }>
  summary: { total: number; passed: number; failed: number }
}

export interface RewardBudgetPool {
  id: string
  name: string
  asset_type: 'points' | 'coupon' | 'wallet_cash'
  coupon_template_id?: string | null
  total_amount: number
  locked_amount: number
  issued_amount: number
  available_amount: number
  status: string
  version: number
}

export interface ManagedCouponTemplate {
  id: string
  name: string
  cash_discount_cents: number
  points_discount: number
  minimum_cash_cents: number
  minimum_points: number
  valid_days: number
  total_quantity: number
  issued_quantity: number
  remaining_quantity: number
  status: 'active' | 'inactive'
  version: number
  created_at: string | null
}

export type TaskStepKind = 'instruction' | 'link' | 'qr_code' | 'copy_text' | 'image_guide' | 'verification_image' | 'form_input' | 'confirmation'
export interface ManagedTaskStep {
  id: string
  kind: TaskStepKind
  title: string
  description?: string | null
  input_type: 'none' | 'text' | 'image' | 'text_image' | 'link'
  required: boolean
  link_url?: string | null
  copy_text?: string | null
  example_image_url?: string | null
  example_video_url?: string | null
  button_text?: string | null
  placeholder?: string | null
  min_files?: number
  max_files?: number
}

export interface ManagedPublicDataMetricValues { like: number | null; comment: number | null; collect: number | null; share: number | null; play: number | null; view: number | null }
export interface ManagedPublicDataSourceState {
  status: 'pending' | 'running' | 'succeeded' | 'failed' | 'unavailable'
  metrics: ManagedPublicDataMetricValues
  raw_metrics: Record<string, unknown>
  error: string | null
  started_at: string | null
  finished_at: string | null
}
export interface ManagedPublicDataComparison {
  link_value: number | null
  ocr_value: number | null
  absolute_difference: number | null
  relative_difference_percent: number | null
  status: 'compared' | 'missing_source'
  warning: boolean
}
export interface TaskPublicDataCollectorState {
  mode: 'server' | 'local_agent'
  server_enabled: boolean
  agent_configured: boolean
  agent_lease_seconds: number
  agent_max_attempts: number
  stats: { pending: number; running: number; failed_24h: number }
  updated_at: string | null
  dispatched?: number
}

export interface ManagedPublicDataVerification {  id: string
  original_url: string
  normalized_url: string | null
  note_id: string | null
  screenshot_file_id: string
  threshold_snapshot: { relative_threshold_percent: number; absolute_threshold: number }
  link: ManagedPublicDataSourceState
  ocr: ManagedPublicDataSourceState
  ocr_text: string | null
  source_state: 'pending' | 'dual_source' | 'link_only' | 'ocr_only' | 'unavailable'
  comparisons: Partial<Record<'like' | 'comment' | 'collect' | 'share' | 'play' | 'view', ManagedPublicDataComparison>>
  warning_count: number
  compared_at: string | null
  created_at: string | null
}

export interface ManagedTask {
  dispatch_strategy?: 'user' | 'talent' | 'filter' | 'group' | 'random' | 'smart'
  dispatch_accept?: 'direct' | 'race' | 'confirm'
  declined_ids?: string[]
  dispatch_mode?: 'public' | 'assigned'
  assignee_ids?: string[]
  id: string
  business_scenario: string
  title: string
  description: string
  category: string
  tags: string[]
  task_type: string
  project_name?: string | null
  cover_image_url?: string | null
  supported_devices?: string[]
  steps: ManagedTaskStep[]
  visibility: string
  participation_mode: string
  verification_mode: string
  rewards: Array<{ type: string; points?: number; balance_amount?: number; coupon_template_id?: string; quantity?: number }>
  reward_budget_bindings: Array<{ reward_sequence: number; budget_pool_id: string }>
  reward_quota_total: number
  reward_quota_per_cycle?: number | null
  progress_target?: number
  progress_event_type?: string | null
  data_batch?: { id: string; name: string; snapshot_hash: string; field_mapping: Record<string, string>; item_count: number } | null
  account_batch?: { platform?: string; limit?: number; followers?: number }
  material_batch?: { id: string; name: string; snapshot_hash: string; slot_definitions: TaskMaterialSlot[]; set_count: number; release_policy: string } | null
  virtual_view_count?: number
  public_data_verification?: { enabled: boolean; relative_threshold_percent: number; absolute_threshold: number }
  completion_window_hours: number
  submission_limit: number
  review_deadline_hours: number
  appeal_deadline_days: number
  appeal_limit: number
  attachment_rules: Record<string, number>
  claim_starts_at: string
  claim_ends_at: string
  submit_ends_at: string
  rules: string[]
  status: string
  version: number
  circle_id?: string | null
  circle?: { id: string; name: string } | null
  is_platform_wide: boolean
  talent_only?: boolean
  talent_category_code?: string | null
  min_level_code?: string | null
  publisher_alias?: string | null
  hide_material_pack_before_claim?: boolean
  current_published_version?: number | null
  has_unpublished_changes?: boolean
  task_version: { version_no: number; change_type: string; status: string }
  publish_approval: null | {
    id: string
    status: 'pending' | 'approved' | 'rejected' | 'withdrawn'
    triggered_rules: string[]
    threshold_snapshot: Record<string, number>
    requested_by_admin_id: string
    reviewed_by_admin_id: string | null
    review_note: string | null
    reviewed_at: string | null
    created_at?: string | null
  }
  reward_budget_summaries: Array<{ asset_type: string; locked_amount: number; available_amount: number }>
}

export interface ManagedTaskVersionSummary {
  version_no: number
  change_type: string
  source_version_no: number | null
  status: string
  changed_fields: string[]
  created_at: string | null
  published_at: string | null
}

export interface ManagedTaskSubmission {
  supplier_stage?: 'pending' | 'first_approve' | 'first_reject' | null
  batch_ref?: string | null
  batch_position?: number | null
  selected_account?: { handle: string; nickname: string; platform: string } | null
  task_type: string
  blocking_case?: string | null
  material_set?: { set_no: number; slots: Array<{ slot_key: string; slot_label: string; url: string | null }> } | null
  material_match?: { slots: Array<{ slot_key: string; status: 'pass' | 'suspect' | 'mismatch' | 'unavailable' }> } | null
  id: string
  task_claim_id: string
  user_id: string
  task_title: string
  task_steps: ManagedTaskStep[]
  talent_only?: boolean
  talent_category_code?: string | null
  talent_category_name?: string | null
  min_level_code?: string | null
  publisher_alias?: string | null
  hide_material_pack_before_claim?: boolean
  submission_no: number
  status: 'submitted' | 'reviewing' | 'approved' | 'rejected' | 'withdrawn' | 'cancelled'
  execution_status?: string | null
  execution_status_label?: string | null
  review_status?: string | null
  review_status_label?: string | null
  reviewer?: { id: string; display_name: string } | null
  review_assigned_at?: string | null
  review_lock_expires_at?: string | null
  revision_step_ids?: string[]
  supersedes_submission_id?: string | null
  latest_review?: {
    decision: 'approve' | 'reject'
    reason_code: string | null
    note: string | null
    reviewed_at: string | null
    step_results: Array<{ step_id: string; step_title: string; decision: 'approve' | 'reject'; reason_code: string | null; note: string | null; file_ids: string[] }>
  } | null
  content: { text?: string | null; fields?: Record<string, unknown> }
  public_data_verification?: ManagedPublicDataVerification | null
  play_count?: number
  view_count?: number
  file_ids: string[]
  submitted_at: string
  review_due_at: string
  overdue: boolean
}

export interface TaskReviewReason { id: string; code: string; label: string; suggested_note: string | null; sort_order: number }

export interface TaskDataBatch {
  id: string
  name: string
  original_filename: string
  source_format: 'csv'
  source_headers: string[]
  field_mapping: Record<string, string>
  row_count: number
  valid_count: number
  invalid_count: number
  available_count: number
  allocated_count: number
  status: 'ready' | 'preflight_failed' | 'locked'
  snapshot_hash: string
  locked_at: string | null
  preview?: Array<{ row_no: number; mapped_payload: Record<string, string>; validation_errors: string[]; status: string }> | null
}

export interface TaskMaterialSlot { key: string; label: string }
export interface TaskMaterialSetRow {
  id: string
  set_no: number
  status: 'available' | 'allocated' | 'used' | 'void' | 'invalid'
  dispatch_rank: number | null
  slots: Array<{ slot_key: string; slot_label: string; file_id: string | null; url: string | null; sha256: string }>
}
export interface TaskMaterialBatch {
  id: string
  name: string
  slot_definitions: TaskMaterialSlot[]
  set_count: number
  valid_set_count: number
  available_count: number
  allocated_count: number
  used_count: number
  void_count: number
  status: 'ready' | 'locked'
  release_policy: 'usage_based' | 'always_release' | 'always_void'
  snapshot_hash: string
  locked_at: string | null
  sets?: TaskMaterialSetRow[] | null
}

export interface ManagedTaskRewardDelivery {
  id: string
  claim_id: string
  user_id: string
  task_title: string
  asset_type: 'points' | 'wallet_cash' | 'coupon'
  amount: number
  reward_snapshot: Record<string, unknown>
  status: 'pending' | 'failed' | 'delivered'
  attempt_count: number
  last_error_code: string | null
  last_error_message: string | null
  last_attempted_at: string | null
  next_retry_at: string | null
  delivered_at: string | null
}

export interface ManagedTaskAppeal { id: string; claim_id: string; appeal_no: number; status: string; reason: string; result_reason: string | null; created_at: string }
export interface ManagedTaskRiskCase { id: string; task_id: string; source: string; risk_level: string; status: string; reward_frozen: boolean; conclusion: string | null; response_due_at: string; overdue: boolean }
export interface ManagedTaskClaim {
  id: string
  task_id: string | null
  task_title: string | null
  user: { id: string; nickname: string } | null
  status: string
  execution_status: string | null
  execution_status_label: string
  review_status: string | null
  review_status_label: string | null
  slot_status: string
  selected_account: null | { id: string; platform: string; nickname: string; handle: string }
  material_set: null | { id: number; set_no: number; slot_count: number }
  submission_count: number
  cancel_count: number
  reward_status: string
  progress: { current: number; target: number }
  latest_submission: null | { id: string; submission_no: number; status: string; submitted_at: string | null }
  completion_deadline_at: string | null
  created_at: string | null
  cancellable: boolean
}
export interface ManagedTaskBlacklist {
  id: string
  user_id: string | null
  user_nickname: string | null
  status: 'active' | 'revoked'
  reason: string
  created_by: string | null
  created_at: string | null
  starts_at: string | null
  ends_at: string | null
  revoked_reason: string | null
  revoked_by: string | null
  revoked_at: string | null
}
export interface TaskBlacklistUserCandidate { id: string; nickname: string | null; blacklisted: boolean }
export interface TaskCategoryQualificationRequirement {
  id: string
  title: string
  status: string
  /** platform：平台统一规则（校区继承）；campus：本校规则覆盖平台规则 */
  scope: 'platform' | 'campus'
  course: { id: string; title: string; lesson_count: number; status: string } | null
  paper: { id: string; title: string; pass_score: number; question_count: number; status: string } | null
  material_count: number
  qualified_count: number
  validity_days: number | null
  updated_at: string | null
}
export interface TaskCategoryQualificationItem {
  category: string
  label: string
  requirement: TaskCategoryQualificationRequirement | null
}
export interface TaskCategoryQualificationOverview { module_enabled: boolean; items: TaskCategoryQualificationItem[] }
export interface TaskCategoryQualificationOptions {
  courses: Array<{ id: string; title: string; lesson_count: number; cover: string | null }>
  papers: Array<{ id: string; title: string; pass_score: number; question_count: number }>
}
export type ProductPurchaseMode = 'cash' | 'points' | 'cash_points'
export type ProductFulfillmentType = 'logistics' | 'no_logistics' | 'virtual_delivery'
export interface ManagedPurchaseOption { id: string; purchase_mode: ProductPurchaseMode; cash_amount: number; points: number; enabled: boolean; channels: string[]; starts_at: string | null; ends_at: string | null; version: number }
export interface ManagedProductSku {
  id: string
  sku_code: string
  name: string
  specs: Record<string, string>
  image_file_id: string | null
  fulfillment_type: ProductFulfillmentType
  shipping_template_id: string | null
  weight_grams: number | null
  free_shipping: boolean
  low_stock_threshold: number | null
  purchase_limits: { per_order: number | null; per_day: number | null; campaign: number | null; lifetime: number | null }
  stock: number
  status: 'active' | 'inactive'
  purchase_options: ManagedPurchaseOption[]
  card_key_enabled?: boolean
  card_key_copy_template?: string | null
  card_key_delivery_note?: string | null
}
export interface ManagedProductGalleryImage { asset_id?: string; url: string; alt?: string | null; sort_order: number }
export interface ManagedProduct { id: string; product_type: 'retail' | 'dealer'; name: string; subtitle: string | null; description: string; cover_file_id: string | null; category: { id: string; name: string } | null; gallery_images: ManagedProductGalleryImage[]; status: 'draft' | 'on_sale' | 'off_shelf'; distribution_l1_bps: number; distribution_l2_bps: number; version: number; definition_version: number; skus: ManagedProductSku[] }
export interface ManagedPurchaseOptionInput { purchase_mode: ProductPurchaseMode; cash_amount: number; points: number; enabled: boolean; starts_at?: string | null; ends_at?: string | null }
export interface ManagedProductSkuInput {
  sku_code: string
  name: string
  specs: Record<string, string>
  image_file_public_id?: string | null
  fulfillment_type: ProductFulfillmentType
  shipping_template_id?: string | null
  weight_grams?: number | null
  free_shipping: boolean
  low_stock_threshold?: number | null
  limit_per_order?: number | null
  limit_per_day?: number | null
  limit_campaign?: number | null
  limit_lifetime?: number | null
  status: 'active' | 'inactive'
  sort_order: number
  purchase_options: ManagedPurchaseOptionInput[]
  card_key_enabled?: boolean
  card_key_copy_template?: string | null
  card_key_delivery_note?: string | null
}
export interface ManagedProductInput {
  category_id: string
  name: string
  subtitle?: string | null
  product_type: 'retail' | 'dealer'
  description: string
  cover_file_id?: string | null
  gallery_images: ManagedProductGalleryImage[]
  skus: ManagedProductSkuInput[]
}
export type AdminDistributionProductType = 'platform' | 'store'
export type AdminDistributionCommissionStatus = 'settled' | 'partially_reversed' | 'reversed'
export interface AdminDistributionSummary {
  commission_amount: number
  level1_amount: number
  level2_amount: number
  reversal_amount: number
  net_amount: number
  unrecovered_amount: number
  wallet_credited_amount: number
}
export interface AdminDistributionCommission {
  id: string
  order_id: string | null
  order_no: string | null
  product_type: AdminDistributionProductType
  product_id: string | null
  product_name: string | null
  sku_name: string | null
  level: 1 | 2
  rate_bps: number
  basis_cash_amount: number
  commission_amount: number
  reversal_amount: number
  recovered_amount: number
  unrecovered_amount: number
  wallet_credited_amount: number
  status: AdminDistributionCommissionStatus
  settled_at: string | null
  beneficiary: { id: string | null; nickname: string | null }
}
export interface AdminDistributionCommissionDetail extends AdminDistributionCommission {
  reversals: Array<{
    refund_item_id: number
    refund_cash_amount: number
    reversal_amount: number
    recovered_amount: number
    created_at: string | null
  }>
}
export interface AdminDistributionCommissionList {
  summary: AdminDistributionSummary
  items: AdminDistributionCommission[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
}
export type ManagedShippingChargeType = 'fixed' | 'by_quantity' | 'by_weight'
export type ManagedShippingFreeRuleType = 'product' | 'sku' | 'cash_threshold' | 'quantity_threshold'
export interface ManagedShippingRegion {
  region_codes: string[]
  deliverable: boolean
  remote_surcharge_amount: number
}
export interface ManagedShippingFreeRule {
  type: ManagedShippingFreeRuleType
  target_ids?: string[]
  threshold_amount?: number
  threshold_quantity?: number
}
export interface ManagedShippingTemplateInput {
  name: string
  charge_type: ManagedShippingChargeType
  fixed_amount?: number | null
  first_unit?: number | null
  first_amount?: number | null
  additional_unit?: number | null
  additional_amount?: number | null
  regions: ManagedShippingRegion[]
  free_rules: ManagedShippingFreeRule[]
  enabled: boolean
}
export interface ManagedShippingTemplate extends ManagedShippingTemplateInput {
  id: string
  status: 'active' | 'inactive' | 'draft'
  version: number
  definition_version: number
}
export interface ManagedInventory { sku_id: string; sku_code: string; product_id: string; product_name: string; on_hand_quantity: number; reserved_quantity: number; available_quantity: number; low_stock_threshold: number; low_stock: boolean; version: number }
export interface MediaAsset { id: string; url: string; name: string; mime_type: string; size_bytes: number; provider: string; status: string }
export interface MediaStorageProvider {
  provider: 'local' | 'tencent_cos' | 'qiniu_kodo'; display_name: string; enabled: boolean; active: boolean;
  endpoint: string | null; region: string | null; bucket: string | null; private_bucket: string | null; public_base_url: string | null;
  require_private_bucket: boolean;
  access_key_configured: boolean; access_key_masked: string | null; secret_key_configured: boolean;
  last_tested_at: string | null; last_test_status: 'success' | 'failed' | null; last_test_message: string | null
}
export interface MediaStorageMigration {
  id: string; from_provider: string; to_provider: string; status: 'pending' | 'running' | 'completed' | 'completed_with_errors' | 'failed';
  total_assets: number; processed_assets: number; failed_assets: number;
  total_files: number; processed_files: number; failed_files: number; delete_source: boolean;
  errors: Array<{ asset_id?: string; file_id?: string; message: string }>; created_at: string; completed_at: string | null
}
export interface MediaStorageMigrationLog {
  id: number; level: 'info' | 'warning' | 'error'; event: string; message: string
  context: Record<string, unknown>; created_at: string | null
}

export type SmsServiceDriver = 'aliyun' | 'webhook' | 'log'
export type SmsSecretField = 'access_key_id' | 'access_key_secret' | 'security_token'

export interface SmsSecretState {
  configured: boolean
  masked: string | null
}

export interface SmsServiceSettings {
  driver: SmsServiceDriver
  access_key_id: SmsSecretState
  access_key_secret: SmsSecretState
  security_token: SmsSecretState
  region: string | null
  endpoint: string | null
  sign_name: string | null
  template_code: string | null
  purpose_templates: Record<string, string>
  verification_variables: string[]
  timeout_seconds: number
  ttl_seconds: number
  resend_interval_seconds: number
  hourly_limit: number
  daily_limit: number
  max_attempts: number
  last_tested_at: string | null
  last_test_status: 'success' | 'failed' | null
  last_test_message: string | null
}

export interface SmsServiceSettingsInput {
  reason: string
  driver: SmsServiceDriver
  region: string | null
  endpoint: string | null
  sign_name: string | null
  template_code: string | null
  purpose_templates?: Record<string, string>
  verification_variables: string[]
  timeout_seconds: number
  ttl_seconds: number
  resend_interval_seconds: number
  hourly_limit: number
  daily_limit: number
  max_attempts: number
  access_key_id?: string
  access_key_secret?: string
  security_token?: string
  clear_access_key_id?: boolean
  clear_access_key_secret?: boolean
  clear_security_token?: boolean
}

export interface SmsServiceTestResult {
  accepted: boolean
  message: string
  request_id?: string
  sent_at?: string | null
}

export type WechatDriver = 'local' | 'wechat'
export type SecureValueState = { configured: boolean; masked: string | null; source: 'backend' | 'env' | 'none' }
export interface WechatAppSettings {
  driver: WechatDriver
  app_id: string
  app_id_source: 'backend' | 'env'
  app_secret: SecureValueState
  token: SecureValueState
  encoding_aes_key: SecureValueState
  timeout_seconds: number
  login_enabled: boolean
  oauth_redirect_domain: string | null
  ready: boolean
  last_tested_at: string | null
  last_test_status: 'success' | 'failed' | null
  last_test_message: string | null
}
export interface WechatVerificationFile { filename: string; public_url: string; updated_at: string | null }
export interface WechatSettingsBundle {
  mini: WechatAppSettings
  official_account: WechatAppSettings
  verification_files: WechatVerificationFile[]
}
export interface WechatPaymentSettings {
  enabled: boolean
  driver: WechatDriver
  api_version: 'v2' | 'v3'
  merchant_id: string
  merchant_certificate_serial: string
  notify_url: string
  refund_notify_url: string
  timeout_seconds: number
  api_key: SecureValueState
  api_v3_key: SecureValueState
  merchant_certificate: SecureValueState
  merchant_private_key: SecureValueState
  platform_certificate: SecureValueState
  mini_app_id: string
  official_account_app_id: string
  ready: boolean
  last_tested_at: string | null
  last_test_status: 'success' | 'failed' | null
  last_test_message: string | null
}
export interface IdentityVerificationSettings {
  driver: 'disabled' | 'manual' | 'aliyun'
  collection_enabled: boolean
  manual_review_enabled: boolean
  aliyun: { region: string; endpoint: string; timeout_seconds: number }
  access_key_id: SecureValueState
  access_key_secret: SecureValueState
  security_token: SecureValueState
  ready: boolean
  source: string
}

export interface UserAssetSummary {
  user_id: string
  points: { available: number; frozen: number; debt: number }
  wallet: { available_amount: number; frozen_amount: number; currency: 'CNY' }
  coupons: { available: number }
  version: number
}

export interface AssetAdjustment {
  id: string
  asset_type: 'points' | 'wallet' | 'coupon'
  action: 'increase' | 'decrease' | 'clear' | 'issue'
  amount: number | null
  status: 'pending' | 'approved' | 'rejected' | 'applied'
  requires_review: boolean
  reason: string
  review_note: string | null
  reviewed_at: string | null
  applied_at: string | null
  created_at: string
}

export interface WithdrawalBankCardSnapshot {
  id: string
  cardholder_name: string
  bank_name: string
  card_tail: string
  card_masked: string
  phone_masked: string
}

export interface WalletWithdrawal {
  id: string
  withdrawal_no: string
  requested_amount: number
  fee_rate: number
  fee_amount: number
  received_amount: number
  channel: string
  channel_label?: string
  bank_card?: WithdrawalBankCardSnapshot | null
  status: string
  workflow?: { status_label: string; next_action: string; is_terminal: boolean }
  review_note: string | null
  channel_reference?: string | null
  failure_message?: string | null
  created_at: string
  completed_at?: string | null
}

export interface ReconciliationEntry { id: string; payment_no: string; provider_trade_no: string | null; provider_amount: number | null; local_amount: number | null; provider_state: string | null; local_state: string | null; result: string; resolution_status: string }
export interface ReconciliationRun { id: string; provider: string; business_date: string; status: string; provider_count: number; provider_amount: number; local_count: number; local_amount: number; matched_count: number; difference_count: number; entries: ReconciliationEntry[]; completed_at: string | null }
export interface ManagedAfterSaleReason { id: string; code: string; name: string; service_types: string[]; default_responsibility: string; return_shipping_payer: string; evidence_required: boolean; enabled: boolean; sort_order: number; version: number }
export interface ReturnShippingCompensation { id: string; source_type: string; requested_amount: number; approved_amount: number; status: string; carrier_code: string; tracking_no: string; payment_proof_file_id: string; review_note: string | null; paid_at: string | null; created_at: string }
export interface AfterSaleShipment { id?: string; direction?: string; method?: string; carrier_code?: string | null; tracking_no?: string | null; no_logistics_note?: string | null; paid_shipping_amount?: number; status?: string; shipped_at?: string | null; received_at?: string | null; compensation?: ReturnShippingCompensation | null }
export interface ManagedRefund { id: string; refund_no: string; order_no?: string | null; payment_no?: string | null; origin?: 'user' | 'system'; user?: { id: string; nickname: string } | null; service_type: string; reason_name: string; status: string; refund_cash_amount: number; refund_points: number; responsibility_party: string; return_shipping_payer: string; return_method: string | null; review_note?: string | null; user_action_deadline_at: string | null; return_shipment?: AfterSaleShipment | null; compensation?: ReturnShippingCompensation | null; created_at: string }
export interface ManagedExchange { id: string; exchange_no: string; order_no?: string | null; user?: { id: string; nickname: string } | null; reason_name: string; status: string; quantity: number; responsibility_party: string; return_shipping_payer: string; replacement_shipping_payer: string; return_method: string; review_note?: string | null; return_deadline_at: string | null; replacement_auto_complete_at?: string | null; shipments?: AfterSaleShipment[]; created_at: string }
export type CommunityAuditStatus = 'pending_review' | 'published' | 'rejected' | 'hidden' | 'deleted'
export type CommunityModerationReasonCode = 'spam' | 'sexual' | 'fraud' | 'abuse' | 'infringement' | 'illegal' | 'other'
export type CommunityPostCategory = 'experience' | 'guide' | 'question' | 'showcase'
export interface ManagedCommunityPostVersion {
  version_no: number
  title: string
  content: string
  category_code: CommunityPostCategory
  review_status: 'pending' | 'approved' | 'rejected'
  review_reason_code: CommunityModerationReasonCode | null
  review_note: string | null
  reviewed_at?: string | null
}
export type CommunityPostForwardStatus = 'none' | 'success' | 'failed'
export interface CommunityPostForwardGroup {
  group_id: string
  group_name: string | null
  status: 'success' | 'failed' | 'unknown'
  error_message: string | null
  manual: boolean
  forwarded_at: string | null
}
export interface CommunityPostForwardSummary {
  status: CommunityPostForwardStatus
  groups: CommunityPostForwardGroup[]
}
export interface CommunityPostForwardResult {
  status: 'success' | 'failed'
  groups: Omit<CommunityPostForwardGroup, 'manual'>[]
}
export interface ManagedCommunityPost {
  id: string
  campus_name?: string | null
  circle?: { id: string; name: string } | null
  circles?: Array<{ id: string; name: string }>
  is_pinned?: boolean
  is_featured?: boolean
  circle_pinned_at?: string | null
  circle_pinned_until?: string | null
  circle_featured_at?: string | null
  circle_featured_until?: string | null
  circle_pin_order?: number
  author: { id: string; nickname: string; campus_name?: string | null }
  title: string
  content: string
  category_code: CommunityPostCategory
  category_label?: string
  location_name: string | null
  status: string
  audit_status: CommunityAuditStatus
  current_version_no: number
  published_version_no: number | null
  latest_version: ManagedCommunityPostVersion | null
  review_reason_code: CommunityModerationReasonCode | null
  review_note: string | null
  reviewed_at: string | null
  comment_count: number
  like_count: number
  favorite_count: number
  reward_granted: boolean
  published_at: string | null
  created_at: string
  forward: CommunityPostForwardSummary
}
export interface ManagedCommunityComment {
  id: string
  campus_name?: string | null
  post_id: string
  post_title: string
  parent_comment_id: string | null
  author: { id: string; nickname: string; campus_name?: string | null }
  content: string
  status: string
  audit_status: CommunityAuditStatus
  review_reason_code: CommunityModerationReasonCode | null
  review_note: string | null
  reviewed_at: string | null
  reward_granted: boolean
  published_at: string | null
  created_at: string
}
export interface CommunityAuditStats {
  total: number
  pending_review: number
  published: number
  rejected: number
  hidden: number
  deleted: number
}
export interface CommunityAdminPagination { page: number; page_size: number; total: number; last_page: number }
export interface ManagedCommunityPostFilters {
  page?: number
  page_size?: number
  id?: string
  keyword?: string
  category_code?: CommunityPostCategory
  audit_status?: CommunityAuditStatus
  circle_id?: string
}
export interface ManagedCommunityCommentFilters {
  page?: number
  page_size?: number
  keyword?: string
  audit_status?: CommunityAuditStatus
}
export interface ManagedCommunityList<T> { items: T[]; pagination: CommunityAdminPagination; stats: CommunityAuditStats }
export type CommunityReviewDecision = 'approve' | 'reject'
export interface CommunityBatchReviewInput { ids: string[]; decision: CommunityReviewDecision; note: string; reasonCode?: CommunityModerationReasonCode }
export interface CommunityBatchReviewResult { id: string; success: boolean; code: string | null; message: string }
export interface CommunityPostAuthorOption { id: string; nickname: string }
export interface CommunityPostAdminCreateInput {
  authorId: string
  title: string
  content: string
  categoryCode: CommunityPostCategory
  locationName?: string
  adminNote?: string
}
export type CommunityContentSecurityProvider = 'wechat' | 'aliyun'
export type CommunityContentSecurityTestStatus = 'success' | 'failed' | 'credential_only'
export interface CommunityContentSecuritySettings {
  enabled: boolean
  provider: CommunityContentSecurityProvider
  region: string
  endpoint: string
  service: string
  last_tested_at: string | null
  last_test_status: CommunityContentSecurityTestStatus | null
  last_test_message: string | null
  aliyun: {
    configured: boolean
    source: 'backend' | 'env' | 'none'
    access_key_id_masked: string | null
    access_key_secret_masked: string | null
  }
}
export interface CommunityContentSecuritySettingsInput {
  enabled: boolean
  provider: CommunityContentSecurityProvider
  reason: string
  access_key_id?: string
  access_key_secret?: string
  clear_credentials?: boolean
  region: string
  endpoint: string
  service: string
}
export type CommunityContentSecurityVerdict = 'pass' | 'review' | 'block' | 'skipped'
export type CommunityContentSecurityRiskLevel = 'none' | 'low' | 'medium' | 'high'
export interface CommunityContentSecurityRecord {
  id: string
  content_type: 'post' | 'comment'
  content_id: string | null
  content_version_no: number | null
  content_field: 'title' | 'content'
  subject_snapshot: string | null
  content_snapshot: string
  author: { id: string; nickname: string }
  provider: CommunityContentSecurityProvider
  verdict: CommunityContentSecurityVerdict
  risk_level: CommunityContentSecurityRiskLevel | null
  risk_labels: string[]
  skip_reason: string | null
  request_id: string | null
  response_time_ms: number | null
  created_at: string
}
export interface CommunityContentSecurityRecordFilters {
  page?: number
  page_size?: number
  content_type?: 'post' | 'comment'
  provider?: CommunityContentSecurityProvider
  verdict?: CommunityContentSecurityVerdict
  risk_level?: CommunityContentSecurityRiskLevel
  keyword?: string
}
export interface CommunityContentSecurityRecordStats { total: number; pass: number; review: number; block: number; skipped: number }
export interface CommunityContentSecurityRecordList {
  items: CommunityContentSecurityRecord[]
  pagination: CommunityAdminPagination
  stats: CommunityContentSecurityRecordStats
}
export interface ManagedContentReport { id: string; content_type: 'post' | 'comment'; content_id: string; reason_code: string; description: string | null; status: string; created_at: string }
export interface ManagedContentAppeal { id: string; action_id: string; reason: string; status: string; review_note: string | null; created_at: string }
export type CommunityActivityStatus = 'pending_review' | 'approved' | 'rejected' | 'closed'
export interface ManagedCommunityActivityParticipant {
  participant_id: number | null
  user_id: string | null
  nickname: string
  role: 'creator' | 'participant'
  status: 'joined' | 'left' | 'removed'
  joined_at: string | null
  left_at: string | null
}

export interface WalletRecharge {
  id: string
  recharge_no: string
  user_id: string
  method: 'card_code' | 'online' | 'offline'
  amount_cents: number
  status: string
  payer_name: string | null
  offline_reference: string | null
  note: string | null
  offline_proof_file_ids: string[]
  review_note: string | null
  created_at: string
}

export interface WalletRechargeCard {
  id: string
  code_mask: string
  code?: string
  amount_cents: number
  status: string
  expires_at: string | null
  redeemed_at: string | null
  created_at: string
}
export interface ManagedCommunityActivity {
  id: string
  category_code: string
  category_label: string
  title: string
  details: string
  images: Array<{ file_id: string; url: string | null }>
  location: string
  starts_at: string
  participant_limit: number
  participant_count: number
  participants?: ManagedCommunityActivityParticipant[]
  remaining_slots: number
  status: CommunityActivityStatus
  joined_by_me: boolean
  is_creator: boolean
  can_join: boolean
  creator: { id: string | null; nickname: string }
  review_reason_code?: string | null
  review_note?: string | null
  reviewed_at?: string | null
  created_at: string
}

export interface ManagedTaskTemplate {
  id: string
  code: string
  name: string
  description: string | null
  category: string | null
  status: 'active' | 'inactive'
  status_label: string
  version: number
  current_version_no: number
  copied_from_template_id: string | null
  content?: Record<string, any>
  created_at: string
  updated_at: string
}

export interface ManagedTaskTemplateVersion {
  version_no: number
  source_version_no: number | null
  changed_fields: string[]
  content: Record<string, any>
  created_at: string
}
export type CommunityHomepageLinkType = 'posts' | 'activities' | 'tasks' | 'none'
export type CommunityQuickTarget = 'publish_post' | 'activities' | 'tasks' | 'posts' | 'notifications'
export interface CommunityHomepageBanner {
  title: string
  subtitle: string
  image_url?: string | null
  link_type: CommunityHomepageLinkType
  accent_color?: string | null
}
export interface CommunityHomepageQuickEntry {
  id: string
  label: string
  description?: string | null
  icon_url?: string | null
  target: CommunityQuickTarget
  enabled: boolean
  color?: string | null
  sort_order?: number
}
export interface CommunityHomepageHotTopic {
  id: string
  label: string
  target: string
  enabled: boolean
  color?: string | null
}
export interface CommunityHomepageConfig {
  banner: CommunityHomepageBanner
  quick_entries: CommunityHomepageQuickEntry[]
  hot_topics: CommunityHomepageHotTopic[]
  version: number | null
}
export interface CommunityHomepageConfigInput {
  banner: CommunityHomepageBanner
  quick_entries: CommunityHomepageQuickEntry[]
  hot_topics: CommunityHomepageHotTopic[]
  expected_version?: number | null
  reason: string
}
export type CommunityTopicStatus = 'draft' | 'active' | 'ended'
export interface CommunityTopic {
  id: string
  campus_id: number | null
  campus_name: string | null
  title: string
  cover_url: string | null
  avatars: string[]
  tag_text: string
  subtitle: string | null
  category_code: string | null
  category_label: string | null
  participant_base: number
  participant_count: number
  status: CommunityTopicStatus
  sort_order: number
  starts_at: string | null
  ends_at: string | null
  created_at: string | null
}
export interface CommunityTopicInput {
  title: string
  cover_url?: string | null
  avatars?: string[]
  tag_text?: string | null
  subtitle?: string | null
  category_code?: string | null
  participant_base?: number
  status: CommunityTopicStatus
  sort_order?: number
  campus_id?: number | null
  starts_at?: string | null
  ends_at?: string | null
}
export interface OperationsMetrics { users: { active_total: number; new_today: number }; tasks: { published: number; created_today: number; pending_reviews: number }; orders: { paid_today: number; paid_cash_today: number; pending_fulfillment: number }; after_sales: { pending_refunds: number; pending_exchanges: number }; community: { published_posts: number; pending_reviews: number; open_reports: number }; finance: { reconciliation_differences: number; pending_withdrawals: number }; notifications: { unread_total: number; failed_deliveries: number; retrying_deliveries: number }; generated_at: string }

export interface AnalyticsTrendPoint { date: string; count: number }
export interface OperationsAnalytics {
  today: {
    dau: number
    dau_change_pct: number
    new_users: number
    new_users_change_pct: number
    task_points_turnover: number
    task_points_change_pct: number
    mall_gmv_cents: number
    mall_gmv_change_pct: number
  }
  dau_trend: AnalyticsTrendPoint[]
  new_user_trend: AnalyticsTrendPoint[]
  task_claim_trend: AnalyticsTrendPoint[]
  order_trend: AnalyticsTrendPoint[]
  funnel: Array<{ label: string; count: number; ratio: number }>
  task_type_share: Array<{ label: string; count: number; ratio: number }>
  campus_top5: Array<{ name: string; dau: number; task_count: number }>
  alerts: Array<{ level: 'critical' | 'warning' | 'info'; text: string; at: string }>
  generated_at: string
}

export interface DataScreenMetric {
  total: number
  today: number | null
  change_pct: number | null
}

export interface DataScreenData {
  summary: {
    talents: DataScreenMetric
    tasks: DataScreenMetric & { published: number; in_progress: number }
    views: DataScreenMetric
    likes: DataScreenMetric
    comments: DataScreenMetric
    completed: DataScreenMetric & { rate: number }
  }
  trends: {
    talents: Array<{ date: string; total: number; new: number }>
    tasks: Array<{ date: string; published: number; completed: number }>
    engagement: Array<{ date: string; likes: number; comments: number }>
  }
  distributions: {
    platforms: Array<{ code: string; label: string; count: number; ratio: number }>
    categories: Array<{ category: string; label: string; count: number; ratio: number }>
    category_total: number
  }
  rankings: {
    campuses: Array<{ name: string; dau: number; task_count: number }>
    talents: Array<{ name: string; platform: string; followers: number }>
  }
  feed: Array<{ type: string; label: string; text: string; at: string }>
  meta: {
    campus_id: number | null
    days: number
    generated_at: string
    views_today_supported: boolean
  }
}

export interface ManagedOrderItem {
  id: string
  product_name: string
  sku_name: string
  specs: Record<string, string | number>
  options_text?: string
  quantity: number
  refunded_quantity: number
  pending_refund_quantity: number
  active_exchange_quantity: number
  remaining_after_sale_quantity: number
  fulfilled_quantity: number
  remaining_fulfillment_quantity: number
  purchase_mode: string
  fulfillment_type: string
  unit_cash_amount: number
  unit_points: number
  paid_cash_amount: number
  paid_points: number
}

export interface ManagedOrderFulfillment {
  id: string
  fulfillment_no: string
  method: string
  status: string
  carrier_name: string | null
  tracking_no: string | null
  no_logistics_reason: string | null
  fulfilled_at: string | null
}

export type ManagedOrderTab = 'all' | 'pending_payment' | 'pending_fulfillment' | 'shipped' | 'completed' | 'after_sale' | 'store_delivery'
export interface ManagedOrderDelivery {
  id: string
  status: string
  status_label: string
  rider_name: string | null
  rider_phone: string | null
  last_event_at: string | null
}
export interface ManagedOrderSummary {
  total: number
  status_counts: Record<string, number>
  tab_counts: Record<ManagedOrderTab, number>
  pending_fulfillment: number
  paid_cash_amount: number
  refunded_cash_amount: number
}
export interface ManagedOrder {
  id: string
  order_no: string
  status: string
  fulfillment_type: string
  store_fulfillment_mode?: 'delivery' | 'pickup' | null
  delivery?: ManagedOrderDelivery | null
  cash_payment_method: string
  payable_cash_amount: number
  payable_points: number
  paid_wallet_amount: number
  paid_external_amount: number
  paid_points: number
  refunded_wallet_amount: number
  refunded_external_amount: number
  refunded_points: number
  package_fee_amount: number
  packing_fee_amount: number
  fee_discount_amount: number
  shipping_amount: number
  user: { id: string; nickname: string; phone_masked: string | null }
  items: ManagedOrderItem[]
  fulfillments: ManagedOrderFulfillment[]
  address_snapshot?: Record<string, unknown> | null
  status_changes?: Array<{ from_status: string | null; to_status: string; event: string; reason: string; created_at: string }>
  created_at: string
  paid_at: string | null
  fulfill_by: string | null
  shipped_at?: string | null
  completed_at?: string | null
}

export interface AdminAuditLog {
  id: string
  action: string
  subject_type: string | null
  subject_id: string | null
  actor: { id: string | null; display_name: string; account: string | null }
  before: Record<string, unknown> | null
  after: Record<string, unknown> | null
  reason: string | null
  request_id: string | null
  ip_fingerprint: string | null
  created_at: string
}

export interface UserCenterOverview {
  summary: { new_users_today: number; total_users: number; active_users: number; phone_verified_users: number; profile_completed_users: number; task_claims_today: number; paid_orders_today: number; withdrawn_today_cents: number }
  pending: { low_task_reward_quota: number; task_reviews: number; task_publish_approvals: number; withdrawals: number; complaints: number; pending_fulfillment: number; after_sales: number; incomplete_profiles: number }
  platform: { total_task_claims: number; total_paid_orders: number; total_referrals: number; rewarded_referrals: number; total_withdrawn_cents: number }
  policies: { self_registration_enabled: boolean; growth_levels_enabled: boolean; referral_milestones: string[]; referral_monthly_cap: number; referral_reward_points: number; real_name_collection_enabled: boolean }
  level_rules: UserLevelRule[]
  trend: Array<{ date: string; new_users: number; task_claims: number; paid_orders: number }>
  generated_at: string
}
export interface UserLevelRule { code: string; name: string; approved_tasks: number; cash_orders: number; profile_required: boolean; benefits: string[] }
export interface ManagedTaskPublishingPermission {
  granted: boolean
  status: string | null
  publisher_id: string | null
  updated_at: string | null
}
export interface ManagedWechatChannel {
  provider: string; label: string
  openid: string | null; unionid: string | null
  openid_masked: string | null; unionid_masked: string | null
  nickname: string | null; avatar_url: string | null
  bound_at: string | null; last_login_at: string | null
}
export interface ManagedEndUser {
  real_name_status: string
  id: string; nickname: string; avatar_url: string | null; phone_masked: string | null; status: string; level: { code: string; name: string }
  assets: { points_available: number; points_frozen: number; wallet_available_cents: number; wallet_frozen_cents: number; coupons_available: number }
  task_metrics: { claimed: number; approved: number }; cash_order_count: number; referral_count: number
  verification: { phone: boolean; profile: boolean; wechat: boolean }; created_at: string; last_login_at: string | null
  wechat?: { bound: boolean; channels: ManagedWechatChannel[] }
  task_publishing_permission: ManagedTaskPublishingPermission
  campus: { id: string; name: string; isolation_mode: 'legacy' | 'strict' } | null
  campus_profile: { grade_year: number | null; major: string | null; college: string | null }
}
export interface ManagedEndUserSummary {
  total: number
  tab_counts: Record<string, number>
  today_new: number
}
export interface UserCampusOption {
  id: string; name: string; province: string | null; city: string | null; isolation_mode: 'legacy' | 'strict'
}
export interface UserCampusHistoryEntry {
  id: string
  from: { id: string; name: string } | null
  to: { id: string; name: string }
  reason: string
  changed_by_admin: boolean
  created_at: string | null
}
export interface UserCampusProfile { grade_year: number | null; major: string | null; college: string | null }
export interface UserCampusHistory {
  items: UserCampusHistoryEntry[]
  current: { id: string; name: string; isolation_mode: 'legacy' | 'strict' } | null
  profile: UserCampusProfile
}
export interface ForceUserCampusInput {
  campus_id: string
  grade_year?: number | null
  major?: string | null
  college?: string | null
  reason: string
}
export interface ManagedReferral {
  id: string; inviter: { id: string; nickname: string; phone_masked: string | null }; referred_user: { id: string; nickname: string; phone_masked: string | null }
  status: string; first_task_completed: boolean; first_cash_order_completed: boolean; reward_points: number; bound_at: string; rewarded_at: string | null
}
export interface ReferralTeamPerformance {
  approved_tasks: number
  task_reward_points: number
  task_reward_wallet_cents: number
  task_reward_coupons: number
  paid_orders: number
  paid_order_gross_amount_cents: number
  paid_order_refunded_amount_cents: number
  paid_order_net_amount_cents: number
  paid_order_amount_cents: number
  referral_reward_count: number
  referral_reward_points: number
}
export interface ReferralTeamMetricDefinitions {
  effective_member: string
  approved_tasks: string
  task_rewards: string
  paid_orders: string
  paid_order_amount: string
  referral_rewards: string
}
export interface ManagedReferralTeam {
  id: string
  leader: { id: string; nickname: string; phone_masked: string | null; status: string }
  direct_member_count: number
  member_count: number
  active_member_count: number
  effective_member_count: number
  max_depth: number
  performance: ReferralTeamPerformance
  metric_scope: 'descendants_only'
  updated_at: string | null
  traversal: { truncated: boolean; max_depth_limit: number; member_limit: number }
}
export interface ManagedReferralTeamList {
  items: ManagedReferralTeam[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
  metric_scope: 'descendants_only'
  metric_definitions: ReferralTeamMetricDefinitions
}
export interface ManagedReferralTeamMember {
  user: { id: string; nickname: string; phone_masked: string | null; status: string }
  parent: { id: string; nickname: string } | null
  level: number
  direct: boolean
  effective: boolean
  referral_status: string
  joined_at: string | null
  performance: ReferralTeamPerformance
}
export interface ManagedReferralTeamDetail {
  team: ManagedReferralTeam
  members: {
    items: ManagedReferralTeamMember[]
    pagination: { page: number; page_size: number; total: number; last_page: number }
  }
  metric_scope: 'descendants_only'
  metric_definitions: ReferralTeamMetricDefinitions
}
export interface ManagedAccountVerification {
  user: { id: string; nickname: string; phone_masked: string | null }; phone_verified: boolean; profile_completed: boolean; wechat_bound: boolean
  status: 'verified' | 'partial' | 'unverified'; real_name_status: string; updated_at: string
}
export interface ManagedNotificationTemplateVersion {
  version_no: number; subject: string; body: string; allowed_variables: string[]; provider_template_id: string | null;
  status: string; published_at: string | null; created_at: string
}
export interface ManagedNotificationTemplate {
  id: string; scene_code: string; channel: string; status: string; current_version_no: number;
  current_version: ManagedNotificationTemplateVersion | null; versions?: ManagedNotificationTemplateVersion[]; updated_at: string | null
}
export interface ManagedNotificationRule {
  scene_code: string; domain: 'task' | 'order' | 'community'; domain_name: string; name: string; category: string;
  enabled: boolean; channels: string[]; allowed_channels: string[]; allowed_variables: string[]; essential: boolean;
  deep_link: string; subscription_context: string; sort: number; lock_version: number; updated_at: string | null;
  default_template: { subject: string; body: string };
  templates: Record<string, { configured: boolean; ready: boolean; template_id: string | null; version_no: number | null; provider_template_id: string | null }>
}
export interface ManagedNotificationCampaign {
  id: string; name: string; title: string; body: string; channels: string[]; status: string;
  recipient_count: number; sent_count: number; scheduled_at: string | null; completed_at: string | null; created_at: string
}
export interface ManagedNotificationDelivery {
  id: number; notification_id: string; title: string; scene_code: string; channel: string
  status: 'sent' | 'skipped' | 'pending' | 'scheduled' | 'processing' | 'retrying' | 'failed'
  retry_count: number; next_retry_at: string | null; error_code: string | null; error_message: string | null
  created_at: string; sent_at: string | null; updated_at: string
}
export interface RuntimeResilience { readiness: { status: 'ready' | 'not_ready'; checks: Record<string, { ready: boolean; latency_ms: number }>; checked_at: string }; consistency: { healthy: boolean; checks: Record<string, { violations: number; skipped: boolean }>; checked_at: string } }
export interface UatRun { id: string; release_version: string; environment: string; status: 'passed' | 'passed_local' | 'failed'; summary: { passed: number; failed: number; blocked: number; total: number }; report_hash: string; completed_at: string; cases: Array<{ case_code: string; scope: string; status: string; evidence: Record<string, unknown> }> }
export interface ManagedFeatureFlag { code: string; name: string; mode: 'disabled' | 'percentage' | 'enabled'; rollout_percentage: number; audience: Record<string, unknown> | null; platform_modes: Partial<Record<'wechat-mini' | 'h5', 'inherit' | 'enabled' | 'disabled'>> | null; placeholder_title_reviewing: string | null; placeholder_desc_reviewing: string | null; placeholder_title_reviewed: string | null; placeholder_desc_reviewed: string | null; version: number; updated_at: string }
export interface ManagedSupportMessage { attachment_file_ids?: string[]; id: string; sender_type: 'user' | 'admin'; content: string; created_at: string }
export interface ManagedSupportTicket {
  id: string; user_id: number; category: string; subject: string
  status: 'open' | 'processing' | 'waiting_user' | 'waiting_service' | 'resolved' | 'closed'
  priority: 'low' | 'normal' | 'high' | 'urgent'; related_type: string | null; related_public_id: string | null
  assigned_admin_id: number | null; created_at: string; updated_at: string; messages: ManagedSupportMessage[]
  wechat_notification?: { status: 'sent' | 'skipped' | 'failed'; message: string } | null
}
export interface ManagedRelease { id: string; release_version: string; environment: string; commit_sha: string; artifact_hash: string; configuration_hash: string; status: string; rollout_percentage: number; deployed_at: string | null; rolled_back_at: string | null }

interface ApiEnvelope<T> {
  code: string
  message: string
  data: T
  request_id: string
}

interface ApiFailure {
  code?: string
  message?: string
  request_id?: string
  details?: {
    errors?: Record<string, string[]>
  }
}

export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly requestId?: string
  readonly validationErrors: Record<string, string[]>

  constructor(
    message: string,
    status: number,
    code: string,
    requestId?: string,
    validationErrors: Record<string, string[]> = {},
  ) {
    super(message)
    this.status = status
    this.code = code
    this.requestId = requestId
    this.validationErrors = validationErrors
  }
}

const validationFieldLabels: Record<string, string> = {
  expected_version: '模块配置版本',
  status: '模块状态',
  code: '功能模块',
  package: '功能套餐',
  provider: '微信应用配置',
  driver: '运行模式',
  app_id: 'AppID',
  app_secret: 'AppSecret',
  timeout_seconds: '请求超时时间',
  isolation_mode: '隔离模式',
  reason: '修改原因',
  current_password: '当前管理员密码',
  mfa_code: 'MFA 验证码',
  cover_image_url: '任务封面图',
  supported_devices: '支持设备',
  category: '任务分类',
  task_type: '参与频率',
  title: '任务标题',
  description: '任务说明',
  tags: '任务标签',
  rewards: '奖励设置',
  reward_budgets: '奖励预算池',
  reward_quota_total: '奖励总名额',
  reward_quota_per_cycle: '每周期奖励上限',
  completion_window_hours: '领取后完成时限',
  submission_limit: '最大提交次数',
  review_deadline_hours: '审核期限',
  virtual_view_count: '虚拟浏览数',
  claim_starts_at: '领取开始时间',
  claim_ends_at: '领取截止时间',
  submit_ends_at: '提交截止时间',
  steps: '任务步骤',
  device_id: '设备',
  wxid: '微信账号',
  group_id: '群聊',
  message: '消息内容',
  api_key: 'XP API Key',
  clear_api_key: '清除后台密钥',
  force_realtime: '强制实时同步',
  idempotency_key: '幂等键',
}

function friendlyValidationMessage(errors: Record<string, string[]>): string | undefined {
  const entry = Object.entries(errors)[0]
  if (!entry) return undefined

  const [field, messages] = entry
  const rootField = field.replace(/\.\d+(?=\.|$)/g, '').split('.')[0]
  const label = validationFieldLabels[rootField] ?? field
  const rawMessage = messages[0] || '参数不正确'

  if (rootField === 'tags' && /required|不能为空|不得为空|不能留空/i.test(rawMessage)) {
    return '任务标签未填写。该项为选填，不需要标签时可直接留空提交。'
  }
  if (/required/i.test(rawMessage)) return `${label}不能为空。`
  if (/不能为空|不得为空|不能留空/.test(rawMessage)) return `${label}不能为空。`
  if (/valid url|url format/i.test(rawMessage)) return `${label}的网址格式不正确。`
  if (/integer/i.test(rawMessage)) return `${label}必须是整数。`
  if (/at least/i.test(rawMessage)) return `${label}未达到最小要求。`
  if (/greater than/i.test(rawMessage)) return `${label}超出允许范围。`

  // 后端已返回通顺的中文提示（含字段中文名）时直接呈现，避免“字段：字段不能为空”的重复。
  if (/[一-龥]/.test(rawMessage)) return rawMessage

  return `${label}：${rawMessage}`
}

const ACCESS_KEY = 'task_mall_admin_access'
const REFRESH_KEY = 'task_mall_admin_refresh'
const REMEMBER_KEY = 'task_mall_admin_remember'
const REMEMBERED_ACCOUNT_KEY = 'task_mall_admin_account'
// 仅用于清除历史版本写入浏览器本地的密码，绝不再写入该键。
const LEGACY_REMEMBERED_PASSWORD_KEY = 'task_mall_admin_password_v1'
const CAMPUS_SCOPE_KEY = 'task_mall_admin_campus_scope'

// 登录密码不得落盘：清除旧版本遗留的可逆混淆值。
try {
  localStorage.removeItem(LEGACY_REMEMBERED_PASSWORD_KEY)
} catch {
  // 隐私模式下 localStorage 不可用，忽略即可。
}

function removeTokenValues() {
  sessionStorage.removeItem(ACCESS_KEY)
  sessionStorage.removeItem(REFRESH_KEY)
  localStorage.removeItem(ACCESS_KEY)
  localStorage.removeItem(REFRESH_KEY)
}

function isRememberedSession() {
  return localStorage.getItem(REMEMBER_KEY) === '1'
}

export function getRememberedAdminAccount() {
  return localStorage.getItem(REMEMBERED_ACCOUNT_KEY) ?? ''
}

function saveRememberedAdminAccount(account: string, remember: boolean) {
  const normalizedAccount = account.trim()
  if (remember && normalizedAccount) localStorage.setItem(REMEMBERED_ACCOUNT_KEY, normalizedAccount)
  else localStorage.removeItem(REMEMBERED_ACCOUNT_KEY)
}

function legacyRememberedToken(key: string) {
  return isRememberedSession() ? localStorage.getItem(key) : null
}

function saveTokens(tokens: Pick<AdminTokens, 'access_token' | 'refresh_token' | 'remembered'>, remember = tokens.remembered ?? isRememberedSession()) {
  removeTokenValues()
  sessionStorage.setItem(ACCESS_KEY, tokens.access_token)
  if (remember) localStorage.setItem(REMEMBER_KEY, '1')
  else {
    if (tokens.refresh_token) sessionStorage.setItem(REFRESH_KEY, tokens.refresh_token)
    localStorage.removeItem(REMEMBER_KEY)
  }
}

export function clearTokens() {
  removeTokenValues()
  localStorage.removeItem(REMEMBER_KEY)
  localStorage.removeItem(CAMPUS_SCOPE_KEY)
}

export function getAdminCampusScope() {
  return localStorage.getItem(CAMPUS_SCOPE_KEY)
}

export function setAdminCampusScope(campusId: string | null) {
  if (campusId) localStorage.setItem(CAMPUS_SCOPE_KEY, campusId)
  else localStorage.removeItem(CAMPUS_SCOPE_KEY)
}

export function hasStoredSession() {
  if (isRememberedSession()) return true
  return Boolean(sessionStorage.getItem(ACCESS_KEY) && sessionStorage.getItem(REFRESH_KEY))
}

export function getAdminAccessToken() {
  return sessionStorage.getItem(ACCESS_KEY) || legacyRememberedToken(ACCESS_KEY)
}

async function parseResponse<T>(response: Response): Promise<T> {
  if (response.status === 204) return undefined as T

  const payload = (await response.json().catch(() => ({}))) as ApiEnvelope<T> & ApiFailure
  if (!response.ok) {
    const validationErrors = payload.details?.errors ?? {}
    throw new ApiError(
      friendlyValidationMessage(validationErrors) || payload.message || '请求失败，请稍后再试。',
      response.status,
      payload.code || 'HTTP_ERROR',
      payload.request_id,
      validationErrors,
    )
  }

  return payload.data
}

let refreshInFlight: Promise<boolean> | null = null

async function performRefresh(): Promise<boolean> {
  const remembered = isRememberedSession()
  const refreshToken = sessionStorage.getItem(REFRESH_KEY) || legacyRememberedToken(REFRESH_KEY)
  if (!remembered && !refreshToken) return false

  const response = await fetch('/api/v1/admin/auth/refresh', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify(refreshToken ? { refresh_token: refreshToken } : {}),
  })

  if (!response.ok) {
    if (response.status === 401) {
      clearTokens()
      return false
    }

    return await parseResponse<never>(response)
  }

  const tokens = await parseResponse<AdminTokens>(response)
  saveTokens(tokens, tokens.remembered ?? remembered)
  return true
}

async function refreshSession(): Promise<boolean> {
  if (!refreshInFlight) {
    refreshInFlight = performRefresh().finally(() => {
      refreshInFlight = null
    })
  }

  return refreshInFlight
}

/** 近期验证协调：由全局 <RecentVerificationGate /> 注册，收到 ADMIN_RECENT_VERIFICATION_REQUIRED 时统一弹窗。 */
type RecentVerificationHandler = () => Promise<boolean>
let recentVerificationHandler: RecentVerificationHandler | null = null
let recentVerificationInFlight: Promise<boolean> | null = null

export function setRecentVerificationHandler(handler: RecentVerificationHandler | null) {
  recentVerificationHandler = handler
}

async function ensureRecentVerification(): Promise<boolean> {
  if (!recentVerificationHandler) return false
  if (!recentVerificationInFlight) {
    recentVerificationInFlight = recentVerificationHandler().finally(() => {
      recentVerificationInFlight = null
    })
  }

  return recentVerificationInFlight
}

async function request<T>(path: string, init: RequestInit = {}, canRetry = true, canVerifyRecent = true): Promise<T> {
  const accessToken = getAdminAccessToken()
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  if (init.body && !(init.body instanceof FormData)) headers.set('Content-Type', 'application/json')
  if (accessToken) headers.set('Authorization', `Bearer ${accessToken}`)
  const campusScope = getAdminCampusScope()
  if (campusScope && !/^\/admin\/(auth(?:\/|$)|me$|navigation$)/.test(path)) headers.set('X-Campus-Id', campusScope)

  const response = await fetch(`/api/v1${path}`, { ...init, headers })
  if (response.status === 401 && canRetry) {
    const latestAccessToken = getAdminAccessToken()
    if (latestAccessToken && latestAccessToken !== accessToken) {
      return request<T>(path, init, false)
    }
    if (await refreshSession()) return request<T>(path, init, false)
  }

  if (response.status === 403 && canVerifyRecent) {
    const payload = (await response.clone().json().catch(() => null)) as { code?: string } | null
    if (payload?.code === 'ADMIN_RECENT_VERIFICATION_REQUIRED') {
      const verified = await ensureRecentVerification()
      // 核验通过后重放原请求；重放不再触发弹窗，避免失败时反复提示。
      if (verified) return request<T>(path, init, canRetry, false)
    }
  }

  return parseResponse<T>(response)
}

async function requestBlob(path: string, init: RequestInit = {}, canRetry = true): Promise<Blob> {
  const accessToken = getAdminAccessToken()
  const headers = new Headers(init.headers)
  headers.set('Accept', '*/*')
  if (accessToken) headers.set('Authorization', `Bearer ${accessToken}`)
  const campusScope = getAdminCampusScope()
  if (campusScope) headers.set('X-Campus-Id', campusScope)
  const response = await fetch(`/api/v1${path}`, { ...init, headers })
  if (response.status === 401 && canRetry) {
    const latestAccessToken = getAdminAccessToken()
    if (latestAccessToken && latestAccessToken !== accessToken) {
      return requestBlob(path, init, false)
    }
    if (await refreshSession()) return requestBlob(path, init, false)
  }
  if (!response.ok) await parseResponse<never>(response)
  return response.blob()
}

export function adminRequest<T>(path: string, init: RequestInit = {}): Promise<T> {
  return request<T>(path, init)
}

export function adminRequestBlob(path: string): Promise<Blob> {
  return requestBlob(path)
}

/** 店长工作台二进制下载（如卡密导入模板 CSV）：附带 X-Store-Id 指定门店。 */
export function managerRequestBlob(path: string, storeId: string): Promise<Blob> {
  const headers = new Headers()
  headers.set('X-Store-Id', storeId)
  return requestBlob(path, { headers })
}

export interface AdminManagerStore {
  id: string
  name: string
  logo_url: string | null
  address: string | null
  status: string
  business_status: string | null
  role: 'owner' | 'manager'
}

/** 店长PC账号当前可操作的门店列表。 */
export function listAdminManagerStores(): Promise<AdminManagerStore[]> {
  return adminRequest<{ items: AdminManagerStore[] }>('/admin/manager/stores').then((result) => result.items)
}

export interface AdminStoreConsoleContext {
  store: {
    id: string
    name: string
    logo_url: string | null
    status: string
    business_status: string | null
    address: string | null
    contact_phone: string | null
    campus_name: string | null
    owner: { public_id: string; nickname: string | null; phone: string | null } | null
    is_active: boolean
  }
  capabilities: { manage: boolean; settle: boolean; print: boolean }
}

/** 平台单店管理控制台上下文。 */
export function getAdminStoreConsoleContext(storeId: string): Promise<AdminStoreConsoleContext> {
  return adminRequest<AdminStoreConsoleContext>(`/admin/stores/${storeId}/console-context`)
}

/** 平台管理员把指定手机号的店长PC密码重置为 123456。 */
export function resetStoreManagerPassword(phone: string): Promise<{ account: string; must_change_password: boolean }> {
  return adminRequest('/admin/store-managers/reset-password', { method: 'POST', body: JSON.stringify({ phone }) })
}

/** 店长PC工作台请求：携带后台访问令牌并通过 X-Store-Id 指定当前门店。 */
export function managerRequest<T>(path: string, storeId: string, init: RequestInit = {}): Promise<T> {
  const headers = new Headers(init.headers)
  headers.set('X-Store-Id', storeId)
  return request<T>(path, { ...init, headers })
}

export async function login(account: string, password: string, remember = false): Promise<AdminTokens | AdminMfaChallenge> {
  const result = await request<AdminTokens | AdminMfaChallenge>('/admin/auth/login', {
    method: 'POST',
    body: JSON.stringify({ account, password, remember }),
  }, false)
  saveRememberedAdminAccount(account, remember)
  if (!('mfa_required' in result)) {
    setAdminCampusScope(null)
    saveTokens(result, result.remembered ?? false)
  }
  return result
}

export async function verifyAdminMfa(challenge: AdminMfaChallenge, code: string, remember = false): Promise<AdminTokens> {
  const tokens = await request<AdminTokens>('/admin/auth/mfa/verify', {
    method: 'POST',
    body: JSON.stringify({ challenge_id: challenge.challenge_id, challenge_token: challenge.challenge_token, code, remember }),
  }, false)
  setAdminCampusScope(null)
  saveTokens(tokens, tokens.remembered ?? false)
  return tokens
}

export async function loadSession(): Promise<{ admin: AdminProfile; navigation: NavigationItem[] }> {
  const [admin, navigation] = await Promise.all([
    request<AdminProfile>('/admin/me'),
    request<NavigationItem[]>('/admin/navigation'),
  ])

  return { admin, navigation }
}

export interface AdminPageFavorite {
  page_path: string
  page_title: string | null
  created_at: string | null
}

/** 当前管理员收藏的后台页面列表（常用收藏菜单的服务端数据）。 */
export function listAdminPageFavorites(): Promise<AdminPageFavorite[]> {
  return adminRequest<{ items: AdminPageFavorite[] }>('/admin/page-favorites').then((result) => result.items)
}

export function createAdminPageFavorite(input: { page_path: string; page_title?: string | null }): Promise<AdminPageFavorite> {
  return adminRequest('/admin/page-favorites', { method: 'POST', body: JSON.stringify(input) })
}

export function deleteAdminPageFavorite(pagePath: string): Promise<void> {
  return adminRequest('/admin/page-favorites', { method: 'DELETE', body: JSON.stringify({ page_path: pagePath }) })
}

export async function logout(): Promise<void> {
  try {
    await request<void>('/admin/auth/logout', { method: 'POST', body: JSON.stringify({}) })
  } finally {
    clearTokens()
  }
}

export type IconConfigCategory = 'tabbar' | 'module' | 'order' | 'community' | 'service' | 'common'
export type IconConfigTone = 'default' | 'yellow' | 'cyan' | 'green' | 'blue' | 'purple' | 'red'

export interface IconConfigItem {
  id: string
  code: string
  name: string
  category: IconConfigCategory
  svg_path: string
  fallback_char: string | null
  label: string | null
  description: string | null
  tone: IconConfigTone | null
  sort_order: number
  is_active: boolean
  meta: Record<string, unknown> | null
}

export interface IconConfigInput {
  code?: string
  name?: string
  category?: IconConfigCategory
  svg_path?: string
  fallback_char?: string | null
  label?: string | null
  description?: string | null
  tone?: IconConfigTone | null
  sort_order?: number
  is_active?: boolean
}

export async function listIconConfigs(params?: { category?: IconConfigCategory; is_active?: boolean }): Promise<{ items: IconConfigItem[] }> {
  const search = new URLSearchParams()
  if (params?.category) search.set('category', params.category)
  if (typeof params?.is_active === 'boolean') search.set('is_active', String(params.is_active))
  const query = search.toString() ? `?${search.toString()}` : ''
  return request(`/admin/icon-configs${query}`)
}

export async function createIconConfig(input: IconConfigInput): Promise<{ item: IconConfigItem }> {
  return request('/admin/icon-configs', { method: 'POST', body: JSON.stringify(input) })
}

export async function updateIconConfig(id: string, input: IconConfigInput): Promise<{ item: IconConfigItem }> {
  return request(`/admin/icon-configs/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}

export async function deleteIconConfig(id: string): Promise<void> {
  await request(`/admin/icon-configs/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export async function listSettings(group?: string): Promise<{ items: SystemSetting[]; groups: string[] }> {
  const query = group ? `?group=${encodeURIComponent(group)}` : ''
  return request(`/admin/settings${query}`)
}

export async function saveSettingDraft(
  settingKey: string,
  value: SettingValue,
  reason: string,
  expectedLockVersion?: number,
): Promise<SettingDraft> {
  return request(`/admin/settings/${encodeURIComponent(settingKey)}/draft`, {
    method: 'PUT',
    // 新建草稿时 lock_version 为 0/空，不传该字段，否则后端 min:1 校验会直接 422。
    body: JSON.stringify({
      value,
      reason,
      ...(expectedLockVersion && expectedLockVersion > 0 ? { expected_lock_version: expectedLockVersion } : {}),
    }),
  })
}

export async function reviewSetting(settingKey: string, decision: 'approve' | 'reject', comment: string): Promise<SettingDraft> {
  return request(`/admin/settings/${encodeURIComponent(settingKey)}/review`, {
    method: 'POST',
    body: JSON.stringify({ decision, comment }),
  })
}

export async function publishSetting(settingKey: string): Promise<SettingVersion> {
  return request(`/admin/settings/${encodeURIComponent(settingKey)}/publish`, {
    method: 'POST',
    body: JSON.stringify({ confirm_publish: true }),
  })
}

export async function listSettingVersions(settingKey: string): Promise<{ items: SettingVersion[] }> {
  return request(`/admin/settings/${encodeURIComponent(settingKey)}/versions`)
}

export async function createSettingRollback(settingKey: string, targetVersion: number, reason: string): Promise<SettingDraft> {
  return request(`/admin/settings/${encodeURIComponent(settingKey)}/rollback`, {
    method: 'POST',
    body: JSON.stringify({ target_version: targetVersion, reason }),
  })
}

export async function getPageDecoration(): Promise<PageDecorationOverview> {
  return request('/admin/page-decoration')
}

export async function savePageDecorationDraft(
  value: PageDecorationConfig,
  reason: string,
  expectedLockVersion?: number,
): Promise<SettingDraft> {
  return request('/admin/page-decoration/draft', {
    method: 'PUT',
    body: JSON.stringify({ value, reason, expected_lock_version: expectedLockVersion }),
  })
}

export async function publishPageDecoration(): Promise<SettingVersion> {
  return request('/admin/page-decoration/publish', {
    method: 'POST',
    body: JSON.stringify({ confirm_publish: true }),
  })
}

export async function listPageDecorationVersions(): Promise<{ items: SettingVersion[] }> {
  return request('/admin/page-decoration/versions')
}

export async function rollbackPageDecoration(targetVersion: number, reason: string): Promise<SettingDraft> {
  return request('/admin/page-decoration/rollback', {
    method: 'POST',
    body: JSON.stringify({ target_version: targetVersion, reason }),
  })
}

export async function getDecorationSchemes(): Promise<DecorationSchemeOverview> {
  return request('/admin/decoration/schemes')
}
export async function listDecorationTemplates(): Promise<{ items: DecorationTemplate[]; page_types: Array<{ key: DecorationPageKey; label: string }> }> {
  return request('/admin/decoration/templates')
}
export async function applyDecorationTemplate(
  templateId: string,
  input: { name?: string; campus_id?: number | null },
): Promise<{ scheme: DecorationScheme; overview: DecorationSchemeOverview }> {
  return request(`/admin/decoration/templates/${encodeURIComponent(templateId)}/apply`, {
    method: 'POST',
    body: JSON.stringify(input),
  })
}
export async function updateDecorationTemplate(
  templateId: string,
  input: {
    name: string
    description?: string
    tags?: string[]
    accent?: string
    page: DecorationPageConfig
    reason?: string
  },
): Promise<{ template: DecorationTemplate }> {
  return request(`/admin/decoration/templates/${encodeURIComponent(templateId)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export async function createDecorationScheme(input: { name: string; page_key: DecorationPageKey | 'custom'; campus_id?: number | null }): Promise<{ scheme: DecorationScheme; overview: DecorationSchemeOverview }> {
  return request('/admin/decoration/schemes', { method: 'POST', body: JSON.stringify(input) })
}

export async function updateDecorationScheme(
  id: string,
  input: { name: string; page: DecorationPageConfig; reason?: string },
): Promise<{ scheme: DecorationScheme; overview: DecorationSchemeOverview }> {
  return request(`/admin/decoration/schemes/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}

export async function duplicateDecorationScheme(id: string): Promise<{ scheme: DecorationScheme; overview: DecorationSchemeOverview }> {
  return request(`/admin/decoration/schemes/${encodeURIComponent(id)}/duplicate`, { method: 'POST', body: JSON.stringify({}) })
}

export async function setDecorationSchemeChannel(
  id: string,
  channel: DecorationChannel,
  enabled: boolean,
): Promise<DecorationSchemeOverview> {
  return request(`/admin/decoration/schemes/${encodeURIComponent(id)}/channel`, {
    method: 'PUT',
    body: JSON.stringify({ channel, enabled }),
  })
}

export async function deleteDecorationScheme(id: string): Promise<{ id: string }> {
  return request(`/admin/decoration/schemes/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export async function listDecorationCampuses(
  params: { keyword?: string; limit?: number } = {},
): Promise<{ items: Array<{ id: number; name: string }> }> {
  const query = new URLSearchParams()
  if (params.keyword?.trim()) query.set('keyword', params.keyword.trim())
  if (params.limit) query.set('limit', String(params.limit))
  const suffix = query.toString()
  return request(`/admin/decoration/campuses${suffix ? `?${suffix}` : ''}`)
}

export async function getReceiptTemplates(): Promise<ReceiptTemplateOverview> {
  return request('/admin/decoration/receipt-templates')
}

export interface ReceiptSyncTarget {
  id: number
  name: string
}

export async function listReceiptSyncStores(
  params: { keyword?: string; limit?: number } = {},
): Promise<{ items: ReceiptSyncTarget[] }> {
  const query = new URLSearchParams()
  if (params.keyword?.trim()) query.set('keyword', params.keyword.trim())
  if (params.limit) query.set('limit', String(params.limit))
  const suffix = query.toString()
  return request(`/admin/decoration/receipt-templates/sync-stores${suffix ? `?${suffix}` : ''}`)
}

export async function listReceiptSyncDealers(
  params: { keyword?: string; limit?: number } = {},
): Promise<{ items: ReceiptSyncTarget[] }> {
  const query = new URLSearchParams()
  if (params.keyword?.trim()) query.set('keyword', params.keyword.trim())
  if (params.limit) query.set('limit', String(params.limit))
  const suffix = query.toString()
  return request(`/admin/decoration/receipt-templates/sync-dealers${suffix ? `?${suffix}` : ''}`)
}

export async function createReceiptTemplate(input: ReceiptTemplateInput): Promise<{ template: ReceiptTemplate; overview: ReceiptTemplateOverview }> {
  return request('/admin/decoration/receipt-templates', { method: 'POST', body: JSON.stringify(input) })
}

export async function updateReceiptTemplate(id: string, input: ReceiptTemplateInput): Promise<{ template: ReceiptTemplate; overview: ReceiptTemplateOverview }> {
  return request(`/admin/decoration/receipt-templates/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}

export async function duplicateReceiptTemplate(id: string): Promise<{ template: ReceiptTemplate; overview: ReceiptTemplateOverview }> {
  return request(`/admin/decoration/receipt-templates/${encodeURIComponent(id)}/duplicate`, { method: 'POST', body: JSON.stringify({}) })
}

export async function toggleReceiptTemplate(id: string): Promise<{ template: ReceiptTemplate; overview: ReceiptTemplateOverview }> {
  return request(`/admin/decoration/receipt-templates/${encodeURIComponent(id)}/toggle`, { method: 'POST', body: JSON.stringify({}) })
}

export async function deleteReceiptTemplate(id: string): Promise<{ id: string }> {
  return request(`/admin/decoration/receipt-templates/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export async function saveReceiptTemplateBindings(
  bindings: ReceiptTemplateOverview['bindings'],
): Promise<ReceiptTemplateOverview> {
  return request('/admin/decoration/receipt-templates/bindings', { method: 'PUT', body: JSON.stringify({ bindings }) })
}

export async function previewReceiptTemplate(
  blocks: ReceiptBlock[],
  paperWidth: 58 | 80,
): Promise<{ content: string; preview: string }> {
  return request('/admin/decoration/receipt-templates/preview', {
    method: 'POST',
    body: JSON.stringify({ blocks, paper_width: paperWidth }),
  })
}

export async function getSmsServiceSettings(): Promise<SmsServiceSettings> {
  return request('/admin/sms/settings')
}

export async function saveSmsServiceSettings(input: SmsServiceSettingsInput): Promise<SmsServiceSettings> {
  return request('/admin/sms/settings', {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export async function sendSmsServiceTest(phone: string): Promise<SmsServiceTestResult> {
  return request('/admin/sms/settings/test', {
    method: 'POST',
    body: JSON.stringify({ phone }),
  })
}

export interface YunlabaSettings {
  enabled: boolean
  express_external_enabled?: boolean
  store_external_enabled?: boolean
  source: string
  app_id: string
  app_secret: SecureValueState
  base_url: string
  timeout_seconds: number
  retry_limit: number
  ready: boolean
  authorize_url: string
  callback_url: string
}

export function getYunlabaSettings(): Promise<YunlabaSettings> {
  return request('/admin/yunlaba/settings')
}

export function saveYunlabaSettings(input: Record<string, unknown>): Promise<YunlabaSettings> {
  return request('/admin/yunlaba/settings', { method: 'PUT', body: JSON.stringify(input) })
}

/** AI 视觉模型（素材包图片自动分类）后台热更新配置；密钥只回显掩码。 */
export interface AiVisionSettings {
  enabled: boolean
  base_url: string
  model: string
  timeout_seconds: number
  api_key: { configured: boolean; masked: string | null; source: 'backend' | 'env' | 'none' }
  ready: boolean
  last_test_status: string | null
  last_test_message: string | null
  last_tested_at: string | null
}

export function getAiVisionSettings(): Promise<AiVisionSettings> {
  return request('/admin/ai/vision/settings')
}

export function saveAiVisionSettings(input: Record<string, unknown>): Promise<AiVisionSettings> {
  return request('/admin/ai/vision/settings', { method: 'PUT', body: JSON.stringify(input) })
}

export function testAiVisionSettings(): Promise<{ ok: boolean; message: string; tested_at: string }> {
  return request('/admin/ai/vision/settings/test', { method: 'POST', body: JSON.stringify({}) })
}

/** 阿里云盘个人账号授权（非官方接口的中转下载方案），token 加密存储、只回显掩码。 */
export interface MaterialAiUsageItem {
  job_id: string
  job_name: string
  job_status: string | null
  image_count: number | null
  calls: number
  prompt_tokens: number
  completion_tokens: number
  total_tokens: number
  cost_yuan: number
  avg_latency_ms: number
  last_at: string | null
}

export interface MaterialAiUsage {
  totals: { calls: number; prompt_tokens: number; completion_tokens: number; total_tokens: number; cost_yuan: number }
  items: MaterialAiUsageItem[]
}

/** AI 视觉 token 用量，按素材分析任务聚合。 */
export function getMaterialAiUsage(): Promise<MaterialAiUsage> {
  return request('/admin/task-material-analysis/usage')
}

export interface NetdiskAccount {
  connected: boolean
  nickname: string | null
  user_id: string | null
  drive_id: string | null
  access_token_preview: string | null
  expires_at: string | null
  expired: boolean
  seconds_remaining: number
  needs_reauth: boolean
  can_refresh: boolean
}

export function getNetdiskAccount(): Promise<NetdiskAccount> {
  return request('/admin/netdisk/alipan')
}

export function connectNetdiskAccount(input: Record<string, unknown>): Promise<NetdiskAccount> {
  return request('/admin/netdisk/alipan/connect', { method: 'POST', body: JSON.stringify(input) })
}

export function disconnectNetdiskAccount(reason: string): Promise<NetdiskAccount> {
  return request('/admin/netdisk/alipan/disconnect', { method: 'POST', body: JSON.stringify({ reason }) })
}

export interface NetdiskAuthorizeLink {
  authorize_url: string
  state: string
  redirect_uri: string
  expires_in: number
}

export function getNetdiskAuthorizeUrl(): Promise<NetdiskAuthorizeLink> {
  return request('/admin/netdisk/alipan/authorize-url')
}

export function exchangeNetdiskCode(input: { state: string; code: string; reason: string }): Promise<NetdiskAccount> {
  return request('/admin/netdisk/alipan/exchange', { method: 'POST', body: JSON.stringify(input) })
}

export interface YunlabaDeliveryChannels {
  yunlaba_enabled: boolean
  express_external_enabled: boolean
  store_external_enabled: boolean
}

export function getYunlabaDeliveryChannels(): Promise<YunlabaDeliveryChannels> {
  return request('/admin/yunlaba/delivery-channels')
}

export function saveYunlabaDeliveryChannels(input: { express_external_enabled?: boolean; store_external_enabled?: boolean; reason?: string }): Promise<YunlabaDeliveryChannels> {
  return request('/admin/yunlaba/delivery-channels', { method: 'PUT', body: JSON.stringify(input) })
}

export type YunlabaMappingKind = 'store' | 'campus'
export type YunlabaMappingStatus = 'pending' | 'active' | 'revoked'
export type YunlabaDeliveryStatus =
  | 'pending'
  | 'awaiting_confirmation'
  | 'accepted'
  | 'arrived'
  | 'picked_up'
  | 'delivering'
  | 'delivered'
  | 'cancelled'
  | 'exception'
  | 'refunded'
  | 'timeout'
export type YunlabaBusinessType = 'express_pickup' | 'store_order'
export type YunlabaPushStatus = 'pending' | 'processing' | 'retrying' | 'succeeded' | 'failed'
export type YunlabaPushAction = 'create' | 'urge' | 'cancel'
export type YunlabaPayload = Record<string, unknown>

export interface YunlabaPagination {
  page: number
  page_size: number
  total: number
  last_page: number
}

export interface YunlabaList<T> {
  items: T[]
  pagination: YunlabaPagination
}

export interface YunlabaStoreMapping {
  id: string
  kind: YunlabaMappingKind
  store_id: string | null
  campus_id: string | null
  store_name: string | null
  campus_name: string | null
  source: string
  uuid: string | null
  external_shop_id: string | null
  status: YunlabaMappingStatus
  authorized_by: string | null
  authorized_at: string | null
  authorization: YunlabaPayload | null
  last_sync: { ok: boolean; at: string; error: string | null } | null
  created_at: string | null
  updated_at: string | null
}

export interface YunlabaMappingFilters {
  status?: YunlabaMappingStatus
  kind?: YunlabaMappingKind
  keyword?: string
  page?: number
  page_size?: number
}

export interface YunlabaDeliveryItem {
  id?: string
  name: string
  sku_name?: string | null
  quantity: number
  amount?: number
}

export interface YunlabaPushRecord {
  id: number
  action: YunlabaPushAction
  status: YunlabaPushStatus
  attempts: number
  next_retry_at: string | null
  last_error: string | null
  dispatched_at: string | null
  succeeded_at: string | null
  created_at: string | null
}

export interface YunlabaPushRecordDetail extends YunlabaPushRecord {
  idempotency_key: string
  payload: YunlabaPayload
  response: YunlabaPayload
}

export interface YunlabaCallbackLog {
  id: number
  event_hash: string
  signature_valid: boolean
  payload: YunlabaPayload
  result: string
  message: string | null
  created_at: string | null
}

export interface YunlabaDelivery {
  id: string
  business_type: YunlabaBusinessType
  status: YunlabaDeliveryStatus
  external_order_no: string | null
  order_no: string | null
  store: { id: string; name: string } | null
  campus: { id: string; name: string } | null
  mapping: { id: string; status: YunlabaMappingStatus; external_shop_id: string | null } | null
  items: YunlabaDeliveryItem[]
  receiver: { name: string | null; phone: string | null; address: string | null }
  rider: { name: string | null; phone: string | null; latitude: string | null; longitude: string | null }
  last_event_at: string | null
  latest_push: YunlabaPushRecord | null
  created_at: string | null
  updated_at: string | null
}

export interface YunlabaDeliveryDetail extends YunlabaDelivery {
  push_records: YunlabaPushRecordDetail[]
  callback_logs: YunlabaCallbackLog[]
}

export interface YunlabaDeliveryFilters {
  status?: YunlabaDeliveryStatus
  push_status?: YunlabaPushStatus
  business_type?: YunlabaBusinessType
  keyword?: string
  page?: number
  page_size?: number
}

export function listYunlabaMappings(filters: YunlabaMappingFilters = {}): Promise<YunlabaList<YunlabaStoreMapping>> {
  const query = new URLSearchParams()
  if (filters.status) query.set('status', filters.status)
  if (filters.kind) query.set('kind', filters.kind)
  if (filters.keyword?.trim()) query.set('keyword', filters.keyword.trim())
  if (filters.page) query.set('page', String(filters.page))
  if (filters.page_size) query.set('page_size', String(filters.page_size))
  const suffix = query.size ? `?${query.toString()}` : ''
  return request(`/admin/yunlaba/mappings${suffix}`)
}

export function getYunlabaMapping(publicId: string): Promise<YunlabaStoreMapping> {
  return request(`/admin/yunlaba/mappings/${encodeURIComponent(publicId)}`)
}

export function listYunlabaDeliveries(filters: YunlabaDeliveryFilters = {}): Promise<YunlabaList<YunlabaDelivery>> {
  const query = new URLSearchParams()
  if (filters.status) query.set('status', filters.status)
  if (filters.push_status) query.set('push_status', filters.push_status)
  if (filters.business_type) query.set('business_type', filters.business_type)
  if (filters.keyword?.trim()) query.set('keyword', filters.keyword.trim())
  if (filters.page) query.set('page', String(filters.page))
  if (filters.page_size) query.set('page_size', String(filters.page_size))
  const suffix = query.size ? `?${query.toString()}` : ''
  return request(`/admin/yunlaba/deliveries${suffix}`)
}

export function getYunlabaDelivery(publicId: string): Promise<YunlabaDeliveryDetail> {
  return request(`/admin/yunlaba/deliveries/${encodeURIComponent(publicId)}`)
}

export function pushYunlabaDelivery(publicId: string, reason: string): Promise<{ delivery: YunlabaDelivery; push_record: YunlabaPushRecord }> {
  return request(`/admin/yunlaba/deliveries/${encodeURIComponent(publicId)}/push`, {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export function recreateYunlabaDelivery(publicId: string, reason: string): Promise<{ delivery: YunlabaDelivery; push_record: YunlabaPushRecord }> {
  return request(`/admin/yunlaba/deliveries/${encodeURIComponent(publicId)}/recreate-push`, {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export function batchPushYunlabaDeliveries(deliveryIds: string[], reason: string): Promise<{
  items: Array<{ id: string; ok: boolean; message: string; push_record?: YunlabaPushRecord }>
  succeeded: number
  failed: number
}> {
  return request('/admin/yunlaba/deliveries/batch-push', {
    method: 'POST',
    body: JSON.stringify({ delivery_ids: deliveryIds, reason }),
  })
}

export function retryYunlabaPushRecord(numericId: number, reason: string): Promise<YunlabaPushRecordDetail> {
  return request(`/admin/yunlaba/push-records/${numericId}/retry`, {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export function cancelYunlabaDelivery(publicId: string, reason: string): Promise<{ delivery: YunlabaDelivery; push_record: YunlabaPushRecord }> {
  return request(`/admin/yunlaba/deliveries/${encodeURIComponent(publicId)}/cancel`, {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export function urgeYunlabaDelivery(publicId: string, reason: string): Promise<{ delivery: YunlabaDelivery; push_record: YunlabaPushRecord }> {
  return request(`/admin/yunlaba/deliveries/${encodeURIComponent(publicId)}/urge`, {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export function completeYunlabaDelivery(publicId: string, reason: string): Promise<YunlabaDeliveryDetail> {
  return request(`/admin/yunlaba/deliveries/${encodeURIComponent(publicId)}/complete`, {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export function replayYunlabaCallback(publicId: string, reason: string): Promise<{
  delivery: YunlabaDeliveryDetail
  callback: { accepted: boolean; result: string; message: string; http_status: number }
}> {
  return request(`/admin/yunlaba/deliveries/${encodeURIComponent(publicId)}/replay-callback`, {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export function authorizeYunlabaCampus(input: { campus_id: string; uuid: string; reason: string }): Promise<YunlabaStoreMapping> {
  return request('/admin/yunlaba/mappings/campus-authorize', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export function revokeYunlabaMapping(publicId: string, reason: string): Promise<YunlabaStoreMapping> {
  return request(`/admin/yunlaba/mappings/${encodeURIComponent(publicId)}/revoke`, {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export function updateYunlabaMappingExternalShopId(publicId: string, externalShopId: string, reason: string): Promise<YunlabaStoreMapping> {
  return request(`/admin/yunlaba/mappings/${encodeURIComponent(publicId)}/external-shop-id`, {
    method: 'POST',
    body: JSON.stringify({ external_shop_id: externalShopId, reason }),
  })
}

export function getWechatSettings(): Promise<WechatSettingsBundle> {
  return request('/admin/wechat/settings')
}

export function saveWechatAppSettings(provider: 'mini' | 'official_account', input: Record<string, unknown>): Promise<WechatAppSettings> {
  return request(`/admin/wechat/settings/${provider}`, { method: 'PUT', body: JSON.stringify(input) })
}

export function testWechatAppSettings(provider: 'mini' | 'official_account'): Promise<{ accepted: boolean; tested_at: string; message: string }> {
  return request(`/admin/wechat/settings/${provider}/test`, { method: 'POST', body: JSON.stringify({}) })
}

export function uploadWechatVerificationFile(file: File): Promise<WechatVerificationFile> {
  const body = new FormData()
  body.append('file', file)
  return request('/admin/wechat/verification-files', { method: 'POST', body })
}

export function deleteWechatVerificationFile(filename: string): Promise<void> {
  return request(`/admin/wechat/verification-files/${encodeURIComponent(filename)}`, { method: 'DELETE' })
}

export interface WechatOfficialAccountMenu {
  configured: boolean
  button: Array<Record<string, unknown>>
  default_button: Array<Record<string, unknown>>
}

export function getWechatOfficialAccountMenu(): Promise<WechatOfficialAccountMenu> {
  return request('/admin/wechat/official-account/menu')
}

export function publishWechatOfficialAccountMenu(reason: string): Promise<WechatOfficialAccountMenu> {
  return request('/admin/wechat/official-account/menu', { method: 'POST', body: JSON.stringify({ reason }) })
}

export function getWechatPaymentSettings(): Promise<WechatPaymentSettings> {
  return request('/admin/wechat-payment/settings')
}

export function saveWechatPaymentSettings(input: Record<string, unknown>): Promise<WechatPaymentSettings> {
  return request('/admin/wechat-payment/settings', { method: 'PUT', body: JSON.stringify(input) })
}

export function saveWechatPaymentCredentials(input: { reason: string; apiKey?: string; apiV3Key?: string; privateKey?: File; merchantCertificate?: File; platformCertificate?: File; clear?: string[] }): Promise<WechatPaymentSettings> {
  const body = new FormData()
  body.append('reason', input.reason)
  if (input.apiKey) body.append('api_key', input.apiKey)
  if (input.apiV3Key) body.append('api_v3_key', input.apiV3Key)
  if (input.privateKey) body.append('merchant_private_key', input.privateKey)
  if (input.merchantCertificate) body.append('merchant_certificate', input.merchantCertificate)
  if (input.platformCertificate) body.append('platform_certificate', input.platformCertificate)
  for (const field of input.clear ?? []) body.append(`clear_${field}`, '1')
  return request('/admin/wechat-payment/credentials', { method: 'POST', body })
}

export function testWechatPaymentSettings(): Promise<{ accepted: boolean; tested_at: string; message: string }> {
  return request('/admin/wechat-payment/settings/test', { method: 'POST', body: JSON.stringify({}) })
}

export function getIdentityVerificationSettings(): Promise<IdentityVerificationSettings> {
  return request('/admin/identity-verification/settings')
}

export function saveIdentityVerificationSettings(input: Record<string, unknown>): Promise<IdentityVerificationSettings> {
  return request('/admin/identity-verification/settings', { method: 'PUT', body: JSON.stringify(input) })
}

export type RevealableSecretProvider =
  | 'wechat_pay'
  | 'wechat_mini'
  | 'wechat_official_account'
  | 'sms_aliyun'
  | 'identity_aliyun'
  | 'media_cos'
  | 'agent_cos'
  | 'content_security_aliyun'
  | 'yunlaba'
  | 'xp_robot'
  | 'ai_vision'

export interface RevealedSecretField {
  value: string | null
  source: 'backend' | 'env' | 'configuration' | 'none'
}

export interface RevealedSecrets {
  provider: RevealableSecretProvider
  fields: Record<string, RevealedSecretField>
}

/**
 * 读取已保存的密钥明文，仅超级管理员可用，每次调用都会写入审计日志。
 * 用于把线上参数复制到本地 .env 测试，普通设置接口仍只返回掩码。
 */
export function revealSettingsSecrets(input: {
  provider: RevealableSecretProvider
  storage_provider?: string
  agent?: string
}): Promise<RevealedSecrets> {
  return request('/admin/settings/secrets/reveal', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export async function listManagedAdmins(): Promise<{ items: ManagedAdmin[] }> {
  return request('/admin/admin-users')
}

export async function listAdminRoles(): Promise<{ items: AdminRole[] }> {
  return request('/admin/roles')
}

export async function listAdminPermissions(): Promise<{ items: AdminPermission[] }> {
  return request('/admin/permissions')
}

export async function createAdminRole(input: { code: string; name: string; description?: string; scope?: 'global' | 'campus'; permission_codes: string[]; reason: string }): Promise<AdminRole> {
  return request('/admin/roles', { method: 'POST', body: JSON.stringify(input) })
}

export async function updateAdminRole(code: string, input: { name: string; description?: string; scope?: 'global' | 'campus' | 'region'; permission_codes: string[]; reason: string }): Promise<AdminRole> {
  return request(`/admin/roles/${encodeURIComponent(code)}`, { method: 'PUT', body: JSON.stringify(input) })
}

export async function createManagedAdmin(input: { account: string; display_name: string; email?: string; password: string; role_codes: string[]; campus_ids?: string[] }): Promise<AdminProfile> {
  return request('/admin/admin-users', { method: 'POST', body: JSON.stringify(input) })
}

export async function updateManagedAdminRoles(id: string, roleCodes: string[], reason: string, campusIds?: string[]): Promise<AdminProfile> {
  return request(`/admin/admin-users/${id}/roles`, { method: 'PUT', body: JSON.stringify({ role_codes: roleCodes, reason, ...(campusIds ? { campus_ids: campusIds } : {}) }) })
}

export async function listCampusOptions(params: { keyword?: string; limit?: number } = {}): Promise<{ items: Array<{ id: string; code: string; name: string }> }> {
  const query = new URLSearchParams()
  if (params.keyword?.trim()) query.set('keyword', params.keyword.trim())
  if (params.limit) query.set('limit', String(params.limit))
  const suffix = query.toString()
  return request(`/admin/campus-options${suffix ? `?${suffix}` : ''}`)
}

export async function updateManagedAdminStatus(id: string, status: 'active' | 'disabled', reason: string): Promise<AdminProfile> {
  return request(`/admin/admin-users/${id}/status`, { method: 'PUT', body: JSON.stringify({ status, reason }) })
}

export async function revokeManagedAdminSessions(id: string, reason: string): Promise<{ revoked_count: number }> {
  return request(`/admin/admin-users/${id}/revoke-sessions`, { method: 'POST', body: JSON.stringify({ reason }) })
}

export async function resetManagedAdminMfa(id: string, reason: string): Promise<{ requires_mfa: boolean }> {
  return request(`/admin/admin-users/${id}/reset-mfa`, { method: 'POST', body: JSON.stringify({ reason }) })
}

export async function resetManagedAdminPassword(id: string, password: string, reason: string): Promise<{ password_reset: boolean }> {
  return request(`/admin/admin-users/${id}/password`, { method: 'PUT', body: JSON.stringify({ password, reason }) })
}

export async function enrollCurrentAdminMfa(): Promise<{ secret: string; otpauth_uri: string }> {
  return request('/admin/mfa/totp/enroll', { method: 'POST', body: JSON.stringify({}) })
}

export async function confirmCurrentAdminMfa(code: string): Promise<{ recovery_codes: string[] }> {
  return request('/admin/mfa/totp/confirm', { method: 'POST', body: JSON.stringify({ code }) })
}

export async function verifyAdminRecent(password: string, mfaCode?: string): Promise<{ verified_at: string }> {
  return request('/admin/auth/verify', { method: 'POST', body: JSON.stringify({ password, mfa_code: mfaCode }) })
}

export async function changeAdminPassword(input: {
  current_password: string
  new_password: string
  new_password_confirmation: string
  mfa_code?: string
}): Promise<void> {
  return request('/admin/auth/password', { method: 'PUT', body: JSON.stringify(input) })
}

export async function listPrivacyRequests(filters: { status?: string; request_type?: string } = {}): Promise<{ items: PrivacyRequestItem[] }> {
  const query = new URLSearchParams()
  if (filters.status) query.set('status', filters.status)
  if (filters.request_type) query.set('request_type', filters.request_type)
  const suffix = query.size ? `?${query.toString()}` : ''
  return request(`/admin/privacy-requests${suffix}`)
}
export async function listManagedLegalDocuments(): Promise<{ items: ManagedLegalDocument[] }> { return request('/admin/legal-documents') }
export async function createManagedLegalDocument(input: Record<string, unknown>): Promise<ManagedLegalDocument> {
  return request('/admin/legal-documents', { method: 'POST', body: JSON.stringify(input) })
}
export async function updateManagedLegalDocument(id: string, input: Record<string, unknown>): Promise<ManagedLegalDocument> {
  return request(`/admin/legal-documents/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}
export async function publishManagedLegalDocument(id: string, reason: string): Promise<ManagedLegalDocument> {
  return request(`/admin/legal-documents/${id}/publish`, { method: 'POST', body: JSON.stringify({ confirm_legal_review: true, reason }) })
}

export async function resolvePrivacyRequest(
  id: string,
  decision: 'completed' | 'partially_completed' | 'rejected',
  resolutionNote: string,
): Promise<PrivacyRequestItem> {
  return request(`/admin/privacy-requests/${id}/resolve`, {
    method: 'POST',
    body: JSON.stringify({ decision, resolution_note: resolutionNote, confirm_identity_verified: true }),
  })
}

export async function getProductionReadiness(): Promise<ProductionReadiness> {
  return request('/admin/production-readiness')
}

export async function listRewardBudgetPools(): Promise<{ items: RewardBudgetPool[] }> {
  return request('/admin/reward-budget-pools')
}

export async function listRewardCouponTemplates(): Promise<{ items: ManagedCouponTemplate[] }> {
  return request('/admin/reward-coupon-templates')
}

export async function createRewardBudgetPool(input: { name: string; asset_type: 'points' | 'wallet_cash' | 'coupon'; coupon_template_id?: string; total_amount: number; reason: string }): Promise<RewardBudgetPool> {
  return request('/admin/reward-budget-pools', {
    method: 'POST', headers: { 'Idempotency-Key': `admin-pool-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input),
  })
}

export async function listCouponTemplates(): Promise<{ items: ManagedCouponTemplate[] }> {
  return request('/admin/coupon-templates')
}

export async function createCouponTemplate(input: Omit<ManagedCouponTemplate, 'id' | 'issued_quantity' | 'remaining_quantity' | 'status' | 'version' | 'created_at'>): Promise<ManagedCouponTemplate> {
  return request('/admin/coupon-templates', {
    method: 'POST', headers: { 'Idempotency-Key': `admin-coupon-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input),
  })
}

export async function createCouponTemplateVersion(id: string, input: Omit<ManagedCouponTemplate, 'id' | 'issued_quantity' | 'remaining_quantity' | 'status' | 'version' | 'created_at'> & { reason: string }): Promise<ManagedCouponTemplate> {
  return request(`/admin/coupon-templates/${id}/versions`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-coupon-version-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input),
  })
}

export async function changeCouponTemplateStatus(id: string, action: 'enable' | 'disable', version: number, reason: string): Promise<ManagedCouponTemplate> {
  return request(`/admin/coupon-templates/${id}/status`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-coupon-status-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ action, version, reason }),
  })
}

export async function listManagedTasks(): Promise<{ items: ManagedTask[] }> {
  return request('/admin/tasks')
}

export async function getTaskPublicDataCollector(): Promise<TaskPublicDataCollectorState> {
  return request('/admin/task-public-data-collector')
}

export async function updateTaskPublicDataCollector(mode: 'server' | 'local_agent', reason: string): Promise<TaskPublicDataCollectorState> {
  return request('/admin/task-public-data-collector', {
    method: 'PUT',
    body: JSON.stringify({ mode, reason }),
  })
}

export async function listTaskPublishApprovals(): Promise<{ items: ManagedTask[] }> {
  return request('/admin/tasks/publish-approvals')
}

export async function createManagedTask(input: Record<string, unknown>): Promise<ManagedTask> {
  return request('/admin/tasks', {
    method: 'POST', headers: { 'Idempotency-Key': `admin-task-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input),
  })
}

export async function updateManagedTask(id: string, input: Record<string, unknown>, version: number): Promise<ManagedTask> {
  return request(`/admin/tasks/${id}`, {
    method: 'PUT',
    body: JSON.stringify({ ...input, version }),
  })
}

export async function listManagedTaskVersions(id: string): Promise<ManagedTaskVersionSummary[]> {
  return request(`/admin/tasks/${id}/versions`)
}

export async function rollbackManagedTaskVersion(id: string, versionNo: number, currentVersion: number, reason: string): Promise<ManagedTask> {
  return request(`/admin/tasks/${id}/versions/${versionNo}/rollback`, {
    method: 'POST',
    headers: { 'Idempotency-Key': `admin-task-rollback-${Date.now()}-${crypto.randomUUID()}` },
    body: JSON.stringify({ current_version: currentVersion, reason }),
  })
}

export async function publishManagedTask(id: string, reason: string): Promise<ManagedTask> {
  return request(`/admin/tasks/${id}/status`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-task-publish-${Date.now()}-${crypto.randomUUID()}` },
    body: JSON.stringify({ action: 'publish', reason }),
  })
}

export async function transitionManagedTask(id: string, action: 'pause' | 'resume' | 'close' | 'archive', reason: string, existingClaimPolicy?: 'continue' | 'terminate_without_compensation' | 'terminate_with_compensation'): Promise<ManagedTask> {
  return request(`/admin/tasks/${id}/status`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-task-${action}-${Date.now()}-${crypto.randomUUID()}` },
    body: JSON.stringify({ action, reason, existing_claim_policy: existingClaimPolicy ?? null }),
  })
}

export async function reviewManagedTaskPublish(id: string, decision: 'approve' | 'reject', note: string): Promise<ManagedTask> {
  return request(`/admin/tasks/${id}/publish-approval`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-task-review-${Date.now()}-${crypto.randomUUID()}` },
    body: JSON.stringify({ decision, note }),
  })
}

export interface ManagedTalentPublisherApplication {
  id: string
  status: 'pending' | 'approved' | 'rejected'
  applicant_type: 'individual' | 'mcn'
  applicant_type_label: string
  organization_name: string | null
  organization_code: string | null
  contact_name: string | null
  contact_phone: string | null
  application_reason: string | null
  review_note: string | null
  deposit_exempt: boolean
  user: { id: string | null; nickname: string | null }
  reviewed_by: string | null
  reviewed_at: string | null
  submitted_at: string | null
}

export async function listTalentPublisherApplications(status = ''): Promise<{ items: ManagedTalentPublisherApplication[]; pagination: { page: number; page_size: number; total: number } }> {
  const query = status ? `?status=${encodeURIComponent(status)}` : ''
  return request(`/admin/talent-publisher-applications${query}`)
}

export async function reviewTalentPublisherApplication(id: string, decision: 'approve' | 'reject', note?: string | null): Promise<ManagedTalentPublisherApplication> {
  return request(`/admin/talent-publisher-applications/${id}/review`, {
    method: 'POST', body: JSON.stringify({ decision, note: note ?? null }),
  })
}

export async function updateTalentPublisherDepositExemption(id: string, exempt: boolean, reason: string): Promise<ManagedTalentPublisherApplication> {
  return request(`/admin/talent-publisher-applications/${encodeURIComponent(id)}/deposit-exemption`, {
    method: 'PUT', body: JSON.stringify({ exempt, reason }),
  })
}

export async function listTaskSubmissions(status = 'submitted', talentOnly?: boolean): Promise<{ items: ManagedTaskSubmission[] }> {
  const params = new URLSearchParams(status ? { status } : {})
  if (talentOnly !== undefined) params.set('talent_only', talentOnly ? '1' : '0')
  return request(`/admin/task-submissions?${params.toString()}`)
}

export async function startTaskSubmissionReview(id: string): Promise<ManagedTaskSubmission> {
  return request(`/admin/task-submissions/${id}/start-review`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-submission-start-review-${Date.now()}-${crypto.randomUUID()}` },
  })
}

export async function listTaskReviewReasons(): Promise<{ items: TaskReviewReason[]; reviewers: Array<{ id: string; account: string; display_name: string }> }> {
  return request('/admin/task-review-reasons')
}

export async function releaseTaskSubmissionReview(id: string, reason: string): Promise<ManagedTaskSubmission> {
  return request(`/admin/task-submissions/${id}/release-review`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-submission-release-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ reason }),
  })
}

export async function transferTaskSubmissionReview(id: string, targetAdminId: string, reason: string): Promise<ManagedTaskSubmission> {
  return request(`/admin/task-submissions/${id}/transfer-review`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-submission-transfer-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ target_admin_id: targetAdminId, reason }),
  })
}

export async function listTaskRewardDeliveries(status: 'pending' | 'failed' | 'delivered' = 'failed'): Promise<{ items: ManagedTaskRewardDelivery[] }> {
  return request(`/admin/task-reward-deliveries?status=${encodeURIComponent(status)}`)
}

export async function retryTaskRewardDelivery(id: string, reason: string): Promise<{ id: string; status: string; attempt_count: number }> {
  return request(`/admin/task-reward-deliveries/${id}/retry`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-task-reward-retry-${Date.now()}-${crypto.randomUUID()}` },
    body: JSON.stringify({ reason }),
  })
}

export async function downloadTaskSubmissionFile(submissionId: string, fileId: string): Promise<Blob> {
  return requestBlob(`/admin/task-submissions/${encodeURIComponent(submissionId)}/files/${encodeURIComponent(fileId)}`)
}

export interface TaskOrderExportField { key: string; label: string; type: 'text' | 'file' }
export interface TaskOrderExportOptions {
  system_fields: TaskOrderExportField[]
  submission_fields: TaskOrderExportField[]
  default_fields: string[]
  file_ttl_days: number
}

export async function getTaskOrderExportOptions(taskId: string): Promise<TaskOrderExportOptions> {
  return request(`/admin/tasks/${encodeURIComponent(taskId)}/orders/export-options`)
}

export async function downloadTaskOrders(taskId: string, fields?: string[]): Promise<Blob> {
  const query = fields && fields.length ? `?fields=${encodeURIComponent(fields.join(','))}` : ''
  return requestBlob(`/admin/tasks/${encodeURIComponent(taskId)}/orders/export${query}`)
}

/** 导出「账号 ↔ 素材组 ↔ 提交」对照表；不传任务时导出全部领取记录。 */
export async function downloadTaskClaimMaterials(taskId?: string): Promise<Blob> {
  const query = taskId ? `?task_id=${encodeURIComponent(taskId)}` : ''
  return requestBlob(`/admin/task-claims/export${query}`)
}

export async function reviewTaskSubmission(id: string, decision: 'approve' | 'reject', reasonCode: string | null, note: string, stepResults: Array<{ step_id: string; decision: 'approve' | 'reject'; reason_code?: string | null; note?: string | null }> = [], measurements: { play_count?: number | null; view_count?: number | null } = {}): Promise<ManagedTaskSubmission> {
  return request(`/admin/task-submissions/${id}/review`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-submission-review-${Date.now()}-${crypto.randomUUID()}` },
    body: JSON.stringify({ decision, reason_code: reasonCode, note, step_results: stepResults, ...measurements }),
  })
}

export async function listTaskDataBatches(): Promise<{ items: TaskDataBatch[] }> { return request('/admin/task-data-batches') }
export async function getTaskDataBatch(id: string): Promise<TaskDataBatch> { return request(`/admin/task-data-batches/${encodeURIComponent(id)}`) }
export async function importTaskDataBatch(input: { name: string; file: File; field_mapping: Record<string, string> }): Promise<TaskDataBatch> {
  const body = new FormData()
  body.append('name', input.name)
  body.append('file', input.file)
  body.append('field_mapping', JSON.stringify(input.field_mapping))
  return request('/admin/task-data-batches', { method: 'POST', body })
}
export async function downloadTaskDataBatch(id: string): Promise<Blob> { return requestBlob(`/admin/task-data-batches/${encodeURIComponent(id)}/export`) }

export async function listTaskMaterialBatches(): Promise<{ items: TaskMaterialBatch[] }> { return request('/admin/task-material-batches') }
export async function getTaskMaterialBatch(id: string): Promise<TaskMaterialBatch> { return request(`/admin/task-material-batches/${encodeURIComponent(id)}`) }
export async function createTaskMaterialBatch(input: { name: string; slot_definitions: TaskMaterialSlot[]; release_policy?: string }): Promise<TaskMaterialBatch> {
  return request('/admin/task-material-batches', { method: 'POST', body: JSON.stringify(input) })
}
export async function uploadTaskMaterialSets(id: string, files: Record<string, File[]>): Promise<TaskMaterialBatch> {
  const body = new FormData()
  Object.entries(files).forEach(([slotKey, list]) => { list.forEach((file) => body.append(`files[${slotKey}][]`, file)) })
  return request(`/admin/task-material-batches/${encodeURIComponent(id)}/sets`, { method: 'POST', body })
}
export async function replaceTaskMaterialAsset(id: string, setId: string, slotKey: string, file: File): Promise<TaskMaterialBatch> {
  const body = new FormData()
  body.append('file', file)
  return request(`/admin/task-material-batches/${encodeURIComponent(id)}/sets/${encodeURIComponent(setId)}/slots/${encodeURIComponent(slotKey)}`, { method: 'POST', body })
}
export async function deleteTaskMaterialSet(id: string, setId: string): Promise<TaskMaterialBatch> {
  return request(`/admin/task-material-batches/${encodeURIComponent(id)}/sets/${encodeURIComponent(setId)}`, { method: 'DELETE' })
}
export async function downloadTaskMaterialBatch(id: string): Promise<Blob> { return requestBlob(`/admin/task-material-batches/${encodeURIComponent(id)}/export`) }

export interface TaskMaterialAnalysisImage {
  id: string
  name: string
  url: string | null
  label: string | null
  confidence: number | null
  reason: string | null
  status: 'pending' | 'classified' | 'ignored' | 'duplicate'
}
export interface TaskMaterialAnalysisSlot {
  key: string
  label: string
  count: number
  average_confidence: number | null
  surplus: number
  image_ids: string[]
}
export interface TaskMaterialAnalysisJob {
  id: string
  name: string
  source_type: 'upload' | 'zip' | 'netdisk'
  source_url: string | null
  status: 'ready' | 'analyzed' | 'applied' | 'failed'
  total_images: number
  analyzed_images: number
  progress_percent: number
  error_message: string | null
  release_policy: string
  batch_id: string | null
  batch_name: string | null
  created_at: string | null
  suggested_slots: TaskMaterialAnalysisSlot[]
  required_sets: number
  unclassified_count: number
  ignored_count: number
  images?: TaskMaterialAnalysisImage[] | null
}

export async function listTaskMaterialAnalysisJobs(): Promise<{ items: TaskMaterialAnalysisJob[] }> { return request('/admin/task-material-analysis') }
export async function getTaskMaterialAnalysisJob(id: string): Promise<TaskMaterialAnalysisJob> { return request(`/admin/task-material-analysis/${encodeURIComponent(id)}`) }
export async function createTaskMaterialAnalysis(input: { mode: 'upload' | 'zip' | 'netdisk'; name: string; files?: File[]; file?: File; source_url?: string; extract_code?: string }): Promise<{ job: TaskMaterialAnalysisJob; duplicates: number; skipped: number }> {
  const body = new FormData()
  body.append('mode', input.mode)
  body.append('name', input.name)
  if (input.mode === 'upload') (input.files ?? []).forEach((file) => body.append('files[]', file))
  if (input.mode === 'zip' && input.file) body.append('file', input.file)
  if (input.mode === 'netdisk') {
    body.append('source_url', input.source_url ?? '')
    if (input.extract_code) body.append('extract_code', input.extract_code)
  }
  return request('/admin/task-material-analysis', { method: 'POST', body })
}
export async function classifyTaskMaterialAnalysis(id: string): Promise<TaskMaterialAnalysisJob> { return request(`/admin/task-material-analysis/${encodeURIComponent(id)}/classify`, { method: 'POST', body: JSON.stringify({}) }) }
export async function updateTaskMaterialAnalysisImage(jobId: string, imageId: string, label: string | null): Promise<TaskMaterialAnalysisJob> {
  return request(`/admin/task-material-analysis/${encodeURIComponent(jobId)}/images/${encodeURIComponent(imageId)}`, { method: 'PATCH', body: JSON.stringify({ label }) })
}
export async function applyTaskMaterialAnalysis(id: string, input: { name: string; release_policy: string; slots: Array<{ label: string; source_label: string }> }): Promise<{ job: TaskMaterialAnalysisJob; batch: TaskMaterialBatch }> {
  return request(`/admin/task-material-analysis/${encodeURIComponent(id)}/apply`, { method: 'POST', body: JSON.stringify(input) })
}

export async function listTaskAppeals(): Promise<{ items: ManagedTaskAppeal[] }> { return request('/admin/task-appeals?status=submitted') }
export async function reviewTaskAppeal(id: string, decision: 'approve' | 'reject', reason: string): Promise<ManagedTaskAppeal> {
  return request(`/admin/task-appeals/${id}/review`, { method: 'POST', headers: { 'Idempotency-Key': `admin-appeal-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ decision, reason }) })
}
export async function listTaskRiskCases(): Promise<{ items: ManagedTaskRiskCase[] }> { return request('/admin/task-risk-cases?status=open') }
export async function reviewTaskRiskCase(id: string, decision: 'clear' | 'request_more_information' | 'confirm_violation', actions: string[], reason: string): Promise<ManagedTaskRiskCase> {
  return request(`/admin/task-risk-cases/${id}/review`, { method: 'POST', headers: { 'Idempotency-Key': `admin-risk-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ decision, actions, reason }) })
}

export async function listManagedTaskClaims(filters: { task_id?: string; status?: string; keyword?: string; page?: number; page_size?: number } = {}): Promise<{ items: ManagedTaskClaim[]; pagination: { page: number; page_size: number; total: number; last_page: number } }> {
  const params = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => { if (value !== undefined && value !== '') params.set(key, String(value)) })
  const search = params.toString()
  return request(`/admin/task-claims${search ? `?${search}` : ''}`)
}

export async function cancelManagedTaskClaim(id: string, reason: string): Promise<ManagedTaskClaim> {
  return request(`/admin/task-claims/${encodeURIComponent(id)}/cancel`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-task-claim-cancel-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ reason }),
  })
}

export async function listTaskBlacklist(status: 'active' | 'revoked' | 'all' = 'active'): Promise<{ items: ManagedTaskBlacklist[] }> {
  return request(`/admin/task-blacklist?status=${encodeURIComponent(status)}`)
}

export async function searchTaskBlacklistUsers(keyword: string): Promise<{ items: TaskBlacklistUserCandidate[] }> {
  return request(`/admin/task-blacklist/users?keyword=${encodeURIComponent(keyword)}`)
}

export async function addTaskBlacklist(input: { user_id: string; reason: string; ends_at?: string | null }): Promise<ManagedTaskBlacklist> {
  return request('/admin/task-blacklist', { method: 'POST', body: JSON.stringify(input) })
}

export async function revokeTaskBlacklist(id: string, reason: string): Promise<ManagedTaskBlacklist> {
  return request(`/admin/task-blacklist/${encodeURIComponent(id)}/revoke`, { method: 'POST', body: JSON.stringify({ reason }) })
}

export async function listTaskCategoryQualifications(): Promise<TaskCategoryQualificationOverview> {
  return request('/admin/task-categories/qualifications')
}

export async function listTaskCategoryQualificationOptions(keyword = ''): Promise<TaskCategoryQualificationOptions> {
  const search = keyword.trim() ? `?keyword=${encodeURIComponent(keyword.trim())}` : ''
  return request(`/admin/task-categories/qualification-options${search}`)
}

export async function saveTaskCategoryQualification(category: string, input: { course_id: string; paper_id: string; validity_days?: number | null }): Promise<TaskCategoryQualificationItem> {
  return request(`/admin/task-categories/${encodeURIComponent(category)}/qualification`, { method: 'PUT', body: JSON.stringify(input) })
}

export async function removeTaskCategoryQualification(category: string): Promise<null> {
  return request(`/admin/task-categories/${encodeURIComponent(category)}/qualification`, { method: 'DELETE' })
}

export async function getAdminUserAssets(userId: string): Promise<UserAssetSummary> {
  return request(`/admin/users/${encodeURIComponent(userId)}/assets`)
}

export async function listAssetAdjustments(status = 'pending'): Promise<{ items: AssetAdjustment[] }> {
  return request(`/admin/asset-adjustments?status=${encodeURIComponent(status)}`)
}

export async function createAssetAdjustment(userId: string, input: Record<string, unknown>): Promise<AssetAdjustment> {
  return request(`/admin/users/${encodeURIComponent(userId)}/asset-adjustments`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-asset-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input),
  })
}

export async function reviewAssetAdjustment(id: string, decision: 'approve' | 'reject', note: string): Promise<AssetAdjustment> {
  return request(`/admin/asset-adjustments/${id}/review`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-asset-review-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ decision, note }),
  })
}

export async function listWalletWithdrawals(status = 'reviewing'): Promise<{ items: WalletWithdrawal[] }> {
  return request(`/admin/wallet-withdrawals?status=${encodeURIComponent(status)}`)
}

export async function reviewWalletWithdrawal(id: string, decision: 'approve' | 'reject', note: string): Promise<WalletWithdrawal> {
  return request(`/admin/wallet-withdrawals/${id}/review`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-withdrawal-review-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ decision, note }),
  })
}

export async function recordManualWithdrawalResult(id: string, decision: 'paid' | 'failed', payload: { reference?: string; note?: string }): Promise<WalletWithdrawal> {
  return request(`/admin/wallet-withdrawals/${id}/manual-result`, {
    method: 'POST', headers: { 'Idempotency-Key': `admin-withdrawal-manual-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ decision, ...payload }),
  })
}

export async function listReconciliationRuns(): Promise<{ items: ReconciliationRun[] }> { return request('/admin/reconciliation-runs') }
export async function importReconciliationRun(businessDate: string, rows: Array<{ payment_no: string; provider_trade_no?: string; cash_amount: number; state: string }>): Promise<ReconciliationRun> {
  return request('/admin/reconciliation-runs', { method: 'POST', headers: { 'Idempotency-Key': `reconciliation-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ business_date: businessDate, rows }) })
}
export async function resolveReconciliationEntry(id: string, action: 'confirmed_channel_truth' | 'confirmed_local_truth' | 'ignored_with_reason', reason: string): Promise<ReconciliationEntry> {
  return request(`/admin/reconciliation-entries/${id}/resolve`, { method: 'POST', headers: { 'Idempotency-Key': `reconciliation-resolve-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ action, reason }) })
}

export async function listManagedProducts(): Promise<{ items: ManagedProduct[] }> { return request('/admin/products') }
export async function getManagedProduct(id: string): Promise<ManagedProduct> { return request(`/admin/products/${encodeURIComponent(id)}`) }
export async function createManagedProduct(input: ManagedProductInput): Promise<ManagedProduct> {
  return request('/admin/products', { method: 'POST', headers: { 'Idempotency-Key': `admin-product-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input) })
}
export async function updateManagedProduct(id: string, input: ManagedProductInput & { version: number }): Promise<ManagedProduct> {
  return request(`/admin/products/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}
export async function updateManagedProductDistribution(id: string, input: { distribution_l1_bps: number; distribution_l2_bps: number; version: number }): Promise<ManagedProduct> {
  return request(`/admin/products/${id}/distribution`, { method: 'PATCH', body: JSON.stringify(input) })
}
export async function listAdminDistributionCommissions(filters: {
  level?: 1 | 2
  status?: AdminDistributionCommissionStatus
  product_type?: AdminDistributionProductType
  order_no?: string
  beneficiary?: string
  campus_id?: string
  unrecovered?: boolean
  page?: number
  page_size?: number
} = {}): Promise<AdminDistributionCommissionList> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/distribution/commissions${query.size ? `?${query.toString()}` : ''}`)
}
export async function getAdminDistributionCommission(id: string): Promise<AdminDistributionCommissionDetail> {
  return request(`/admin/distribution/commissions/${encodeURIComponent(id)}`)
}
export type AdminDistributionDistributorStatus = 'active' | 'disabled' | 'expired'
export interface AdminDistributionDistributor {
  id: string
  level_code: string
  status: AdminDistributionDistributorStatus
  invite_code: string
  parent_user_id: string | null
  approved_at: string | null
  expires_at: string | null
  total_commission_amount: number
  total_order_count: number
  user?: { id: string | null; nickname: string | null }
}
export interface AdminDistributionDistributorDetail extends AdminDistributionDistributor {
  level_progress: AdminDistributionLevelProgress
  downline: AdminDistributionDistributor[]
}
export type AdminDistributionApplicationStatus = 'pending' | 'approved' | 'rejected'
export interface AdminDistributionApplication {
  id: string
  status: AdminDistributionApplicationStatus
  real_name: string
  contact_phone: string
  invite_code: string | null
  message: string | null
  review_remark: string | null
  reviewed_at: string | null
  created_at: string | null
  user?: { id: string | null; nickname: string | null }
}
export interface AdminDistributionLevel {
  code: string
  name: string
  coefficient: number
  min_commission_amount: number
  min_order_count: number
  sort_order: number
  status: 'active' | 'disabled'
}
export interface AdminDistributionLevelProgress {
  level_code: string
  total_commission_amount: number
  total_order_count: number
  next_level: AdminDistributionLevel | null
  levels: AdminDistributionLevel[]
}
export interface AdminDistributionSettingsPayload {
  values: Record<string, unknown>
  defaults: Record<string, unknown>
}
export async function listAdminDistributionDistributors(filters: {
  status?: AdminDistributionDistributorStatus
  level_code?: string
  keyword?: string
  campus_id?: string
  page?: number
  page_size?: number
} = {}): Promise<{ items: AdminDistributionDistributor[]; pagination: { page: number; page_size: number; total: number; last_page: number } }> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/distribution/distributors${query.size ? `?${query.toString()}` : ''}`)
}
export async function getAdminDistributionDistributor(id: string): Promise<AdminDistributionDistributorDetail> {
  return request(`/admin/distribution/distributors/${encodeURIComponent(id)}`)
}
export async function updateAdminDistributionDistributor(id: string, input: {
  status?: 'active' | 'disabled'
  level_code?: string
  parent_user_id?: string | null
  reason: string
}): Promise<AdminDistributionDistributor> {
  return request(`/admin/distribution/distributors/${encodeURIComponent(id)}`, { method: 'PATCH', body: JSON.stringify(input) })
}
export async function listAdminDistributionApplications(filters: {
  status?: AdminDistributionApplicationStatus
  keyword?: string
  campus_id?: string
  page?: number
  page_size?: number
} = {}): Promise<{ items: AdminDistributionApplication[]; pagination: { page: number; page_size: number; total: number; last_page: number } }> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/distribution/applications${query.size ? `?${query.toString()}` : ''}`)
}
export async function reviewAdminDistributionApplication(id: string, input: {
  decision: 'approve' | 'reject'
  remark?: string
  reason: string
}): Promise<{ application: { id: string; status: AdminDistributionApplicationStatus } }> {
  return request(`/admin/distribution/applications/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify(input) })
}
export async function listAdminDistributionLevels(): Promise<{ items: AdminDistributionLevel[] }> {
  return request('/admin/distribution/levels')
}
export async function createAdminDistributionLevel(input: Partial<AdminDistributionLevel>): Promise<{ level: AdminDistributionLevel }> {
  return request('/admin/distribution/levels', { method: 'POST', body: JSON.stringify(input) })
}
export async function updateAdminDistributionLevel(code: string, input: Partial<AdminDistributionLevel>): Promise<{ level: AdminDistributionLevel }> {
  return request(`/admin/distribution/levels/${encodeURIComponent(code)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export async function getAdminDistributionSettings(): Promise<AdminDistributionSettingsPayload> {
  return request('/admin/distribution/settings')
}
export async function saveAdminDistributionSettings(input: Record<string, unknown> & { reason: string }): Promise<AdminDistributionSettingsPayload> {
  return request('/admin/distribution/settings', { method: 'PUT', body: JSON.stringify(input) })
}
export async function uploadMediaFile(file: File): Promise<MediaAsset> {
  const body = new FormData()
  body.append('file', file)
  return request('/admin/media/assets/upload', { method: 'POST', body })
}
export async function importMediaUrl(url: string): Promise<MediaAsset> {
  return request('/admin/media/assets/import-url', { method: 'POST', body: JSON.stringify({ url }) })
}
export async function listMediaStorageProviders(): Promise<{ items: MediaStorageProvider[] }> { return request('/admin/media/storage/providers') }
export async function configureMediaStorageProvider(provider: string, input: Record<string, unknown>): Promise<MediaStorageProvider[]> {
  return request(`/admin/media/storage/providers/${provider}`, { method: 'PUT', body: JSON.stringify(input) })
}
export async function testMediaStorageProvider(provider: string): Promise<{ ok: boolean; message: string }> {
  return request(`/admin/media/storage/providers/${provider}/test`, { method: 'POST', body: JSON.stringify({}) })
}
export async function activateMediaStorageProvider(provider: string): Promise<{ items: MediaStorageProvider[] }> {
  return request(`/admin/media/storage/providers/${provider}/activate`, { method: 'POST', body: JSON.stringify({}) })
}
export async function listMediaStorageMigrations(): Promise<{ items: MediaStorageMigration[] }> { return request('/admin/media/storage/migrations') }
export async function startMediaStorageMigration(targetProvider: string, deleteSource: boolean): Promise<MediaStorageMigration> {
  return request('/admin/media/storage/migrations', { method: 'POST', body: JSON.stringify({ target_provider: targetProvider, delete_source: deleteSource }) })
}
export async function retryMediaStorageMigration(id: string): Promise<MediaStorageMigration> {
  return request(`/admin/media/storage/migrations/${id}/retry`, { method: 'POST', body: JSON.stringify({}) })
}
export async function listMediaStorageMigrationLogs(id: string, page = 1, pageSize = 30): Promise<{ items: MediaStorageMigrationLog[]; pagination: { page: number; page_size: number; total: number } }> {
  return request(`/admin/media/storage/migrations/${id}/logs?page=${page}&page_size=${pageSize}`)
}
export async function changeManagedProductStatus(id: string, action: 'publish' | 'off_shelf', reason: string): Promise<ManagedProduct> {
  return request(`/admin/products/${id}/status`, { method: 'POST', headers: { 'Idempotency-Key': `admin-product-status-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ action, reason }) })
}
export async function listShippingTemplates(): Promise<{ items: ManagedShippingTemplate[] }> { return request('/admin/shipping-templates') }
export async function createShippingTemplate(input: ManagedShippingTemplateInput): Promise<ManagedShippingTemplate> {
  return request('/admin/shipping-templates', { method: 'POST', headers: { 'Idempotency-Key': `admin-shipping-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input) })
}
export async function updateShippingTemplate(id: string, input: ManagedShippingTemplateInput & { version: number }): Promise<ManagedShippingTemplate> {
  return request(`/admin/shipping-templates/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}
export async function listInventories(): Promise<{ items: ManagedInventory[] }> { return request('/admin/inventories') }
export async function adjustInventory(skuId: string, input: { action: 'increase' | 'decrease' | 'set'; quantity: number; version: number; reason: string }): Promise<ManagedInventory> {
  return request(`/admin/inventories/${skuId}/adjustments`, { method: 'POST', headers: { 'Idempotency-Key': `admin-inventory-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input) })
}
export async function listManagedRefunds(): Promise<{ items: ManagedRefund[] }> { return request('/admin/refunds') }
export async function listManagedExchanges(): Promise<{ items: ManagedExchange[] }> { return request('/admin/exchanges') }
export async function listManagedAfterSaleReasons(): Promise<{ items: ManagedAfterSaleReason[] }> { return request('/admin/after-sale-reasons') }
export async function reviewManagedRefund(id: string, input: { decision: 'approve' | 'reject'; note: string; responsibility_party?: string; return_shipping_payer?: string; return_method?: string }): Promise<ManagedRefund> { return request(`/admin/refunds/${id}/review`, { method: 'POST', body: JSON.stringify(input) }) }
export async function receiveManagedReturn(id: string, note: string): Promise<ManagedRefund> { return request(`/admin/refunds/${id}/receive-return`, { method: 'POST', body: JSON.stringify({ note }) }) }
export async function reviewManagedExchange(id: string, input: { decision: 'approve' | 'reject'; reason: string; responsibility_party?: string; return_shipping_payer?: string; replacement_shipping_payer?: string; return_method?: string }): Promise<ManagedExchange> { return request(`/admin/exchanges/${id}/review`, { method: 'POST', body: JSON.stringify(input) }) }
export async function receiveManagedExchangeReturn(id: string, note: string): Promise<ManagedExchange> { return request(`/admin/exchanges/${id}/receive-return`, { method: 'POST', body: JSON.stringify({ note }) }) }
export async function fulfillManagedExchange(id: string, input: { fulfillment_type: 'logistics' | 'no_logistics'; carrier_code?: string; tracking_no?: string; no_logistics_note?: string }): Promise<ManagedExchange> { return request(`/admin/exchanges/${id}/replacement-fulfillment`, { method: 'POST', headers: { 'Idempotency-Key': `exchange-fulfillment-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input) }) }
export async function listReturnShippingCompensations(): Promise<{ items: ReturnShippingCompensation[] }> { return request('/admin/return-shipping-compensations') }
export async function reviewReturnShippingCompensation(id: string, input: { decision: 'approve' | 'reject'; approved_amount?: number; note: string }): Promise<ReturnShippingCompensation> { return request(`/admin/return-shipping-compensations/${id}/review`, { method: 'POST', headers: { 'Idempotency-Key': `shipping-compensation-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input) }) }
export async function downloadReturnShippingProof(id: string): Promise<Blob> { return requestBlob(`/admin/return-shipping-compensations/${id}/proof`) }
export async function updateManagedAfterSaleReason(reason: ManagedAfterSaleReason): Promise<ManagedAfterSaleReason> { return request(`/admin/after-sale-reasons/${reason.id}`, { method: 'PUT', body: JSON.stringify(reason) }) }
export async function listManagedOrders(filters: { keyword?: string; status?: string; tab?: ManagedOrderTab; fulfillment_type?: string; page?: number; page_size?: number } = {}): Promise<{ items: ManagedOrder[]; pagination: { page: number; page_size: number; total: number; last_page: number }; summary?: ManagedOrderSummary }> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key === 'keyword' ? 'search' : key, String(value))
  })
  return request(`/admin/orders${query.size ? `?${query.toString()}` : ''}`)
}
export async function getManagedOrder(id: string): Promise<ManagedOrder> { return request(`/admin/orders/${id}`) }
export async function cancelManagedOrder(id: string, reason: string): Promise<ManagedOrder> {
  return request(`/admin/orders/${id}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) })
}
export async function createManagedFulfillment(orderId: string, input: {
  method: 'logistics' | 'no_logistics' | 'virtual_delivery'
  carrier_code?: string
  carrier_name?: string
  tracking_no?: string
  no_logistics_reason?: string
  virtual_delivery?: Record<string, unknown>
  items: Array<{ order_item_id: string; quantity: number }>
}): Promise<ManagedOrderFulfillment> {
  return request(`/admin/orders/${orderId}/fulfillments`, {
    method: 'POST',
    headers: { 'Idempotency-Key': `admin-fulfillment-${Date.now()}-${crypto.randomUUID()}` },
    body: JSON.stringify(input),
  })
}
export async function listAdminAuditLogs(filters: { keyword?: string; action?: string; subject_type?: string; subject_id?: string; actor_id?: string; started_at?: string; ended_at?: string; page?: number; page_size?: number } = {}): Promise<{ items: AdminAuditLog[]; pagination: { page: number; page_size: number; total: number; last_page: number }; scope: 'all' | 'own' }> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/audit-logs${query.size ? `?${query.toString()}` : ''}`)
}
function communityAdminQuery(filters: object): string {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return query.size ? `?${query.toString()}` : ''
}
export async function listCommunityPosts(filters: ManagedCommunityPostFilters = {}): Promise<ManagedCommunityList<ManagedCommunityPost>> {
  return request(`/admin/community/posts${communityAdminQuery(filters)}`)
}
export async function listCommunityComments(filters: ManagedCommunityCommentFilters = {}): Promise<ManagedCommunityList<ManagedCommunityComment>> {
  return request(`/admin/community/comments${communityAdminQuery(filters)}`)
}
export async function listPendingCommunityPosts(): Promise<ManagedCommunityList<ManagedCommunityPost>> {
  return listCommunityPosts({ audit_status: 'pending_review', page_size: 50 })
}
export async function listPendingCommunityComments(): Promise<ManagedCommunityList<ManagedCommunityComment>> {
  return listCommunityComments({ audit_status: 'pending_review', page_size: 50 })
}
export async function reviewCommunityPost(id: string, decision: CommunityReviewDecision, note: string, reasonCode: CommunityModerationReasonCode = 'other'): Promise<ManagedCommunityPost> {
  return request(`/admin/community/posts/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify({ decision, reason_code: decision === 'reject' ? reasonCode : undefined, note }) })
}
export async function forwardCommunityPost(id: string): Promise<CommunityPostForwardResult> {
  return request(`/admin/community/posts/${encodeURIComponent(id)}/forward`, { method: 'POST' })
}
export async function forwardManagedTask(id: string): Promise<CommunityPostForwardResult> {
  return request(`/admin/tasks/${encodeURIComponent(id)}/forward`, { method: 'POST' })
}
export async function reviewCommunityComment(id: string, decision: CommunityReviewDecision, note: string, reasonCode: CommunityModerationReasonCode = 'other'): Promise<ManagedCommunityComment> {
  return request(`/admin/community/comments/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify({ decision, reason_code: decision === 'reject' ? reasonCode : undefined, note }) })
}
export async function batchReviewCommunityPosts(input: CommunityBatchReviewInput): Promise<{ items: CommunityBatchReviewResult[] }> {
  return request('/admin/community/posts/batch-review', { method: 'POST', body: JSON.stringify({ ids: input.ids, decision: input.decision, reason_code: input.decision === 'reject' ? input.reasonCode ?? 'other' : undefined, note: input.note }) })
}
export async function batchReviewCommunityComments(input: CommunityBatchReviewInput): Promise<{ items: CommunityBatchReviewResult[] }> {
  return request('/admin/community/comments/batch-review', { method: 'POST', body: JSON.stringify({ ids: input.ids, decision: input.decision, reason_code: input.decision === 'reject' ? input.reasonCode ?? 'other' : undefined, note: input.note }) })
}
export async function searchCommunityPostAuthors(keyword = ''): Promise<{ items: CommunityPostAuthorOption[] }> {
  return request(`/admin/community/post-authors${communityAdminQuery({ keyword })}`)
}
export async function createCommunityPostAsAdmin(input: CommunityPostAdminCreateInput): Promise<ManagedCommunityPost> {
  return request('/admin/community/posts', {
    method: 'POST',
    body: JSON.stringify({
      author_id: input.authorId,
      title: input.title,
      content: input.content,
      category_code: input.categoryCode,
      location_name: input.locationName || undefined,
      admin_note: input.adminNote || undefined,
    }),
  })
}
export async function getCommunityContentSecuritySettings(): Promise<CommunityContentSecuritySettings> {
  return request('/admin/community/content-security/settings')
}
export async function saveCommunityContentSecuritySettings(input: CommunityContentSecuritySettingsInput): Promise<CommunityContentSecuritySettings> {
  return request('/admin/community/content-security/settings', { method: 'PUT', body: JSON.stringify(input) })
}
export async function testCommunityContentSecuritySettings(reason: string): Promise<CommunityContentSecuritySettings> {
  return request('/admin/community/content-security/settings/test', { method: 'POST', body: JSON.stringify({ reason }) })
}
export async function listCommunityContentSecurityRecords(filters: CommunityContentSecurityRecordFilters = {}): Promise<CommunityContentSecurityRecordList> {
  return request(`/admin/community/content-security/records${communityAdminQuery(filters)}`)
}
export async function listCommunityReports(): Promise<{ items: ManagedContentReport[] }> { return request('/admin/community/reports') }
export async function listCommunityAppeals(): Promise<{ items: ManagedContentAppeal[] }> { return request('/admin/community/appeals') }
export async function moderateCommunityContent(type: 'post' | 'comment', id: string, decision: 'warning' | 'hide' | 'delete', restrictions: string[] = [], reasonCode: CommunityModerationReasonCode = 'other', note = '依据举报材料执行社区治理处置。'): Promise<{ id: string }> { return request(`/admin/community/${type}/${encodeURIComponent(id)}/moderate`, { method: 'POST', headers: { 'Idempotency-Key': `moderation-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ decision, reason_code: reasonCode, note, restrictions, restriction_days: restrictions.length ? 7 : undefined }) }) }
export async function reviewCommunityAppeal(id: string, decision: 'approve' | 'reject'): Promise<ManagedContentAppeal> { return request(`/admin/community/appeals/${id}/review`, { method: 'POST', body: JSON.stringify({ decision, note: decision === 'approve' ? '复核确认原处置有误，恢复内容、奖励与限制。' : '复核维持原处置。' }) }) }
export async function listCommunityActivities(status?: CommunityActivityStatus): Promise<{ items: ManagedCommunityActivity[] }> {
  const query = status ? `?${new URLSearchParams({ status }).toString()}` : ''
  return request(`/admin/community/activities${query}`)
}

export async function listWalletRecharges(status = 'pending_review'): Promise<{ items: WalletRecharge[] }> {
  return request(`/admin/wallet-recharges?status=${encodeURIComponent(status)}`)
}
export async function reviewWalletRecharge(id: string, decision: 'approve' | 'reject', note: string): Promise<WalletRecharge> {
  return request(`/admin/wallet-recharges/${id}/review`, { method: 'POST', body: JSON.stringify({ decision, note }) })
}
export async function downloadWalletRechargeProof(rechargeId: string, fileId: string): Promise<Blob> {
  return requestBlob(`/admin/wallet-recharges/${encodeURIComponent(rechargeId)}/proofs/${encodeURIComponent(fileId)}`)
}
export async function listWalletRechargeCards(status = ''): Promise<{ items: WalletRechargeCard[] }> {
  return request(`/admin/wallet-recharge-cards?status=${encodeURIComponent(status)}`)
}
export async function createWalletRechargeCards(input: { amount_cents: number; quantity: number; expires_at?: string }): Promise<{ cards: WalletRechargeCard[]; warning: string }> {
  return request('/admin/wallet-recharge-cards', { method: 'POST', body: JSON.stringify(input) })
}
export async function listManagedTaskTemplates(): Promise<{ items: ManagedTaskTemplate[] }> { return request('/admin/task-templates') }
export async function getManagedTaskTemplate(id: string): Promise<ManagedTaskTemplate> { return request(`/admin/task-templates/${id}`) }
export async function createManagedTaskTemplate(input: Record<string, unknown>): Promise<ManagedTaskTemplate> {
  return request('/admin/task-templates', { method: 'POST', headers: { 'Idempotency-Key': `task-template-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input) })
}
export async function copyManagedTaskTemplate(id: string, input: { code: string; name: string }): Promise<ManagedTaskTemplate> {
  return request(`/admin/task-templates/${id}/copy`, { method: 'POST', headers: { 'Idempotency-Key': `task-template-copy-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input) })
}
export async function changeManagedTaskTemplateStatus(id: string, input: { action: 'enable' | 'disable'; version: number; reason: string }): Promise<ManagedTaskTemplate> {
  return request(`/admin/task-templates/${id}/status`, { method: 'POST', body: JSON.stringify(input) })
}
export async function listManagedTaskTemplateVersions(id: string): Promise<ManagedTaskTemplateVersion[]> { return request(`/admin/task-templates/${id}/versions`) }
export async function createTaskFromManagedTemplate(id: string, overrides: Record<string, unknown>): Promise<ManagedTask> {
  return request(`/admin/task-templates/${id}/create-task`, { method: 'POST', headers: { 'Idempotency-Key': `task-from-template-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify({ overrides }) })
}
export async function reviewCommunityActivity(id: string, decision: 'approve' | 'reject', note: string, reasonCode?: string): Promise<ManagedCommunityActivity> {
  return request(`/admin/community/activities/${id}/review`, { method: 'POST', body: JSON.stringify({ decision, note, reason_code: reasonCode || undefined }) })
}
export async function closeCommunityActivity(id: string, reason: string): Promise<ManagedCommunityActivity> {
  return request(`/admin/community/activities/${id}/close`, { method: 'POST', body: JSON.stringify({ reason }) })
}
export async function removeCommunityActivityParticipant(activityId: string, participantId: number, reason: string): Promise<ManagedCommunityActivity> {
  return request(`/admin/community/activities/${activityId}/participants/${participantId}/remove`, { method: 'POST', body: JSON.stringify({ reason }) })
}
export async function getCommunityHomepageConfig(): Promise<CommunityHomepageConfig> { return request('/admin/community/config') }
export async function updateCommunityHomepageConfig(input: CommunityHomepageConfigInput): Promise<CommunityHomepageConfig> {
  return request('/admin/community/config', { method: 'PUT', body: JSON.stringify(input) })
}
export async function listCommunityTopics(params: { status?: string; campus_id?: number; keyword?: string; page?: number; page_size?: number } = {}): Promise<{ items: CommunityTopic[]; pagination: { page: number; page_size: number; total: number } }> {
  const query = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') query.set(key, String(value))
  })
  const suffix = query.toString()
  return request(`/admin/community/topics${suffix ? `?${suffix}` : ''}`)
}
export async function createCommunityTopic(input: CommunityTopicInput): Promise<{ topic: CommunityTopic }> {
  return request('/admin/community/topics', { method: 'POST', body: JSON.stringify(input) })
}
export async function updateCommunityTopic(id: string, input: CommunityTopicInput): Promise<{ topic: CommunityTopic }> {
  return request(`/admin/community/topics/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export async function deleteCommunityTopic(id: string): Promise<{ deleted: boolean }> {
  return request(`/admin/community/topics/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export type CommunityAdScene = 'post_pin' | 'community_ad'
export interface CommunityAdPackage {
  id: string
  scene: CommunityAdScene
  scene_label: string
  name: string
  days: number
  price_cents: number
  enabled: boolean
  sort_order: number
}
export interface CommunityAdPackageInput {
  scene: CommunityAdScene
  name: string
  days: number
  price_cents: number
  enabled: boolean
  sort_order: number
}
export interface CommunityPromotionPagination { page: number; page_size: number; total: number }
export type CommunityPostPinStatus = 'pending_review' | 'active' | 'rejected' | 'expired'
export interface CommunityPostPin {
  id: string
  post_id: string | null
  days: number
  amount_cents: number
  status: CommunityPostPinStatus
  payment_method: string | null
  starts_at: string | null
  ends_at: string | null
  created_at: string | null
}
export interface CommunityPostPinList { items: CommunityPostPin[]; pagination: CommunityPromotionPagination }
export type CommunityAdCampaignStatus = 'pending_review' | 'queued' | 'running' | 'finished' | 'rejected'
export interface CommunityAdCampaignSchool {
  id: string
  campus_id: number | string
  name: string
  city: string | null
  days: number
  status: string
}
export interface CommunityAdCampaign {
  id: string
  section: string
  section_label: string
  content: string
  images: string[]
  amount_cents: number
  status: CommunityAdCampaignStatus
  payment_method: string | null
  schools: CommunityAdCampaignSchool[]
  submitted_at: string | null
  created_at: string | null
}
export interface CommunityAdCampaignList { items: CommunityAdCampaign[]; pagination: CommunityPromotionPagination }

export async function listCommunityAdPackages(scene?: CommunityAdScene): Promise<{ items: CommunityAdPackage[] }> {
  return request(`/admin/community/ad-packages${scene ? `?${new URLSearchParams({ scene }).toString()}` : ''}`)
}
export async function createCommunityAdPackage(input: CommunityAdPackageInput): Promise<{ package: CommunityAdPackage }> {
  return request('/admin/community/ad-packages', { method: 'POST', body: JSON.stringify(input) })
}
export async function updateCommunityAdPackage(id: string, input: CommunityAdPackageInput): Promise<{ package: CommunityAdPackage }> {
  return request(`/admin/community/ad-packages/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export async function disableCommunityAdPackage(id: string): Promise<{ package: CommunityAdPackage }> {
  return request(`/admin/community/ad-packages/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
export async function listCommunityPostPins(filters: { status?: CommunityPostPinStatus; page?: number; page_size?: number } = {}): Promise<CommunityPostPinList> {
  return request(`/admin/community/post-pins${communityAdminQuery(filters)}`)
}
export async function reviewCommunityPostPin(id: string, decision: 'approve' | 'reject', note?: string): Promise<{ pin: CommunityPostPin }> {
  return request(`/admin/community/post-pins/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify({ decision, note: note || undefined }) })
}
export async function listCommunityAdCampaigns(filters: { status?: CommunityAdCampaignStatus; page?: number; page_size?: number } = {}): Promise<CommunityAdCampaignList> {
  return request(`/admin/community/ad-campaigns${communityAdminQuery(filters)}`)
}
export async function reviewCommunityAdCampaign(id: string, decision: 'approve' | 'reject', note?: string): Promise<{ campaign: CommunityAdCampaign }> {
  return request(`/admin/community/ad-campaigns/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify({ decision, note: note || undefined }) })
}
/** 审核工作台汇总：后端按权限裁剪，无权限的键不会出现。 */
export interface ReviewWorkbenchSummary {
  second_hand_pending?: number
  community_posts_pending?: number
  community_comments_pending?: number
  community_reports_pending?: number
  task_submissions_pending?: number
  identity_verifications_pending?: number
  materials_pending?: number
  material_reports_pending?: number
  refunds_pending?: number
  second_hand_refunds_pending?: number
  permissions: { community: boolean; task: boolean; identity: boolean; material: boolean; after_sale: boolean }
}
export async function getReviewWorkbenchSummary(): Promise<ReviewWorkbenchSummary> { return request('/admin/review-workbench/summary') }
export async function getOperationsDashboard(): Promise<OperationsMetrics> { return request('/admin/operations/dashboard') }
export async function getOperationsAnalytics(): Promise<OperationsAnalytics> { return request('/admin/operations/analytics') }
export async function getDataScreen(params: { campus_public_id?: string; days?: number; refresh?: boolean } = {}): Promise<DataScreenData> {
  const query = new URLSearchParams()
  if (params.campus_public_id) query.set('campus_public_id', params.campus_public_id)
  if (params.days) query.set('days', String(params.days))
  if (params.refresh) query.set('refresh', '1')
  const suffix = query.toString()
  return request(`/admin/operations/data-screen${suffix ? `?${suffix}` : ''}`)
}
export async function listOperationsCampusOptions(params: { keyword?: string; limit?: number } = {}): Promise<{ items: Array<{ id: string; code: string; name: string }> }> {
  const query = new URLSearchParams()
  if (params.keyword?.trim()) query.set('keyword', params.keyword.trim())
  if (params.limit) query.set('limit', String(params.limit))
  const suffix = query.toString()
  return request(`/admin/operations/campus-options${suffix ? `?${suffix}` : ''}`)
}
export async function listManagedSupportTickets(filters: { status?: string; category?: string } = {}): Promise<{ items: ManagedSupportTicket[] }> {
  const query = new URLSearchParams(Object.entries(filters).filter(([, value]) => Boolean(value)) as Array<[string, string]>)
  return request(`/admin/support-tickets${query.size ? `?${query.toString()}` : ''}`)
}
export async function replyManagedSupportTicket(id: string, content: string, status: 'processing' | 'waiting_user' | 'resolved' = 'waiting_user', notifyWechat = false): Promise<ManagedSupportTicket> {
  return request(`/admin/support-tickets/${id}/messages`, { method: 'POST', body: JSON.stringify({ content, status, notify_wechat: notifyWechat }) })
}
export async function updateManagedSupportTicket(id: string, input: { status?: ManagedSupportTicket['status']; priority?: ManagedSupportTicket['priority'] }): Promise<ManagedSupportTicket> {
  return request(`/admin/support-tickets/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}
export async function getUserCenterOverview(): Promise<UserCenterOverview> { return request('/admin/user-center/overview') }
export async function listManagedEndUsers(filters: { keyword?: string; status?: string; verification?: string; referral?: string; page?: number; page_size?: number } = {}): Promise<{ items: ManagedEndUser[]; summary: ManagedEndUserSummary; pagination: { page: number; page_size: number; total: number; last_page: number }; privacy: Record<string, boolean> }> {
  const query = new URLSearchParams(Object.entries(filters).filter(([, value]) => Boolean(value)) as Array<[string, string]>)
  const search = query.toString()
  return request(`/admin/user-center/users${search ? `?${search}` : ''}`)
}
export async function updateManagedEndUserTaskPublishingPermission(userId: string, granted: boolean, reason: string): Promise<ManagedTaskPublishingPermission> {
  return request(`/admin/user-center/users/${encodeURIComponent(userId)}/task-publishing-permission`, {
    method: 'PUT',
    body: JSON.stringify({ granted, reason }),
  })
}
export async function campusOptions(): Promise<{ items: UserCampusOption[] }> {
  return request('/admin/user-center/campus-options')
}
export async function userCampusHistory(userId: string): Promise<UserCampusHistory> {
  return request(`/admin/user-center/users/${encodeURIComponent(userId)}/campus-history`)
}
export async function forceUserCampus(userId: string, input: ForceUserCampusInput): Promise<{ campus: { id: string; name: string; isolation_mode: 'legacy' | 'strict' }; profile: UserCampusProfile }> {
  return request(`/admin/user-center/users/${encodeURIComponent(userId)}/campus`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}
export async function listManagedReferrals(filters: { keyword?: string; status?: string } = {}): Promise<{ items: ManagedReferral[]; pagination: { total: number } }> {
  const query = new URLSearchParams(Object.entries(filters).filter(([, value]) => Boolean(value)) as Array<[string, string]>)
  const search = query.toString()
  return request(`/admin/user-center/referrals${search ? `?${search}` : ''}`)
}
export async function listManagedReferralTeams(filters: { keyword?: string; status?: string; page?: number; page_size?: number } = {}): Promise<ManagedReferralTeamList> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/user-center/referral-teams${query.size ? `?${query.toString()}` : ''}`)
}
export async function getManagedReferralTeam(teamId: string, filters: { keyword?: string; status?: string; level?: number; effective?: boolean; page?: number; page_size?: number } = {}): Promise<ManagedReferralTeamDetail> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value))
  })
  return request(`/admin/user-center/referral-teams/${encodeURIComponent(teamId)}${query.size ? `?${query.toString()}` : ''}`)
}
export async function listManagedAccountVerifications(status = ''): Promise<{ items: ManagedAccountVerification[]; pagination: { total: number }; identity_policy: { collect_id_number: boolean; collect_id_images: boolean; note: string } }> {
  return request(`/admin/user-center/verifications${status ? `?status=${encodeURIComponent(status)}` : ''}`)
}
export async function getOperationsResilience(): Promise<RuntimeResilience> { return request('/admin/operations/resilience') }
export async function listUatRuns(): Promise<{ items: UatRun[] }> { return request('/admin/operations/uat-runs') }
export async function getReleaseControl(): Promise<{ feature_flags: ManagedFeatureFlag[]; releases: ManagedRelease[] }> { return request('/admin/operations/release-control') }
export async function updateFeatureFlag(code: string, input: Record<string, unknown>): Promise<ManagedFeatureFlag> { return request(`/admin/operations/feature-flags/${code}`, { method: 'PUT', body: JSON.stringify(input) }) }
export async function openAllFeaturesOnH5(reason: string): Promise<{ updated: number; created: number; total: number }> { return request('/admin/operations/feature-flags/open-h5', { method: 'POST', body: JSON.stringify({ reason }) }) }
export async function listNotificationTemplates(): Promise<{ items: ManagedNotificationTemplate[] }> { return request('/admin/notification-templates') }
export async function getNotificationTemplate(id: string): Promise<ManagedNotificationTemplate> { return request(`/admin/notification-templates/${encodeURIComponent(id)}`) }
export async function saveNotificationTemplate(input: Record<string, unknown>): Promise<ManagedNotificationTemplate> { return request('/admin/notification-templates', { method: 'POST', body: JSON.stringify(input) }) }
export interface NotificationWechatChannelStatus { configured: boolean; app_id: string | null; driver: string }
export type NotificationWechatChannelMap = Partial<Record<'wechat_mini' | 'wechat_oa', NotificationWechatChannelStatus>>
export async function listNotificationRules(): Promise<{ items: ManagedNotificationRule[]; wechat_channels?: NotificationWechatChannelMap }> { return request('/admin/notification-rules') }
export async function updateNotificationRule(sceneCode: string, input: Record<string, unknown>): Promise<ManagedNotificationRule> { return request(`/admin/notification-rules/${encodeURIComponent(sceneCode)}`, { method: 'PUT', body: JSON.stringify(input) }) }
export async function listNotificationCampaigns(): Promise<{ items: ManagedNotificationCampaign[] }> { return request('/admin/notification-campaigns') }
export async function createNotificationCampaign(input: Record<string, unknown>): Promise<ManagedNotificationCampaign> { return request('/admin/notification-campaigns', { method: 'POST', headers: { 'Idempotency-Key': `campaign-${Date.now()}-${crypto.randomUUID()}` }, body: JSON.stringify(input) }) }
export async function cancelNotificationCampaign(id: string, reason: string): Promise<ManagedNotificationCampaign> { return request(`/admin/notification-campaigns/${encodeURIComponent(id)}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) }) }
export interface NotificationDeliverySummary { today_total: number; today_sent: number; today_skipped: number; today_failed: number }
export async function listNotificationDeliveries(filters: { status?: string; channel?: string; keyword?: string; limit?: number } = {}): Promise<{ items: ManagedNotificationDelivery[]; summary?: NotificationDeliverySummary }> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/notification-deliveries${query.size ? `?${query.toString()}` : ''}`)
}
export async function retryNotificationDelivery(id: number, reason: string): Promise<ManagedNotificationDelivery> { return request(`/admin/notification-deliveries/${id}/retry`, { method: 'POST', body: JSON.stringify({ reason }) }) }
export async function listManagedCampuses(filters: {
  keyword?: string; province?: string; catalog_type?: string; education_level?: string; catalog_status?: string;
  status?: string; agent_coverage?: string; branding_status?: string; isolation_mode?: 'legacy' | 'strict'; page?: number; page_size?: number
} = {}): Promise<ManagedCampusList> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/campuses${query.size ? `?${query.toString()}` : ''}`)
}
export async function listManagedCampusAgents(filters: { keyword?: string; status?: string; assignment?: string; page?: number; page_size?: number } = {}): Promise<ManagedCampusAgentList> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/campus-agents${query.size ? `?${query.toString()}` : ''}`)
}
export async function listCampusAgentOptions(): Promise<{ items: CampusAgentOption[] }> { return request('/admin/campus-agent-options') }
type ManagedCampusWriteInput = Pick<ManagedCampus, 'code' | 'name' | 'emblem_asset_id' | 'emblem_url' | 'logo_asset_id' | 'logo_url' | 'province' | 'city' | 'district' | 'address' | 'latitude' | 'longitude' | 'status' | 'sort_order'> & { isolation_mode?: ManagedCampus['isolation_mode'] }

export async function createManagedCampus(input: ManagedCampusWriteInput): Promise<ManagedCampus> {
  return request('/admin/campuses', { method: 'POST', body: JSON.stringify(input) })
}
export async function updateManagedCampus(id: string, input: ManagedCampusWriteInput): Promise<ManagedCampus> {
  return request(`/admin/campuses/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export async function updateManagedCampusAgents(id: string, adminUserIds: string[], primaryAdminUserId?: string): Promise<ManagedCampus> {
  return request(`/admin/campuses/${encodeURIComponent(id)}/agents`, { method: 'PUT', body: JSON.stringify({ admin_user_ids: adminUserIds, primary_admin_user_id: primaryAdminUserId || null }) })
}

export interface CampusBackfillReport {
  batch: string
  dry_run: boolean
  generated_at: string
  only: string | null
  rollback_available: boolean
  users: { total_null?: number; inferred?: number; to_default?: number; error?: string } | null
  ugc: { posts_null: number; items_null: number; activities_null: number; backfilled: number; conflicts: number } | null
  tasks: { total_null: number; platform_wide: number; campus_backfill: number; to_draft: number } | null
  redundant: { second_hand_orders: number; chat_conversations: number } | null
  validation: { passed: boolean; failures: string[] }
}

export async function listCampusBackfillReports(): Promise<{ items: CampusBackfillReport[] }> {
  return request('/admin/campus-backfill/reports')
}

export async function getCampusBackfillReport(batch: string): Promise<CampusBackfillReport> {
  return request(`/admin/campus-backfill/reports/${encodeURIComponent(batch)}`)
}

// ===== 校区功能模块矩阵（全局开关 × 校区三态覆盖 × 阶段套餐）=====

export type CampusModuleOverrideStatus = 'inherit' | 'enabled' | 'disabled'
export type CampusModulePackageCode = 'basic' | 'standard' | 'full'

export interface CampusModuleMatrixRow {
  code: string
  name: string
  group: string
  parent: string | null
  status: CampusModuleOverrideStatus
  version: number
  global: { mode: string | null; enabled: boolean; rollout_percentage: number | null }
  effective: boolean
  updated_by_admin: { id: string; display_name: string } | null
  updated_at: string | null
}

export interface CampusModulePackageInfo {
  code: CampusModulePackageCode
  name: string
  description: string
  modules: string[]
}

export interface CampusModuleMatrix {
  campus: { id: string; name: string; status: 'active' | 'disabled' }
  groups: Record<string, string>
  modules: CampusModuleMatrixRow[]
  packages: CampusModulePackageInfo[]
}

export async function getCampusModuleMatrix(campusId: string): Promise<CampusModuleMatrix> {
  return request(`/admin/campuses/${encodeURIComponent(campusId)}/modules`)
}

export async function updateCampusModule(
  campusId: string,
  code: string,
  input: { status: CampusModuleOverrideStatus; expected_version: number; reason?: string },
): Promise<CampusModuleMatrix> {
  return request(`/admin/campuses/${encodeURIComponent(campusId)}/modules/${encodeURIComponent(code)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export async function applyCampusModulePackage(
  campusId: string,
  packageCode: CampusModulePackageCode,
  reason?: string,
): Promise<CampusModuleMatrix> {
  return request(`/admin/campuses/${encodeURIComponent(campusId)}/module-packages/${encodeURIComponent(packageCode)}`, {
    method: 'POST',
    body: JSON.stringify({ reason: reason ?? null }),
  })
}

export interface ManagedSecondHandItem {
  id: string
  title: string
  price: number
  condition: string
  condition_label: string
  description: string
  trade_type: string
  location: string
  status: string
  audit_status: string
  rejected_reason: string | null
  cover: string | null
  images: string[]
  view_count: number
  favorite_count: number
  seller: {
    id: string
    nickname: string
    avatar: string | null
    identity_verified?: boolean
    on_sale_count?: number
    sold_count?: number
    rating_average?: number | null
    rating_count?: number
  }
  category: { id: string; name: string } | null
  submitted_at?: string | null
  reviewed_at?: string | null
  reviewed_by_name?: string | null
  created_at: string
}

/** 实名认证人工审核记录（脱敏视图） */
export interface IdentityVerificationRecord {
  id: string
  status: 'pending' | 'verified' | 'failed' | 'provider_error'
  provider: string
  real_name_masked: string | null
  identity_number_masked: string | null
  failure_code: string | null
  submitted_at: string | null
  verified_at: string | null
  reviewed_at: string | null
  review_note: string | null
  reviewed_by_name: string | null
  user: { id: string; nickname: string; avatar: string | null; avatar_url: string | null }
}

export interface IdentityVerificationList {
  items: IdentityVerificationRecord[]
  pagination: { page: number; page_size: number; total: number; last_page?: number }
}

export async function listIdentityVerifications(filters: { status?: string; page?: number; page_size?: number } = {}): Promise<IdentityVerificationList> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/identity-verifications${query.size ? `?${query.toString()}` : ''}`)
}

export async function reviewIdentityVerification(id: string, input: { decision: 'approve' | 'reject'; note?: string }): Promise<IdentityVerificationRecord> {
  return request(`/admin/identity-verifications/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify(input) })
}

export interface ManagedSecondHandRefund {
  id: string
  order_id: string
  amount: number
  reason: string
  images: string[]
  status: string
  seller_note: string | null
  seller_responded_at: string | null
  admin_note: string | null
  arbitrated_at: string | null
  auto_approve_at: string | null
  buyer: { id: string; nickname: string; avatar: string | null }
  seller: { id: string; nickname: string; avatar: string | null }
  created_at: string
}

export interface SecondHandItemList {
  items: ManagedSecondHandItem[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
}

export interface SecondHandRefundList {
  items: ManagedSecondHandRefund[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
}

export async function listSecondHandItems(filters: { audit_status?: string; page?: number; page_size?: number } = {}): Promise<SecondHandItemList> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/second-hand/items${query.size ? `?${query.toString()}` : ''}`)
}
export async function reviewSecondHandItem(id: string, input: { decision: 'approve' | 'reject'; reason?: string }): Promise<ManagedSecondHandItem> {
  return request(`/admin/second-hand/items/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify(input) })
}
export async function listSecondHandRefunds(filters: { status?: string; page?: number; page_size?: number } = {}): Promise<SecondHandRefundList> {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return request(`/admin/second-hand/refunds${query.size ? `?${query.toString()}` : ''}`)
}
export async function arbitrateSecondHandRefund(id: string, input: { decision: 'approve' | 'reject'; note: string }): Promise<ManagedSecondHandRefund> {
  return request(`/admin/second-hand/refunds/${encodeURIComponent(id)}/arbitrate`, { method: 'POST', body: JSON.stringify(input) })
}

// ===== 地推运营 =====
export interface PushTeamItem {
  id: string
  name: string
  slogan: string | null
  intro: string | null
  level_code: string
  level_name: string
  status: 'recruiting' | 'active' | 'suspended' | 'closed'
  settlement_cycle: 'weekly' | 'monthly'
  review_hours: number
  member_limit: number
  member_count: number
  month_orders: number
  month_commission: string
  team_bonus_rate: number
  leader: { id: string; nickname: string } | null
  campus: { id: string; name: string } | null
}
export interface PushTeamList {
  items: PushTeamItem[]
  pagination: { page: number; page_size: number; total: number }
  summary: { total: number; recruiting: number; members: number; month_orders: number }
}
export interface PushTeamInput {
  campus_id?: number
  name?: string
  slogan?: string | null
  intro?: string | null
  leader_user_id?: string | null
  level_code?: string
  status?: string
  settlement_cycle?: string
  review_hours?: number
  member_limit?: number
}

export interface PushMemberItem {
  id: number
  user_id: string | null
  nickname: string
  team_name: string | null
  role: 'leader' | 'member'
  level_code: string
  status: 'active' | 'left'
  month_orders: number
  month_commission: string
  joined_at: string | null
}
export interface PushMemberList {
  items: PushMemberItem[]
  pagination: { page: number; page_size: number; total: number }
  summary: { active: number; leaders: number; month_orders: number }
}

export interface PushLevelItem {
  code: string
  name: string
  coefficient: number
  team_bonus_rate: number
  min_monthly_orders: number
  sort_order: number
  status: 'active' | 'inactive'
}

export interface PushTaskItem {
  id: string
  title: string
  description: string | null
  cover_text: string | null
  reward_amount: string
  quota: number
  claimed_count: number
  remaining: number | null
  per_user_limit: number
  starts_at: string | null
  ends_at: string | null
  status: 'draft' | 'published' | 'closed'
}
export interface PushTaskList {
  items: PushTaskItem[]
  pagination: { page: number; page_size: number; total: number }
}
export interface PushTaskInput {
  campus_id?: number
  title?: string
  description?: string | null
  cover_text?: string | null
  reward_amount?: number
  quota?: number
  per_user_limit?: number
  starts_at?: string | null
  ends_at?: string | null
  status?: string
}

export interface PushApplicationItem {
  id: string
  type: 'join' | 'leader'
  status: 'pending' | 'approved' | 'rejected'
  team_name: string | null
  message: string | null
  review_note: string | null
  created_at: string | null
  reviewed_at: string | null
  user: { id: string; nickname: string } | null
  team: { id: string; name: string } | null
}
export interface PushApplicationList {
  items: PushApplicationItem[]
  pagination: { page: number; page_size: number; total: number }
  summary: { pending: number; leader_pending: number }
}

export interface PushSubmissionItem {
  id: string
  status: 'pending' | 'approved' | 'rejected'
  images: string[]
  remark: string | null
  contact_name: string | null
  contact_phone: string | null
  reject_reason: string | null
  level_code: string
  commission: string
  team_bonus: string
  settled: boolean
  created_at: string | null
  reviewed_at: string | null
  task: PushTaskItem | null
  user: { id: string; nickname: string } | null
}
export interface PushSubmissionList {
  items: PushSubmissionItem[]
  pagination: { page: number; page_size: number; total: number }
  summary: { pending: number; approved: number; rejected: number }
}

export interface PushSettlementMember {
  id: string
  batch_no: string
  period_start: string
  period_end: string
  status: 'draft' | 'pending' | 'paid'
  submission_count: number
  total_commission: string
  total_team_bonus: string
  total_amount: string
  confirmed_at: string | null
  paid_at: string | null
  created_at: string | null
  items?: Array<{
    id: number
    user_id: string | null
    nickname: string
    team_name: string | null
    level_code: string
    submission_count: number
    commission: string
    team_bonus: string
    status: 'pending' | 'paid'
  }>
}
export interface PushSettlementList {
  items: PushSettlementMember[]
  pagination: { page: number; page_size: number; total: number }
  summary: { pending_amount: string; paid_amount: string }
}

export interface PushAdminAccount {
  id: string
  account: string
  display_name: string
  email: string | null
  status: 'active' | 'disabled'
  role_code: 'push_operator' | 'region_push_operator' | 'campus_push_operator'
  role_name: string
  role_scope: 'global' | 'region' | 'campus'
  campuses: Array<{ id: string; name: string }>
  regions: Array<{ level: string; label: string }>
  last_login_at: string | null
}
export interface PushAdminAccountList {
  items: PushAdminAccount[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
}
export interface PushAdminCampusOption {
  id: string
  name: string
  province: string | null
  city: string | null
  district: string | null
}
export interface PushAdminAccountInput {
  scope: 'campus' | 'region'
  campus_id?: string
  regions?: Array<{ level: 'province' | 'city' | 'district'; province: string; city?: string | null; district?: string | null }>
}

const pushQuery = (filters: Record<string, unknown>) => {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') query.set(key, String(value))
  })
  return query.size ? `?${query.toString()}` : ''
}

export function listPushTeams(filters: Record<string, unknown> = {}): Promise<PushTeamList> {
  return request(`/admin/push/teams${pushQuery(filters)}`)
}
export function createPushTeam(input: PushTeamInput): Promise<PushTeamItem> {
  return request('/admin/push/teams', { method: 'POST', body: JSON.stringify(input) })
}
export function updatePushTeam(id: string, input: PushTeamInput): Promise<PushTeamItem> {
  return request(`/admin/push/teams/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function listPushMembers(filters: Record<string, unknown> = {}): Promise<PushMemberList> {
  return request(`/admin/push/members${pushQuery(filters)}`)
}
export function updatePushMember(id: number, input: { level_code?: string; status?: string }): Promise<{ updated: boolean }> {
  return request(`/admin/push/members/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function listPushLevels(): Promise<{ items: PushLevelItem[] }> {
  return request('/admin/push/levels')
}
export function savePushLevel(input: Partial<PushLevelItem> & { code: string }): Promise<PushLevelItem> {
  return request('/admin/push/levels', { method: 'POST', body: JSON.stringify(input) })
}
export function updatePushLevel(code: string, input: Partial<PushLevelItem>): Promise<PushLevelItem> {
  return request(`/admin/push/levels/${encodeURIComponent(code)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function listPushTasks(filters: Record<string, unknown> = {}): Promise<PushTaskList> {
  return request(`/admin/push/tasks${pushQuery(filters)}`)
}
export function createPushTask(input: PushTaskInput): Promise<PushTaskItem> {
  return request('/admin/push/tasks', { method: 'POST', body: JSON.stringify(input) })
}
export function updatePushTask(id: string, input: PushTaskInput): Promise<PushTaskItem> {
  return request(`/admin/push/tasks/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function listPushApplications(filters: Record<string, unknown> = {}): Promise<PushApplicationList> {
  return request(`/admin/push/applications${pushQuery(filters)}`)
}
export function reviewPushApplication(id: string, input: { decision: 'approve' | 'reject'; note?: string }): Promise<PushApplicationItem> {
  return request(`/admin/push/applications/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify(input) })
}
export function listPushSubmissions(filters: Record<string, unknown> = {}): Promise<PushSubmissionList> {
  return request(`/admin/push/submissions${pushQuery(filters)}`)
}
export function reviewPushSubmission(id: string, input: { decision: 'approve' | 'reject'; reason?: string }): Promise<PushSubmissionItem> {
  return request(`/admin/push/submissions/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify(input) })
}
export function listPushSettlements(filters: Record<string, unknown> = {}): Promise<PushSettlementList> {
  return request(`/admin/push/settlements${pushQuery(filters)}`)
}
export function createPushSettlement(input: { period_start: string; period_end: string }): Promise<PushSettlementMember> {
  return request('/admin/push/settlements', { method: 'POST', body: JSON.stringify(input) })
}
export function getPushSettlement(id: string): Promise<PushSettlementMember> {
  return request(`/admin/push/settlements/${encodeURIComponent(id)}`)
}
export function confirmPushSettlement(id: string): Promise<PushSettlementMember> {
  return request(`/admin/push/settlements/${encodeURIComponent(id)}/confirm`, { method: 'POST', body: JSON.stringify({}) })
}
export function payPushSettlement(id: string): Promise<PushSettlementMember> {
  return request(`/admin/push/settlements/${encodeURIComponent(id)}/pay`, { method: 'POST', body: JSON.stringify({}) })
}
export function listPushAdminAccounts(filters: Record<string, unknown> = {}): Promise<PushAdminAccountList> {
  return request(`/admin/push/admins${pushQuery(filters)}`)
}
export function listPushAdminCampusOptions(): Promise<{ items: PushAdminCampusOption[] }> {
  return request('/admin/push/campus-options')
}
export function createPushAdminAccount(input: PushAdminAccountInput & {
  account: string
  display_name: string
  password: string
  email?: string | null
}): Promise<PushAdminAccount> {
  return request('/admin/push/admins', { method: 'POST', body: JSON.stringify(input) })
}
export function updatePushAdminAccountRoles(id: string, input: PushAdminAccountInput & { reason: string }): Promise<PushAdminAccount> {
  return request(`/admin/push/admins/${encodeURIComponent(id)}/roles`, { method: 'PUT', body: JSON.stringify(input) })
}
export function updatePushAdminAccountStatus(id: string, input: { status: 'active' | 'disabled'; reason: string }): Promise<PushAdminAccount> {
  return request(`/admin/push/admins/${encodeURIComponent(id)}/status`, { method: 'PUT', body: JSON.stringify(input) })
}
export function resetPushAdminAccountPassword(id: string, input: { password: string; reason: string }): Promise<{ password_reset: boolean }> {
  return request(`/admin/push/admins/${encodeURIComponent(id)}/password`, { method: 'PUT', body: JSON.stringify(input) })
}

export interface XpRobotSettings {
  configured: boolean
  masked: string | null
  source: 'backend' | 'env' | 'none'
  base_url: string
  last_tested_at: string | null
  last_test_status: 'success' | 'failed' | null
  last_test_message: string | null
}

export interface XpRobotDevice {
  device_id: string
  description?: string | null
  online?: boolean
  enabled?: boolean
  last_connected_at?: string | null
}

export interface XpRobotAccount {
  wxid: string
  nickname?: string | null
  account_type?: string | null
  status?: string | null
}

export interface XpRobotGroup {
  group_id: string
  name?: string | null
  nickname?: string | null
  group_name?: string | null
  member_count?: number | null
}

export type XpRobotMsgType = 'text' | 'image' | 'link'
export interface XpRobotLinkPayload {
  link_url?: string
  title?: string
  desc?: string
  image_url?: string
}
export interface XpRobotMessage {
  id: string
  batch_id: string | null
  batch_sequence: number | null
  device_id: string
  resolved_device_id: string | null
  wxid: string
  group_id: string
  group_name: string | null
  forward_config_id?: string | null
  trigger_type?: 'MANUAL' | 'CONFIG_TEST' | 'AUTO_FORWARD' | 'AUTO_MOMENT' | 'ORDER_BOT' | 'ORDER_BOT_TEST'
  channel?: 'group' | 'private' | 'moment'
  images?: string[] | null
  sns_id?: string | null
  message: string | null
  msg_type: XpRobotMsgType
  payload: XpRobotLinkPayload | null
  cmd_id: string | null
  status: string
  provider_status: string | null
  queued: boolean
  error_code: string | null
  error_message: string | null
  submitted_at: string | null
  last_synced_at: string | null
  scheduled_at: string | null
  dispatched_at: string | null
  canceled_at: string | null
  created_at: string | null
}

export interface XpRobotMessageBatchItemInput {
  msg_type: XpRobotMsgType
  message?: string | null
  link_url?: string
  title?: string
  desc?: string
  image_url?: string
}
export interface XpRobotMessageBatchInput {
  device_id: string
  wxid: string
  group_id: string
  group_name?: string
  scheduled_at?: string | null
  items: XpRobotMessageBatchItemInput[]
}
export interface XpRobotMessageBatch {
  batch_id: string
  batch_size: number
  items: XpRobotMessage[]
}

export interface XpRobotTestResult {
  accepted: boolean
  tested_at: string
  message: string
  device_count: number
  online_count: number
}

export function getXpRobotSettings(): Promise<XpRobotSettings> {
  return adminRequest('/admin/robot/settings')
}
export function updateXpRobotSettings(input: { api_key?: string; clear_api_key?: boolean; reason: string }): Promise<XpRobotSettings> {
  return adminRequest('/admin/robot/settings', { method: 'PUT', body: JSON.stringify(input) })
}
export function testXpRobotSettings(): Promise<XpRobotTestResult> {
  return adminRequest('/admin/robot/settings/test', { method: 'POST', body: JSON.stringify({}) })
}
export function listXpRobotDevices(status?: 'enabled' | 'disabled'): Promise<{ items: XpRobotDevice[]; total: number; online_count: number }> {
  const query = status ? `?status=${status}` : ''
  return adminRequest(`/admin/robot/devices${query}`)
}
export async function listXpRobotAccounts(deviceId: string, forceRealtime = false): Promise<{ items: XpRobotAccount[] }> {
  const query = new URLSearchParams({ device_id: deviceId })
  if (forceRealtime) query.set('force_realtime', 'true')
  const result = await adminRequest<{ items: XpRobotAccount[] }>(`/admin/robot/accounts?${query.toString()}`)
  if (!forceRealtime && result.items.length === 0) {
    // 新注册设备的账号缓存可能还没同步，空列表时自动实时拉取一次。
    try {
      return await adminRequest<{ items: XpRobotAccount[] }>(`/admin/robot/accounts?device_id=${encodeURIComponent(deviceId)}&force_realtime=true`)
    } catch {
      return result
    }
  }
  return result
}
export function listXpRobotGroups(deviceId: string, wxid: string, forceRealtime = false): Promise<{ items: XpRobotGroup[] }> {
  const query = new URLSearchParams({ device_id: deviceId, wxid, force_realtime: String(forceRealtime) })
  return adminRequest(`/admin/robot/groups?${query.toString()}`)
}
export function listXpRobotMessages(): Promise<{ items: XpRobotMessage[] }> {
  return adminRequest('/admin/robot/messages')
}
export function sendXpRobotGroupText(
  input: { device_id: string; wxid: string; group_id: string; message: string; group_name?: string },
  idempotencyKey: string,
): Promise<XpRobotMessage> {
  return adminRequest('/admin/robot/messages/group-text', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(input),
  })
}
export function sendXpRobotMessage(
  input: {
    device_id: string
    wxid: string
    group_id: string
    group_name?: string
    msg_type: XpRobotMsgType
    message?: string | null
    link_url?: string
    title?: string
    desc?: string
    image_url?: string
    scheduled_at?: string | null
  },
  idempotencyKey: string,
): Promise<XpRobotMessage> {
  return adminRequest('/admin/robot/messages', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(input),
  })
}
export function cancelXpRobotMessage(id: string): Promise<XpRobotMessage> {
  return adminRequest(`/admin/robot/messages/${encodeURIComponent(id)}/cancel`, { method: 'POST', body: JSON.stringify({}) })
}
export function sendXpRobotMessageBatch(input: XpRobotMessageBatchInput, idempotencyKey: string): Promise<XpRobotMessageBatch> {
  return adminRequest('/admin/robot/message-batches', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(input),
  })
}
export function cancelXpRobotMessageBatch(batchId: string): Promise<XpRobotMessageBatch> {
  return adminRequest(`/admin/robot/message-batches/${encodeURIComponent(batchId)}/cancel`, { method: 'POST', body: JSON.stringify({}) })
}
export function refreshXpRobotMessage(id: string): Promise<XpRobotMessage> {
  return adminRequest(`/admin/robot/messages/${encodeURIComponent(id)}/refresh`, { method: 'POST', body: JSON.stringify({}) })
}

export interface XpRobotForwardGroup {
  group_id: string
  group_name: string | null
}

export interface XpRobotForwardTarget {
  target_id: string
  device_id: string
  device_name: string | null
  wxid: string
  account_name: string | null
  groups: XpRobotForwardGroup[]
}

export interface XpRobotForumCategory {
  code: string
  name: string
}

export interface XpRobotSchoolOption {
  id: string
  name: string
  province: string | null
  city: string | null
}

export type XpRobotForwardPostStatus = 'published' | 'pending_review' | 'rejected' | 'hidden' | 'deleted'

export const XP_ROBOT_FORWARD_POST_STATUS_OPTIONS: Array<{ value: XpRobotForwardPostStatus; label: string }> = [
  { value: 'published', label: '已发布（审核通过）' },
  { value: 'pending_review', label: '待审核' },
  { value: 'rejected', label: '已驳回' },
  { value: 'hidden', label: '已隐藏' },
  { value: 'deleted', label: '已删除' },
]

export type XpRobotForwardTaskStatus = 'published' | 'draft' | 'pending_review' | 'rejected' | 'offline' | 'archived'

export const XP_ROBOT_FORWARD_TASK_STATUS_OPTIONS: Array<{ value: XpRobotForwardTaskStatus; label: string }> = [
  { value: 'published', label: '已发布（进行中）' },
  { value: 'draft', label: '草稿' },
  { value: 'pending_review', label: '待审核' },
  { value: 'rejected', label: '已驳回' },
  { value: 'offline', label: '已下架' },
  { value: 'archived', label: '已归档' },
]

export interface XpRobotTaskCategory {
  code: string
  name: string
}

export interface XpRobotForwardFilterRules {
  content_type: 'community_post' | 'task'
  platforms: string[]
  campus_id: string | null
  campus_name: string | null
  categories: XpRobotForumCategory[]
  post_statuses: XpRobotForwardPostStatus[]
  task_statuses: XpRobotForwardTaskStatus[]
  aggregate_interval: number
  min_messages: number
  max_messages: number
  quiet_start: string | null
  quiet_end: string | null
  active_weekdays: number[]
}

export type XpRobotForwardLinkFormat = 'url_link' | 'short_link'

export const XP_ROBOT_FORWARD_LINK_FORMAT_OPTIONS: Array<{ value: XpRobotForwardLinkFormat; label: string; hint: string }> = [
  { value: 'url_link', label: 'URL Link（https://wxmpurl.cn/...）', hint: '短信、网页、微信内外都能打开；微信内点击会先经过官方 H5 中间页。' },
  { value: 'short_link', label: 'Short Link（mp://...）', hint: '仅微信内有效；群聊里点击直跳小程序页面，更短、不经过中间页。' },
]

export interface XpRobotForwardTemplateConfig {
  template: string
  footer?: string | null
  keywords: string[]
  content_max_length: number
  link_format?: XpRobotForwardLinkFormat
}

export interface XpRobotForwardConfig {
  id: string
  name: string
  description: string | null
  enabled: boolean
  filter_rules: XpRobotForwardFilterRules
  template_config: XpRobotForwardTemplateConfig
  robot_targets: XpRobotForwardTarget[]
  last_forwarded_at: string | null
  stats: { test_count: number; success_count: number; last_tested_at: string | null }
  created_at: string | null
  updated_at: string | null
}

export interface XpRobotForwardConfigInput {
  name: string
  description: string | null
  enabled: boolean
  filter_rules: XpRobotForwardFilterRules
  template_config: XpRobotForwardTemplateConfig
  robot_targets: XpRobotForwardTarget[]
}

export function listXpRobotForwardFilterOptions(campusId?: string): Promise<{ schools: XpRobotSchoolOption[]; categories: XpRobotForumCategory[]; task_categories: XpRobotTaskCategory[] }> {
  const query = campusId ? `?campus_id=${encodeURIComponent(campusId)}` : ''
  return adminRequest(`/admin/robot/forwards/filter-options${query}`)
}
export function listXpRobotForwards(filters: { name?: string; enabled?: boolean } = {}): Promise<{ items: XpRobotForwardConfig[] }> {
  const query = new URLSearchParams()
  if (filters.name?.trim()) query.set('name', filters.name.trim())
  if (filters.enabled !== undefined) query.set('enabled', filters.enabled ? '1' : '0')
  const suffix = query.size ? `?${query.toString()}` : ''
  return adminRequest(`/admin/robot/forwards${suffix}`)
}
export function getXpRobotForward(id: string): Promise<XpRobotForwardConfig> {
  return adminRequest(`/admin/robot/forwards/${encodeURIComponent(id)}`)
}
export function createXpRobotForward(input: XpRobotForwardConfigInput): Promise<XpRobotForwardConfig> {
  return adminRequest('/admin/robot/forwards', { method: 'POST', body: JSON.stringify(input) })
}
export function duplicateXpRobotForward(id: string, input: { name?: string } = {}): Promise<XpRobotForwardConfig> {
  return adminRequest(`/admin/robot/forwards/${encodeURIComponent(id)}/duplicate`, { method: 'POST', body: JSON.stringify(input) })
}
export function updateXpRobotForward(id: string, input: XpRobotForwardConfigInput): Promise<XpRobotForwardConfig> {
  return adminRequest(`/admin/robot/forwards/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteXpRobotForward(id: string): Promise<{ id: string }> {
  return adminRequest(`/admin/robot/forwards/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
export function updateXpRobotForwardStatus(id: string, enabled: boolean): Promise<XpRobotForwardConfig> {
  return adminRequest(`/admin/robot/forwards/${encodeURIComponent(id)}/status`, { method: 'PATCH', body: JSON.stringify({ enabled }) })
}
export function batchUpdateXpRobotForwardStatus(ids: string[], enabled: boolean): Promise<{ items: XpRobotForwardConfig[] }> {
  return adminRequest('/admin/robot/forwards/batch-status', { method: 'POST', body: JSON.stringify({ ids, enabled }) })
}
export function testXpRobotForward(id: string, input: { target_id: string; group_id: string; post_count?: number }, idempotencyKey: string): Promise<XpRobotMessage> {
  return adminRequest(`/admin/robot/forwards/${encodeURIComponent(id)}/test`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(input),
  })
}

// 朋友圈转发：自动配置、手动发圈与已发列表
export interface XpRobotMomentTarget {
  target_id: string
  device_id: string
  device_name: string | null
  wxid: string
  account_name: string | null
}

export interface XpRobotMomentTemplateConfig extends XpRobotForwardTemplateConfig {
  image_limit: number
  /** all=帖子全部图片；first=帖子首图/任务封面 */
  image_source?: 'all' | 'first'
  images?: string[]
}

export interface XpRobotMomentConfig {
  id: string
  name: string
  description: string | null
  enabled: boolean
  agent_share_default?: boolean
  filter_rules: XpRobotForwardFilterRules
  template_config: XpRobotMomentTemplateConfig
  moment_targets: XpRobotMomentTarget[]
  last_forwarded_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface XpRobotMomentConfigInput {
  name: string
  description: string | null
  enabled: boolean
  agent_share_default?: boolean
  filter_rules: XpRobotForwardFilterRules
  template_config: XpRobotMomentTemplateConfig
  moment_targets: XpRobotMomentTarget[]
}

export interface XpRobotMomentPreview {
  message: string
  images: string[]
  content_count: number
}

export interface XpRobotMomentItem {
  sns_id: string
  post_id?: string | null
  create_time?: number | null
  text?: string | null
  images?: string[] | null
  [key: string]: unknown
}

export interface XpRobotMomentLog {
  id: string
  config_id: string | null
  config_name: string | null
  content_type: string
  content_id: number
  device_id: string
  wxid: string
  status: string
  sns_id: string | null
  error_message: string | null
  manual: boolean
  forwarded_at: string | null
}

export function listXpRobotMomentFilterOptions(campusId?: string): Promise<{ schools: XpRobotSchoolOption[]; categories: XpRobotForumCategory[]; task_categories: XpRobotTaskCategory[] }> {
  const query = campusId ? `?campus_id=${encodeURIComponent(campusId)}` : ''
  return adminRequest(`/admin/robot/moments/filter-options${query}`)
}
export function listXpRobotMoments(filters: { name?: string; enabled?: boolean } = {}): Promise<{ items: XpRobotMomentConfig[] }> {
  const query = new URLSearchParams()
  if (filters.name?.trim()) query.set('name', filters.name.trim())
  if (filters.enabled !== undefined) query.set('enabled', filters.enabled ? '1' : '0')
  const suffix = query.size ? `?${query.toString()}` : ''
  return adminRequest(`/admin/robot/moments/configs${suffix}`)
}
export function createXpRobotMoment(input: XpRobotMomentConfigInput): Promise<XpRobotMomentConfig> {
  return adminRequest('/admin/robot/moments/configs', { method: 'POST', body: JSON.stringify(input) })
}
export function duplicateXpRobotMoment(id: string, input: { name?: string } = {}): Promise<XpRobotMomentConfig> {
  return adminRequest(`/admin/robot/moments/configs/${encodeURIComponent(id)}/duplicate`, { method: 'POST', body: JSON.stringify(input) })
}
export function updateXpRobotMoment(id: string, input: XpRobotMomentConfigInput): Promise<XpRobotMomentConfig> {
  return adminRequest(`/admin/robot/moments/configs/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteXpRobotMoment(id: string): Promise<{ id: string }> {
  return adminRequest(`/admin/robot/moments/configs/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
export function updateXpRobotMomentStatus(id: string, enabled: boolean): Promise<XpRobotMomentConfig> {
  return adminRequest(`/admin/robot/moments/configs/${encodeURIComponent(id)}/status`, { method: 'PATCH', body: JSON.stringify({ enabled }) })
}
export function previewXpRobotMoment(input: { filter_rules: XpRobotForwardFilterRules; template_config: XpRobotMomentTemplateConfig; post_count?: number }): Promise<XpRobotMomentPreview> {
  return adminRequest('/admin/robot/moments/preview', { method: 'POST', body: JSON.stringify(input) })
}
export function testXpRobotMoment(id: string, input: { target_id: string; post_count?: number }, idempotencyKey: string): Promise<XpRobotMessage> {
  return adminRequest(`/admin/robot/moments/configs/${encodeURIComponent(id)}/test`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(input),
  })
}
export function sendXpRobotMoment(input: {
  device_id: string
  wxid: string
  text?: string | null
  images?: string[]
  scheduled_at?: string | null
}, idempotencyKey: string): Promise<XpRobotMessage> {
  return adminRequest('/admin/robot/moments/send', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(input),
  })
}
export function listXpRobotSentMoments(params: { device_id: string; wxid: string; limit?: number; offset?: number }): Promise<{ items: XpRobotMomentItem[]; count: number }> {
  const query = new URLSearchParams({ device_id: params.device_id, wxid: params.wxid })
  if (params.limit !== undefined) query.set('limit', String(params.limit))
  if (params.offset !== undefined) query.set('offset', String(params.offset))
  return adminRequest(`/admin/robot/moments/sent?${query.toString()}`)
}
export function deleteXpRobotSentMoment(input: { device_id: string; wxid: string; sns_id: string }): Promise<unknown> {
  return adminRequest('/admin/robot/moments/sent', { method: 'DELETE', body: JSON.stringify(input) })
}
export function listXpRobotMomentLogs(filters: { config_id?: string; status?: string; limit?: number } = {}): Promise<{ items: XpRobotMomentLog[] }> {
  const query = new URLSearchParams()
  if (filters.config_id) query.set('config_id', filters.config_id)
  if (filters.status) query.set('status', filters.status)
  if (filters.limit !== undefined) query.set('limit', String(filters.limit))
  const suffix = query.size ? `?${query.toString()}` : ''
  return adminRequest(`/admin/robot/moments/logs${suffix}`)
}

// 微信机器人：好友、好友自动接待、群发助手与关键词回复
export interface XpRobotFriend {
  wxid: string
  nickname?: string | null
  remark?: string | null
  [key: string]: unknown
}

export interface XpRobotFriendRequestItem {
  wxid?: string | null
  encrypt_talker: string
  nickname?: string | null
  content?: string | null
  [key: string]: unknown
}

export interface XpRobotFunnel {
  id: string | number
  name?: string | null
  enabled?: boolean
  auto_accept?: boolean
  accept_interval_seconds?: number
  max_accepts_per_day?: number
  welcome_enabled?: boolean
  welcome_msg_type?: 'text' | 'image' | 'link'
  welcome_content?: string | null
  follow_up_enabled?: boolean
  follow_up_delay_seconds?: number
  follow_up_content?: string | null
  [key: string]: unknown
}

export interface XpRobotFunnelInput {
  id?: string
  device_id: string
  wxid: string
  name: string
  enabled: boolean
  auto_accept: boolean
  accept_interval_seconds?: number
  max_accepts_per_day?: number
  welcome_enabled: boolean
  welcome_msg_type?: 'text' | 'image' | 'link'
  welcome_content?: string | null
  follow_up_enabled: boolean
  follow_up_delay_seconds?: number
  follow_up_content?: string | null
}

export interface XpRobotBroadcastTarget {
  target_type: 'group' | 'friend'
  target_id: string
  target_name?: string | null
}

export interface XpRobotBroadcastInput {
  device_id: string
  wxid: string
  targets: XpRobotBroadcastTarget[]
  msg_type: XpRobotMsgType
  message?: string | null
  link_url?: string
  title?: string
  desc?: string
  image_url?: string
  scheduled_at?: string | null
}

export interface XpRobotReplyRule {
  id: string
  name: string
  enabled: boolean
  account_wxid: string | null
  match_type: 'contains' | 'exact'
  keyword: string
  reply_content: string
  priority: number
  is_fallback: boolean
  created_at: string | null
  updated_at: string | null
}

export interface XpRobotReplyRuleInput {
  name: string
  enabled: boolean
  account_wxid?: string | null
  match_type: 'contains' | 'exact'
  keyword: string
  reply_content: string
  priority: number
  is_fallback: boolean
}

export interface XpRobotReplyLog {
  id: string
  msg_id: string | null
  rule_id: string | null
  rule_name: string | null
  account_wxid: string
  talker: string
  sender: string | null
  incoming: string | null
  reply: string | null
  status: string
  error_message: string | null
  replied_at: string | null
  created_at: string | null
}

export interface XpRobotWebhookInfo {
  url: string
  token: string
  notice: string
}

export interface XpRobotPrivateMessageSettings {
  msg_type?: XpRobotMsgType
  message?: string | null
  image?: string | null
  link?: { link_url?: string; title?: string; desc?: string; image_url?: string }
}

export interface XpRobotBotConfigSettings {
  private_message?: XpRobotPrivateMessageSettings | null
  broadcast?: XpRobotPrivateMessageSettings | null
  moment?: { text?: string | null; images?: string[] } | null
  [key: string]: unknown
}

export interface XpRobotBotConfig {
  id: string
  name: string
  device_id: string
  device_name?: string | null
  wxid: string
  account_name?: string | null
  account_type?: string | null
  settings: XpRobotBotConfigSettings
  is_default: boolean
  updated_at?: string | null
}

export interface XpRobotBotConfigInput {
  name: string
  device_id: string
  device_name?: string | null
  wxid: string
  account_name?: string | null
  account_type?: string | null
  settings?: XpRobotBotConfigSettings
  is_default?: boolean
}

export function listXpRobotBotConfigs(): Promise<{ items: XpRobotBotConfig[] }> {
  return adminRequest('/admin/robot/bot/configs')
}
export function createXpRobotBotConfig(input: XpRobotBotConfigInput): Promise<XpRobotBotConfig> {
  return adminRequest('/admin/robot/bot/configs', { method: 'POST', body: JSON.stringify(input) })
}
export function updateXpRobotBotConfig(id: string, input: XpRobotBotConfigInput): Promise<XpRobotBotConfig> {
  return adminRequest(`/admin/robot/bot/configs/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteXpRobotBotConfig(id: string): Promise<{ deleted: boolean }> {
  return adminRequest(`/admin/robot/bot/configs/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export function listXpRobotFriends(params: { device_id: string; wxid: string; keyword?: string; limit?: number; offset?: number }): Promise<{ items: XpRobotFriend[]; count: number; has_more: boolean }> {
  const query = new URLSearchParams({ device_id: params.device_id, wxid: params.wxid })
  if (params.keyword?.trim()) query.set('keyword', params.keyword.trim())
  if (params.limit !== undefined) query.set('limit', String(params.limit))
  if (params.offset !== undefined) query.set('offset', String(params.offset))
  return adminRequest(`/admin/robot/bot/friends?${query.toString()}`)
}
export function listXpRobotFriendRequests(params: { device_id: string; wxid: string; limit?: number; offset?: number }): Promise<{ items: XpRobotFriendRequestItem[]; count: number }> {
  const query = new URLSearchParams({ device_id: params.device_id, wxid: params.wxid })
  if (params.limit !== undefined) query.set('limit', String(params.limit))
  if (params.offset !== undefined) query.set('offset', String(params.offset))
  return adminRequest(`/admin/robot/bot/friend-requests?${query.toString()}`)
}
export function acceptXpRobotFriend(input: { device_id: string; wxid: string; encrypt_talker: string }): Promise<unknown> {
  return adminRequest('/admin/robot/bot/friend-requests/accept', { method: 'POST', body: JSON.stringify(input) })
}
export function listXpRobotFunnels(params: { device_id: string; wxid: string }): Promise<{ items: XpRobotFunnel[] }> {
  const query = new URLSearchParams({ device_id: params.device_id, wxid: params.wxid })
  return adminRequest(`/admin/robot/bot/funnels?${query.toString()}`)
}
export function createXpRobotFunnel(input: XpRobotFunnelInput): Promise<unknown> {
  return adminRequest('/admin/robot/bot/funnels', { method: 'POST', body: JSON.stringify(input) })
}
export function updateXpRobotFunnel(input: XpRobotFunnelInput & { id: string }): Promise<unknown> {
  return adminRequest('/admin/robot/bot/funnels', { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteXpRobotFunnel(input: { id: string; device_id: string; wxid: string }): Promise<unknown> {
  return adminRequest('/admin/robot/bot/funnels', { method: 'DELETE', body: JSON.stringify(input) })
}
export function listXpRobotFunnelRuns(params: { device_id: string; wxid: string; rule_id?: string; limit?: number; offset?: number }): Promise<{ items: Array<Record<string, unknown>> }> {
  const query = new URLSearchParams({ device_id: params.device_id, wxid: params.wxid })
  if (params.rule_id) query.set('rule_id', params.rule_id)
  if (params.limit !== undefined) query.set('limit', String(params.limit))
  if (params.offset !== undefined) query.set('offset', String(params.offset))
  return adminRequest(`/admin/robot/bot/funnels/runs?${query.toString()}`)
}
export function broadcastXpRobotMessage(input: XpRobotBroadcastInput, idempotencyKey: string): Promise<{ items: XpRobotMessage[] }> {
  return adminRequest('/admin/robot/bot/broadcast', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(input),
  })
}
export function getXpRobotWebhookInfo(): Promise<XpRobotWebhookInfo> {
  return adminRequest('/admin/robot/bot/webhook')
}
export function regenerateXpRobotWebhook(): Promise<XpRobotWebhookInfo> {
  return adminRequest('/admin/robot/bot/webhook/regenerate', { method: 'POST', body: JSON.stringify({}) })
}
export function listXpRobotReplyRules(): Promise<{ items: XpRobotReplyRule[] }> {
  return adminRequest('/admin/robot/bot/reply-rules')
}
export function createXpRobotReplyRule(input: XpRobotReplyRuleInput): Promise<XpRobotReplyRule> {
  return adminRequest('/admin/robot/bot/reply-rules', { method: 'POST', body: JSON.stringify(input) })
}
export function updateXpRobotReplyRule(id: string, input: XpRobotReplyRuleInput): Promise<XpRobotReplyRule> {
  return adminRequest(`/admin/robot/bot/reply-rules/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteXpRobotReplyRule(id: string): Promise<{ id: string }> {
  return adminRequest(`/admin/robot/bot/reply-rules/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
export function updateXpRobotReplyRuleStatus(id: string, enabled: boolean): Promise<XpRobotReplyRule> {
  return adminRequest(`/admin/robot/bot/reply-rules/${encodeURIComponent(id)}/status`, { method: 'PATCH', body: JSON.stringify({ enabled }) })
}
export function listXpRobotReplyLogs(): Promise<{ items: XpRobotReplyLog[] }> {
  return adminRequest('/admin/robot/bot/reply-logs')
}

export type XpOrderBotSourceType = 'internal' | 'external'
export type XpOrderBotExternalDriver = 'mysql' | 'pgsql'

export interface XpOrderBotGroup {
  group_id: string
  group_name?: string | null
}

export interface XpOrderBotTarget {
  target_id?: string
  device_id: string
  device_name?: string | null
  wxid: string
  account_name?: string | null
  groups: XpOrderBotGroup[]
}

export interface XpOrderBotExternalScope {
  uniacid?: number | null
  agent_id?: number | null
  store_id?: number | null
  store_ids?: number[] | null
}

export interface XpOrderBotInternalScope {
  store_ids: number[]
}

export interface XpOrderBotExternalConfig {
  driver: XpOrderBotExternalDriver
  host: string
  port: number
  database: string
  username: string
  password?: string | null
  password_configured?: boolean
  query?: string | null
  table?: string | null
  scope?: XpOrderBotExternalScope | null
}

export interface XpOrderBotTemplateConfig {
  template: string
  footer?: string | null
  amount_unit?: 'yuan' | 'cents'
}

export interface XpOrderBot {
  id: string
  name: string
  description: string | null
  enabled: boolean
  campus_id: string | null
  campus_name: string | null
  source_type: XpOrderBotSourceType
  robot_targets: XpOrderBotTarget[]
  template_config: XpOrderBotTemplateConfig
  external: XpOrderBotExternalConfig
  internal_scope?: XpOrderBotInternalScope | null
  internal_stores?: Array<{ id: string; name: string }>
  last_order_id: number
  dispatched_total: number
  sync_mode: 'incremental' | 'full'
  sync_interval_seconds: number
  last_synced_at: string | null
  last_error: string | null
  created_at?: string | null
  updated_at?: string | null
}

export interface XpOrderBotInput {
  name: string
  description?: string | null
  enabled: boolean
  campus_id?: string | null
  source_type: XpOrderBotSourceType
  robot_targets: XpOrderBotTarget[]
  template_config: XpOrderBotTemplateConfig
  external?: XpOrderBotExternalConfig | null
  external_query?: string | null
  external_table?: string | null
  external_scope?: XpOrderBotExternalScope | null
  internal_scope?: { store_ids: string[] } | null
  sync_mode?: 'incremental' | 'full'
  sync_interval_seconds?: number
  start_from?: 'latest' | 'earliest'
}

export function listXpOrderBots(filters: { name?: string; enabled?: boolean; source_type?: XpOrderBotSourceType } = {}): Promise<{ items: XpOrderBot[] }> {
  const query = new URLSearchParams()
  if (filters.name?.trim()) query.set('name', filters.name.trim())
  if (filters.enabled !== undefined) query.set('enabled', filters.enabled ? '1' : '0')
  if (filters.source_type) query.set('source_type', filters.source_type)
  const suffix = query.size ? `?${query.toString()}` : ''
  return adminRequest(`/admin/robot/order-bots${suffix}`)
}

export function createXpOrderBot(input: XpOrderBotInput): Promise<XpOrderBot> {
  return adminRequest('/admin/robot/order-bots', { method: 'POST', body: JSON.stringify(input) })
}

export function listXpOrderBotMessages(id: string): Promise<{ items: XpRobotMessage[] }> {
  return adminRequest(`/admin/robot/order-bots/${encodeURIComponent(id)}/messages`)
}

export function duplicateXpOrderBot(id: string, input: { name?: string; enabled?: boolean } = {}): Promise<XpOrderBot> {
  return adminRequest(`/admin/robot/order-bots/${encodeURIComponent(id)}/duplicate`, { method: 'POST', body: JSON.stringify(input) })
}

export function updateXpOrderBot(id: string, input: XpOrderBotInput): Promise<XpOrderBot> {
  return adminRequest(`/admin/robot/order-bots/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}

export function deleteXpOrderBot(id: string): Promise<{ id: string }> {
  return adminRequest(`/admin/robot/order-bots/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export function updateXpOrderBotStatus(id: string, enabled: boolean): Promise<XpOrderBot> {
  return adminRequest(`/admin/robot/order-bots/${encodeURIComponent(id)}/status`, { method: 'PATCH', body: JSON.stringify({ enabled }) })
}

export function testXpOrderBot(id: string, input: { target_id: string; group_id: string }): Promise<XpRobotMessage> {
  return adminRequest(`/admin/robot/order-bots/${encodeURIComponent(id)}/test`, { method: 'POST', body: JSON.stringify(input) })
}

export function testXpOrderBotConnection(input: {
  bot_id?: string
  external: XpOrderBotExternalConfig
}): Promise<{ ok: boolean; server_version?: string; error?: string }> {
  return adminRequest('/admin/robot/order-bots/test-connection', { method: 'POST', body: JSON.stringify(input) })
}

export interface XpOrderBotScopeOption {
  value: number
  label: string
}

export function listXpOrderBotScopeOptions(input: {
  bot_id?: string
  external: XpOrderBotExternalConfig
  level: 'platform' | 'agent' | 'store'
  uniacid?: number
  agent_id?: number
}): Promise<{ items: XpOrderBotScopeOption[] }> {
  return adminRequest('/admin/robot/order-bots/external-options', { method: 'POST', body: JSON.stringify(input) })
}

export type XpRobotPostContentSource = 'pool' | 'history' | 'ai'

export interface XpRobotPostBot {
  id: string
  name: string
  enabled: boolean
  campus_id: string | null
  campus_name: string | null
  category_code: string
  category_name: string
  content_source: XpRobotPostContentSource
  posts_per_day: number
  posts_per_run: number
  posted_today: number
  active_weekdays: number[]
  active_start: string
  active_end: string
  min_gap_minutes: number
  history_min_likes: number
  ai_prompt: string | null
  last_posted_at: string | null
  last_error: string | null
  templates_total: number
  templates_available: number
  created_at?: string | null
  updated_at?: string | null
}

export interface XpRobotPostBotInput {
  name: string
  enabled: boolean
  campus_id: string
  category_code: string
  content_source: XpRobotPostContentSource
  posts_per_day: number
  posts_per_run: number
  active_weekdays: number[]
  active_start: string
  active_end: string
  min_gap_minutes: number
  history_min_likes: number
  ai_prompt?: string | null
}

export interface XpRobotPostTemplate {
  id: string
  title: string
  content: string
  enabled: boolean
  sort: number
  used_at: string | null
  updated_at: string | null
}

export function listXpRobotPostBots(keyword?: string): Promise<{ items: XpRobotPostBot[] }> {
  const query = keyword?.trim() ? `?keyword=${encodeURIComponent(keyword.trim())}` : ''
  return adminRequest(`/admin/robot/post-bots${query}`)
}
export function createXpRobotPostBot(input: XpRobotPostBotInput): Promise<XpRobotPostBot> {
  return adminRequest('/admin/robot/post-bots', { method: 'POST', body: JSON.stringify(input) })
}
export function duplicateXpRobotPostBot(id: string, input: { name?: string } = {}): Promise<XpRobotPostBot> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(id)}/duplicate`, { method: 'POST', body: JSON.stringify(input) })
}
export function updateXpRobotPostBot(id: string, input: XpRobotPostBotInput): Promise<XpRobotPostBot> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function updateXpRobotPostBotStatus(id: string, enabled: boolean): Promise<XpRobotPostBot> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(id)}/status`, { method: 'PATCH', body: JSON.stringify({ enabled }) })
}
export function deleteXpRobotPostBot(id: string): Promise<{ deleted: boolean }> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
export function publishXpRobotPostBotNow(id: string): Promise<{ post_id: string; title: string; status: string }> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(id)}/publish`, { method: 'POST' })
}

export interface XpRobotPostBotLog {
  id: number
  trigger: 'scheduled' | 'manual'
  status: 'success' | 'failed'
  content_source: string | null
  title: string | null
  error: string | null
  context: Record<string, unknown> | null
  post_id: string | null
  created_at: string
}

export interface XpRobotPostBotLogPage {
  items: XpRobotPostBotLog[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
}

export function listXpRobotPostBotLogs(
  botId: string,
  params: { status?: 'success' | 'failed'; page?: number; page_size?: number } = {},
): Promise<XpRobotPostBotLogPage> {
  const search = new URLSearchParams()
  if (params.status) search.set('status', params.status)
  if (params.page) search.set('page', String(params.page))
  if (params.page_size) search.set('page_size', String(params.page_size))
  const qs = search.toString()
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(botId)}/logs${qs ? `?${qs}` : ''}`)
}
export function listXpRobotPostTemplates(botId: string): Promise<{ items: XpRobotPostTemplate[] }> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(botId)}/templates`)
}
export function createXpRobotPostTemplate(botId: string, input: { title: string; content: string; enabled: boolean; sort: number }): Promise<XpRobotPostTemplate> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(botId)}/templates`, { method: 'POST', body: JSON.stringify(input) })
}
export function updateXpRobotPostTemplate(botId: string, templateId: string, input: { title: string; content: string; enabled: boolean; sort: number }): Promise<XpRobotPostTemplate> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(botId)}/templates/${encodeURIComponent(templateId)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteXpRobotPostTemplate(botId: string, templateId: string): Promise<{ deleted: boolean }> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(botId)}/templates/${encodeURIComponent(templateId)}`, { method: 'DELETE' })
}

export interface XpRobotPostTemplateDraft {
  title: string
  content: string
}

export function generateXpRobotPostTemplates(botId: string, input: { count: number; instruction?: string | null }): Promise<{ items: XpRobotPostTemplateDraft[] }> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(botId)}/templates/ai-generate`, { method: 'POST', body: JSON.stringify(input) })
}

export function bulkCreateXpRobotPostTemplates(botId: string, items: XpRobotPostTemplateDraft[]): Promise<{ items: XpRobotPostTemplate[] }> {
  return adminRequest(`/admin/robot/post-bots/${encodeURIComponent(botId)}/templates/bulk`, { method: 'POST', body: JSON.stringify({ items }) })
}

export interface XpRobotAssistantBinding {
  binding_id: string
  device_id: string
  device_name: string | null
  wxid: string
  account_name: string | null
  bound_at: string
}

export interface XpRobotAssistant {
  id: string
  name: string
  remark: string | null
  enabled: boolean
  app_id: string
  app_secret_masked: string | null
  robot_bindings: XpRobotAssistantBinding[]
  robot_count: number
  created_at: string | null
  updated_at: string | null
}

export interface XpRobotAssistantInput {
  name: string
  remark: string | null
  enabled: boolean
}

export interface XpRobotAssistantWebhook {
  assistant_id: string
  assistant_name: string
  app_id: string
  url: string
  binding_count: number
  last_tested_at: string | null
  last_test_status: 'LOCAL_READY' | 'LOCAL_FAILED' | null
  last_test_message: string | null
  notice: string
}

export function listXpRobotAssistants(filters: { name?: string; app_id?: string; enabled?: boolean } = {}): Promise<{ items: XpRobotAssistant[] }> {
  const query = new URLSearchParams()
  if (filters.name?.trim()) query.set('name', filters.name.trim())
  if (filters.app_id?.trim()) query.set('app_id', filters.app_id.trim())
  if (filters.enabled !== undefined) query.set('enabled', filters.enabled ? '1' : '0')
  const suffix = query.size ? `?${query.toString()}` : ''
  return adminRequest(`/admin/robot/assistants${suffix}`)
}
export function createXpRobotAssistant(input: XpRobotAssistantInput): Promise<XpRobotAssistant & { app_secret_once: string }> {
  return adminRequest('/admin/robot/assistants', { method: 'POST', body: JSON.stringify(input) })
}
export function updateXpRobotAssistant(id: string, input: Omit<XpRobotAssistantInput, 'enabled'>): Promise<XpRobotAssistant> {
  return adminRequest(`/admin/robot/assistants/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteXpRobotAssistant(id: string): Promise<{ id: string }> {
  return adminRequest(`/admin/robot/assistants/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
export function updateXpRobotAssistantStatus(id: string, enabled: boolean): Promise<XpRobotAssistant> {
  return adminRequest(`/admin/robot/assistants/${encodeURIComponent(id)}/status`, { method: 'PATCH', body: JSON.stringify({ enabled }) })
}
export function bindXpRobotAssistant(id: string, input: { device_id: string; device_name?: string | null; wxid: string; account_name?: string | null }): Promise<XpRobotAssistant> {
  return adminRequest(`/admin/robot/assistants/${encodeURIComponent(id)}/bindings`, { method: 'POST', body: JSON.stringify(input) })
}
export function unbindXpRobotAssistant(id: string, bindingId: string): Promise<XpRobotAssistant> {
  return adminRequest(`/admin/robot/assistants/${encodeURIComponent(id)}/bindings/${encodeURIComponent(bindingId)}`, { method: 'DELETE' })
}
export function getXpRobotAssistantWebhook(id: string): Promise<XpRobotAssistantWebhook> {
  return adminRequest(`/admin/robot/assistants/${encodeURIComponent(id)}/webhook`)
}
export function testXpRobotAssistantWebhook(id: string): Promise<XpRobotAssistantWebhook> {
  return adminRequest(`/admin/robot/assistants/${encodeURIComponent(id)}/webhook/test`, { method: 'POST', body: JSON.stringify({}) })
}

// ---------------------------------------------------------------------------
// 快递代取：订单、跑腿、结算与校区小票机
// ---------------------------------------------------------------------------

export type ExpressPickupOrderStatus = 'pending_payment' | 'pending_accept' | 'accepted' | 'picked_up' | 'delivered' | 'completed' | 'cancelled'

export const EXPRESS_PICKUP_STATUS_OPTIONS: Array<{ value: ExpressPickupOrderStatus; label: string; color: string }> = [
  { value: 'pending_payment', label: '待支付', color: 'default' },
  { value: 'pending_accept', label: '待接单', color: 'processing' },
  { value: 'accepted', label: '已接单', color: 'blue' },
  { value: 'picked_up', label: '已取件', color: 'cyan' },
  { value: 'delivered', label: '已送达', color: 'gold' },
  { value: 'completed', label: '已完成', color: 'success' },
  { value: 'cancelled', label: '已取消', color: 'default' },
]

export interface ExpressPickupOrderEvent {
  from_status: string | null
  to_status: string
  event: string
  actor_type?: string
  reason: string | null
  created_at: string | null
}

export interface ExpressPickupPrintJob {
  id: string
  status: string
  error_message: string | null
  printed_at: string | null
}

export interface ExpressPickupOrderAdmin {
  id: string
  order_no: string
  status: ExpressPickupOrderStatus
  campus_id: number
  pickup_site: string
  pickup_code: string
  package_info: string | null
  package_count: number
  deliver_building: string
  deliver_address: string
  campus_address_node_id?: string | null
  campus_address_path?: string | null
  contact_name: string
  contact_phone: string
  reward_cents: number
  delivery_fee_cents?: number
  total_cents: number
  payment_method: string | null
  paid_at: string | null
  expected_at: string | null
  remark: string | null
  runner_user_id: string | null
  runner_name: string | null
  accepted_at: string | null
  picked_up_at: string | null
  delivered_at: string | null
  completed_at: string | null
  cancelled_at: string | null
  cancel_reason: string | null
  print_status: string | null
  printed_at: string | null
  created_at: string | null
  events?: ExpressPickupOrderEvent[]
  print_jobs?: ExpressPickupPrintJob[]
}

export interface ExpressPickupPagination {
  page: number
  page_size: number
  total: number
  last_page: number
}

export interface ExpressPickupRunnerAdmin {
  id: string
  campus_id: number
  status: 'pending' | 'active' | 'rejected' | 'suspended'
  real_name: string
  phone: string
  applied_at: string | null
  reviewed_at: string | null
  reject_reason: string | null
  user: { id: string; display_name: string } | null
  created_at: string | null
}

export interface ExpressPickupSettlementItemAdmin {
  id: number
  runner_user_id: number
  order_count: number
  amount_cents: number
  status: string
  paid_at: string | null
}

export interface ExpressPickupSettlementAdmin {
  id: string
  batch_no: string
  campus_id: number | null
  period_start: string
  period_end: string
  status: 'draft' | 'pending' | 'paid'
  total_cents: number
  runner_count: number
  order_count: number
  confirmed_at: string | null
  paid_at: string | null
  created_at: string | null
  items: ExpressPickupSettlementItemAdmin[]
}

export interface CampusPrinterVendorOption {
  code: 'feie' | 'daqu' | 'shangpeng'
  label: string
  ready: boolean
}

export interface CampusPrinterVariable {
  key: string
  label: string
}

export interface CampusPrinter {
  id: string
  campus_id: number
  name: string
  vendor: 'feie' | 'daqu' | 'shangpeng'
  vendor_label: string
  sn: string
  username: string | null
  secret_configured: boolean
  paper_width: number
  template: string | null
  status: 'enabled' | 'disabled'
  last_test_at: string | null
  last_test_status: string | null
  last_test_message: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CampusPrinterList {
  items: CampusPrinter[]
  vendors: CampusPrinterVendorOption[]
  variables: CampusPrinterVariable[]
  default_template: string
}

export interface CampusPrinterInput {
  campus_id?: number | null
  name: string
  vendor: CampusPrinter['vendor']
  sn: string
  username?: string | null
  secret?: string | null
  clear_secret?: boolean
  paper_width?: number
  template?: string | null
  status?: CampusPrinter['status']
}

function expressQuery(filters: Record<string, unknown>): string {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') return
    query.set(key, String(value))
  })
  return query.size ? `?${query.toString()}` : ''
}

export function listExpressPickupOrders(filters: Record<string, unknown> = {}): Promise<{ items: ExpressPickupOrderAdmin[]; pagination: ExpressPickupPagination }> {
  return adminRequest(`/admin/express-pickup/orders${expressQuery(filters)}`)
}
export function getExpressPickupOrder(id: string): Promise<ExpressPickupOrderAdmin> {
  return adminRequest(`/admin/express-pickup/orders/${encodeURIComponent(id)}`)
}
export function cancelExpressPickupOrder(id: string, reason: string): Promise<ExpressPickupOrderAdmin> {
  return adminRequest(`/admin/express-pickup/orders/${encodeURIComponent(id)}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) })
}
export function reprintExpressPickupOrder(id: string): Promise<{ job_id: string; status: string }> {
  return adminRequest(`/admin/express-pickup/orders/${encodeURIComponent(id)}/reprint`, { method: 'POST', body: JSON.stringify({}) })
}

export function listExpressPickupRunners(filters: Record<string, unknown> = {}): Promise<{ items: ExpressPickupRunnerAdmin[]; pagination: ExpressPickupPagination }> {
  return adminRequest(`/admin/express-pickup/runners${expressQuery(filters)}`)
}
export function reviewExpressPickupRunner(id: string, input: { status: 'active' | 'rejected' | 'suspended'; reason?: string }): Promise<ExpressPickupRunnerAdmin> {
  return adminRequest(`/admin/express-pickup/runners/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify(input) })
}

export function listExpressPickupSettlements(filters: Record<string, unknown> = {}): Promise<{ items: ExpressPickupSettlementAdmin[] }> {
  return adminRequest(`/admin/express-pickup/settlements${expressQuery(filters)}`)
}
export function createExpressPickupSettlement(input: { period_start: string; period_end: string }): Promise<ExpressPickupSettlementAdmin> {
  return adminRequest('/admin/express-pickup/settlements', { method: 'POST', body: JSON.stringify(input) })
}
export function confirmExpressPickupSettlement(id: string): Promise<ExpressPickupSettlementAdmin> {
  return adminRequest(`/admin/express-pickup/settlements/${encodeURIComponent(id)}/confirm`, { method: 'POST', body: JSON.stringify({}) })
}
export function payExpressPickupSettlement(id: string): Promise<ExpressPickupSettlementAdmin> {
  return adminRequest(`/admin/express-pickup/settlements/${encodeURIComponent(id)}/pay`, { method: 'POST', body: JSON.stringify({}) })
}

export function listCampusPrinters(campusId?: number | null): Promise<CampusPrinterList> {
  return adminRequest(`/admin/express-pickup/printers${expressQuery({ campus_id: campusId ?? '' })}`)
}
export function revealAdminCampusPrinterSecret(id: string): Promise<RevealedSecrets> {
  return adminRequest(`/admin/express-pickup/printers/${encodeURIComponent(id)}/reveal`, { method: 'POST', body: JSON.stringify({}) })
}
export function createCampusPrinter(input: CampusPrinterInput): Promise<CampusPrinter> {
  return adminRequest('/admin/express-pickup/printers', { method: 'POST', body: JSON.stringify(input) })
}
export function updateCampusPrinter(id: string, input: CampusPrinterInput): Promise<CampusPrinter> {
  return adminRequest(`/admin/express-pickup/printers/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteCampusPrinter(id: string): Promise<{ id: string }> {
  return adminRequest(`/admin/express-pickup/printers/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
export function testCampusPrinter(id: string): Promise<{ ok: boolean; message: string; printer: CampusPrinter }> {
  return adminRequest(`/admin/express-pickup/printers/${encodeURIComponent(id)}/test`, { method: 'POST', body: JSON.stringify({}) })
}
export function previewCampusPrinter(input: { template?: string | null; paper_width?: number; campus_id?: number | null }): Promise<{ content: string }> {
  return adminRequest('/admin/express-pickup/printers/preview', { method: 'POST', body: JSON.stringify(input) })
}

// ---------------------------------------------------------------------------
// 多门店：门店审核、门店商品监督与门店结算
// ---------------------------------------------------------------------------

export type AdminStoreStatus = 'pending' | 'active' | 'rejected' | 'suspended' | 'closed'

export const ADMIN_STORE_STATUS_OPTIONS: Array<{ value: AdminStoreStatus; label: string; color: string }> = [
  { value: 'pending', label: '待审核', color: 'processing' },
  { value: 'active', label: '营业中', color: 'success' },
  { value: 'rejected', label: '已驳回', color: 'error' },
  { value: 'suspended', label: '已暂停', color: 'warning' },
  { value: 'closed', label: '已关闭', color: 'default' },
]

export interface AdminStorePagination {
  page: number
  page_size: number
  total: number
  last_page: number
}

export interface AdminStoreOrderSummary {
  total: number
  tab_counts: Record<string, number>
  paid_cash_amount_cents: number
}

export interface AdminStoreOwner {
  id: string
  nickname: string
  phone: string | null
  status: string
}

export interface AdminStoreCredentialStatus {
  has_business_license: boolean
  has_food_license: boolean
  has_environment: boolean
  expiring_soon: boolean
}

export interface AdminStore {
  id: string
  name: string
  logo_url: string | null
  description: string | null
  tags: string[]
  is_recommended: boolean
  is_visible: boolean
  is_pinned: boolean
  is_good_store: boolean
  heat: number
  sort_weight: number
  business_status: 'open' | 'resting'
  announcement: string | null
  min_order_amount: number
  package_fee_amount: number
  delivery_minutes: number
  delivery_radius_meters: number
  support_delivery: boolean
  support_pickup: boolean
  service_phone: string | null
  license_no: string | null
  license_expire_at: string | null
  food_license_no: string | null
  food_license_expire_at: string | null
  business_license_url: string | null
  food_license_url: string | null
  environment_images: string[]
  credentials_updated_at: string | null
  credential_status: AdminStoreCredentialStatus
  rating_avg: number
  rating_count: number
  monthly_sales: number
  license_expiring: boolean
  contact_phone: string | null
  address: string | null
  business_hours: string | null
  status: AdminStoreStatus
  reject_reason: string | null
  commission_rate_bps: number
  shipping_fee_amount: number
  free_shipping_threshold: number | null
  campus_id: number | null
  campus_name: string | null
  owner: AdminStoreOwner | null
  product_count: number
  applied_at: string | null
  reviewed_at: string | null
  created_at: string | null
}

export interface AdminStoreStatsSummary {
  gross_amount: number
  refunded_amount: number
  fee_amount: number
  net_amount: number
  valid_order_count: number
  invalid_order_count: number
  avg_order_amount: number
  merchant_income: number
}

export interface AdminStoreStats {
  summary: AdminStoreStatsSummary
  trend: Array<{ date: string; gross_amount: number; order_count: number }>
  items: Array<{ product_name: string; quantity: number; gross_amount: number }>
  range: number
}

export interface AdminStoreReview {
  id: string
  rating: number
  content: string | null
  images: string[]
  is_anonymous: boolean
  nickname: string
  avatar_url: string | null
  order_no: string | null
  reply_content: string | null
  replied_at: string | null
  status: 'visible' | 'hidden'
  created_at: string | null
}

export interface AdminStoreActivity {
  id: string
  type: 'full_reduction' | 'new_customer' | 'pickup_discount'
  title: string
  threshold_amount: number
  discount_amount: number
  enabled: boolean
  running?: boolean
  starts_at: string | null
  ends_at: string | null
  created_at?: string | null
}

export interface AdminStoreCustomer {
  user_id: string
  nickname: string
  phone_masked: string | null
  order_count: number
  total_spent: number
  level: 'normal' | 'silver' | 'gold' | 'diamond'
  last_order_at: string | null
}

export interface AdminStoreMember {
  id: string
  role: string
  status: string
  nickname: string | null
  phone: string | null
  joined_at: string | null
}

export type AdminStoreStaffRole = 'manager' | 'staff' | 'cashier' | 'finance'

export interface AdminStoreStaffBinding {
  member_id: string
  store_id: string
  store_name: string
  role: AdminStoreStaffRole
  status: string
  joined_at: string | null
}

export interface AdminStoreStaff {
  user_id: string
  nickname: string | null
  phone_masked: string | null
  store_count: number
  roles: AdminStoreStaffRole[]
  stores: AdminStoreStaffBinding[]
}

export interface AdminStoreStaffListResponse {
  items: AdminStoreStaff[]
  pagination: AdminStorePagination
  store_options: Array<{ id: string; name: string; status: string; campus_id: string | null; campus_name: string | null; campus_ids: string[] }>
}

export interface AdminStoreUnbilled {
  item_count: number
  goods_amount: number
  package_fee_amount: number
  packing_fee_amount: number
  fee_discount_amount: number
  fee_refunded_amount: number
  gross_amount: number
  refunded_amount: number
  commission_amount: number
  distribution_amount: number
  net_amount: number
}

export interface AdminStoreCampus {
  campus_id: string
  campus_name: string
  status: 'active' | 'disabled'
  is_primary: boolean
  unbilled: AdminStoreUnbilled | null
}

export interface AdminStoreDetail extends AdminStore {
  members: AdminStoreMember[]
  unbilled: AdminStoreUnbilled
  campuses: AdminStoreCampus[]
  stats: AdminStoreStatsSummary
  activities: AdminStoreActivity[]
}

export interface AdminStoreListResponse {
  items: AdminStore[]
  pagination: AdminStorePagination
  owner_store_limit: number
}

export interface AdminStoreOrderItem {
  id: string
  store: { id: string | null; name: string | null }
  product_name: string
  sku_name: string | null
  options_text?: string
  quantity: number
  paid_cash_amount: number
  packing_fee_amount: number
  refunded_cash_amount: number
}

export interface AdminStoreOrderPrintState {
  eligible: boolean
  reason: string | null
  status: 'not_printed' | 'pending' | 'printed' | 'failed' | string
  job_id: string | null
  printed_at: string | null
  printer_name: string | null
  error_message: string | null
}

export interface AdminStoreOrderDelivery {
  id: string
  status: string
  status_label: string
  rider_name: string | null
  rider_phone: string | null
  last_event_at: string | null
}

export interface AdminStoreOrder {
  id: string
  order_no: string
  status: string
  status_label?: string
  fulfillment_stage?: { code: string; label: string }
  delivery?: AdminStoreOrderDelivery | null
  fulfillment_type: string
  created_at: string | null
  paid_at: string | null
  user: { id: string | null; nickname: string | null }
  store_names: string[]
  store_amount: number
  store_refunded_amount: number
  package_fee_amount: number
  packing_fee_amount: number
  item_quantity: number
  items: AdminStoreOrderItem[]
  print: AdminStoreOrderPrintState
}

export interface AdminStorePrinter {
  id: string
  store: { id: string; name: string } | null
  campus_id: number | null
  name: string
  vendor: 'feie' | 'daqu' | 'shangpeng'
  vendor_label: string
  sn: string
  username: string | null
  secret_configured: boolean
  paper_width: number
  template: string | null
  is_default: boolean
  status: 'enabled' | 'disabled'
  last_test_at: string | null
  last_test_status: string | null
  last_test_message: string | null
  created_at: string | null
  updated_at: string | null
}

export interface AdminStorePrinterList {
  items: AdminStorePrinter[]
  vendors: Array<{ code: AdminStorePrinter['vendor']; label: string; ready: boolean }>
  variables: Array<{ key: string; label: string }>
  default_template: string
}

export interface AdminStorePrinterInput {
  store_id?: string
  name: string
  vendor: AdminStorePrinter['vendor']
  sn: string
  username?: string | null
  secret?: string | null
  clear_secret?: boolean
  paper_width?: number
  template?: string | null
  status?: AdminStorePrinter['status']
  is_default?: boolean
}

export interface AdminStorePrintJob {
  id: string
  store: { id: string; name: string } | null
  printer: { id: string; name: string } | null
  order_id: string | null
  order_no: string | null
  business_type: string
  source: 'auto' | 'manual' | string
  status: 'pending' | 'printed' | 'failed' | string
  attempts: number
  error_message: string | null
  content: string
  printed_at: string | null
  created_at: string | null
}

export type AdminStoreProductStatus = 'draft' | 'on_sale' | 'off_shelf'

export const ADMIN_STORE_PRODUCT_STATUS_OPTIONS: Array<{ value: AdminStoreProductStatus; label: string; color: string }> = [
  { value: 'draft', label: '草稿', color: 'default' },
  { value: 'on_sale', label: '在售', color: 'success' },
  { value: 'off_shelf', label: '已下架', color: 'warning' },
]

export interface AdminStoreProduct {
  id: string
  name: string
  cover_url: string | null
  status: AdminStoreProductStatus
  admin_off_shelf_reason: string | null
  store: { id: string; name: string } | null
  campus: { id: string; name: string } | null
  sku_count: number
  price_from: number | null
  price_to: number | null
  created_at: string | null
}

export interface AdminStoreProductListResponse {
  items: AdminStoreProduct[]
  pagination: AdminStorePagination
}

export interface AdminStoreProductImportError {
  row: number
  message: string
}

export interface AdminStoreProductImportResult {
  created_count: number
  updated_count: number
  failed_count: number
  errors: AdminStoreProductImportError[]
  items: Array<{ id: string; name: string; action: 'created' | 'updated' }>
}

export interface AdminStoreProductBatchPayload {
  operation: 'add_toppings' | 'add_attributes' | 'update_price'
  group?: {
    name: string
    selection: 'single' | 'multi'
    min: number
    max: number
    options: Array<{ name: string; cash_amount: number }>
  }
  price_mode?: 'set' | 'delta' | 'percent'
  price_direction?: 'increase' | 'decrease'
  price_value?: number
}

export interface AdminStoreProductBatchResult {
  updated_count: number
  updated_sku_count: number
  operation: string
}

export type AdminCloudProductStatus = 'draft' | 'published' | 'archived'

export interface AdminCloudProductSku {
  id: string
  name: string
  specs: Record<string, string>
  image_url: string | null
  fulfillment_type: 'logistics' | 'no_logistics'
  weight_grams: number | null
  suggested_cash_amount: number
  status: 'active' | 'inactive'
}

export interface AdminCloudProduct {
  id: string
  name: string
  subtitle: string | null
  description: string | null
  category: string | null
  cover_url: string | null
  gallery_images: string[]
  status: AdminCloudProductStatus
  sort_weight: number
  version: number
  published_at: string | null
  archived_at: string | null
  created_at: string | null
  updated_at: string | null
  skus: AdminCloudProductSku[]
}

export interface AdminCloudProductInput {
  name: string
  subtitle?: string | null
  description?: string | null
  category?: string | null
  cover_url?: string | null
  gallery_images?: string[]
  sort_weight?: number
  status?: AdminCloudProductStatus
  version?: number
  skus: Array<{
    id?: string
    name: string
    specs?: Record<string, string>
    image_url?: string | null
    fulfillment_type: 'logistics' | 'no_logistics'
    weight_grams?: number | null
    suggested_cash_amount: number
    status?: 'active' | 'inactive'
  }>
}

export type AdminStoreSettlementStatus = 'pending' | 'confirmed' | 'paid' | 'void'

export const ADMIN_STORE_SETTLEMENT_STATUS_OPTIONS: Array<{ value: AdminStoreSettlementStatus; label: string; color: string }> = [
  { value: 'pending', label: '待确认', color: 'processing' },
  { value: 'confirmed', label: '已确认', color: 'blue' },
  { value: 'paid', label: '已打款', color: 'success' },
  { value: 'void', label: '已作废', color: 'default' },
]

export interface AdminStoreSettlement {
  id: string
  batch_no: string
  store: { id: string; name: string } | null
  campus_id: string
  campus_name: string
  period_start: string
  period_end: string
  goods_amount: number
  package_fee_amount: number
  packing_fee_amount: number
  fee_discount_amount: number
  fee_refunded_amount: number
  gross_amount: number
  refunded_amount: number
  commission_amount: number
  distribution_amount: number
  net_amount: number
  item_count: number
  status: AdminStoreSettlementStatus
  remark: string | null
  confirmed_at: string | null
  paid_at: string | null
  created_at: string | null
}

export interface AdminStoreSettlementItem {
  id: number
  order_item_id: number
  order_id: number
  goods_amount: number
  package_fee_amount: number
  packing_fee_amount: number
  fee_discount_amount: number
  fee_refunded_amount: number
  gross_amount: number
  refunded_amount: number
  commission_amount: number
  distribution_amount: number
  net_amount: number
}

export interface AdminStoreSettlementDetail extends AdminStoreSettlement {
  items: AdminStoreSettlementItem[]
}

export interface AdminStoreSettlementPreview {
  store_id: string
  campus_id: string
  campus_name: string
  period_start: string
  period_end: string
  commission_rate_bps: number
  item_count: number
  goods_amount: number
  package_fee_amount: number
  packing_fee_amount: number
  fee_discount_amount: number
  fee_refunded_amount: number
  gross_amount: number
  refunded_amount: number
  commission_amount: number
  distribution_amount: number
  net_amount: number
}

function storeQuery(filters: Record<string, unknown>): string {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') return
    query.set(key, String(value))
  })
  return query.size ? `?${query.toString()}` : ''
}

export interface AdminStoreAnalyticsSummary {
  gross_amount: number
  refunded_amount: number
  net_amount: number
  valid_order_count: number
  invalid_order_count: number
  avg_order_amount: number
}

export interface AdminStoreAnalyticsRankingItem {
  store_id: string | null
  name: string
  logo_url: string | null
  gross_amount: number
  order_count: number
}

export interface AdminStoreAnalyticsRow {
  store_id: string
  name: string
  logo_url: string | null
  status: string
  business_status: string
  order_count: number
  gross_amount: number
  refunded_amount: number
  net_amount: number
  avg_order_amount: number
  member_count: number
}

export interface AdminStoreAnalyticsOverview {
  campus: { id: string; name: string } | null
  range: { from: string; to: string; days: number }
  summary: AdminStoreAnalyticsSummary
  compare: { gross_amount: number; valid_order_count: number; avg_order_amount: number }
  stores: { total: number; active: number; resting: number; pending: number }
  orders: { pending_accept: number; pending_delivery: number; completed: number; refunding: number }
  delivery: { pending: number; delivering: number; delivered: number; exception: number }
  members: { total: number; new_today: number; repurchase_rate: number; consumption_share: number }
  trend: Array<{ date: string; gross_amount: number; order_count: number }>
  ranking: { revenue: AdminStoreAnalyticsRankingItem[]; orders: AdminStoreAnalyticsRankingItem[] }
  todos: { store_review: number; refunds: number; delivery_exceptions: number; settlements: number }
  store_rows: {
    items: AdminStoreAnalyticsRow[]
    pagination: { page: number; page_size: number; total: number; last_page: number }
  }
}

export function getAdminStoreAnalytics(filters: Record<string, unknown> = {}): Promise<AdminStoreAnalyticsOverview> {
  return adminRequest(`/admin/store-analytics/overview${storeQuery(filters)}`)
}

export function listAdminStores(filters: Record<string, unknown> = {}): Promise<AdminStoreListResponse> {
  return adminRequest(`/admin/stores${storeQuery(filters)}`)
}
export interface AdminStoreOption {
  id: string
  name: string
  campus_id: string | null
  campus_name: string | null
  campus_ids: string[]
}
export function listAdminStoreOptions(filters: { campus_id?: string; keyword?: string } = {}): Promise<{ items: AdminStoreOption[] }> {
  return adminRequest(`/admin/store-options${storeQuery(filters)}`)
}
export function updateAdminStoreOwnerLimit(ownerStoreLimit: number): Promise<{ owner_store_limit: number }> {
  return adminRequest('/admin/stores/settings', {
    method: 'PUT',
    body: JSON.stringify({ owner_store_limit: ownerStoreLimit }),
  })
}
export function listAdminStoreStaff(filters: Record<string, unknown> = {}): Promise<AdminStoreStaffListResponse> {
  return adminRequest(`/admin/store-members${storeQuery(filters)}`)
}
export function createAdminStoreStaff(payload: { phone: string; store_id: string; role: AdminStoreStaffRole }): Promise<AdminStoreStaffBinding> {
  return adminRequest('/admin/store-members', { method: 'POST', body: JSON.stringify(payload) })
}
export function bindAdminStoreStaff(payload: { user_id: string; store_id: string; role: AdminStoreStaffRole }): Promise<AdminStoreStaffBinding> {
  return adminRequest('/admin/store-members/bind', { method: 'POST', body: JSON.stringify(payload) })
}
export function unbindAdminStoreStaff(memberId: string): Promise<AdminStoreStaffBinding> {
  return adminRequest(`/admin/store-members/bindings/${encodeURIComponent(memberId)}`, { method: 'DELETE' })
}
export function deleteAdminStoreStaff(userId: string): Promise<{ user_id: string; unbound_count: number }> {
  return adminRequest(`/admin/store-members/${encodeURIComponent(userId)}`, { method: 'DELETE' })
}
export function listAdminStoreOrders(filters: { store_id?: string; status?: string; keyword?: string; created_from?: string; created_to?: string; page?: number; page_size?: number } = {}): Promise<{ items: AdminStoreOrder[]; summary: AdminStoreOrderSummary; pagination: AdminStorePagination }> {
  return adminRequest(`/admin/store-orders${storeQuery(filters)}`)
}
export function listAdminStorePrinters(filters: { store_id?: string; status?: string } = {}): Promise<AdminStorePrinterList> {
  return adminRequest(`/admin/store-printers${storeQuery(filters)}`)
}
export function createAdminStorePrinter(input: AdminStorePrinterInput): Promise<AdminStorePrinter> {
  return adminRequest('/admin/store-printers', { method: 'POST', body: JSON.stringify(input) })
}
export function updateAdminStorePrinter(id: string, input: AdminStorePrinterInput): Promise<AdminStorePrinter> {
  return adminRequest(`/admin/store-printers/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteAdminStorePrinter(id: string): Promise<{ id: string }> {
  return adminRequest(`/admin/store-printers/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
export function testAdminStorePrinter(id: string): Promise<{ ok: boolean; message: string; printer: AdminStorePrinter }> {
  return adminRequest(`/admin/store-printers/${encodeURIComponent(id)}/test`, { method: 'POST', body: JSON.stringify({}) })
}
export function revealAdminStorePrinterSecret(id: string): Promise<RevealedSecrets> {
  return adminRequest(`/admin/store-printers/${encodeURIComponent(id)}/reveal`, { method: 'POST', body: JSON.stringify({}) })
}
export function previewAdminStorePrinter(input: { template?: string | null; paper_width?: number; store_id?: string }): Promise<{ content: string }> {
  return adminRequest('/admin/store-printers/preview', { method: 'POST', body: JSON.stringify(input) })
}
export function listAdminStorePrintJobs(filters: { store_id?: string; order_no?: string; status?: string; created_from?: string; created_to?: string; page?: number; page_size?: number } = {}): Promise<{ items: AdminStorePrintJob[]; pagination: AdminStorePagination }> {
  return adminRequest(`/admin/store-print-jobs${storeQuery(filters)}`)
}
export function reprintAdminStorePrintJob(id: string): Promise<AdminStorePrintJob> {
  return adminRequest(`/admin/store-printer-jobs/${encodeURIComponent(id)}/reprint`, { method: 'POST', body: JSON.stringify({}) })
}
export function printAdminStoreOrder(orderId: string): Promise<AdminStorePrintJob> {
  return adminRequest(`/admin/store-orders/${encodeURIComponent(orderId)}/print`, { method: 'POST', body: JSON.stringify({}) })
}
export function getAdminStoreDetail(id: string): Promise<AdminStoreDetail> {
  return adminRequest(`/admin/stores/${encodeURIComponent(id)}`)
}
export function reviewAdminStore(id: string, input: { action: 'approve' | 'reject'; reason?: string; commission_rate_bps?: number }): Promise<AdminStore> {
  return adminRequest(`/admin/stores/${encodeURIComponent(id)}/review`, { method: 'POST', body: JSON.stringify(input) })
}
export function updateAdminStoreStatus(id: string, input: { action: 'suspend' | 'activate' | 'close'; reason?: string }): Promise<AdminStore> {
  return adminRequest(`/admin/stores/${encodeURIComponent(id)}/status`, { method: 'POST', body: JSON.stringify(input) })
}
export function updateAdminStoreSettings(id: string, input: Record<string, unknown>): Promise<AdminStore> {
  return adminRequest(`/admin/stores/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function batchAdminStores(ids: string[], action: 'approve' | 'visible' | 'hidden'): Promise<{ succeeded: number; skipped: number }> {
  return adminRequest('/admin/stores/batch', { method: 'POST', body: JSON.stringify({ ids, action }) })
}
export function getAdminStoreStats(id: string, range: '7' | '30' = '7'): Promise<AdminStoreStats> {
  return adminRequest(`/admin/stores/${encodeURIComponent(id)}/stats${storeQuery({ range })}`)
}
export function listAdminStoreReviews(id: string, filters: { status?: string; rating?: number; page?: number; page_size?: number } = {}): Promise<{ items: AdminStoreReview[]; summary: { rating_avg: number; rating_count: number }; pagination: AdminStorePagination }> {
  return adminRequest(`/admin/stores/${encodeURIComponent(id)}/reviews${storeQuery(filters)}`)
}
export function replyAdminStoreReview(id: string, content: string): Promise<AdminStoreReview> {
  return adminRequest(`/admin/store-reviews/${encodeURIComponent(id)}/reply`, { method: 'POST', body: JSON.stringify({ content }) })
}
export function updateAdminStoreReviewStatus(id: string, status: 'visible' | 'hidden'): Promise<AdminStoreReview> {
  return adminRequest(`/admin/store-reviews/${encodeURIComponent(id)}/status`, { method: 'POST', body: JSON.stringify({ status }) })
}
export function listAdminStoreActivities(id: string): Promise<{ items: AdminStoreActivity[] }> {
  return adminRequest(`/admin/stores/${encodeURIComponent(id)}/activities`)
}
export function createAdminStoreActivity(id: string, input: Omit<AdminStoreActivity, 'id' | 'running' | 'created_at'>): Promise<AdminStoreActivity> {
  return adminRequest(`/admin/stores/${encodeURIComponent(id)}/activities`, { method: 'POST', body: JSON.stringify(input) })
}
export function updateAdminStoreActivity(activityId: string, input: Partial<Omit<AdminStoreActivity, 'id' | 'running' | 'created_at'>>): Promise<AdminStoreActivity> {
  return adminRequest(`/admin/store-activities/${encodeURIComponent(activityId)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteAdminStoreActivity(activityId: string): Promise<null> {
  return adminRequest(`/admin/store-activities/${encodeURIComponent(activityId)}`, { method: 'DELETE' })
}
export function listAdminStoreCustomers(id: string, filters: { keyword?: string; level?: string; page?: number; page_size?: number } = {}): Promise<{ items: AdminStoreCustomer[]; pagination: AdminStorePagination }> {
  return adminRequest(`/admin/stores/${encodeURIComponent(id)}/customers${storeQuery(filters)}`)
}
export function updateAdminStoreCampus(storeId: string, campusId: string, action: 'enable' | 'disable'): Promise<Omit<AdminStoreCampus, 'unbilled'>> {
  return adminRequest(`/admin/stores/${encodeURIComponent(storeId)}/campuses/${encodeURIComponent(campusId)}`, { method: 'POST', body: JSON.stringify({ action }) })
}

export function listAdminStoreProducts(filters: Record<string, unknown> = {}): Promise<AdminStoreProductListResponse> {
  return adminRequest(`/admin/store-products${storeQuery(filters)}`)
}
export function updateAdminStoreProductStatus(id: string, input: { action: 'off_shelf' | 'clear_block'; reason?: string }): Promise<{ id: string; status: AdminStoreProductStatus; admin_off_shelf_reason: string | null }> {
  return adminRequest(`/admin/store-products/${encodeURIComponent(id)}/status`, { method: 'POST', body: JSON.stringify(input) })
}
export function batchAdminStoreProductStatus(productIds: string[], input: { action: 'off_shelf' | 'clear_block'; reason?: string }): Promise<{ total: number; succeeded: number; skipped: number; errors: string[] }> {
  return adminRequest('/admin/store-products/batch-status', { method: 'POST', body: JSON.stringify({ product_ids: productIds, ...input }) })
}

export function downloadAdminStoreProductTemplate(format: 'xlsx' | 'csv' = 'xlsx'): Promise<Blob> {
  return requestBlob(`/admin/store-products/import-template?format=${format}`)
}

export function importAdminStoreProducts(storeId: string, file: File, publish: boolean): Promise<AdminStoreProductImportResult> {
  const body = new FormData()
  body.append('store_id', storeId)
  body.append('file', file)
  body.append('publish', publish ? '1' : '0')

  return adminRequest('/admin/store-products/import', { method: 'POST', body })
}

export interface AdminStoreBulkImportError {
  row: number
  message: string
}

export interface AdminStoreBulkImportResult {
  batch_id: string
  created_count: number
  failed_count: number
  errors: AdminStoreBulkImportError[]
  items: Array<{ id: string; name: string; owner_phone: string; manager_count: number }>
}

export function downloadAdminStoreImportTemplate(format: 'xlsx' | 'csv' = 'xlsx'): Promise<Blob> {
  return requestBlob(`/admin/stores/import-template?format=${format}`)
}

export function importAdminStores(file: File): Promise<AdminStoreBulkImportResult> {
  const body = new FormData()
  body.append('file', file)

  return adminRequest('/admin/stores/import', { method: 'POST', body })
}

export function batchAdminStoreProducts(storeId: string, productIds: string[], payload: AdminStoreProductBatchPayload): Promise<AdminStoreProductBatchResult> {
  return adminRequest('/admin/store-products/batch', {
    method: 'POST',
    body: JSON.stringify({ store_id: storeId, product_ids: productIds, ...payload }),
  })
}

export function listAdminCloudProducts(filters: { status?: string; keyword?: string; page?: number; page_size?: number } = {}): Promise<{ items: AdminCloudProduct[]; pagination: AdminStorePagination }> {
  return adminRequest(`/admin/cloud-products${storeQuery(filters)}`)
}
export function getAdminCloudProduct(id: string): Promise<AdminCloudProduct> {
  return adminRequest(`/admin/cloud-products/${encodeURIComponent(id)}`)
}
export function createAdminCloudProduct(input: AdminCloudProductInput): Promise<AdminCloudProduct> {
  return adminRequest('/admin/cloud-products', { method: 'POST', body: JSON.stringify(input) })
}
export function updateAdminCloudProduct(id: string, input: AdminCloudProductInput): Promise<AdminCloudProduct> {
  return adminRequest(`/admin/cloud-products/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function updateAdminCloudProductStatus(id: string, action: 'publish' | 'archive' | 'draft'): Promise<AdminCloudProduct> {
  return adminRequest(`/admin/cloud-products/${encodeURIComponent(id)}/status`, { method: 'POST', body: JSON.stringify({ action }) })
}

export function listAdminStoreSettlements(filters: { status?: string; store_id?: string; campus_id?: string; page?: number; page_size?: number } = {}): Promise<{ items: AdminStoreSettlement[]; pagination: AdminStorePagination }> {
  return adminRequest(`/admin/store-settlements${storeQuery(filters)}`)
}
export function getAdminStoreSettlement(id: string): Promise<AdminStoreSettlementDetail> {
  return adminRequest(`/admin/store-settlements/${encodeURIComponent(id)}`)
}
export function previewAdminStoreSettlement(storeId: string, input: { period_start: string; period_end: string }, campusId?: string): Promise<AdminStoreSettlementPreview> {
  return adminRequest(`/admin/stores/${encodeURIComponent(storeId)}/settlement-preview${storeQuery({ ...input, campus_id: campusId })}`)
}
export function createAdminStoreSettlement(storeId: string, input: { period_start: string; period_end: string; remark?: string }, campusId?: string): Promise<AdminStoreSettlement> {
  return adminRequest(`/admin/stores/${encodeURIComponent(storeId)}/settlements`, { method: 'POST', body: JSON.stringify({ ...input, campus_id: campusId }) })
}
export function confirmAdminStoreSettlement(id: string): Promise<AdminStoreSettlement> {
  return adminRequest(`/admin/store-settlements/${encodeURIComponent(id)}/confirm`, { method: 'POST', body: JSON.stringify({}) })
}
export function payAdminStoreSettlement(id: string): Promise<AdminStoreSettlement> {
  return adminRequest(`/admin/store-settlements/${encodeURIComponent(id)}/pay`, { method: 'POST', body: JSON.stringify({}) })
}

export interface PaymentSceneChannel {
  channel: string
  enabled: boolean
  is_default: boolean
  sort_order: number
  label: string
  subtitle: string
  unavailable_reason: string
  default_label: string
  global_enabled?: boolean
  global_reason?: string | null
}

export interface PaymentScene {
  scene: string
  name: string
  channels: PaymentSceneChannel[]
}

export interface PaymentCashierTemplate {
  brand_name: string
  payment_description: string
  footer_tip: string
}

export function getPaymentScenes(): Promise<{ scenes: PaymentScene[] }> {
  return adminRequest('/admin/payment-center/scenes')
}
export function savePaymentScene(scene: string, input: { channels: Array<Omit<PaymentSceneChannel, 'default_label'>> } & Record<string, unknown>): Promise<PaymentScene> {
  return adminRequest(`/admin/payment-center/scenes/${encodeURIComponent(scene)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function getPaymentCashier(): Promise<PaymentCashierTemplate> {
  return adminRequest('/admin/payment-center/cashier')
}
export function savePaymentCashier(input: PaymentCashierTemplate & Record<string, unknown>): Promise<PaymentCashierTemplate> {
  return adminRequest('/admin/payment-center/cashier', { method: 'PUT', body: JSON.stringify(input) })
}

export interface SaobeiSettingsSnapshot {
  driver: 'local' | 'saobei'
  mode: 'split' | 'normal'
  inst_no: string
  merchant_no: string
  terminal_id: string
  terminal_key: { configured: boolean; masked: string | null }
  brand_no: string
  split_channel: string
  platform_account_no: string
  notify_url: string
  refund_notify_url: string
  split_enabled: boolean
  enabled: boolean
  timeout_seconds: number
  degrade_days: number
  last_tested_at: string | null
  last_test_status: string | null
  last_test_message: string | null
  ready: boolean
}

export function getSaobeiSettings(): Promise<SaobeiSettingsSnapshot> {
  return adminRequest('/admin/saobei/settings')
}
export function saveSaobeiSettings(input: Record<string, unknown>): Promise<SaobeiSettingsSnapshot> {
  return adminRequest('/admin/saobei/settings', { method: 'PUT', body: JSON.stringify(input) })
}
export function testSaobeiSettings(): Promise<SaobeiSettingsSnapshot> {
  return adminRequest('/admin/saobei/settings/test', { method: 'POST', body: JSON.stringify({}) })
}

export interface SaobeiSplitItem {
  id: number
  role: string
  owner_type: string
  owner_id: number | null
  amount_cents: number
  ratio_bps: number
  status: string
  wallet_fallback: boolean
  fallback_reason: string | null
}
export interface SaobeiSplitPlan {
  id: string
  payment_id: number
  business_type: string
  business_id: number
  status: string
  total_cents: number
  platform_cents: number
  retry_count: number
  next_retry_at: string | null
  degrade_reason: string | null
  frozen_at: string | null
  settled_at: string | null
  provider_split_no: string | null
  provider_finish_no: string | null
  items: SaobeiSplitItem[]
  created_at: string | null
}
export interface SaobeiSplitList {
  items: SaobeiSplitPlan[]
  stats: Record<string, number>
  pagination: { page: number; page_size: number; total: number }
}
export function getSaobeiSplitPlans(params: { status?: string; business_type?: string; keyword?: string; page?: number }): Promise<SaobeiSplitList> {
  const query = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  const suffix = query.toString() ? `?${query.toString()}` : ''
  return adminRequest(`/admin/saobei/split-plans${suffix}`)
}
export function retrySaobeiSplitPlan(id: string): Promise<SaobeiSplitPlan> {
  return adminRequest(`/admin/saobei/split-plans/${encodeURIComponent(id)}/retry`, { method: 'POST', body: JSON.stringify({}) })
}
export function markSaobeiSplitPlanManual(id: string, reason: string): Promise<SaobeiSplitPlan> {
  return adminRequest(`/admin/saobei/split-plans/${encodeURIComponent(id)}/manual`, { method: 'POST', body: JSON.stringify({ reason }) })
}

export interface SaobeiAccountRow {
  id: string
  owner_type: string
  owner_id: number | null
  cbk_account_no: string
  account_name: string | null
  channel: string
  status: string
  verified_at: string | null
  remark: string | null
  updated_at: string | null
}
export function getSaobeiAccounts(params: { owner_type?: string; status?: string; keyword?: string; page?: number } = {}): Promise<{ items: SaobeiAccountRow[]; pagination: { page: number; page_size: number; total: number } }> {
  const query = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  const suffix = query.toString() ? `?${query.toString()}` : ''
  return adminRequest(`/admin/saobei/accounts${suffix}`)
}
export function saveSaobeiAccount(input: Record<string, unknown>): Promise<SaobeiAccountRow> {
  return adminRequest('/admin/saobei/accounts', { method: 'POST', body: JSON.stringify(input) })
}
export function updateSaobeiAccount(id: string, input: Record<string, unknown>): Promise<SaobeiAccountRow> {
  return adminRequest(`/admin/saobei/accounts/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}

export interface SaobeiSplitRatio {
  role_code: string
  bps: number
  enabled: boolean
}
export function getSaobeiSplitRatios(): Promise<{ items: SaobeiSplitRatio[]; defaults: Record<string, number> }> {
  return adminRequest('/admin/saobei/split-plans/ratios')
}
export function saveSaobeiSplitRatios(items: SaobeiSplitRatio[]): Promise<{ items: SaobeiSplitRatio[]; defaults: Record<string, number> }> {
  return adminRequest('/admin/saobei/split-plans/ratios', { method: 'PUT', body: JSON.stringify({ items }) })
}

// ---- CPS/代购 ----
export interface CpsOverview {
  today_order_count: number
  today_paid_amount_cents: number
  today_commission_cents: number
  pending_settlement_cents: number
  total_order_count: number
  total_commission_cents: number
  business_count: number
  link_count: number
  settlement_count: number
  proxy_order_count: number
  proxy_goods_count: number
  callback_count: number
}

export interface CpsSettingsSnapshot {
  enabled: boolean
  mode: 'live' | 'mock'
  app_key: string
  app_secret: { configured: boolean; masked: string | null }
  promotion_id: string
  base_url: string
  alliance_base_url: string
  timeout_seconds: number
  ready: boolean
  callback_url: string
  last_tested_at: string | null
  last_test_result: string | null
}

export interface CpsBusinessRow {
  id: number
  platform_code: string
  name: string
  type: string | null
  group: string | null
  status: string
  synced_at: string | null
}

export interface CpsPromotionRow {
  id: number
  promotion_id: string
  name: string
  biz: string | null
  status: string
  remark: string | null
  created_at: string | null
}

export interface CpsLinkRow {
  id: number
  promotion_id: string | null
  biz: string | null
  link_type: string
  title: string | null
  item_id: string | null
  origin_url: string
  promotion_url: string
  created_at: string | null
}

export interface CpsOrderRow {
  id: number
  platform_order_no: string
  biz: string | null
  platform: string | null
  title: string | null
  paid_amount_cents: number
  commission_cents: number
  settle_status: string
  status: string
  ordered_at: string | null
  settled_at: string | null
  synced_at: string | null
}

export interface CpsSettlementRow {
  id: number
  settlement_no: string
  platform: string | null
  order_count: number
  amount_cents: number
  status: string
  settled_at: string | null
  synced_at: string | null
}

export interface CpsCallbackRow {
  id: number
  event_id: string | null
  business: string | null
  event_type: string | null
  status: string
  retry_count: number
  message: string | null
  received_at: string | null
  processed_at: string | null
}

export interface CpsProxyGoodsRow {
  id: number
  name: string
  source_platform: string | null
  source_item_id: string | null
  image_url: string | null
  description: string | null
  price_cents: number
  service_fee_cents: number
  status: string
  created_at: string | null
}

export interface CpsProxyOrderRow {
  id: number
  order_no: string
  goods_name: string
  price_cents: number
  service_fee_cents: number
  total_cents: number
  status: string
  receiver_name: string | null
  receiver_phone: string | null
  receiver_address: string | null
  remark: string | null
  created_at: string | null
}

export interface CpsPaged<T> {
  items: T[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
}

export interface CpsOrderSummary {
  total: number
  tab_counts: Record<string, number>
  pending_commission_cents: number
}

function cpsQuery(params: Record<string, string | number | undefined>): string {
  const query = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return query.toString() ? `?${query.toString()}` : ''
}

export function getCpsOverview(): Promise<CpsOverview> {
  return adminRequest('/admin/cps/overview')
}
export function getCpsSettings(): Promise<CpsSettingsSnapshot> {
  return adminRequest('/admin/cps/settings')
}
export function updateCpsSettings(input: Record<string, unknown>): Promise<CpsSettingsSnapshot> {
  return adminRequest('/admin/cps/settings', { method: 'PUT', body: JSON.stringify({ ...input, reason: String(input.reason ?? '后台更新 CPS 配置') }) })
}
export function testCpsSettings(): Promise<{ ok: boolean; message: string; business_count: number }> {
  return adminRequest('/admin/cps/settings/test', { method: 'POST' })
}
export function listCpsBusinesses(params: { keyword?: string; group?: string; page?: number; page_size?: number } = {}): Promise<CpsPaged<CpsBusinessRow>> {
  return adminRequest(`/admin/cps/businesses${cpsQuery(params)}`)
}
export function syncCpsBusinesses(): Promise<{ synced: number }> {
  return adminRequest('/admin/cps/businesses/sync', { method: 'POST' })
}
export function listCpsPromotions(params: { keyword?: string; page?: number; page_size?: number } = {}): Promise<CpsPaged<CpsPromotionRow>> {
  return adminRequest(`/admin/cps/promotions${cpsQuery(params)}`)
}
export function createCpsPromotion(input: Record<string, unknown>): Promise<CpsPromotionRow> {
  return adminRequest('/admin/cps/promotions', { method: 'POST', body: JSON.stringify(input) })
}
export function updateCpsPromotion(id: number, input: Record<string, unknown>): Promise<CpsPromotionRow> {
  return adminRequest(`/admin/cps/promotions/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteCpsPromotion(id: number): Promise<null> {
  return adminRequest(`/admin/cps/promotions/${id}`, { method: 'DELETE' })
}
export function listCpsLinks(params: { keyword?: string; biz?: string; page?: number; page_size?: number } = {}): Promise<CpsPaged<CpsLinkRow>> {
  return adminRequest(`/admin/cps/links${cpsQuery(params)}`)
}
export function createCpsLink(input: Record<string, unknown>): Promise<CpsLinkRow> {
  return adminRequest('/admin/cps/links', { method: 'POST', body: JSON.stringify(input) })
}
export function listCpsOrders(params: { settle_status?: string; keyword?: string; page?: number; page_size?: number } = {}): Promise<CpsPaged<CpsOrderRow> & { summary: CpsOrderSummary }> {
  return adminRequest(`/admin/cps/orders${cpsQuery(params)}`)
}
export function syncCpsOrders(input: Record<string, unknown> = {}): Promise<{ synced: number }> {
  return adminRequest('/admin/cps/orders/sync', { method: 'POST', body: JSON.stringify(input) })
}
export function listCpsSettlements(params: { status?: string; page?: number; page_size?: number } = {}): Promise<CpsPaged<CpsSettlementRow>> {
  return adminRequest(`/admin/cps/settlements${cpsQuery(params)}`)
}
export function syncCpsSettlements(input: Record<string, unknown> = {}): Promise<{ synced: number }> {
  return adminRequest('/admin/cps/settlements/sync', { method: 'POST', body: JSON.stringify(input) })
}
export function listCpsCallbacks(params: { status?: string; page?: number; page_size?: number } = {}): Promise<CpsPaged<CpsCallbackRow>> {
  return adminRequest(`/admin/cps/callbacks${cpsQuery(params)}`)
}
export function listCpsProxyGoods(params: { keyword?: string; status?: string; page?: number; page_size?: number } = {}): Promise<CpsPaged<CpsProxyGoodsRow>> {
  return adminRequest(`/admin/cps/proxy/goods${cpsQuery(params)}`)
}
export function createCpsProxyGoods(input: Record<string, unknown>): Promise<CpsProxyGoodsRow> {
  return adminRequest('/admin/cps/proxy/goods', { method: 'POST', body: JSON.stringify(input) })
}
export function updateCpsProxyGoods(id: number, input: Record<string, unknown>): Promise<CpsProxyGoodsRow> {
  return adminRequest(`/admin/cps/proxy/goods/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function deleteCpsProxyGoods(id: number): Promise<null> {
  return adminRequest(`/admin/cps/proxy/goods/${id}`, { method: 'DELETE' })
}
export function listCpsProxyOrders(params: { keyword?: string; status?: string; page?: number; page_size?: number } = {}): Promise<CpsPaged<CpsProxyOrderRow>> {
  return adminRequest(`/admin/cps/proxy/orders${cpsQuery(params)}`)
}
export function updateCpsProxyOrder(id: number, input: Record<string, unknown>): Promise<CpsProxyOrderRow> {
  return adminRequest(`/admin/cps/proxy/orders/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}

// ─────────────────────────────────────────────────────────────────────────────
// 连锁店：连锁品牌（跨校区复制）与餐饮公司（同校区档口归组）汇总结算
// ─────────────────────────────────────────────────────────────────────────────

export interface ChainSettlementSummary {
  gross_amount: number
  refunded_amount: number
  net_amount: number
  commission_amount: number
  distribution_amount: number
  item_count: number
  settlement_count: number
  pending_count: number
  confirmed_count: number
  paid_count: number
}

export interface ChainBreakdownRow {
  dimension_id: number
  label: string
  gross_amount: number
  net_amount: number
  commission_amount: number
  settlement_count: number
}

export interface ChainBrandStore {
  id: string
  name: string
  is_template?: boolean
  products_count: number
  status: string
  business_status: string
  campus: { id: string; name: string } | null
  chain_brand?: { id: string; name: string } | null
  created_at: string | null
}

export interface ChainBrand {
  id: string
  name: string
  logo_url: string | null
  description: string | null
  contact_name: string | null
  contact_phone: string | null
  status: 'active' | 'suspended'
  commission_rate_bps: number | null
  commission_rate: number | null
  template_store_id: number | null
  template_store: { id: string; name: string } | null
  owner_user_id: number | null
  created_at: string | null
  updated_at: string | null
  stores_count?: number
  campus_count?: number
  month_gross_amount?: number
}

export interface ChainBrandDetail {
  brand: ChainBrand
  template_store: { id: string; name: string; campus: { id: string; name: string } | null; products_count: number } | null
  stores: ChainBrandStore[]
  summary: ChainSettlementSummary
  campus_breakdown: ChainBreakdownRow[]
}

export interface ChainSettlementItem {
  id: string
  batch_no: string
  store: { id: string; name: string } | null
  campus: { id: string; name: string } | null
  period_start: string | null
  period_end: string | null
  gross_amount: number
  refunded_amount: number
  net_amount: number
  commission_amount: number
  distribution_amount: number
  item_count: number
  status: string
  confirmed_at: string | null
  paid_at: string | null
  created_at: string | null
}

export interface ChainSettlementsResponse {
  summary: ChainSettlementSummary
  campus_breakdown?: ChainBreakdownRow[]
  store_breakdown?: ChainBreakdownRow[]
  items: ChainSettlementItem[]
  pagination: AdminStorePagination
}

export interface ChainBrandCloneLog {
  id: number
  status: string
  source_store: { id: string; name: string } | null
  new_store: { id: string; name: string } | null
  target_campus: { id: string; name: string } | null
  error_message: string | null
  admin: { id: number; name: string } | null
  created_at: string | null
}

export interface CateringCompany {
  id: string
  name: string
  campus_id: number
  contact_name: string | null
  contact_phone: string | null
  license_no: string | null
  license_expire_at: string | null
  status: 'active' | 'suspended'
  created_at: string | null
  updated_at: string | null
  campus?: { id: string; name: string } | null
  stores_count?: number
  month_gross_amount?: number
  pending_amount?: number
}

export interface CateringCompanyDetail {
  company: CateringCompany
  stores: ChainBrandStore[]
  summary: ChainSettlementSummary
  store_breakdown: ChainBreakdownRow[]
}

const chainQuery = (filters: Record<string, unknown>): string => {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') return
    query.set(key, String(value))
  })
  return query.size ? `?${query.toString()}` : ''
}

export function listChainBrands(filters: { keyword?: string; status?: string; page?: number; page_size?: number } = {}): Promise<{ items: ChainBrand[]; pagination: AdminStorePagination }> {
  return adminRequest(`/admin/chain-brands${chainQuery(filters)}`)
}
export function createChainBrand(input: Record<string, unknown>): Promise<ChainBrand> {
  return adminRequest('/admin/chain-brands', { method: 'POST', body: JSON.stringify(input) })
}
export function getChainBrand(id: string): Promise<ChainBrandDetail> {
  return adminRequest(`/admin/chain-brands/${encodeURIComponent(id)}`)
}
export function updateChainBrand(id: string, input: Record<string, unknown>): Promise<ChainBrand> {
  return adminRequest(`/admin/chain-brands/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function cloneChainBrand(id: string, input: { target_campus_id: string; new_store_name: string; copy?: Record<string, boolean> }): Promise<{ store: { id: string; name: string }; campus: { id: string; name: string } }> {
  return adminRequest(`/admin/chain-brands/${encodeURIComponent(id)}/clone`, { method: 'POST', body: JSON.stringify(input) })
}
export function listChainBrandStores(id: string): Promise<{ items: ChainBrandStore[] }> {
  return adminRequest(`/admin/chain-brands/${encodeURIComponent(id)}/stores`)
}
export function getChainBrandSettlements(id: string, filters: Record<string, unknown> = {}): Promise<ChainSettlementsResponse> {
  return adminRequest(`/admin/chain-brands/${encodeURIComponent(id)}/settlements${chainQuery(filters)}`)
}
export function exportChainBrandSettlements(id: string, filters: Record<string, unknown> = {}): Promise<Blob> {
  return requestBlob(`/admin/chain-brands/${encodeURIComponent(id)}/settlements/export${chainQuery(filters)}`)
}
export function listChainBrandCloneLogs(id: string): Promise<{ items: ChainBrandCloneLog[] }> {
  return adminRequest(`/admin/chain-brands/${encodeURIComponent(id)}/clone-logs`)
}

export function listCateringCompanies(filters: { keyword?: string; status?: string; campus_id?: string; page?: number; page_size?: number } = {}): Promise<{ items: CateringCompany[]; pagination: AdminStorePagination }> {
  return adminRequest(`/admin/catering-companies${chainQuery(filters)}`)
}
export function createCateringCompany(input: Record<string, unknown>): Promise<CateringCompany> {
  return adminRequest('/admin/catering-companies', { method: 'POST', body: JSON.stringify(input) })
}
export function getCateringCompany(id: string): Promise<CateringCompanyDetail> {
  return adminRequest(`/admin/catering-companies/${encodeURIComponent(id)}`)
}
export function updateCateringCompany(id: string, input: Record<string, unknown>): Promise<CateringCompany> {
  return adminRequest(`/admin/catering-companies/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function assignCateringCompanyStore(companyId: string, storeId: string): Promise<{ company: { id: string; name: string }; store: { id: string; name: string } }> {
  return adminRequest(`/admin/catering-companies/${encodeURIComponent(companyId)}/stores`, { method: 'POST', body: JSON.stringify({ store_id: storeId }) })
}
export function removeCateringCompanyStore(companyId: string, storeId: string): Promise<null> {
  return adminRequest(`/admin/catering-companies/${encodeURIComponent(companyId)}/stores/${encodeURIComponent(storeId)}`, { method: 'DELETE' })
}
export function getCateringCompanySettlements(id: string, filters: Record<string, unknown> = {}): Promise<ChainSettlementsResponse> {
  return adminRequest(`/admin/catering-companies/${encodeURIComponent(id)}/settlements${chainQuery(filters)}`)
}
export function exportCateringCompanySettlements(id: string, filters: Record<string, unknown> = {}): Promise<Blob> {
  return requestBlob(`/admin/catering-companies/${encodeURIComponent(id)}/settlements/export${chainQuery(filters)}`)
}

/* ---------------- 卡密自动发货 ---------------- */

export interface AdminCardKeyPool {
  sku_id: string
  sku_name: string
  product_name: string | null
  fulfillment_type: string
  status: string
  copy_template: string | null
  delivery_note: string | null
  available_count: number
  sold_count: number
  voided_count: number
  total_count: number
  last_imported_at: string | null
}

export interface AdminCardKeyField {
  field_key: string
  field_label: string
  is_sensitive: boolean
  include_in_copy_all: boolean
}

export interface AdminCardKeyStock {
  stock_id: string
  name: string
  available_count: number
  sold_count: number
  voided_count: number
  total_count: number
  last_imported_at: string | null
}

export interface AdminCardKeyBatch {
  id: string
  batch_no: string
  source_type: string
  source_name: string | null
  field_names: string[] | null
  total_count: number
  available_count: number
  sold_count: number
  voided_count: number
  status: string
  imported_by_name: string | null
  revoked_by_name: string | null
  revoked_at: string | null
  note: string | null
  sku_id: string | null
  created_at: string | null
}

export interface AdminCardKeyItem {
  id: string
  masked_preview: string
  status: string
  order_id: number | null
  batch_id: number | null
  sold_at: string | null
  voided_at: string | null
  void_reason: string | null
  created_at: string | null
}

export interface AdminCardKeyDetail {
  sku: { sku_id: string; sku_name: string; copy_template: string | null; delivery_note: string | null }
  stock: AdminCardKeyStock | null
  fields: AdminCardKeyField[]
  batches: AdminCardKeyBatch[]
}

export interface AdminCardKeyImportResult {
  batch: AdminCardKeyBatch
  imported: number
  duplicates: number
  invalid: number
  fields: AdminCardKeyField[]
  sku_id: string
}

export interface AdminCardKeyFieldInput {
  fields: Array<{ field_key: string; field_label?: string | null; is_sensitive?: boolean; include_in_copy_all?: boolean }>
  copy_template?: string | null
  delivery_note?: string | null
}

export function listAdminCardKeys(keyword?: string): Promise<{ items: AdminCardKeyPool[] }> {
  const qs = keyword ? `?keyword=${encodeURIComponent(keyword)}` : ''
  return adminRequest(`/admin/card-keys${qs}`)
}

export function getAdminCardKey(skuId: string): Promise<AdminCardKeyDetail> {
  return adminRequest(`/admin/card-keys/${encodeURIComponent(skuId)}`)
}

export function updateAdminCardKeyFields(skuId: string, input: AdminCardKeyFieldInput): Promise<{ fields: AdminCardKeyField[] }> {
  return adminRequest(`/admin/card-keys/${encodeURIComponent(skuId)}/fields`, { method: 'PUT', body: JSON.stringify(input) })
}

export function importAdminCardKeys(skuId: string, file: File, note?: string): Promise<AdminCardKeyImportResult> {
  const body = new FormData()
  body.append('file', file)
  if (note) body.append('note', note)
  return adminRequest(`/admin/card-keys/${encodeURIComponent(skuId)}/import`, { method: 'POST', body })
}

export function importAdminCardKeysText(skuId: string, text: string, note?: string): Promise<AdminCardKeyImportResult> {
  return adminRequest(`/admin/card-keys/${encodeURIComponent(skuId)}/import-text`, {
    method: 'POST',
    body: JSON.stringify({ text, note: note ?? null }),
  })
}

export function downloadAdminCardKeyTemplate(skuId: string): Promise<Blob> {
  return adminRequestBlob(`/admin/card-keys/${encodeURIComponent(skuId)}/template`)
}

export function listAdminCardKeyItems(skuId: string, filters: { status?: string; page?: number; page_size?: number } = {}): Promise<{ items: AdminCardKeyItem[]; pagination: AdminStorePagination }> {
  const query = new URLSearchParams()
  if (filters.status) query.set('status', filters.status)
  query.set('page', String(filters.page ?? 1))
  query.set('page_size', String(filters.page_size ?? 20))
  return adminRequest(`/admin/card-keys/${encodeURIComponent(skuId)}/items?${query.toString()}`)
}

export function voidAdminCardKeyItem(itemId: string, reason: string): Promise<{ item: AdminCardKeyItem }> {
  return adminRequest(`/admin/card-key-items/${encodeURIComponent(itemId)}/void`, { method: 'POST', body: JSON.stringify({ reason }) })
}

/** 解密查看卡密明文：confirmed 仅在管理员完成近期核验后传 true，由调用方负责。 */
export function revealAdminCardKeyItem(itemId: string, reason: string, confirmed: boolean): Promise<{ item: string; fields: Record<string, string> }> {
  return adminRequest(`/admin/card-key-items/${encodeURIComponent(itemId)}/reveal`, { method: 'POST', body: JSON.stringify({ confirmed, reason }) })
}

export function listAdminCardKeyBatches(filters: { status?: string; keyword?: string; page?: number; page_size?: number } = {}): Promise<{ items: AdminCardKeyBatch[]; pagination: AdminStorePagination }> {
  const query = new URLSearchParams()
  if (filters.status) query.set('status', filters.status)
  if (filters.keyword) query.set('keyword', filters.keyword)
  query.set('page', String(filters.page ?? 1))
  query.set('page_size', String(filters.page_size ?? 20))
  return adminRequest(`/admin/card-key-batches?${query.toString()}`)
}

export function revokeAdminCardKeyBatch(batchId: string, note?: string): Promise<{ batch: AdminCardKeyBatch }> {
  return adminRequest(`/admin/card-key-batches/${encodeURIComponent(batchId)}/revoke`, { method: 'POST', body: JSON.stringify({ note: note ?? null }) })
}

export interface AdminCardKeyAuditLog {
  id: string
  action: string
  actor_type: string
  actor_name: string | null
  detail: Record<string, unknown> | null
  ip: string | null
  created_at: string | null
}

export interface AdminCardKeyViewLog {
  item_id: number
  order_id: number | null
  viewer_type: string
  viewer_id: number | null
  view_type: string
  created_at: string | null
}

export function listAdminCardKeyAuditLogs(filters: { action?: string; page?: number; page_size?: number } = {}): Promise<{ items: AdminCardKeyAuditLog[]; pagination: AdminStorePagination }> {
  const query = new URLSearchParams()
  if (filters.action) query.set('action', filters.action)
  query.set('page', String(filters.page ?? 1))
  query.set('page_size', String(filters.page_size ?? 20))
  return adminRequest(`/admin/card-key-audit-logs?${query.toString()}`)
}

export function listAdminCardKeyViewLogs(filters: { page?: number; page_size?: number } = {}): Promise<{ items: AdminCardKeyViewLog[]; pagination: AdminStorePagination }> {
  const query = new URLSearchParams()
  query.set('page', String(filters.page ?? 1))
  query.set('page_size', String(filters.page_size ?? 20))
  return adminRequest(`/admin/card-key-view-logs?${query.toString()}`)
}
