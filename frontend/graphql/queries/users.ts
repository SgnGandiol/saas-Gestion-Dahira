import { gql } from '@apollo/client/core'

export const GET_DAHIRA_USERS = gql`
  query GetDahiraUsers($dahira_id: ID!) {
    dahiraUsers(dahira_id: $dahira_id) {
      id
      name
      email
      phone
      roles
      permissions
      direct_permissions
      deactivated_at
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
export interface StaffUser { id: string; name: string; email: string | null; phone: string | null; roles: string[]; permissions: string[]; direct_permissions: string[]; deactivated_at: string | null }

export const SET_STAFF_USER_ACTIVE = gql`
  mutation SetStaffUserActive($id: ID!, $active: Boolean!) {
    setStaffUserActive(id: $id, active: $active) { id deactivated_at }
  }
`

/** Membres du dahira pouvant rejoindre l'équipe (actifs, avec téléphone, sans compte). */
export const TEAM_CANDIDATES = gql`
  query TeamCandidates($dahira_id: ID!) {
    members(dahira_id: $dahira_id, first: 500, page: 1) {
      data { id full_name phone is_active user { id } }
    }
  }
`

export interface TeamCandidate { id: string; full_name: string; phone: string | null; is_active: boolean; user: { id: string } | null }
