'use client'

import { Suspense, useState } from 'react'
import { useRouter, useSearchParams } from 'next/navigation'
import { useMutation, useQuery } from '@apollo/client/react'
import { ChevronRight, Plus, Trash2, X } from 'lucide-react'
import { Logo } from '@/components/layout/Logo'
import { CodeForm } from '@/components/membre/CodeForm'
import { MemberAvatar } from '@/components/membre/MemberAvatar'
import { DEVICE_PROFILES, REMOVE_DEVICE_PROFILE, type DeviceProfile } from '@/graphql/memberSpace'
import { clearActiveProfile, getActiveProfile, setActiveProfile } from '@/lib/memberProfile'

/** « Qui êtes-vous ? » : profils de la famille enregistrés sur ce téléphone. */
export default function ProfilesPage() {
  // useSearchParams : nécessite une limite Suspense au prérendu
  return (
    <Suspense fallback={null}>
      <Profiles />
    </Suspense>
  )
}

function Profiles() {
  const router = useRouter()
  // Code reçu par QR code (« Connecter un autre appareil ») : /profils?code=123456
  const params = useSearchParams()
  const urlCode = params.get('code') ?? undefined
  // Arrivée après une déconnexion (lib/memberApollo.ts)
  const expired = params.get('expired') === '1'
  const [adding, setAdding] = useState(false)
  const [editing, setEditing] = useState(false)
  const [confirmId, setConfirmId] = useState<string | null>(null)

  const { data, loading, refetch } = useQuery<{ deviceProfiles: DeviceProfile[] }>(DEVICE_PROFILES, {
    fetchPolicy: 'network-only',
  })
  const [remove, { loading: removing }] = useMutation(REMOVE_DEVICE_PROFILE)

  const profiles = data?.deviceProfiles ?? []
  const showCode = adding || !!urlCode || (!loading && profiles.length === 0)

  function open(memberId: string) {
    setActiveProfile(memberId)
    router.push('/espace')
  }

  async function confirmRemove(memberId: string) {
    await remove({ variables: { member_id: memberId } })
    if (getActiveProfile() === memberId) clearActiveProfile()
    setConfirmId(null)
    await refetch()
  }

  return (
    <div>
      <div className="flex flex-col items-center pt-6 text-center">
        <Logo size={56} />
        <h1 className="mt-4 text-2xl font-bold text-gray-900">
          {profiles.length > 0 ? 'Qui êtes-vous ?' : 'Espace membre'}
        </h1>
        {profiles[0]?.dahira_name && <p className="mt-1 text-sm text-gray-500">{profiles[0].dahira_name}</p>}
      </div>

      {expired && (
        <p className="mt-6 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
          Vous avez été déconnecté de cet appareil (appareil retiré, ou inutilisé depuis 90 jours).
          Choisissez un profil ou saisissez votre code pour revenir.
        </p>
      )}

      {loading && profiles.length === 0 && (
        <div className="mt-10 flex justify-center">
          <span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" />
        </div>
      )}

      {profiles.length > 0 && (
        <ul className="mt-8 space-y-3">
          {profiles.map((p) => (
            <li key={p.member_id}>
              {confirmId === p.member_id ? (
                <div className="rounded-2xl border border-red-100 bg-red-50 p-4">
                  <p className="text-sm text-red-800">
                    Retirer <strong>{p.full_name}</strong> de ce téléphone ? Il faudra un nouveau lien pour revenir.
                  </p>
                  <div className="mt-3 flex gap-2">
                    <button
                      onClick={() => confirmRemove(p.member_id)}
                      disabled={removing}
                      className="h-10 flex-1 rounded-xl bg-red-600 text-sm font-semibold text-white disabled:opacity-50">
                      Retirer
                    </button>
                    <button
                      onClick={() => setConfirmId(null)}
                      className="h-10 flex-1 rounded-xl border border-gray-200 bg-white text-sm font-semibold text-gray-700">
                      Annuler
                    </button>
                  </div>
                </div>
              ) : (
                <div className="flex items-center gap-2">
                  <button
                    onClick={() => open(p.member_id)}
                    className="flex flex-1 items-center gap-4 rounded-2xl border border-gray-100 bg-white p-4 text-left shadow-sm transition-colors hover:border-emerald-200 active:bg-emerald-50">
                    <MemberAvatar firstName={p.first_name} lastName={p.last_name} photoUrl={p.photo_url} />
                    <span className="flex-1 text-base font-semibold text-gray-900">{p.full_name}</span>
                    <ChevronRight className="h-5 w-5 text-gray-300" />
                  </button>
                  {editing && (
                    <button
                      onClick={() => setConfirmId(p.member_id)}
                      aria-label={`Retirer ${p.full_name}`}
                      className="flex h-12 w-12 items-center justify-center rounded-2xl text-red-500 hover:bg-red-50">
                      <Trash2 className="h-5 w-5" />
                    </button>
                  )}
                </div>
              )}
            </li>
          ))}
        </ul>
      )}

      {showCode ? (
        <div className="mt-8 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
          {profiles.length > 0 && (
            <div className="mb-3 flex items-center justify-between">
              <p className="text-sm font-bold text-gray-900">Ajouter un profil</p>
              <button onClick={() => setAdding(false)} aria-label="Fermer" className="text-gray-400 hover:text-gray-600">
                <X className="h-5 w-5" />
              </button>
            </div>
          )}
          <CodeForm initialCode={urlCode} onSuccess={(p) => open(p.member_id)} />
        </div>
      ) : profiles.length > 0 && (
        <div className="mt-6 flex items-center justify-between">
          <button
            onClick={() => setAdding(true)}
            className="flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">
            <Plus className="h-4 w-4" />
            Ajouter un profil
          </button>
          <button
            onClick={() => { setEditing((v) => !v); setConfirmId(null) }}
            className="rounded-xl px-3 py-2 text-sm font-medium text-gray-500 hover:bg-gray-100">
            {editing ? 'Terminé' : 'Gérer'}
          </button>
        </div>
      )}
    </div>
  )
}
