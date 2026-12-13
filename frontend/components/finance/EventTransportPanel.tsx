'use client'

import { useMemo, useState } from 'react'
import type { ApolloCache } from '@apollo/client'
import { useMutation, useQuery } from '@apollo/client/react'
import { Bus, Check, CheckCircle2, Clock, Search, ShieldCheck, UserMinus, UserPlus, X } from 'lucide-react'
import {
  GET_EVENT_TRANSPORT, SET_EVENT_TRAVELERS, MARK_EVENT_TRAVELERS_REVIEWED, RECORD_TRANSPORT_CONTRIBUTION,
  type EventTransport, type TravelerRow,
} from '@/graphql/queries/transport'

const fcfa = (n: number) => `${Math.round(n).toLocaleString('fr-SN')} F`
const today = () => new Date().toLocaleDateString('en-CA') // AAAA-MM-JJ, heure locale

type Filter = 'all' | 'todo' | 'paid' | 'out'

/**
 * Transport d'un événement : par défaut tous les membres actifs voyagent ;
 * l'admin retire ceux qui ne voyagent pas, valide la liste et encaisse.
 * Seuls les voyageurs doivent le montant de leur catégorie.
 */
export function EventTransportPanel({ eventId, dahiraId, color, onSaved }: {
  eventId: string
  dahiraId: string
  color: string
  onSaved?: () => void
}) {
  const variables = { event_id: eventId }
  const { data, loading, error } = useQuery<{ eventTransport: EventTransport }>(GET_EVENT_TRANSPORT, {
    variables, fetchPolicy: 'cache-and-network',
  })

  // Les mutations renvoient les statistiques à jour : on les écrit directement dans le cache
  const writeStats = (stats: EventTransport | undefined, cache: ApolloCache) => {
    if (stats) cache.writeQuery({ query: GET_EVENT_TRANSPORT, variables, data: { eventTransport: stats } })
  }
  const [setTravelers, { loading: toggling }] = useMutation<{ setEventTravelers: EventTransport }>(SET_EVENT_TRAVELERS, {
    update: (cache, { data: d }) => writeStats(d?.setEventTravelers, cache),
    onError: (e) => alert(e.message),
  })
  const [markReviewed, { loading: reviewing }] = useMutation<{ markEventTravelersReviewed: EventTransport }>(MARK_EVENT_TRAVELERS_REVIEWED, {
    update: (cache, { data: d }) => writeStats(d?.markEventTravelersReviewed, cache),
    onError: (e) => alert(e.message),
  })
  const [recordPayment, { loading: saving }] = useMutation(RECORD_TRANSPORT_CONTRIBUTION, {
    refetchQueries: ['GetEventTransport'],
    awaitRefetchQueries: true,
    onError: (e) => alert(e.message),
  })

  const [filter, setFilter]       = useState<Filter>('all')
  const [search, setSearch]       = useState('')
  const [activeId, setActiveId]   = useState<string | null>(null)
  const [activeAmt, setActiveAmt] = useState('')
  const [busyId, setBusyId]       = useState<string | null>(null)

  const stats = data?.eventTransport

  const groups = useMemo(() => {
    if (!stats) return []
    const term = search.trim().toLowerCase()
    const keep = (m: TravelerRow) => {
      if (term && !m.full_name.toLowerCase().includes(term)) return false
      if (filter === 'out')  return !m.travels
      if (filter === 'paid') return m.travels && m.due > 0 && m.paid >= m.due
      if (filter === 'todo') return m.travels && m.remaining > 0
      return true
    }
    return stats.categories
      .map(c => ({ ...c, rows: stats.members.filter(m => (m.category_code ?? '—') === c.code && keep(m)) }))
      .filter(g => g.rows.length > 0)
  }, [stats, filter, search])

  if (loading && !stats) {
    return (
      <div className="flex items-center justify-center py-12">
        <div className="h-7 w-7 animate-spin rounded-full border-4 border-emerald-500 border-t-transparent" />
      </div>
    )
  }
  if (error || !stats) {
    return <p className="px-5 py-6 text-sm text-red-600">Impossible de charger le transport : {error?.message}</p>
  }
  if (!stats.has_transport) {
    return (
      <div className="px-5 py-10 text-center">
        <Bus className="mx-auto mb-2 h-8 w-8 text-gray-300" />
        <p className="text-sm font-medium text-gray-700">Aucun montant de transport</p>
        <p className="mt-1 text-xs text-gray-500">Fermez puis utilisez « Modifier » sur l&apos;événement pour fixer le transport par catégorie.</p>
      </div>
    )
  }

  const pct = stats.total_due > 0 ? Math.min(100, (stats.total_collected / stats.total_due) * 100) : 0
  const outIds = stats.members.filter(m => !m.travels).map(m => m.member_id)

  async function toggle(m: TravelerRow) {
    setBusyId(m.member_id)
    try {
      await setTravelers({ variables: { event_id: eventId, member_ids: [m.member_id], travels: !m.travels } })
    } finally { setBusyId(null) }
  }

  function openPay(m: TravelerRow) {
    setActiveId(m.member_id)
    setActiveAmt(String(m.remaining || m.due || ''))
  }

  async function pay(m: TravelerRow) {
    const amount = parseFloat(activeAmt)
    if (!amount || amount <= 0) return
    const status = m.paid + amount >= m.due && m.due > 0 ? 'paid' : 'partial'
    const res = await recordPayment({
      variables: { dahira_id: dahiraId, member_id: m.member_id, event_id: eventId, amount, paid_at: today(), status },
    })
    if (res.data) {
      setActiveId(null)
      setActiveAmt('')
      onSaved?.()
    }
  }

  const FILTERS: { v: Filter; label: string; n: number }[] = [
    { v: 'all',  label: 'Tous',            n: stats.members_count },
    { v: 'todo', label: 'À payer',         n: stats.members.filter(m => m.travels && m.remaining > 0).length },
    { v: 'paid', label: 'Payés',           n: stats.members.filter(m => m.travels && m.due > 0 && m.paid >= m.due).length },
    { v: 'out',  label: 'Ne voyagent pas', n: stats.non_travelers_count },
  ]

  return (
    <div className="flex min-h-0 flex-1 flex-col">
      {/* Synthèse */}
      <div className="shrink-0 space-y-3 border-b border-gray-100 px-5 py-4">
        <div className="grid grid-cols-3 gap-2 text-center">
          <div className="rounded-lg bg-gray-50 p-2">
            <p className="text-xs text-gray-500">Voyageurs</p>
            <p className="text-sm font-bold text-gray-700">{stats.travelers_count}/{stats.members_count}</p>
          </div>
          <div className="rounded-lg bg-emerald-50 p-2">
            <p className="text-xs text-gray-500">Collecté</p>
            <p className="text-sm font-bold text-emerald-700">{fcfa(stats.total_collected)}</p>
          </div>
          <div className={`rounded-lg p-2 ${stats.remaining > 0 ? 'bg-red-50' : 'bg-emerald-50'}`}>
            <p className="text-xs text-gray-500">Reste</p>
            <p className={`text-sm font-bold ${stats.remaining > 0 ? 'text-red-500' : 'text-emerald-600'}`}>{fcfa(stats.remaining)}</p>
          </div>
        </div>
        <div>
          <div className="h-2 overflow-hidden rounded-full bg-gray-100">
            <div className="h-full rounded-full bg-emerald-500 transition-all" style={{ width: `${pct}%` }} />
          </div>
          <p className="mt-1 text-xs text-gray-500">À collecter : {fcfa(stats.total_due)} · {Math.round(pct)}%</p>
        </div>

        {/* Vérification de la liste des voyageurs */}
        {stats.reviewed_at ? (
          <p className="flex items-center gap-1.5 text-xs text-emerald-700">
            <ShieldCheck className="h-3.5 w-3.5" />
            Liste vérifiée le {new Date(stats.reviewed_at).toLocaleDateString('fr-FR')}
          </p>
        ) : (
          <div className="flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2">
            <p className="flex-1 text-xs text-amber-800">
              Liste non vérifiée : par défaut tout le monde voyage. Retirez ceux qui ne voyagent pas, puis validez.
            </p>
            <button onClick={() => markReviewed({ variables })} disabled={reviewing}
              className="shrink-0 rounded-md bg-amber-600 px-2.5 py-1.5 text-xs font-semibold text-white disabled:opacity-50">
              {reviewing ? '…' : 'Valider la liste'}
            </button>
          </div>
        )}

        {/* Par catégorie */}
        <div className="flex gap-2 overflow-x-auto pb-1">
          {stats.categories.filter(c => c.amount_per_member > 0).map(c => (
            <div key={c.code} className="min-w-[7.5rem] shrink-0 rounded-lg border border-gray-100 px-2.5 py-1.5">
              <div className="flex items-center gap-1.5">
                <span className="h-2 w-2 rounded-full" style={{ backgroundColor: c.color }} />
                <span className="truncate text-xs font-medium text-gray-700">{c.label}</span>
              </div>
              <p className="text-[11px] text-gray-500">{fcfa(c.amount_per_member)} · {c.paid_count}/{c.travelers_count} payés</p>
              <p className="text-[11px] font-semibold text-red-500">reste {fcfa(c.remaining)}</p>
            </div>
          ))}
        </div>
      </div>

      {/* Filtres + recherche */}
      <div className="shrink-0 space-y-2 border-b border-gray-100 px-5 py-3">
        <div className="flex gap-1.5 overflow-x-auto">
          {FILTERS.map(f => (
            <button key={f.v} onClick={() => setFilter(f.v)}
              className={`shrink-0 rounded-full border px-3 py-1 text-xs font-medium ${filter === f.v ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-gray-200 text-gray-600'}`}>
              {f.label} ({f.n})
            </button>
          ))}
        </div>
        <div className="relative">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          <input value={search} onChange={e => setSearch(e.target.value)} placeholder="Rechercher un membre..."
            className="h-9 w-full rounded-lg border border-gray-200 bg-gray-50 pl-9 pr-3 text-sm focus:border-emerald-400 focus:bg-white focus:outline-none" />
        </div>
        {filter === 'out' && outIds.length > 0 && (
          <button disabled={toggling}
            onClick={() => { if (confirm(`Remettre les ${outIds.length} membres dans la liste des voyageurs ?`)) setTravelers({ variables: { event_id: eventId, member_ids: outIds, travels: true } }) }}
            className="text-xs font-medium text-emerald-700 underline disabled:opacity-50">
            Tout le monde voyage
          </button>
        )}
      </div>

      {/* Membres */}
      <div className="flex-1 overflow-y-auto">
        {groups.length === 0 && <p className="px-5 py-8 text-center text-sm text-gray-400">Aucun membre</p>}
        {groups.map(g => (
          <div key={g.code}>
            <div className="sticky top-0 z-10 flex items-center justify-between border-y border-gray-100 bg-gray-50 px-5 py-2">
              <div className="flex items-center gap-2">
                <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: g.color }} />
                <span className="text-xs font-semibold text-gray-600">{g.label}</span>
                <span className="text-xs text-gray-400">({g.amount_per_member > 0 ? fcfa(g.amount_per_member) : 'non concerné'})</span>
              </div>
              <span className="text-xs text-gray-500">{g.travelers_count} voyageur{g.travelers_count > 1 ? 's' : ''}</span>
            </div>
            <div className="divide-y divide-gray-50">
              {g.rows.map(m => {
                const paidUp = m.travels && m.due > 0 && m.paid >= m.due
                const partial = m.travels && m.paid > 0 && !paidUp
                const isActive = activeId === m.member_id
                return (
                  <div key={m.member_id} className={`px-5 py-3 ${!m.travels ? 'bg-gray-50/70' : paidUp ? 'bg-emerald-50/50' : partial ? 'bg-amber-50/60' : ''}`}>
                    <div className="flex items-center gap-3">
                      <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white"
                        style={{ backgroundColor: m.travels ? g.color : '#d1d5db' }}>
                        {m.full_name.charAt(0).toUpperCase()}
                      </div>
                      <div className="min-w-0 flex-1">
                        <p className={`truncate text-sm font-medium ${!m.travels ? 'text-gray-400 line-through' : paidUp ? 'text-emerald-700' : 'text-gray-900'}`}>{m.full_name}</p>
                        <p className="text-xs text-gray-500">
                          {!m.travels
                            ? (m.paid > 0 ? `Ne voyage pas · a déjà versé ${fcfa(m.paid)}` : 'Ne voyage pas')
                            : m.due === 0 ? 'Rien à payer'
                            : paidUp ? `${fcfa(m.paid)} · payé`
                            : partial ? `${fcfa(m.paid)} versé · reste ${fcfa(m.remaining)}`
                            : `Dû : ${fcfa(m.due)}`}
                        </p>
                      </div>
                      {paidUp && <CheckCircle2 className="h-5 w-5 shrink-0 text-emerald-500" />}
                      {partial && !isActive && <Clock className="h-4 w-4 shrink-0 text-amber-400" />}
                      {m.travels && m.remaining > 0 && !isActive && (
                        <button onClick={() => openPay(m)}
                          className="shrink-0 rounded-lg px-3 py-1.5 text-xs font-semibold text-white" style={{ backgroundColor: color }}>
                          Encaisser
                        </button>
                      )}
                      <button onClick={() => toggle(m)} disabled={busyId === m.member_id}
                        title={m.travels ? 'Ne voyage pas' : 'Voyage'}
                        aria-label={m.travels ? `${m.full_name} ne voyage pas` : `${m.full_name} voyage`}
                        className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border disabled:opacity-40 ${m.travels ? 'border-gray-200 text-gray-400 hover:border-red-300 hover:text-red-500' : 'border-emerald-300 text-emerald-600 hover:bg-emerald-50'}`}>
                        {busyId === m.member_id
                          ? <div className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-current border-t-transparent" />
                          : m.travels ? <UserMinus className="h-4 w-4" /> : <UserPlus className="h-4 w-4" />}
                      </button>
                    </div>

                    {isActive && (
                      <div className="mt-3 flex items-end gap-2">
                        <div className="flex-1">
                          <label className="mb-1 block text-xs font-medium text-gray-600">Montant encaissé (FCFA)</label>
                          <input autoFocus type="number" min={0} step={50} value={activeAmt}
                            onChange={e => setActiveAmt(e.target.value)}
                            onKeyDown={e => { if (e.key === 'Enter') pay(m) }}
                            className="h-10 w-full rounded-lg border border-emerald-300 bg-white px-3 text-base font-semibold text-gray-900 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 sm:text-sm" />
                        </div>
                        <button onClick={() => pay(m)} disabled={saving || !activeAmt || parseFloat(activeAmt) <= 0}
                          className="flex h-10 shrink-0 items-center gap-1.5 rounded-lg px-4 text-sm font-semibold text-white disabled:opacity-50"
                          style={{ backgroundColor: color }}>
                          {saving ? <div className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" /> : <><Check className="h-4 w-4" /> Valider</>}
                        </button>
                        <button onClick={() => setActiveId(null)} className="flex h-10 w-10 shrink-0 items-center justify-center text-gray-400" aria-label="Annuler">
                          <X className="h-4 w-4" />
                        </button>
                      </div>
                    )}
                  </div>
                )
              })}
            </div>
          </div>
        ))}
      </div>
    </div>
  )
}
