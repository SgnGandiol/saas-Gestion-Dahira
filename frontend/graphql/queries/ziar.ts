import { gql } from '@apollo/client/core'

export const GET_ZIAR_STATS = gql`
  query GetZiarStats($dahira_id: ID!) {
    ziarStats(dahira_id: $dahira_id) {
      configured
      start_date
      ziar_date
      weeks_total
      weeks_elapsed
      days_until_ziar
      members_count
      total_due
      due_to_date
      total_collected
      remaining
      late
      categories {
        category_id
        code
        label
        color
        weekly_amount
        members_count
        female_count
        male_count
        up_to_date_count
        total_due
        due_to_date
        total_collected
        remaining
        late
      }
    }
  }
`

export const UPDATE_ZIAR_PERIOD = gql`
  mutation UpdateZiarPeriod($id: ID!, $ziar_start_date: Date, $ziar_date: Date) {
    updateDahira(id: $id, input: { ziar_start_date: $ziar_start_date, ziar_date: $ziar_date }) {
      id
      ziar_start_date
      ziar_date
    }
  }
`

export interface ZiarCategoryStat {
  category_id: string | null
  code: string
  label: string
  color: string
  weekly_amount: number
  members_count: number
  female_count: number
  male_count: number
  up_to_date_count: number
  total_due: number
  due_to_date: number
  total_collected: number
  remaining: number
  late: number
}

export interface ZiarStats {
  configured: boolean
  start_date: string | null
  ziar_date: string | null
  weeks_total: number
  weeks_elapsed: number
  days_until_ziar: number | null
  members_count: number
  total_due: number
  due_to_date: number
  total_collected: number
  remaining: number
  late: number
  categories: ZiarCategoryStat[]
}
