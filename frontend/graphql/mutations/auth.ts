import { gql } from '@apollo/client/core'

export const LOGIN_MUTATION = gql`
  mutation Login($identifier: String!, $password: String!) {
    login(identifier: $identifier, password: $password) {
      token
      user {
        id
        name
        email
        roles
        permissions
        dahira {
          id
          name
          city
        }
      }
    }
  }
`

export const REGISTER_MUTATION = gql`
  mutation Register(
    $name: String!
    $email: String!
    $password: String!
    $dahira_name: String!
    $city: String
  ) {
    register(
      name: $name
      email: $email
      password: $password
      dahira_name: $dahira_name
      city: $city
    ) {
      token
      user {
        id
        name
        email
        roles
        permissions
        dahira {
          id
          name
          city
        }
      }
    }
  }
`

export const LOGOUT_MUTATION = gql`
  mutation Logout {
    logout
  }
`

export const CHANGE_USER_PASSWORD = gql`
  mutation ChangeUserPassword($user_id: ID!, $new_password: String!) {
    changeUserPassword(user_id: $user_id, new_password: $new_password)
  }
`
