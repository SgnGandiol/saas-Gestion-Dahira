'use client'

import { useMemo, useState } from 'react'
import { useRouter } from 'next/navigation'
import { useMutation, useQuery } from '@apollo/client/react'
import { ArrowLeft, Bus, Check, CheckCircle2, Pencil, Search, Undo2, Wallet, X } from 'lucide-react'
import {
  COLLECTOR_MEMBERS, COLLECTOR_MEMBER, MY_COLLECTIONS, COLLECTOR_RECORD, COLLECTOR_UPDATE, COLLECTOR_CANCEL,
  type CollectorMember, type CollectorMemberDetail, type CollectorEntry,
} from '@/graphql/collector'

const fcfa = (n: number) => `${Math.round(n).toLocaleString('fr-SN')} F`
const shortDate = (d: string) => new Date(`${d.slice(0, 10)}T00:00:00`).toLocaleDateString('fr-SN', { day: 'numeric', month: 'short' })
const time = (d: string) => new Date(d).toLocaleTimeString('fr-SN', { hour: '2-digit', minute: '2-digit' })

/** Ce que le financier encaisse : une semaine du Ziar, ou une ligne d'événement / de transport. */
type Target =
  | { kind: 'cotisation'; period: string; remaining: number; label: string }
  | { kind: 'event' | 'transport'; event_id: string; remaining: number; label: string }

const KIND_LABELS: Record<CollectorEntry['kind'], string> = {
  cotisation: 'Ziar', event: 'Événement', transport: 'Transport', autre: 'Autre',
}

export default function CollectPage() {
  const router = useRouter()
  const [tab, setTab] = useState<'encaisser' | 'saisies'>('encaisser')

  return (
    <div className="space-y-4">
      <header className="flex items-center gap-3 pt-2">
        <button onClick={() => router.push('/espace')} className="rounded-xl p-2 text-gray-500 hover:bg-gray-100" aria-label="Retour">
          <ArrowLeft className="h-5 w-5" />
        </button>
        <h1 className="flex items-center gap-2 text-xl font-bold text-gray-900">
          <Wallet className="h-5 w-5 text-emerald-600" /> Encaisser
        </h1>
      </header>

      <div className="grid grid-cols-2 gap-1 rounded-2xl bg-gray-100 p-1">
        {(['encaisser', 'saisies'] as const).map(t => (
          <button key={t} onClick={() => setTab(t)}
            className={`rounded-xl py-2 text-sm font-semibold ${tab === t ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'}`}>
            {t === 'encaisser' ? 'Nouveau paiement' : 'Mes saisies'}
          </button>
        ))}
      </div>

      {tab === 'encaisser' ? <NewPayment onDone={() => setTab('saisies')} /> : <MyEntries />}
    </div>
  )
}

// ─────────────────────────────────────────────────────────────
//  Nouveau paiement : membre → ce qu'il paie → montant
// ─────────────────────────────────────────────────────────────

