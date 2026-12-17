import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../../api/client'
import { useAuth } from '../../auth/AuthContext'
import FormField, { FormAlert } from '../../components/FormField'
import SearchBox from '../../components/SearchBox'
import Seo from '../../components/Seo'
import { siteUrl } from '../../utils/siteUrl'
import DeleteAccountCard from '../../components/DeleteAccountCard'
import CityTypeahead from '../../components/CityTypeahead'
import NearMeSearch from '../../components/NearMeSearch'
import { LiveBadge, DistanceLabel } from '../../components/LiveBadge'
import { PatientAppointmentsSection, NotificationsSection } from '../../components/Appointments'
import { browserCanShowImage, browserCanPlayVideo } from '../../utils/media'

const DAY_ORDER = [1, 2, 3, 4, 5, 6, 0]
const DAY_KEYS = ['daySunday', 'dayMonday', 'dayTuesday', 'dayWednesday', 'dayThursday', 'dayFriday', 'daySaturday']

function useLoad(loader, deps = []) {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const reload = useCallback(async () => {
    setLoading(true)
    try {
      setData(await loader())
      setError('')
    } catch (err) {
      setError(extractErrors(err, 'Error').message)
    } finally {
      setLoading(false)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps)
  useEffect(() => { reload() }, [reload])
  return { data, error, loading, reload, setData }
}

function localizedName(item, ur) {
  if (!item) return ''
  return ur && item.name_ur ? item.name_ur : item.name_en
}

function doctorName(doctor, ur) {
  return ur && doctor.name_ur ? doctor.name_ur : doctor.name
}

export function Stars({ value }) {
  const full = Math.round(Number(value) || 0)
  return (
    <span className="stars" aria-label={`${value} / 5`}>
      {[1, 2, 3, 4, 5].map((star) => (
        <span key={star} className={star <= full ? 'star-filled' : 'star-empty'} aria-hidden="true">★</span>
      ))}
    </span>
  )
}

export function DoctorCard({ doctor }) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  return (
    <article className="doctor-card">
      {doctor.profile_image_url && browserCanShowImage(doctor.profile_image_url) ? (
        <img className="doctor-card-photo" src={doctor.profile_image_url} alt={doctorName(doctor, ur)} loading="lazy" width="96" height="96" />
      ) : (
        <div className="doctor-card-photo doctor-card-placeholder" aria-hidden="true">🩺</div>
      )}
      <div className="doctor-card-body">
        <h3>
          {doctorName(doctor, ur)}
          {doctor.pmdc_verified && <span className="badge pmdc-badge ms-2">✓ {t('pmdcVerified')}</span>}
        </h3>
        <p className="mb-1">{localizedName(doctor.specialization, ur)}</p>
        <p className="text-muted mb-1">
          {localizedName(doctor.city, ur)}
          {doctor.experience_years > 0 && <> · {t('yearsExperience', { years: doctor.experience_years })}</>}
        </p>
        <p className="mb-1">
          {doctor.rating_count > 0 ? (
            <><Stars value={doctor.rating_avg} /> <strong>{Number(doctor.rating_avg).toFixed(1)}</strong>
              {' '}({t('reviewsLabel', { count: doctor.rating_count })})</>
          ) : t('noRatingYet')}
        </p>
        <p className="mb-2">
          <strong>{doctor.fee ? t('feeRs', { fee: doctor.fee }) : t('feeNotSet')}</strong>
          {doctor.consultation_in_clinic && <span className="badge consultation-badge ms-2">{t('inClinic')}</span>}
          {doctor.consultation_online && <span className="badge consultation-badge ms-2">{t('online')}</span>}
        </p>
        {(doctor.live_status || doctor.distance_km != null || doctor.distance_basis === 'city') && (
          <p className="doctor-card-badges">
            <LiveBadge liveStatus={doctor.live_status} />
            <DistanceLabel doctor={doctor} />
          </p>
        )}
        <Link className="btn btn-teal btn-sm" to={`/doctors/${doctor.slug}`}>{t('viewProfile')}</Link>
      </div>
    </article>
  )
}

function DoctorSkeletons() {
  return (
    <div className="row g-3" aria-hidden="true">
      {[1, 2, 3, 4].map((item) => (
        <div key={item} className="col-md-6">
          <div className="doctor-card skeleton-card">
            <div className="skeleton skeleton-photo" />
            <div className="doctor-card-body">
              <div className="skeleton skeleton-line w-75" />
              <div className="skeleton skeleton-line w-50" />
              <div className="skeleton skeleton-line w-25" />
            </div>
          </div>
        </div>
      ))}
    </div>
  )
}

const EMPTY_FILTERS = {
  q: '', specialization_id: '', city_id: '', province_id: '',
  fee_min: '', fee_max: '', min_rating: '', consultation: '',
  available_today: false, live_available_today: false,
  lat: '', lng: '', radius_km: '', sort: 'rating',
}

const NOISE_WORDS = new Set([
  'ka', 'ki', 'ke', 'ko', 'in', 'mein', 'main', 'near', 'dr', 'doctor',
  'doctors', 'specialist', 'specialists', 'wala', 'wali', 'walay', 'wale',
  'کا', 'کی', 'کے', 'کو', 'میں', 'ڈاکٹر', 'ماہر', 'والا', 'والی', 'والے',
])

function filtersFromParams(params) {
  return {
    ...EMPTY_FILTERS,
    q: params.get('q') || '',
    specialization_id: params.get('specialization_id') || '',
    city_id: params.get('city_id') || '',
    province_id: params.get('province_id') || '',
    fee_min: params.get('fee_min') || '',
    fee_max: params.get('fee_max') || '',
    min_rating: params.get('min_rating') || '',
    consultation: params.get('consultation') || '',
    available_today: params.get('available_today') === '1',
    live_available_today: params.get('live_available_today') === '1',
    // Near Me location sirf URL params mein rehti hai, save nahi hoti.
    lat: params.get('lat') || '',
    lng: params.get('lng') || '',
    radius_km: params.get('radius_km') || '',
    sort: params.get('sort') || 'rating',
  }
}

// Interpreted chip hatane par woh hissa search text se nikal jaye.
function removeMatchedPart(query, matched) {
  if (!matched) return query
  const words = query.trim().split(/\s+/)
  const target = matched.trim().toLowerCase().split(/\s+/)
  for (let start = 0; start + target.length <= words.length; start++) {
    const slice = words.slice(start, start + target.length).map((w) => w.toLowerCase())
    if (slice.join(' ') === target.join(' ')) {
      words.splice(start, target.length)
      break
    }
  }
  const remaining = words.filter((word) => !NOISE_WORDS.has(word.toLowerCase()))
  return remaining.join(' ')
}

function InterpretedChips({ interpreted, onRemove }) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const chips = []
  if (interpreted.specialization) {
    chips.push({
      key: 'specialization',
      label: localizedName(interpreted.specialization, ur),
      matched: interpreted.specialization.matched,
    })
  }
  if (interpreted.city) {
    chips.push({
      key: 'city',
      label: localizedName(interpreted.city, ur),
      matched: interpreted.city.matched,
    })
  }
  if (interpreted.province) {
    chips.push({
      key: 'province',
      label: localizedName(interpreted.province, ur),
      matched: interpreted.province.matched,
    })
  }
  if (interpreted.name) {
    chips.push({ key: 'name', label: interpreted.name, matched: interpreted.name })
  }
  if (chips.length === 0) return null
  return (
    <div className="interpreted-chips" aria-label={t('interpretedSearch')}>
      <span className="text-muted">{t('interpretedSearch')}:</span>
      {chips.map((chip) => (
        <span key={chip.key} className="interpreted-chip">
          {chip.label}
          <button type="button" aria-label={`${t('removeSearchPart')}: ${chip.label}`}
            onClick={() => onRemove(chip.matched)}>×</button>
        </span>
      ))}
    </div>
  )
}

