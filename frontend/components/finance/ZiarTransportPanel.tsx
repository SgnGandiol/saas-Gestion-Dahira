'use client'

import { useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import { Bus, Pencil, ShieldCheck, Users } from 'lucide-react'
import { GET_MEMBER_CATEGORIES } from '@/graphql/queries/categories'
import {
  GET_ZIAR_TRANSPORT, CONFIGURE_ZIAR_TRANSPORT, GET_EVENT_TRANSPORT, type EventTransport,
} from '@/graphql/queries/transport'

const fcfa = (n: number) => `${Math.round(n).toLocaleString('fr-SN')} F`

interface Category { id: string; label: string; color: string; sort_order: number }
interface AmountRow { id: string; amount: number; category: { id: string; label: string; color: string } | null }
export interface ZiarTransportEvent {
  id: string
  name: string
  color: string
  deadline: string | null
  transport_amounts: AmountRow[]
  [key: string]: unknown
}

/**
 * Transport du Ziar annuel : montants par catégorie (dus par les voyageurs uniquement),
 * suivi de la collecte et accès à la liste des voyageurs / paiements.
 * Porté par l'événement « Transport Ziar <année> », distinct des cotisations hebdomadaires.
 */
export function ZiarTransportPanel({ dahiraId, onManage }: {
  dahiraId: string
  /** Ouvre le panneau voyageurs / paiements de l'événement porteur */
  onManage: (event: ZiarTransportEvent) => void
}) {
  const { data, loading } = useQuery<{ dahira: { id: string; ziar_date: string | null; ziar_transport_event: ZiarTransportEvent | null } | null }>(
    GET_ZIAR_TRANSPORT, { variables: { dahira_id: dahiraId }, fetchPolicy: 'cache-and-network' },
  )
  const event = data?.dahira?.ziar_transport_event ?? null

  const { data: statsData } = useQuery<{ eventTransport: EventTransport }>(GET_EVENT_TRANSPORT, {
    variables: { event_id: event?.id ?? '' }, skip: !event, fetchPolicy: 'cache-and-network',
  })
  const { data: catData } = useQuery<{ memberCategories: Category[] }>(GET_MEMBER_CATEGORIES, {
    variables: { dahira_id: dahiraId },
  })
  const categories = [...(catData?.memberCategories ?? [])].sort((a, b) => a.sort_order - b.sort_order)

  const [editing, setEditing] = useState(false)
  const [amounts, setAmounts] = useState<Record<string, string>>({})
  const [configure, { loading: saving }] = useMutation(CONFIGURE_ZIAR_TRANSPORT, {
    refetchQueries: ['GetZiarTransport', 'GetEventTransport', 'GetEvents'],
    awaitRefetchQueries: true,
    onCompleted: () => setEditing(false),
    onError: (e) => alert(e.message),
  })

  function openEditor() {
    setAmounts(Object.fromEntries((event?.transport_amounts ?? [])
      .filter(a => a.category).map(a => [a.category!.id, String(a.amount)])))
    setEditing(true)
  }

  function save() {
    const list = categories
      .filter(c => parseFloat(amounts[c.id] ?? '') > 0)
      .map(c => ({ member_category_id: c.id, amount: parseFloat(amounts[c.id]) }))
    if (list.length === 0) return alert('Saisissez au moins un montant de transport.')
    configure({ variables: { dahira_id: dahiraId, transport_amounts: list } })
  }

  const stats = statsData?.eventTransport
  const pct = stats && stats.total_due > 0 ? Math.min(100, (stats.total_collected / stats.total_due) * 100) : 0

  return (
    <div className="rounded-xl border border-gray-200 bg-white">
      <div className="flex items-center justify-between gap-2 border-b border-gray-100 px-4 py-3">
        <div className="flex min-w-0 items-center gap-2">
          <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-50">
            <Bus className="h-4 w-4 text-emerald-600" />
          </div>
          <div className="min-w-0">
            <p className="text-sm font-semibold text-gray-900">Transport du Ziar</p>
            <p className="truncate text-xs text-gray-500">
              {event ? event.name : 'Dû par les voyageurs uniquement, séparé des cotisations hebdomadaires'}
            </p>
          </div>
        </div>
        {event && !editing && (
          <button onClick={openEditor}
            className="flex shrink-0 items-center gap-1 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-50">
            <Pencil className="h-3.5 w-3.5" /> Montants
          </button>
        )}
      </div>

      <div className="p-4">
        {loading && !data ? (
          <div className="flex justify-center py-6">
            <div className="h-6 w-6 animate-spin rounded-full border-4 border-emerald-500 border-t-transparent" />
          </div>
        ) : editing || !event ? (
          !editing ? (
            <div className="text-center">
              <p className="mb-3 text-sm text-gray-600">Le transport du Ziar n&apos;est pas encore configuré.</p>
              <button onClick={openEditor}
                className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                Configurer le transport
              </button>
            </div>
          ) : (
            <div className="space-y-3">
              <p className="text-xs text-gray-500">Montant du transport par personne, selon la catégorie (FCFA). Laissez vide si non concerné.</p>
              <div className="grid gap-2 sm:grid-cols-2">
                {categories.map(c => (
                  <label key={c.id} className="flex items-center gap-2">
                    <span className="flex w-28 shrink-0 items-center gap-1.5 text-sm text-gray-700">
                      <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: c.color }} />
                      <span className="truncate">{c.label}</span>
                    </span>
                    <input type="number" min={0} step={100} placeholder="0" value={amounts[c.id] ?? ''}
                      onChange={e => { const v = e.target.value; setAmounts(p => ({ ...p, [c.id]: v })) }}
                      className="h-10 min-w-0 flex-1 rounded-lg border border-gray-300 px-3 text-base focus:border-emerald-500 focus:outline-none sm:text-sm" />
                  </label>
                ))}
              </div>
              <div className="flex gap-2">
                <button onClick={() => setEditing(false)} disabled={saving}
                  className="flex-1 rounded-lg border border-gray-200 py-2 text-sm font-medium text-gray-600">Annuler</button>
                <button onClick={save} disabled={saving}
                  className="flex-1 rounded-lg bg-emerald-600 py-2 text-sm font-semibold text-white disabled:opacity-50">
                  {saving ? 'Enregistrement…' : 'Enregistrer'}
                </button>
              </div>
            </div>
          )
        ) : (
          <div className="space-y-3">
            <div className="grid grid-cols-2 gap-2 text-center sm:grid-cols-4">
              <div className="rounded-lg bg-gray-50 p-2">
                <p className="text-xs text-gray-500">Voyageurs</p>
                <p className="text-sm font-bold text-gray-700">{stats ? `${stats.travelers_count}/${stats.members_count}` : '—'}</p>
              </div>
              <div className="rounded-lg bg-gray-50 p-2">
                <p className="text-xs text-gray-500">À collecter</p>
                <p className="text-sm font-bold text-gray-700">{stats ? fcfa(stats.total_due) : '—'}</p>
              </div>
              <div className="rounded-lg bg-emerald-50 p-2">
                <p className="text-xs text-gray-500">Collecté</p>
                <p className="text-sm font-bold text-emerald-700">{stats ? fcfa(stats.total_collected) : '—'}</p>
              </div>
              <div className={`rounded-lg p-2 ${stats && stats.remaining > 0 ? 'bg-red-50' : 'bg-emerald-50'}`}>
                <p className="text-xs text-gray-500">Reste</p>
                <p className={`text-sm font-bold ${stats && stats.remaining > 0 ? 'text-red-500' : 'text-emerald-600'}`}>{stats ? fcfa(stats.remaining) : '—'}</p>
              </div>
            </div>

            <div className="h-2 overflow-hidden rounded-full bg-gray-100">
              <div className="h-full rounded-full bg-emerald-500 transition-all" style={{ width: `${pct}%` }} />
            </div>

            <div className="flex flex-wrap gap-1.5">
              {event.transport_amounts.map(a => (
                <span key={a.id} className="flex items-center gap-1 rounded-full border border-gray-200 px-2.5 py-1 text-xs">
                  <span className="h-2 w-2 rounded-full" style={{ backgroundColor: a.category?.color }} />
                  <span className="text-gray-600">{a.category?.label}</span>
                  <span className="font-semibold text-gray-800">{fcfa(a.amount)}</span>
                </span>
              ))}
            </div>

            {stats && (
              stats.reviewed_at ? (
                <p className="flex items-center gap-1.5 text-xs text-emerald-700">
                  <ShieldCheck className="h-3.5 w-3.5" /> Liste des voyageurs vérifiée le {new Date(stats.reviewed_at).toLocaleDateString('fr-FR')}
                </p>
              ) : (
                <p className="text-xs text-amber-700">Liste des voyageurs non vérifiée : par défaut tout le monde voyage.</p>
              )
            )}

            <button onClick={() => onManage(event)}
              className="flex w-full items-center justify-center gap-2 rounded-lg bg-emerald-600 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">
              <Users className="h-4 w-4" /> Voyageurs et paiements
            </button>
          </div>
        )}
      </div>
    </div>
  )
}
