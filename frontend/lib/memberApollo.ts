import { ApolloClient, InMemoryCache, createHttpLink, from } from '@apollo/client/core'
import { setContext } from '@apollo/client/link/context'
import { onError } from '@apollo/client/link/error'
import { CombinedGraphQLErrors } from '@apollo/client/errors'
import { clearActiveProfile, getActiveProfile } from './memberProfile'

/**
 * Client Apollo de l'espace membre.
 *
 * - URL relative `/graphql` : même origine que la page, donc le cookie HttpOnly
 *   `sgd_device` est envoyé (prod : Nginx route /graphql vers l'API ;
 *   dev : réécriture Next, voir next.config.ts).
 * - En-tête `X-Member-Profile` : profil choisi sur l'écran « Qui êtes-vous ? ».
 * - Aucun jeton admin. Profil déconnecté (appareil retiré, 90 jours d'inactivité,
 *   membre désactivé) : retour à l'écran des profils avec un message.
 */
const httpLink = createHttpLink({
  uri: '/graphql',
  credentials: 'same-origin',
})

const profileLink = setContext((_, { headers }) => {
  const profile = getActiveProfile()

  return {
    headers: {
      ...headers,
      ...(profile ? { 'X-Member-Profile': profile } : {}),
    },
  }
})

/** Pages où l'absence de session est normale (pas de redirection). */
const PUBLIC_PATHS = ['/profils', '/l/', '/login']

let redirecting = false
const errorLink = onError(({ error }) => {
  if (!CombinedGraphQLErrors.is(error) || !error.errors.some((e) => e.message === 'Unauthenticated.')) return
  if (typeof window === 'undefined' || redirecting) return
  if (PUBLIC_PATHS.some((p) => window.location.pathname.startsWith(p))) return
  redirecting = true
  clearActiveProfile()
  window.location.replace('/profils?expired=1')
})

export const memberApolloClient = new ApolloClient({
  link: from([errorLink, profileLink, httpLink]),
  cache: new InMemoryCache(),
  defaultOptions: {
    watchQuery: { fetchPolicy: 'cache-and-network' },
  },
})
