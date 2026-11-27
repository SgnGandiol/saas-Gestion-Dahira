import { gql } from '@apollo/client'

export const GET_INVITATION_INFO = gql`
  query GetInvitationInfo($token: String!) {
    invitationInfo(token: $token) {
      valid
      reason
      dahira_name
      dahira_logo
      member_id
      prefill_first_name
      prefill_last_name
      prefill_phone
    }
  }
`
