import { apiRequest } from '@/api/http'
import { buildQueryString } from '@/utils/query'

export type CommunityAdScene = 'post_pin' | 'community_ad'
export type CommunityPromotionPaymentMethod = 'wallet' | 'wechat' | 'saobei'

export type CommunityAdCampaignStatus =
  | 'pending_payment'
  | 'pending_review'
  | 'rejected'
  | 'queued'
  | 'running'
  | 'finished'
  | 'cancelled'

export interface CommunityWechatPayPayload {
  kind?: 'mini_program' | 'jsapi' | 'mweb' | 'saobei_mini' | 'saobei_jsapi' | 'saobei_h5'
  appId?: string
  timeStamp?: string
  nonceStr?: string
  package?: string
  signType?: string
  paySign?: string
  sandbox?: boolean
  mweb_url?: string
  pay_url?: string
}

export interface CommunityAdPackageItem {
  id: string
  name: string
  days: number
  price_cents: number
}

export interface CommunityPaymentCapability {
  enabled: boolean
  reason: string | null
}

export interface CommunityPaymentCapabilities {
  wallet: CommunityPaymentCapability
  wechat: CommunityPaymentCapability
  saobei?: CommunityPaymentCapability
}

export interface CommunityAdPackageResult {
  scene: CommunityAdScene
  items: CommunityAdPackageItem[]
  payment: CommunityPaymentCapabilities
}

export interface CommunityPinPayment {
  payment_no: string
  cash_amount: number
  client_payload: CommunityWechatPayPayload | null
}

export interface CommunityPostPin {
  id: string
  post_id: string | null
  days: number
  amount_cents: number
  status: 'pending_payment' | 'pending_review' | 'active' | 'rejected' | 'expired' | 'cancelled'
  payment_method: CommunityPromotionPaymentMethod
  starts_at: string | null
  ends_at: string | null
  created_at: string | null
}

export interface CommunityPinCheckoutResult {
  pin: CommunityPostPin
  payment: CommunityPinPayment | null
}

export interface CommunityAdCampaignSchool {
  id: string
  campus_id: number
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
  payment_method: CommunityPromotionPaymentMethod
  schools: CommunityAdCampaignSchool[]
  submitted_at: string | null
  created_at: string | null
}

export interface CommunityAdCampaignCheckoutResult {
  campaign: CommunityAdCampaign
  payment: CommunityPinPayment | null
}

export interface CreateCommunityAdCampaignPayload {
  section: 'business_promotion'
  content: string
  images: string[]
  schools: Array<{ campus_id: string; days: number }>
  payment_method: CommunityPromotionPaymentMethod
}

export function createCommunityPromotionKey(scope: 'pin' | 'ad') {
  return `community-${scope}-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`
}

export function listCommunityAdPackages(token: string, scene: CommunityAdScene) {
  return apiRequest<CommunityAdPackageResult>({ accessToken: token, path: `/community/ad-packages?${buildQueryString({ scene })}` })
}

export function pinCommunityPost(
  token: string,
  postPublicId: string,
  payload: { package_id: string; payment_method: CommunityPromotionPaymentMethod },
  idempotencyKey = createCommunityPromotionKey('pin'),
) {
  return apiRequest<CommunityPinCheckoutResult>({
    path: `/community/posts/${encodeURIComponent(postPublicId)}/pin`,
    method: 'POST',
    accessToken: token,
    data: { ...payload },
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function createCommunityAdCampaign(
  token: string,
  payload: CreateCommunityAdCampaignPayload,
  idempotencyKey = createCommunityPromotionKey('ad'),
) {
  return apiRequest<CommunityAdCampaignCheckoutResult>({
    path: '/community/ad-campaigns',
    method: 'POST',
    accessToken: token,
    data: payload as unknown as Record<string, unknown>,
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function listMyCommunityAdCampaigns(token: string) {
  return apiRequest<{ items: CommunityAdCampaign[] }>({ path: '/community/my-ad-campaigns', accessToken: token })
}

export function cancelCommunityAdCampaign(token: string, campaignPublicId: string) {
  return apiRequest<{ campaign: CommunityAdCampaign }>({
    path: `/community/ad-campaigns/${encodeURIComponent(campaignPublicId)}/cancel`,
    method: 'POST',
    accessToken: token,
    data: {},
    headers: { 'Idempotency-Key': `community-ad-cancel-${campaignPublicId}-${Date.now()}` },
  })
}
