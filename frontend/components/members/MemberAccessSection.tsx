'use client'

import { useEffect, useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import QRCode from 'qrcode'
import { KeyRound, Copy, Check, MessageCircle, Smartphone, LogOut, RefreshCw } from 'lucide-react'
import {
  GENERATE_MEMBER_LOGIN_LINK,
  MEMBER_DEVICES,
  REVOKE_MEMBER_DEVICE,
  type MemberDeviceInfo,
  type MemberLoginLinkPayload,
} from '@/graphql/memberAccess'
import { useAuthStore } from '@/store/auth.store'

const MANAGER_ROLES = ['super_admin', 'admin', 'secretaire']

interface Props {
  memberId: string
  firstName: string
  phone?: string | null
  isActive: boolean
}

/** Numéro au format wa.me (chiffres seuls, indicatif Sénégal ajouté si absent). */
function toWhatsAppNumber(phone?: string | null): string | null {
  if (!phone) return null
  let digits = phone.replace(/\D/g, '')
  if (digits.startsWith('00')) digits = digits.slice(2)
  if (digits.length === 9) digits = '221' + digits
  return digits.length >= 11 ? digits : null
}

/** Libellé lisible d'un user-agent : « iPhone · Safari », « Android · Chrome »… */
function describeDevice(ua: string | null): string {
  if (!ua) return 'Appareil inconnu'
  const os =
    /iPhone|iPad|iPod/i.test(ua) ? (/iPad/i.test(ua) ? 'iPad' : 'iPhone') :
    /Android/i.test(ua) ? 'Android' :
    /Windows/i.test(ua) ? 'Windows' :
    /Mac OS X|Macintosh/i.test(ua) ? 'Mac' : 'Appareil'
  const browser =
    /SamsungBrowser/i.test(ua) ? 'Samsung Internet' :
    /EdgA?\//i.test(ua) ? 'Edge' :
    /Firefox|FxiOS/i.test(ua) ? 'Firefox' :
    /CriOS|Chrome/i.test(ua) ? 'Chrome' :
    /Safari/i.test(ua) ? 'Safari' : 'Navigateur'
  return `${os} · ${browser}`
}

function formatDateTime(value: string | null): string {
  if (!value) return 'jamais'
  return new Date(value).toLocaleString('fr-SN', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}

export function MemberAccessSection({ memberId, firstName, phone, isActive }: Props) {
  // Sélecteurs sans valeur par défaut recréée : évite un rendu en boucle avec zustand
  const roles = useAuthStore((s) => s.user?.roles)
  const dahiraName = useAuthStore((s) => s.user?.dahira?.name)
  const canManage = (roles ?? []).some((r) => MANAGER_ROLES.includes(r))

  const [link, setLink] = useState<MemberLoginLinkPayload | null>(null)
  const [qr, setQr] = useState<string | null>(null)
  const [copied, setCopied] = useState<'url' | 'code' | null>(null)

  const { data, refetch } = useQuery<{ memberDevices: MemberDeviceInfo[] }>(MEMBER_DEVICES, {
    variables: { member_id: memberId },
    skip: !canManage,
    fetchPolicy: 'cache-and-network',
  })

  const [generate, { loading: generating, error: generateError }] =
    useMutation<{ generateMemberLoginLink: MemberLoginLinkPayload }>(GENERATE_MEMBER_LOGIN_LINK)
  const [revoke, { loading: revoking }] = useMutation(REVOKE_MEMBER_DEVICE)

  useEffect(() => {
    if (!link) return
    QRCode.toDataURL(link.url, { width: 180, margin: 1, color: { dark: '#065f46', light: '#ffffff' } })
      .then(setQr)
      .catch(() => setQr(null))
  }, [link])

  if (!canManage) return null

  const devices = data?.memberDevices ?? []
  const activeDevices = devices.filter((d) => !d.revoked_at)

  async function handleGenerate() {
    const res = await generate({ variables: { member_id: memberId } })
    if (res.data) setLink(res.data.generateMemberLoginLink)
  }

  function copy(kind: 'url' | 'code', value: string) {
    navigator.clipboard.writeText(value)
    setCopied(kind)
    setTimeout(() => setCopied(null), 2000)
  }

  function shareWhatsApp() {
    if (!link) return
    const text =
      `Assalamou alaykoum ${firstName},\n\n` +
      `Voici votre accès personnel à l'espace membre de ${dahiraName ?? 'notre dahira'} :\n${link.url}\n\n` +
      `Sur iPhone, ouvrez l'application installée et saisissez le code : ${link.code}\n\n` +
      `Ce lien est personnel et ne fonctionne qu'une fois.`
    const number = toWhatsAppNumber(phone)
    const base = number ? `https://wa.me/${number}` : 'https://wa.me/'
    window.open(`${base}?text=${encodeURIComponent(text)}`, '_blank')
  }

  async function handleRevoke(id: string) {
    await revoke({ variables: { id } })
    refetch()
  }

  const expires = link
    ? new Date(link.expires_at).toLocaleDateString('fr-SN', { day: 'numeric', month: 'long' })
    : null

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
                  <p className="text-xs font-semibold text-gray-800 truncate">{describeDevice(d.user_agent)}</p>
                  <p className="text-[11px] text-gray-400">Vu {formatDateTime(d.last_used_at)}</p>
                </div>
                <button
                  onClick={() => handleRevoke(d.id)}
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

        {/* Lien de connexion */}
        {!link && (
          <button
            onClick={handleGenerate}
            disabled={generating || !isActive}
            className="flex w-full items-center justify-center gap-2 h-10 rounded-xl border border-emerald-200 bg-white text-emerald-700 text-sm font-semibold hover:bg-emerald-50 disabled:opacity-50 transition-colors">
            {generating
              ? <div className="h-4 w-4 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" />
              : <KeyRound className="h-4 w-4" />}
            Générer un lien de connexion
          </button>
        )}
        {!isActive && <p className="text-[11px] text-gray-400">Réactivez le membre pour lui donner un accès.</p>}
        {generateError && <p className="text-xs text-red-600">{generateError.message}</p>}

        {link && (
          <div className="space-y-3 rounded-xl bg-white border border-emerald-100 p-3">
            <div className="text-center">
              <p className="text-[11px] font-semibold text-gray-400 uppercase tracking-wide">Code (iPhone)</p>
              <button
                onClick={() => copy('code', link.code)}
                className="mt-1 font-mono text-2xl font-bold tracking-[0.3em] text-gray-900 hover:text-emerald-700">
                {link.code.slice(0, 3)} {link.code.slice(3)}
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
                onClick={() => copy('url', link.url)}
                className="flex items-center gap-1 rounded-md bg-white border border-gray-200 px-2 py-0.5 text-[11px] font-medium text-gray-700 hover:bg-gray-100 shrink-0">
                {copied === 'url' ? <Check className="h-3 w-3 text-emerald-600" /> : <Copy className="h-3 w-3" />}
                {copied === 'url' ? 'Copié' : 'Copier'}
              </button>
            </div>

            <button
              onClick={shareWhatsApp}
              className="flex w-full items-center justify-center gap-2 h-10 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition-colors">
              <MessageCircle className="h-4 w-4" />
              {toWhatsAppNumber(phone) ? 'Envoyer par WhatsApp' : 'Partager sur WhatsApp'}
            </button>

            <div className="flex items-center justify-between">
              <p className="text-[11px] text-gray-400">Usage unique · valable jusqu&apos;au {expires}</p>
              <button
                onClick={handleGenerate}
                disabled={generating}
                className="flex items-center gap-1 text-[11px] font-semibold text-gray-500 hover:text-gray-700 disabled:opacity-50">
                <RefreshCw className="h-3 w-3" />
                Régénérer
              </button>
            </div>
            <p className="text-[11px] text-amber-600">
              Ce lien et ce code ne seront plus affichés après fermeture. Régénérer invalide les précédents.
            </p>
          </div>
        )}
      </div>
    </>
  )
}
