'use client'

import { useMemo, useState } from 'react'
import Link from 'next/link'
import { useMutation, useQuery } from '@apollo/client/react'
import { ArrowLeft, Check, ClipboardCopy, Copy, KeyRound, MessageCircle, RefreshCw, Search, Smartphone } from 'lucide-react'
import { useActiveDahira, useActiveDahiraId } from '@/hooks/useActiveDahira'
import { useAuthStore } from '@/store/auth.store'
import {
  GENERATE_MEMBER_LOGIN_LINK,
  GENERATE_MEMBER_LOGIN_LINKS,
  MEMBER_ACCESS_OVERVIEW,
  MEMBER_LOGIN_LINKS,
  accessMessage,
  formatCode,
  openWhatsApp,
  toWhatsAppNumber,
  type MemberAccessRow,
  type MemberLinkRow,
} from '@/graphql/memberAccess'

const MANAGER_ROLES = ['super_admin', 'admin', 'secretaire']
const BATCH_MAX = 200

type AccessFilter = 'all' | 'with' | 'none' | 'connected' | 'never'
type GenderFilter = 'all' | 'female' | 'male'

type Row = MemberLinkRow & { gender: MemberAccessRow['gender'] | null; category_label: string | null; legacy_until: string | null }

/** Ligne à coller (WhatsApp, SMS…). */
const lineFor = (r: Row) => `${r.full_name} : ${r.url} — code ${formatCode(r.code!)}`

const shortDate = (v: string) => new Date(v).toLocaleDateString('fr-SN', { day: 'numeric', month: 'short' })

