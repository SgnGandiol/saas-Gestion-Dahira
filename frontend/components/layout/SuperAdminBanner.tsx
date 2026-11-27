'use client'

import { Eye, X } from 'lucide-react'
import { useAuthStore } from '@/store/auth.store'
import { useSuperAdminStore } from '@/store/superAdmin.store'

export function SuperAdminBanner() {
  const { isSuperAdmin } = useAuthStore()
  const { activeDahira, clearActiveDahira } = useSuperAdminStore()

  if (!isSuperAdmin() || !activeDahira) return null

  return (
    <div className="flex items-center gap-3 border-b border-amber-200 bg-amber-50 px-4 py-2 shrink-0">
      <Eye className="h-3.5 w-3.5 text-amber-600 shrink-0" />
      <span className="flex-1 text-xs font-medium text-amber-800">
        Visualisation en tant que :{' '}
        <span className="font-bold">{activeDahira.name}</span>
        {activeDahira.city && <span className="font-normal"> · {activeDahira.city}</span>}
      </span>
      <button
        onClick={clearActiveDahira}
        className="flex items-center gap-1 text-xs font-semibold text-amber-700 hover:text-amber-900 hover:bg-amber-100 rounded-lg px-2 py-1 transition-colors"
      >
        <X className="h-3 w-3" />
        Quitter
      </button>
    </div>
  )
}
