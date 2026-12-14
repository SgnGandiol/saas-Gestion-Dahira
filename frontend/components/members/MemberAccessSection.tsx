'use client'

import { useEffect, useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import QRCode from 'qrcode'
import { KeyRound, Copy, Check, MessageCircle, Smartphone, LogOut, RefreshCw } from 'lucide-react'
import {
  GENERATE_MEMBER_LOGIN_LINK,
  MEMBER_DEVICES,
  MEMBER_LOGIN_LINKS,
  REVOKE_MEMBER_DEVICE,
  accessMessage,
  formatCode,
  openWhatsApp,
  toWhatsAppNumber,
  type MemberDeviceInfo,
  type MemberLinkRow,
} from '@/graphql/memberAccess'
import { useActiveDahiraId } from '@/hooks/useActiveDahira'
import { useAuthStore } from '@/store/auth.store'

const MANAGER_ROLES = ['super_admin', 'admin', 'secretaire']

interface Props {
  memberId: string
  firstName: string
  phone?: string | null
  isActive: boolean
}

function formatDateTime(value: string | null): string {
  if (!value) return 'jamais'
  return new Date(value).toLocaleString('fr-SN', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}

const formatDate = (value: string) => new Date(value).toLocaleDateString('fr-SN', { day: 'numeric', month: 'short', year: 'numeric' })

/**
 * Fiche membre — accès à l'espace membre : lien permanent (réaffichable),
 * code, QR, envoi WhatsApp, régénération, appareils connectés.
 */
export function MemberAccessSection({ memberId, firstName, phone, isActive }: Props) {
  // Sélecteurs sans valeur par défaut recréée : évite un rendu en boucle avec zustand
  const roles = useAuthStore((s) => s.user?.roles)
  const dahiraName = useAuthStore((s) => s.user?.dahira?.name)
  const dahiraId = useActiveDahiraId()
  const canManage = (roles ?? []).some((r) => MANAGER_ROLES.includes(r))

  const [qr, setQr] = useState<string | null>(null)
  const [copied, setCopied] = useState<'url' | 'code' | null>(null)

  const { data, refetch } = useQuery<{ memberDevices: MemberDeviceInfo[] }>(MEMBER_DEVICES, {
    variables: { member_id: memberId },
    skip: !canManage,
    fetchPolicy: 'cache-and-network',
  })
  const { data: linksData, refetch: refetchLinks } = useQuery<{ memberLoginLinks: MemberLinkRow[] }>(MEMBER_LOGIN_LINKS, {
    variables: { dahira_id: dahiraId },
    skip: !canManage || !dahiraId,
    fetchPolicy: 'cache-and-network',
  })
  const link = linksData?.memberLoginLinks.find((l) => l.member_id === memberId && l.url) ?? null

  const [generate, { loading: generating, error: generateError }] = useMutation(GENERATE_MEMBER_LOGIN_LINK)
  const [revoke, { loading: revoking }] = useMutation(REVOKE_MEMBER_DEVICE)

  useEffect(() => {
    if (!link?.url) return
    QRCode.toDataURL(link.url, { width: 180, margin: 1, color: { dark: '#065f46', light: '#ffffff' } })
      .then(setQr)
      .catch(() => setQr(null))
  }, [link?.url])

  if (!canManage) return null

  const devices = data?.memberDevices ?? []
  const activeDevices = devices.filter((d) => !d.revoked_at)

  async function handleGenerate() {
    if (link && !confirm(`Régénérer le lien de ${firstName} ?\n\nL'ancien lien et l'ancien code ne fonctionneront plus. Ses appareils déjà connectés restent connectés.`)) return
    await generate({ variables: { member_id: memberId } }).catch(() => null)
    refetchLinks()
  }

  function copy(kind: 'url' | 'code', value: string) {
    navigator.clipboard.writeText(value)
    setCopied(kind)
    setTimeout(() => setCopied(null), 2000)
  }

  async function handleRevoke(d: MemberDeviceInfo) {
    if (!confirm(`Déconnecter « ${d.label} » ?`)) return
    await revoke({ variables: { id: d.id } })
    refetch()
  }

  return (
    <>
      <p className="text-[11px] font-bold text-gray-400 uppercase tracking-widest mt-4 mb-2">Espace membre</p>
      <div className="rounded-2xl bg-gray-50 px-4 py-3 space-y-3">

        {/* Appareils */}
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-1.5">
            <Smartphone className="h-3.5 w-3.5 text-gray-500" />
            <span className="text-xs font-semibold text-gray-600">Appareils connectés</span>
          </div>
          <span className="text-xs font-bold text-gray-800">{activeDevices.length}</span>
        </div>

        {activeDevices.length > 0 && (
          <ul className="space-y-1.5">
            {activeDevices.map((d) => (
              <li key={d.id} className="flex items-center justify-between gap-2 rounded-xl bg-white border border-gray-100 px-3 py-2">
                <div className="min-w-0">
                  <p className="text-xs font-semibold text-gray-800 truncate">{d.label}</p>
                  <p className="text-[11px] text-gray-400">Connecté le {formatDate(d.created_at)} · vu {formatDateTime(d.last_used_at)}</p>
                </div>
                <button
                  onClick={() => handleRevoke(d)}
                  disabled={revoking}
                  title="Déconnecter cet appareil"
                  className="flex items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-semibold text-red-600 hover:bg-red-50 disabled:opacity-50 shrink-0">
                  <LogOut className="h-3.5 w-3.5" />
                  Déconnecter
                </button>
              </li>
            ))}
          </ul>
        )}

        {/* Lien permanent */}
        {!link && (
          <button
            onClick={handleGenerate}
            disabled={generating || !isActive}
            className="flex w-full items-center justify-center gap-2 h-10 rounded-xl border border-emerald-200 bg-white text-emerald-700 text-sm font-semibold hover:bg-emerald-50 disabled:opacity-50 transition-colors">
            {generating
              ? <div className="h-4 w-4 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" />
              : <KeyRound className="h-4 w-4" />}
            Générer son lien de connexion
          </button>
        )}
        {!isActive && <p className="text-[11px] text-gray-400">Réactivez le membre pour lui donner un accès.</p>}
        {generateError && <p className="text-xs text-red-600">{generateError.message}</p>}

        {link?.url && link.code && (
          <div className="space-y-3 rounded-xl bg-white border border-emerald-100 p-3">
            <div className="text-center">
              <p className="text-[11px] font-semibold text-gray-400 uppercase tracking-wide">Code de connexion</p>
              <button
                onClick={() => copy('code', link.code!)}
                className="mt-1 font-mono text-2xl font-bold tracking-[0.2em] text-gray-900 hover:text-emerald-700">
                {formatCode(link.code)}
              </button>
              {copied === 'code' && <p className="text-[11px] text-emerald-600">Code copié</p>}
            </div>

            <div className="flex justify-center">
              {qr
                ? <img src={qr} alt={`QR code de connexion de ${firstName}`} className="rounded-lg border border-gray-100" />
                : <div className="h-[180px] w-[180px] animate-pulse rounded-lg bg-gray-100" />}
            </div>

            <div className="flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-1.5">
              <p className="flex-1 truncate text-[11px] text-gray-600 font-mono">{link.url}</p>
              <button
                onClick={() => copy('url', link.url!)}
                className="flex items-center gap-1 rounded-md bg-white border border-gray-200 px-2 py-0.5 text-[11px] font-medium text-gray-700 hover:bg-gray-100 shrink-0">
                {copied === 'url' ? <Check className="h-3 w-3 text-emerald-600" /> : <Copy className="h-3 w-3" />}
                {copied === 'url' ? 'Copié' : 'Copier'}
              </button>
            </div>

            <button
              onClick={() => openWhatsApp(phone, accessMessage(firstName, link.url!, link.code!, dahiraName))}
              className="flex w-full items-center justify-center gap-2 h-10 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition-colors">
              <MessageCircle className="h-4 w-4" />
              {toWhatsAppNumber(phone) ? 'Envoyer par WhatsApp' : 'Partager sur WhatsApp'}
            </button>

            <div className="flex items-center justify-between gap-2">
              <p className="text-[11px] text-gray-400">
                Permanent · tous ses appareils · {link.uses_count} connexion{link.uses_count > 1 ? 's' : ''}
                {link.created_at && ` · créé le ${formatDate(link.created_at)}`}
              </p>
              <button
                onClick={handleGenerate}
                disabled={generating}
                className="flex shrink-0 items-center gap-1 text-[11px] font-semibold text-gray-500 hover:text-gray-700 disabled:opacity-50">
                <RefreshCw className="h-3 w-3" />
                Régénérer
              </button>
            </div>
            <p className="text-[11px] text-amber-600">
              Régénérez si le lien a circulé : l&apos;ancien cesse de fonctionner, les appareils connectés le restent.
            </p>
          </div>
        )}
      </div>
    </>
  )
}
