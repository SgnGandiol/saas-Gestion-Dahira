import { gql } from '@apollo/client/core'

export const CREATE_DAHIRA = gql`
  mutation CreateDahira(
    $name: String!
    $city: String
    $country: String
    $phone: String
    $email: String
    $description: String
    $is_active: Boolean
    $tour_day: Int
    $admin_name: String!
    $admin_email: String!
    $admin_password: String!
  ) {
    createDahira(
      input: {
        name: $name
        city: $city
        country: $country
        phone: $phone
        email: $email
        description: $description
        is_active: $is_active
        tour_day: $tour_day
        admin_name: $admin_name
        admin_email: $admin_email
        admin_password: $admin_password
      }
    ) {
      dahira {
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
        created_at
      }
      admin_email
      admin_password
    }
  }
`

export const UPDATE_DAHIRA = gql`
  mutation UpdateDahira(
    $id: ID!
    $name: String
    $city: String
    $country: String
    $phone: String
    $email: String
    $description: String
    $is_active: Boolean
    $tour_day: Int
    $default_tour_time: String
    $reminders_24h_enabled: Boolean
    $reminders_2h_enabled: Boolean
  ) {
    updateDahira(
      id: $id
      input: {
        name: $name
        city: $city
        country: $country
        phone: $phone
        email: $email
        description: $description
        is_active: $is_active
        tour_day: $tour_day
        default_tour_time: $default_tour_time
        reminders_24h_enabled: $reminders_24h_enabled
        reminders_2h_enabled: $reminders_2h_enabled
      }
    ) {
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

export const DELETE_DAHIRA = gql`
  mutation DeleteDahira($id: ID!) {
    deleteDahira(id: $id) {
      id
    }
  }
`
