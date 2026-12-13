'use client'

import { gql } from '@apollo/client'
import { useQuery } from '@apollo/client/react'
import { CheckCircle2, Sparkles } from 'lucide-react'

const MY_ZIAR = gql`
  query MyZiar {
    myZiar {
      configured start_date ziar_date days_until_ziar weekly_amount
      weeks_total weeks_elapsed total_due due_to_date paid remaining late
    }
  }
`

interface MemberZiar {
  configured: boolean
  start_date: string | null
  ziar_date: string | null
  days_until_ziar: number | null
  weekly_amount: number
  weeks_total: number
  weeks_elapsed: number
  total_due: number
  due_to_date: number
  paid: number
  remaining: number
  late: number
}

const fcfa = (n: number) => `${Math.round(n).toLocaleString('fr-SN')} F`
const longDate = (d: string) => new Date(`${d}T00:00:00`).toLocaleDateString('fr-SN', { day: 'numeric', month: 'long', year: 'numeric' })

/**
 * « Mon Ziar » : cotisations hebdomadaires du membre sur la période du Ziar annuel.
 * Requête séparée : une erreur ici ne bloque pas le reste de l'espace.
 */
export function MemberZiar() {
  const { data } = useQuery<{ myZiar: MemberZiar }>(MY_ZIAR, { fetchPolicy: 'cache-and-network' })
  const z = data?.myZiar
  if (!z?.configured || z.weekly_amount <= 0) return null

  const pct = z.total_due > 0 ? Math.min(100, (z.paid / z.total_due) * 100) : 0
  const upToDate = z.late === 0
  const weeksLate = Math.ceil(z.late / z.weekly_amount)

  return (
    <section className="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
      <div className="mb-3 flex items-start justify-between gap-2">
        <h2 className="flex items-center gap-2 text-base font-bold text-gray-900">
          <Sparkles className="h-5 w-5 text-amber-500" /> Mon Ziar
        </h2>
        {z.ziar_date && (
          <p className="text-right text-xs text-gray-500">
            {longDate(z.ziar_date)}
            {z.days_until_ziar != null && z.days_until_ziar >= 0 && (
              <span className="block font-semibold text-amber-700">
                {z.days_until_ziar === 0 ? 'aujourd’hui' : `dans ${z.days_until_ziar} jour${z.days_until_ziar > 1 ? 's' : ''}`}
              </span>
            )}
          </p>
        )}
      </div>

      <div className={`mb-3 flex items-center gap-2 rounded-2xl px-3 py-2.5 text-sm font-semibold ${upToDate ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-700'}`}>
        {upToDate
          ? <><CheckCircle2 className="h-4 w-4 shrink-0" /> Vous êtes à jour</>
          : <>En retard de {fcfa(z.late)} ({weeksLate} semaine{weeksLate > 1 ? 's' : ''})</>}
      </div>

      <div className="grid grid-cols-3 gap-2 text-center">
        <div className="rounded-2xl bg-gray-50 p-2.5">
          <p className="text-[11px] text-gray-500">Versé</p>
          <p className="text-sm font-bold text-emerald-700">{fcfa(z.paid)}</p>
        </div>
        <div className="rounded-2xl bg-gray-50 p-2.5">
          <p className="text-[11px] text-gray-500">Dû à ce jour</p>
          <p className="text-sm font-bold text-gray-900">{fcfa(z.due_to_date)}</p>
        </div>
        <div className="rounded-2xl bg-gray-50 p-2.5">
          <p className="text-[11px] text-gray-500">Reste au total</p>
          <p className="text-sm font-bold text-gray-900">{fcfa(z.remaining)}</p>
        </div>
      </div>

      <div className="mt-3">
        <div className="h-2 overflow-hidden rounded-full bg-gray-100">
          <div className="h-full rounded-full bg-amber-500" style={{ width: `${pct}%` }} />
        </div>
        <p className="mt-1 text-[11px] text-gray-500">
          {fcfa(z.weekly_amount)} par semaine · semaine {Math.min(z.weeks_elapsed, z.weeks_total)} sur {z.weeks_total} · total {fcfa(z.total_due)}
        </p>
      </div>
    </section>
  )
}