export default function MemberAccessPage() {
  const dahiraId = useActiveDahiraId()
  const dahira = useActiveDahira()
  const roles = useAuthStore((s) => s.user?.roles)
  const canManage = (roles ?? []).some((r) => MANAGER_ROLES.includes(r))

  const [search, setSearch] = useState('')
  const [accessFilter, setAccessFilter] = useState<AccessFilter>('all')
  const [genderFilter, setGenderFilter] = useState<GenderFilter>('all')
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const [confirming, setConfirming] = useState(false)
  const [copied, setCopied] = useState<string | null>(null)
  const [notice, setNotice] = useState<string | null>(null)

  const vars = { variables: { dahira_id: dahiraId }, skip: !dahiraId || !canManage, fetchPolicy: 'cache-and-network' as const }
  const { data, loading, refetch } = useQuery<{ memberLoginLinks: MemberLinkRow[] }>(MEMBER_LOGIN_LINKS, vars)
  const { data: overview, refetch: refetchOverview } = useQuery<{ memberAccessOverview: MemberAccessRow[] }>(MEMBER_ACCESS_OVERVIEW, vars)

  const [generateMany, { loading: generating, error: generateError }] = useMutation(GENERATE_MEMBER_LOGIN_LINKS)
  const [generateOne, { loading: generatingOne }] = useMutation(GENERATE_MEMBER_LOGIN_LINK)

  const all: Row[] = useMemo(() => {
    const info = new Map((overview?.memberAccessOverview ?? []).map((o) => [o.member_id, o]))
    return (data?.memberLoginLinks ?? []).map((l) => {
      const o = info.get(l.member_id)
      return { ...l, gender: o?.gender ?? null, category_label: o?.category_label ?? null, legacy_until: o?.pending_link_expires_at ?? null }
    })
  }, [data, overview])

  const match: Record<AccessFilter, (r: Row) => boolean> = {
    all: () => true,
    with: (r) => !!r.url,
    none: (r) => !r.url,
    connected: (r) => r.active_devices > 0,
    never: (r) => r.active_devices === 0,
  }

  const rows = useMemo(() => {
    const q = search.trim().toLowerCase()
    return all.filter((r) => {
      if (q && !r.full_name.toLowerCase().includes(q) && !r.phone?.includes(q) && !r.code?.toLowerCase().includes(q.replace(/[^a-z0-9]/g, ''))) return false
      if (genderFilter !== 'all' && r.gender !== genderFilter) return false
      return match[accessFilter](r)
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [all, search, genderFilter, accessFilter])

  if (!canManage) {
    return <p className="text-sm text-gray-500">Seuls les administrateurs et secrétaires gèrent les accès des membres.</p>
  }

  const allVisibleSelected = rows.length > 0 && rows.every((r) => selected.has(r.member_id))
  const selectedRows = rows.filter((r) => selected.has(r.member_id))
  const replacing = selectedRows.filter((r) => r.url).length
  const withLink = rows.filter((r) => r.url && r.code)

  function toggle(id: string) {
    setSelected((prev) => {
      const next = new Set(prev)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })
  }

  function toggleAll() {
    setSelected((prev) => {
      const next = new Set(prev)
      rows.forEach((r) => (allVisibleSelected ? next.delete(r.member_id) : next.add(r.member_id)))
      return next
    })
  }

  function refreshAll() {
    refetch()
    refetchOverview()
  }

  async function handleGenerate() {
    setConfirming(false)
    const ids = selectedRows.map((r) => r.member_id).slice(0, BATCH_MAX)
    const res = await generateMany({ variables: { member_ids: ids } }).catch(() => null)
    if (!res?.data) return
    setSelected(new Set())
    setNotice(`${ids.length} lien${ids.length > 1 ? 's' : ''} généré${ids.length > 1 ? 's' : ''}.`)
    setAccessFilter('with')
    refreshAll()
  }

  async function regenerate(r: Row) {
    const msg = r.url
      ? `Régénérer le lien de ${r.full_name} ?\n\nL'ancien lien et l'ancien code ne fonctionneront plus. Ses appareils déjà connectés restent connectés.`
      : `Générer le lien de ${r.full_name} ?`
    if (!confirm(msg)) return
    await generateOne({ variables: { member_id: r.member_id } }).catch((e: Error) => alert(e.message))
    refreshAll()
  }

  async function copy(key: string, text: string) {
    await navigator.clipboard.writeText(text)
    setCopied(key)
    setTimeout(() => setCopied((c) => (c === key ? null : c)), 2000)
  }

  const counts = Object.fromEntries((Object.keys(match) as AccessFilter[]).map((k) => [k, all.filter(match[k]).length])) as Record<AccessFilter, number>
  const TABS: { id: AccessFilter; label: string }[] = [
    { id: 'all', label: 'Tous' },
    { id: 'with', label: 'Avec lien' },
    { id: 'none', label: 'Sans lien' },
    { id: 'connected', label: 'Connectés' },
    { id: 'never', label: 'Jamais connectés' },
  ]

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <Link href="/dashboard/members" className="mb-2 inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
            <ArrowLeft className="h-4 w-4" /> Membres
          </Link>
          <h1 className="text-2xl font-bold text-gray-900">Liens de connexion</h1>
          <p className="mt-0.5 text-sm text-gray-400">
            Un lien et un code permanents par membre, valables sur tous ses appareils jusqu&apos;à régénération.
          </p>
        </div>
        {withLink.length > 0 && (
          <button
            onClick={() => copy('all', withLink.map(lineFor).join('\n'))}
            className="flex h-10 items-center gap-2 rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white hover:bg-emerald-700">
            {copied === 'all' ? <Check className="h-4 w-4" /> : <ClipboardCopy className="h-4 w-4" />}
            {copied === 'all' ? 'Copié' : `Copier les ${withLink.length} liens affichés`}
          </button>
        )}
      </div>

      {notice && (
        <p className="flex items-center justify-between rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
          {notice}
          <button onClick={() => setNotice(null)} className="text-xs font-semibold">OK</button>
        </p>
      )}

      <div className="flex flex-wrap gap-2">
        {TABS.map((t) => (
          <button
            key={t.id}
            onClick={() => setAccessFilter(t.id)}
            aria-pressed={accessFilter === t.id}
            className={`rounded-xl px-3 py-1.5 text-sm font-semibold transition-colors ${
              accessFilter === t.id ? 'bg-emerald-600 text-white' : 'border border-gray-200 bg-white text-gray-600 hover:bg-gray-50'
            }`}>
            {t.label} <span className="opacity-70">{counts[t.id]}</span>
          </button>
        ))}
      </div>

      <div className="flex flex-col gap-2 sm:flex-row">
        <div className="relative flex-1">
          <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          <input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Rechercher un nom, un numéro ou un code…"
            className="h-10 w-full rounded-xl border border-gray-200 bg-white pl-9 pr-3 text-sm outline-none focus:border-emerald-500"
          />
        </div>
        <select
          value={genderFilter}
          onChange={(e) => setGenderFilter(e.target.value as GenderFilter)}
          className="h-10 rounded-xl border border-gray-200 bg-white px-3 text-sm">
          <option value="all">Femmes et hommes</option>
          <option value="female">Femmes</option>
          <option value="male">Hommes</option>
        </select>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <label className="flex cursor-pointer items-center gap-3 border-b border-gray-100 bg-gray-50 px-4 py-2.5 text-xs font-semibold uppercase tracking-wide text-gray-500">
          <input type="checkbox" checked={allVisibleSelected} onChange={toggleAll} className="h-4 w-4 accent-emerald-600" />
          Tout sélectionner ({rows.length})
        </label>

        {loading && !data ? (
          <div className="flex justify-center py-10">
            <span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" />
          </div>
        ) : rows.length === 0 ? (
          <p className="py-10 text-center text-sm text-gray-400">Aucun membre dans cette vue.</p>
        ) : (
          <ul className="divide-y divide-gray-50">
            {rows.map((r) => (
              <li key={r.member_id} className="flex flex-col gap-2 px-4 py-3 lg:flex-row lg:items-center">
                <label className="flex min-w-0 flex-1 cursor-pointer items-center gap-3">
                  <input
                    type="checkbox"
                    checked={selected.has(r.member_id)}
                    onChange={() => toggle(r.member_id)}
                    className="h-4 w-4 shrink-0 accent-emerald-600"
                  />
                  <div className="min-w-0">
                    <p className="truncate text-sm font-semibold text-gray-900">
                      {r.full_name}
                      {r.category_label && <span className="ml-2 text-xs font-semibold text-gray-400">{r.category_label}</span>}
                    </p>
                    <p className="flex flex-wrap gap-x-2 text-xs text-gray-400">
                      {r.phone && <span>{r.phone}</span>}
                      {r.active_devices > 0 ? (
                        <span className="inline-flex items-center gap-1 font-medium text-emerald-700">
                          <Smartphone className="h-3 w-3" /> {r.active_devices} appareil{r.active_devices > 1 ? 's' : ''}
                          {r.last_seen_at && ` · vu le ${shortDate(r.last_seen_at)}`}
                        </span>
                      ) : (
                        <span>Jamais connecté</span>
                      )}
                      {r.url && <span>{r.uses_count} connexion{r.uses_count > 1 ? 's' : ''} avec ce lien</span>}
                      {!r.url && r.legacy_until && <span className="text-amber-600">Ancien lien valable jusqu&apos;au {shortDate(r.legacy_until)}</span>}
                    </p>
                  </div>
                </label>

                {r.url && r.code ? (
                  <div className="flex flex-wrap items-center gap-1.5 pl-7 lg:pl-0">
                    <button
                      onClick={() => copy(`code-${r.member_id}`, r.code!)}
                      title="Copier le code"
                      className="h-9 rounded-lg bg-gray-50 px-3 font-mono text-sm font-bold tracking-wider text-gray-800 hover:bg-gray-100">
                      {copied === `code-${r.member_id}` ? 'Copié' : formatCode(r.code)}
                    </button>
                    <button
                      onClick={() => copy(r.member_id, lineFor(r))}
                      className="flex h-9 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                      {copied === r.member_id ? <Check className="h-3.5 w-3.5 text-emerald-600" /> : <Copy className="h-3.5 w-3.5" />}
                      {copied === r.member_id ? 'Copié' : 'Lien'}
                    </button>
                    <button
                      onClick={() => openWhatsApp(r.phone, accessMessage(r.full_name, r.url!, r.code!, dahira?.name))}
                      title={toWhatsAppNumber(r.phone) ? 'Envoyer par WhatsApp' : 'Partager sur WhatsApp (aucun numéro enregistré)'}
                      className="flex h-9 items-center gap-1.5 rounded-lg bg-emerald-50 px-3 text-xs font-semibold text-emerald-700 hover:bg-emerald-100">
                      <MessageCircle className="h-3.5 w-3.5" /> WhatsApp
                    </button>
                    <button
                      onClick={() => regenerate(r)}
                      disabled={generatingOne}
                      title="Régénérer (l'ancien lien ne fonctionnera plus)"
                      aria-label={`Régénérer le lien de ${r.full_name}`}
                      className="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-40">
                      <RefreshCw className="h-3.5 w-3.5" />
                    </button>
                  </div>
                ) : (
                  <div className="pl-7 lg:pl-0">
                    <button
                      onClick={() => regenerate(r)}
                      disabled={generatingOne}
                      className="flex h-9 items-center gap-1.5 rounded-lg border border-emerald-200 bg-white px-3 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-40">
                      <KeyRound className="h-3.5 w-3.5" /> Générer le lien
                    </button>
                  </div>
                )}
              </li>
            ))}
          </ul>
        )}
      </div>

      {/* Barre d'action : génération en lot */}
      {selectedRows.length > 0 && (
        <div className="sticky bottom-4 rounded-2xl border border-gray-100 bg-white p-4 shadow-lg">
          {confirming ? (
            <div className="space-y-3">
              <p className="text-sm text-gray-700">
                Générer {selectedRows.length} lien{selectedRows.length > 1 ? 's' : ''} ?
                {replacing > 0 && (
                  <> Le lien actuel de <strong>{replacing} membre{replacing > 1 ? 's' : ''}</strong> sera remplacé et ne fonctionnera plus.</>
                )}
                {' '}Les appareils déjà connectés restent connectés.
              </p>
              <div className="flex gap-2">
                <button
                  onClick={handleGenerate}
                  disabled={generating}
                  className="h-10 flex-1 rounded-xl bg-emerald-600 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                  {generating ? 'Génération…' : 'Confirmer'}
                </button>
                <button
                  onClick={() => setConfirming(false)}
                  className="h-10 flex-1 rounded-xl border border-gray-200 text-sm font-semibold text-gray-700">
                  Annuler
                </button>
              </div>
            </div>
          ) : (
            <button
              onClick={() => setConfirming(true)}
              disabled={selectedRows.length > BATCH_MAX}
              className="flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
              <KeyRound className="h-4 w-4" />
              {replacing === selectedRows.length ? 'Régénérer' : 'Générer'} les liens ({selectedRows.length})
            </button>
          )}
          {selectedRows.length > BATCH_MAX && (
            <p className="mt-2 text-xs text-red-600">Maximum {BATCH_MAX} membres à la fois.</p>
          )}
          {generateError && <p className="mt-2 text-xs text-red-600">{generateError.message}</p>}
        </div>
      )}
    </div>
  )
}
