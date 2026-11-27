import { gql } from '@apollo/client'

export const GENERATE_INVITATION_LINK = gql`
  mutation GenerateInvitationLink($dahira_id: ID!) {
    generateInvitationLink(dahira_id: $dahira_id) {
      token
      url
      dahira_id
      expires_at
    }
  }
`

export const SEND_MEMBER_INVITATION = gql`
  mutation SendMemberInvitation($member_id: ID!, $channel: NotificationChannel) {
    sendMemberInvitation(member_id: $member_id, channel: $channel) {
      token
      url
      member_id
      sent
      send_error
    }
  }
`

export const REGISTER_VIA_INVITATION = gql`
  mutation RegisterViaInvitation($token: String!, $input: RegisterViaInvitationInput!) {
    registerViaInvitation(token: $token, input: $input) {
      token
      user {
        id
        name
        email
        roles
        dahira {
          id
          name
          city
        }
      }
    }
  }
`
