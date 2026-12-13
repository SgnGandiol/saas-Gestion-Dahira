import { gql } from '@apollo/client'

const ITEM = `
  id kind ref_id date time title subtitle location description color
  estimated mine feast hijri_year estimated_date
`

export const GET_AGENDA = gql`
  query GetAgenda($dahira_id: ID!, $from: Date!, $to: Date!) {
    agenda(dahira_id: $dahira_id, from: $from, to: $to) { ${ITEM} }
  }
`

export const GET_MY_AGENDA = gql`
  query GetMyAgenda($from: Date!, $to: Date!) {
    myAgenda(from: $from, to: $to) { ${ITEM} }
  }
`

export const CREATE_AGENDA_ENTRY = gql`
  mutation CreateAgendaEntry($input: AgendaEntryInput!) {
    createAgendaEntry(input: $input) { id }
  }
`

export const UPDATE_AGENDA_ENTRY = gql`
  mutation UpdateAgendaEntry($id: ID!, $input: AgendaEntryUpdateInput!) {
    updateAgendaEntry(id: $id, input: $input) { id }
  }
`

export const DELETE_AGENDA_ENTRY = gql`
  mutation DeleteAgendaEntry($id: ID!) {
    deleteAgendaEntry(id: $id)
  }
`

export const CONFIRM_RELIGIOUS_DATE = gql`
  mutation ConfirmReligiousDate($dahira_id: ID!, $feast: String!, $hijri_year: Int!, $date: Date!) {
    confirmReligiousDate(dahira_id: $dahira_id, feast: $feast, hijri_year: $hijri_year, date: $date) { ${ITEM} }
  }
`

export const RESET_RELIGIOUS_DATE = gql`
  mutation ResetReligiousDate($dahira_id: ID!, $feast: String!, $hijri_year: Int!) {
    resetReligiousDate(dahira_id: $dahira_id, feast: $feast, hijri_year: $hijri_year) { ${ITEM} }
  }
`

export type AgendaKind = 'tour' | 'event' | 'ziar' | 'ziar_start' | 'feast' | 'entry'

export interface AgendaItem {
  id: string
  kind: AgendaKind
  ref_id: string | null
  date: string
  time: string | null
  title: string
  subtitle: string | null
  location: string | null
  description: string | null
  color: string
  estimated: boolean
  mine: boolean
  feast: string | null
  hijri_year: number | null
  estimated_date: string | null
}

export const AGENDA_KINDS: { kind: AgendaKind; label: string; color: string }[] = [
  { kind: 'feast',      label: 'Fêtes religieuses', color: '#059669' },
  { kind: 'tour',       label: 'Tours',             color: '#2563eb' },
  { kind: 'event',      label: 'Événements',        color: '#db2777' },
  { kind: 'entry',      label: 'Rendez-vous',       color: '#7c3aed' },
  { kind: 'ziar',       label: 'Ziar',              color: '#d97706' },
]

/** Le Ziar et le début de ses cotisations partagent le même filtre. */
export const kindGroup = (k: AgendaKind): AgendaKind => (k === 'ziar_start' ? 'ziar' : k)

/** AAAA-MM-JJ en heure locale (pas de décalage de fuseau). */
export function ymd(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

export function parseYmd(s: string): Date {
  const [y, m, d] = s.split('-').map(Number)
  return new Date(y, m - 1, d)
}
