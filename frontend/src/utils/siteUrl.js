const SITE_URL = (import.meta.env.VITE_SITE_URL || '').replace(/\/$/, '')

export function siteUrl(path = '/') {
  const base = SITE_URL || (typeof window !== 'undefined' ? window.location.origin : '')
  return `${base}${path.startsWith('/') ? path : `/${path}`}`
}
