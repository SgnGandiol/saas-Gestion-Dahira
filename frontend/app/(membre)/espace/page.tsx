'use client'

import { useEffect, useState } from 'react'
import { useRouter } from 'next/navigation'
import { useQuery } from '@apollo/client/react'
import { Bus, CalendarDays, CheckCircle2, ChevronRight, Home, Pencil, ShieldCheck, Users, Wallet } from 'lucide-react'
import { MemberAvatar } from '@/components/membre/MemberAvatar'
import { MemberAgenda } from '@/components/membre/MemberAgenda'
import { MemberZiar } from '@/components/membre/MemberZiar'
import { MemberDevices } from '@/components/membre/MemberDevices'
import {
  MEMBER_SPACE,
  type MemberContributionSummary,
  type MemberSelf,
  type MemberTour,
  type MemberTransport,
} from '@/graphql/memberSpace'
import { clearActiveProfile, getActiveProfile, isUnauthenticated } from '@/lib/memberProfile'
import { useAuthStore } from '@/store/auth.store'

const TASK_LABELS: Record<string, string> = {
  lecture_khassaides: 'Lecture des khassaides',
  accueil: 'Accueil',
  the_cafe: 'Thé / café',
  sonorisation: 'Sonorisation',
  nettoyage: 'Nettoyage',
  caisse: 'Caisse',
  communication: 'Communication',
}

const STATUS_LABELS: Record<string, { label: string; cls: string }> = {
  planned:      { label: 'Prévu',      cls: 'bg-gray-100 text-gray-600' },
  confirmed:    { label: 'Confirmé',   cls: 'bg-emerald-50 text-emerald-700' },
  ongoing:      { label: 'En cours',   cls: 'bg-blue-50 text-blue-700' },
  completed:    { label: 'Terminé',    cls: 'bg-gray-100 text-gray-500' },
  cancelled:    { label: 'Annulé',     cls: 'bg-red-50 text-red-600' },
  rescheduled:  { label: 'Reporté',    cls: 'bg-amber-50 text-amber-700' },
  headquarters: { label: 'Au siège',   cls: 'bg-violet-50 text-violet-700' },
}

const PAYMENT_LABELS = {
  paid:    { label: 'Payé',       cls: 'text-emerald-700' },
  partial: { label: 'Partiel',    cls: 'text-amber-600' },
  pending: { label: 'En attente', cls: 'text-gray-400' },
} as const

const fcfa = (n: number) => `${n.toLocaleString('fr-SN')} F`

function formatDay(date: string) {
  return new Date(`${date}T00:00:00`).toLocaleDateString('fr-SN', { weekday: 'long', day: 'numeric', month: 'long' })
}

interface SpaceData {
  memberMe: MemberSelf
  myTours: MemberTour[]
  myContributions: MemberContributionSummary
  myTransports: MemberTransport[]
}