export function DoctorsListingPage({ landingType = null }) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const [searchParams, setSearchParams] = useSearchParams()
  const { slug: landingSlug } = useParams()
  const navigate = useNavigate()
  const [filters, setFilters] = useState(() => filtersFromParams(searchParams))
  const [applied, setApplied] = useState(filters)
  const [page, setPage] = useState(1)
  const [filtersOpen, setFiltersOpen] = useState(false)
  const [cityText, setCityText] = useState('')
  const appliedKey = useRef(JSON.stringify(filters))
  const landingAppliedKey = useRef('')

  const lookups = useLoad(async () => {
    const [specializations, cities, provinces] = await Promise.all([
      api.get('/specializations'), api.get('/cities'), api.get('/provinces'),
    ])
    return {
      specializations: specializations.data.data,
      cities: cities.data.data,
      provinces: provinces.data.data,
    }
  })

  const landingItem = landingType === 'city'
    ? (lookups.data?.cities || []).find((item) => item.slug === landingSlug)
    : landingType === 'specialization'
      ? (lookups.data?.specializations || []).find((item) => item.slug === landingSlug)
      : null
  const landingField = landingType === 'city' ? 'city_id' : 'specialization_id'
  const landingMissing = Boolean(landingType && lookups.data && !landingItem)

  // City/specialization landing URL asal filter mein badal jaye.
  useEffect(() => {
    if (!landingType || !landingItem) return
    const key = `${landingType}:${landingSlug}:${landingItem.id}`
    if (landingAppliedKey.current === key) return
    landingAppliedKey.current = key
    setFilters((current) => ({ ...current, [landingField]: String(landingItem.id) }))
    setApplied((current) => {
      const next = { ...current, [landingField]: String(landingItem.id) }
      appliedKey.current = JSON.stringify(next)
      return next
    })
    setPage(1)
  }, [landingType, landingSlug, landingItem, landingField])

  // Search URL mein rehti hai: share link aur back button par
  // wohi search aur filters wapas aa jayein.
  useEffect(() => {
    const parsed = filtersFromParams(searchParams)
    if (landingType && landingItem) parsed[landingField] = String(landingItem.id)
    const key = JSON.stringify(parsed)
    if (key === appliedKey.current) return
    appliedKey.current = key
    setFilters(parsed)
    setApplied(parsed)
    setPage(1)
  }, [searchParams, landingType, landingItem, landingField])

  const listing = useLoad(async () => {
    if (landingType && !landingItem) {
      return { data: [], total: 0, current_page: 1, last_page: 1, interpreted: null, similar_results: false }
    }
    const params = { page, per_page: 12, sort: applied.sort, locale: ur ? 'ur' : 'en' }
    Object.entries(applied).forEach(([key, value]) => {
      if (key === 'sort') return
      if (key === 'available_today' || key === 'live_available_today') {
        if (value) params[key] = 1
      } else if (value !== '') {
        params[key] = value
      }
    })
    return (await api.get('/doctors', { params })).data.data
  }, [applied, page, ur, landingType, landingItem])

  const update = (field) => (event) => {
    const value = event.target.type === 'checkbox' ? event.target.checked : event.target.value
    setFilters((current) => ({ ...current, [field]: value }))
  }

  const applyFilters = (next) => {
    appliedKey.current = JSON.stringify(next)
    setFilters(next)
    setApplied(next)
    setPage(1)
    setFiltersOpen(false)
    const params = {}
    const leavingLanding = Boolean(landingType && landingItem
      && String(next[landingField] || '') !== String(landingItem.id))
    Object.entries(next).forEach(([key, value]) => {
      if (key === 'sort' && value === 'rating') return
      if (landingType && key === landingField && !leavingLanding) return
      if (value !== '' && value !== false) params[key] = value === true ? '1' : value
    })
    // Landing city/specialization badal jaye to saaf landing URL chor
    // kar aam listing par wohi filters ke sath chale jayein.
    if (leavingLanding) {
      const query = new URLSearchParams(params).toString()
      navigate(query ? `/doctors?${query}` : '/doctors')
    } else {
      setSearchParams(params)
    }
  }

  const apply = (event) => {
    event.preventDefault()
    applyFilters(filters)
  }

  const clear = () => applyFilters(landingType && landingItem
    ? { ...EMPTY_FILTERS, [landingField]: String(landingItem.id) }
    : EMPTY_FILTERS)

  // Suggestion click ya search submit par foran search ho jaye.
  const searchNow = (text) => applyFilters({ ...filters, q: text })

  const removeChip = (matched) => {
    applyFilters({ ...applied, q: removeMatchedPart(applied.q, matched) })
  }

  // Near Me: location sirf filters/URL mein, kahin save nahi.
  // Fallback (permission deny) par lat/lng khali aur aam search.
  const nearMeSearch = ({ q, lat, lng, radius_km }) => {
    applyFilters({
      ...filters,
      q,
      lat: lat === null || lat === undefined ? '' : String(lat),
      lng: lng === null || lng === undefined ? '' : String(lng),
      radius_km: radius_km || '',
    })
  }

  const removeLocation = () => applyFilters({
    ...applied, lat: '', lng: '', radius_km: '',
  })

  const selectedCity = (lookups.data?.cities || [])
    .find((city) => String(city.id) === String(filters.city_id))
  const cityInputText = cityText || (selectedCity ? localizedName(selectedCity, ur) : '')
  const doctors = listing.data?.data || []
  const landingName = landingItem ? localizedName(landingItem, ur) : ''
  const landingPath = landingType ? `/doctors/${landingType}/${landingSlug}` : '/doctors'
  const seoTitle = landingType === 'city' && landingItem
    ? t('seoCityTitle', { city: landingName })
    : landingType === 'specialization' && landingItem
      ? t('seoSpecializationTitle', { specialization: landingName })
      : t('seoDoctorsTitle')
  const seoDescription = landingType === 'city' && landingItem
    ? t('seoCityDescription', { city: landingName })
    : landingType === 'specialization' && landingItem
      ? t('seoSpecializationDescription', { specialization: landingName })
      : t('seoDoctorsDescription')
  const heading = landingType === 'city' && landingItem
    ? t('doctorsInCity', { city: landingName })
    : landingType === 'specialization' && landingItem
      ? t('specializationDoctors', { specialization: landingName })
      : t('findDoctor')
  const headingText = landingType === 'city' && landingItem
    ? t('doctorsInCityText', { city: landingName })
    : landingType === 'specialization' && landingItem
      ? t('specializationDoctorsText', { specialization: landingName })
      : t('browseDoctorsText')

  return (
    <main className="container public-page">
      <Seo
        title={seoTitle}
        description={seoDescription}
        path={landingPath}
        noindex={landingMissing}
        jsonLd={{
          '@context': 'https://schema.org',
          '@type': 'CollectionPage',
          name: seoTitle,
          description: seoDescription,
          url: siteUrl(landingPath),
          mainEntity: {
            '@type': 'ItemList',
            itemListElement: doctors.map((doctor, index) => ({
              '@type': 'ListItem',
              position: index + 1,
              url: siteUrl(`/doctors/${doctor.slug}`),
              name: doctorName(doctor, ur),
            })),
          },
        }}
      />
      <h1>{heading}</h1>
      <p className="text-muted">{headingText}</p>
      {landingMissing && <div className="alert alert-warning" role="alert">{t('landingNotFound')}</div>}
      <NearMeSearch variant="listing" initialQuery={filters.q} onSearch={nearMeSearch} />
      {applied.lat && applied.lng && (
        <div className="near-me-active mt-3" role="status">
          <span>📍 {t('nearMeActive')}{applied.radius_km ? ` (${t('radiusKm', { km: applied.radius_km })})` : ''}</span>
          <button type="button" className="btn btn-outline-teal btn-sm" onClick={removeLocation}>
            {t('removeLocationFilter')}
          </button>
        </div>
      )}
      <button type="button" className="btn btn-outline-teal filters-toggle mt-3"
        aria-expanded={filtersOpen} onClick={() => setFiltersOpen((open) => !open)}>
        {t('filters')}
      </button>
      <div className="row g-4">
        <aside className={`col-lg-3 filters-panel ${filtersOpen ? 'open' : ''}`}>
          <form className="admin-card" onSubmit={apply}>
            <h2 className="admin-title">{t('filters')}</h2>
            <FormField id="filter-q" label={t('search')}>
              <SearchBox
                id="filter-q"
                variant="filter"
                value={filters.q}
                onValueChange={(text) => setFilters((current) => ({ ...current, q: text }))}
                onSearch={searchNow}
                placeholder={t('searchDoctorsPlaceholder')}
              />
            </FormField>
            <FormField id="filter-specialization" label={t('specialization')}>
              <select id="filter-specialization" className="form-select" value={filters.specialization_id}
                onChange={update('specialization_id')}>
                <option value="">{t('allSpecializations')}</option>
                {(lookups.data?.specializations || []).map((item) => (
                  <option key={item.id} value={item.id}>{localizedName(item, ur)}</option>
                ))}
              </select>
            </FormField>
            <FormField id="filter-province" label={t('province')}>
              <select id="filter-province" className="form-select" value={filters.province_id}
                onChange={update('province_id')}>
                <option value="">{t('allProvinces')}</option>
                {(lookups.data?.provinces || []).map((item) => (
                  <option key={item.id} value={item.id}>{localizedName(item, ur)}</option>
                ))}
              </select>
            </FormField>
            <FormField id="filter-city" label={t('city')}>
              <CityTypeahead
                id="filter-city"
                value={filters.city_id}
                text={cityInputText}
                allowCustom={false}
                placeholder={t('allCities')}
                onSelect={(city, typed) => {
                  setCityText(typed)
                  setFilters((current) => ({
                    ...current,
                    city_id: city ? String(city.id) : '',
                    ...(city ? { province_id: String(city.province_id) } : {}),
                  }))
                }}
              />
            </FormField>
            <div className="row g-2">
              <div className="col-6">
                <FormField id="filter-fee-min" label={t('feeMin')}>
                  <input id="filter-fee-min" type="number" min="0" className="form-control"
                    value={filters.fee_min} onChange={update('fee_min')} />
                </FormField>
              </div>
              <div className="col-6">
                <FormField id="filter-fee-max" label={t('feeMax')}>
                  <input id="filter-fee-max" type="number" min="0" className="form-control"
                    value={filters.fee_max} onChange={update('fee_max')} />
                </FormField>
              </div>
            </div>
            <FormField id="filter-rating" label={t('minRating')}>
              <select id="filter-rating" className="form-select" value={filters.min_rating}
                onChange={update('min_rating')}>
                <option value="">{t('anyRating')}</option>
                {[3, 3.5, 4, 4.5].map((rating) => (
                  <option key={rating} value={rating}>{rating} ★ +</option>
                ))}
              </select>
            </FormField>
            <FormField id="filter-consultation" label={t('consultationType')}>
              <select id="filter-consultation" className="form-select" value={filters.consultation}
                onChange={update('consultation')}>
                <option value="">{t('anyConsultation')}</option>
                <option value="in_clinic">{t('inClinic')}</option>
                <option value="online">{t('online')}</option>
              </select>
            </FormField>
            <div className="form-check mb-3">
              <input id="filter-available" type="checkbox" className="form-check-input"
                checked={filters.available_today} onChange={update('available_today')} />
              <label className="form-check-label" htmlFor="filter-available">{t('availableToday')}</label>
            </div>
            <div className="form-check mb-3">
              <input id="filter-live-available" type="checkbox" className="form-check-input"
                checked={filters.live_available_today} onChange={update('live_available_today')} />
              <label className="form-check-label" htmlFor="filter-live-available">{t('onlyLiveToday')}</label>
            </div>
            {filters.lat && filters.lng && (
              <FormField id="filter-radius" label={t('nearMeRadius')}>
                <select id="filter-radius" className="form-select" value={filters.radius_km}
                  onChange={update('radius_km')}>
                  <option value="">{t('radiusAll')}</option>
                  {[10, 25, 50].map((km) => (
                    <option key={km} value={km}>{t('radiusKm', { km })}</option>
                  ))}
                </select>
              </FormField>
            )}
            <FormField id="filter-sort" label={t('sortBy')}>
              <select id="filter-sort" className="form-select" value={filters.sort} onChange={update('sort')}>
                <option value="rating">{t('sortRating')}</option>
                <option value="fee_asc">{t('sortFeeAsc')}</option>
                <option value="fee_desc">{t('sortFeeDesc')}</option>
                <option value="experience">{t('sortExperience')}</option>
                <option value="latest">{t('sortLatest')}</option>
              </select>
            </FormField>
            <div className="d-flex gap-2 flex-wrap">
              <button type="submit" className="btn btn-teal">{t('applyFilters')}</button>
              <button type="button" className="btn btn-outline-teal" onClick={clear}>{t('clearFilters')}</button>
            </div>
          </form>
        </aside>
        <section className="col-lg-9">
          <FormAlert message={listing.error || lookups.error} />
          {applied.q && listing.data?.interpreted && (
            <InterpretedChips
              interpreted={listing.data.interpreted}
              onRemove={removeChip}
            />
          )}
          {!listing.loading && listing.data?.similar_results && doctors.length > 0 && (
            <div className="alert alert-warning" role="status">{t('similarResults')}</div>
          )}
          {listing.loading ? <DoctorSkeletons /> : doctors.length === 0 ? (
            <div className="admin-card empty-state">
              <div className="empty-icon" aria-hidden="true">🔍</div>
              <p className="mb-2"><strong>{t('noDoctorsFound')}</strong></p>
              {applied.q && (
                <>
                  <p className="text-muted">{t('searchAdvice')}</p>
                  <p className="mb-2"><strong>{t('popularSearches')}</strong></p>
                  <div className="d-flex gap-2 justify-content-center flex-wrap">
                    {[
                      ['Dil ka doctor', 'popularDil'],
                      ['Bachon ka doctor', 'popularBachon'],
                      ['Skin specialist', 'popularSkin'],
                    ].map(([query, key]) => (
                      <button key={query} type="button" className="btn btn-outline-teal btn-sm"
                        onClick={() => searchNow(query)}>{t(key)}</button>
                    ))}
                  </div>
                </>
              )}
            </div>
          ) : (
            <>
              <p className="text-muted">{t('resultsCount', { count: listing.data.total })}</p>
              <div className="row g-3">
                {doctors.map((doctor) => (
                  <div key={doctor.id} className="col-md-6"><DoctorCard doctor={doctor} /></div>
                ))}
              </div>
              {listing.data.last_page > 1 && (
                <div className="d-flex align-items-center gap-3 mt-4">
                  <button type="button" className="btn btn-outline-teal" disabled={page <= 1}
                    onClick={() => setPage((current) => current - 1)}>{t('previous')}</button>
                  <span>{t('pageOf', { page: listing.data.current_page, last: listing.data.last_page })}</span>
                  <button type="button" className="btn btn-outline-teal" disabled={page >= listing.data.last_page}
                    onClick={() => setPage((current) => current + 1)}>{t('nextPage')}</button>
                </div>
              )}
            </>
          )}
        </section>
      </div>
    </main>
  )
}

