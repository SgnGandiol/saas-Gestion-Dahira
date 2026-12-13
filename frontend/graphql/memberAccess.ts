import { gql } from '@apollo/client'

// ── Admin : distribution des accès membres ─────────────────────

export interface MemberLoginLinkPayload {
  member_id: string
  url: string
  code: string
  expires_at: string
}

export interface MemberDeviceInfo {
  id: string
  user_agent: string | null
  last_used_at: string | null
  revoked_at: string | null
  created_at: string
}

export const GENERATE_MEMBER_LOGIN_LINK = gql`
  mutation GenerateMemberLoginLink($member_id: ID!) {
    generateMemberLoginLink(member_id: $member_id) {
      member_id
      url
      code
      expires_at
    }
  }
`

export const MEMBER_DEVICES = gql`
  query MemberDevices($member_id: ID!) {
    memberDevices(member_id: $member_id) {
      id
      user_agent
      last_used_at
      revoked_at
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
  pending_link_expires_at: string | null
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
