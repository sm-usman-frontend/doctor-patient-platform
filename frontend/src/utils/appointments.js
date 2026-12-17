/** List response array bhi ho sakta hai aur paginated { data: [] } bhi. */
export function normalizeList(data) {
  if (Array.isArray(data)) return data
  if (Array.isArray(data?.data)) return data.data
  return []
}

/** specialization/city string bhi ho sakta hai, {name_en,name_ur} bhi. */
export function localizedText(value, ur) {
  if (!value) return ''
  if (typeof value === 'string') return value
  return ur && value.name_ur ? value.name_ur : (value.name_en || value.name || '')
}

export function formatAppointmentDate(value, language) {
  if (!value) return '-'
  const dateOnly = /^\d{4}-\d{2}-\d{2}$/.test(value)
  const date = new Date(dateOnly ? `${value}T00:00:00` : value)
  if (Number.isNaN(date.getTime())) return value
  return date.toLocaleDateString(language === 'ur' ? 'ur-PK' : 'en-GB', {
    weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
  })
}

export function formatPreferredTime(value) {
  if (!value) return '-'
  return String(value).slice(0, 5)
}
