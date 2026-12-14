'use client'

import { useState } from 'react'
import QRCode from 'qrcode'
import { useRouter } from 'next/navigation'
import { useMutation, useQuery } from '@apollo/client/react'
import { Laptop, LogOut, MonitorSmartphone, ShieldAlert, Smartphone, Tablet } from 'lucide-react'
import { ISSUE_TRANSFER_CODE, MY_DEVICES, REVOKE_MY_DEVICE, type MyDevice } from '@/graphql/memberSpace'
import { clearActiveProfile } from '@/lib/memberProfile'

const day = (v: string) => new Date(v).toLocaleDateString('fr-SN', { day: 'numeric', month: 'short', year: 'numeric' })
const seen = (v: string | null) => (v ? new Date(v).toLocaleString('fr-SN', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—')

function DeviceIcon({ label }: { label: string }) {
  const cls = 'h-5 w-5 text-gray-500'
  if (/Tablette|iPad/.test(label)) return <Tablet className={cls} />
  if (/Ordinateur|Mac|Chromebook/.test(label)) return <Laptop className={cls} />
  return <Smartphone className={cls} />
}

/**
 * « Mes appareils » : connecter un autre appareil (code à usage unique, 15 min)
 * et déconnecter un appareil perdu, vendu ou inconnu.
 */
export function MemberDevices() {
  const router = useRouter()
  const { data, refetch } = useQuery<{ myDevices: MyDevice[] }>(MY_DEVICES, { fetchPolicy: 'cache-and-network' })
  const [issue, { data: codeData, loading: issuing, error: issueError }] =
    useMutation<{ issueTransferCode: { code: string; expires_at: string } }>(ISSUE_TRANSFER_CODE)
  const [revoke, { loading: revoking }] = useMutation<{ revokeMyDevice: MyDevice[] }>(REVOKE_MY_DEVICE)
  const [origin, setOrigin] = useState('')
  const [qr, setQr] = useState<string | null>(null)

  const devices = data?.myDevices ?? []
  const code = codeData?.issueTransferCode

  async function connectOther() {
    setOrigin(window.location.origin)
    setQr(null)
    const res = await issue().catch(() => null)
    const c = res?.data?.issueTransferCode.code
    if (c) {
      // Scanné avec l'autre appareil : ouvre /profils et connecte directement
      QRCode.toDataURL(`${window.location.origin}/profils?code=${c}`, { width: 200, margin: 1, color: { dark: '#064e3b', light: '#ffffff' } })
        .then(setQr)
        .catch(() => setQr(null))
    }
  }

  async function disconnect(d: MyDevice) {
    const msg = d.current
      ? 'Vous déconnecter de cet appareil ? Il faudra votre lien ou votre code pour revenir.'
      : `Déconnecter « ${d.label} » ? Cet appareil n'aura plus accès à votre espace.`
    if (!confirm(msg)) return
    await revoke({ variables: { id: d.id } }).catch((e: Error) => alert(e.message))
    if (d.current) {
      clearActiveProfile()
      router.replace('/profils')
      return
    }
    refetch()
  }

  return (
    <section className="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
      <h2 className="mb-3 flex items-center gap-2 text-base font-bold text-gray-900">
        <MonitorSmartphone className="h-5 w-5 text-emerald-600" /> Mes appareils
      </h2>

      {/* Connecter un autre appareil */}
      {code ? (
        <div className="mb-3 rounded-2xl bg-emerald-50 p-4 text-center">
          <div className="-mt-1 mb-1 flex justify-end">
            <button onClick={connectOther} disabled={issuing} className="text-xs font-semibold text-emerald-700 underline disabled:opacity-50">
              Nouveau code
            </button>
          </div>
          <p className="text-sm font-semibold text-emerald-900">Scannez ce QR code avec l&apos;autre appareil :</p>
          <div className="my-3 flex justify-center">
            {qr
              // eslint-disable-next-line @next/next/no-img-element -- image générée en data URL
              ? <img src={qr} alt="QR code de connexion d'un autre appareil" width={200} height={200} className="rounded-xl border border-emerald-100 bg-white p-1" />
              : <div className="h-[200px] w-[200px] animate-pulse rounded-xl bg-emerald-100" />}
          </div>
          <p className="text-sm text-emerald-900">
            ou ouvrez <span className="font-semibold">{origin.replace(/^https?:\/\//, '')}/profils</span> et saisissez :
          </p>
          <p className="my-2 font-mono text-3xl font-bold tracking-[0.25em] text-emerald-900">
            {code.code.slice(0, 3)} {code.code.slice(3)}
          </p>
          <p className="text-xs text-emerald-800">
            Valable jusqu&apos;à {new Date(code.expires_at).toLocaleTimeString('fr-SN', { hour: '2-digit', minute: '2-digit' })}, une seule fois.
          </p>
          <p className="mt-2 flex items-center justify-center gap-1.5 text-xs font-semibold text-red-700">
            <ShieldAlert className="h-3.5 w-3.5" /> Ne communiquez ce code à personne.
          </p>
        </div>
      ) : (
        <button onClick={connectOther} disabled={issuing}
          className="mb-3 flex h-11 w-full items-center justify-center gap-2 rounded-2xl border border-emerald-200 text-sm font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-50">
          {issuing ? <span className="h-4 w-4 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" /> : <Laptop className="h-4 w-4" />}
          Connecter un autre appareil
        </button>
      )}
      {issueError && <p className="mb-2 text-xs text-red-600">{issueError.message}</p>}

      {/* Liste */}
      <ul className="space-y-2">
        {devices.map((d) => (
          <li key={d.id} className="flex items-center gap-3 rounded-2xl bg-gray-50 p-3">
            <DeviceIcon label={d.label} />
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-semibold text-gray-900">
                {d.label}
                {d.current && <span className="ml-2 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">cet appareil</span>}
              </p>
              <p className="text-xs text-gray-500">Connecté le {day(d.created_at)} · utilisé le {seen(d.last_used_at)}</p>
            </div>
            <button onClick={() => disconnect(d)} disabled={revoking}
              aria-label={`Déconnecter ${d.label}`} title="Déconnecter"
              className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-red-600 hover:bg-red-50 disabled:opacity-40">
              <LogOut className="h-4 w-4" />
            </button>
          </li>
        ))}
      </ul>
      <p className="mt-2 text-[11px] text-gray-400">
        Un appareil que vous ne reconnaissez pas ? Déconnectez-le et prévenez le bureau.
        Un appareil inutilisé pendant 90 jours est déconnecté automatiquement.
      </p>
    </section>
  )
}
