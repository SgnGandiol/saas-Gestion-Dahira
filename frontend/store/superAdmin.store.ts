import { create } from 'zustand'

interface ActiveDahira {
  id: string
  name: string
  city?: string
  slug?: string
  country?: string
  phone?: string
  email?: string
  is_active?: boolean
  tour_day?: number | null
  default_tour_time?: string | null
  reminders_24h_enabled?: boolean
  reminders_2h_enabled?: boolean
}

interface SuperAdminState {
  activeDahira: ActiveDahira | null
  setActiveDahira: (dahira: ActiveDahira | null) => void
  clearActiveDahira: () => void
}

export const useSuperAdminStore = create<SuperAdminState>((set) => ({
  activeDahira: null,
  setActiveDahira: (dahira) => set({ activeDahira: dahira }),
  clearActiveDahira: () => set({ activeDahira: null }),
}))
