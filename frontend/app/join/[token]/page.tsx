'use client'

import { useState } from 'react'
import { useParams, useRouter } from 'next/navigation'
import { useMutation, useQuery, useApolloClient } from '@apollo/client/react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Logo } from '@/components/layout/Logo'
import { useAuthStore } from '@/store/auth.store'
import { GET_INVITATION_INFO } from '@/graphql/queries/invitations'
import { REGISTER_VIA_INVITATION } from '@/graphql/mutations/invitations'

const REASON_MESSAGES: Record<string, string> = {
  not_found: "Ce lien d'inscription n'existe pas.",
  expired: 'Ce lien a expiré. Demandez un nouveau lien au responsable de la dahira.',
  used: 'Ce lien a déjà été utilisé pour activer un compte.',
  exhausted: "Ce lien n'est plus disponible.",
}

const schema = z.object({
  first_name: z.string().min(2, 'Prénom trop court'),
  last_name: z.string().min(2, 'Nom trop court'),
  email: z.string().email('Email invalide'),
  phone: z.string().optional(),
  password: z.string().min(8, 'Minimum 8 caractères'),
  confirm: z.string(),
}).refine((data) => data.password === data.confirm, {
  message: 'Les mots de passe ne correspondent pas',
  path: ['confirm'],
})
type FormData = z.infer<typeof schema>

export default function JoinPage() {
  const params = useParams<{ token: string }>()
  const token = params.token
  const router = useRouter()
  const client = useApolloClient()
  const { setAuth } = useAuthStore()
  const [serverError, setServerError] = useState('')

  const { data, loading: infoLoading } = useQuery(GET_INVITATION_INFO, {
    variables: { token },
    skip: !token,
  })
  const info = data?.invitationInfo

  const { register, handleSubmit, formState: { errors } } = useForm<FormData>({
    resolver: zodResolver(schema),
    values: info?.valid ? {
      first_name: info.prefill_first_name ?? '',
      last_name: info.prefill_last_name ?? '',
      email: '',
      phone: info.prefill_phone ?? '',
      password: '',
      confirm: '',
    } : undefined,
  })

  const [registerViaInvitation, { loading: submitting }] = useMutation(REGISTER_VIA_INVITATION, {
    onCompleted: (res: any) => {
      setAuth(res.registerViaInvitation.token, res.registerViaInvitation.user)
      client.cache.reset()
      setTimeout(() => router.push('/dashboard'), 100)
    },
    onError: (err: any) => {
      setServerError(err.graphQLErrors?.[0]?.message ?? err.message ?? "Erreur lors de l'inscription.")
    },
  })

  const onSubmit = (form: FormData) => {
    setServerError('')
    registerViaInvitation({
      variables: {
        token,
        input: {
          first_name: form.first_name,
          last_name: form.last_name,
          email: form.email,
          phone: form.phone || undefined,
          password: form.password,
        },
      },
    })
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-emerald-50 to-gray-100 px-4 py-10">
      <div className="w-full max-w-md">
        <div className="mb-8 text-center">
          <div className="mx-auto mb-4 flex justify-center">
            <Logo size={72} className="shadow-lg" />
          </div>
          <h1 className="text-2xl font-bold text-gray-900">
            {info?.dahira_name ? `Rejoindre ${info.dahira_name}` : 'Inscription'}
          </h1>
          <p className="mt-1 text-sm text-gray-500">Créez votre compte membre</p>
        </div>

        <div className="rounded-2xl border border-gray-200 bg-white p-8 shadow-sm">
          {infoLoading ? (
            <div className="flex justify-center py-8">
              <div className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" />
            </div>
          ) : !info?.valid ? (
            <div className="text-center py-4">
              <p className="text-sm font-medium text-red-600">
                {REASON_MESSAGES[info?.reason ?? 'not_found'] ?? "Ce lien d'inscription n'est plus valide."}
              </p>
            </div>
          ) : (
            <form onSubmit={handleSubmit(onSubmit)} className="space-y-4 text-black">
              <div className="grid grid-cols-2 gap-3">
                <Input label="Prénom" error={errors.first_name?.message} {...register('first_name')} />
                <Input label="Nom" error={errors.last_name?.message} {...register('last_name')} />
              </div>
              <Input label="Adresse email" type="email" placeholder="vous@example.com" error={errors.email?.message} {...register('email')} />
              <Input label="Téléphone" type="tel" placeholder="+221 77 000 00 00" error={errors.phone?.message} {...register('phone')} />
              <Input label="Mot de passe" type="password" placeholder="••••••••" error={errors.password?.message} {...register('password')} />
              <Input label="Confirmer le mot de passe" type="password" placeholder="••••••••" error={errors.confirm?.message} {...register('confirm')} />

              {serverError && (
                <div className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 border border-red-200">
                  {serverError}
                </div>
              )}

              <Button type="submit" size="lg" loading={submitting} className="w-full">
                Créer mon compte
              </Button>
            </form>
          )}
        </div>
      </div>
    </div>
  )
}
