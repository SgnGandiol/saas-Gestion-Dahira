import { gql } from '@apollo/client/core'

export const GET_DAHIRA_USERS = gql`
  query GetDahiraUsers($dahira_id: ID!) {
    dahiraUsers(dahira_id: $dahira_id) {
      id
      name
      email
      roles
      permissions
      direct_permissions
    }
  }
`

export const PERMISSION_CATALOG = gql`
  query PermissionCatalog { permissionCatalog { code group label roles } }
`

export const CREATE_STAFF_USER = gql`
  mutation CreateStaffUser($input: CreateStaffUserInput!) {
    createStaffUser(input: $input) { id name email roles permissions direct_permissions }
  }
`

export const UPDATE_STAFF_USER = gql`
  mutation UpdateStaffUser($id: ID!, $role: String!, $permissions: [String!]!) {
    updateStaffUser(id: $id, role: $role, permissions: $permissions) { id roles permissions direct_permissions }
  }
`

export interface PermissionInfo { code: string; group: string; label: string; roles: string[] }
export interface StaffUser { id: string; name: string; email: string; roles: string[]; permissions: string[]; direct_permissions: string[] }
