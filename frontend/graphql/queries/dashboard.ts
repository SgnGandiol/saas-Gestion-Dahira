import { gql } from '@apollo/client/core'

export const GET_ME = gql`
  query Me {
    me {
      id
      name
      email
      roles
      permissions
      dahira {
        id
        name
        city
        country
        phone
        email
        slug
        is_active
        tour_day
        default_tour_time
        reminders_24h_enabled
        reminders_2h_enabled
      }
    }
  }
`

export const GET_DASHBOARD_STATS = gql`
  query GetDashboardStats($dahira_id: ID!) {
    dashboardStats(dahira_id: $dahira_id) {
      active_members_count
      houses_count
      monthly_contributions
      monthly_expenses
      balance
      next_rotation {
        id
        scheduled_date
        status
        house {
          id
          label
          address
        }
      }
    }
  }
`
