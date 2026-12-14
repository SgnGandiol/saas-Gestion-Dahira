import { gql } from '@apollo/client'

// ── Admin : distribution des accès membres ─────────────────────

export interface MemberLoginLinkPayload {
  member_id: string
  url: string
  code: string
  /** Null : lien permanent */
  expires_at: string | null
  created_at: string | null
}

export interface MemberDeviceInfo {
  id: string
  user_agent: string | null
  /** « iPhone · Safari », « Ordinateur Windows · Chrome »… */
  label: string
  last_used_at: string | null
  revoked_at: string | null
  /** admin (bureau), member (le membre), idle (inutilisé 90 jours) */
  revoked_reason: string | null
  created_at: string
}

export const GENERATE_MEMBER_LOGIN_LINK = gql`
  mutation GenerateMemberLoginLink($member_id: ID!) {
    generateMemberLoginLink(member_id: $member_id) {
      member_id
      url
      code
      expires_at
      created_at
    }
  }
`

export const MEMBER_DEVICES = gql`
  query MemberDevices($member_id: ID!) {
    memberDevices(member_id: $member_id) {
      id
      user_agent
      label
      last_used_at
      revoked_at
      revoked_reason
      created_at
    }
  }
`

export const REVOKE_MEMBER_DEVICE = gql`
  mutation RevokeMemberDevice($id: ID!) {
    revokeMemberDevice(id: $id) {
      id
      revoked_at
    }
  }
`

// ── Liens en lot (page « Liens de connexion ») ─────────────────

export interface MemberAccessRow {
  member_id: string
  full_name: string
  phone: string | null
  gender: 'male' | 'female'
  is_active: boolean
  category_label: string | null
  active_devices: number
  last_seen_at: string | null
  /** Ancien lien de 7 jours encore valable */
  pending_link_expires_at: string | null
  /** Lien permanent : date de création */
  link_created_at: string | null
}

export interface GeneratedLoginLink extends MemberLoginLinkPayload {
  full_name: string
  phone: string | null
}

export const MEMBER_ACCESS_OVERVIEW = gql`
  query MemberAccessOverview($dahira_id: ID!) {
    memberAccessOverview(dahira_id: $dahira_id) {
      member_id
      full_name
      phone
      gender
      is_active
      category_label
      active_devices
      last_seen_at
      pending_link_expires_at
      link_created_at
    }
  }
`

export const GENERATE_MEMBER_LOGIN_LINKS = gql`
  mutation GenerateMemberLoginLinks($member_ids: [ID!]!) {
    generateMemberLoginLinks(member_ids: $member_ids) {
      member_id
      full_name
      phone
      url
      code
      expires_at
    }
  }
`

// ── Tous les liens permanents (réaffichables) ──────────────────

export interface MemberLinkRow {
  member_id: string
  full_name: string
  phone: string | null
  /** Null : pas de lien permanent */
  url: string | null
  code: string | null
  created_at: string | null
  uses_count: number
  link_last_used: string | null
  active_devices: number
  last_seen_at: string | null
}

export const MEMBER_LOGIN_LINKS = gql`
  query MemberLoginLinks($dahira_id: ID!) {
    memberLoginLinks(dahira_id: $dahira_id) {
      member_id
      full_name
      phone
      url
      code
      created_at
      uses_count
      link_last_used
      active_devices
      last_seen_at
    }
  }
`

// ── Aides partagées ────────────────────────────────────────────

/** « K7P4-XM9C » (8 caractères) ou « 123 456 » (code de transfert). */
export function formatCode(code: string): string {
  if (code.length === 8) return `${code.slice(0, 4)}-${code.slice(4)}`
  if (code.length === 6) return `${code.slice(0, 3)} ${code.slice(3)}`
  return code
}

/** Numéro au format wa.me (chiffres seuls, indicatif Sénégal ajouté si absent). */
export function toWhatsAppNumber(phone?: string | null): string | null {
  if (!phone) return null
  let digits = phone.replace(/\D/g, '')
  if (digits.startsWith('00')) digits = digits.slice(2)
  if (digits.length === 9) digits = '221' + digits
  return digits.length >= 11 ? digits : null
}

/** Message WhatsApp d'envoi du lien permanent. */
export function accessMessage(name: string, url: string, code: string, dahiraName?: string | null): string {
  return (
    `Assalamou alaykoum ${name},\n\n` +
    `Voici votre accès personnel à l'espace membre de ${dahiraName ?? 'notre dahira'} :\n${url}\n\n` +
    `Ce lien est personnel et sert sur tous vos appareils (téléphone, tablette, ordinateur). ` +
    `Vous pouvez aussi saisir ce code dans la page « Profils » : ${formatCode(code)}\n\n` +
    `Ne le partagez avec personne.`
  )
}

export function openWhatsApp(phone: string | null | undefined, text: string): void {
  const number = toWhatsAppNumber(phone)
  window.open(`${number ? `https://wa.me/${number}` : 'https://wa.me/'}?text=${encodeURIComponent(text)}`, '_blank')
}

// ── Modifications du profil par le membre ──────────────────────

export interface MemberProfileChangeEntry {
  id: string
  field: string
  before: string | null
  after: string | null
  /** Fait par le bureau (ex. rattachement du compte) */
  by_office: boolean
  created_at: string
}

export const MEMBER_PROFILE_CHANGES = gql`
  query MemberProfileChanges($member_id: ID!) {
    memberProfileChanges(member_id: $member_id) { id field before after by_office created_at }
  }
`

// ── Bascule bureau ↔ espace membre ─────────────────────────────

export const LINK_MEMBER_USER = gql`
  mutation LinkMemberUser($member_id: ID!, $user_id: ID) {
    linkMemberUser(member_id: $member_id, user_id: $user_id) { id user { id email } }
  }
`

export const MY_LINKED_MEMBER = gql`
  query MyLinkedMember { me { id member { id } } }
`

/**
 * Compte du bureau → espace membre. Appel en relatif (/graphql) pour que le cookie
 * d'appareil soit posé sur l'origine de l'application, comme pour les liens membres.
 */
export async function switchToMemberSpace(token: string): Promise<string> {
  const res = await fetch('/graphql', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', Authorization: `Bearer ${token}` },
    body: JSON.stringify({ query: 'mutation { switchToMemberSpace { profile { member_id } } }' }),
  })
  const body = await res.json().catch(() => ({}))
  const err = body?.errors?.[0]
  if (err) {
    const v = err.extensions?.validation as Record<string, string[]> | undefined
    throw new Error(v ? Object.values(v)[0][0] : err.message)
  }
  return String(body.data.switchToMemberSpace.profile.member_id)
}
