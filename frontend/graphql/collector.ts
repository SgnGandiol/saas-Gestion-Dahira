import { gql } from '@apollo/client'

const ENTRY = `id member_name kind event_name period amount status notes recorded_at cancelled editable editable_until`

export const COLLECTOR_MEMBERS = gql`
  query CollectorMembers {
    collectorMembers { id full_name category_label category_color weekly_amount }
  }
`

export const COLLECTOR_MEMBER = gql`
  query CollectorMember($member_id: ID!) {
    collectorMember(member_id: $member_id) {
      member_id full_name category_label weekly_amount
      weeks { period due paid remaining pending }
      events { event_id event_name color kind travels due paid remaining }
    }
  }
`

export const MY_COLLECTIONS = gql`
  query MyCollections($limit: Int) {
    myCollections(limit: $limit) { ${ENTRY} }
  }
`

export const COLLECTOR_RECORD = gql`
  mutation CollectorRecord($input: CollectorRecordInput!) {
    collectorRecord(input: $input) { ${ENTRY} }
  }
`

export const COLLECTOR_UPDATE = gql`
  mutation CollectorUpdate($id: ID!, $amount: Float, $notes: String) {
    collectorUpdate(id: $id, amount: $amount, notes: $notes) { ${ENTRY} }
  }
`

export const COLLECTOR_CANCEL = gql`
  mutation CollectorCancel($id: ID!, $reason: String) {
    collectorCancel(id: $id, reason: $reason) { ${ENTRY} }
  }
`

export interface CollectorMember {
  id: string
  full_name: string
  category_label: string | null
  category_color: string | null
  weekly_amount: number | null
}

export interface CollectorWeek { period: string; due: number; paid: number; remaining: number; pending: boolean }

export interface CollectorEventLine {
  event_id: string
  event_name: string
  color: string | null
  kind: 'event' | 'transport'
  travels: boolean
  due: number
  paid: number
  remaining: number
}

export interface CollectorMemberDetail {
  member_id: string
  full_name: string
  category_label: string | null
  weekly_amount: number
  weeks: CollectorWeek[]
  events: CollectorEventLine[]
}

export interface CollectorEntry {
  id: string
  member_name: string
  kind: 'cotisation' | 'event' | 'transport' | 'autre'
  event_name: string | null
  period: string | null
  amount: number
  status: 'paid' | 'partial' | 'pending'
  notes: string | null
  recorded_at: string | null
  cancelled: boolean
  editable: boolean
  editable_until: string | null
}
