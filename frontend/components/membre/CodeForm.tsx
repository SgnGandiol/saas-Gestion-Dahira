'use client'

import { useEffect, useRef, useState } from 'react'
import { useMutation } from '@apollo/client/react'
import { REDEEM_LOGIN_CODE, type DeviceProfile } from '@/graphql/memberSpace'

interface Props {
  onSuccess: (profile: DeviceProfile) => void
  /** Code reçu dans l'adresse (QR code) : saisi et validé automatiquement */
  initialCode?: string
}

/**
 * Saisie d'un code : code permanent de 8 caractères (reçu du bureau avec le lien)
 * ou code de transfert à 6 chiffres (affiché sur un autre appareil déjà connecté).
 */
export function CodeForm({ onSuccess, initialCode }: Props) {
  const [code, setCode] = useState(initialCode ?? '')
  const [redeem, { loading, error }] =
    useMutation<{ redeemLoginCode: { profile: DeviceProfile } }>(REDEEM_LOGIN_CODE)

  const clean = code.toUpperCase().replace(/[^A-Z0-9]/g, '')
  const valid = clean.length === 6 || clean.length === 8

  async function send(value: string) {
    try {
      const res = await redeem({ variables: { code: value } })
      if (res.data) onSuccess(res.data.redeemLoginCode.profile)
    } catch {
      // message affiché via `error`
    }
  }

  function submit(e: React.FormEvent) {
    e.preventDefault()
    if (valid) send(clean)
  }

  // QR code scanné : validation automatique, une seule fois
  const autoSent = useRef(false)
  useEffect(() => {
    const c = (initialCode ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '')
    if (autoSent.current || (c.length !== 6 && c.length !== 8)) return
    autoSent.current = true
    send(c)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [initialCode])

  return (
    <form onSubmit={submit} className="space-y-3">
      <label htmlFor="member-code" className="block text-sm font-semibold text-gray-700">
        Code de connexion
      </label>
      <input
        id="member-code"
        autoComplete="one-time-code"
        autoCapitalize="characters"
        autoCorrect="off"
        spellCheck={false}
        maxLength={10}
        placeholder="K7P4-XM9C"
        value={code}
        onChange={(e) => setCode(e.target.value.toUpperCase())}
        className="h-14 w-full rounded-2xl border border-gray-200 bg-white text-center font-mono text-2xl tracking-[0.2em] text-gray-900 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
      />
      {error && <p className="text-sm text-red-600">{error.message}</p>}
      <button
        type="submit"
        disabled={loading || !valid}
        className="flex h-12 w-full items-center justify-center rounded-2xl bg-emerald-600 text-base font-semibold text-white transition-colors hover:bg-emerald-700 disabled:opacity-50">
        {loading
          ? <span className="h-5 w-5 animate-spin rounded-full border-2 border-white border-t-transparent" />
          : 'Valider'}
      </button>
      <p className="text-xs text-gray-400">
        Code de 8 caractères reçu du bureau avec votre lien, ou code à 6 chiffres affiché
        sur un autre de vos appareils déjà connecté (« Connecter un autre appareil »).
      </p>
    </form>
  )
}
