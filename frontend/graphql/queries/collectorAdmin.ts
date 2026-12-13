import { gql } from '@apollo/client'

export const SET_MEMBER_COLLECTOR = gql`
  mutation SetMemberCollector($member_id: ID!, $is_collector: Boolean!) {
    setMemberCollector(member_id: $member_id, is_collector: $is_collector) { id is_collector }
  }
`

export const CONTRIBUTION_HISTORY = gql`
  query ContributionHistory($dahira_id: ID!, $author: String, $action: ContributionAuditAction, $from: Date, $to: Date, $limit: Int) {
    contributionHistory(dahira_id: $dahira_id, author: $author, action: $action, from: $from, to: $to, limit: $limit) {
      total
      authors { key actor_kind actor_name created_count created_amount updated_count cancelled_count }
      entries {
        id action created_at actor_kind actor_name contribution_id member_name contribution_type
        event_name amount paid_at period cancelled
        changes { field before after }
      }
    }
  }
`

export const CANCEL_CONTRIBUTION = gql`
  mutation CancelContribution($id: ID!, $reason: String) {
    cancelContribution(id: $id, reason: $reason) { id }
  }
`

export interface AuthorStat {
  key: string
  actor_kind: 'user' | 'member' | 'unknown'
  actor_name: string
  created_count: number
  created_amount: number
  updated_count: number
  cancelled_count: number
}

export interface AuditEntry {
  id: string
  action: 'created' | 'updated' | 'cancelled'
  created_at: string
  actor_kind: 'user' | 'member' | 'unknown'
  actor_name: string
  contribution_id: string
  member_name: string | null
  contribution_type: string | null
  event_name: string | null
  amount: number | null
  paid_at: string | null
  period: string | null
  cancelled: boolean
  changes: { field: string; before: string | null; after: string | null }[]
}
