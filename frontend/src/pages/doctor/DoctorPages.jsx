import { useCallback, useEffect, useState } from 'react'
import { Link, NavLink, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../../api/client'
import FormField, { FormAlert } from '../../components/FormField'
import DeleteAccountCard from '../../components/DeleteAccountCard'
import CityTypeahead from '../../components/CityTypeahead'
import SpecializationTypeahead from '../../components/SpecializationTypeahead'
import PaymentAccountBox from '../../components/PaymentAccountBox'
import ClinicLocationFields from '../../components/ClinicLocationFields'
import { locationErrorKey, locationPayload } from '../../utils/clinicLocation'
import { DoctorAppointmentsSection, NotificationsSection } from '../../components/Appointments'
import { LiveBadge } from '../../components/LiveBadge'
import {
  IMAGE_ACCEPT, VIDEO_ACCEPT, isImageFile, isVideoFile,
  browserCanShowImage, browserCanPlayVideo,
} from '../../utils/media'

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

function useDashboard() {
  return useLoad(async () => (await api.get('/doctor/dashboard')).data.data)
}

function formatDate(value, language) {
  if (!value) return '-'
  return new Date(value).toLocaleDateString(language === 'ur' ? 'ur-PK' : 'en-GB', {
    day: 'numeric', month: 'short', year: 'numeric',
  })
}

function internationalPhone(phone) {
  const digits = String(phone || '').replace(/\D/g, '')
  if (digits.startsWith('92')) return digits
  if (digits.startsWith('0')) return `92${digits.slice(1)}`
  return digits
}

function ContactAdmin({ phone }) {
  const { t } = useTranslation()
  const intl = internationalPhone(phone)
  return (
    <div className="d-flex flex-wrap gap-2 mt-3">
      <a className="btn btn-teal" href={`tel:+${intl}`}>{t('callAdmin')}: <span dir="ltr">{phone}</span></a>
      <a className="btn btn-outline-teal" href={`https://wa.me/${intl}`} target="_blank" rel="noreferrer">
        {t('whatsappAdmin')}
      </a>
    </div>
  )
}

/** Admin message, expiry reminder aur grace warning ke top banners. */
function Banners({ dashboard, reload }) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const sub = dashboard.subscription
  const adminMessages = (dashboard.banner_messages || [])
    .filter((m) => m.type === 'admin' || m.type === 'renewal_rejected')

  const markRead = async (id) => {
    await api.post(`/doctor/messages/${id}/read`)
    reload()
  }

  return (
    <>
      {adminMessages.map((message) => (
        <div key={message.id} className="alert alert-info doctor-banner" role="status">
          <p className="mb-2">{ur && message.message_ur ? message.message_ur : message.message_en}</p>
          <div className="d-flex flex-wrap gap-2">
            <Link className="btn btn-teal btn-sm" to="/doctor/resubscription">{t('resubscription')}</Link>
            <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => markRead(message.id)}>
              {t('markRead')}
            </button>
          </div>
        </div>
      ))}
      {dashboard.pending_renewal && (
        <div className="alert alert-info doctor-banner" role="status">{t('pendingRenewalText')}</div>
      )}
      {!dashboard.pending_renewal && sub.computed_status === 'expiring_soon' && (
        <div className="alert alert-warning doctor-banner" role="alert">
          <strong>{t('expiryReminderTitle')}</strong>
          <p className="mb-2">{t('expiryReminderText', { days: sub.remaining_days })}</p>
          <Link className="btn btn-teal btn-sm" to="/doctor/resubscription">{t('renewNow')}</Link>
        </div>
      )}
      {!dashboard.pending_renewal && sub.computed_status === 'grace_period' && (
        <div className="alert alert-danger doctor-banner" role="alert">
          <strong>{t('graceWarningTitle')}</strong>
          <p className="mb-2">{t('graceWarningText', { days: sub.grace_remaining_days })}</p>
          <Link className="btn btn-danger btn-sm" to="/doctor/resubscription">{t('renewNow')}</Link>
        </div>
      )}
    </>
  )
}

function StatusScreen({ dashboard }) {
  const { t } = useTranslation()
  const doctor = dashboard.doctor
  const sub = dashboard.subscription

  if (sub.is_locked) {
    return (
      <div className="admin-card text-center">
        <h2>{t('lockedTitle')}</h2>
        <p>{t('lockedText')}</p>
        <p className="fw-bold">{t('contactAdmin')}: <span dir="ltr">{dashboard.admin_contact_phone}</span></p>
        <div className="d-flex flex-wrap gap-2 justify-content-center">
          <Link className="btn btn-teal" to="/doctor/resubscription">{t('resubscription')}</Link>
          <Link className="btn btn-outline-teal" to="/doctor/messages">{t('adminMessages')}</Link>
        </div>
        <div className="d-flex justify-content-center">
          <ContactAdmin phone={dashboard.admin_contact_phone} />
        </div>
      </div>
    )
  }
  if (doctor.status === 'pending') {
    return (
      <div className="alert alert-warning" role="status">
        <strong>{t('underReview')}</strong>
        <p className="mb-0 mt-2">{t('underReviewText')}</p>
      </div>
    )
  }
  if (doctor.status === 'rejected') {
    return (
      <div className="alert alert-danger" role="alert">
        <strong>{t('rejectedTitle')}</strong>
        {sub.rejection_reason && <p className="mb-0 mt-2">{t('rejectedReasonLabel')}: {sub.rejection_reason}</p>}
        <ContactAdmin phone={dashboard.admin_contact_phone} />
      </div>
    )
  }
  if (doctor.status === 'suspended') {
    return (
      <div className="alert alert-danger" role="alert">
        <strong>{t('suspendedTitle')}</strong>
        <p className="mb-0 mt-2">{t('suspendedText')}</p>
        <ContactAdmin phone={dashboard.admin_contact_phone} />
      </div>
    )
  }
  return null
}

