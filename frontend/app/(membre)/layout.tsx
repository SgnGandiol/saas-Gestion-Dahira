'use client'

import { ApolloProvider } from '@apollo/client/react'
import { memberApolloClient } from '@/lib/memberApollo'

/**
 * Espace membre (/l/…, /profils, /espace) : client Apollo dédié
 * (cookie d'appareil + X-Member-Profile), indépendant de la session admin.
 */
export default function MemberLayout({ children }: { children: React.ReactNode }) {
  return (
    <ApolloProvider client={memberApolloClient}>
      <div className="min-h-full bg-gray-50">
        <div className="mx-auto w-full max-w-md px-4 pb-10 pt-[max(1.25rem,env(safe-area-inset-top))]">
          {children}
        </div>
      </div>
    </ApolloProvider>
  )
}
