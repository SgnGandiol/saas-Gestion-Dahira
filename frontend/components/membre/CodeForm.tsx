'use client'

import { useState } from 'react'
import { useMutation } from '@apollo/client/react'
import { REDEEM_LOGIN_CODE, type DeviceProfile } from '@/graphql/memberSpace'

interface Props {
  onSuccess: (profile: DeviceProfile) => void
}

/** Saisie du code à 6 chiffres reçu de l'admin (indispensable sur iPhone). */
export function CodeForm({ onSuccess }: Props) {
  const [code, setCode] = useState('')
  const [redeem, { loading, error }] =
    useMutation<{ redeemLoginCode: { profile: DeviceProfile } }>(REDEEM_LOGIN_CODE)

  const digits = code.replace(/\D/g, '')

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    if (digits.length !== 6) return
    try {
      const res = await redeem({ variables: { code: digits } })
      if (res.data) onSuccess(res.data.redeemLoginCode.profile)
    } catch {
      // message affiché via `error`
    }
  }

  return (
    <form onSubmit={submit} className="space-y-3">
      <label htmlFor="member-code" className="block text-sm font-semibold text-gray-700">
        Code de connexion
      </label>
      <input
        id="member-code"
        inputMode="numeric"
        autoComplete="one-time-code"
        maxLength={7}
        placeholder="123 456"
        value={code}
        onChange={(e) => setCode(e.target.value)}
        className="h-14 w-full rounded-2xl border border-gray-200 bg-white text-center font-mono text-2xl tracking-[0.3em] text-gray-900 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
      />
      {error && <p className="text-sm text-red-600">{error.message}</p>}
      <button
        type="submit"
        disabled={loading || digits.length !== 6}
        className="flex h-12 w-full items-center justify-center rounded-2xl bg-emerald-600 text-base font-semibold text-white transition-colors hover:bg-emerald-700 disabled:opacity-50">
        {loading
          ? <span className="h-5 w-5 animate-spin rounded-full border-2 border-white border-t-transparent" />
          : 'Valider'}
      </button>
      <p className="text-xs text-gray-400">
        Le code vous est envoyé par le responsable du dahira, avec votre lien de connexion.
      </p>
    </form>
  )
}
