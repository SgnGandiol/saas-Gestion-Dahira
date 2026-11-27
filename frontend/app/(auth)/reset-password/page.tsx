'use client'

import { useState, useEffect, Suspense } from 'react'
import { useRouter, useSearchParams } from 'next/navigation'
import Link from 'next/link'
import { CheckCircle, Eye, EyeOff } from 'lucide-react'
import { Logo } from '@/components/layout/Logo'

const BACKEND = (process.env.NEXT_PUBLIC_GRAPHQL_URL ?? 'http://localhost:8081/graphql').replace('/graphql', '')

function ResetPasswordForm() {
  const router = useRouter()
  const params = useSearchParams()

  const token = params.get('token') ?? ''
  const email = params.get('email') ?? ''

  const [password, setPassword]         = useState('')
  const [confirm, setConfirm]           = useState('')
  const [showPwd, setShowPwd]           = useState(false)
  const [loading, setLoading]           = useState(false)
  const [error, setError]               = useState('')
  const [success, setSuccess]           = useState(false)

  useEffect(() => {
    if (!token || !email) setError('Lien invalide. Veuillez refaire une demande.')
  }, [token, email])

  function validate() {
    if (password.length < 8) return 'Le mot de passe doit contenir au moins 8 caractères.'
    if (password !== confirm) return 'Les mots de passe ne correspondent pas.'
    return null
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    const err = validate()
    if (err) { setError(err); return }
    setError('')
    setLoading(true)
    try {
      const res = await fetch(`${BACKEND}/api/reset-password`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ email, token, password, password_confirmation: confirm }),
      })
      const json = await res.json()
      if (!res.ok) {
        setError(json.message ?? 'Une erreur est survenue.')
      } else {
        setSuccess(true)
        setTimeout(() => router.push('/login'), 3000)
      }
    } catch {
      setError('Impossible de contacter le serveur.')
    } finally {
      setLoading(false)
    }
  }

  if (success) {
    return (
      <div className="text-center">
        <div className="mx-auto mb-6 flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100">
          <CheckCircle className="h-8 w-8 text-emerald-600" />
        </div>
        <h1 className="text-xl font-bold text-gray-900">Mot de passe mis à jour !</h1>
        <p className="mt-2 text-sm text-gray-500">
          Vous allez être redirigé vers la page de connexion...
        </p>
        <Link href="/login" className="mt-4 inline-block text-sm font-semibold text-emerald-600 hover:text-emerald-700">
          Se connecter maintenant
        </Link>
      </div>
    )
  }

  return (
    <>
      <div className="mb-8 text-center">
        <div className="mx-auto mb-4 flex justify-center">
          <Logo size={64} className="shadow-lg" />
        </div>
        <h1 className="text-2xl font-bold text-gray-900">Nouveau mot de passe</h1>
        <p className="mt-1 text-sm text-gray-500">Choisissez un mot de passe sécurisé</p>
      </div>

      <div className="rounded-2xl border border-gray-200 bg-white p-8 shadow-sm">
        {email && (
          <div className="mb-5 rounded-xl bg-gray-50 px-4 py-2.5 text-sm text-gray-600">
            Compte : <span className="font-semibold text-gray-900">{email}</span>
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-4">
          {/* Nouveau MDP */}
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
                disabled={loading || !token}
                className="h-10 w-full rounded-xl border border-gray-200 px-3 pr-10 text-sm text-gray-900 placeholder:text-gray-400 focus:border-emerald-500 focus:outline-none transition-colors disabled:bg-gray-50"
              />
              <button
                type="button"
                onClick={() => setShowPwd((v) => !v)}
                className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
              >
                {showPwd ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
              </button>
            </div>
            {/* Strength bar */}
            {password && (
              <div className="mt-1.5 flex gap-1">
                {[8, 12, 16].map((min, i) => (
                  <div
                    key={i}
                    className={`h-1 flex-1 rounded-full ${
                      password.length >= min
                        ? i === 0 ? 'bg-red-400' : i === 1 ? 'bg-amber-400' : 'bg-emerald-500'
                        : 'bg-gray-200'
                    }`}
                  />
                ))}
              </div>
            )}
          </div>

          {/* Confirmation */}
          <div>
            <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
              Confirmer le mot de passe
            </label>
            <input
              type={showPwd ? 'text' : 'password'}
              value={confirm}
              onChange={(e) => setConfirm(e.target.value)}
              placeholder="Répétez le mot de passe"
              disabled={loading || !token}
              className={`h-10 w-full rounded-xl border px-3 text-sm text-gray-900 placeholder:text-gray-400 focus:outline-none transition-colors disabled:bg-gray-50 ${
                confirm && confirm !== password
                  ? 'border-red-300 focus:border-red-400'
                  : 'border-gray-200 focus:border-emerald-500'
              }`}
            />
          </div>

          {error && (
            <div className="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
              {error}
            </div>
          )}

          <button
            type="submit"
            disabled={loading || !token}
            className="w-full h-11 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-sm font-semibold transition-colors flex items-center justify-center gap-2 mt-2"
          >
            {loading ? (
              <><div className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" /> Mise à jour...</>
            ) : 'Changer le mot de passe'}
          </button>
        </form>
      </div>
    </>
  )
}

export default function ResetPasswordPage() {
  return (
    <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-emerald-50 to-gray-100 px-4">
      <div className="w-full max-w-md">
        <Suspense fallback={<div className="text-center text-sm text-gray-500">Chargement...</div>}>
          <ResetPasswordForm />
        </Suspense>
      </div>
    </div>
  )
}
