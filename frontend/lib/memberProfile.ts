/**
 * Profil membre actif sur cet appareil.
 *
 * Ce n'est pas un secret : le serveur vérifie que ce profil est bien rattaché
 * au cookie HttpOnly de l'appareil. On ne stocke ici que l'id du membre choisi.
 */
const KEY = 'sgd_member_profile'

export function getActiveProfile(): string | null {
  if (typeof window === 'undefined') return null
  return localStorage.getItem(KEY)
}

export function setActiveProfile(memberId: string): void {
  localStorage.setItem(KEY, memberId)
}

export function clearActiveProfile(): void {
  localStorage.removeItem(KEY)
}

export function isUnauthenticated(error: unknown): boolean {
  return String((error as { message?: string } | null)?.message ?? '').includes('Unauthenticated')
}
