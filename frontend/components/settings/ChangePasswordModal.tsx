'use client'

import { useState } from 'react'
import { useMutation } from '@apollo/client/react'
import { X, Eye, EyeOff, KeyRound } from 'lucide-react'
import { CHANGE_USER_PASSWORD } from '@/graphql/mutations/auth'
import { apolloErrorMessage } from '@/lib/utils'

interface Props {
  userId:   string
  userName: string
  onClose:  () => void
}

export function ChangePasswordModal({ userId, userName, onClose }: Props) {
  const [password, setPassword]   = useState('')
  const [confirm, setConfirm]     = useState('')
  const [showPwd, setShowPwd]     = useState(false)
  const [error, setError]         = useState('')
  const [success, setSuccess]     = useState(false)

  const [changePassword, { loading }] = useMutation(CHANGE_USER_PASSWORD, {
    onCompleted: () => setSuccess(true),
    onError: (err) => setError(apolloErrorMessage(err)),
  })

  function validate() {
    if (password.length < 8) return 'Minimum 8 caractères.'
    if (password !== confirm) return 'Les mots de passe ne correspondent pas.'
    return null
  }

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    const err = validate()
    if (err) { setError(err); return }
    setError('')
    changePassword({ variables: { user_id: userId, new_password: password } })
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="w-full max-w-sm rounded-2xl bg-white shadow-2xl">
        {/* Header */}
        <div className="flex items-center gap-3 px-5 py-4 border-b border-gray-100">
          <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-100 shrink-0">
            <KeyRound className="h-4.5 w-4.5 text-emerald-700" />
          </div>
          <div className="flex-1 min-w-0">
            <p className="text-sm font-bold text-gray-900">Changer le mot de passe</p>
            <p className="text-xs text-gray-500 truncate">{userName}</p>
          </div>
          <button onClick={onClose} className="rounded-lg p-1.5 text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors">
            <X className="h-4 w-4" />
          </button>
        </div>

        {/* Body */}
        <div className="px-5 py-4">
          {success ? (
            <div className="text-center py-4">
              <div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100">
                <KeyRound className="h-6 w-6 text-emerald-600" />
              </div>
              <p className="text-sm font-semibold text-gray-900">Mot de passe mis à jour</p>
              <p className="text-xs text-gray-500 mt-1">Toutes les sessions de cet utilisateur ont été révoquées.</p>
              <button onClick={onClose} className="mt-4 w-full h-10 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition-colors">
                Fermer
              </button>
            </div>
          ) : (
            <form onSubmit={handleSubmit} className="space-y-4">
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  Nouveau mot de passe
                </label>
                <div className="relative">
                  <input
                    type={showPwd ? 'text' : 'password'}
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    placeholder="8 caractères minimum"
                    disabled={loading}
                    className="h-10 w-full rounded-xl border border-gray-200 px-3 pr-10 text-sm text-gray-900 placeholder:text-gray-500 focus:border-emerald-500 focus:outline-none disabled:bg-gray-50"
                  />
                  <button type="button" onClick={() => setShowPwd((v) => !v)} className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                    {showPwd ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                  </button>
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  Confirmer
                </label>
                <input
                  type={showPwd ? 'text' : 'password'}
                  value={confirm}
                  onChange={(e) => setConfirm(e.target.value)}
                  placeholder="Répétez le mot de passe"
                  disabled={loading}
                  className={`h-10 w-full rounded-xl border px-3 text-sm text-gray-900 placeholder:text-gray-500 focus:outline-none disabled:bg-gray-50 ${
                    confirm && confirm !== password ? 'border-red-300' : 'border-gray-200 focus:border-emerald-500'
                  }`}
                />
              </div>

              {error && (
                <div className="rounded-xl bg-red-50 border border-red-200 px-3 py-2.5 text-xs text-red-700">
                  {error}
                </div>
              )}

              <div className="flex gap-2.5 pt-1">
                <button type="button" onClick={onClose} disabled={loading}
                  className="flex-1 h-10 rounded-xl border-2 border-gray-200 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition-colors disabled:opacity-50">
                  Annuler
                </button>
                <button type="submit" disabled={loading}
                  className="flex-1 h-10 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition-colors disabled:opacity-50 flex items-center justify-center gap-2">
                  {loading ? <div className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-white border-t-transparent" /> : 'Confirmer'}
                </button>
              </div>
            </form>
          )}
        </div>
      </div>
    </div>
  )
}
