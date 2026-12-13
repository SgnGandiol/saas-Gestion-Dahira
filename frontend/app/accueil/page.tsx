'use client'

import { useEffect } from 'react'
import { useRouter } from 'next/navigation'
import { Logo } from '@/components/layout/Logo'
import { getActiveProfile } from '@/lib/memberProfile'

/**
 * Point d'entrée de l'application installée (start_url du manifest).
 *
 * Une seule PWA sert les responsables et les membres :
 *  - session admin (jeton) → tableau de bord ;
 *  - profil membre actif   → espace membre ;
 *  - sinon                 → « Qui êtes-vous ? » (profils de l'appareil ou saisie du code).
 */
export default function AppEntryPage() {
  const router = useRouter()

  useEffect(() => {
    const target =
      localStorage.getItem('sgd_token') ? '/dashboard' :
      getActiveProfile() ? '/espace' : '/profils'
    router.replace(target)
  }, [router])

  return (
    <div className="flex min-h-full flex-col items-center justify-center gap-4 bg-gray-50">
      <Logo size={64} />
      <span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" />
    </div>
  )
}
