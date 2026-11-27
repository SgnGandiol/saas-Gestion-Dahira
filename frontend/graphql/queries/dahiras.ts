import { gql } from '@apollo/client/core'

export const GET_DAHIRAS = gql`
  query GetDahiras {
    dahiras {
      id
      name
      slug
      city
      country
      phone
      email
      description
      is_active
      tour_day
      default_tour_time
      reminders_24h_enabled
      reminders_2h_enabled
      created_at
    }
  }
`
