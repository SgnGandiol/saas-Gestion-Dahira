'use client'

import { useEffect, useState, useSyncExternalStore } from 'react'
import { usePathname } from 'next/navigation'
import { ApolloProvider, useMutation } from '@apollo/client/react'
import { Download, Share, SquarePlus, X } from 'lucide-react'
import { ISSUE_TRANSFER_CODE } from '@/graphql/memberSpace'
import { memberApolloClient } from '@/lib/memberApollo'
import { getActiveProfile } from '@/lib/memberProfile'

/** Événement Chromium (Android : Chrome, Edge, Samsung Internet…). */
interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

const DISMISS_KEY = 'sgd_install_dismissed_at'
const DISMISS_DAYS = 7
/** Pages où le bouton gênerait (barres d'action collées en bas). */
const HIDDEN_ON = ['/dashboard']

type Platform = 'installed' | 'ios' | 'other'

function detectPlatform(): Platform {
  const standalone =
    window.matchMedia('(display-mode: standalone)').matches ||
    (navigator as Navigator & { standalone?: boolean }).standalone === true
  if (standalone) return 'installed'
  const ua = navigator.userAgent
  const iOS = /iPhone|iPad|iPod/i.test(ua) || (/Macintosh/i.test(ua) && navigator.maxTouchPoints > 1)
  return iOS ? 'ios' : 'other'
}

const recentlyDismissed = () => Date.now() - Number(localStorage.getItem(DISMISS_KEY) ?? 0) < DISMISS_DAYS * 864e5
const noop = () => () => {}

/**
 * Bouton flottant « Installer l'application » (en bas de l'écran).
 *  - Android / Chromium : ouvre l'installation native (beforeinstallprompt).
 *  - iPhone : guide « Partager → Sur l'écran d'accueil » ; un membre connecté obtient
 *    un code pour connecter l'application installée (stockage séparé de Safari).
 *  - Déjà installée, masquée (7 jours) ou sur le tableau de bord : rien.
 */
export function InstallFab() {
  const pathname = usePathname()
  const platform = useSyncExternalStore<Platform | null>(noop, detectPlatform, () => null)
  const initiallyDismissed = useSyncExternalStore(noop, recentlyDismissed, () => true)

  const [dismissed, setDismissed] = useState(false)
  const [installEvent, setInstallEvent] = useState<BeforeInstallPromptEvent | null>(null)
  const [guide, setGuide] = useState(false)

  useEffect(() => {
    function onPrompt(e: Event) {
      e.preventDefault() // notre propre bouton
      setInstallEvent(e as BeforeInstallPromptEvent)
    }
    function onInstalled() { setInstallEvent(null); setDismissed(true) }
    window.addEventListener('beforeinstallprompt', onPrompt)
    window.addEventListener('appinstalled', onInstalled)
    return () => {
      window.removeEventListener('beforeinstallprompt', onPrompt)
      window.removeEventListener('appinstalled', onInstalled)
    }
  }, [])

  if (!platform || platform === 'installed' || dismissed || initiallyDismissed) return null
  if (HIDDEN_ON.some((p) => pathname.startsWith(p))) return null
  if (platform === 'other' && !installEvent) return null // navigateur sans installation possible

  function dismiss() {
    localStorage.setItem(DISMISS_KEY, String(Date.now()))
    setDismissed(true)
  }

  async function install() {
    if (platform === 'ios') return setGuide(true)
    if (!installEvent) return
    await installEvent.prompt()
    await installEvent.userChoice
    setInstallEvent(null)
  }

  return (
    <>
      <div className="pointer-events-none fixed inset-x-0 bottom-0 z-40 flex justify-center px-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
        <div className="pointer-events-auto flex items-center gap-1 rounded-full bg-emerald-600 py-1 pl-1 pr-1.5 text-white shadow-lg shadow-emerald-900/20">
          <button onClick={install}
            className="flex h-11 items-center gap-2 rounded-full px-4 text-sm font-semibold hover:bg-emerald-700">
            <Download className="h-4 w-4" /> Installer l&apos;application
          </button>
          <button onClick={dismiss} aria-label="Masquer pendant 7 jours"
            className="flex h-8 w-8 items-center justify-center rounded-full text-emerald-100 hover:bg-emerald-700 hover:text-white">
            <X className="h-4 w-4" />
          </button>
        </div>
      </div>

      {guide && (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/40"
          onClick={(e) => { if (e.target === e.currentTarget) setGuide(false) }}>
          <div className="w-full max-w-md rounded-t-3xl bg-white p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-xl">
            <div className="mb-3 flex items-center justify-between">
              <h2 className="text-base font-bold text-gray-900">Installer sur iPhone</h2>
              <button onClick={() => setGuide(false)} aria-label="Fermer" className="text-gray-400"><X className="h-5 w-5" /></button>
            </div>
            <ol className="space-y-3 text-sm text-gray-700">
              <li className="flex gap-2">
                <span className="font-bold text-emerald-700">1.</span>
                <span>
                  Dans Safari, touchez <Share className="-mt-0.5 inline h-4 w-4" aria-label="Partager" /> <strong>Partager</strong>,
                  puis <SquarePlus className="-mt-0.5 inline h-4 w-4" aria-hidden /> <strong>Sur l&apos;écran d&apos;accueil</strong>.
                </span>
              </li>
              <li className="flex gap-2">
                <span className="font-bold text-emerald-700">2.</span>
                <div className="flex-1">
                  <p>Ouvrez l&apos;application installée, onglet <strong>Membre</strong> ou page Profils, et saisissez votre code.</p>
                  {getActiveProfile() && pathname !== '/profils' && (
                    <ApolloProvider client={memberApolloClient}><TransferCode /></ApolloProvider>
                  )}
                </div>
              </li>
            </ol>
          </div>
        </div>
      )}
    </>
  )
}

/** Code à usage unique (15 min) pour connecter l'application installée. */
function TransferCode() {
  const [issue, { data, loading, error }] =
    useMutation<{ issueTransferCode: { code: string } }>(ISSUE_TRANSFER_CODE)
  const code = data?.issueTransferCode.code

  return code ? (
    <p className="mt-2 rounded-xl bg-emerald-50 py-2 text-center font-mono text-2xl font-bold tracking-[0.3em] text-emerald-900">
      {code.slice(0, 3)} {code.slice(3)}
    </p>
  ) : (
    <>
      <button onClick={() => issue().catch(() => {})} disabled={loading}
        className="mt-2 h-10 w-full rounded-xl bg-emerald-600 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
        {loading ? 'Génération…' : 'Afficher un code (15 min)'}
      </button>
      {error && <p className="mt-1 text-xs text-red-600">{error.message}</p>}
    </>
  )
}
