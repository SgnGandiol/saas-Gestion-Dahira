'use client'

import { useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import { History, Undo2, UserRound, Wallet } from 'lucide-react'
import {
  CONTRIBUTION_HISTORY, CANCEL_CONTRIBUTION, type AuditEntry, type AuthorStat,
} from '@/graphql/queries/collectorAdmin'

const fcfa = (n: number) => `${Math.round(n).toLocaleString('fr-SN')} F`
const dateTime = (d: string) => new Date(d).toLocaleString('fr-FR', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
const ymd = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

const ACTIONS = {
  created:   { label: 'Encaissement', cls: 'bg-emerald-50 text-emerald-700' },
  updated:   { label: 'Correction',   cls: 'bg-blue-50 text-blue-700' },
  cancelled: { label: 'Annulation',   cls: 'bg-red-50 text-red-700' },
} as const

const TYPES: Record<string, string> = {
  cotisation: 'Ziar', transport: 'Transport', adiya: 'Adiya', don: 'Don', autre: 'Autre',
}

const FIELDS: Record<string, string> = {
  amount: 'Montant', paid_at: 'Date', status: 'Statut', notes: 'Note', period: 'Semaine',
  type: 'Type', member_id: 'Membre', event_id: 'Événement', cancel_reason: 'Motif',
}

type Period = '7' | '30' | '90' | 'all'

/**
 * Historique des saisies de paiements : qui a encaissé, corrigé ou annulé quoi.
 * Synthèse par auteur (comptes du bureau et membres financiers) et journal détaillé.
 */
export function ContributionHistoryPanel({ dahiraId, onChanged }: { dahiraId: string; onChanged?: () => void }) {
  const [author, setAuthor] = useState<string | null>(null)
  const [action, setAction] = useState<AuditEntry['action'] | null>(null)
  const [period, setPeriod] = useState<Period>('30')

  const [today] = useState(() => new Date())
  const from = period === 'all' ? null : ymd(new Date(today.getFullYear(), today.getMonth(), today.getDate() - Number(period)))
  const { data, loading, error, refetch } = useQuery<{ contributionHistory: { total: number; authors: AuthorStat[]; entries: AuditEntry[] } }>(
    CONTRIBUTION_HISTORY,
    { variables: { dahira_id: dahiraId, author, action, from, limit: 200 }, skip: !dahiraId, fetchPolicy: 'cache-and-network' },
  )
  const [cancel, { loading: cancelling }] = useMutation(CANCEL_CONTRIBUTION, {
    onCompleted: () => { refetch(); onChanged?.() },
    onError: (e) => alert(e.message),
  })

  const h = data?.contributionHistory

  function cancelEntry(e: AuditEntry) {
    const reason = prompt(`Annuler le paiement de ${e.member_name ?? '—'} (${fcfa(e.amount ?? 0)}) ?\n\nIl restera dans l'historique mais ne comptera plus dans les totaux.\nMotif :`)
    if (reason === null) return
    cancel({ variables: { id: e.contribution_id, reason: reason.trim() || null } })
  }

  return (
    <div className="space-y-4">
      {/* Filtres */}
      <div className="flex flex-wrap items-center gap-2">
        <div className="flex gap-1 rounded-lg bg-gray-100 p-1">
          {([['7', '7 jours'], ['30', '30 jours'], ['90', '3 mois'], ['all', 'Tout']] as [Period, string][]).map(([v, l]) => (
            <button key={v} onClick={() => setPeriod(v)}
              className={`rounded-md px-2.5 py-1 text-xs font-medium ${period === v ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'}`}>{l}</button>
          ))}
        </div>
        <select value={action ?? ''} onChange={e => setAction((e.target.value || null) as AuditEntry['action'] | null)}
          className="h-8 rounded-lg border border-gray-200 bg-white px-2 text-xs text-gray-700">
          <option value="">Toutes les actions</option>
          {Object.entries(ACTIONS).map(([v, a]) => <option key={v} value={v}>{a.label}s</option>)}
        </select>
        {author && (
          <button onClick={() => setAuthor(null)} className="rounded-full bg-violet-100 px-3 py-1 text-xs font-medium text-violet-700">
            {h?.authors.find(a => a.key === author)?.actor_name ?? 'Auteur'} ✕
          </button>
        )}
      </div>

      {error && <p className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error.message}</p>}

      {/* Synthèse par auteur */}
      <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
        {(h?.authors ?? []).map(a => (
          <button key={a.key} onClick={() => setAuthor(author === a.key ? null : a.key)}
            className={`rounded-xl border bg-white p-3 text-left transition-colors ${author === a.key ? 'border-violet-400 ring-2 ring-violet-100' : 'border-gray-200 hover:border-gray-300'}`}>
            <div className="flex items-center gap-2">
              <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${a.actor_kind === 'member' ? 'bg-emerald-50 text-emerald-600' : 'bg-gray-100 text-gray-500'}`}>
                {a.actor_kind === 'member' ? <Wallet className="h-4 w-4" /> : <UserRound className="h-4 w-4" />}
              </span>
              <div className="min-w-0">
                <p className="truncate text-sm font-semibold text-gray-900">{a.actor_name}</p>
                <p className="text-[11px] text-gray-500">{a.actor_kind === 'member' ? 'Membre financier' : a.actor_kind === 'user' ? 'Compte du bureau' : 'Saisies anciennes'}</p>
              </div>
            </div>
            <p className="mt-2 text-lg font-bold text-gray-900">{fcfa(a.created_amount)}</p>
            <p className="text-xs text-gray-500">
              {a.created_count} encaissement{a.created_count > 1 ? 's' : ''}
              {a.updated_count > 0 && ` · ${a.updated_count} correction${a.updated_count > 1 ? 's' : ''}`}
              {a.cancelled_count > 0 && <span className="text-red-600"> · {a.cancelled_count} annulation{a.cancelled_count > 1 ? 's' : ''}</span>}
            </p>
          </button>
        ))}
        {h && h.authors.length === 0 && (
          <p className="col-span-full rounded-xl border border-dashed border-gray-200 py-8 text-center text-sm text-gray-400">
            Aucune saisie sur la période.
          </p>
        )}
      </div>

      {/* Journal */}
      <div className="overflow-hidden rounded-xl border border-gray-200 bg-white">
        <div className="flex items-center justify-between border-b border-gray-100 px-4 py-3">
          <p className="flex items-center gap-2 text-sm font-semibold text-gray-900"><History className="h-4 w-4 text-gray-400" /> Journal</p>
          {h && <p className="text-xs text-gray-500">{h.total} action{h.total > 1 ? 's' : ''}{h.total > h.entries.length ? ` · ${h.entries.length} affichées` : ''}</p>}
        </div>
        {loading && !data ? (
          <div className="flex justify-center py-10"><div className="h-6 w-6 animate-spin rounded-full border-4 border-violet-500 border-t-transparent" /></div>
        ) : (
          <ul className="divide-y divide-gray-50">
            {(h?.entries ?? []).map(e => (
              <li key={e.id} className="flex flex-wrap items-start gap-x-3 gap-y-1 px-4 py-3">
                <span className={`mt-0.5 shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ${ACTIONS[e.action].cls}`}>{ACTIONS[e.action].label}</span>
                <div className="min-w-0 flex-1">
                  <p className="text-sm text-gray-900">
                    <span className="font-semibold">{e.member_name ?? '—'}</span>
                    <span className="text-gray-500"> · {TYPES[e.contribution_type ?? ''] ?? e.contribution_type}{e.event_name ? ` · ${e.event_name}` : ''}</span>
                  </p>
                  <p className="text-xs text-gray-500">
                    par <span className="font-medium text-gray-700">{e.actor_name}</span> · {dateTime(e.created_at)}
                  </p>
                  {e.action !== 'created' && e.changes.length > 0 && (
                    <p className="mt-0.5 text-xs text-gray-600">
                      {e.changes.map(c => `${FIELDS[c.field] ?? c.field} : ${c.before ?? '—'} → ${c.after ?? '—'}`).join(' · ')}
                    </p>
                  )}
                </div>
                <div className="flex shrink-0 items-center gap-2">
                  <p className={`text-sm font-bold ${e.cancelled ? 'text-gray-400 line-through' : 'text-gray-900'}`}>{e.amount != null ? fcfa(e.amount) : '—'}</p>
                  {e.action === 'created' && !e.cancelled && (
                    <button onClick={() => cancelEntry(e)} disabled={cancelling} title="Annuler ce paiement"
                      aria-label={`Annuler le paiement de ${e.member_name ?? ''}`}
                      className="flex h-7 w-7 items-center justify-center rounded-lg text-gray-400 hover:bg-red-50 hover:text-red-600 disabled:opacity-40">
                      <Undo2 className="h-3.5 w-3.5" />
                    </button>
                  )}
                </div>
              </li>
            ))}
            {h && h.entries.length === 0 && <li className="px-4 py-8 text-center text-sm text-gray-400">Rien à afficher.</li>}
          </ul>
        )}
      </div>
      <p className="text-xs text-gray-400">
        Les paiements enregistrés avant la mise en place de l&apos;historique n&apos;ont pas d&apos;auteur et n&apos;apparaissent pas ici.
      </p>
    </div>
  )
}
