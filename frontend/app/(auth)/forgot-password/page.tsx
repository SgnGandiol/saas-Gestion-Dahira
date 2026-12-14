'use client'

import { useState } from 'react'
import Link from 'next/link'
import { ArrowLeft, Mail, MessageCircle, CheckCircle } from 'lucide-react'
import { Logo } from '@/components/layout/Logo'

const BACKEND = (process.env.NEXT_PUBLIC_GRAPHQL_URL ?? 'http://localhost:8081/graphql').replace('/graphql', '')

type Channel = 'email' | 'whatsapp'

export default function ForgotPasswordPage() {
  const [email, setEmail]       = useState('')
  const [channel, setChannel]   = useState<Channel>('email')
  const [loading, setLoading]   = useState(false)
  const [error, setError]       = useState('')
  const [success, setSuccess]   = useState(false)

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    if (!email.trim()) { setError('Veuillez saisir votre adresse email.'); return }
    setError('')
    setLoading(true)
    try {
      const res = await fetch(`${BACKEND}/api/forgot-password`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ email: email.trim(), channel }),
      })
      const json = await res.json()
      if (!res.ok) {
        setError(json.message ?? 'Une erreur est survenue.')
      } else {
        setSuccess(true)
      }
    } catch {
      setError('Impossible de contacter le serveur.')
    } finally {
      setLoading(false)
    }
  }

  if (success) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-emerald-50 to-gray-100 px-4">
        <div className="w-full max-w-md text-center">
          <div className="mx-auto mb-6 flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100">
            <CheckCircle className="h-8 w-8 text-emerald-600" />
          </div>
          <h1 className="text-xl font-bold text-gray-900">Lien envoyé !</h1>
          <p className="mt-2 text-sm text-gray-500">
            {channel === 'email'
              ? `Vérifiez votre boîte mail ${email}. Le lien expire dans 1 heure.`
              : `Un message WhatsApp a été envoyé au numéro associé à votre compte. Le lien expire dans 1 heure.`}
          </p>
          <Link href="/login" className="mt-6 inline-flex items-center gap-2 text-sm font-semibold text-emerald-600 hover:text-emerald-700">
            <ArrowLeft className="h-4 w-4" /> Retour à la connexion
          </Link>
        </div>
      </div>
    )
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-emerald-50 to-gray-100 px-4">
      <div className="w-full max-w-md">
        {/* Logo */}
        <div className="mb-8 text-center">
          <div className="mx-auto mb-4 flex justify-center">
            <Logo size={64} className="shadow-lg" />
          </div>
          <h1 className="text-2xl font-bold text-gray-900">Mot de passe oublié</h1>
          <p className="mt-1 text-sm text-gray-500">
            Entrez votre email pour recevoir un lien de réinitialisation
          </p>
        </div>

        <div className="rounded-2xl border border-gray-200 bg-white p-8 shadow-sm">
          <form onSubmit={handleSubmit} className="space-y-5">
            {/* Email */}
            <div>
              <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                Adresse email
              </label>
              <input
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="admin@dahira.sn"
                disabled={loading}
                className="h-10 w-full rounded-xl border border-gray-200 px-3 text-sm text-gray-900 placeholder:text-gray-500 focus:border-emerald-500 focus:outline-none transition-colors disabled:bg-gray-50"
              />
            </div>

            {/* Canal d'envoi */}
            <div>
              <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">
                Recevoir le lien par
              </label>
              <div className="grid grid-cols-2 gap-2">
                {([
                  { id: 'email',    label: 'Email',    icon: Mail },
                  { id: 'whatsapp', label: 'WhatsApp', icon: MessageCircle },
                ] as { id: Channel; label: string; icon: React.ElementType }[]).map(({ id, label, icon: Icon }) => (
                  <label
                    key={id}
                    className={`flex items-center justify-center gap-2 h-11 rounded-xl border-2 cursor-pointer transition-all text-sm font-medium select-none ${
                      channel === id
                        ? 'border-emerald-500 bg-emerald-50 text-emerald-700'
                        : 'border-gray-200 text-gray-600 hover:border-gray-300'
                    }`}
                  >
                    <input
                      type="radio"
                      value={id}
                      checked={channel === id}
                      onChange={() => setChannel(id)}
                      className="sr-only"
                    />
                    <Icon className="h-4 w-4" />
                    {label}
                  </label>
                ))}
              </div>
              {channel === 'whatsapp' && (
                <p className="mt-2 text-xs text-amber-600">
                  Le lien sera envoyé au numéro de téléphone associé à ce compte.
                </p>
              )}
            </div>

            {error && (
              <div className="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
                {error}
              </div>
            )}

            <button
              type="submit"
              disabled={loading}
              className="w-full h-11 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-sm font-semibold transition-colors flex items-center justify-center gap-2"
            >
              {loading ? (
                <><div className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" /> Envoi en cours...</>
              ) : 'Envoyer le lien'}
            </button>
          </form>
        </div>

        <div className="mt-6 text-center">
          <Link href="/login" className="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 transition-colors">
            <ArrowLeft className="h-3.5 w-3.5" /> Retour à la connexion
          </Link>
        </div>
      </div>
    </div>
  )
}
