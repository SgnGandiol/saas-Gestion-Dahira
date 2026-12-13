'use client'

import { useState } from 'react'
import { useQuery } from '@apollo/client/react'
import { BarChart3, ChevronDown } from 'lucide-react'
import { GET_EVENT_STATS } from '@/graphql/queries/events'

export interface EventCategoryStat {
  category_id: string | null
  code: string
  label: string
  color: string
  amount_per_member: number
  members_count: number
  female_count: number
  male_count: number
  paid_members_count: number
  total_due: number
  total_collected: number
  remaining: number
}

interface EventStats {
  event_id: string
  members_count: number
  total_due: number
  total_collected: number
  remaining: number
  categories: EventCategoryStat[]
}

const fcfa = (n: number) => `${Math.round(n).toLocaleString('fr-SN')} F`

/**
 * Statistiques d'un événement par catégorie : nombre de membres (F/H),
 * montant par personne, total à cotiser, collecté, restant.
 * Rafraîchie après un paiement via refetchQueries: ['GetEventStats'].
 */
export function EventStatsPanel({ eventId, title = 'Par catégorie' }: { eventId: string; title?: string }) {
  const [open, setOpen] = useState(true)
  const { data, loading, error } = useQuery<{ eventStats: EventStats }>(GET_EVENT_STATS, {
    variables: { event_id: eventId },
    fetchPolicy: 'cache-and-network',
  })
  const stats = data?.eventStats

  return (
    <div className="border-b border-gray-100">
      <button
        onClick={() => setOpen((o) => !o)}
        className="flex w-full items-center justify-between px-5 py-2.5 text-left hover:bg-gray-50">
        <span className="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-gray-500">
          <BarChart3 className="h-3.5 w-3.5" /> {title}
        </span>
        <ChevronDown className={`h-4 w-4 text-gray-400 transition-transform ${open ? 'rotate-180' : ''}`} />
      </button>

      {open && (
        <div className="px-5 pb-4">
          {loading && !stats && <div className="h-24 animate-pulse rounded-xl bg-gray-100" />}
          {error && <p className="text-xs text-red-600">{error.message}</p>}

          {stats && (
            <div className="overflow-x-auto rounded-xl border border-gray-100">
              <table className="w-full text-xs">
                <thead className="bg-gray-50 text-[10px] uppercase tracking-wide text-gray-400">
                  <tr>
                    <th className="px-2.5 py-2 text-left font-semibold">Catégorie</th>
                    <th className="px-2 py-2 text-right font-semibold">Nb</th>
                    <th className="px-2 py-2 text-right font-semibold">À cotiser</th>
                    <th className="px-2 py-2 text-right font-semibold">Collecté</th>
                    <th className="px-2.5 py-2 text-right font-semibold">Restant</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-50">
                  {stats.categories.map((c) => {
                    const pct = c.total_due > 0 ? Math.min(100, (c.total_collected / c.total_due) * 100) : 0
                    return (
                      <tr key={c.code} className="align-top">
                        <td className="px-2.5 py-2">
                          <div className="flex items-center gap-1.5">
                            <span className="h-2 w-2 shrink-0 rounded-full" style={{ backgroundColor: c.color }} />
                            <span className="font-semibold text-gray-800">{c.code}</span>
                            <span className="truncate text-gray-400">{c.label}</span>
                          </div>
                          <p className="mt-0.5 text-[10px] text-gray-400">
                            {c.amount_per_member > 0 ? `${fcfa(c.amount_per_member)} / pers.` : 'Non concerné'}
                          </p>
                          {c.total_due > 0 && (
                            <div className="mt-1 h-1 w-full overflow-hidden rounded-full bg-gray-100">
                              <div className="h-full rounded-full" style={{ width: `${pct}%`, backgroundColor: c.color }} />
                            </div>
                          )}
                        </td>
                        <td className="px-2 py-2 text-right">
                          <p className="font-semibold text-gray-800">{c.members_count}</p>
                          <p className="text-[10px] text-gray-400">{c.female_count} F · {c.male_count} H</p>
                        </td>
                        <td className="px-2 py-2 text-right font-medium text-gray-700">{fcfa(c.total_due)}</td>
                        <td className="px-2 py-2 text-right">
                          <p className="font-medium text-emerald-700">{fcfa(c.total_collected)}</p>
                          {c.total_due > 0 && (
                            <p className="text-[10px] text-gray-400">{c.paid_members_count}/{c.members_count} à jour</p>
                          )}
                        </td>
                        <td className={`px-2.5 py-2 text-right font-semibold ${c.remaining > 0 ? 'text-red-500' : 'text-emerald-600'}`}>
                          {fcfa(c.remaining)}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
                <tfoot className="border-t border-gray-100 bg-gray-50 font-bold text-gray-900">
                  <tr>
                    <td className="px-2.5 py-2">Total</td>
                    <td className="px-2 py-2 text-right">{stats.members_count}</td>
                    <td className="px-2 py-2 text-right">{fcfa(stats.total_due)}</td>
                    <td className="px-2 py-2 text-right text-emerald-700">{fcfa(stats.total_collected)}</td>
                    <td className={`px-2.5 py-2 text-right ${stats.remaining > 0 ? 'text-red-500' : 'text-emerald-600'}`}>
                      {fcfa(stats.remaining)}
                    </td>
                  </tr>
                </tfoot>
              </table>
            </div>
          )}
        </div>
      )}
    </div>
  )
}
