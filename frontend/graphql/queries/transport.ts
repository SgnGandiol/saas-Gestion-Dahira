import { gql } from '@apollo/client'

const TRANSPORT_FIELDS = `
  event_id
  has_transport
  reviewed_at
  members_count
  travelers_count
  non_travelers_count
  total_due
  total_collected
  remaining
  categories {
    category_id code label color amount_per_member
    members_count travelers_count female_travelers male_travelers paid_count
    total_due total_collected remaining
  }
  members { member_id full_name category_code travels due paid remaining }
`

export const GET_EVENT_TRANSPORT = gql`
  query GetEventTransport($event_id: ID!) {
    eventTransport(event_id: $event_id) { ${TRANSPORT_FIELDS} }
  }
`

export const SET_EVENT_TRAVELERS = gql`
  mutation SetEventTravelers($event_id: ID!, $member_ids: [ID!]!, $travels: Boolean!) {
    setEventTravelers(event_id: $event_id, member_ids: $member_ids, travels: $travels) { ${TRANSPORT_FIELDS} }
  }
`

export const MARK_EVENT_TRAVELERS_REVIEWED = gql`
  mutation MarkEventTravelersReviewed($event_id: ID!) {
    markEventTravelersReviewed(event_id: $event_id) { ${TRANSPORT_FIELDS} }
  }
`

export const RECORD_TRANSPORT_CONTRIBUTION = gql`
  mutation RecordTransportContribution(
    $dahira_id: ID!
    $member_id: ID!
    $event_id: ID!
    $amount: Float!
    $paid_at: Date!
    $status: ContributionStatus!
  ) {
    recordContribution(input: {
      dahira_id: $dahira_id
      member_id: $member_id
      event_id: $event_id
      type: transport
      amount: $amount
      paid_at: $paid_at
      status: $status
    }) { id amount status }
  }
`

export interface TransportCategoryStat {
  category_id: string | null
  code: string
  label: string
  color: string
  amount_per_member: number
  members_count: number
  travelers_count: number
  female_travelers: number
  male_travelers: number
  paid_count: number
  total_due: number
  total_collected: number
  remaining: number
}

export interface TravelerRow {
  member_id: string
  full_name: string
  category_code: string | null
  travels: boolean
  due: number
  paid: number
  remaining: number
}

export interface EventTransport {
  event_id: string
  has_transport: boolean
  reviewed_at: string | null
  members_count: number
  travelers_count: number
  non_travelers_count: number
  total_due: number
  total_collected: number
  remaining: number
  categories: TransportCategoryStat[]
  members: TravelerRow[]
}

const ZIAR_TRANSPORT_EVENT_FIELDS = `
  id name type color deadline status description target_amount total_collected transport_collected
  category_amounts { id amount category { id name label color } }
  transport_amounts { id amount category { id name label color } }
`

/** Événement porteur du transport du Ziar annuel (null tant qu'il n'est pas configuré). */
export const GET_ZIAR_TRANSPORT = gql`
  query GetZiarTransport($dahira_id: ID!) {
    dahira(id: $dahira_id) {
      id
      ziar_date
      ziar_transport_event { ${ZIAR_TRANSPORT_EVENT_FIELDS} }
    }
  }
`

export const CONFIGURE_ZIAR_TRANSPORT = gql`
  mutation ConfigureZiarTransport($dahira_id: ID!, $transport_amounts: [EventCategoryAmountInput!]!) {
    configureZiarTransport(dahira_id: $dahira_id, transport_amounts: $transport_amounts) { ${ZIAR_TRANSPORT_EVENT_FIELDS} }
  }
`
