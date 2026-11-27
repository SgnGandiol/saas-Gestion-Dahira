import { gql } from '@apollo/client/core'

export const GET_DAHIRA_USERS = gql`
  query GetDahiraUsers($dahira_id: ID!) {
    dahiraUsers(dahira_id: $dahira_id) {
      id
      name
      email
      roles
    }
  }
`
