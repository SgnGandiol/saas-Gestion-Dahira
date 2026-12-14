'use client'

import { useState } from 'react'
import { useQuery } from '@apollo/client/react'
import { History } from 'lucide-react'
import { MEMBER_PROFILE_CHANGES, type MemberProfileChangeEntry } from '@/graphql/memberAccess'
import { useAuthStore } from '@/store/auth.store'

const MANAGER_ROLES = ['super_admin', 'admin', 'secretaire']

const FIELDS: Record<string, string> = {
  first_name: 'Prénom', last_name: 'Nom', phone: 'Téléphone', email: 'Email',
  gender: 'Genre', profession: 'Profession', photo_url: 'Photo', user_id: 'Compte du bureau',
}
const GENDERS: Record<string, string> = { male: 'Homme', female: 'Femme' }

const show = (field: string, v: string | null) => (v == null || v === '' ? '—' : field === 'gender' ? GENDERS[v] ?? v : v)

/** Fiche membre : modifications du profil (par le membre depuis son espace, ou rattachement par le bureau). */
export function MemberProfileHistory({ memberId }: { memberId: string }) {
  const roles = useAuthStore((s) => s.user?.roles)
  const canManage = (roles ?? []).some((r) => MANAGER_ROLES.includes(r))
  const [all, setAll] = useState(false)

  const { data } = useQuery<{ memberProfileChanges: MemberProfileChangeEntry[] }>(MEMBER_PROFILE_CHANGES, {
    variables: { member_id: memberId },
    skip: !canManage,
    fetchPolicy: 'cache-and-network',
  })
  const changes = data?.memberProfileChanges ?? []
  if (!canManage || changes.length === 0) return null
  const shown = all ? changes : changes.slice(0, 5)

  return (
    <>
      <p className="mt-4 mb-2 flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-widest text-gray-400">
        <History className="h-3.5 w-3.5" /> Modifications du profil
      </p>
      <ul className="space-y-1.5 rounded-2xl bg-gray-50 px-4 py-3">
        {shown.map((c) => (
          <li key={c.id} className="text-xs">
            <span className="font-semibold text-gray-800">{FIELDS[c.field] ?? c.field}</span>
            <span className="text-gray-400"> · {c.by_office ? 'par le bureau' : 'par le membre'} · {new Date(c.created_at).toLocaleString('fr-SN', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</span>
            {c.field === 'photo_url' ? (
              <p className="flex items-center gap-2 text-gray-600">
                {c.after && (
                  // eslint-disable-next-line @next/next/no-img-element -- photo envoyée par le membre
                  <img src={c.after} alt="Nouvelle photo" className="h-10 w-10 rounded-lg object-cover" />
                )}
                Nouvelle photo
              </p>
            ) : (
              <p className="break-words text-gray-600">
                <span className="text-gray-400 line-through">{show(c.field, c.before)}</span> → {show(c.field, c.after)}
              </p>
            )}
          </li>
        ))}
        {changes.length > 5 && (
          <li>
            <button onClick={() => setAll((v) => !v)} className="text-xs font-semibold text-emerald-700">
              {all ? 'Voir moins' : `Voir tout (${changes.length})`}
            </button>
          </li>
        )}
      </ul>
    </>
  )
}
