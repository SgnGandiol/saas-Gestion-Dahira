'use client'

import { useState } from 'react'
import Link from 'next/link'
import { useParams, useRouter } from 'next/navigation'
import { useMutation } from '@apollo/client/react'
import { KeyRound } from 'lucide-react'
import { Logo } from '@/components/layout/Logo'
import { CONSUME_LOGIN_LINK, type DeviceProfile } from '@/graphql/memberSpace'
import { setActiveProfile } from '@/lib/memberProfile'

/**
 * Ouverture d'un lien de connexion (/l/{token}).
 *
 * Le lien n'est consommé qu'au clic : les aperçus automatiques
 * (WhatsApp, SMS) ouvrent la page sans l'utiliser.
 */
export default function LoginLinkPage() {
  const { token } = useParams<{ token: string }>()
  const router = useRouter()
  const [done, setDone] = useState(false)

  const [consume, { loading, error }] =
    useMutation<{ consumeLoginLink: { profile: DeviceProfile } }>(CONSUME_LOGIN_LINK)

  async function connect() {
    try {
      const res = await consume({ variables: { token } })
      if (!res.data) return
      setActiveProfile(res.data.consumeLoginLink.profile.member_id)
      setDone(true)
      router.replace('/espace')
    } catch {
      // message affiché via `error`
    }
  }

  return (
    <div className="flex min-h-[80vh] flex-col items-center justify-center text-center">
      <Logo size={64} />
      <h1 className="mt-5 text-2xl font-bold text-gray-900">Espace membre</h1>
      <p className="mt-2 text-sm text-gray-500">
        Ce lien personnel vous connecte à votre espace sur ce téléphone.
        Vous resterez connecté, sans mot de passe.
      </p>

      <button
        onClick={connect}
        disabled={loading || done}
        className="mt-8 flex h-14 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 text-lg font-semibold text-white shadow-lg shadow-emerald-600/20 transition-colors hover:bg-emerald-700 disabled:opacity-60">
        {loading || done
          ? <span className="h-5 w-5 animate-spin rounded-full border-2 border-white border-t-transparent" />
          : <><KeyRound className="h-5 w-5" /> Se connecter</>}
      </button>

      {error && (
        <div className="mt-6 w-full rounded-2xl bg-red-50 px-4 py-3 text-left">
          <p className="text-sm font-medium text-red-700">{error.message}</p>
          <Link href="/profils" className="mt-2 inline-block text-sm font-semibold text-emerald-700 underline">
            Utiliser un code ou choisir un profil
          </Link>
        </div>
      )}

      <p className="mt-10 text-xs text-gray-400">
        Sur iPhone, si vous avez installé l&apos;application sur l&apos;écran d&apos;accueil,
        ouvrez-la et saisissez plutôt le code reçu avec ce lien. Ce lien sert aussi
        sur vos autres appareils (tablette, ordinateur).
      </p>
    </div>
  )
}