function DoctorLayout({ title, dashboard, children }) {
  const { t } = useTranslation()
  const approved = dashboard?.doctor?.status === 'approved'
  const links = approved ? [
    ['/doctor/dashboard', 'dashboardNav'], ['/doctor/appointments', 'appointmentsNav'],
    ['/doctor/profile', 'profileNav'],
    ['/doctor/availability', 'availabilityNav'], ['/doctor/media', 'mediaNav'],
    ['/doctor/reviews', 'reviewsNav'], ['/doctor/messages', 'messagesNav'],
    ['/doctor/resubscription', 'resubscription'], ['/doctor/password', 'passwordNav'],
  ] : [
    ['/doctor/dashboard', 'dashboardNav'], ['/doctor/messages', 'messagesNav'],
    ['/doctor/resubscription', 'resubscription'], ['/doctor/password', 'passwordNav'],
  ]
  return (
    <main className="container admin-page">
      <h1>{t('doctorDashboard')}</h1>
      <nav className="admin-nav" aria-label={t('doctorDashboard')}>
        {links.map(([to, key]) => (
          <NavLink key={to} to={to} className={({ isActive }) => (isActive ? 'active' : '')}>
            {t(key)}
            {key === 'messagesNav' && dashboard?.unread_messages_count > 0
              ? ` (${dashboard.unread_messages_count})` : ''}
          </NavLink>
        ))}
      </nav>
      <h2 className="admin-title">{title}</h2>
      {children}
    </main>
  )
}

/**
 * Aaj ki live availability ka bara toggle.
 * Maujooda haalat doctor profile ke live_status se aati hai
 * (available / unavailable / null = abhi set nahi ki).
 */
