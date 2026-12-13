'use client'

import { useMemo, useState } from 'react'
import Link from 'next/link'
import { useMutation, useQuery } from '@apollo/client/react'
import { ArrowLeft, Check, ClipboardCopy, Copy, KeyRound, MessageCircle, Search, Smartphone } from 'lucide-react'
import { useActiveDahira, useActiveDahiraId } from '@/hooks/useActiveDahira'
import { useAuthStore } from '@/store/auth.store'
import {
  GENERATE_MEMBER_LOGIN_LINKS,
  MEMBER_ACCESS_OVERVIEW,
  type GeneratedLoginLink,
  type MemberAccessRow,
} from '@/graphql/memberAccess'

const MANAGER_ROLES = ['super_admin', 'admin', 'secretaire']
const BATCH_MAX = 200

type AccessFilter = 'all' | 'none' | 'pending' | 'connected'
type GenderFilter = 'all' | 'female' | 'male'

/** Ligne à coller (WhatsApp, SMS…) : nom, lien, puis code pour l'application iPhone. */
function lineFor(l: GeneratedLoginLink): string {
  return `${l.full_name} : ${l.url} — code ${l.code.slice(0, 3)} ${l.code.slice(3)}`
}

function messageFor(l: GeneratedLoginLink, dahiraName?: string): string {
  return (
    `Assalamou alaykoum ${l.full_name},\n\n` +
    `Voici votre accès personnel à l'espace membre de ${dahiraName ?? 'notre dahira'} :\n${l.url}\n\n` +
    `Sur iPhone, ouvrez l'application installée et saisissez le code : ${l.code}\n\n` +
    `Ce lien est personnel et ne fonctionne qu'une fois.`
  )
}

function toWhatsAppNumber(phone?: string | null): string | null {
  if (!phone) return null
  let digits = phone.replace(/\D/g, '')
  if (digits.startsWith('00')) digits = digits.slice(2)
  if (digits.length === 9) digits = '221' + digits
  return digits.length >= 11 ? digits : null
}

function status(row: MemberAccessRow): { label: string; cls: string } {
  if (row.active_devices > 0) {
    return { label: `Connecté · ${row.active_devices} appareil${row.active_devices > 1 ? 's' : ''}`, cls: 'bg-emerald-50 text-emerald-700' }
  }
  if (row.pending_link_expires_at) {
    const until = new Date(row.pending_link_expires_at).toLocaleDateString('fr-SN', { day: 'numeric', month: 'short' })
    return { label: `Lien en attente (→ ${until})`, cls: 'bg-amber-50 text-amber-700' }
  }
  return { label: 'Pas encore d’accès', cls: 'bg-gray-100 text-gray-500' }
}

