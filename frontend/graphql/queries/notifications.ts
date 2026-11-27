import { gql } from '@apollo/client'

export const GET_NOTIFICATIONS = gql`
  query GetNotifications($dahira_id: ID!, $channel: NotificationChannel, $status: NotificationStatus) {
    notifications(dahira_id: $dahira_id, channel: $channel, status: $status) {
      data {
        id
        channel
        template
        message
        status
        error
        sent_at
        delivered_at
        created_at
        member {
          id
          full_name
          phone
        }
        rotation {
          id
          scheduled_date
        }
      }
    }
  }
`

export const GET_NOTIFICATION_STATS = gql`
  query GetNotificationStats($dahira_id: ID!) {
    notificationStats(dahira_id: $dahira_id) {
      total_sent
      total_failed
      channels {
        channel
        sent
        delivered
        pending
        failed
      }
    }
  }
`
