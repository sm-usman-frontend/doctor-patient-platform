/**
 * Browser geolocation ka saaf wrapper.
 * Location kahin save nahi hoti (localStorage bhi nahi) — sirf caller
 * ko coordinates milte hain jo usi waqt ki search/form mein istemal
 * hote hain.
 *
 * Reject par error.code: 'unsupported' | 'denied' | 'unavailable' | 'timeout'
 */
export function getCurrentPosition() {
  return new Promise((resolve, reject) => {
    if (typeof navigator === 'undefined' || !navigator.geolocation) {
      const error = new Error('Geolocation is not supported')
      error.code = 'unsupported'
      reject(error)
      return
    }
    navigator.geolocation.getCurrentPosition(
      (position) => resolve({
        latitude: position.coords.latitude,
        longitude: position.coords.longitude,
      }),
      (geoError) => {
        const error = new Error(geoError.message || 'Location unavailable')
        // GeolocationPositionError: 1 = permission denied,
        // 2 = position unavailable, 3 = timeout.
        error.code = geoError.code === 1 ? 'denied'
          : geoError.code === 3 ? 'timeout' : 'unavailable'
        reject(error)
      },
      { enableHighAccuracy: false, timeout: 15000, maximumAge: 60000 },
    )
  })
}

/** Coordinates ko munasib precision par rakho (lagbhag 1 meter). */
export function roundCoordinate(value) {
  return Number(Number(value).toFixed(5))
}
