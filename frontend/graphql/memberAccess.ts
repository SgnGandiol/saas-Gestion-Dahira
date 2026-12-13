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
