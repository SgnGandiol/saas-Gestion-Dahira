'use client'

import Link from 'next/link'
import { usePathname } from 'next/navigation'
import {
  Users,
  Home,
  RotateCcw,
  DollarSign,
  ClipboardList,
  Settings,
  LogOut,
  LayoutDashboard,
  Building2,
  X,
  Tag,
  MessageCircle,
  CalendarDays,
} from 'lucide-react'
import { cn } from '@/lib/utils'
import { useAuthStore } from '@/store/auth.store'
import { apolloClient } from '@/lib/apollo'
import { useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import { UserRound } from 'lucide-react'
import { MY_LINKED_MEMBER, switchToMemberSpace } from '@/graphql/memberAccess'
import { setActiveProfile } from '@/lib/memberProfile'
import { LOGOUT_MUTATION } from '@/graphql/mutations/auth'
import { Logo } from '@/components/layout/Logo'
import { DahiraSelector } from '@/components/layout/DahiraSelector'
import { useSuperAdminStore } from '@/store/superAdmin.store'

const navItems = [
  { href: '/dashboard',             label: 'Tableau de bord', icon: LayoutDashboard },
  { href: '/dashboard/members',     label: 'Membres',         icon: Users },
  { href: '/dashboard/categories',  label: 'Catégories',      icon: Tag },
  { href: '/dashboard/maisons',     label: 'Maisons',         icon: Home },
  { href: '/dashboard/rotations',   label: 'Tours',           icon: RotateCcw },
  { href: '/dashboard/agenda',      label: 'Agenda',          icon: CalendarDays },
  { href: '/dashboard/finance',     label: 'Finance',         icon: DollarSign },
  { href: '/dashboard/assignments', label: 'Tâches',          icon: ClipboardList },
  { href: '/dashboard/notifications', label: 'Notifications', icon: MessageCircle },
  { href: '/dashboard/settings',    label: 'Paramètres',      icon: Settings },
]

interface SidebarProps {
  onClose?: () => void
}

export function Sidebar({ onClose }: SidebarProps) {
  const pathname = usePathname()
  const { user, clearAuth } = useAuthStore()
  const { activeDahira } = useSuperAdminStore()
  const isSuperAdmin = user?.roles?.includes('super_admin') === true
  const [logoutMutation] = useMutation(LOGOUT_MUTATION)
  const { data: linked } = useQuery<{ me: { id: string; member: { id: string } | null } | null }>(MY_LINKED_MEMBER)
  const [switching, setSwitching] = useState(false)
  const [switchError, setSwitchError] = useState<string | null>(null)

  // Bascule vers l'espace membre du responsable connecté (aucun lien nécessaire)
  const handleMemberSpace = async () => {
    const token = useAuthStore.getState().token
    if (!token) return
    setSwitching(true)
    setSwitchError(null)
    try {
      setActiveProfile(await switchToMemberSpace(token))
      window.location.href = '/espace'
    } catch (e) {
      setSwitchError((e as Error).message)
      setSwitching(false)
    }
  }

  const handleLogout = async () => {
    try {
      await logoutMutation()
    } catch {
      // Session déjà expirée côté serveur
    }
    clearAuth()
    await apolloClient.clearStore()
    window.location.href = '/login'
  }

  return (
    <aside className="flex h-full w-64 flex-col border-r border-gray-200 bg-white">
      {/* Logo */}
      <div className="flex items-center gap-3 px-6 py-5 border-b border-gray-100">
        <Logo size={36} className="shrink-0" />
        <div className="flex-1 min-w-0">
          {isSuperAdmin ? (
            <>
              <p className="text-xs font-bold text-emerald-700 uppercase tracking-wide">Super Admin</p>
              {activeDahira && (
                <p className="text-xs text-gray-500 truncate">{activeDahira.name}</p>
              )}
            </>
          ) : (
            <>
              <p className="text-sm font-semibold text-gray-900 truncate">
                {user?.dahira?.name ?? 'Mon Dahira'}
              </p>
              <p className="text-xs text-gray-500">{user?.dahira?.city ?? ''}</p>
            </>
          )}
        </div>
        {onClose && (
          <button
            onClick={onClose}
            className="ml-1 rounded-lg p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600"
            aria-label="Fermer le menu"
          >
            <X className="h-5 w-5" />
          </button>
        )}
      </div>

      {/* Sélecteur dahira (super admin uniquement) */}
      {isSuperAdmin && (
        <div className="border-b border-gray-100 pt-3">
          <DahiraSelector />
        </div>
      )}

      {/* Navigation */}
      <nav className="flex-1 overflow-y-auto px-3 py-4 space-y-0.5">
        {isSuperAdmin && (
          <Link
            href="/dashboard/dahiras"
            onClick={onClose}
            className={cn(
              'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors',
              pathname.startsWith('/dashboard/dahiras')
                ? 'bg-emerald-50 text-emerald-700'
                : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900'
            )}
          >
            <Building2 className={cn('h-4 w-4', pathname.startsWith('/dashboard/dahiras') ? 'text-emerald-600' : 'text-gray-400')} />
            Dahiras
          </Link>
        )}
        {navItems.map(({ href, label, icon: Icon }) => {
          const active = pathname === href || pathname.startsWith(href + '/')
          return (
            <Link
              key={href}
              href={href}
              onClick={onClose}
              className={cn(
                'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors',
                active
                  ? 'bg-emerald-50 text-emerald-700'
                  : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900'
              )}
            >
              <Icon className={cn('h-4 w-4', active ? 'text-emerald-600' : 'text-gray-400')} />
              {label}
            </Link>
          )
        })}
      </nav>

      {/* User footer */}
      <div className="border-t border-gray-100 px-3 py-4">
        <div className="flex items-center gap-3 px-3 py-2 mb-1">
          <div className="flex h-8 w-8 items-center justify-center rounded-full bg-emerald-100 shrink-0">
            <span className="text-emerald-700 text-xs font-semibold">
              {user?.name?.charAt(0).toUpperCase()}
            </span>
          </div>
          <div className="flex-1 min-w-0">
            <p className="text-sm font-medium text-gray-900 truncate">{user?.name}</p>
            <p className="text-xs text-gray-500 truncate">{user?.roles?.[0]}</p>
          </div>
        </div>
        {linked?.me?.member && (
          <>
            <button onClick={handleMemberSpace} disabled={switching}
              className="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-emerald-700 hover:bg-emerald-50 transition-colors disabled:opacity-50">
              <UserRound className="h-4 w-4" />
              {switching ? 'Ouverture…' : 'Mon espace membre'}
            </button>
            {switchError && <p className="px-3 pb-1 text-xs text-red-600">{switchError}</p>}
          </>
        )}
        <button
          onClick={handleLogout}
          className="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-gray-600 hover:bg-red-50 hover:text-red-600 transition-colors"
        >
          <LogOut className="h-4 w-4" />
          Déconnexion
        </button>
      </div>
    </aside>
  )
}
