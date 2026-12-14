'use client'

import { useState, useSyncExternalStore } from 'react'
import { useRouter } from 'next/navigation'
import { ApolloProvider, useMutation, useApolloClient } from '@apollo/client/react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { apolloErrorMessage } from '@/lib/utils'
import { z } from 'zod'
import Link from 'next/link'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useAuthStore } from '@/store/auth.store'
import { LOGIN_MUTATION } from '@/graphql/mutations/auth'
import { Logo } from '@/components/layout/Logo'
import { CodeForm } from '@/components/membre/CodeForm'
import { memberApolloClient } from '@/lib/memberApollo'
import { setActiveProfile } from '@/lib/memberProfile'

const schema = z.object({
  // Email ou téléphone (comptes de l'équipe créés depuis une fiche de membre)
  identifier: z.string().trim().min(6, 'Saisissez votre email ou votre téléphone'),
  password: z.string().min(6, 'Mot de passe trop court'),
})
type FormData = z.infer<typeof schema>

interface User {
  id: string
  name: string
  email: string
  roles: string[]
  dahira: {
    id: string
    name: string
    city: string
  }
}

interface LoginResponse {
  login: {
    token: string
    user: User
  }
}

const noop = () => () => {}

export default function LoginPage() {
  const router = useRouter()
  const client = useApolloClient()
  const { setAuth } = useAuthStore()
  const [serverError, setServerError] = useState('')
  const searchParams = typeof window !== 'undefined'
    ? new URLSearchParams(window.location.search)
    : null
  // Chemin interne uniquement (pas de redirection vers un autre site)
  const wanted = searchParams?.get('redirect') ?? ''
  const redirectTo = wanted.startsWith('/') && !wanted.startsWith('//') ? wanted : '/dashboard'
  // Arrivée après une session expirée (lib/apollo.ts)
  const expired = useSyncExternalStore(noop, () => window.location.search.includes('expired=1'), () => false)

  const { register, handleSubmit, formState: { errors } } = useForm<FormData>({
    resolver: zodResolver(schema),
  })

  const [login, { loading }] = useMutation<LoginResponse, { identifier: string; password: string }>(
    LOGIN_MUTATION,
    {
      onCompleted: (data) => {
        // Salva o token e usuário no store
        setAuth(data.login.token, data.login.user)
        
        // Reset Apollo cache para que o novo token seja enviado nas próximas requisições
        client.cache.reset()
        
        setTimeout(() => {
          router.push(redirectTo)
        }, 100)
      },
      onError: (err) => {
        const message = apolloErrorMessage(err) || 'Erreur de connexion'
        setServerError(message)
      },
    }
  )

  // Onglets : bureau (email + mot de passe) ou membre (code reçu du bureau)
  const [tab, setTab] = useState<'bureau' | 'membre'>('bureau')

  const onSubmit = (data: FormData) => {
    setServerError('')
    login({ variables: data })
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-emerald-50 to-gray-100 px-4">
      <div className="w-full max-w-md">
        {/* Logo */}
        <div className="mb-8 text-center">
          <div className="mx-auto mb-4 flex justify-center">
            <Logo size={72} className="shadow-lg" />
          </div>
          <h1 className="text-2xl font-bold text-gray-900">Connexion</h1>
          <p className="mt-1 text-sm text-gray-500">
            Accédez à votre espace Dahira
          </p>
        </div>

        {expired && (
          <p className="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Votre session a expiré. Reconnectez-vous pour continuer.
          </p>
        )}

        {/* Onglets */}
        <div className="mb-4 grid grid-cols-2 gap-1 rounded-2xl bg-gray-200/60 p-1" role="tablist" aria-label="Type de connexion">
          {([['bureau', 'Bureau'], ['membre', 'Membre']] as const).map(([id, label]) => (
            <button key={id} type="button" role="tab" aria-selected={tab === id} onClick={() => setTab(id)}
              className={`rounded-xl py-2.5 text-sm font-semibold transition-colors ${tab === id ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'}`}>
              {label}
            </button>
          ))}
        </div>

        {/* Membre : code de connexion */}
        {tab === 'membre' && (
          <div className="rounded-2xl border border-gray-200 bg-white p-8 shadow-sm">
            <ApolloProvider client={memberApolloClient}>
              <CodeForm onSuccess={(p) => { setActiveProfile(p.member_id); router.push('/espace') }} />
            </ApolloProvider>
            <div className="pt-4 text-center">
              <Link href="/profils" className="text-sm font-medium text-emerald-600 transition-colors hover:text-emerald-700">
                Déjà connecté sur cet appareil ? Choisir mon profil
              </Link>
            </div>
          </div>
        )}

        {/* Bureau : formulaire */}
        {tab === 'bureau' && (
        <div className="rounded-2xl border border-gray-200 bg-white p-8 shadow-sm">
          <form onSubmit={handleSubmit(onSubmit)} className="space-y-5 text-black">
            <Input
              label="Email ou téléphone"
              type="text"
              inputMode="email"
              autoComplete="username"
              placeholder="77 123 45 67 ou admin@dahira.sn"
              error={errors.identifier?.message}
              {...register('identifier')}
            />
            <Input
              label="Mot de passe"
              type="password"
              placeholder="••••••••"
              error={errors.password?.message}
              {...register('password')}
            />

            {serverError && (
              <div className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 border border-red-200">
                {serverError}
              </div>
            )}

            <Button type="submit" size="lg" loading={loading} className="w-full">
              Se connecter
            </Button>

            <div className="text-center pt-1">
              <Link href="/forgot-password" className="text-sm text-emerald-600 hover:text-emerald-700 font-medium transition-colors">
                Mot de passe oublié ?
              </Link>
            </div>
          </form>

        </div>
        )}
      </div>
    </div>
  )
}
