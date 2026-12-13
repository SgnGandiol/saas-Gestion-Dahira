'use client'

import { useEffect, useState, useSyncExternalStore } from 'react'
import { useMutation } from '@apollo/client/react'
import { Download, Share, SquarePlus, X } from 'lucide-react'
import { ISSUE_TRANSFER_CODE } from '@/graphql/memberSpace'

/** Événement Chromium (Android : Chrome, Edge, Samsung Internet…). */
interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

const DISMISS_KEY = 'sgd_install_dismissed_at'
const DISMISS_DAYS = 7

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

function recentlyDismissed(): boolean {
  const at = Number(localStorage.getItem(DISMISS_KEY) ?? 0)
  return Date.now() - at < DISMISS_DAYS * 864e5
}

const noop = () => () => {}

/**
 * Invite à installer l'application (espace membre).
 *  - Android / Chromium : bouton « Installer » (beforeinstallprompt).
 *  - iPhone : guide « Partager → Sur l'écran d'accueil » + code de transfert,
 *    car l'application installée ne partage pas la connexion de Safari.
 *  - Déjà installée : rien.
 */
export function InstallPrompt() {
  // Plateforme lue côté client uniquement (null pendant le rendu serveur)
  const platform = useSyncExternalStore<Platform | null>(noop, detectPlatform, () => null)
  const initiallyDismissed = useSyncExternalStore(noop, recentlyDismissed, () => true)

  const [dismissed, setDismissed] = useState(false)
  const [installEvent, setInstallEvent] = useState<BeforeInstallPromptEvent | null>(null)
  const [transfer, { data, loading, error }] =
    useMutation<{ issueTransferCode: { code: string; expires_at: string } }>(ISSUE_TRANSFER_CODE)

  useEffect(() => {
    function onPrompt(e: Event) {
      e.preventDefault() // on affiche notre propre bouton
      setInstallEvent(e as BeforeInstallPromptEvent)
    }
    function onInstalled() { setInstallEvent(null) }
    window.addEventListener('beforeinstallprompt', onPrompt)
    window.addEventListener('appinstalled', onInstalled)
    return () => {
      window.removeEventListener('beforeinstallprompt', onPrompt)
      window.removeEventListener('appinstalled', onInstalled)
    }
  }, [])

  if (!platform || platform === 'installed' || dismissed || initiallyDismissed) return null
  if (platform === 'other' && !installEvent) return null // navigateur sans installation proposée

  function dismiss() {
    localStorage.setItem(DISMISS_KEY, String(Date.now()))
    setDismissed(true)
  }

  async function install() {
    if (!installEvent) return
    await installEvent.prompt()
    await installEvent.userChoice
    setInstallEvent(null)
  }

  const code = data?.issueTransferCode.code

  return (
    <section className="relative rounded-3xl border border-emerald-100 bg-emerald-50 p-4">
      <button onClick={dismiss} aria-label="Masquer" className="absolute right-3 top-3 text-emerald-700/50 hover:text-emerald-800">
        <X className="h-4 w-4" />
      </button>
      <p className="pr-6 text-sm font-bold text-emerald-900">Installez l&apos;application</p>

      {platform === 'other' && (
        <>
          <p className="mt-1 text-xs text-emerald-800">
            Retrouvez votre espace en un geste, depuis l&apos;écran d&apos;accueil de votre téléphone.
          </p>
          <button
            onClick={install}
            className="mt-3 flex h-11 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 text-sm font-semibold text-white hover:bg-emerald-700">
            <Download className="h-4 w-4" /> Installer
          </button>
        </>
      )}

      {platform === 'ios' && (
        <ol className="mt-2 space-y-2.5 text-xs text-emerald-900">
          <li className="flex gap-2">
            <span className="font-bold">1.</span>
            <span>
              Touchez <Share className="inline h-3.5 w-3.5 -mt-0.5" aria-label="Partager" /> <strong>Partager</strong>,
              puis <SquarePlus className="inline h-3.5 w-3.5 -mt-0.5" aria-hidden /> <strong>Sur l&apos;écran d&apos;accueil</strong>.
            </span>
          </li>
          <li className="flex gap-2">
            <span className="font-bold">2.</span>
            <div className="flex-1">
              <p>Ouvrez l&apos;application installée et saisissez ce code (valable 15 minutes) :</p>
              {code ? (
                <p className="mt-2 rounded-xl bg-white py-2 text-center font-mono text-2xl font-bold tracking-[0.3em] text-gray-900">
                  {code.slice(0, 3)} {code.slice(3)}
                </p>
              ) : (
                <button
                  onClick={() => transfer().catch(() => {})}
                  disabled={loading}
                  className="mt-2 h-10 w-full rounded-xl bg-emerald-600 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                  {loading ? 'Génération…' : 'Afficher mon code'}
                </button>
              )}
              {error && <p className="mt-1 text-red-600">{error.message}</p>}
            </div>
          </li>
        </ol>
      )}
    </section>
  )
}
