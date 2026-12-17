import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { getCurrentPosition, roundCoordinate } from '../utils/geolocation'

/**
 * "Near Me / Mere Nazdeek" search.
 * Click par browser se location permission mangta hai, phir user apni
 * zaroorat (maslan "dil ka doctor") aur radius (10/25/50 km ya Sab)
 * chun kar listing par lat/lng/q/radius_km ke sath jata hai.
 * Location kahin save nahi hoti — sirf URL params/state mein rehti hai.
 * Permission deny ya support na ho to saaf message aur sheher likh kar
 * aam search ka fallback milta hai, crash kabhi nahi.
 *
 * onSearch({ q, lat, lng, radius_km }) diya jaye to wohi page par
 * results update hote hain (listing), warna /doctors par navigate.
 */
export default function NearMeSearch({ variant = 'listing', initialQuery = '', onSearch = null }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  // phase: idle | locating | located | denied | unsupported | error
  const [phase, setPhase] = useState('idle')
  const [coords, setCoords] = useState(null)
  const [query, setQuery] = useState('')
  const [radius, setRadius] = useState('')

  const startLocating = async () => {
    setPhase('locating')
    try {
      const position = await getCurrentPosition()
      setCoords({
        lat: roundCoordinate(position.latitude),
        lng: roundCoordinate(position.longitude),
      })
      setPhase('located')
    } catch (error) {
      setCoords(null)
      setPhase(error.code === 'denied' ? 'denied'
        : error.code === 'unsupported' ? 'unsupported' : 'error')
    }
  }

  const toggle = () => {
    if (open) {
      setOpen(false)
      return
    }
    setOpen(true)
    setQuery(initialQuery || '')
    if (phase === 'idle' || phase === 'error') startLocating()
  }

  const goToListing = (params) => {
    if (onSearch) {
      onSearch(params)
      setOpen(false)
      return
    }
    const search = new URLSearchParams()
    if (params.q) search.set('q', params.q)
    if (params.lat !== undefined && params.lat !== null) search.set('lat', params.lat)
    if (params.lng !== undefined && params.lng !== null) search.set('lng', params.lng)
    if (params.radius_km) search.set('radius_km', params.radius_km)
    const queryString = search.toString()
    navigate(queryString ? `/doctors?${queryString}` : '/doctors')
  }

  const submitNear = (event) => {
    event.preventDefault()
    if (!coords) return
    goToListing({
      q: query.trim(), lat: coords.lat, lng: coords.lng, radius_km: radius,
    })
  }

  const submitFallback = (event) => {
    event.preventDefault()
    goToListing({ q: query.trim(), lat: null, lng: null, radius_km: '' })
  }

  const failed = phase === 'denied' || phase === 'unsupported' || phase === 'error'
  const failureMessage = phase === 'denied' ? t('nearMeDenied')
    : phase === 'unsupported' ? t('nearMeUnsupported') : t('nearMeError')

  return (
    <div className={`near-me near-me-${variant}`}>
      <button
        type="button"
        className={variant === 'hero' ? 'btn btn-accent near-me-button' : 'btn btn-teal near-me-button'}
        aria-expanded={open}
        onClick={toggle}
      >
        <span aria-hidden="true">📍</span> {t('nearMe')}
      </button>
      {open && (
        <div className="near-me-panel">
          <h2 className="near-me-title">{t('nearMeTitle')}</h2>
          <p className="near-me-text">{t('nearMeText')}</p>

          {phase === 'locating' && (
            <p className="near-me-status" role="status">{t('nearMeLocating')}</p>
          )}
          {phase === 'located' && (
            <p className="near-me-status near-me-status-ok" role="status">✓ {t('nearMeLocated')}</p>
          )}
          {failed && (
            <div className="alert alert-warning" role="alert">{failureMessage}</div>
          )}

          {!failed ? (
            <form onSubmit={submitNear}>
              <div className="row g-2 align-items-end">
                <div className="col-sm-7">
                  <label className="form-label fw-semibold" htmlFor={`near-me-q-${variant}`}>
                    {t('nearMeQueryLabel')}
                  </label>
                  <input
                    id={`near-me-q-${variant}`}
                    className="form-control"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder={t('nearMeQueryPlaceholder')}
                  />
                </div>
                <div className="col-sm-5">
                  <label className="form-label fw-semibold" htmlFor={`near-me-radius-${variant}`}>
                    {t('nearMeRadius')}
                  </label>
                  <select
                    id={`near-me-radius-${variant}`}
                    className="form-select"
                    value={radius}
                    onChange={(event) => setRadius(event.target.value)}
                  >
                    <option value="">{t('radiusAll')}</option>
                    {[10, 25, 50].map((km) => (
                      <option key={km} value={km}>{t('radiusKm', { km })}</option>
                    ))}
                  </select>
                </div>
              </div>
              <button type="submit" className="btn btn-teal mt-3" disabled={phase !== 'located'}>
                <span aria-hidden="true">📍</span> {t('nearMeSearch')}
              </button>
            </form>
          ) : (
            <form onSubmit={submitFallback}>
              <label className="form-label fw-semibold" htmlFor={`near-me-fallback-${variant}`}>
                {t('nearMeFallbackLabel')}
              </label>
              <input
                id={`near-me-fallback-${variant}`}
                className="form-control"
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                placeholder={t('nearMeFallbackPlaceholder')}
              />
              <div className="d-flex flex-wrap gap-2 mt-3">
                <button type="submit" className="btn btn-teal">{t('nearMeFallbackSearch')}</button>
                {phase !== 'unsupported' && (
                  <button type="button" className="btn btn-outline-teal" onClick={startLocating}>
                    <span aria-hidden="true">📍</span> {t('nearMe')}
                  </button>
                )}
              </div>
            </form>
          )}
        </div>
      )}
    </div>
  )
}
