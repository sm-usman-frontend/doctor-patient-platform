import { useTranslation } from 'react-i18next'

/**
 * Doctor ki aaj ki live availability ka badge.
 * live_status null/unknown ho to koi badge nahi — jhooti
 * availability kabhi nahi dikhani.
 */
export function LiveBadge({ liveStatus, className = '' }) {
  const { t } = useTranslation()
  if (liveStatus === 'available') {
    return (
      <span className={`badge live-badge live-badge-available ${className}`}>
        <span className="live-dot" aria-hidden="true" /> {t('liveAvailable')}
      </span>
    )
  }
  if (liveStatus === 'unavailable') {
    return (
      <span className={`badge live-badge live-badge-unavailable ${className}`}>
        <span className="live-dot" aria-hidden="true" /> {t('liveUnavailable')}
      </span>
    )
  }
  return null
}

/**
 * Faasla sirf tab jab backend ne diya ho.
 * exact: "X km door"; city basis: takhmini faasla saaf label ke sath,
 * warna sirf "Sheher ke hisaab se" — jhoota faasla nahi.
 */
export function DistanceLabel({ doctor, className = '' }) {
  const { t } = useTranslation()
  const distance = doctor?.distance_km
  const basis = doctor?.distance_basis
  if (distance === null || distance === undefined) {
    if (basis === 'city') {
      return <span className={`distance-label ${className}`}>📍 {t('distanceByCity')}</span>
    }
    return null
  }
  const rounded = Math.round(Number(distance) * 10) / 10
  const text = basis === 'city'
    ? `${t('distanceKmApprox', { distance: rounded })} · ${t('distanceByCity')}`
    : t('distanceKm', { distance: rounded })
  return <span className={`distance-label ${className}`}>📍 {text}</span>
}
