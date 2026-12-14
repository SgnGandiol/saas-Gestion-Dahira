import { clsx, type ClassValue } from 'clsx'
import { twMerge } from 'tailwind-merge'

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs))
}

export function formatAmount(amount: number): string {
  return new Intl.NumberFormat('fr-SN', {
    style: 'currency',
    currency: 'XOF',
    minimumFractionDigits: 0,
  }).format(amount)
}

export function formatDate(date: string | null | undefined): string {
  if (!date) return '—'
  return new Intl.DateTimeFormat('fr-SN', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(new Date(date))
}

/**
 * Message lisible d'une erreur Apollo 4 : d'abord le message de validation du serveur
 * (ex. « Cette maison a 3 tour(s)… »), sinon le message GraphQL, sinon le message brut.
 */
export function apolloErrorMessage(error: unknown): string {
  const errors = (error as { errors?: { message: string; extensions?: { validation?: Record<string, string[]> } }[] })?.errors
  const first = errors?.[0]
  const validation = first?.extensions?.validation
  if (validation) {
    const msg = Object.values(validation)[0]?.[0]
    if (msg) return msg
  }
  return first?.message ?? (error as Error)?.message ?? 'Erreur inconnue'
}
