'use client'

import { useMemo, useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import { KeyRound, Plus, Power, SlidersHorizontal, Users, X } from 'lucide-react'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import {
  CREATE_STAFF_USER, GET_DAHIRA_USERS, PERMISSION_CATALOG, SET_STAFF_USER_ACTIVE, TEAM_CANDIDATES, UPDATE_STAFF_USER,
  type PermissionInfo, type StaffUser, type TeamCandidate,
} from '@/graphql/queries/users'
import { useAuthStore, useCan } from '@/store/auth.store'
import { apolloErrorMessage } from '@/lib/utils'

export const ROLE_LABELS: Record<string, { label: string; color: string; hint?: string }> = {
  super_admin:  { label: 'Super Admin',    color: 'bg-purple-100 text-purple-700' },
  admin:        { label: 'Administrateur', color: 'bg-blue-100 text-blue-700',    hint: 'Tout sur le dahira, dont les comptes de l\'équipe.' },
  tresorier:    { label: 'Trésorier',      color: 'bg-amber-100 text-amber-700',  hint: 'Finances, événements, membres et financiers.' },
  secretaire:   { label: 'Secrétaire',     color: 'bg-teal-100 text-teal-700',    hint: 'Membres, accès des membres, catégories, maisons, notifications.' },
  organisateur: { label: 'Organisateur',   color: 'bg-indigo-100 text-indigo-700', hint: 'Tours, agenda, événements, tâches.' },
  membre:       { label: 'Membre',         color: 'bg-gray-100 text-gray-600',    hint: 'Ancien compte : aucun accès au tableau de bord.' },
}
const STAFF_ROLES = ['admin', 'secretaire', 'tresorier', 'organisateur']

const inputCls = 'h-11 w-full rounded-xl border border-gray-200 bg-white px-3 text-sm text-gray-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100'

/** Paramètres : comptes du bureau du dahira, rôle et permissions individuelles. */
export function TeamManager({ dahiraId, onChangePassword }: { dahiraId?: string; onChangePassword: (u: { id: string; name: string }) => void }) {
  const me = useAuthStore((s) => s.user)
  const isSuperAdmin = me?.roles?.includes('super_admin') === true
  const canManage = useCan('users.manage')
  const [editing, setEditing] = useState<StaffUser | 'new' | null>(null)

  const { data } = useQuery<{ dahiraUsers: StaffUser[] }>(GET_DAHIRA_USERS, { variables: { dahira_id: dahiraId }, skip: !dahiraId })
  const { data: catalogData } = useQuery<{ permissionCatalog: PermissionInfo[] }>(PERMISSION_CATALOG, { skip: !canManage })
  const team = data?.dahiraUsers ?? []
  const catalog = catalogData?.permissionCatalog ?? []

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <Users className="h-5 w-5 text-emerald-600" />
          Équipe dirigeante
          <span className="ml-auto text-sm font-normal text-gray-500">{team.length} compte(s)</span>
          {canManage && dahiraId && (
            <button onClick={() => setEditing('new')}
              className="ml-2 flex h-9 items-center gap-1.5 rounded-xl bg-emerald-600 px-3 text-xs font-semibold text-white hover:bg-emerald-700">
              <Plus className="h-4 w-4" /> Ajouter
            </button>
          )}
        </CardTitle>
      </CardHeader>
      <CardContent>
        {!dahiraId ? (
          <p className="text-sm text-gray-500">Sélectionnez un dahira pour voir l&apos;équipe.</p>
        ) : team.length === 0 ? (
          <p className="text-sm text-gray-500">Aucun compte pour ce dahira.</p>
        ) : (
          <div className="space-y-2">
            {team.map((u) => (
              <div key={u.id} className={`flex items-center justify-between gap-3 rounded-xl px-4 py-3 ${u.deactivated_at ? 'bg-gray-100 opacity-70' : 'bg-gray-50'}`}>
                <div className="min-w-0">
                  <p className="truncate text-sm font-medium text-gray-900">{u.name}</p>
                  <p className="truncate text-xs text-gray-500">{[u.phone, u.email].filter(Boolean).join(' · ')}</p>
                  {u.direct_permissions.length > 0 && (
                    <p className="mt-0.5 text-[11px] text-emerald-700">+ {u.direct_permissions.length} permission(s) individuelle(s)</p>
                  )}
                </div>
                <div className="flex shrink-0 items-center gap-2">
                  {u.deactivated_at && (
                    <span className="rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700">Désactivé</span>
                  )}
                  {u.roles.map((role) => {
                    const cfg = ROLE_LABELS[role] ?? { label: role, color: 'bg-gray-100 text-gray-600' }
                    return <span key={role} className={`rounded-full px-2 py-0.5 text-xs font-medium ${cfg.color}`}>{cfg.label}</span>
                  })}
                  {canManage && !u.roles.includes('super_admin') && (
                    <button onClick={() => setEditing(u)} title="Rôle et permissions" aria-label={`Rôle et permissions de ${u.name}`}
                      className="flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 hover:bg-emerald-50 hover:text-emerald-700">
                      <SlidersHorizontal className="h-4 w-4" />
                    </button>
                  )}
                  {isSuperAdmin && (
                    <button onClick={() => onChangePassword({ id: u.id, name: u.name })} title="Changer le mot de passe" aria-label={`Changer le mot de passe de ${u.name}`}
                      className="flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 hover:bg-emerald-50 hover:text-emerald-700">
                      <KeyRound className="h-4 w-4" />
                    </button>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}
      </CardContent>

      {editing && dahiraId && (
        <StaffUserModal
          dahiraId={dahiraId}
          user={editing === 'new' ? null : editing}
          isSelf={editing !== 'new' && String(editing.id) === String(me?.id)}
          catalog={catalog}
          onClose={() => setEditing(null)}
        />
      )}
    </Card>
  )
}

function StaffUserModal({ dahiraId, user, isSelf, catalog, onClose }: {
  dahiraId: string; user: StaffUser | null; isSelf: boolean; catalog: PermissionInfo[]; onClose: () => void
}) {
  const [memberId, setMemberId] = useState('')
  const [search, setSearch] = useState('')
  const [password, setPassword] = useState('')

  // Pas d'équipe sans fiche de membre : on choisit un membre actif du dahira, sans compte
  const { data: candData } = useQuery<{ members: { data: TeamCandidate[] } }>(TEAM_CANDIDATES, {
    variables: { dahira_id: dahiraId }, skip: !!user,
  })
  const candidates = useMemo(() => (candData?.members.data ?? [])
    .filter((m) => m.is_active && !m.user)
    .sort((a, b) => a.full_name.localeCompare(b.full_name, 'fr', { sensitivity: 'base' })), [candData])
  const shown = candidates.filter((m) => !search || m.full_name.toLowerCase().includes(search.toLowerCase()) || (m.phone ?? '').includes(search))
  const chosen = candidates.find((m) => m.id === memberId)
  const [role, setRole] = useState(user?.roles.find((r) => STAFF_ROLES.includes(r)) ?? 'secretaire')
  const [extra, setExtra] = useState<string[]>(user?.direct_permissions ?? [])
  const [error, setError] = useState<string | null>(null)

  const refetchQueries = ['GetDahiraUsers']
  const [create, { loading: creating }] = useMutation(CREATE_STAFF_USER, { refetchQueries })
  const [update, { loading: updating }] = useMutation(UPDATE_STAFF_USER, { refetchQueries })
  const [setActive, { loading: toggling }] = useMutation(SET_STAFF_USER_ACTIVE, { refetchQueries })
  const saving = creating || updating || toggling

  async function toggleActive() {
    if (!user) return
    const deactivate = !user.deactivated_at
    if (deactivate && !confirm(`Désactiver le compte de ${user.name} ? Sa session est coupée et il ne pourra plus se connecter. Vous pourrez le réactiver.`)) return
    setError(null)
    try {
      await setActive({ variables: { id: user.id, active: !deactivate } })
      onClose()
    } catch (err) {
      setError(apolloErrorMessage(err))
    }
  }

  const groups = useMemo(() => {
    const map = new Map<string, PermissionInfo[]>()
    catalog.forEach((p) => map.set(p.group, [...(map.get(p.group) ?? []), p]))
    return [...map.entries()]
  }, [catalog])

  const fromRole = (p: PermissionInfo) => p.roles.includes(role)
  const toggle = (code: string) => setExtra((e) => (e.includes(code) ? e.filter((c) => c !== code) : [...e, code]))

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    // Les permissions déjà données par le rôle ne sont pas envoyées comme individuelles
    const permissions = extra.filter((c) => !catalog.find((p) => p.code === c)?.roles.includes(role))
    try {
      if (user) await update({ variables: { id: user.id, role, permissions } })
      else await create({ variables: { input: { member_id: memberId, password, role, permissions } } })
      onClose()
    } catch (err) {
      setError(apolloErrorMessage(err))
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="staff-title">
      <form onSubmit={save} className="flex max-h-[90dvh] w-full flex-col rounded-t-2xl bg-white shadow-xl sm:max-w-lg sm:rounded-2xl">
        <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
          <h2 id="staff-title" className="text-base font-bold text-gray-900">{user ? user.name : 'Ajouter un membre à l\'équipe'}</h2>
          <button type="button" onClick={onClose} aria-label="Fermer" className="flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100">
            <X className="h-5 w-5" />
          </button>
        </div>

        <div className="space-y-4 overflow-y-auto px-5 py-4">
          {!user && (
            <>
              <div>
                <label htmlFor="su-search" className="mb-1 block text-sm font-medium text-gray-700">Membre du dahira</label>
                <input id="su-search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Rechercher par nom ou téléphone"
                  className={inputCls} autoComplete="off" />
                <div className="mt-2 max-h-48 space-y-1 overflow-y-auto rounded-xl border border-gray-100 p-1" role="listbox" aria-label="Membres">
                  {shown.length === 0 && <p className="px-3 py-2 text-xs text-gray-500">Aucun membre disponible.</p>}
                  {shown.map((m) => (
                    <button key={m.id} type="button" role="option" aria-selected={memberId === m.id} onClick={() => setMemberId(m.id)}
                      className={`flex min-h-11 w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-sm ${memberId === m.id ? 'bg-emerald-600 text-white' : 'text-gray-800 hover:bg-gray-50'}`}>
                      <span className="truncate">{m.full_name}</span>
                      <span className={`shrink-0 text-xs ${memberId === m.id ? 'text-emerald-50' : m.phone ? 'text-gray-500' : 'text-amber-700'}`}>
                        {m.phone ?? 'sans téléphone'}
                      </span>
                    </button>
                  ))}
                </div>
                <p className="mt-1 text-xs text-gray-500">
                  {chosen
                    ? chosen.phone
                      ? `Identifiant de connexion : ${chosen.phone}`
                      : 'Ce membre n\'a pas de téléphone : ajoutez-le dans sa fiche, c\'est son identifiant de connexion.'
                    : 'Seuls les membres actifs sans compte apparaissent. On ne peut pas être dans l\'équipe sans être membre du dahira.'}
                </p>
              </div>
              <div>
                <label htmlFor="su-pwd" className="mb-1 block text-sm font-medium text-gray-700">Mot de passe provisoire</label>
                <input id="su-pwd" type="text" required minLength={8} value={password} onChange={(e) => setPassword(e.target.value)} className={inputCls} autoComplete="new-password" />
                <p className="mt-1 text-xs text-gray-500">8 caractères minimum. Transmettez-le au membre avec son identifiant.</p>
              </div>
            </>
          )}

          <div>
            <label htmlFor="su-role" className="mb-1 block text-sm font-medium text-gray-700">Rôle</label>
            <select id="su-role" value={role} onChange={(e) => setRole(e.target.value)} disabled={isSelf} className={inputCls}>
              {STAFF_ROLES.map((r) => <option key={r} value={r}>{ROLE_LABELS[r].label}</option>)}
            </select>
            <p className="mt-1 text-xs text-gray-500">
              {isSelf ? 'Vous ne pouvez pas changer votre propre rôle.' : ROLE_LABELS[role]?.hint}
            </p>
          </div>

          <fieldset>
            <legend className="mb-1 text-sm font-medium text-gray-700">Permissions</legend>
            <p className="mb-2 text-xs text-gray-500">Celles du rôle sont cochées d&apos;office. Cochez les autres pour les donner en plus à ce compte.</p>
            <div className="space-y-3">
              {groups.map(([group, perms]) => (
                <div key={group}>
                  <p className="mb-1 text-[11px] font-bold uppercase tracking-widest text-gray-500">{group}</p>
                  <div className="space-y-1">
                    {perms.map((p) => {
                      const byRole = fromRole(p)
                      return (
                        <label key={p.code} className={`flex min-h-11 items-center gap-3 rounded-xl px-3 py-2 text-sm ${byRole ? 'bg-gray-50 text-gray-500' : 'cursor-pointer text-gray-800 hover:bg-emerald-50'}`}>
                          <input type="checkbox" checked={byRole || extra.includes(p.code)} disabled={byRole} onChange={() => toggle(p.code)}
                            className="h-4 w-4 shrink-0 accent-emerald-600" />
                          <span className="flex-1">{p.label}</span>
                          {byRole && <span className="text-[10px] font-semibold uppercase text-gray-500">rôle</span>}
                        </label>
                      )
                    })}
                  </div>
                </div>
              ))}
            </div>
          </fieldset>

          {user && !isSelf && (
            <div className="rounded-xl border border-gray-200 px-3 py-3">
              <p className="text-sm font-medium text-gray-800">
                {user.deactivated_at ? 'Compte désactivé' : 'Accès au tableau de bord'}
              </p>
              <p className="mt-0.5 text-xs text-gray-500">
                {user.deactivated_at
                  ? `Désactivé le ${new Date(user.deactivated_at).toLocaleDateString('fr-SN', { day: 'numeric', month: 'long', year: 'numeric' })}. Réactivez-le pour lui rendre l'accès avec son mot de passe.`
                  : 'Désactiver coupe sa session et bloque la connexion. Son historique est conservé.'}
              </p>
              <button type="button" onClick={toggleActive} disabled={saving}
                className={`mt-2 flex h-10 items-center gap-2 rounded-xl px-3 text-sm font-semibold disabled:opacity-50 ${user.deactivated_at ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'bg-red-50 text-red-700 hover:bg-red-100'}`}>
                <Power className="h-4 w-4" /> {user.deactivated_at ? 'Réactiver le compte' : 'Désactiver le compte'}
              </button>
            </div>
          )}

          {error && <p role="alert" className="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>}
        </div>

        <div className="flex gap-3 border-t border-gray-100 px-5 py-4">
          <button type="button" onClick={onClose} className="h-11 flex-1 rounded-xl border border-gray-200 text-sm font-semibold text-gray-700 hover:bg-gray-50">Annuler</button>
          <button type="submit" disabled={saving || (!user && (!chosen || !chosen.phone))} className="h-11 flex-1 rounded-xl bg-emerald-600 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
            {saving ? 'Enregistrement…' : user ? 'Enregistrer' : 'Ajouter à l\'équipe'}
          </button>
        </div>
      </form>
    </div>
  )
}
