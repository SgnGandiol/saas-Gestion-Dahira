'use client'

import { useEffect, useState } from 'react'
import { useMutation } from '@apollo/client/react'
import { X, Link2, Copy, Check, MessageCircle } from 'lucide-react'
import QRCode from 'qrcode'
import { GENERATE_INVITATION_LINK } from '@/graphql/mutations/invitations'

interface Props {
  dahiraId: string
  dahiraName?: string
  onClose: () => void
}

export function InviteLinkModal({ dahiraId, dahiraName, onClose }: Props) {
  const [copied, setCopied] = useState(false)
  const [qrDataUrl, setQrDataUrl] = useState<string | null>(null)

  const [generateLink, { data, loading, error }] = useMutation(GENERATE_INVITATION_LINK, {
    variables: { dahira_id: dahiraId },
  })

  useEffect(() => {
    generateLink()
  }, [])

  const url = data?.generateInvitationLink?.url

  useEffect(() => {
    if (!url) return
    QRCode.toDataURL(url, { width: 220, margin: 1, color: { dark: '#065f46', light: '#ffffff' } })
      .then(setQrDataUrl)
      .catch(() => setQrDataUrl(null))
  }, [url])

  function handleCopy() {
    if (!url) return
    navigator.clipboard.writeText(url)
    setCopied(true)
    setTimeout(() => setCopied(false), 2000)
  }

  function handleShareWhatsApp() {
    if (!url) return
    const text = `Rejoignez ${dahiraName ?? 'notre dahira'} sur SGD : ${url}`
    window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank')
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="w-full max-w-sm rounded-2xl bg-white shadow-2xl">
        <div className="flex items-center gap-3 px-5 py-4 border-b border-gray-100">
          <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-100 shrink-0">
            <Link2 className="h-4.5 w-4.5 text-emerald-700" />
          </div>
          <div className="flex-1 min-w-0">
            <p className="text-sm font-bold text-gray-900">Inviter des membres</p>
            <p className="text-xs text-gray-500 truncate">Lien d'inscription de {dahiraName ?? 'la dahira'}</p>
          </div>
          <button onClick={onClose} className="text-gray-400 hover:text-gray-600">
            <X className="h-5 w-5" />
          </button>
        </div>

        <div className="p-5 space-y-4">
          {loading && (
            <div className="flex justify-center py-8">
              <div className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" />
            </div>
          )}

          {error && (
            <p className="text-sm text-red-600">Erreur : {error.message}</p>
          )}

          {url && (
            <>
              <div className="flex justify-center">
                {qrDataUrl ? (
                  <img src={qrDataUrl} alt="QR code d'inscription" className="rounded-xl border border-gray-100" />
                ) : (
                  <div className="h-[220px] w-[220px] animate-pulse rounded-xl bg-gray-100" />
                )}
              </div>

              <div className="flex items-center gap-2 rounded-xl border border-gray-200 bg-gray-50 px-3 py-2">
                <p className="flex-1 truncate text-xs text-gray-600 font-mono">{url}</p>
                <button
                  onClick={handleCopy}
                  className="flex items-center gap-1 rounded-lg bg-white border border-gray-200 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-100 shrink-0"
                >
                  {copied ? <Check className="h-3.5 w-3.5 text-emerald-600" /> : <Copy className="h-3.5 w-3.5" />}
                  {copied ? 'Copié' : 'Copier'}
                </button>
              </div>

              <button
                onClick={handleShareWhatsApp}
                className="flex w-full items-center justify-center gap-2 h-10 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition-colors"
              >
                <MessageCircle className="h-4 w-4" />
                Partager sur WhatsApp
              </button>

              <p className="text-xs text-gray-400 text-center">
                Toute personne avec ce lien ou ce QR code peut s'inscrire directement comme membre.
              </p>
            </>
          )}
        </div>
      </div>
    </div>
  )
}
