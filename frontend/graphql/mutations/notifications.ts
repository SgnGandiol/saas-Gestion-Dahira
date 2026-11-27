import { gql } from '@apollo/client'

export const SEND_NOTIFICATION = gql`
  mutation SendNotification(
    $dahira_id: ID!
    $audience: NotificationAudienceInput!
    $channel: NotificationChannel!
    $template: String!
    $custom_message: String
  ) {
    sendNotification(
      dahira_id: $dahira_id
      audience: $audience
      channel: $channel
      template: $template
      custom_message: $custom_message
    ) {
      recipients_count
      sent_count
      failed_count
      notifications {
        id
        channel
        status
        member {
          id
          full_name
        }
      }
    }
  }
`
