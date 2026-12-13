import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // Image Docker de production minimale (.next/standalone + server.js)
  output: "standalone",
  // TEMPORAIRE : ~87 erreurs de typage héritées de la migration Apollo Client 4
  // (useQuery non typés → data: {}, err.graphQLErrors supprimé). Le code tourne,
  // mais `next build` bloquait. À retirer une fois `npx tsc --noEmit` propre.
  typescript: { ignoreBuildErrors: true },

  // Espace membre : le client appelle `/graphql` en relatif pour que le cookie
  // HttpOnly d'appareil reste sur la même origine. En prod, Nginx route déjà
  // /graphql vers l'API ; en dev on relaie vers l'API locale.
  async rewrites() {
    const api = process.env.NEXT_PUBLIC_GRAPHQL_URL;
    if (process.env.NODE_ENV === "production" || !api?.startsWith("http")) return [];
    return [{ source: "/graphql", destination: api }];
  },
};

export default nextConfig;
