'use client'

import { useMemo, useState } from 'react'
import { useRouter } from 'next/navigation'
import { useQuery } from '@apollo/client/react'
import { CalendarDays, CalendarRange, ChevronRight, Clock, MapPin } from 'lucide-react'
import { GET_MY_AGENDA, ENTRY_TYPES, ymd, parseYmd, type AgendaItem } from '@/graphql/queries/agenda'

const DAYS_AHEAD = 60
const PREVIEW = 6

const shortDay = (s: string) => parseYmd(s).toLocaleDateString('fr-SN', { day: 'numeric', month: 'short' })

/** Une ligne de l'agenda du membre (partagée avec la page Agenda complète). */
export function MemberAgendaRow({ item: i, dateLabel }: { item: AgendaItem; dateLabel?: string }) {
  const multi = !!i.end_date && i.end_date > i.date
  const type = i.kind === 'entry' && i.entry_type && i.entry_type !== 'autre' ? ENTRY_TYPES.find(t => t.value === i.entry_type)?.label : null
  return (
    <li className="flex gap-2.5 rounded-2xl p-2.5" style={{ backgroundColor: i.color + '12' }}>
      {dateLabel && <span className="w-11 shrink-0 pt-0.5 text-xs font-semibold text-gray-500">{dateLabel}</span>}
      <span className="w-1 shrink-0 rounded-full" style={{ backgroundColor: i.color }} />
      <div className="min-w-0 flex-1">
        <div className="flex items-start justify-between gap-2">
          <p className="text-sm font-semibold text-gray-900">
            {type && <span className="mr-1 text-[11px] font-bold uppercase" style={{ color: i.color }}>{type} ·</span>}
            {i.title}
          </p>
          {i.kind === 'feast' && i.estimated && (
            <span className="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-700">date estimée</span>
          )}
          {i.mine && (
            <span className="shrink-0 rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-semibold text-blue-700">chez vous</span>
          )}
        </div>
        {(multi || i.time || i.location) && (
          <p className="mt-0.5 flex flex-wrap gap-x-3 text-xs text-gray-500">
            {multi && <span className="flex items-center gap-1"><CalendarRange className="h-3 w-3" />du {shortDay(i.date)} au {shortDay(i.end_date!)}</span>}
            {i.time && <span className="flex items-center gap-1"><Clock className="h-3 w-3" />{i.time}</span>}
            {i.location && <span className="flex items-center gap-1"><MapPin className="h-3 w-3" />{i.location}</span>}
          </p>
        )}
        {i.kind === 'feast' && i.description && <p className="mt-0.5 text-xs text-gray-500">{i.description}</p>}
        {i.kind === 'entry' && i.description && <p className="mt-0.5 whitespace-pre-line text-xs text-gray-600">{i.description}</p>}
      </div>
    </li>
  )
}

/**
 * Agenda de l'espace membre : 60 prochains jours (tours, événements, Ziar,
 * fêtes religieuses, rendez-vous du bureau). Requête séparée : une erreur ici
 * ne bloque pas le reste de l'espace.
 */
export function MemberAgenda() {
  const router = useRouter()
  const [range] = useState(() => {
    const from = new Date()
    const to = new Date(); to.setDate(to.getDate() + DAYS_AHEAD)
    return { from: ymd(from), to: ymd(to) }
  })
  const [all, setAll] = useState(false)
  const { data, loading, error } = useQuery<{ myAgenda: AgendaItem[] }>(GET_MY_AGENDA, { variables: range })

  const items = data?.myAgenda ?? []
  const shown = all ? items : items.slice(0, PREVIEW)
  const days = useMemo(() => {
    const m = new Map<string, AgendaItem[]>()
    // Un rendez-vous commencé avant aujourd'hui est « en cours »
    shown.forEach(i => { const d = i.date < range.from ? range.from : i.date; m.set(d, [...(m.get(d) ?? []), i]) })
    return [...m.entries()]
  }, [shown, range.from])

  const label = (d: string) => {
    if (d === range.from) return 'Aujourd’hui'
    const tomorrow = parseYmd(range.from); tomorrow.setDate(tomorrow.getDate() + 1)
    if (d === ymd(tomorrow)) return 'Demain'
    return parseYmd(d).toLocaleDateString('fr-SN', { weekday: 'long', day: 'numeric', month: 'long' })
  }

  return (
    <section className="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
      <div className="mb-3 flex items-center justify-between">
        <h2 className="flex items-center gap-2 text-base font-bold text-gray-900">
          <CalendarDays className="h-5 w-5 text-emerald-600" /> Agenda
        </h2>
        <button onClick={() => router.push('/agenda')} className="flex items-center gap-0.5 text-xs font-semibold text-emerald-700">
          Tout l&apos;agenda <ChevronRight className="h-3.5 w-3.5" />
        </button>
      </div>

      {loading && !data ? (
        <div className="flex justify-center py-6"><span className="h-5 w-5 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" /></div>
      ) : error ? (
        <p className="py-4 text-center text-sm text-gray-400">Agenda indisponible pour le moment.</p>
      ) : items.length === 0 ? (
        <p className="py-4 text-center text-sm text-gray-400">Rien de prévu dans les 2 prochains mois.</p>
      ) : (
        <div className="space-y-3">
          {days.map(([d, list]) => (
            <div key={d}>
              <p className="mb-1.5 text-xs font-semibold capitalize text-gray-500">{label(d)}</p>
              <ul className="space-y-1.5">{list.map(i => <MemberAgendaRow key={i.id} item={i} />)}</ul>
            </div>
          ))}
          {items.length > PREVIEW && (
            <button onClick={() => setAll(v => !v)} className="w-full rounded-xl py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">
              {all ? 'Voir moins' : `Voir tout (${items.length})`}
            </button>
          )}
          {items.some(i => i.kind === 'feast' && i.estimated) && (
            <p className="text-[11px] text-gray-400">Les dates estimées des fêtes peuvent varier d’un jour selon l’annonce officielle.</p>
          )}
        </div>
      )}
    </section>
  )
}
