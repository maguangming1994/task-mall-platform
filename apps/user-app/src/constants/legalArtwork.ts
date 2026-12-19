import { mineArtwork } from './mineArtwork'

const documents: Record<string, string> = {
  user_agreement: mineArtwork['community-post'],
  privacy_policy: mineArtwork.privacy,
  identity_service: mineArtwork.identity,
  payment_service: mineArtwork.recharge,
  material_copyright: mineArtwork.exam,
}

export function documentArtwork(type: string) {
  return documents[type] || mineArtwork.material
}
