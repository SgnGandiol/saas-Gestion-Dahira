import { gql } from '@apollo/client/core'

export const GET_EVENTS = gql`
  query GetEvents($dahira_id: ID!, $first: Int, $page: Int) {
    events(dahira_id: $dahira_id, first: $first, page: $page) {
      data {
        id
        name
        type
        target_amount
        deadline
        color
        status
        description
        total_collected
        transport_collected
        category_amounts {
          id
          amount
          category {
            id
            name
            label
            color
          }
        }
        transport_amounts {
          id
          amount
          category {
            id
            name
            label
            color
          }
        }
      }
      paginatorInfo { total }
    }
  }
`

export const GET_EVENT_CONTRIBUTIONS = gql`
  query GetEventContributions($dahira_id: ID!, $event_id: ID!, $first: Int, $page: Int) {
    contributions(dahira_id: $dahira_id, event_id: $event_id, first: $first, page: $page) {
      data {
        id
        type
        amount
        paid_at
        status
        notes
        member {
          id
          full_name
          category {
            id
            name
            label
            color
          }
        }
      }
      paginatorInfo { total }
    }
  }
`

export const GET_EVENT_STATS = gql`
  query GetEventStats($event_id: ID!) {
    eventStats(event_id: $event_id) {
      event_id
      members_count
      total_due
      total_collected
      remaining
      categories {
        category_id
        code
        label
        color
        amount_per_member
        members_count
        female_count
        male_count
        paid_members_count
        total_due
        total_collected
        remaining
      }
    }
  }
`
