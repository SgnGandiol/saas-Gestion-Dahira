'use client'

import { useQuery } from '@apollo/client/react'
import { Users, Home, RotateCcw, DollarSign, TrendingUp, Calendar, TrendingDown, Wallet, Building2, Globe, Eye } from 'lucide-react'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useAuthStore } from '@/store/auth.store'
import { useSuperAdminStore } from '@/store/superAdmin.store'
import { GET_ME, GET_DASHBOARD_STATS } from '@/graphql/queries/dashboard'
import { GET_DAHIRAS } from '@/graphql/queries/dahiras'
import { formatDate } from '@/lib/utils'
import { useActiveDahira, useActiveDahiraId } from '@/hooks/useActiveDahira'
import { Dahira } from '@/types'

interface DashboardStats {
  active_members_count: number
  houses_count: number
  monthly_contributions: number
  monthly_expenses: number
  balance: number
  next_rotation: {
    id: string
    scheduled_date: string
    status: string
    house: { id: string; label?: string; address: string }
  } | null
}

export default function DashboardPage() {
  const { user: storeUser, isSuperAdmin } = useAuthStore()
  const { setActiveDahira } = useSuperAdminStore()
  const activeDahiraCtx = useActiveDahira()
  const dahiraId = activeDahiraCtx?.id

  const { data: meData } = useQuery(GET_ME)
  const { data: statsData, loading: statsLoading } = useQuery<{ dashboardStats: DashboardStats }>(
    GET_DASHBOARD_STATS,
    { variables: { dahira_id: dahiraId }, skip: !dahiraId }
  )
  const { data: dahirasData, loading: dahirasLoading } = useQuery(GET_DAHIRAS, {
    skip: !isSuperAdmin(),
  })

  const me    = meData?.me ?? storeUser
  const stats = statsData?.dashboardStats

  // Global super admin view (no dahira selected)
  if (isSuperAdmin() && !dahiraId) {
    const dahiras: Dahira[] = dahirasData?.dahiras ?? []
    const active   = dahiras.filter((d) => d.is_active).length
    const inactive = dahiras.length - active

    return (
      <div className="space-y-8">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Tableau de bord global</h1>
          <p className="mt-1 text-sm text-gray-500">Vue agrégée de toutes les dahiras · {formatDate(new Date().toISOString())}</p>
        </div>

        {/* KPIs globaux */}
        <div className="grid grid-cols-1 gap-5 sm:grid-cols-3">
          {[
            { label: 'Dahiras enregistrées', value: dahirasLoading ? '...' : String(dahiras.length), icon: Building2, color: 'text-emerald-600', bg: 'bg-emerald-50' },
            { label: 'Dahiras actives',       value: dahirasLoading ? '...' : String(active),         icon: Globe,      color: 'text-blue-600',    bg: 'bg-blue-50'    },
            { label: 'Dahiras inactives',     value: dahirasLoading ? '...' : String(inactive),       icon: Globe,      color: 'text-gray-500',    bg: 'bg-gray-100'   },
          ].map(({ label, value, icon: Icon, color, bg }) => (
            <Card key={label}>
              <CardContent className="pt-6">
                <div className="flex items-center justify-between">
                  <div>
                    <p className="text-sm font-medium text-gray-500">{label}</p>
                    <p className="mt-1 text-3xl font-bold text-gray-900">{value}</p>
                  </div>
                  <div className={`rounded-xl p-3 ${bg}`}>
                    <Icon className={`h-6 w-6 ${color}`} />
                  </div>
                </div>
              </CardContent>
            </Card>
          ))}
        </div>

        {/* Liste des dahiras */}
        <div>
          <h2 className="text-base font-semibold text-gray-900 mb-4">Toutes les dahiras</h2>
          {dahirasLoading ? (
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {[1,2,3].map((i) => (
                <div key={i} className="h-28 rounded-2xl bg-gray-100 animate-pulse" />
              ))}
            </div>
          ) : (
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {dahiras.map((d) => (
                <div key={d.id} className="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm flex flex-col gap-3">
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="font-semibold text-gray-900 truncate">{d.name}</p>
                      <p className="text-xs text-gray-500">{[d.city, d.country].filter(Boolean).join(' · ')}</p>
                    </div>
                    <span className={`shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium ${
                      d.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500'
                    }`}>
                      {d.is_active ? 'Active' : 'Inactive'}
                    </span>
                  </div>
                  <button
                    onClick={() => setActiveDahira({
                      id: d.id, name: d.name, city: d.city, slug: d.slug,
                      country: d.country, phone: d.phone, email: d.email,
                      is_active: d.is_active, tour_day: d.tour_day,
                      default_tour_time: d.default_tour_time,
                      reminders_24h_enabled: d.reminders_24h_enabled,
                      reminders_2h_enabled: d.reminders_2h_enabled,
                    })}
                    className="flex items-center justify-center gap-2 h-9 w-full rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition-colors"
                  >
                    <Eye className="h-3.5 w-3.5" />
                    Visualiser
                  </button>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    )
  }

  function formatAmount(n: number) {
    return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'XOF', maximumFractionDigits: 0 }).format(n)
  }

  const kpis = [
    {
      label: 'Membres actifs',
      value: statsLoading ? '...' : String(stats?.active_members_count ?? '—'),
      icon:  Users,
      color: 'text-emerald-600',
      bg:    'bg-emerald-50',
    },
    {
      label: 'Maisons',
      value: statsLoading ? '...' : String(stats?.houses_count ?? '—'),
      icon:  Home,
      color: 'text-blue-600',
      bg:    'bg-blue-50',
    },
    {
      label: 'Cotisations (mois)',
      value: statsLoading ? '...' : (stats ? formatAmount(stats.monthly_contributions) : '—'),
      icon:  TrendingUp,
      color: 'text-amber-600',
      bg:    'bg-amber-50',
    },
    {
      label: 'Solde de caisse',
      value: statsLoading ? '...' : (stats ? formatAmount(stats.balance) : '—'),
      icon:  Wallet,
      color: stats?.balance != null && stats.balance < 0 ? 'text-red-600' : 'text-purple-600',
      bg:    stats?.balance != null && stats.balance < 0 ? 'bg-red-50' : 'bg-purple-50',
    },
  ]

  return (
    <div className="space-y-8">
      {/* En-tête */}
      <div>
        <h1 className="text-2xl font-bold text-gray-900">
          Assalamu Alaikum, {me?.name?.split(' ')[0]} 👋
        </h1>
        <p className="mt-1 text-sm text-gray-500">
          {activeDahiraCtx ? `${activeDahiraCtx.name}${activeDahiraCtx.city ? ` · ${activeDahiraCtx.city}` : ''} · ` : ''}{formatDate(new Date().toISOString())}
        </p>
      </div>

      {/* KPI Cards */}
      <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
        {kpis.map(({ label, value, icon: Icon, color, bg }) => (
          <Card key={label}>
            <CardContent className="pt-6">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-sm font-medium text-gray-500">{label}</p>
                  <p className={`mt-1 font-bold text-gray-900 ${value.length > 8 ? 'text-xl' : 'text-3xl'}`}>
                    {value}
                  </p>
                </div>
                <div className={`rounded-xl p-3 ${bg}`}>
                  <Icon className={`h-6 w-6 ${color}`} />
                </div>
              </div>
            </CardContent>
          </Card>
        ))}
      </div>

      {/* Section infos */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {/* Prochain tour */}
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <Calendar className="h-5 w-5 text-emerald-600" />
              Prochain tour
            </CardTitle>
          </CardHeader>
          <CardContent>
            {statsLoading ? (
              <div className="h-4 w-32 animate-pulse rounded bg-gray-200" />
            ) : stats?.next_rotation ? (
              <div className="flex items-center justify-between">
                <div>
                  <p className="font-semibold text-gray-900">
                    {stats.next_rotation.house?.label || stats.next_rotation.house?.address}
                  </p>
                  <p className="text-sm text-gray-500">
                    {stats.next_rotation.house?.address}
                  </p>
                </div>
                <div className="text-right">
                  <p className="text-sm font-medium text-emerald-600">
                    {formatDate(stats.next_rotation.scheduled_date)}
                  </p>
                  <span className={`text-xs px-2 py-0.5 rounded-full ${
                    stats.next_rotation.status === 'confirmed'
                      ? 'bg-emerald-100 text-emerald-700'
                      : 'bg-blue-100 text-blue-700'
                  }`}>
                    {stats.next_rotation.status === 'confirmed' ? 'Confirmé' : 'Planifié'}
                  </span>
                </div>
              </div>
            ) : (
              <p className="text-sm text-gray-500">
                Aucun tour planifié. Utilisez le module <strong>Rotations</strong> pour en créer un.
              </p>
            )}
          </CardContent>
        </Card>

        {/* Finance résumé */}
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <DollarSign className="h-5 w-5 text-emerald-600" />
              Finance du mois
            </CardTitle>
          </CardHeader>
          <CardContent>
            {statsLoading ? (
              <div className="space-y-2">
                <div className="h-4 w-full animate-pulse rounded bg-gray-200" />
                <div className="h-4 w-3/4 animate-pulse rounded bg-gray-200" />
              </div>
            ) : stats ? (
              <div className="space-y-3">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2 text-sm text-gray-600">
                    <TrendingUp className="h-4 w-4 text-emerald-500" />
                    Cotisations
                  </div>
                  <span className="font-semibold text-emerald-600">
                    {formatAmount(stats.monthly_contributions)}
                  </span>
                </div>
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2 text-sm text-gray-600">
                    <TrendingDown className="h-4 w-4 text-red-400" />
                    Dépenses
                  </div>
                  <span className="font-semibold text-red-600">
                    {formatAmount(stats.monthly_expenses)}
                  </span>
                </div>
                <div className="border-t border-gray-100 pt-2 flex items-center justify-between">
                  <span className="text-sm font-medium text-gray-700">Solde</span>
                  <span className={`font-bold ${stats.balance >= 0 ? 'text-emerald-600' : 'text-red-600'}`}>
                    {formatAmount(stats.balance)}
                  </span>
                </div>
              </div>
            ) : (
              <p className="text-sm text-gray-500">
                Accédez au module <strong>Finance</strong> pour enregistrer des cotisations.
              </p>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
