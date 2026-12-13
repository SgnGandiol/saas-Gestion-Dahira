// v2 : pages en réseau d'abord ; précache des pages sans authentification serveur
// (les pages /dashboard redirigent vers /login sans cookie admin : inutile de les précacher)
const CACHE_STATIC = 'sgd-static-v2'
const CACHE_PAGES  = 'sgd-pages-v2'

const PRECACHE_URLS = [
  '/accueil',
  '/profils',
  '/espace',
  '/manifest.json',
  '/icons/icon-192.png',
]

// ── Install : mise en cache initiale ──────────────────────────
self.addEventListener('install', event => {
  self.skipWaiting()
  event.waitUntil(
    caches.open(CACHE_PAGES).then(cache =>
      cache.addAll(PRECACHE_URLS).catch(() => {})
    )
  )
})

// ── Activate : supprime les anciens caches ────────────────────
self.addEventListener('activate', event => {
  const VALID = [CACHE_STATIC, CACHE_PAGES]
  event.waitUntil(
    caches.keys().then(keys =>
      Promise.all(keys.filter(k => !VALID.includes(k)).map(k => caches.delete(k)))
    ).then(() => self.clients.claim())
  )
})

// ── Fetch : stratégie par type de ressource ───────────────────
self.addEventListener('fetch', event => {
  const { request } = event
  const url = new URL(request.url)

  // Ignore les requêtes non-GET et cross-origin
  if (request.method !== 'GET') return
  if (url.origin !== self.location.origin) return

  // GraphQL / API → réseau uniquement (données temps-réel)
  if (url.pathname.startsWith('/graphql') || url.pathname.startsWith('/api/')) return

  // Assets statiques Next.js (_next/static/) → cache-first immuable
  if (url.pathname.startsWith('/_next/static/')) {
    event.respondWith(
      caches.match(request).then(cached => {
        if (cached) return cached
        return fetch(request).then(response => {
          if (response.ok) {
            const clone = response.clone()
            caches.open(CACHE_STATIC).then(c => c.put(request, clone))
          }
          return response
        })
      })
    )
    return
  }

  // Liens de connexion à usage unique : jamais en cache
  if (url.pathname.startsWith('/l/')) return

  // Pages / navigation → réseau d'abord, cache en secours (hors ligne).
  // (stale-while-revalidate servait une page périmée après un déploiement,
  //  dont les fichiers JS n'existent plus)
  event.respondWith(
    fetch(request)
      .then(response => {
        if (response.ok && !response.redirected) {
          const clone = response.clone()
          caches.open(CACHE_PAGES).then(c => c.put(request, clone))
        }
        return response
      })
      .catch(async () => {
        const cached = await caches.match(request)
        if (cached) return cached
        if (request.mode === 'navigate') {
          return (await caches.match('/accueil')) ?? Response.error()
        }
        return Response.error()
      })
  )
})