function NewPayment({ onDone }: { onDone: () => void }) {
  const [search, setSearch] = useState('')
  const [memberId, setMemberId] = useState<string | null>(null)
  const [target, setTarget] = useState<Target | null>(null)
  const [amount, setAmount] = useState('')
  const [notes, setNotes] = useState('')

  const { data: membersData, loading, error } = useQuery<{ collectorMembers: CollectorMember[] }>(COLLECTOR_MEMBERS)
  const { data: detailData, loading: loadingDetail } = useQuery<{ collectorMember: CollectorMemberDetail }>(COLLECTOR_MEMBER, {
    variables: { member_id: memberId }, skip: !memberId, fetchPolicy: 'network-only',
  })
  const [record, { loading: saving }] = useMutation(COLLECTOR_RECORD, {
    refetchQueries: ['MyCollections', 'CollectorMember', 'MemberSpace', 'MyZiar'],
    onError: (e) => alert(e.message),
  })

  const members = membersData?.collectorMembers ?? []
  const term = search.trim().toLowerCase()
  const filtered = term ? members.filter(m => m.full_name.toLowerCase().includes(term)) : members
  const detail = memberId ? detailData?.collectorMember : undefined

  function choose(t: Target) {
    setTarget(t)
    setAmount(t.remaining > 0 ? String(t.remaining) : '')
  }

  function reset() {
    setMemberId(null); setTarget(null); setAmount(''); setNotes(''); setSearch('')
  }

  async function submit() {
    if (!memberId || !target) return
    const value = parseFloat(amount)
    if (!value || value <= 0) return alert('Saisissez un montant.')
    const input = {
      member_id: memberId,
      kind: target.kind,
      amount: value,
      notes: notes.trim() || null,
      ...(target.kind === 'cotisation' ? { period: target.period } : { event_id: target.event_id }),
    }
    const res = await record({ variables: { input } })
    if (res.data) {
      reset()
      onDone()
    }
  }

  if (error) {
    return <p className="rounded-2xl bg-red-50 p-4 text-sm text-red-700">{error.message}</p>
  }

  // Étape 1 : choisir le membre
  if (!memberId) {
    return (
      <section className="space-y-3">
        <div className="relative">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          <input value={search} onChange={e => setSearch(e.target.value)} placeholder="Rechercher un membre…" autoFocus
            className="h-12 w-full rounded-2xl border border-gray-200 bg-white pl-10 pr-3 text-base focus:border-emerald-500 focus:outline-none" />
        </div>
        {loading && !membersData ? (
          <div className="flex justify-center py-8"><span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" /></div>
        ) : (
          <ul className="divide-y divide-gray-50 overflow-hidden rounded-2xl border border-gray-100 bg-white">
            {filtered.slice(0, 60).map(m => (
              <li key={m.id}>
                <button onClick={() => setMemberId(m.id)} className="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-gray-50">
                  <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white"
                    style={{ backgroundColor: m.category_color ?? '#9ca3af' }}>{m.full_name.charAt(0)}</span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold text-gray-900">{m.full_name}</span>
                    <span className="text-xs text-gray-500">{m.category_label ?? 'Sans catégorie'}{m.weekly_amount ? ` · ${fcfa(m.weekly_amount)}/semaine` : ''}</span>
                  </span>
                </button>
              </li>
            ))}
            {filtered.length === 0 && <li className="px-4 py-6 text-center text-sm text-gray-400">Aucun membre</li>}
          </ul>
        )}
      </section>
    )
  }

  // Étape 2 et 3 : ce qu'il paie, puis le montant
  return (
    <section className="space-y-3">
      <div className="flex items-center justify-between rounded-2xl bg-white p-4 shadow-sm">
        <div className="min-w-0">
          <p className="truncate text-base font-bold text-gray-900">{detail?.full_name ?? '…'}</p>
          {detail && <p className="text-xs text-gray-500">{detail.category_label ?? 'Sans catégorie'} · {fcfa(detail.weekly_amount)}/semaine</p>}
        </div>
        <button onClick={reset} className="shrink-0 rounded-xl px-3 py-1.5 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Changer</button>
      </div>

      {loadingDetail || !detail ? (
        <div className="flex justify-center py-8"><span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" /></div>
      ) : (
        <>
          <div className="rounded-2xl bg-white p-4 shadow-sm">
            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Cotisation Ziar</p>
            <div className="space-y-1.5">
              {detail.weeks.map(w => {
                const active = target?.kind === 'cotisation' && target.period === w.period
                const done = w.due > 0 && w.remaining === 0
                return (
                  <button key={w.period} disabled={done}
                    onClick={() => choose({ kind: 'cotisation', period: w.period, remaining: w.remaining, label: `Ziar · tour du ${shortDate(w.period)}` })}
                    className={`flex w-full items-center justify-between rounded-xl border px-3 py-2.5 text-left text-sm ${active ? 'border-emerald-500 bg-emerald-50' : 'border-gray-200'} ${done ? 'opacity-60' : ''}`}>
                    <span>
                      <span className="font-medium text-gray-900">Tour du {shortDate(w.period)}</span>
                      {w.pending && <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-700">différé</span>}
                    </span>
                    {done
                      ? <span className="flex items-center gap-1 text-xs font-semibold text-emerald-600"><CheckCircle2 className="h-4 w-4" /> payé</span>
                      : <span className="text-xs text-gray-500">{w.paid > 0 ? `reste ${fcfa(w.remaining)}` : fcfa(w.due)}</span>}
                  </button>
                )
              })}
            </div>
          </div>

          {detail.events.length > 0 && (
            <div className="rounded-2xl bg-white p-4 shadow-sm">
              <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Événements en cours</p>
              <div className="space-y-1.5">
                {detail.events.map(l => {
                  const active = target && target.kind === l.kind && 'event_id' in target && target.event_id === l.event_id
                  const blocked = !l.travels || (l.due > 0 && l.remaining === 0)
                  return (
                    <button key={`${l.event_id}-${l.kind}`} disabled={blocked}
                      onClick={() => choose({ kind: l.kind, event_id: l.event_id, remaining: l.remaining, label: `${l.kind === 'transport' ? 'Transport · ' : ''}${l.event_name}` })}
                      className={`flex w-full items-center justify-between gap-2 rounded-xl border px-3 py-2.5 text-left text-sm ${active ? 'border-emerald-500 bg-emerald-50' : 'border-gray-200'} ${blocked ? 'opacity-60' : ''}`}>
                      <span className="flex min-w-0 items-center gap-2">
                        <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: l.color ?? '#9ca3af' }} />
                        {l.kind === 'transport' && <Bus className="h-4 w-4 shrink-0 text-gray-400" />}
                        <span className="truncate font-medium text-gray-900">{l.event_name}</span>
                      </span>
                      <span className="shrink-0 text-xs text-gray-500">
                        {!l.travels ? 'ne voyage pas' : l.remaining === 0 ? 'payé' : `reste ${fcfa(l.remaining)}`}
                      </span>
                    </button>
                  )
                })}
              </div>
            </div>
          )}

          {target && (
            <div className="sticky bottom-3 space-y-3 rounded-2xl border border-emerald-200 bg-white p-4 shadow-lg">
              <p className="text-sm font-semibold text-gray-900">{target.label}</p>
              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">Montant reçu (FCFA)</label>
                <input type="number" inputMode="numeric" min={0} step={50} value={amount} onChange={e => setAmount(e.target.value)}
                  className="h-12 w-full rounded-xl border border-emerald-300 px-3 text-lg font-bold text-gray-900 focus:outline-none focus:ring-2 focus:ring-emerald-500/20" />
              </div>
              <input value={notes} onChange={e => setNotes(e.target.value)} placeholder="Note (facultatif)"
                className="h-10 w-full rounded-xl border border-gray-200 px-3 text-base focus:border-emerald-500 focus:outline-none" />
              <button onClick={submit} disabled={saving || !amount || parseFloat(amount) <= 0}
                className="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 text-base font-bold text-white disabled:opacity-50">
                {saving ? <span className="h-5 w-5 animate-spin rounded-full border-2 border-white border-t-transparent" /> : <><Check className="h-5 w-5" /> Valider {amount ? fcfa(parseFloat(amount) || 0) : ''}</>}
              </button>
            </div>
          )}
        </>
      )}
    </section>
  )
}