function LiveAvailabilityToggle() {
  const { t } = useTranslation()
  const profile = useLoad(async () => (await api.get('/doctor/profile')).data.data)
  const [liveStatus, setLiveStatus] = useState(undefined)
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')
  const current = liveStatus === undefined ? profile.data?.live_status : liveStatus

  const setAvailability = async (available) => {
    setBusy(true); setMessage(''); setNotice('')
    try {
      const response = await api.post('/doctor/live-availability', { available })
      const saved = response.data.data?.live_status
      setLiveStatus(saved === 'available' || saved === 'unavailable'
        ? saved : (available ? 'available' : 'unavailable'))
      setNotice(t('liveStatusSaved'))
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="admin-card">
      <h2 className="admin-title">{t('liveAvailabilityTitle')}</h2>
      <p className="text-muted">{t('liveAvailabilityText')}</p>
      <FormAlert message={message || profile.error} />
      {notice && <div className="alert alert-success" role="status">{notice}</div>}
      {profile.loading ? <p role="status">{t('loading')}</p> : (
        <>
          <p className="mb-3">
            {current === 'available' || current === 'unavailable'
              ? <LiveBadge liveStatus={current} />
              : <span className="text-muted fw-semibold">{t('liveStatusUnknown')}</span>}
          </p>
          <div className="live-toggle" role="group" aria-label={t('liveAvailabilityTitle')}>
            <button
              type="button"
              className={`btn ${current === 'available' ? 'btn-success' : 'btn-outline-success'}`}
              aria-pressed={current === 'available'}
              disabled={busy}
              onClick={() => setAvailability(true)}
            >
              ✓ {t('iAmAtClinicToday')}
            </button>
            <button
              type="button"
              className={`btn ${current === 'unavailable' ? 'btn-secondary' : 'btn-outline-secondary'}`}
              aria-pressed={current === 'unavailable'}
              disabled={busy}
              onClick={() => setAvailability(false)}
            >
              ✕ {t('iAmNotAtClinicToday')}
            </button>
          </div>
        </>
      )}
    </section>
  )
}

export function DoctorAppointmentsPage() {
  const { t } = useTranslation()
  const dashboard = useDashboard()
  if (dashboard.loading) {
    return <main className="container admin-page"><p role="status">{t('loading')}</p></main>
  }
  if (!dashboard.data) {
    return <main className="container admin-page"><FormAlert message={dashboard.error} /></main>
  }
  return (
    <DoctorLayout title={t('appointments')} dashboard={dashboard.data}>
      <Banners dashboard={dashboard.data} reload={dashboard.reload} />
      <StatusScreen dashboard={dashboard.data} />
      <LiveAvailabilityToggle />
      <DoctorAppointmentsSection />
      <NotificationsSection />
    </DoctorLayout>
  )
}

export function DoctorDashboardPage() {
  const { t, i18n } = useTranslation()
  const { data, error, loading, reload } = useDashboard()
  if (loading) return <main className="container admin-page"><p role="status">{t('loading')}</p></main>
  if (!data) return <main className="container admin-page"><FormAlert message={error} /></main>

  const doctor = data.doctor
  const sub = data.subscription
  const ur = i18n.language === 'ur'

  return (
    <DoctorLayout title={t('dashboard')} dashboard={data}>
      <Banners dashboard={data} reload={reload} />
      <StatusScreen dashboard={data} />
      {doctor.status === 'approved' && (
        <>
          <p className="fs-5">{t('welcome')}, {ur && doctor.name_ur ? doctor.name_ur : doctor.name}</p>
          <LiveAvailabilityToggle />
          <div className="row g-3">
            <div className="col-md-6">
              <div className="admin-card h-100">
                <h3>{t('profileCompleteness')}: {data.profile_completeness}%</h3>
                <div className="progress step-progress" role="progressbar"
                  aria-valuenow={data.profile_completeness} aria-valuemin="0" aria-valuemax="100">
                  <div className="progress-bar" style={{ width: `${data.profile_completeness}%` }} />
                </div>
                <p>{ur && doctor.specialization_ur ? doctor.specialization_ur : doctor.specialization}
                  {' · '}{ur && doctor.city_ur ? doctor.city_ur : doctor.city}</p>
                <Link className="btn btn-outline-teal btn-sm" to="/doctor/profile">{t('editProfile')}</Link>
              </div>
            </div>
            <div className="col-md-6">
              <div className="admin-card h-100">
                <h3>{t('subscriptionCard')}</h3>
                <dl className="row mb-2">
                  <dt className="col-6">{t('joiningDate')}</dt>
                  <dd className="col-6">{formatDate(sub.joining_date, i18n.language)}</dd>
                  <dt className="col-6">{t('endingDate')}</dt>
                  <dd className="col-6">{formatDate(sub.ending_date, i18n.language)}</dd>
                  <dt className="col-6">{t('graceEnds')}</dt>
                  <dd className="col-6">{formatDate(sub.grace_ends_at, i18n.language)}</dd>
                  <dt className="col-6">{t('remainingDays')}</dt>
                  <dd className="col-6 fw-bold">{sub.remaining_days ?? '-'}</dd>
                </dl>
                <Link className="btn btn-teal btn-sm" to="/doctor/resubscription">{t('resubscription')}</Link>
              </div>
            </div>
            <div className="col-6 col-md-4">
              <div className="admin-stat"><span>{data.rating_avg || 0} ★</span><small>{t('ratingAverage')}</small></div>
            </div>
            <div className="col-6 col-md-4">
              <div className="admin-stat"><span>{data.reviews_count}</span><small>{t('reviewsCount')}</small></div>
            </div>
            <div className="col-6 col-md-4">
              <div className="admin-stat"><span>{data.unread_messages_count}</span><small>{t('adminMessages')}</small></div>
            </div>
          </div>
          <div className="mt-3">
            <NotificationsSection />
          </div>
        </>
      )}
    </DoctorLayout>
  )
}

export function DoctorProfilePage() {
  const { t, i18n } = useTranslation()
  const dashboard = useDashboard()
  const profile = useLoad(async () => (await api.get('/doctor/profile')).data.data)
  const lookups = useLoad(async () => {
    const [provinces, specializations] = await Promise.all([
      api.get('/provinces'), api.get('/specializations'),
    ])
    return {
      provinces: provinces.data.data,
      specializations: specializations.data.data,
    }
  })
  const [form, setForm] = useState(null)
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const values = form || profile.data
  const ur = i18n.language === 'ur'
  const label = (item) => (ur && item.name_ur ? item.name_ur : item.name_en)

  if (dashboard.loading || profile.loading) {
    return <main className="container admin-page"><p>{t('loading')}</p></main>
  }
  if (!values) return <main className="container admin-page"><FormAlert message={profile.error} /></main>

  const update = (field) => (event) => {
    const value = event.target.type === 'checkbox' ? event.target.checked : event.target.value
    setForm({ ...values, [field]: value })
  }

  const onSubmit = async (event) => {
    event.preventDefault()
    const locationProblem = locationErrorKey(values.latitude, values.longitude)
    if (locationProblem) {
      setErrors({ latitude: [t(locationProblem)] })
      setMessage(t(locationProblem))
      return
    }
    setBusy(true); setErrors({}); setMessage(''); setNotice('')
    try {
      const payload = {
        ...locationPayload(values.latitude, values.longitude),
        name: values.name, name_ur: values.name_ur || null, phone: values.phone,
        specialization_id: values.specialization_id ? Number(values.specialization_id) : null,
        specialization_name: (values.specialization_name ?? values.specialization ?? '').trim() || null,
        qualifications: values.qualifications,
        pmdc_number: values.pmdc_number || null, experience_years: Number(values.experience_years),
        clinic_name: values.clinic_name || null, address: values.address,
        city_id: values.city_id ? Number(values.city_id) : null,
        city_name: values.city_id ? null : (values.city_name || values.city || '').trim(),
        province_id: Number(values.province_id),
        fee: values.fee === '' || values.fee === null ? null : Number(values.fee),
        about: values.about, about_ur: values.about_ur || null,
        consultation_in_clinic: Boolean(values.consultation_in_clinic),
        consultation_online: Boolean(values.consultation_online),
      }
      const response = await api.put('/doctor/profile', payload)
      setForm({ ...response.data.data, city_name: response.data.data.city, specialization_name: response.data.data.specialization })
      setNotice(t('profileSaved'))
    } catch (err) {
      const extracted = extractErrors(err, t('genericError'))
      setErrors(extracted.fields); setMessage(extracted.message)
    } finally { setBusy(false) }
  }


  return (
    <DoctorLayout title={t('editProfile')} dashboard={dashboard.data}>
      <FormAlert message={message} />
      {notice && <div className="alert alert-success" role="status">{notice}</div>}
      <form className="admin-card" onSubmit={onSubmit} noValidate>
        <div className="row">
          <div className="col-md-6">
            <FormField id="doc-name" label={t('name')} error={errors.name}>
              <input id="doc-name" className="form-control" value={values.name || ''} onChange={update('name')} required />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="doc-name-ur" label={t('nameUr')} error={errors.name_ur}>
              <input id="doc-name-ur" className="form-control" value={values.name_ur || ''} onChange={update('name_ur')} />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="doc-email" label={t('email')}>
              <input id="doc-email" className="form-control" value={values.email || ''} disabled readOnly />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="doc-phone" label={t('phone')} error={errors.phone}>
              <input id="doc-phone" className="form-control" value={values.phone || ''} onChange={update('phone')} required />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="doc-spec" label={t('specialization')}
              error={errors.specialization_name || errors.specialization_id}>
              <SpecializationTypeahead
                id="doc-spec"
                options={lookups.data?.specializations || []}
                value={values.specialization_id}
                text={values.specialization_name ?? values.specialization ?? ''}
                onSelect={(item, typed) => setForm({
                  ...values,
                  specialization_id: item ? item.id : '',
                  specialization_name: typed,
                })}
              />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="doc-qual" label={t('qualifications')} error={errors.qualifications}>
              <input id="doc-qual" className="form-control" value={values.qualifications || ''}
                onChange={update('qualifications')} required />
            </FormField>
          </div>
          <div className="col-md-4">
            <FormField id="doc-pmdc" label={t('pmdcNumber')} error={errors.pmdc_number}>
              <input id="doc-pmdc" className="form-control" value={values.pmdc_number || ''} onChange={update('pmdc_number')} />
            </FormField>
          </div>
          <div className="col-md-4">
            <FormField id="doc-exp" label={t('experienceYears')} error={errors.experience_years}>
              <input id="doc-exp" type="number" min="0" max="70" className="form-control"
                value={values.experience_years ?? ''} onChange={update('experience_years')} required />
            </FormField>
          </div>
          <div className="col-md-4">
            <FormField id="doc-fee" label={t('consultationFee')} error={errors.fee}>
              <input id="doc-fee" type="number" min="0" className="form-control"
                value={values.fee ?? ''} onChange={update('fee')} />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="doc-clinic" label={t('clinicName')} error={errors.clinic_name}>
              <input id="doc-clinic" className="form-control" value={values.clinic_name || ''} onChange={update('clinic_name')} />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="doc-address" label={t('address')} error={errors.address}>
              <input id="doc-address" className="form-control" value={values.address || ''} onChange={update('address')} required />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="doc-city" label={t('city')} error={errors.city_id || errors.city_name}>
              <CityTypeahead
                id="doc-city"
                value={values.city_id}
                text={values.city_name ?? values.city ?? ''}
                onSelect={(city, typed) => setForm({
                  ...values,
                  city_id: city ? city.id : '',
                  city_name: typed,
                  ...(city ? { province_id: String(city.province_id) } : {}),
                })}
              />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="doc-province" label={t('province')} error={errors.province_id}>
              <select id="doc-province" className="form-select" value={values.province_id || ''}
                onChange={update('province_id')} required>
                {(lookups.data?.provinces || []).map((item) => (
                  <option key={item.id} value={item.id}>{label(item)}</option>
                ))}
              </select>
            </FormField>
          </div>
        </div>
        <ClinicLocationFields
          idPrefix="doc"
          latitude={values.latitude ?? ''}
          longitude={values.longitude ?? ''}
          errors={errors}
          onChange={(latitude, longitude) => setForm({ ...values, latitude, longitude })}
        />
        <FormField id="doc-about" label={t('aboutDoctor')} error={errors.about}>
          <textarea id="doc-about" className="form-control" rows="4" maxLength="1000"
            value={values.about || ''} onChange={update('about')} required />
        </FormField>
        <FormField id="doc-about-ur" label={t('aboutUr')} error={errors.about_ur}>
          <textarea id="doc-about-ur" className="form-control" rows="4" maxLength="1000"
            value={values.about_ur || ''} onChange={update('about_ur')} />
        </FormField>
        <fieldset className="mb-3">
          <legend className="form-label fw-semibold">{t('consultationOptions')}</legend>
          <label className="form-check form-check-inline">
            <input type="checkbox" className="form-check-input"
              checked={Boolean(values.consultation_in_clinic)} onChange={update('consultation_in_clinic')} />
            <span className="form-check-label">{t('inClinic')}</span>
          </label>
          <label className="form-check form-check-inline">
            <input type="checkbox" className="form-check-input"
              checked={Boolean(values.consultation_online)} onChange={update('consultation_online')} />
            <span className="form-check-label">{t('online')}</span>
          </label>
          {errors.consultation_in_clinic && (
            <div className="invalid-feedback d-block" role="alert">{errors.consultation_in_clinic[0]}</div>
          )}
        </fieldset>
        <button type="submit" className="btn btn-teal" disabled={busy}>
          {busy ? t('pleaseWait') : t('saveProfile')}
        </button>
      </form>
    </DoctorLayout>
  )
}

export function DoctorAvailabilityPage() {
  const { t } = useTranslation()
  const dashboard = useDashboard()
  const profile = useLoad(async () => (await api.get('/doctor/profile')).data.data)
  const [days, setDays] = useState(null)
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)

  const currentDays = days || DAY_ORDER.map((day) => ({
    day,
    slots: (profile.data?.availabilities || [])
      .filter((slot) => slot.day_of_week === day)
      .map((slot) => ({ start_time: slot.start_time, end_time: slot.end_time })),
  }))

  if (dashboard.loading || profile.loading) {
    return <main className="container admin-page"><p>{t('loading')}</p></main>
  }
  if (!profile.data) return <main className="container admin-page"><FormAlert message={profile.error} /></main>

  const setSlot = (dayIndex, slotIndex, field, value) => {
    const next = currentDays.map((item) => ({ ...item, slots: item.slots.map((s) => ({ ...s })) }))
    next[dayIndex].slots[slotIndex][field] = value
    setDays(next)
  }
  const addSlot = (dayIndex) => {
    const next = currentDays.map((item) => ({ ...item, slots: [...item.slots] }))
    next[dayIndex].slots.push({ start_time: '09:00', end_time: '13:00' })
    setDays(next)
  }
  const removeSlot = (dayIndex, slotIndex) => {
    const next = currentDays.map((item) => ({ ...item, slots: [...item.slots] }))
    next[dayIndex].slots.splice(slotIndex, 1)
    setDays(next)
  }

  const onSubmit = async (event) => {
    event.preventDefault()
    setBusy(true); setMessage(''); setNotice('')
    const availability = currentDays.flatMap((item) => item.slots.map((slot) => ({
      day_of_week: item.day, start_time: slot.start_time, end_time: slot.end_time, is_active: true,
    })))
    try {
      await api.put('/doctor/availability', { availability })
      setNotice(t('availabilitySaved'))
    } catch (err) {
      const extracted = extractErrors(err, t('genericError'))
      const first = Object.values(extracted.fields)[0]?.[0]
      setMessage(first || extracted.message)
    } finally { setBusy(false) }
  }

  return (
    <DoctorLayout title={t('availability')} dashboard={dashboard.data}>
      <FormAlert message={message} />
      {notice && <div className="alert alert-success" role="status">{notice}</div>}
      <form className="admin-card" onSubmit={onSubmit}>
        {currentDays.map((item, dayIndex) => (
          <div key={item.day} className="availability-day">
            <strong>{t(DAY_KEYS[item.day])}</strong>
            <div className="availability-slots">
              {item.slots.map((slot, slotIndex) => (
                <div key={slotIndex} className="availability-slot">
                  <input type="time" className="form-control" value={slot.start_time}
                    aria-label={`${t(DAY_KEYS[item.day])} start`}
                    onChange={(e) => setSlot(dayIndex, slotIndex, 'start_time', e.target.value)} required />
                  <span>–</span>
                  <input type="time" className="form-control" value={slot.end_time}
                    aria-label={`${t(DAY_KEYS[item.day])} end`}
                    onChange={(e) => setSlot(dayIndex, slotIndex, 'end_time', e.target.value)} required />
                  <button type="button" className="btn btn-outline-danger btn-sm"
                    onClick={() => removeSlot(dayIndex, slotIndex)}>{t('removeSlot')}</button>
                </div>
              ))}
              <button type="button" className="btn btn-outline-teal btn-sm" onClick={() => addSlot(dayIndex)}>
                {t('addSlot')}
              </button>
            </div>
          </div>
        ))}
        <button type="submit" className="btn btn-teal mt-2" disabled={busy}>
          {busy ? t('pleaseWait') : t('saveAvailability')}
        </button>
      </form>
    </DoctorLayout>
  )
}

