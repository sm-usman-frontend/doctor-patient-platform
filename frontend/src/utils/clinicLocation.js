/**
 * Lat/lng ki client-side jaanch: dono khali theek, dono bhare hon to
 * range check. Ghalti ho to locale key wapas, warna ''.
 */
export function locationErrorKey(latitude, longitude) {
  const lat = String(latitude ?? '').trim()
  const lng = String(longitude ?? '').trim()
  if (!lat && !lng) return ''
  if (!lat || !lng) return 'errLocationPair'
  const latNumber = Number(lat)
  const lngNumber = Number(lng)
  if (!Number.isFinite(latNumber) || latNumber < -90 || latNumber > 90) return 'errLatitude'
  if (!Number.isFinite(lngNumber) || lngNumber < -180 || lngNumber > 180) return 'errLongitude'
  return ''
}

/** Payload ke liye: khali ho to null, warna number. */
export function locationPayload(latitude, longitude) {
  const lat = String(latitude ?? '').trim()
  const lng = String(longitude ?? '').trim()
  if (!lat || !lng) return { latitude: null, longitude: null }
  return { latitude: Number(lat), longitude: Number(lng) }
}
