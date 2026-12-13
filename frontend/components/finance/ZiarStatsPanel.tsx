'use client'

import { useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import { CalendarDays, Pencil, Check, X } from 'lucide-react'
import { GET_ZIAR_STATS, UPDATE_ZIAR_PERIOD, type ZiarStats } from '@/graphql/queries/ziar'

const fcfa = (n: number) => `${Math.round(n).toLocaleString('fr-SN')} F`
const dateFr = (d: string | null) =>
  d ? new Date(`${d}T00:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' }) : '—'

/**
 * Ziar annuel : cotisations hebdomadaires de la date de démarrage jusqu'au Ziar prévu.
 * Par catégorie : membres, à cotiser, collecté, restant, retard à ce jour.
 */
export function ZiarStatsPanel({ dahiraId }: { dahiraId: string }) {
  const { data, loading, error } = useQuery<{ ziarStats: ZiarStats }>(GET_ZIAR_STATS, {
    variables: { dahira_id: dahiraId },
    fetchPolicy: 'cache-and-network',
  })
  const stats = data?.ziarStats

  const [editing, setEditing] = useState(false)
  const [start, setStart] = useState('')
  const [ziar, setZiar] = useState('')
  const [formError, setFormError] = useState<string | null>(null)

  function openEditor(current: ZiarStats) {
    setStart(current.start_date ?? '')
    setZiar(current.ziar_date ?? '')
    setFormError(null)
    setEditing(true)
  }

  const [savePeriod, { loading: saving }] = useMutation(UPDATE_ZIAR_PERIOD, {
    refetchQueries: ['GetZiarStats'],
    awaitRefetchQueries: true,
    onCompleted: () => setEditing(false),
    onError: (e) => setFormError(e.message),
  })

  function submit() {
    setFormError(null)
    if (!start || !ziar) return setFormError('Renseignez les deux dates.')
    if (ziar < start) return setFormError('La date du Ziar doit être après le démarrage.')
    savePeriod({ variables: { id: dahiraId, ziar_start_date: start, ziar_date: ziar } })
  }

  if (loading && !stats) return <div className="h-48 animate-pulse rounded-2xl bg-gray-100" />
  if (error) return <p className="rounded-xl bg-red-50 p-4 text-sm text-red-600">{error.message}</p>
  if (!stats) return null

  const showForm = editing || !stats.configured
  const pct = stats.total_due > 0 ? Math.min(100, (stats.total_collected / stats.total_due) * 100) : 0
  const timePct = stats.weeks_total > 0 ? (stats.weeks_elapsed / stats.weeks_total) * 100 : 0

  return (
    <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white">
      {/* Période */}
      <div className="border-b border-gray-100 p-4 sm:p-5">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h3 className="flex items-center gap-2 font-bold text-gray-900">
              <CalendarDays className="h-4 w-4 text-emerald-600" /> Ziar annuel
            </h3>
            {stats.configured && !editing && (
              <p className="mt-0.5 text-sm text-gray-500">
                Cotisations du {dateFr(stats.start_date)} au Ziar du <strong className="text-gray-700">{dateFr(stats.ziar_date)}</strong>
              </p>
            )}
          </div>
          {stats.configured && !editing && (
            <button onClick={() => openEditor(stats)}
              className="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-50">
              <Pencil className="h-3.5 w-3.5" /> Modifier les dates
            </button>
          )}
        </div>

        {showForm && (
          <div className="mt-3 rounded-xl bg-emerald-50/60 p-3">
            {!stats.configured && (
              <p className="mb-2 text-sm text-gray-600">
                Indiquez quand démarrent les cotisations hebdomadaires et la date prévue du Ziar.
              </p>
            )}
            <div className="flex flex-wrap items-end gap-2">
              <label className="text-xs font-medium text-gray-600">
                Démarrage des cotisations
                <input type="date" value={start} onChange={(e) => setStart(e.target.value)}
                  className="mt-1 block h-9 rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-900 focus:border-emerald-500 focus:outline-none" />
              </label>
              <label className="text-xs font-medium text-gray-600">
                Date prévue du Ziar
                <input type="date" value={ziar} min={start || undefined} onChange={(e) => setZiar(e.target.value)}
                  className="mt-1 block h-9 rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-900 focus:border-emerald-500 focus:outline-none" />
              </label>
              <button onClick={submit} disabled={saving}
                className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                <Check className="h-4 w-4" /> {saving ? 'Enregistrement…' : 'Enregistrer'}
              </button>
              {editing && (
                <button onClick={() => { setEditing(false); setFormError(null) }}
                  className="inline-flex h-9 items-center gap-1 rounded-lg px-2 text-sm text-gray-500 hover:bg-gray-100">
                  <X className="h-4 w-4" /> Annuler
                </button>
              )}
            </div>
            {formError && <p className="mt-2 text-xs text-red-600">{formError}</p>}
          </div>
        )}

        {stats.configured && (
          <>
            {/* Avancement dans le temps */}
            <div className="mt-4 space-y-1">
              <div className="flex justify-between text-xs text-gray-500">
                <span>Semaine {stats.weeks_elapsed} / {stats.weeks_total}</span>
                <span>
                  {stats.days_until_ziar == null ? '' : stats.days_until_ziar > 0
                    ? `Ziar dans ${stats.days_until_ziar} jour${stats.days_until_ziar > 1 ? 's' : ''}`
                    : stats.days_until_ziar === 0 ? "Ziar aujourd'hui" : 'Ziar passé'}
                </span>
              </div>
              <div className="h-1.5 overflow-hidden rounded-full bg-gray-100">
                <div className="h-full rounded-full bg-gray-400" style={{ width: `${timePct}%` }} />
              </div>
            </div>

            {/* Chiffres clés */}
            <div className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
              <Kpi label="À cotiser" value={fcfa(stats.total_due)} sub={`${stats.members_count} membres`} />
              <Kpi label="Collecté" value={fcfa(stats.total_collected)} sub={`${Math.round(pct)} %`} tone="text-emerald-700" />
              <Kpi label="Restant" value={fcfa(stats.remaining)} tone={stats.remaining > 0 ? 'text-red-500' : 'text-emerald-600'} />
              <Kpi label="Retard à ce jour" value={fcfa(stats.late)} sub={`dû : ${fcfa(stats.due_to_date)}`}
                tone={stats.late > 0 ? 'text-amber-600' : 'text-emerald-600'} />
            </div>
            <div className="mt-2 h-2 overflow-hidden rounded-full bg-gray-100">
              <div className="h-full rounded-full bg-emerald-500" style={{ width: `${pct}%` }} />
            </div>
          </>
        )}
      </div>

      {/* Par catégorie */}
      <div className="overflow-x-auto">
        <table className="w-full min-w-[560px] text-sm">
          <thead className="bg-gray-50 text-[11px] uppercase tracking-wide text-gray-400">
            <tr>
              <th className="px-4 py-2 text-left font-semibold">Catégorie</th>
              <th className="px-3 py-2 text-right font-semibold">Membres</th>
              <th className="px-3 py-2 text-right font-semibold">À cotiser</th>
              <th className="px-3 py-2 text-right font-semibold">Collecté</th>
              <th className="px-3 py-2 text-right font-semibold">Restant</th>
              <th className="px-4 py-2 text-right font-semibold">Retard</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-50">
            {stats.categories.map((c) => {
              const p = c.total_due > 0 ? Math.min(100, (c.total_collected / c.total_due) * 100) : 0
              return (
                <tr key={c.code} className="align-top">
                  <td className="px-4 py-2.5">
                    <div className="flex items-center gap-2">
                      <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: c.color }} />
                      <span className="font-semibold text-gray-900">{c.label}</span>
                    </div>
                    <p className="ml-[18px] text-xs text-gray-400">
                      {c.weekly_amount > 0 ? `${fcfa(c.weekly_amount)} / semaine` : 'Sans montant'}
                    </p>
                    {c.total_due > 0 && (
                      <div className="ml-[18px] mt-1 h-1 w-24 overflow-hidden rounded-full bg-gray-100">
                        <div className="h-full rounded-full" style={{ width: `${p}%`, backgroundColor: c.color }} />
                      </div>
                    )}
                  </td>
                  <td className="px-3 py-2.5 text-right">
                    <p className="font-semibold text-gray-900">{c.members_count}</p>
                    <p className="text-xs text-gray-400">{c.female_count} F · {c.male_count} H</p>
                  </td>
                  <td className="px-3 py-2.5 text-right font-medium text-gray-700">{fcfa(c.total_due)}</td>
                  <td className="px-3 py-2.5 text-right">
                    <p className="font-medium text-emerald-700">{fcfa(c.total_collected)}</p>
                    {stats.configured && <p className="text-xs text-gray-400">{c.up_to_date_count}/{c.members_count} à jour</p>}
                  </td>
                  <td className={`px-3 py-2.5 text-right font-semibold ${c.remaining > 0 ? 'text-red-500' : 'text-emerald-600'}`}>
                    {fcfa(c.remaining)}
                  </td>
                  <td className={`px-4 py-2.5 text-right font-medium ${c.late > 0 ? 'text-amber-600' : 'text-gray-400'}`}>
                    {fcfa(c.late)}
                  </td>
                </tr>
              )
            })}
          </tbody>
          <tfoot className="border-t border-gray-100 bg-gray-50 font-bold text-gray-900">
            <tr>
              <td className="px-4 py-2.5">Total</td>
              <td className="px-3 py-2.5 text-right">{stats.members_count}</td>
              <td className="px-3 py-2.5 text-right">{fcfa(stats.total_due)}</td>
              <td className="px-3 py-2.5 text-right text-emerald-700">{fcfa(stats.total_collected)}</td>
              <td className={`px-3 py-2.5 text-right ${stats.remaining > 0 ? 'text-red-500' : 'text-emerald-600'}`}>{fcfa(stats.remaining)}</td>
              <td className={`px-4 py-2.5 text-right ${stats.late > 0 ? 'text-amber-600' : 'text-gray-400'}`}>{fcfa(stats.late)}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  )
}

function Kpi({ label, value, sub, tone = 'text-gray-900' }: { label: string; value: string; sub?: string; tone?: string }) {
  return (
    <div className="rounded-xl bg-gray-50 px-3 py-2">
      <p className="text-xs text-gray-500">{label}</p>
      <p className={`text-base font-bold ${tone}`}>{value}</p>
      {sub && <p className="text-[11px] text-gray-400">{sub}</p>}
    </div>
  )
}
