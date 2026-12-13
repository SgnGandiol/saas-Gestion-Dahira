'use client'

import { useMemo, useState } from 'react'
import { useRouter } from 'next/navigation'
import { useQuery } from '@apollo/client/react'
import { ArrowLeft, CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react'
import { MemberAgendaRow } from '@/components/membre/MemberAgenda'
import { GET_MY_AGENDA, AGENDA_KINDS, kindGroup, itemDays, ymd, parseYmd, type AgendaItem, type AgendaKind } from '@/graphql/queries/agenda'

type Scope = 'month' | 'year'

/** Agenda complet du membre : par mois ou par année, avec filtres. */
export default function MemberAgendaPage() {
  const router = useRouter()
  const [scope, setScope] = useState<Scope>('month')
  const [cursor, setCursor] = useState(() => { const d = new Date(); return new Date(d.getFullYear(), d.getMonth(), 1) })
  const [hidden, setHidden] = useState<Set<AgendaKind>>(new Set())
  const [today] = useState(() => ymd(new Date()))

  const year = cursor.getFullYear()
  const prefix = scope === 'year' ? `${year}-` : ymd(cursor).slice(0, 7)
  const range = scope === 'year'
    ? { from: `${year}-01-01`, to: `${year}-12-31` }
    : { from: ymd(cursor), to: ymd(new Date(year, cursor.getMonth() + 1, 0)) }

  const { data, loading, error } = useQuery<{ myAgenda: AgendaItem[] }>(GET_MY_AGENDA, { variables: range, fetchPolicy: 'cache-and-network' })

  const groups = useMemo(() => {
    const m = new Map<string, AgendaItem[]>()
    ;(data?.myAgenda ?? []).filter(i => !hidden.has(kindGroup(i.kind))).forEach(i => {
      const start = itemDays(i).find(d => d.startsWith(prefix)) ?? i.date
      const key = scope === 'year' ? start.slice(0, 7) : start
      m.set(key, [...(m.get(key) ?? []), i])
    })
    return [...m.entries()].sort(([a], [b]) => a.localeCompare(b))
  }, [data, hidden, prefix, scope])

  const shift = (n: number) => setCursor(c => (scope === 'year' ? new Date(c.getFullYear() + n, c.getMonth(), 1) : new Date(c.getFullYear(), c.getMonth() + n, 1)))
  const toggle = (k: AgendaKind) => setHidden(p => { const n = new Set(p); if (n.has(k)) n.delete(k); else n.add(k); return n })
  const title = (key: string) => scope === 'year'
    ? parseYmd(key + '-01').toLocaleDateString('fr-SN', { month: 'long' })
    : parseYmd(key).toLocaleDateString('fr-SN', { weekday: 'long', day: 'numeric', month: 'long' }) + (key === today ? ' · aujourd’hui' : '')

  return (
    <div className="space-y-4">
      <header className="flex items-center gap-3 pt-2">
        <button onClick={() => router.push('/espace')} className="rounded-xl p-2 text-gray-500 hover:bg-gray-100" aria-label="Retour">
          <ArrowLeft className="h-5 w-5" />
        </button>
        <h1 className="flex items-center gap-2 text-xl font-bold text-gray-900">
          <CalendarDays className="h-5 w-5 text-emerald-600" /> Agenda
        </h1>
      </header>

      <div className="grid grid-cols-2 gap-1 rounded-2xl bg-gray-100 p-1">
        {([['month', 'Par mois'], ['year', 'Par année']] as [Scope, string][]).map(([v, l]) => (
          <button key={v} onClick={() => setScope(v)} aria-pressed={scope === v}
            className={`rounded-xl py-2 text-sm font-semibold ${scope === v ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'}`}>{l}</button>
        ))}
      </div>

      <div className="flex items-center justify-between">
        <button onClick={() => shift(-1)} className="rounded-xl p-2 text-gray-500 hover:bg-gray-100" aria-label="Précédent"><ChevronLeft className="h-5 w-5" /></button>
        <p className="text-base font-bold capitalize text-gray-900">
          {scope === 'year' ? year : cursor.toLocaleDateString('fr-SN', { month: 'long', year: 'numeric' })}
        </p>
        <button onClick={() => shift(1)} className="rounded-xl p-2 text-gray-500 hover:bg-gray-100" aria-label="Suivant"><ChevronRight className="h-5 w-5" /></button>
      </div>

      <div className="-mx-4 flex gap-1.5 overflow-x-auto px-4">
        {AGENDA_KINDS.map(k => (
          <button key={k.kind} onClick={() => toggle(k.kind)} aria-pressed={!hidden.has(k.kind)}
            className={`flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${hidden.has(k.kind) ? 'border-gray-200 text-gray-400' : 'border-gray-300 bg-white text-gray-700'}`}>
            <span className="h-2 w-2 rounded-full" style={{ backgroundColor: hidden.has(k.kind) ? '#d1d5db' : k.color }} />
            {k.label}
          </button>
        ))}
      </div>

      {loading && !data ? (
        <div className="flex justify-center py-10"><span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" /></div>
      ) : error ? (
        <p className="py-10 text-center text-sm text-gray-400">Agenda indisponible pour le moment.</p>
      ) : groups.length === 0 ? (
        <p className="py-10 text-center text-sm text-gray-400">Rien de prévu {scope === 'year' ? 'cette année' : 'ce mois-ci'}.</p>
      ) : (
        <div className="space-y-3">
          {groups.map(([key, list]) => (
            <section key={key} className={`rounded-3xl border border-gray-100 bg-white p-4 shadow-sm ${scope === 'month' && key < today ? 'opacity-60' : ''}`}>
              <p className={`mb-2 text-sm font-bold capitalize ${key === today ? 'text-emerald-700' : 'text-gray-800'}`}>{title(key)}</p>
              <ul className="space-y-1.5">
                {list.map(i => (
                  <MemberAgendaRow key={i.id} item={i}
                    dateLabel={scope === 'year' ? parseYmd(i.date).toLocaleDateString('fr-SN', { day: 'numeric', month: 'short' }) : undefined} />
                ))}
              </ul>
            </section>
          ))}
        </div>
      )}
    </div>
  )
}
