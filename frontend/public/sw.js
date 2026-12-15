/* Doctor-Patient Platform service worker.
   Mehfooz basic setting: sirf apni site ki static files cache hoti
   hain, API jawab kabhi cache nahi hota taake purana data na dikhe. */
const CACHE = 'doctor-patient-v1'
const PRECACHE = ['/', '/logo.svg', '/manifest.webmanifest']

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()),
  )
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
      .then(() => self.clients.claim()),
  )
})

self.addEventListener('fetch', (event) => {
  const { request } = event
  if (request.method !== 'GET') return
  const url = new URL(request.url)
  if (url.origin !== self.location.origin) return
  // API aur payment screenshot kabhi cache nahi.
  if (url.pathname.startsWith('/api/')) return

  if (request.mode === 'navigate') {
    // Page pehle network se, offline ho to cache wala home.
    event.respondWith(
      fetch(request).catch(() => caches.match('/')),
    )
    return
  }

  event.respondWith(
    caches.match(request).then((cached) => {
      const network = fetch(request).then((response) => {
        if (response.ok) {
          const copy = response.clone()
          caches.open(CACHE).then((cache) => cache.put(request, copy))
        }
        return response
      }).catch(() => cached)
      return cached || network
    }),
  )
})