function internationalPhone(phone) {
  const digits = String(phone || '').replace(/\D/g, '')
  if (digits.startsWith('92')) return digits
  if (digits.startsWith('0')) return `92${digits.slice(1)}`
  return digits
}

function formatDate(value, language) {
  if (!value) return ''
  return new Date(value).toLocaleDateString(language === 'ur' ? 'ur-PK' : 'en-GB', {
    day: 'numeric', month: 'short', year: 'numeric',
  })
}

function ReviewForm({ doctor, onSaved }) {
  const { t } = useTranslation()
  const { user } = useAuth()
  const mine = doctor.my_review
  const [rating, setRating] = useState(mine?.rating || 0)
  const [comment, setComment] = useState(mine?.comment || '')
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')

  if (!user) {
    return (
      <div className="admin-card">
        <h2 className="admin-title">{t('writeReview')}</h2>
        <p>{t('loginToReview')}</p>
        <Link className="btn btn-teal" to="/patient/login">{t('loginAsPatient')}</Link>
      </div>
    )
  }
  if (user.role !== 'user') {
    return (
      <div className="admin-card">
        <h2 className="admin-title">{t('writeReview')}</h2>
        <p className="mb-0">{t('onlyPatientsReview')}</p>
      </div>
    )
  }
  // Verified review: form sirf tab jab appointment confirm ho chuki ho
  // (can_review) ya purana review pehle se mojood ho.
  if (doctor.can_review === false && !mine) {
    return (
      <div className="admin-card">
        <h2 className="admin-title">{t('writeReview')}</h2>
        <p className="mb-0">{t('reviewNeedsAppointment')}</p>
      </div>
    )
  }

  const submit = async (event) => {
    event.preventDefault()
    if (!rating) {
      setMessage(t('selectRating'))
      return
    }
    setBusy(true); setMessage(''); setNotice('')
    try {
      // Dobara submit par backend purana review update karta hai.
      await api.post(`/doctors/${doctor.slug}/reviews`, { rating, comment: comment || null })
      setNotice(t('reviewSaved'))
      onSaved()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusy(false)
    }
  }

  const remove = async () => {
    if (!mine || !window.confirm(t('confirmDeleteReview'))) return
    setBusy(true); setMessage(''); setNotice('')
    try {
      await api.delete(`/doctors/${doctor.slug}/reviews/${mine.id}`)
      setRating(0); setComment('')
      setNotice(t('reviewDeleted'))
      onSaved()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="admin-card">
      <h2 className="admin-title">{mine ? t('yourReview') : t('writeReview')}{mine?.is_verified && <> <span className="badge verified-badge">✓ {t('verifiedPatient')}</span></>}</h2>
      <FormAlert message={message} />
      {notice && <div className="alert alert-success" role="status">{notice}</div>}
      {mine?.is_hidden && <div className="alert alert-warning" role="status">{t('reviewHiddenNotice')}</div>}
      <form onSubmit={submit} noValidate>
        <div className="mb-3">
          <span className="form-label d-block">{t('selectRating')}</span>
          <div className="star-picker" role="radiogroup" aria-label={t('selectRating')}>
            {[1, 2, 3, 4, 5].map((star) => (
              <button key={star} type="button" role="radio" aria-checked={rating === star}
                aria-label={`${star} / 5`} className={star <= rating ? 'star-filled' : 'star-empty'}
                onClick={() => setRating(star)}>★</button>
            ))}
          </div>
        </div>
        <FormField id="review-comment" label={t('reviewComment')}>
          <textarea id="review-comment" className="form-control" rows="3" maxLength="1000"
            value={comment} onChange={(event) => setComment(event.target.value)} />
        </FormField>
        <div className="d-flex gap-2 flex-wrap">
          <button type="submit" className="btn btn-teal" disabled={busy}>
            {busy ? t('pleaseWait') : mine ? t('updateReview') : t('submitReview')}
          </button>
          {mine && (
            <button type="button" className="btn btn-outline-danger" disabled={busy} onClick={remove}>
              {t('deleteReview')}
            </button>
          )}
        </div>
      </form>
    </div>
  )
}

function todayLocalDate() {
  const now = new Date()
  const local = new Date(now.getTime() - now.getTimezoneOffset() * 60000)
  return local.toISOString().slice(0, 10)
}

/**
 * Doctor profile par appointment request form.
 * Guest ko login ka saaf message, doctor/admin ko form nahi,
 * patient ko date/time/type/phone/note wala form.
 */
function AppointmentForm({ doctor }) {
  const { t } = useTranslation()
  const { user } = useAuth()
  const offeredTypes = [
    ...(doctor.consultation_in_clinic ? ['in_clinic'] : []),
    ...(doctor.consultation_online ? ['online'] : []),
  ]
  const [form, setForm] = useState({
    appointment_date: '', preferred_time: '',
    consultation_type: offeredTypes[0] || 'in_clinic',
    patient_phone: user?.phone || '', note: '',
  })
  const [minDate] = useState(todayLocalDate)
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [sent, setSent] = useState(false)
  const [busy, setBusy] = useState(false)

  if (!user) {
    return (
      <section className="admin-card">
        <h2 className="admin-title">{t('bookAppointment')}</h2>
        <p>{t('loginToBook')}</p>
        <div className="d-flex flex-wrap gap-2">
          <Link className="btn btn-teal" to="/patient/login">{t('loginAsPatient')}</Link>
          <Link className="btn btn-outline-teal" to="/patient/register">{t('registerAsPatient')}</Link>
        </div>
      </section>
    )
  }
  if (user.role !== 'user') {
    return (
      <section className="admin-card">
        <h2 className="admin-title">{t('bookAppointment')}</h2>
        <p className="mb-0">{t('onlyPatientsBook')}</p>
      </section>
    )
  }
  if (sent) {
    return (
      <section className="admin-card">
        <h2 className="admin-title">{t('bookAppointment')}</h2>
        <div className="alert alert-success" role="status">
          <strong>{t('appointmentSentTitle')}</strong>
          <p className="mb-0 mt-2">{t('appointmentSentText')}</p>
        </div>
        <div className="d-flex flex-wrap gap-2">
          <Link className="btn btn-teal" to="/patient/dashboard">{t('viewMyAppointments')}</Link>
          <button type="button" className="btn btn-outline-teal" onClick={() => setSent(false)}>
            {t('bookAnotherAppointment')}
          </button>
        </div>
      </section>
    )
  }

  const update = (field) => (event) => setForm(
    (current) => ({ ...current, [field]: event.target.value }),
  )

  const submit = async (event) => {
    event.preventDefault()
    setBusy(true); setErrors({}); setMessage('')
    try {
      await api.post(`/doctors/${doctor.slug}/appointments`, {
        appointment_date: form.appointment_date,
        preferred_time: form.preferred_time,
        consultation_type: form.consultation_type,
        patient_phone: form.patient_phone.trim(),
        note: form.note.trim() || null,
      })
      setSent(true)
    } catch (err) {
      const extracted = extractErrors(err, t('genericError'))
      setErrors(extracted.fields)
      setMessage(extracted.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="admin-card">
      <h2 className="admin-title">{t('bookAppointment')}</h2>
      <FormAlert message={message} />
      {offeredTypes.length === 0 ? (
        <div className="alert alert-warning mb-0" role="status">{t('appointmentNoConsultationType')}</div>
      ) : (
        <form onSubmit={submit} noValidate>
          <div className="row">
            <div className="col-sm-6">
              <FormField id="appointment-date" label={t('appointmentDate')} error={errors.appointment_date}>
                <input id="appointment-date" type="date" className="form-control" min={minDate}
                  value={form.appointment_date} onChange={update('appointment_date')} required />
              </FormField>
            </div>
            <div className="col-sm-6">
              <FormField id="appointment-time" label={t('preferredTime')} error={errors.preferred_time}>
                <input id="appointment-time" type="time" className="form-control"
                  value={form.preferred_time} onChange={update('preferred_time')} required />
              </FormField>
            </div>
          </div>
          <fieldset className="mb-3">
            <legend className="form-label fw-semibold">{t('consultationType')}</legend>
            {offeredTypes.map((type) => (
              <label key={type} className="form-check form-check-inline">
                <input type="radio" name="consultation-type" className="form-check-input"
                  value={type} checked={form.consultation_type === type}
                  onChange={update('consultation_type')} />
                <span className="form-check-label">{type === 'online' ? t('online') : t('inClinic')}</span>
              </label>
            ))}
            {errors.consultation_type && (
              <div className="invalid-feedback d-block" role="alert">{errors.consultation_type[0]}</div>
            )}
          </fieldset>
          <FormField id="appointment-phone" label={t('patientPhoneLabel')} error={errors.patient_phone}>
            <input id="appointment-phone" type="tel" className="form-control" autoComplete="tel"
              placeholder="03001234567" value={form.patient_phone}
              onChange={update('patient_phone')} required />
          </FormField>
          <FormField id="appointment-note" label={t('appointmentNote')} error={errors.note}>
            <textarea id="appointment-note" className="form-control" rows="3" maxLength="500"
              placeholder={t('appointmentNotePlaceholder')} value={form.note}
              onChange={update('note')} />
          </FormField>
          <button type="submit" className="btn btn-teal" disabled={busy}>
            {busy ? t('pleaseWait') : t('sendAppointmentRequest')}
          </button>
          <p className="text-muted mt-3 mb-0">
            <Link to="/refund-policy">{t('refundPolicy')}</Link>
          </p>
        </form>
      )}
    </section>
  )
}

export function PublicDoctorProfilePage() {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const { slug } = useParams()
  const [reviewsPage, setReviewsPage] = useState(1)
  const [shareNotice, setShareNotice] = useState('')
  const profile = useLoad(
    async () => (await api.get(`/doctors/${slug}`, { params: { page: reviewsPage } })).data.data,
    [slug, reviewsPage],
  )
  const doctor = profile.data

  if (profile.loading && !doctor) {
    return (
      <main className="container public-page" aria-busy="true">
        <p role="status" className="visually-hidden">{t('loading')}</p>
        <div className="admin-card doctor-profile-header" aria-hidden="true">
          <div className="skeleton doctor-profile-photo" />
          <div className="flex-grow-1">
            <div className="skeleton skeleton-line w-50" />
            <div className="skeleton skeleton-line w-75" />
            <div className="skeleton skeleton-line w-25" />
          </div>
        </div>
      </main>
    )
  }
  if (!doctor) {
    return (
      <main className="container public-page">
        <div className="admin-card empty-state">
          <div className="empty-icon" aria-hidden="true">🩺</div>
          <p className="mb-3"><strong>{t('doctorNotFound')}</strong></p>
          <Link className="btn btn-teal" to="/doctors">{t('backToListing')}</Link>
        </div>
      </main>
    )
  }

  const intl = internationalPhone(doctor.phone)
  const about = ur && doctor.about_ur ? doctor.about_ur : doctor.about
  const reviews = doctor.reviews?.data || []

  const share = async () => {
    const url = window.location.href
    try {
      if (navigator.share) {
        await navigator.share({ title: doctorName(doctor, ur), url })
      } else {
        await navigator.clipboard.writeText(url)
        setShareNotice(t('linkCopied'))
      }
    } catch {
      // User ne share band kar diya, koi error dikhane ki zaroorat nahi.
    }
  }

  const profilePath = `/doctors/${doctor.slug}`
  const specializationName = localizedName(doctor.specialization, ur)
  const cityName = localizedName(doctor.city, ur)
  const profileTitle = t('seoDoctorTitle', {
    name: doctorName(doctor, ur), specialization: specializationName, city: cityName,
  })
  const profileDescription = (about || t('seoDoctorDescription', {
    name: doctorName(doctor, ur), specialization: specializationName, city: cityName,
  })).slice(0, 160)
  const dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']
  const physician = {
    '@type': 'Physician',
    '@id': `${siteUrl(profilePath)}#physician`,
    name: doctorName(doctor, ur),
    url: siteUrl(profilePath),
    image: doctor.profile_image_url || undefined,
    telephone: doctor.phone || undefined,
    medicalSpecialty: doctor.specialization?.name_en,
    description: profileDescription,
    priceRange: doctor.fee ? `PKR ${doctor.fee}` : undefined,
    address: doctor.address ? {
      '@type': 'PostalAddress',
      streetAddress: doctor.address,
      addressLocality: doctor.city?.name_en,
      addressRegion: doctor.province?.name_en,
      addressCountry: 'PK',
    } : undefined,
    openingHoursSpecification: (doctor.availabilities || []).map((slot) => ({
      '@type': 'OpeningHoursSpecification',
      dayOfWeek: `https://schema.org/${dayNames[slot.day_of_week]}`,
      opens: slot.start_time,
      closes: slot.end_time,
    })),
  }
  // Rating sirf asal visible reviews hon tabhi schema mein jaye.
  if (doctor.rating_count > 0) {
    physician.aggregateRating = {
      '@type': 'AggregateRating',
      ratingValue: Number(doctor.rating_avg).toFixed(2),
      reviewCount: doctor.rating_count,
      bestRating: 5,
      worstRating: 1,
    }
  }
  const schemaGraph = [physician]
  if (doctor.clinic_name || doctor.address) {
    schemaGraph.push({
      '@type': 'MedicalClinic',
      '@id': `${siteUrl(profilePath)}#clinic`,
      name: doctor.clinic_name || doctorName(doctor, ur),
      url: siteUrl(profilePath),
      image: doctor.clinic_image_url || undefined,
      telephone: doctor.phone || undefined,
      address: physician.address,
      medicalSpecialty: doctor.specialization?.name_en,
    })
    physician.worksFor = { '@id': `${siteUrl(profilePath)}#clinic` }
  }

  return (
    <main className="container public-page">
      <Seo
        title={profileTitle}
        description={profileDescription}
        path={profilePath}
        image={doctor.profile_image_url || undefined}
        type="profile"
        jsonLd={{ '@context': 'https://schema.org', '@graph': schemaGraph }}
      />
      <Link to="/doctors"><span className="back-arrow" aria-hidden="true">←</span> {t('backToListing')}</Link>
      <section className="admin-card doctor-profile-header mt-3">
        {doctor.profile_image_url && browserCanShowImage(doctor.profile_image_url) ? (
          <img className="doctor-profile-photo" src={doctor.profile_image_url}
            alt={doctorName(doctor, ur)} width="170" height="170" />
        ) : (
          <div className="doctor-profile-photo doctor-card-placeholder" aria-hidden="true">🩺</div>
        )}
        <div>
          <h1>
            {doctorName(doctor, ur)}
            {doctor.pmdc_verified && <span className="badge pmdc-badge ms-2">✓ {t('pmdcVerified')}</span>}
          </h1>
          <p className="mb-1 fs-5">{localizedName(doctor.specialization, ur)}</p>
          <p className="text-muted mb-1">
            {localizedName(doctor.city, ur)}
            {doctor.province && <>, {localizedName(doctor.province, ur)}</>}
          </p>
          <p className="mb-1">
            {doctor.rating_count > 0 ? (
              <><Stars value={doctor.rating_avg} /> <strong>{Number(doctor.rating_avg).toFixed(1)}</strong>
                {' '}({t('reviewsLabel', { count: doctor.rating_count })})</>
            ) : t('noRatingYet')}
          </p>
          <p className="mb-2">
            <strong>{doctor.fee ? t('feeRs', { fee: doctor.fee }) : t('feeNotSet')}</strong>
            {doctor.consultation_in_clinic && <span className="badge consultation-badge ms-2">{t('inClinic')}</span>}
            {doctor.consultation_online && <span className="badge consultation-badge ms-2">{t('online')}</span>}
          </p>
          {(doctor.live_status || doctor.distance_km != null || doctor.distance_basis === 'city') && (
            <p className="doctor-card-badges">
              <LiveBadge liveStatus={doctor.live_status} />
              <DistanceLabel doctor={doctor} />
            </p>
          )}
          <div className="d-flex flex-wrap gap-2">
            {doctor.phone && <a className="btn btn-teal" href={`tel:+${intl}`}>{t('callDoctor')}: <span dir="ltr">{doctor.phone}</span></a>}
            {doctor.phone && (
              <a className="btn btn-outline-teal" href={`https://wa.me/${intl}`} target="_blank" rel="noreferrer">
                {t('whatsappDoctor')}
              </a>
            )}
            <button type="button" className="btn btn-outline-teal" onClick={share}>{t('shareProfile')}</button>
          </div>
          {shareNotice && <p className="notice" role="status">{shareNotice}</p>}
        </div>
      </section>

      <AppointmentForm doctor={doctor} />

      {(doctor.qualifications || doctor.pmdc_number || doctor.experience_years > 0) && (
        <section className="admin-card">
          <dl className="row mb-0">
            {doctor.qualifications && (<>
              <dt className="col-sm-4">{t('qualificationsLabel')}</dt>
              <dd className="col-sm-8">{doctor.qualifications}</dd>
            </>)}
            {doctor.pmdc_number && (<>
              <dt className="col-sm-4">{t('pmdcNumberLabel')}</dt>
              <dd className="col-sm-8">{doctor.pmdc_number}</dd>
            </>)}
            {doctor.experience_years > 0 && (<>
              <dt className="col-sm-4">{t('experienceLabel')}</dt>
              <dd className="col-sm-8">{t('yearsExperience', { years: doctor.experience_years })}</dd>
            </>)}
          </dl>
        </section>
      )}

      {about && (
        <section className="admin-card">
          <h2 className="admin-title">{t('aboutSection')}</h2>
          <p className="mb-0">{about}</p>
        </section>
      )}

      {(doctor.clinic_name || doctor.address) && (
        <section className="admin-card">
          <h2 className="admin-title">{t('clinicSection')}</h2>
          {doctor.clinic_name && <p className="mb-1"><strong>{doctor.clinic_name}</strong></p>}
          {doctor.address && <p className="mb-0">{t('addressLabel')}: {doctor.address}</p>}
        </section>
      )}

      {doctor.availabilities?.length > 0 && (
        <section className="admin-card">
          <h2 className="admin-title">{t('timingsSection')}</h2>
          <dl className="row mb-0">
            {DAY_ORDER.map((day) => {
              const slots = doctor.availabilities.filter((slot) => slot.day_of_week === day)
              return (
                <div key={day} className="row">
                  <dt className="col-sm-4">{t(DAY_KEYS[day])}</dt>
                  <dd className="col-sm-8">
                    {slots.length === 0 ? t('closedDay')
                      : slots.map((slot) => `${slot.start_time} – ${slot.end_time}`).join(', ')}
                  </dd>
                </div>
              )
            })}
          </dl>
        </section>
      )}

      {(doctor.clinic_image_url || doctor.clinic_video_url) && (
        <section className="admin-card">
          <h2 className="admin-title">{t('clinicMediaSection')}</h2>
          {doctor.clinic_image_url && (browserCanShowImage(doctor.clinic_image_url) ? (
            <img className="clinic-media" src={doctor.clinic_image_url} alt={doctor.clinic_name || t('clinicSection')} loading="lazy" />
          ) : (
            <p><a href={doctor.clinic_image_url} target="_blank" rel="noreferrer">{t('openFile')}</a>
              <small className="text-muted d-block">{t('mediaNotPlayable')}</small></p>
          ))}
          {doctor.clinic_video_url && (browserCanPlayVideo(doctor.clinic_video_url) ? (
            <video className="clinic-media" src={doctor.clinic_video_url} controls preload="metadata" />
          ) : (
            <p><a href={doctor.clinic_video_url} target="_blank" rel="noreferrer">{t('openFile')}</a>
              <small className="text-muted d-block">{t('mediaNotPlayable')}</small></p>
          ))}
        </section>
      )}

      <section className="admin-card">
        <h2 className="admin-title">{t('patientReviews')}</h2>
        {reviews.length === 0 ? <p className="mb-0">{t('noPatientReviews')}</p> : reviews.map((review) => (
          <article key={review.id} className="review-item">
            <p className="mb-1">
              <strong>{review.patient_name}</strong>{' '}
              {review.is_verified && (
                <span className="badge verified-badge">✓ {t('verifiedPatient')}</span>
              )}{' '}
              <Stars value={review.rating} />{' '}
              <small className="text-muted">{formatDate(review.created_at, i18n.language)}</small>
            </p>
            {review.comment && <p className="mb-0">{review.comment}</p>}
          </article>
        ))}
        {doctor.reviews?.last_page > 1 && (
          <div className="d-flex align-items-center gap-3 mt-3">
            <button type="button" className="btn btn-outline-teal" disabled={reviewsPage <= 1}
              onClick={() => setReviewsPage((page) => page - 1)}>{t('previous')}</button>
            <span>{t('pageOf', { page: doctor.reviews.current_page, last: doctor.reviews.last_page })}</span>
            <button type="button" className="btn btn-outline-teal" disabled={reviewsPage >= doctor.reviews.last_page}
              onClick={() => setReviewsPage((page) => page + 1)}>{t('nextPage')}</button>
          </div>
        )}
      </section>

      <ReviewForm key={doctor.my_review?.id || 'new'} doctor={doctor} onSaved={profile.reload} />
    </main>
  )
}

function PatientReviewEditor({ review, onChanged }) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const [editing, setEditing] = useState(false)
  const [rating, setRating] = useState(review.rating)
  const [comment, setComment] = useState(review.comment || '')
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const doctorNameText = ur && review.doctor?.name_ur ? review.doctor.name_ur : review.doctor?.name

  const save = async () => {
    setBusy(true); setMessage('')
    try {
      await api.put(`/patient/reviews/${review.id}`, { rating, comment: comment || null })
      setEditing(false)
      onChanged()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusy(false)
    }
  }

  const remove = async () => {
    if (!window.confirm(t('confirmDeleteReview'))) return
    setBusy(true); setMessage('')
    try {
      await api.delete(`/patient/reviews/${review.id}`)
      onChanged()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <article className="review-item">
      <FormAlert message={message} />
      <p className="mb-1">
        {review.doctor?.slug ? (
          <Link to={`/doctors/${review.doctor.slug}`}><strong>{doctorNameText}</strong></Link>
        ) : <strong>{doctorNameText}</strong>}
        {review.is_verified && (
          <>{' '}<span className="badge verified-badge">✓ {t('verifiedPatient')}</span></>
        )}
        {' '}<Stars value={review.rating} />{' '}
        <small className="text-muted">{formatDate(review.created_at, i18n.language)}</small>
      </p>
      {review.is_hidden && <div className="alert alert-warning" role="status">{t('reviewHiddenNotice')}</div>}
      {editing ? (
        <>
          <div className="star-picker mb-2" role="radiogroup" aria-label={t('selectRating')}>
            {[1, 2, 3, 4, 5].map((star) => (
              <button key={star} type="button" role="radio" aria-checked={rating === star}
                aria-label={`${star} / 5`} className={star <= rating ? 'star-filled' : 'star-empty'}
                onClick={() => setRating(star)}>★</button>
            ))}
          </div>
          <FormField id={`patient-review-${review.id}`} label={t('reviewComment')}>
            <textarea id={`patient-review-${review.id}`} className="form-control" rows="3" maxLength="1000"
              value={comment} onChange={(event) => setComment(event.target.value)} />
          </FormField>
          <div className="d-flex gap-2 flex-wrap">
            <button type="button" className="btn btn-teal btn-sm" disabled={busy} onClick={save}>
              {busy ? t('pleaseWait') : t('updateReview')}
            </button>
            <button type="button" className="btn btn-outline-teal btn-sm" disabled={busy}
              onClick={() => setEditing(false)}>{t('back')}</button>
          </div>
        </>
      ) : (
        <>
          {review.comment && <p className="mb-2">{review.comment}</p>}
          <div className="d-flex gap-2 flex-wrap">
            <button type="button" className="btn btn-outline-teal btn-sm" onClick={() => setEditing(true)}>
              {t('editReview')}
            </button>
            <button type="button" className="btn btn-outline-danger btn-sm" disabled={busy} onClick={remove}>
              {t('deleteReview')}
            </button>
          </div>
        </>
      )}
    </article>
  )
}

export function PatientDashboardPage() {
  const { t } = useTranslation()
  const { user, setUser } = useAuth()
  const reviews = useLoad(async () => (await api.get('/patient/reviews')).data.data)
  const [info, setInfo] = useState({ name: user?.name || '', phone: user?.phone || '' })
  const [passwordForm, setPasswordForm] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [infoMessage, setInfoMessage] = useState('')
  const [infoNotice, setInfoNotice] = useState('')
  const [passwordMessage, setPasswordMessage] = useState('')
  const [passwordNotice, setPasswordNotice] = useState('')
  const [busy, setBusy] = useState(false)

  if (!user) return null

  const saveInfo = async (event) => {
    event.preventDefault()
    setBusy(true); setInfoMessage(''); setInfoNotice('')
    try {
      const response = await api.put('/me', { name: info.name, phone: info.phone || null })
      setUser(response.data.data)
      setInfoNotice(t('informationSaved'))
    } catch (err) {
      setInfoMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusy(false)
    }
  }

  const savePassword = async (event) => {
    event.preventDefault()
    setBusy(true); setPasswordMessage(''); setPasswordNotice('')
    try {
      await api.post('/auth/change-password', passwordForm)
      setPasswordForm({ current_password: '', password: '', password_confirmation: '' })
      setPasswordNotice(t('passwordChanged'))
    } catch (err) {
      setPasswordMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusy(false)
    }
  }

  const updatePassword = (field) => (event) => setPasswordForm(
    (current) => ({ ...current, [field]: event.target.value }),
  )

  return (
    <main className="container public-page">
      <h1>{t('patientDashboard')}</h1>
      <p className="fs-5">{t('welcome')}, {user.name}</p>
      <p><Link className="btn btn-teal" to="/doctors">{t('browseDoctors')}</Link></p>

      <PatientAppointmentsSection />

      <NotificationsSection />

      <section className="admin-card">
        <h2 className="admin-title">{t('myInformation')}</h2>
        <FormAlert message={infoMessage} />
        {infoNotice && <div className="alert alert-success" role="status">{infoNotice}</div>}
        <form onSubmit={saveInfo} noValidate>
          <FormField id="patient-name" label={t('name')}>
            <input id="patient-name" className="form-control" value={info.name} required
              onChange={(event) => setInfo({ ...info, name: event.target.value })} />
          </FormField>
          <FormField id="patient-email" label={t('accountEmail')}>
            <input id="patient-email" className="form-control" value={user.email} disabled />
          </FormField>
          <FormField id="patient-phone" label={t('phoneOptional')}>
            <input id="patient-phone" className="form-control" value={info.phone}
              onChange={(event) => setInfo({ ...info, phone: event.target.value })} />
          </FormField>
          <button type="submit" className="btn btn-teal" disabled={busy}>
            {busy ? t('pleaseWait') : t('saveInformation')}
          </button>
        </form>
      </section>

      <section className="admin-card">
        <h2 className="admin-title">{t('myReviews')}</h2>
        <FormAlert message={reviews.error} />
        {reviews.loading ? <p role="status">{t('loading')}</p>
          : !reviews.data?.data?.length ? <p className="mb-0">{t('noReviews')}</p>
            : reviews.data.data.map((review) => (
              <PatientReviewEditor key={review.id} review={review} onChanged={reviews.reload} />
            ))}
      </section>

      <section className="admin-card">
        <h2 className="admin-title">{t('changePassword')}</h2>
        <FormAlert message={passwordMessage} />
        {passwordNotice && <div className="alert alert-success" role="status">{passwordNotice}</div>}
        <form onSubmit={savePassword} noValidate>
          <FormField id="patient-current-password" label={t('currentPassword')}>
            <input id="patient-current-password" type="password" className="form-control"
              autoComplete="current-password" value={passwordForm.current_password}
              onChange={updatePassword('current_password')} required />
          </FormField>
          <FormField id="patient-new-password" label={t('newPassword')}>
            <input id="patient-new-password" type="password" className="form-control"
              autoComplete="new-password" value={passwordForm.password}
              onChange={updatePassword('password')} required />
          </FormField>
          <FormField id="patient-confirm-password" label={t('passwordConfirmation')}>
            <input id="patient-confirm-password" type="password" className="form-control"
              autoComplete="new-password" value={passwordForm.password_confirmation}
              onChange={updatePassword('password_confirmation')} required />
          </FormField>
          <button type="submit" className="btn btn-teal" disabled={busy}>
            {busy ? t('pleaseWait') : t('changePassword')}
          </button>
        </form>
      </section>

      <DeleteAccountCard />
    </main>
  )
}