export default function MemberAccessPage() {
  const dahiraId = useActiveDahiraId()
  const dahira = useActiveDahira()
  const roles = useAuthStore((s) => s.user?.roles)
  const canManage = (roles ?? []).some((r) => MANAGER_ROLES.includes(r))

  const [search, setSearch] = useState('')
  const [accessFilter, setAccessFilter] = useState<AccessFilter>('none')
  const [genderFilter, setGenderFilter] = useState<GenderFilter>('all')
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const [confirming, setConfirming] = useState(false)
  const [links, setLinks] = useState<GeneratedLoginLink[] | null>(null)
  const [copied, setCopied] = useState<string | null>(null)

  const { data, loading, refetch } = useQuery<{ memberAccessOverview: MemberAccessRow[] }>(MEMBER_ACCESS_OVERVIEW, {
    variables: { dahira_id: dahiraId },
    skip: !dahiraId || !canManage,
    fetchPolicy: 'cache-and-network',
  })
  const [generate, { loading: generating, error: generateError }] =
    useMutation<{ generateMemberLoginLinks: GeneratedLoginLink[] }>(GENERATE_MEMBER_LOGIN_LINKS)

  const rows = useMemo(() => {
    const all = (data?.memberAccessOverview ?? []).filter((r) => r.is_active)
    const q = search.trim().toLowerCase()
    return all.filter((r) => {
      if (q && !r.full_name.toLowerCase().includes(q) && !r.phone?.includes(q)) return false
      if (genderFilter !== 'all' && r.gender !== genderFilter) return false
      if (accessFilter === 'connected') return r.active_devices > 0
      if (accessFilter === 'pending') return r.active_devices === 0 && !!r.pending_link_expires_at
      if (accessFilter === 'none') return r.active_devices === 0 && !r.pending_link_expires_at
      return true
    })
  }, [data, search, genderFilter, accessFilter])

  const counts = useMemo(() => {
    const all = (data?.memberAccessOverview ?? []).filter((r) => r.is_active)
    return {
      all: all.length,
      none: all.filter((r) => r.active_devices === 0 && !r.pending_link_expires_at).length,
      pending: all.filter((r) => r.active_devices === 0 && !!r.pending_link_expires_at).length,
      connected: all.filter((r) => r.active_devices > 0).length,
    }
  }, [data])

  if (!canManage) {
    return <p className="text-sm text-gray-500">Seuls les administrateurs et secrétaires gèrent les accès des membres.</p>
  }

  const allVisibleSelected = rows.length > 0 && rows.every((r) => selected.has(r.member_id))
  const selectedRows = rows.filter((r) => selected.has(r.member_id))
  const overwrites = selectedRows.filter((r) => r.pending_link_expires_at).length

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

  async function handleGenerate() {
    setConfirming(false)
    const ids = selectedRows.map((r) => r.member_id).slice(0, BATCH_MAX)
    const res = await generate({ variables: { member_ids: ids } }).catch(() => null)
    if (!res?.data) return
    setLinks(res.data.generateMemberLoginLinks)
    setSelected(new Set())
    refetch()
  }

  async function copy(key: string, text: string) {
    await navigator.clipboard.writeText(text)
    setCopied(key)
    setTimeout(() => setCopied((c) => (c === key ? null : c)), 2000)
  }

  // ── Résultat : liste à copier-coller ─────────────────────────
  if (links) {
    const all = links.map(lineFor).join('\n')
    return (
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-2xl font-bold text-gray-900">Liens générés</h1>
            <p className="mt-0.5 text-sm text-gray-400">
              {links.length} lien{links.length > 1 ? 's' : ''} · usage unique · valables 7 jours
            </p>
          </div>
          <div className="flex gap-2">
            <button
              onClick={() => copy('all', all)}
              className="flex h-10 items-center gap-2 rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white hover:bg-emerald-700">
              {copied === 'all' ? <Check className="h-4 w-4" /> : <ClipboardCopy className="h-4 w-4" />}
              {copied === 'all' ? 'Tout est copié' : 'Copier tout'}
            </button>
            <button
              onClick={() => setLinks(null)}
              className="h-10 rounded-xl border border-gray-200 bg-white px-4 text-sm font-semibold text-gray-700 hover:bg-gray-50">
              Terminé
            </button>
          </div>
        </div>

        <p className="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
          Ces liens ne seront plus affichés après avoir quitté cette page. Copiez-les maintenant :
          les régénérer invalide ceux-ci.
        </p>

        <ul className="divide-y divide-gray-100 overflow-hidden rounded-2xl border border-gray-100 bg-white">
          {links.map((l) => {
            const wa = toWhatsAppNumber(l.phone)
            return (
              <li key={l.member_id} className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center">
                <div className="min-w-0 flex-1">
                  <p className="text-sm font-semibold text-gray-900">{l.full_name}</p>
                  <p className="truncate font-mono text-xs text-gray-500">{l.url}</p>
                </div>
                <span className="shrink-0 font-mono text-sm font-bold tracking-widest text-gray-800">
                  {l.code.slice(0, 3)} {l.code.slice(3)}
                </span>
                <div className="flex shrink-0 gap-1.5">
                  <button
                    onClick={() => copy(l.member_id, lineFor(l))}
                    className="flex h-9 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                    {copied === l.member_id ? <Check className="h-3.5 w-3.5 text-emerald-600" /> : <Copy className="h-3.5 w-3.5" />}
                    {copied === l.member_id ? 'Copié' : 'Copier'}
                  </button>
                  <button
                    onClick={() => window.open(`${wa ? `https://wa.me/${wa}` : 'https://wa.me/'}?text=${encodeURIComponent(messageFor(l, dahira?.name))}`, '_blank')}
                    title={wa ? 'Envoyer par WhatsApp' : 'Partager sur WhatsApp (aucun numéro enregistré)'}
                    className="flex h-9 items-center gap-1.5 rounded-lg bg-emerald-50 px-3 text-xs font-semibold text-emerald-700 hover:bg-emerald-100">
                    <MessageCircle className="h-3.5 w-3.5" />
                    WhatsApp
                  </button>
                </div>
              </li>
            )
          })}
        </ul>
      </div>
    )
  }

  // ── Sélection des membres ────────────────────────────────────
  const ACCESS_TABS: { id: AccessFilter; label: string; count: number }[] = [
    { id: 'none', label: 'Sans accès', count: counts.none },
    { id: 'pending', label: 'Lien en attente', count: counts.pending },
    { id: 'connected', label: 'Connectés', count: counts.connected },
    { id: 'all', label: 'Tous', count: counts.all },
  ]

  return (
    <div className="space-y-5">
      <div>
        <Link href="/dashboard/members" className="mb-2 inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
          <ArrowLeft className="h-4 w-4" /> Membres
        </Link>
        <h1 className="text-2xl font-bold text-gray-900">Liens de connexion</h1>
        <p className="mt-0.5 text-sm text-gray-400">
          Sélectionnez des membres, générez leurs liens, puis copiez chaque ligne pour l&apos;envoyer.
        </p>
      </div>

      <div className="flex flex-wrap gap-2">
        {ACCESS_TABS.map((t) => (
          <button
            key={t.id}
            onClick={() => setAccessFilter(t.id)}
            className={`rounded-xl px-3 py-1.5 text-sm font-semibold transition-colors ${
              accessFilter === t.id ? 'bg-emerald-600 text-white' : 'border border-gray-200 bg-white text-gray-600 hover:bg-gray-50'
            }`}>
            {t.label} <span className="opacity-70">{t.count}</span>
          </button>
        ))}
      </div>

      <div className="flex flex-col gap-2 sm:flex-row">
        <div className="relative flex-1">
          <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          <input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Rechercher un nom ou un numéro…"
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
            {rows.map((r) => {
              const s = status(r)
              return (
                <li key={r.member_id}>
                  <label className="flex cursor-pointer items-center gap-3 px-4 py-2.5 hover:bg-gray-50">
                    <input
                      type="checkbox"
                      checked={selected.has(r.member_id)}
                      onChange={() => toggle(r.member_id)}
                      className="h-4 w-4 accent-emerald-600"
                    />
                    <div className="min-w-0 flex-1">
                      <p className="truncate text-sm font-medium text-gray-900">
                        {r.full_name}
                        {r.category_label && <span className="ml-2 text-xs font-semibold text-gray-400">{r.category_label}</span>}
                      </p>
                      {r.phone && <p className="text-xs text-gray-400">{r.phone}</p>}
                    </div>
                    <span className={`hidden shrink-0 items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-semibold sm:inline-flex ${s.cls}`}>
                      {r.active_devices > 0 && <Smartphone className="h-3 w-3" />}
                      {s.label}
                    </span>
                  </label>
                </li>
              )
            })}
          </ul>
        )}
      </div>

      {/* Barre d'action */}
      {selectedRows.length > 0 && (
        <div className="sticky bottom-4 rounded-2xl border border-gray-100 bg-white p-4 shadow-lg">
          {confirming ? (
            <div className="space-y-3">
              <p className="text-sm text-gray-700">
                Générer {selectedRows.length} lien{selectedRows.length > 1 ? 's' : ''} ?
                {overwrites > 0 && (
                  <> Les liens encore en attente de <strong>{overwrites} membre{overwrites > 1 ? 's' : ''}</strong> ne fonctionneront plus.</>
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
              Générer les liens ({selectedRows.length})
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
