'use client'

import { useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import { KeyRound } from 'lucide-react'
import { GET_DAHIRA_USERS } from '@/graphql/queries/users'
import { LINK_MEMBER_USER } from '@/graphql/memberAccess'
import { useActiveDahiraId } from '@/hooks/useActiveDahira'
import { useAuthStore } from '@/store/auth.store'

const ADMIN_ROLES = ['super_admin', 'admin']
const ROLE_LABELS: Record<string, string> = {
  super_admin: 'Super admin', admin: 'Admin', secretaire: 'Secrétaire', tresorier: 'Trésorier', organisateur: 'Organisateur', membre: 'Membre',
}

interface DahiraUser { id: string; name: string; email: string; roles: string[] }

/** Fiche membre : compte du bureau rattaché (bascule entre le tableau de bord et l'espace membre). */
export function MemberStaffAccount({ memberId, current }: { memberId: string; current: { id: string; email: string } | null | undefined }) {
  const me = useAuthStore((s) => s.user)
  const roles = me?.roles
  const isAdmin = (roles ?? []).some((r) => ADMIN_ROLES.includes(r))
  const dahiraId = useActiveDahiraId()
  const [linked, setLinked] = useState(current ?? null)
  const [error, setError] = useState<string | null>(null)

  const { data } = useQuery<{ dahiraUsers: DahiraUser[] }>(GET_DAHIRA_USERS, {
    variables: { dahira_id: dahiraId }, skip: !isAdmin || !dahiraId,
  })
  const [link, { loading }] = useMutation<{ linkMemberUser: { id: string; user: { id: string; email: string } | null } }>(LINK_MEMBER_USER)

  if (!isAdmin) return null
  // Le super administrateur n'appartient à aucun dahira : son propre compte est ajouté à la liste,
  // ainsi que le compte déjà rattaché s'il n'y figure pas.
  const users: DahiraUser[] = [...(data?.dahiraUsers ?? [])]
  if (me && roles?.includes('super_admin') && !users.some((u) => String(u.id) === String(me.id))) {
    users.unshift({ id: String(me.id), name: `${me.name} (moi)`, email: me.email, roles: me.roles })
  }
  if (linked && !users.some((u) => String(u.id) === String(linked.id))) {
    users.unshift({ id: linked.id, name: linked.email, email: linked.email, roles: [] })
  }

  async function change(userId: string) {
    setError(null)
    try {
      const res = await link({ variables: { member_id: memberId, user_id: userId || null }, refetchQueries: ['MemberProfileChanges'] })
      setLinked(res.data?.linkMemberUser.user ?? null)
    } catch (e) {
      setError((e as Error).message)
    }
  }

  return (
    <>
      <p className="mt-4 mb-2 flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-widest text-gray-400">
        <KeyRound className="h-3.5 w-3.5" /> Compte du bureau
      </p>
      <div className="rounded-2xl bg-gray-50 px-4 py-3">
        <select value={linked?.id ?? ''} disabled={loading} onChange={(e) => change(e.target.value)}
          aria-label="Compte du bureau rattaché"
          className="h-10 w-full rounded-xl border border-gray-200 bg-white px-3 text-sm text-gray-800 disabled:opacity-50">
          <option value="">Aucun compte rattaché</option>
          {users.map((u) => (
            <option key={u.id} value={u.id}>
              {u.name} — {u.email}{u.roles[0] ? ` (${ROLE_LABELS[u.roles[0]] ?? u.roles[0]})` : ''}
            </option>
          ))}
        </select>
        <p className="mt-1.5 text-[11px] text-gray-500">
          Ce responsable pourra passer du tableau de bord à son espace membre, et inversement (mot de passe demandé si sa session n&apos;est pas ouverte).
        </p>
        {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
      </div>
    </>
  )
}
