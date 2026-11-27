import { useAuthStore } from '@/store/auth.store'
import { useSuperAdminStore } from '@/store/superAdmin.store'

export function useActiveDahira() {
  const { user, isSuperAdmin } = useAuthStore()
  const { activeDahira } = useSuperAdminStore()

  if (isSuperAdmin() && activeDahira) return activeDahira
  return user?.dahira ?? null
}

export function useActiveDahiraId(): string | undefined {
  return useActiveDahira()?.id
}