export default function MemberSpacePage() {
  const router = useRouter()
  const [upcoming, setUpcoming] = useState(true)
  const [profile] = useState(() => getActiveProfile())

  const { data, previousData, loading, error } = useQuery<SpaceData>(MEMBER_SPACE, {
    variables: { upcoming },
    skip: !profile,
  })
  const space = data ?? previousData

  // Pas de profil choisi, ou profil retiré/révoqué : retour au sélecteur
  const lost = !profile || isUnauthenticated(error)
  useEffect(() => {
    if (!lost) return
    clearActiveProfile()
    router.replace('/profils')
  }, [lost, router])

  if (lost || (loading && !space)) {
    return (
      <div className="flex min-h-[60vh] items-center justify-center">
        <span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" />
      </div>
    )
  }

  if (error && !space) {
    return <p className="mt-10 text-center text-sm text-red-600">Connexion impossible : {error.message}</p>
  }
  if (!space) return null

  const { memberMe: me, myTours: tours, myContributions: contrib } = space

  // Espace administrateur : direct si la session du bureau ouverte ici est la sienne, sinon mot de passe
  const openAdmin = () => {
    const { token, user } = useAuthStore.getState()
    if (token && user?.id != null && String(user.id) === String(me.staff_user_id)) router.push('/dashboard')
    else router.push('/login?redirect=%2Fdashboard')
  }
  const transports = space.myTransports ?? []

  return (
    <div className="space-y-5">
      {/* En-tête */}
      <header className="flex items-center gap-4 pt-2">
        <button onClick={() => router.push('/profil')} aria-label="Mon profil" className="relative shrink-0 rounded-2xl">
          <MemberAvatar firstName={me.first_name} lastName={me.last_name} photoUrl={me.photo_url} size="lg" />
          <span className="absolute -bottom-1 -right-1 flex h-6 w-6 items-center justify-center rounded-full border-2 border-white bg-emerald-600 text-white">
            <Pencil className="h-3 w-3" />
          </span>
        </button>
        <div className="min-w-0 flex-1">
          <p className="text-xs font-medium text-gray-500">{me.dahira.name}</p>
          <h1 className="truncate text-xl font-bold text-gray-900">{me.full_name}</h1>
          {me.category && (
            <span className="mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold text-white" style={{ backgroundColor: me.category.color }}>
              {me.category.label}
            </span>
          )}
        </div>
        {me.staff_user_id && (
          <button onClick={openAdmin}
            className="flex shrink-0 flex-col items-center gap-0.5 rounded-xl px-2 py-1.5 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-50">
            <ShieldCheck className="h-5 w-5" />
            Admin
          </button>
        )}
        <button
          onClick={() => router.push('/profils')}
          className="flex shrink-0 flex-col items-center gap-0.5 rounded-xl px-2 py-1.5 text-[11px] font-semibold text-gray-500 hover:bg-gray-100">
          <Users className="h-5 w-5" />
          Changer
        </button>
      </header>

      {me.profile_completion < 100 && (
        <button onClick={() => router.push('/profil')}
          className="flex w-full items-center gap-3 rounded-3xl border border-amber-100 bg-amber-50 p-4 text-left">
          <span className="relative flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-white text-sm font-bold text-amber-700"
            style={{ background: `conic-gradient(#d97706 ${me.profile_completion * 3.6}deg, #fde68a 0deg)` }}>
            <span className="flex h-9 w-9 items-center justify-center rounded-full bg-white">{me.profile_completion}%</span>
          </span>
          <span className="min-w-0 flex-1">
            <span className="block text-sm font-bold text-amber-900">Complétez votre profil</span>
            <span className="block text-xs text-amber-800">
              {me.profile_missing.includes('photo_url') ? 'Ajoutez votre photo' : 'Quelques informations manquent'} pour votre carte de membre.
            </span>
          </span>
          <ChevronRight className="h-5 w-5 shrink-0 text-amber-700" />
        </button>
      )}


      {/* Tours */}
      <section className="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
        <div className="mb-3 flex items-center justify-between">
          <h2 className="flex items-center gap-2 text-base font-bold text-gray-900">
            <CalendarDays className="h-5 w-5 text-emerald-600" /> Mes tours
          </h2>
          <div className="flex rounded-xl bg-gray-100 p-0.5 text-xs font-semibold">
            {[true, false].map((u) => (
              <button
                key={String(u)}
                onClick={() => setUpcoming(u)}
                className={`rounded-lg px-3 py-1.5 transition-colors ${upcoming === u ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'}`}>
                {u ? 'À venir' : 'Passés'}
              </button>
            ))}
          </div>
        </div>

        {tours.length === 0 ? (
          <p className="py-6 text-center text-sm text-gray-400">
            {upcoming ? 'Aucun tour prévu pour vous pour le moment.' : 'Aucun tour passé.'}
          </p>
        ) : (
          <ul className="space-y-2.5">
            {tours.map((t) => {
              const status = STATUS_LABELS[t.status] ?? STATUS_LABELS.planned
              return (
                <li key={t.id} className={`rounded-2xl border p-3.5 ${t.is_my_house ? 'border-emerald-200 bg-emerald-50/60' : 'border-gray-100'}`}>
                  <div className="flex items-start justify-between gap-2">
                    <p className="text-sm font-bold capitalize text-gray-900">{formatDay(t.scheduled_date)}</p>
                    <span className={`shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ${status.cls}`}>{status.label}</span>
                  </div>
                  {t.house && (
                    <p className="mt-1 flex items-center gap-1.5 text-sm text-gray-600">
                      <Home className="h-3.5 w-3.5 shrink-0 text-gray-400" />
                      <span className="truncate">{t.house.label ?? t.house.address}{t.house.neighborhood ? ` · ${t.house.neighborhood}` : ''}</span>
                    </p>
                  )}
                  <div className="mt-2 flex flex-wrap gap-1.5">
                    {t.is_my_house && <span className="rounded-full bg-emerald-600 px-2 py-0.5 text-[11px] font-semibold text-white">Chez vous</span>}
                    {t.is_responsible && <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800">Responsable</span>}
                    {t.my_tasks.map((task) => (
                      <span key={task} className="rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">
                        {TASK_LABELS[task] ?? task}
                      </span>
                    ))}
                  </div>
                </li>
              )
            })}
          </ul>
        )}
      </section>

      <MemberZiar />

      {me.is_collector && (
        <button onClick={() => router.push('/encaisser')}
          className="flex w-full items-center gap-3 rounded-3xl bg-emerald-600 p-4 text-left text-white shadow-sm active:bg-emerald-700">
          <Wallet className="h-6 w-6 shrink-0" />
          <span className="min-w-0 flex-1">
            <span className="block text-base font-bold">Encaisser</span>
            <span className="block text-xs text-emerald-100">Ziar, événements, transport · mes saisies</span>
          </span>
        </button>
      )}

      <MemberAgenda />

      {/* Cotisations */}
      <section className="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
        <h2 className="mb-3 flex items-center gap-2 text-base font-bold text-gray-900">
          <Wallet className="h-5 w-5 text-emerald-600" /> Mes cotisations {contrib.year}
        </h2>

        <div className="grid grid-cols-2 gap-2.5">
          <div className="rounded-2xl bg-emerald-50 p-3">
            <p className="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">Total versé</p>
            <p className="mt-0.5 text-lg font-bold text-emerald-900">{fcfa(contrib.total_paid)}</p>
          </div>
          <div className="rounded-2xl bg-gray-50 p-3">
            <p className="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Par semaine</p>
            <p className="mt-0.5 text-lg font-bold text-gray-900">{contrib.weekly_amount != null ? fcfa(contrib.weekly_amount) : '—'}</p>
          </div>
        </div>

        {contrib.items.length === 0 ? (
          <p className="py-5 text-center text-sm text-gray-400">Aucune cotisation enregistrée cette année.</p>
        ) : (
          <ul className="mt-3 divide-y divide-gray-50">
            {contrib.items.map((c) => (
              <li key={c.id} className="flex items-center justify-between gap-3 py-2.5">
                <div className="min-w-0">
                  <p className="truncate text-sm font-medium text-gray-900">
                    {c.type === 'transport' ? 'Transport · ' : ''}{c.event_name ?? c.period ?? 'Cotisation'}
                  </p>
                  <p className="text-xs text-gray-400">
                    {new Date(`${c.paid_at}T00:00:00`).toLocaleDateString('fr-SN', { day: 'numeric', month: 'short' })}
                    {' · '}<span className={PAYMENT_LABELS[c.status].cls}>{PAYMENT_LABELS[c.status].label}</span>
                  </p>
                </div>
                <p className="shrink-0 text-sm font-bold text-gray-900">{fcfa(c.amount)}</p>
              </li>
            ))}
          </ul>
        )}
      </section>

      {/* Transport */}
      {transports.length > 0 && (
        <section className="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
          <h2 className="mb-3 flex items-center gap-2 text-base font-bold text-gray-900">
            <Bus className="h-5 w-5 text-emerald-600" /> Mon transport
          </h2>
          <ul className="space-y-2.5">
            {transports.map((t) => {
              const done = t.travels && t.due > 0 && t.remaining === 0
              return (
                <li key={t.event_id} className="rounded-2xl bg-gray-50 p-3">
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="truncate text-sm font-semibold text-gray-900">{t.event_name}</p>
                      {t.deadline && (
                        <p className="text-xs text-gray-400">
                          {t.is_ziar ? 'Ziar le ' : 'Avant le '}
                          {new Date(`${t.deadline}T00:00:00`).toLocaleDateString('fr-SN', { day: 'numeric', month: 'long', year: 'numeric' })}
                        </p>
                      )}
                    </div>
                    {done && <CheckCircle2 className="h-5 w-5 shrink-0 text-emerald-500" />}
                  </div>
                  {!t.travels ? (
                    <p className="mt-2 text-xs text-gray-500">
                      Vous n&apos;êtes pas inscrit comme voyageur : rien à payer.
                      {t.paid > 0 && ` Déjà versé : ${fcfa(t.paid)}.`}
                    </p>
                  ) : (
                    <div className="mt-2 grid grid-cols-3 gap-2 text-center">
                      <div>
                        <p className="text-[11px] text-gray-500">À payer</p>
                        <p className="text-sm font-bold text-gray-900">{fcfa(t.due)}</p>
                      </div>
                      <div>
                        <p className="text-[11px] text-gray-500">Versé</p>
                        <p className="text-sm font-bold text-emerald-700">{fcfa(t.paid)}</p>
                      </div>
                      <div>
                        <p className="text-[11px] text-gray-500">Reste</p>
                        <p className={`text-sm font-bold ${t.remaining > 0 ? 'text-red-500' : 'text-emerald-600'}`}>{fcfa(t.remaining)}</p>
                      </div>
                    </div>
                  )}
                </li>
              )
            })}
          </ul>
          <p className="mt-2 text-[11px] text-gray-400">Vous ne voyagez pas ? Prévenez le bureau du dahira.</p>
        </section>
      )}

      {me.house && (
        <p className="text-center text-xs text-gray-400">
          Votre foyer : {me.house.label ?? me.house.address}
        </p>
      )}

      <MemberDevices />
    </div>
  )
}