function MediaCard({ type, labelKey, currentUrl, isVideo, maxMb, onChanged }) {
  const { t } = useTranslation()
  const [file, setFile] = useState(null)
  const [preview, setPreview] = useState('')
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [inputKey, setInputKey] = useState(0)

  const clearSelected = () => {
    if (preview) URL.revokeObjectURL(preview)
    setFile(null); setPreview(''); setMessage('')
    setInputKey((current) => current + 1)
  }

  const choose = (event) => {
    const selected = event.target.files?.[0]
    setMessage(''); setNotice('')
    if (!selected) return
    if (isVideo && !isVideoFile(selected)) { setMessage(t('errVideoType')); return }
    if (!isVideo && !isImageFile(selected)) {
      setMessage(t('errImageType')); return
    }
    if (selected.size > maxMb * 1024 * 1024) {
      setMessage(isVideo ? t('errVideoSize') : t('errImageSize', { max: maxMb })); return
    }
    const url = URL.createObjectURL(selected)
    if (isVideo) {
      const video = document.createElement('video')
      video.preload = 'metadata'
      video.onloadedmetadata = () => {
        if (video.duration > 15.1) {
          setMessage(t('errVideoDuration')); URL.revokeObjectURL(url); return
        }
        setFile(selected); setPreview(url)
      }
      // Browser duration na parh sakay to reject nahi, server check karega.
      video.onerror = () => { setFile(selected); setPreview(url) }
      video.src = url
      return
    }
    setFile(selected); setPreview(url)
  }

  const upload = async () => {
    if (!file) return
    setBusy(true); setMessage(''); setNotice('')
    try {
      const payload = new FormData()
      payload.append('file', file)
      await api.post(`/doctor/media/${type}`, payload)
      clearSelected(); setNotice(t('mediaSaved'))
      onChanged()
    } catch (err) {
      const extracted = extractErrors(err, t('genericError'))
      setMessage(extracted.fields.file?.[0] || extracted.message)
    } finally { setBusy(false) }
  }

  const remove = async () => {
    setBusy(true); setMessage(''); setNotice('')
    try {
      await api.delete(`/doctor/media/${type}`)
      setNotice(t('mediaRemoved'))
      onChanged()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally { setBusy(false) }
  }

  const shown = preview || currentUrl
  return (
    <div className="col-md-4">
      <div className="admin-card h-100">
        <h3 className="h5">{t(labelKey)}</h3>
        <FormAlert message={message} />
        {notice && <div className="alert alert-success" role="status">{notice}</div>}
        {shown && (isVideo
          ? (browserCanPlayVideo(file?.name || currentUrl)
            ? (
              <span className="file-preview-wrap">
                <video className="upload-preview" src={shown} controls preload="metadata" />
                {file && (
                  <button type="button" className="file-remove-btn" onClick={clearSelected}
                    aria-label={`${t('removeFile')}: ${t(labelKey)}`}>
                    <span aria-hidden="true">✕</span> {t('removeFile')}
                  </button>
                )}
              </span>
            )
            : <p><a href={shown} target="_blank" rel="noreferrer">{t('openFile')}</a>
              <small className="text-muted d-block">{t('mediaNotPlayable')}</small></p>)
          : (browserCanShowImage(file?.name || currentUrl)
            ? (
              <span className="file-preview-wrap">
                <img className="upload-preview" src={shown} alt="" />
                {file && (
                  <button type="button" className="file-remove-btn" onClick={clearSelected}
                    aria-label={`${t('removeFile')}: ${t(labelKey)}`}>
                    <span aria-hidden="true">✕</span> {t('removeFile')}
                  </button>
                )}
              </span>
            )
            : <p><a href={shown} target="_blank" rel="noreferrer">{t('openFile')}</a>
              <small className="text-muted d-block">{t('mediaNotPlayable')}</small></p>))}
        {file && <small className="text-muted d-block mt-1">{file.name}</small>}
        {file && !(shown && (isVideo
          ? browserCanPlayVideo(file.name) : browserCanShowImage(file.name))) && (
          <span className="file-remove-row d-block">
            <button type="button" className="file-remove-btn" onClick={clearSelected}
              aria-label={`${t('removeFile')}: ${t(labelKey)}`}>
              <span aria-hidden="true">✕</span> {t('removeFile')}
            </button>
          </span>
        )}
        <input key={inputKey} type="file" className="form-control mt-2" aria-label={t(labelKey)}
          accept={isVideo ? VIDEO_ACCEPT : IMAGE_ACCEPT} onChange={choose} />
        <div className="d-flex gap-2 mt-2">
          <button type="button" className="btn btn-teal btn-sm" disabled={busy || !file} onClick={upload}>
            {t('changeMedia')}
          </button>
          {currentUrl && (
            <button type="button" className="btn btn-outline-danger btn-sm" disabled={busy} onClick={remove}>
              {t('removeMedia')}
            </button>
          )}
        </div>
      </div>
    </div>
  )
}

export function DoctorMediaPage() {
  const { t } = useTranslation()
  const dashboard = useDashboard()
  const profile = useLoad(async () => (await api.get('/doctor/profile')).data.data)
  if (dashboard.loading || profile.loading) {
    return <main className="container admin-page"><p>{t('loading')}</p></main>
  }
  if (!profile.data) return <main className="container admin-page"><FormAlert message={profile.error} /></main>
  return (
    <DoctorLayout title={t('media')} dashboard={dashboard.data}>
      <div className="row g-3">
        <MediaCard type="profile_picture" labelKey="profilePicture" maxMb={2}
          currentUrl={profile.data.profile_image_url} onChanged={profile.reload} />
        <MediaCard type="clinic_image" labelKey="clinicImage" maxMb={5}
          currentUrl={profile.data.clinic_image_url} onChanged={profile.reload} />
        <MediaCard type="clinic_video" labelKey="clinicVideo" maxMb={10} isVideo
          currentUrl={profile.data.clinic_video_url} onChanged={profile.reload} />
      </div>
    </DoctorLayout>
  )
}

export function DoctorPasswordPage() {
  const { t } = useTranslation()
  const dashboard = useDashboard()
  const [form, setForm] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  const onSubmit = async (event) => {
    event.preventDefault()
    setBusy(true); setErrors({}); setMessage(''); setNotice('')
    try {
      await api.post('/auth/change-password', form)
      setForm({ current_password: '', password: '', password_confirmation: '' })
      setNotice(t('passwordChanged'))
    } catch (err) {
      const extracted = extractErrors(err, t('genericError'))
      setErrors(extracted.fields); setMessage(extracted.message)
    } finally { setBusy(false) }
  }

  return (
    <DoctorLayout title={t('changePassword')} dashboard={dashboard.data}>
      <FormAlert message={message} />
      {notice && <div className="alert alert-success" role="status">{notice}</div>}
      <form className="admin-card" onSubmit={onSubmit} noValidate>
        <FormField id="current-password" label={t('currentPassword')} error={errors.current_password}>
          <input id="current-password" type="password" className="form-control" autoComplete="current-password"
            value={form.current_password} onChange={update('current_password')} required />
        </FormField>
        <FormField id="new-password" label={t('newPassword')} error={errors.password}>
          <input id="new-password" type="password" className="form-control" autoComplete="new-password"
            value={form.password} onChange={update('password')} required />
        </FormField>
        <FormField id="confirm-password" label={t('passwordConfirmation')} error={errors.password_confirmation}>
          <input id="confirm-password" type="password" className="form-control" autoComplete="new-password"
            value={form.password_confirmation} onChange={update('password_confirmation')} required />
        </FormField>
        <button type="submit" className="btn btn-teal" disabled={busy}>
          {busy ? t('pleaseWait') : t('changePassword')}
        </button>
      </form>
      <DeleteAccountCard />
    </DoctorLayout>
  )
}

export function DoctorMessagesPage() {
  const { t, i18n } = useTranslation()
  const dashboard = useDashboard()
  const messages = useLoad(async () => (await api.get('/doctor/messages')).data.data)
  const ur = i18n.language === 'ur'

  const markRead = async (id) => {
    await api.post(`/doctor/messages/${id}/read`)
    messages.reload(); dashboard.reload()
  }
  const markAll = async () => {
    await api.post('/doctor/messages/read-all')
    messages.reload(); dashboard.reload()
  }

  return (
    <DoctorLayout title={t('adminMessages')} dashboard={dashboard.data}>
      <FormAlert message={messages.error} />
      {messages.loading ? <p>{t('loading')}</p> : !messages.data?.length ? <p>{t('noMessages')}</p> : (
        <>
          <button type="button" className="btn btn-outline-teal btn-sm mb-3" onClick={markAll}>
            {t('markAllMessagesRead')}
          </button>
          {messages.data.map((message) => (
            <div key={message.id} className={`admin-card ${message.is_read ? '' : 'border border-warning'}`}>
              <p className="mb-1">{ur && message.message_ur ? message.message_ur : message.message_en}</p>
              <small className="text-muted">{formatDate(message.created_at, i18n.language)}</small>
              {!message.is_read && (
                <div className="mt-2">
                  <button type="button" className="btn btn-outline-teal btn-sm" onClick={() => markRead(message.id)}>
                    {t('markRead')}
                  </button>
                </div>
              )}
            </div>
          ))}
        </>
      )}
    </DoctorLayout>
  )
}

export function DoctorReviewsPage() {
  const { t, i18n } = useTranslation()
  const dashboard = useDashboard()
  const reviews = useLoad(async () => (await api.get('/doctor/reviews')).data.data)
  return (
    <DoctorLayout title={t('myReviews')} dashboard={dashboard.data}>
      <FormAlert message={reviews.error} />
      {reviews.loading ? <p>{t('loading')}</p> : !reviews.data?.data?.length ? <p>{t('noReviews')}</p> : (
        reviews.data.data.map((review) => (
          <div key={review.id} className="admin-card">
            <strong>{review.patient_name}</strong>
            {review.is_verified && <> <span className="badge verified-badge">✓ {t('verifiedPatient')}</span></>}
            {' · '}{'★'.repeat(review.rating)}{'☆'.repeat(5 - review.rating)}
            <p className="mb-1">{review.comment || ''}</p>
            <small className="text-muted">{formatDate(review.created_at, i18n.language)}</small>
          </div>
        ))
      )}
    </DoctorLayout>
  )
}

export function DoctorResubscriptionPage() {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const dashboard = useDashboard()
  const details = useLoad(async () => (await api.get('/doctor/resubscription')).data.data)
  const [method, setMethod] = useState('')
  const [file, setFile] = useState(null)
  const [preview, setPreview] = useState('')
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [inputKey, setInputKey] = useState(0)

  if (dashboard.loading || details.loading) {
    return <main className="container admin-page"><p>{t('loading')}</p></main>
  }
  if (!details.data) return <main className="container admin-page"><FormAlert message={details.error} /></main>

  const data = details.data
  const selected = data.methods.find((item) => item.key === method)
  const pending = data.pending_renewal

  const clearSelected = () => {
    if (preview) URL.revokeObjectURL(preview)
    setFile(null); setPreview(''); setMessage('')
    setInputKey((current) => current + 1)
  }

  const choose = (event) => {
    const selectedFile = event.target.files?.[0]
    setMessage('')
    if (!selectedFile) return
    if (!isImageFile(selectedFile)) {
      setMessage(t('errImageType')); return
    }
    if (selectedFile.size > 5 * 1024 * 1024) {
      setMessage(t('errImageSize', { max: 5 })); return
    }
    setFile(selectedFile)
    setPreview(URL.createObjectURL(selectedFile))
  }

  const onSubmit = async (event) => {
    event.preventDefault()
    if (!method) { setMessage(t('errPaymentMethod')); return }
    if (!file) { setMessage(t('selectScreenshot')); return }
    setBusy(true); setMessage(''); setNotice('')
    try {
      const payload = new FormData()
      payload.append('payment_method', method)
      payload.append('payment_screenshot', file)
      await api.post('/doctor/resubscription', payload)
      setNotice(t('resubscriptionSubmitted'))
      await details.reload()
      await dashboard.reload()
    } catch (err) {
      const extracted = extractErrors(err, t('genericError'))
      setMessage(extracted.fields.payment_screenshot?.[0] || extracted.message)
    } finally { setBusy(false) }
  }

  return (
    <DoctorLayout title={t('resubscription')} dashboard={dashboard.data}>
      <Banners dashboard={dashboard.data} reload={dashboard.reload} />
      <FormAlert message={message} />
      {notice && <div className="alert alert-success" role="status">{notice}</div>}
      <div className="admin-card">
        <p className="fs-5 fw-bold">{t('resubscriptionFee', { fee: data.fee })}</p>
        <dl className="row">
          <dt className="col-sm-4">{t('joiningDate')}</dt>
          <dd className="col-sm-8">{formatDate(data.subscription.joining_date, i18n.language)}</dd>
          <dt className="col-sm-4">{t('endingDate')}</dt>
          <dd className="col-sm-8">{formatDate(data.subscription.ending_date, i18n.language)}</dd>
          <dt className="col-sm-4">{t('remainingDays')}</dt>
          <dd className="col-sm-8">{data.subscription.remaining_days ?? '-'}</dd>
        </dl>

        {pending ? (
          <div className="alert alert-info" role="status">
            <strong>{t('resubscriptionPending')}</strong>
            <p className="mb-0 mt-1">{t('pendingRenewalText')}</p>
          </div>
        ) : (
          <form onSubmit={onSubmit} noValidate>
            <fieldset className="mb-3">
              <legend className="form-label fw-semibold">{t('selectPaymentMethod')}</legend>
              {data.methods.map((item) => (
                <label key={item.key} className="form-check form-check-inline">
                  <input type="radio" name="payment-method" className="form-check-input"
                    checked={method === item.key} onChange={() => setMethod(item.key)} />
                  <span className="form-check-label">{item.name}</span>
                </label>
              ))}
            </fieldset>
            <PaymentAccountBox method={selected} />
            <FormField id="renewal-screenshot" label={t('paymentScreenshot')}>
              <input key={inputKey} id="renewal-screenshot" type="file" className="form-control"
                accept={IMAGE_ACCEPT} onChange={choose} />
            </FormField>
            {preview && file && browserCanShowImage(file.name) && (
              <span className="file-preview-wrap mb-3">
                <img className="upload-preview" src={preview} alt={t('paymentScreenshot')} />
                <button type="button" className="file-remove-btn" onClick={clearSelected}
                  aria-label={`${t('removeFile')}: ${t('paymentScreenshot')}`}>
                  <span aria-hidden="true">✕</span> {t('removeFile')}
                </button>
              </span>
            )}
            {file && <small className="text-muted d-block mb-3">{file.name}</small>}
            {file && !browserCanShowImage(file.name) && (
              <span className="file-remove-row d-block mb-3">
                <button type="button" className="file-remove-btn" onClick={clearSelected}
                  aria-label={`${t('removeFile')}: ${t('paymentScreenshot')}`}>
                  <span aria-hidden="true">✕</span> {t('removeFile')}
                </button>
              </span>
            )}
            <div className="d-flex flex-wrap gap-2">
              <button type="submit" className="btn btn-teal" disabled={busy}>
                {busy ? t('pleaseWait') : t('submitResubscription')}
              </button>
              <button type="button" className="btn btn-outline-secondary"
                onClick={() => navigate('/doctor/dashboard')}>{t('back')}</button>
            </div>
          </form>
        )}
        <ContactAdmin phone={data.admin_contact_phone} />
      </div>
    </DoctorLayout>
  )
}
