import { gql } from '@apollo/client'

// ── Espace membre (client lib/memberApollo.ts) ─────────────────

export interface DeviceProfile {
  member_id: string
  first_name: string
  last_name: string
  full_name: string
  gender: 'male' | 'female'
  photo_url: string | null
  dahira_name: string | null
  last_used_at: string | null
}

export interface MemberSelf {
  id: string
  first_name: string
  last_name: string
  full_name: string
  phone: string | null
  email: string | null
  profession: string | null
  gender: 'male' | 'female'
  photo_url: string | null
  /** 0–100 : photo 40, téléphone / profession / email 20 chacun */
  profile_completion: number
  profile_missing: ProfileField[]
  is_collector: boolean
  /** Compte du bureau rattaché : bouton « Espace administrateur » */
  staff_user_id: string | null
  joined_at: string | null
  category: { label: string; weekly_amount: number; color: string } | null
  house: MemberHouse | null
  dahira: { id: string; name: string; city: string | null; logo: string | null; tour_day: number | null; default_tour_time: string | null }
}

export interface MemberHouse {
  id: string
  label: string | null
  address: string
  neighborhood: string | null
}

export interface MemberTour {
  id: string
  scheduled_date: string
  status: string
  is_my_house: boolean
  is_responsible: boolean
  house: MemberHouse | null
  my_tasks: string[]
}

/** Transport d'un événement en cours, pour le membre connecté. */
export interface MemberTransport {
  event_id: string
  event_name: string
  deadline: string | null
  is_ziar: boolean
  travels: boolean
  amount: number
  due: number
  paid: number
  remaining: number
}

export interface MemberContributionSummary {
  year: number
  weekly_amount: number | null
  total_paid: number
  items: {
    id: string
    type: string
    amount: number
    paid_at: string
    period: string | null
    status: 'pending' | 'paid' | 'partial'
    event_name: string | null
  }[]
}

const PROFILE_FIELDS = `
  member_id
  first_name
  last_name
  full_name
  gender
  photo_url
  dahira_name
  last_used_at
`

export const DEVICE_PROFILES = gql`
  query DeviceProfiles {
    deviceProfiles { ${PROFILE_FIELDS} }
  }
`

export const CONSUME_LOGIN_LINK = gql`
  mutation ConsumeLoginLink($token: String!) {
    consumeLoginLink(token: $token) {
      profile { ${PROFILE_FIELDS} }
      profiles { ${PROFILE_FIELDS} }
    }
  }
`

export const REDEEM_LOGIN_CODE = gql`
  mutation RedeemLoginCode($code: String!) {
    redeemLoginCode(code: $code) {
      profile { ${PROFILE_FIELDS} }
      profiles { ${PROFILE_FIELDS} }
    }
  }
`

export const REMOVE_DEVICE_PROFILE = gql`
  mutation RemoveDeviceProfile($member_id: ID!) {
    removeDeviceProfile(member_id: $member_id) { ${PROFILE_FIELDS} }
  }
`

export const MEMBER_SPACE = gql`
  query MemberSpace($upcoming: Boolean!) {
    memberMe {
      id
      first_name
      last_name
      full_name
      phone
      email
      profession
      gender
      photo_url
      profile_completion
      profile_missing
      is_collector
      staff_user_id
      joined_at
      category { label weekly_amount color }
      house { id label address neighborhood }
      dahira { id name city logo tour_day default_tour_time }
    }
    myTours(upcoming: $upcoming, limit: 20) {
      id
      scheduled_date
      status
      is_my_house
      is_responsible
      house { id label address neighborhood }
      my_tasks
    }
    myContributions {
      year
      weekly_amount
      total_paid
      items { id type amount paid_at period status event_name }
    }
    myTransports { event_id event_name deadline is_ziar travels amount due paid remaining }
  }
`

export const ISSUE_TRANSFER_CODE = gql`
  mutation IssueTransferCode {
    issueTransferCode {
      code
      expires_at
    }
  }
`

// ── Mes appareils ──────────────────────────────────────────────

export interface MyDevice {
  id: string
  label: string
  last_used_at: string | null
  created_at: string
  current: boolean
}

export const MY_DEVICES = gql`
  query MyDevices {
    myDevices { id label last_used_at created_at current }
  }
`

export const REVOKE_MY_DEVICE = gql`
  mutation RevokeMyDevice($id: ID!) {
    revokeMyDevice(id: $id) { id label last_used_at created_at current }
  }
`

// ── Mon profil ─────────────────────────────────────────────────

export type ProfileField = 'photo_url' | 'phone' | 'profession' | 'email'

export const PROFILE_FIELD_LABELS: Record<ProfileField, string> = {
  photo_url: 'photo', phone: 'téléphone', profession: 'profession', email: 'email',
}

const MY_PROFILE_FIELDS = `
  id first_name last_name full_name phone email profession gender photo_url profile_completion profile_missing
`

export const MY_PROFILE = gql`
  query MyProfile {
    memberMe { ${MY_PROFILE_FIELDS} dahira { id name } }
  }
`

export const UPDATE_MY_PROFILE = gql`
  mutation UpdateMyProfile($input: MyProfileInput!) {
    updateMyProfile(input: $input) { ${MY_PROFILE_FIELDS} }
  }
`

export interface MyProfileInput {
  first_name?: string
  last_name?: string
  phone?: string | null
  email?: string | null
  gender?: 'male' | 'female'
  profession?: string | null
}

/** Envoie la photo recadrée du membre connecté (cookie d'appareil + profil actif). */
export async function uploadMyPhoto(blob: Blob, profileId: string): Promise<string> {
  const form = new FormData()
  form.append('file', blob, 'photo.jpg')
  const res = await fetch('/api/member/me/photo', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Member-Profile': profileId },
    body: form,
  })
  const body = await res.json().catch(() => ({}))
  if (!res.ok) {
    if (res.status === 401) throw new Error('Session expirée : reconnectez-vous.')
    const first = body?.errors ? Object.values(body.errors as Record<string, string[]>)[0]?.[0] : null
    throw new Error(first ?? body?.message ?? 'Envoi de la photo impossible.')
  }
  return body.url as string
}
