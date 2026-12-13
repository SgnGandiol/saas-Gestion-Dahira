import { ApolloClient, InMemoryCache, createHttpLink, from } from '@apollo/client/core'
import { setContext } from '@apollo/client/link/context'
import { getActiveProfile } from './memberProfile'

/**
 * Client Apollo de l'espace membre.
 *
 * - URL relative `/graphql` : même origine que la page, donc le cookie HttpOnly
 *   `sgd_device` est envoyé (prod : Nginx route /graphql vers l'API ;
 *   dev : réécriture Next, voir next.config.ts).
 * - En-tête `X-Member-Profile` : profil choisi sur l'écran « Qui êtes-vous ? ».
 * - Aucun jeton admin ni redirection vers /login (contrairement à lib/apollo.ts).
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

export const memberApolloClient = new ApolloClient({
  link: from([profileLink, httpLink]),
  cache: new InMemoryCache(),
  defaultOptions: {
    watchQuery: { fetchPolicy: 'cache-and-network' },
  },
})
