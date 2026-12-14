import { gql } from '@apollo/client/core'

export const GET_MEMBERS = gql`
  query GetMembers($dahira_id: ID!, $page: Int, $first: Int) {
    members(dahira_id: $dahira_id, first: $first, page: $page) {
      data {
        id
        full_name
        first_name
        last_name
        phone
        email
        gender
        profession
        is_active
        is_collector
        account_status
        joined_at
        availability_status
        absence_frequency
        priority_score
        photo_url
        photo_updated_at
        user { id email }
        house {
          id
          label
          address
        }
        category {
          id
          name
          label
          color
          weekly_amount
        }
      }
      paginatorInfo {
        total
        currentPage
        lastPage
        hasMorePages
      }
    }
  }
`

export const GET_TEAM_MEMBERS = gql`
  query GetTeamMembers($dahira_id: ID!) {
    members(dahira_id: $dahira_id, first: 200, page: 1) {
      data {
        id
        full_name
        phone
        user {
          id
          email
          roles
        }
      }
    }
  }
`

export const GET_MEMBER = gql`
  query GetMember($id: ID!) {
    member(id: $id) {
      id
      full_name
      first_name
      last_name
      phone
      email
      gender
      profession
      is_active
      account_status
      joined_at
      notes
      dahira {
        id
        name
      }
      house {
        id
        label
        address
      }
    }
  }
`