// ─────────────────────────────────────────────────────────────
//  Mes saisies : corriger / annuler pendant 24 h
// ─────────────────────────────────────────────────────────────

function MyEntries() {
  const { data, loading, error } = useQuery<{ myCollections: CollectorEntry[] }>(MY_COLLECTIONS, {
    variables: { limit: 100 }, fetchPolicy: 'cache-and-network',
  })
  const [editing, setEditing] = useState<{ id: string; amount: string } | null>(null)
  const [cancelling, setCancelling] = useState<{ id: string; reason: string } | null>(null)
  const opts = { refetchQueries: ['MyCollections', 'MemberSpace', 'MyZiar'], onError: (e: Error) => alert(e.message) }
  const [update, { loading: updating }] = useMutation(COLLECTOR_UPDATE, { ...opts, onCompleted: () => setEditing(null) })
  const [cancel, { loading: cancelling_ }] = useMutation(COLLECTOR_CANCEL, { ...opts, onCompleted: () => setCancelling(null) })

  const entries = useMemo(() => data?.myCollections ?? [], [data])
  const todayTotal = useMemo(() => {
    const today = new Date().toDateString()
    return entries
      .filter(e => !e.cancelled && e.recorded_at && new Date(e.recorded_at).toDateString() === today)
      .reduce((s, e) => s + e.amount, 0)
  }, [entries])

  if (loading && !data) return <div className="flex justify-center py-8"><span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" /></div>
  if (error) return <p className="rounded-2xl bg-red-50 p-4 text-sm text-red-700">{error.message}</p>

  return (
    <section className="space-y-3">
      <div className="rounded-2xl bg-emerald-50 p-4">
        <p className="text-xs font-semibold uppercase tracking-wide text-emerald-700">Encaissé aujourd&apos;hui</p>
        <p className="mt-0.5 text-2xl font-bold text-emerald-900">{fcfa(todayTotal)}</p>
      </div>

      {entries.length === 0 && <p className="py-8 text-center text-sm text-gray-400">Aucune saisie pour le moment.</p>}

      <ul className="space-y-2">
        {entries.map(e => (
          <li key={e.id} className={`rounded-2xl border border-gray-100 bg-white p-3 shadow-sm ${e.cancelled ? 'opacity-60' : ''}`}>
            <div className="flex items-start justify-between gap-2">
              <div className="min-w-0">
                <p className={`truncate text-sm font-semibold text-gray-900 ${e.cancelled ? 'line-through' : ''}`}>{e.member_name}</p>
                <p className="text-xs text-gray-500">
                  {KIND_LABELS[e.kind]}{e.event_name ? ` · ${e.event_name}` : ''}{e.kind === 'cotisation' && e.period ? ` · tour du ${shortDate(e.period)}` : ''}
                  {e.recorded_at ? ` · ${shortDate(e.recorded_at)} ${time(e.recorded_at)}` : ''}
                </p>
                {e.cancelled && <p className="text-xs font-semibold text-red-600">Annulée</p>}
                {e.notes && !e.cancelled && <p className="text-xs italic text-gray-500">{e.notes}</p>}
              </div>
              <p className={`shrink-0 text-sm font-bold ${e.cancelled ? 'text-gray-400 line-through' : 'text-gray-900'}`}>{fcfa(e.amount)}</p>
            </div>

            {e.editable && editing?.id !== e.id && cancelling?.id !== e.id && (
              <div className="mt-2 flex gap-2">
                <button onClick={() => setEditing({ id: e.id, amount: String(e.amount) })}
                  className="flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-gray-200 py-2 text-xs font-semibold text-gray-700">
                  <Pencil className="h-3.5 w-3.5" /> Corriger
                </button>
                <button onClick={() => setCancelling({ id: e.id, reason: '' })}
                  className="flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-red-200 py-2 text-xs font-semibold text-red-600">
                  <Undo2 className="h-3.5 w-3.5" /> Annuler
                </button>
              </div>
            )}
            {e.editable && e.editable_until && editing?.id !== e.id && cancelling?.id !== e.id && (
              <p className="mt-1 text-[11px] text-gray-400">Modifiable jusqu&apos;au {shortDate(e.editable_until)} à {time(e.editable_until)}</p>
            )}

            {editing?.id === e.id && (
              <div className="mt-2 flex gap-2">
                <input type="number" inputMode="numeric" value={editing.amount} onChange={ev => setEditing({ ...editing, amount: ev.target.value })}
                  className="h-10 min-w-0 flex-1 rounded-xl border border-emerald-300 px-3 text-base font-semibold" autoFocus />
                <button disabled={updating || !(parseFloat(editing.amount) > 0)}
                  onClick={() => update({ variables: { id: e.id, amount: parseFloat(editing.amount) } })}
                  className="rounded-xl bg-emerald-600 px-3 text-sm font-semibold text-white disabled:opacity-50">OK</button>
                <button onClick={() => setEditing(null)} className="px-2 text-gray-400" aria-label="Fermer"><X className="h-4 w-4" /></button>
              </div>
            )}

            {cancelling?.id === e.id && (
              <div className="mt-2 space-y-2">
                <input value={cancelling.reason} onChange={ev => setCancelling({ ...cancelling, reason: ev.target.value })}
                  placeholder="Motif (ex. erreur de membre)" autoFocus
                  className="h-10 w-full rounded-xl border border-red-200 px-3 text-base" />
                <div className="flex gap-2">
                  <button onClick={() => setCancelling(null)} className="flex-1 rounded-xl border border-gray-200 py-2 text-sm font-semibold text-gray-600">Garder</button>
                  <button disabled={cancelling_}
                    onClick={() => cancel({ variables: { id: e.id, reason: cancelling.reason.trim() || null } })}
                    className="flex-1 rounded-xl bg-red-600 py-2 text-sm font-semibold text-white disabled:opacity-50">Annuler la saisie</button>
                </div>
              </div>
            )}
          </li>
        ))}
      </ul>
    </section>
  )
}
