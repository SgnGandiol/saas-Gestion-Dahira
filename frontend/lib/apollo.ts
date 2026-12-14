import { ApolloClient, InMemoryCache, createHttpLink, from } from '@apollo/client/core'
import { setContext } from '@apollo/client/link/context'
import { onError } from '@apollo/client/link/error'
import { CombinedGraphQLErrors } from '@apollo/client/errors'
import { useAuthStore } from '@/store/auth.store'

const httpLink = createHttpLink({
  uri: process.env.NEXT_PUBLIC_GRAPHQL_URL ?? 'http://localhost:8080/graphql',
})

// Injecte le token Bearer + headers multi-tenant dans chaque requête
const authLink = setContext((_, { headers }) => {
  if (typeof window === 'undefined') return { headers }

  const token    = localStorage.getItem('sgd_token')
  const tenantId = localStorage.getItem('sgd_tenant_id')

  return {
    headers: {
      ...headers,
      ...(token    ? { Authorization: `Bearer ${token}` }   : {}),
      ...(tenantId ? { 'X-Tenant-ID': tenantId }            : {}),
    },
  }
})

// Session expirée ou révoquée : on vide la session et on renvoie vers /login (une seule fois)
let redirecting = false
const errorLink = onError(({ error, operation }) => {
  if (CombinedGraphQLErrors.is(error)) {
    error.errors.forEach(({ message, path }) => console.error(`[GraphQL error] ${operation.operationName}: ${message}, Path: ${path}`))
    const unauthenticated = error.errors.some((e) => e.message === 'Unauthenticated.')
    if (unauthenticated && typeof window !== 'undefined' && !redirecting && !window.location.pathname.startsWith('/login')) {
      redirecting = true
      useAuthStore.getState().clearAuth()
      const back = encodeURIComponent(window.location.pathname + window.location.search)
      window.location.replace(`/login?expired=1&redirect=${back}`)
    }
    return
  }
  console.error(`[Network error]: ${error}`)
})

export const apolloClient = new ApolloClient({
  link: from([errorLink, authLink, httpLink]),
  cache: new InMemoryCache(),
  defaultOptions: {
    watchQuery: { fetchPolicy: 'cache-and-network' },
  },
})
