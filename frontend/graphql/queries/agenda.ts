import { gql } from '@apollo/client'

const ITEM = `
  id kind ref_id date time title subtitle location description color
  estimated mine feast hijri_year estimated_date end_date entry_type movable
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

export const MOVE_AGENDA_ITEM = gql`
  mutation MoveAgendaItem($dahira_id: ID!, $id: String!, $date: Date!) {
    moveAgendaItem(dahira_id: $dahira_id, id: $id, date: $date)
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
  /** Dernier jour d'un rendez-vous sur plusieurs jours */
  end_date: string | null
  entry_type: EntryType | null
  /** Faux pour un tour déjà fait */
  movable: boolean
}

export type EntryType = 'reunion' | 'kourel' | 'conference' | 'autre'

export const ENTRY_TYPES: { value: EntryType; label: string }[] = [
  { value: 'reunion',    label: 'Réunion' },
  { value: 'kourel',     label: 'Kourel' },
  { value: 'conference', label: 'Conférence' },
  { value: 'autre',      label: 'Autre' },
]

export const ENTRY_COLORS = ['#7c3aed', '#2563eb', '#0891b2', '#059669', '#d97706', '#dc2626', '#db2777', '#4b5563']

/** Jours couverts par un élément (plusieurs pour un rendez-vous sur plusieurs jours). */
export function itemDays(i: AgendaItem): string[] {
  if (!i.end_date || i.end_date <= i.date) return [i.date]
  const out: string[] = []
  for (const d = parseYmd(i.date); ymd(d) <= i.end_date; d.setDate(d.getDate() + 1)) out.push(ymd(d))
  return out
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
