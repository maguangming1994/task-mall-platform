import { apiRequest } from '@/api/http'

export interface IdentityVerificationStatus {
  enabled: boolean
  can_retry_automatically?: boolean
  driver: 'disabled' | 'manual' | 'aliyun'
  status: 'not_submitted' | 'pending' | 'verified' | 'failed' | 'provider_error'
  real_name_masked: string | null
  identity_number_masked: string | null
  verified_at: string | null
}

export function loadIdentityVerification(token: string) {
  return apiRequest<IdentityVerificationStatus>({ path: '/me/identity-verification', accessToken: token })
}

export function sendIdentityPhoneCode(phone: string) {
  return apiRequest<null>({
    path: '/auth/phone/verification-codes',
    method: 'POST',
    data: { phone, purpose: 'identity_verification' },
  })
}

export function submitIdentityVerification(token: string, realName: string, identityNumber: string, phone: string, phoneCode: string) {
  return apiRequest<IdentityVerificationStatus>({
    path: '/me/identity-verification', method: 'POST', accessToken: token,
    data: {
      real_name: realName,
      identity_number: identityNumber,
      phone,
      phone_verification_code: phoneCode,
      personal_information_consent: true,
    },
  })
}
