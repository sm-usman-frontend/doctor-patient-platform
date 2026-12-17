import { useCallback, useEffect, useState } from 'react'
import { Link, NavLink, useNavigate, useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../../api/client'
import { useAuth } from '../../auth/AuthContext'
import FormField, { FormAlert } from '../../components/FormField'
import { AppointmentStatusBadge } from '../../components/Appointments'
import {
  formatAppointmentDate, formatPreferredTime, localizedText, normalizeList,
} from '../../utils/appointments'
import { browserCanShowImage, browserCanPlayVideo } from '../../utils/media'

const DAYS = ['daySunday', 'dayMonday', 'dayTuesday', 'dayWednesday', 'dayThursday', 'dayFriday', 'daySaturday']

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

export function AdminLayout({ title, children }) {
  const { t } = useTranslation()
  const links = [
    ['/admin', 'dashboard'], ['/admin/doctors', 'doctors'], ['/admin/appointments', 'appointments'],
    ['/admin/users', 'patients'],
    ['/admin/payments', 'pendingRenewals'], ['/admin/reviews', 'reviews'], ['/admin/notifications', 'notifications'],
    ['/admin/search-logs', 'searchLogs'], ['/admin/catalog', 'catalog'], ['/admin/settings', 'settings'],
  ]
  return (
    <main className="container admin-page">
      <h1>{t('adminPanel')}</h1>
      <nav className="admin-nav" aria-label={t('adminPanel')}>
        {links.map(([to, key]) => (
          <NavLink key={to} to={to} end={to === '/admin'}
            className={({ isActive }) => (isActive ? 'active' : '')}>{t(key)}</NavLink>
        ))}
      </nav>
      <h2 className="admin-title">{title}</h2>
      {children}
    </main>
  )
}

function StatusBadge({ status }) {
  const { t } = useTranslation()
  const key = {
    pending: 'statusPending', approved: 'statusApproved', rejected: 'statusRejected',
    suspended: 'statusSuspended', expired: 'statusExpired', active: 'statusActive',
    verified: 'statusApproved', grace_period: 'statusGrace', expiring_soon: 'statusExpiring',
    locked: 'statusLocked', pending_renewal: 'statusPendingRenewal',
  }[status]
  return <span className={`badge status-${status}`}>{key ? t(key) : status}</span>
}

function DoctorTable({ doctors }) {
  const { t, i18n } = useTranslation()
  if (!doctors?.length) return <p>{t('noData')}</p>
  const ur = i18n.language === 'ur'
  return (
    <div className="table-responsive">
      <table className="table align-middle">
        <thead><tr>
          <th>{t('name')}</th><th>{t('specializationCity')}</th><th>{t('contact')}</th>
          <th>{t('status')}</th><th>{t('payment')}</th><th>{t('endingDate')}</th><th>{t('submitted')}</th><th></th>
        </tr></thead>
        <tbody>
          {doctors.map((doctor) => (
            <tr key={doctor.id}>
              <td>{ur && doctor.name_ur ? doctor.name_ur : doctor.name}</td>
              <td>{ur && doctor.specialization_ur ? doctor.specialization_ur : doctor.specialization}
                {' / '}{ur && doctor.city_ur ? doctor.city_ur : doctor.city}</td>
              <td>{doctor.phone}<br /><small>{doctor.email}</small></td>
              <td><StatusBadge status={doctor.status} /></td>
              <td>{doctor.payment_status ? <StatusBadge status={doctor.payment_status} /> : '-'}</td>
              <td>{doctor.subscription_ends_at ? new Date(doctor.subscription_ends_at).toLocaleDateString() : '-'}</td>
              <td>{doctor.submitted_at ? new Date(doctor.submitted_at).toLocaleDateString() : '-'}</td>
              <td><Link className="btn btn-outline-teal btn-sm" to={`/admin/doctors/${doctor.id}`}>{t('view')}</Link></td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

export function AdminLoginPage() {
  const { t } = useTranslation()
  const { login, logout } = useAuth()
  const navigate = useNavigate()
  const [form, setForm] = useState({ email: '', password: '' })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  const onSubmit = async (event) => {
    event.preventDefault()
    setBusy(true); setErrors({}); setMessage('')
    try {
      const user = await login(form.email, form.password)
      if (user.role !== 'admin') {
        await logout()
        setMessage(t('adminOnly'))
        return
      }
      navigate('/admin', { replace: true })
    } catch (error) {
      const extracted = extractErrors(error, t('genericError'))
      setErrors(extracted.fields); setMessage(extracted.message)
    } finally { setBusy(false) }
  }

  return (
    <main className="container auth-page"><div className="auth-card">
      <h1>{t('adminLogin')}</h1>
      <FormAlert message={message} />
      <form onSubmit={onSubmit} noValidate>
        <FormField id="admin-email" label={t('email')} error={errors.email}>
          <input id="admin-email" type="email" className="form-control" autoComplete="email"
            value={form.email} onChange={update('email')} required />
        </FormField>
        <FormField id="admin-password" label={t('password')} error={errors.password}>
          <input id="admin-password" type="password" className="form-control" autoComplete="current-password"
            value={form.password} onChange={update('password')} required />
        </FormField>
        <button type="submit" className="btn btn-teal w-100" disabled={busy}>
          {busy ? t('pleaseWait') : t('login')}
        </button>
      </form>
    </div></main>
  )
}

export function AdminDashboardPage() {
  const { t } = useTranslation()
  const stats = useLoad(async () => (await api.get('/admin/stats')).data.data)
  const pending = useLoad(async () => (await api.get('/admin/doctors', { params: { status: 'pending', per_page: 10 } })).data.data.data)
  const all = useLoad(async () => (await api.get('/admin/doctors', { params: { status: 'approved', per_page: 50 } })).data.data.data)
  const cards = [
    ['totalDoctors', 'total_doctors'], ['pendingDoctors', 'pending_doctors'],
    ['approvedDoctors', 'approved_doctors'], ['rejectedDoctors', 'rejected_doctors'],
    ['suspendedDoctors', 'suspended_doctors'], ['totalPatients', 'total_patients'],
    ['reviewsToday', 'reviews_today'], ['pendingPayments', 'pending_payments'],
    ['expiringSoon', 'expiring_soon_doctors'], ['gracePeriod', 'grace_period_doctors'],
    ['unreadNotifications', 'unread_notifications'],
  ]
  const now = Date.now()
  const expiring = (all.data || []).filter((d) => d.subscription_ends_at
    && new Date(d.subscription_ends_at) >= now && new Date(d.subscription_ends_at) <= now + 3 * 86400000)
  const grace = (all.data || []).filter((d) => d.subscription_status === 'grace_period'
    || (d.subscription_ends_at && new Date(d.subscription_ends_at) < now
      && d.grace_ends_at && new Date(d.grace_ends_at) >= now))

  return (
    <AdminLayout title={t('dashboard')}>
      <FormAlert message={stats.error} />
      {stats.loading ? <p role="status">{t('loading')}</p> : (
        <div className="row g-3">
          {cards.map(([label, key]) => (
            <div className="col-6 col-md-4 col-lg-3" key={key}>
              <div className="admin-stat"><span>{stats.data?.[key] ?? 0}</span><small>{t(label)}</small></div>
            </div>
          ))}
        </div>
      )}
      <h3 className="mt-4">{t('pendingList')}</h3>
      {pending.loading ? <p>{t('loading')}</p> : <DoctorTable doctors={pending.data} />}
      <h3 className="mt-4">{t('expiringList')}</h3>
      <DoctorTable doctors={expiring} />
      <h3 className="mt-4">{t('graceList')}</h3>
      <DoctorTable doctors={grace} />
    </AdminLayout>
  )
}

export function AdminDoctorsPage() {
  const { t } = useTranslation()
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const { data, error, loading } = useLoad(async () => (await api.get('/admin/doctors', {
    params: { status: status || undefined, search: search || undefined, page, per_page: 15 },
  })).data.data, [status, search, page])

  return (
    <AdminLayout title={t('doctors')}>
      <div className="row g-2 mb-3">
        <div className="col-md-4">
          <select className="form-select" value={status} aria-label={t('status')}
            onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
            <option value="">{t('allStatuses')}</option>
            {['pending', 'approved', 'rejected', 'suspended', 'expired'].map((s) => (
              <option key={s} value={s}>{s}</option>
            ))}
          </select>
        </div>
        <div className="col-md-8">
          <input className="form-control" placeholder={t('searchDoctors')} value={search}
            onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
        </div>
      </div>
      <FormAlert message={error} />
      {loading ? <p>{t('loading')}</p> : <DoctorTable doctors={data?.data} />}
      {data && data.last_page > 1 && (
        <div className="d-flex gap-2">
          <button type="button" className="btn btn-outline-teal" disabled={page <= 1}
            onClick={() => setPage(page - 1)}>{t('back')}</button>
          <button type="button" className="btn btn-outline-teal" disabled={page >= data.last_page}
            onClick={() => setPage(page + 1)}>{t('next')}</button>
        </div>
      )}
    </AdminLayout>
  )
}

function Screenshot({ paymentId }) {
  const { t } = useTranslation()
  const [url, setUrl] = useState('')
  const [zoom, setZoom] = useState(false)
  const [error, setError] = useState('')
  const [displayable, setDisplayable] = useState(true)
  useEffect(() => {
    let objectUrl = ''
    api.get(`/admin/payments/${paymentId}/screenshot`, { responseType: 'blob' })
      .then((response) => {
        objectUrl = URL.createObjectURL(response.data)
        setDisplayable(['image/jpeg', 'image/png', 'image/webp', 'image/gif',
          'image/bmp', 'image/svg+xml', 'image/avif'].includes(response.data.type))
        setUrl(objectUrl)
      })
      .catch((err) => setError(extractErrors(err, t('genericError')).message))
    return () => { if (objectUrl) URL.revokeObjectURL(objectUrl) }
  }, [paymentId, t])
  if (error) return <FormAlert message={error} />
  if (!url) return <p>{t('loading')}</p>
  if (!displayable) {
    return (
      <p>
        <a className="btn btn-outline-teal btn-sm" href={url} download>{t('openFile')}</a>
        <small className="text-muted d-block mt-1">{t('mediaNotPlayable')}</small>
      </p>
    )
  }
  return (
    <figure>
      <button type="button" className="screenshot-button" onClick={() => setZoom(!zoom)}
        aria-label={t('clickToZoom')}>
        <img src={url} alt={t('paymentScreenshotView')} className={zoom ? 'screenshot zoomed' : 'screenshot'} />
      </button>
      <figcaption>{t('clickToZoom')}</figcaption>
    </figure>
  )
}

export function AdminDoctorDetailPage() {
  const { t, i18n } = useTranslation()
  const { id } = useParams()
  const { data: doctor, error, loading, reload } = useLoad(
    async () => (await api.get(`/admin/doctors/${id}`)).data.data, [id])
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')
  const [reason, setReason] = useState('')
  const [info, setInfo] = useState('')
  const [renewalReason, setRenewalReason] = useState('')
  const [banner, setBanner] = useState('')
  const [bannerUr, setBannerUr] = useState('')
  const [busy, setBusy] = useState(false)
  const ur = i18n.language === 'ur'

  const act = async (action, payload) => {
    setBusy(true); setMessage(''); setNotice('')
    try {
      await api.post(`/admin/doctors/${id}/${action}`, payload)
      setNotice(t('actionDone'))
      await reload()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally { setBusy(false) }
  }

  const actPayment = async (paymentId, action, payload) => {
    setBusy(true); setMessage(''); setNotice('')
    try {
      await api.post(`/admin/payments/${paymentId}/${action}`, payload)
      setNotice(t('actionDone'))
      await reload()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally { setBusy(false) }
  }

  const removeMessage = async (messageId) => {
    setBusy(true); setMessage(''); setNotice('')
    try {
      await api.delete(`/admin/doctors/${id}/messages/${messageId}`)
      setNotice(t('actionDone'))
      await reload()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally { setBusy(false) }
  }

  if (loading) return <AdminLayout title={t('doctorDetail')}><p>{t('loading')}</p></AdminLayout>
  if (!doctor) return <AdminLayout title={t('doctorDetail')}><FormAlert message={error} /></AdminLayout>

  const screenshotPayment = doctor.payments?.find((p) => p.has_screenshot && p.status === 'pending' && p.type === 'renewal')
    || doctor.payments?.find((p) => p.has_screenshot && p.status === 'pending')
    || doctor.payments?.find((p) => p.has_screenshot)
  const date = (value) => (value ? new Date(value).toLocaleDateString() : '-')

  return (
    <AdminLayout title={t('doctorDetail')}>
      <Link to="/admin/doctors">{t('backToDoctors')}</Link>
      <FormAlert message={message || error} />
      {notice && <div className="alert alert-success" role="status">{notice}</div>}
      <div className="admin-card">
        <div className="d-flex flex-wrap gap-3 align-items-start">
          {doctor.profile_image_url && browserCanShowImage(doctor.profile_image_url) && <img className="doctor-photo" src={doctor.profile_image_url} alt="" loading="lazy" width="110" height="110" />}
          <div>
            <h3>{ur && doctor.name_ur ? doctor.name_ur : doctor.name} <StatusBadge status={doctor.status} /></h3>
            <p>{ur && doctor.specialization_ur ? doctor.specialization_ur : doctor.specialization}
              {' · '}{ur && doctor.city_ur ? doctor.city_ur : doctor.city}
              {doctor.pmdc_verified && <> · <span className="badge status-approved">{t('pmdcVerified')}</span></>}</p>
            <p>{doctor.phone} · {doctor.email}</p>
          </div>
        </div>
        <dl className="row review-list mt-3">
          <dt className="col-sm-3">{t('qualificationsLabel')}</dt><dd className="col-sm-9">{doctor.qualifications}</dd>
          <dt className="col-sm-3">{t('pmdcNumber')}</dt><dd className="col-sm-9">{doctor.pmdc_number || '-'}</dd>
          <dt className="col-sm-3">{t('experience')}</dt><dd className="col-sm-9">{doctor.experience_years} {t('years')}</dd>
          <dt className="col-sm-3">{t('clinic')}</dt><dd className="col-sm-9">{doctor.clinic_name || '-'}<br />{doctor.address}</dd>
          <dt className="col-sm-3">{t('fee')}</dt><dd className="col-sm-9">{doctor.fee ?? '-'}</dd>
          <dt className="col-sm-3">{t('inClinicOnline')}</dt>
          <dd className="col-sm-9">{doctor.consultation_in_clinic ? t('inClinic') : ''} {doctor.consultation_online ? t('online') : ''}</dd>
          <dt className="col-sm-3">{t('about')}</dt><dd className="col-sm-9">{ur && doctor.about_ur ? doctor.about_ur : doctor.about}</dd>
          <dt className="col-sm-3">{t('joiningDate')}</dt><dd className="col-sm-9">{date(doctor.subscription_started_at)}</dd>
          <dt className="col-sm-3">{t('endingDate')}</dt><dd className="col-sm-9">{date(doctor.subscription_ends_at)}</dd>
          <dt className="col-sm-3">{t('graceEnds')}</dt><dd className="col-sm-9">{date(doctor.grace_ends_at)}</dd>
          <dt className="col-sm-3">{t('submittedOn')}</dt><dd className="col-sm-9">{date(doctor.submitted_at)}</dd>
          {doctor.rejection_reason && (<>
            <dt className="col-sm-3">{t('rejectReason')}</dt><dd className="col-sm-9">{doctor.rejection_reason}</dd>
          </>)}
        </dl>

        <h4>{t('availabilityLabel')}</h4>
        {doctor.availabilities?.length ? (
          <ul>{doctor.availabilities.map((slot) => (
            <li key={slot.id}>{t(DAYS[slot.day_of_week])}: {slot.start_time} – {slot.end_time}</li>
          ))}</ul>
        ) : <p>{t('noData')}</p>}

        {doctor.clinic_image_url && (browserCanShowImage(doctor.clinic_image_url)
          ? <img className="clinic-media" src={doctor.clinic_image_url} alt="" loading="lazy" />
          : <p><a href={doctor.clinic_image_url} target="_blank" rel="noreferrer">{t('openFile')}</a></p>)}
        {doctor.clinic_video_url && (browserCanPlayVideo(doctor.clinic_video_url)
          ? <video className="clinic-media" src={doctor.clinic_video_url} controls preload="metadata" />
          : <p><a href={doctor.clinic_video_url} target="_blank" rel="noreferrer">{t('openFile')}</a></p>)}

        <h4 className="mt-4">{t('payments')}</h4>
        {doctor.payments?.length ? (
          <div className="table-responsive"><table className="table">
            <thead><tr><th>{t('payment')}</th><th>{t('method')}</th><th>{t('amount')}</th><th>{t('status')}</th><th>{t('period')}</th><th></th></tr></thead>
            <tbody>{doctor.payments.map((payment) => (
              <tr key={payment.id}>
                <td>{payment.type === 'renewal' ? t('renewalPayment') : t('firstRegistrationPayment')}</td>
                <td>{payment.method}</td><td>{payment.amount}</td>
                <td><StatusBadge status={payment.status} />
                  {payment.rejection_reason && <><br /><small>{payment.rejection_reason}</small></>}</td>
                <td>{payment.period_start || '-'} – {payment.period_end || '-'}</td>
                <td>
                  {payment.type === 'renewal' && payment.status === 'pending' && (
                    <div className="d-flex flex-wrap gap-2">
                      <button type="button" className="btn btn-teal btn-sm" disabled={busy || !payment.has_screenshot}
                        onClick={() => actPayment(payment.id, 'approve-renewal')}>{t('approveRenewal')}</button>
                      <button type="button" className="btn btn-outline-danger btn-sm"
                        disabled={busy || !renewalReason.trim()}
                        onClick={() => actPayment(payment.id, 'reject-renewal', { reason: renewalReason })}>
                        {t('rejectRenewal')}
                      </button>
                    </div>
                  )}
                </td></tr>
            ))}</tbody>
          </table></div>
        ) : <p>{t('noData')}</p>}

        <h4>{t('paymentScreenshotView')}</h4>
        {screenshotPayment ? <Screenshot paymentId={screenshotPayment.id} /> : <p>{t('noPaymentScreenshot')}</p>}

        <div className="admin-actions">
          {doctor.status === 'pending' && (<>
            <button type="button" className="btn btn-teal" disabled={busy || !doctor.can_approve}
              onClick={() => act('approve')}>{t('approve')}</button>
            {!doctor.can_approve && <p className="text-danger">{t('approveNeedsScreenshot')}</p>}
          </>)}
          {doctor.status === 'approved' && (
            <button type="button" className="btn btn-outline-danger" disabled={busy}
              onClick={() => act('suspend')}>{t('suspend')}</button>
          )}
          {doctor.status === 'suspended' && (
            <button type="button" className="btn btn-teal" disabled={busy}
              onClick={() => act('activate')}>{t('activate')}</button>
          )}
          <label className="form-check form-switch">
            <input type="checkbox" className="form-check-input" checked={doctor.pmdc_verified} disabled={busy}
              onChange={(e) => act('pmdc-verified', { pmdc_verified: e.target.checked })} />
            <span className="form-check-label">{t('pmdcVerified')}</span>
          </label>
        </div>

        {doctor.payments?.some((p) => p.type === 'renewal' && p.status === 'pending') && (
          <div className="mt-3">
            <FormField id="renewal-reject-reason" label={t('renewalRejectReason')}>
              <textarea id="renewal-reject-reason" className="form-control" value={renewalReason}
                onChange={(e) => setRenewalReason(e.target.value)} rows="2" />
            </FormField>
          </div>
        )}

        <h4 className="mt-4">{t('sendBannerMessage')}</h4>
        <div className="row g-3">
          <div className="col-md-6">
            <FormField id="banner-message" label={t('bannerMessageText')}>
              <textarea id="banner-message" className="form-control" value={banner}
                onChange={(e) => setBanner(e.target.value)} rows="3" />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField id="banner-message-ur" label={t('bannerMessageUr')}>
              <textarea id="banner-message-ur" className="form-control" value={bannerUr}
                onChange={(e) => setBannerUr(e.target.value)} rows="3" />
            </FormField>
          </div>
        </div>
        <div className="d-flex flex-wrap gap-2">
          <button type="button" className="btn btn-teal" disabled={busy || !banner.trim()}
            onClick={() => act('message', { message: banner, message_ur: bannerUr || undefined })}>
            {t('send')}
          </button>
          <button type="button" className="btn btn-outline-teal" disabled={busy}
            onClick={() => act('message', { template: 'expiry_reminder' })}>
            {t('sendExpiryReminder')}
          </button>
        </div>

        {doctor.messages?.length > 0 && (
          <>
            <h4 className="mt-4">{t('doctorMessages')}</h4>
            {doctor.messages.map((item) => (
              <div key={item.id} className="d-flex flex-wrap gap-2 align-items-start border rounded p-2 mb-2">
                <p className="mb-0 flex-grow-1">{ur && item.message_ur ? item.message_ur : item.message_en}
                  <br /><small className="text-muted">{item.is_read ? t('read') : t('unread')}</small></p>
                <button type="button" className="btn btn-outline-danger btn-sm" disabled={busy}
                  onClick={() => removeMessage(item.id)}>{t('removeMessage')}</button>
              </div>
            ))}
          </>
        )}

        {doctor.status === 'pending' && (
          <div className="row g-3 mt-2">
            <div className="col-md-6">
              <FormField id="reject-reason" label={t('rejectReason')}>
                <textarea id="reject-reason" className="form-control" value={reason}
                  onChange={(e) => setReason(e.target.value)} rows="3" />
              </FormField>
              <button type="button" className="btn btn-outline-danger" disabled={busy || !reason.trim()}
                onClick={() => act('reject', { reason })}>{t('reject')}</button>
            </div>
            <div className="col-md-6">
              <FormField id="info-message" label={t('infoMessage')}>
                <textarea id="info-message" className="form-control" value={info}
                  onChange={(e) => setInfo(e.target.value)} rows="3" />
              </FormField>
              <button type="button" className="btn btn-outline-teal" disabled={busy || !info.trim()}
                onClick={() => act('request-info', { message: info })}>{t('requestInfo')}</button>
            </div>
          </div>
        )}
      </div>
    </AdminLayout>
  )
}


export function AdminAppointmentsPage() {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const [status, setStatus] = useState('')
  const { data, error, loading } = useLoad(
    async () => normalizeList((await api.get('/admin/appointments', { params: { per_page: 100 } })).data.data),
  )
  const appointments = (data || []).filter(
    (appointment) => !status || appointment.status === status,
  )
  const statusKeys = {
    pending: 'statusPending', accepted: 'statusAccepted', rejected: 'statusRejected',
    cancelled: 'statusCancelled', completed: 'statusCompleted',
  }

  return (
    <AdminLayout title={t('appointments')}>
      <div className="mb-3" style={{ maxWidth: 320 }}>
        <select className="form-select" value={status} aria-label={t('status')}
          onChange={(event) => setStatus(event.target.value)}>
          <option value="">{t('allAppointmentStatuses')}</option>
          {Object.entries(statusKeys).map(([value, key]) => (
            <option key={value} value={value}>{t(key)}</option>
          ))}
        </select>
      </div>
      <FormAlert message={error} />
      {loading ? <p role="status">{t('loading')}</p>
        : appointments.length === 0 ? <p>{t('noAppointments')}</p> : (
          <div className="table-responsive">
            <table className="table align-middle">
              <thead><tr>
                <th>{t('patient')}</th><th>{t('doctor')}</th>
                <th>{t('appointmentDate')}</th><th>{t('consultationType')}</th>
                <th>{t('status')}</th><th>{t('noteLabel')}</th>
              </tr></thead>
              <tbody>
                {appointments.map((appointment) => {
                  const doctor = appointment.doctor
                  const patientPhone = appointment.patient_phone || appointment.patient?.phone
                  return (
                    <tr key={appointment.id}>
                      <td>
                        {appointment.patient?.name || '-'}
                        {patientPhone && <><br /><small dir="ltr">{patientPhone}</small></>}
                      </td>
                      <td>
                        {doctor ? (ur && doctor.name_ur ? doctor.name_ur : doctor.name) : '-'}
                        {(doctor?.specialization || doctor?.city) && (
                          <><br /><small>
                            {[localizedText(doctor.specialization, ur), localizedText(doctor.city, ur)]
                              .filter(Boolean).join(' / ')}
                          </small></>
                        )}
                      </td>
                      <td>
                        {formatAppointmentDate(appointment.appointment_date, i18n.language)}
                        <br /><small dir="ltr">{formatPreferredTime(appointment.preferred_time)}</small>
                      </td>
                      <td>{appointment.consultation_type === 'online' ? t('online') : t('inClinic')}</td>
                      <td>
                        <AppointmentStatusBadge status={appointment.status} />
                        {appointment.status_reason && (
                          <><br /><small>{appointment.status_reason}</small></>
                        )}
                      </td>
                      <td>{appointment.note || '-'}</td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
    </AdminLayout>
  )
}

export function AdminPaymentsPage() {
  const { t, i18n } = useTranslation()
  const [type, setType] = useState('renewal')
  const { data, error, loading } = useLoad(async () => (await api.get('/admin/payments', {
    params: { status: 'pending', type: type || undefined, per_page: 30 },
  })).data.data, [type])
  const ur = i18n.language === 'ur'

  return (
    <AdminLayout title={t('pendingRenewals')}>
      <div className="mb-3" style={{ maxWidth: 320 }}>
        <select className="form-select" value={type} aria-label={t('payment')}
          onChange={(e) => setType(e.target.value)}>
          <option value="renewal">{t('renewalPayment')}</option>
          <option value="first_registration">{t('firstRegistrationPayment')}</option>
          <option value="">{t('allStatuses')}</option>
        </select>
      </div>
      <FormAlert message={error} />
      {loading ? <p>{t('loading')}</p> : !data?.data?.length ? <p>{t('noData')}</p> : (
        <div className="table-responsive">
          <table className="table align-middle">
            <thead><tr>
              <th>{t('doctor')}</th><th>{t('payment')}</th><th>{t('method')}</th>
              <th>{t('amount')}</th><th>{t('endingDate')}</th><th>{t('submitted')}</th><th></th>
            </tr></thead>
            <tbody>
              {data.data.map((payment) => (
                <tr key={payment.id}>
                  <td>{ur && payment.doctor?.name_ur ? payment.doctor.name_ur : payment.doctor?.name}
                    <br /><small>{payment.doctor?.specialization} / {payment.doctor?.city}</small>
                    <br /><small>{payment.doctor?.phone}</small></td>
                  <td>{payment.type === 'renewal' ? t('renewalPayment') : t('firstRegistrationPayment')}</td>
                  <td>{payment.method}</td>
                  <td>{payment.amount}</td>
                  <td>{payment.doctor?.subscription_ends_at
                    ? new Date(payment.doctor.subscription_ends_at).toLocaleDateString() : '-'}</td>
                  <td>{payment.created_at ? new Date(payment.created_at).toLocaleDateString() : '-'}</td>
                  <td><Link className="btn btn-outline-teal btn-sm"
                    to={`/admin/doctors/${payment.doctor?.id}`}>{t('viewDoctor')}</Link></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </AdminLayout>
  )
}

export function AdminSettingsPage() {
  const { t } = useTranslation()
  const { data, error, loading } = useLoad(async () => (await api.get('/admin/settings')).data.data)
  const [form, setForm] = useState(null)
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')
  const [errors, setErrors] = useState({})
  const values = form || data
  const update = (field) => (event) => setForm({ ...values, [field]: event.target.value })

  const onSubmit = async (event) => {
    event.preventDefault(); setMessage(''); setNotice(''); setErrors({})
    try {
      const payload = { ...values }
      ;['subscription_fee', 'subscription_days', 'grace_days'].forEach((key) => { payload[key] = Number(payload[key]) })
      const response = await api.put('/admin/settings', payload)
      setForm(response.data.data); setNotice(t('settingsSaved'))
    } catch (err) {
      const extracted = extractErrors(err, t('genericError'))
      setErrors(extracted.fields); setMessage(extracted.message)
    }
  }

  const fields = [
    ['easypaisa_account_number', 'easypaisaNumber', 'tel'], ['easypaisa_account_title', 'easypaisaTitle', 'text'],
    ['jazzcash_account_number', 'jazzcashNumber', 'tel'], ['jazzcash_account_title', 'jazzcashTitle', 'text'],
    ['subscription_fee', 'subscriptionFeeLabel', 'number'], ['subscription_days', 'subscriptionDays', 'number'],
    ['grace_days', 'graceDays', 'number'], ['admin_contact_phone', 'adminContactPhone', 'tel'],
  ]
  // WhatsApp support fields sirf tab jab backend settings mein bheje.
  if (values && 'whatsapp_number' in values) {
    fields.push(['whatsapp_number', 'whatsappNumber', 'tel'])
  }
  if (values && 'support_hours' in values) {
    fields.push(['support_hours', 'supportHours', 'text'])
  }
  return (
    <AdminLayout title={t('settings')}>
      <FormAlert message={message || error} />
      {notice && <div className="alert alert-success" role="status">{notice}</div>}
      {loading || !values ? <p>{t('loading')}</p> : (
        <form className="admin-card" onSubmit={onSubmit}>
          <div className="row">
            {fields.map(([field, label, type]) => (
              <div className="col-md-6" key={field}>
                <FormField id={field} label={t(label)} error={errors[field]}>
                  <input id={field} type={type} className="form-control" value={values[field] ?? ''}
                    onChange={update(field)} />
                </FormField>
              </div>
            ))}
          </div>
          <button type="submit" className="btn btn-teal">{t('saveSettings')}</button>
        </form>
      )}
    </AdminLayout>
  )
}

export function AdminUsersPage() {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const { data, error, loading, reload } = useLoad(async () => (await api.get('/admin/users', {
    params: { search: search || undefined },
  })).data.data, [search])
  const toggle = async (id) => { await api.post(`/admin/users/${id}/toggle-status`); reload() }
  return (
    <AdminLayout title={t('patients')}>
      <input className="form-control mb-3" placeholder={t('searchPatients')} value={search}
        onChange={(e) => setSearch(e.target.value)} />
      <FormAlert message={error} />
      {loading ? <p>{t('loading')}</p> : !data?.data?.length ? <p>{t('noData')}</p> : (
        <div className="table-responsive"><table className="table align-middle">
          <thead><tr><th>{t('name')}</th><th>{t('contact')}</th><th>{t('status')}</th><th></th></tr></thead>
          <tbody>{data.data.map((user) => (
            <tr key={user.id}><td>{user.name}</td><td>{user.phone}<br /><small>{user.email}</small></td>
              <td><StatusBadge status={user.status} /></td>
              <td><button type="button" className="btn btn-outline-teal btn-sm"
                onClick={() => toggle(user.id)}>{t('toggleStatus')}</button></td></tr>
          ))}</tbody>
        </table></div>
      )}
    </AdminLayout>
  )
}

export function AdminReviewsPage() {
  const { t } = useTranslation()
  const { data, error, loading, reload } = useLoad(async () => (await api.get('/admin/reviews')).data.data)
  const act = async (id, action) => { await api.post(`/admin/reviews/${id}/${action}`); reload() }
  return (
    <AdminLayout title={t('reviews')}>
      <FormAlert message={error} />
      {loading ? <p>{t('loading')}</p> : !data?.data?.length ? <p>{t('noData')}</p> : (
        <div className="table-responsive"><table className="table align-middle">
          <thead><tr><th>{t('doctor')}</th><th>{t('patient')}</th><th>{t('rating')}</th>
            <th>{t('comment')}</th><th>{t('status')}</th><th></th></tr></thead>
          <tbody>{data.data.map((review) => (
            <tr key={review.id}><td>{review.doctor_name}</td><td>{review.patient_name}</td>
              <td>{review.rating} ★</td><td>{review.comment || '-'}</td>
              <td>{review.is_hidden ? t('hidden') : t('visible')}</td>
              <td><button type="button" className="btn btn-outline-teal btn-sm"
                onClick={() => act(review.id, review.is_hidden ? 'unhide' : 'hide')}>
                {review.is_hidden ? t('unhide') : t('hide')}</button></td></tr>
          ))}</tbody>
        </table></div>
      )}
    </AdminLayout>
  )
}

export function AdminNotificationsPage() {
  const { t } = useTranslation()
  const { data, error, loading, reload } = useLoad(async () => (await api.get('/admin/notifications')).data.data)
  const mark = async (id) => { await api.post(`/admin/notifications/${id}/read`); reload() }
  const markAll = async () => { await api.post('/admin/notifications/read-all'); reload() }
  return (
    <AdminLayout title={t('notifications')}>
      <button type="button" className="btn btn-outline-teal mb-3" onClick={markAll}>{t('markAllRead')}</button>
      <FormAlert message={error} />
      {loading ? <p>{t('loading')}</p> : !data?.data?.length ? <p>{t('noData')}</p> : (
        <ul className="list-group">
          {data.data.map((item) => (
            <li key={item.id} className={`list-group-item ${item.is_read ? '' : 'fw-bold'}`}>
              <div className="d-flex justify-content-between gap-2 flex-wrap">
                <span>{item.title}<br /><small className="fw-normal">{item.message}</small></span>
                <span>
                  <span className="badge status-pending me-2">{item.is_read ? t('read') : t('unread')}</span>
                  {item.doctor_id && <Link className="btn btn-outline-teal btn-sm me-2"
                    to={`/admin/doctors/${item.doctor_id}`}>{t('view')}</Link>}
                  {!item.is_read && <button type="button" className="btn btn-teal btn-sm"
                    onClick={() => mark(item.id)}>{t('markRead')}</button>}
                </span>
              </div>
            </li>
          ))}
        </ul>
      )}
    </AdminLayout>
  )
}

export function AdminCatalogPage() {
  const { t } = useTranslation()
  const specs = useLoad(async () => (await api.get('/admin/specializations')).data.data)
  const cities = useLoad(async () => (await api.get('/admin/cities')).data.data)
  const specAliases = useLoad(async () => (await api.get('/admin/specialization-aliases')).data.data)
  const cityAliases = useLoad(async () => (await api.get('/admin/city-aliases')).data.data)
  const provinces = useLoad(async () => (await api.get('/provinces')).data.data)
  const [message, setMessage] = useState('')
  const [specForm, setSpecForm] = useState({ name_en: '', name_ur: '', name_roman: '' })
  const [cityForm, setCityForm] = useState({ province_id: '', name_en: '', name_ur: '' })
  const [aliasForm, setAliasForm] = useState({ specialization_id: '', alias: '' })
  const [cityAliasForm, setCityAliasForm] = useState({ city_id: '', alias: '' })

  const run = async (fn, reloads) => {
    setMessage('')
    try { await fn(); reloads.forEach((r) => r()) }
    catch (err) { setMessage(extractErrors(err, t('genericError')).message) }
  }

  return (
    <AdminLayout title={t('catalog')}>
      <FormAlert message={message} />
      <div className="row g-3">
        <section className="col-lg-6"><div className="admin-card">
          <h3>{t('specializations')}</h3>
          <form className="row g-2" onSubmit={(e) => { e.preventDefault(); run(() => api.post('/admin/specializations', specForm), [specs.reload]) }}>
            <div className="col-md-4"><input className="form-control" placeholder={t('nameEn')} required
              value={specForm.name_en} onChange={(e) => setSpecForm({ ...specForm, name_en: e.target.value })} /></div>
            <div className="col-md-3"><input className="form-control" placeholder={t('nameUrLabel')}
              value={specForm.name_ur} onChange={(e) => setSpecForm({ ...specForm, name_ur: e.target.value })} /></div>
            <div className="col-md-3"><input className="form-control" placeholder={t('nameRoman')}
              value={specForm.name_roman} onChange={(e) => setSpecForm({ ...specForm, name_roman: e.target.value })} /></div>
            <div className="col-md-2"><button className="btn btn-teal w-100" type="submit">{t('add')}</button></div>
          </form>
          <ul className="list-group mt-3">{(specs.data || []).map((item) => (
            <li key={item.id} className="list-group-item d-flex justify-content-between">
              <span>{item.name_en} {item.name_roman ? `(${item.name_roman})` : ''}</span>
              <button type="button" className="btn btn-outline-danger btn-sm"
                onClick={() => run(() => api.delete(`/admin/specializations/${item.id}`), [specs.reload])}>{t('delete')}</button>
            </li>))}</ul>
        </div></section>

        <section className="col-lg-6"><div className="admin-card">
          <h3>{t('cities')}</h3>
          <form className="row g-2" onSubmit={(e) => { e.preventDefault(); run(() => api.post('/admin/cities', cityForm), [cities.reload]) }}>
            <div className="col-md-4"><select className="form-select" required value={cityForm.province_id}
              onChange={(e) => setCityForm({ ...cityForm, province_id: e.target.value })}>
              <option value="">{t('selectProvince')}</option>
              {(provinces.data || []).map((p) => <option key={p.id} value={p.id}>{p.name_en}</option>)}
            </select></div>
            <div className="col-md-3"><input className="form-control" placeholder={t('nameEn')} required
              value={cityForm.name_en} onChange={(e) => setCityForm({ ...cityForm, name_en: e.target.value })} /></div>
            <div className="col-md-3"><input className="form-control" placeholder={t('nameUrLabel')}
              value={cityForm.name_ur} onChange={(e) => setCityForm({ ...cityForm, name_ur: e.target.value })} /></div>
            <div className="col-md-2"><button className="btn btn-teal w-100" type="submit">{t('add')}</button></div>
          </form>
          <ul className="list-group mt-3">{(cities.data || []).map((item) => (
            <li key={item.id} className="list-group-item d-flex justify-content-between">
              <span>{item.name_en} · {item.province?.name_en}</span>
              <button type="button" className="btn btn-outline-danger btn-sm"
                onClick={() => run(() => api.delete(`/admin/cities/${item.id}`), [cities.reload])}>{t('delete')}</button>
            </li>))}</ul>
        </div></section>

        <section className="col-lg-6"><div className="admin-card">
          <h3>{t('specializations')} {t('aliases')}</h3>
          <form className="row g-2" onSubmit={(e) => { e.preventDefault(); run(() => api.post('/admin/specialization-aliases', aliasForm), [specAliases.reload]) }}>
            <div className="col-md-5"><select className="form-select" required value={aliasForm.specialization_id}
              onChange={(e) => setAliasForm({ ...aliasForm, specialization_id: e.target.value })}>
              <option value="">{t('selectSpecializationFirst')}</option>
              {(specs.data || []).map((s) => <option key={s.id} value={s.id}>{s.name_en}</option>)}
            </select></div>
            <div className="col-md-5"><input className="form-control" placeholder={t('alias')} required
              value={aliasForm.alias} onChange={(e) => setAliasForm({ ...aliasForm, alias: e.target.value })} /></div>
            <div className="col-md-2"><button className="btn btn-teal w-100" type="submit">{t('add')}</button></div>
          </form>
          <ul className="list-group mt-3">{(specAliases.data || []).slice(0, 30).map((item) => (
            <li key={item.id} className="list-group-item d-flex justify-content-between">
              <span>{item.alias} · {item.specialization?.name_en}</span>
              <button type="button" className="btn btn-outline-danger btn-sm"
                onClick={() => run(() => api.delete(`/admin/specialization-aliases/${item.id}`), [specAliases.reload])}>{t('delete')}</button>
            </li>))}</ul>
        </div></section>

        <section className="col-lg-6"><div className="admin-card">
          <h3>{t('cities')} {t('aliases')}</h3>
          <form className="row g-2" onSubmit={(e) => { e.preventDefault(); run(() => api.post('/admin/city-aliases', cityAliasForm), [cityAliases.reload]) }}>
            <div className="col-md-5"><select className="form-select" required value={cityAliasForm.city_id}
              onChange={(e) => setCityAliasForm({ ...cityAliasForm, city_id: e.target.value })}>
              <option value="">{t('selectCityFirst')}</option>
              {(cities.data || []).map((c) => <option key={c.id} value={c.id}>{c.name_en}</option>)}
            </select></div>
            <div className="col-md-5"><input className="form-control" placeholder={t('alias')} required
              value={cityAliasForm.alias} onChange={(e) => setCityAliasForm({ ...cityAliasForm, alias: e.target.value })} /></div>
            <div className="col-md-2"><button className="btn btn-teal w-100" type="submit">{t('add')}</button></div>
          </form>
          <ul className="list-group mt-3">{(cityAliases.data || []).slice(0, 30).map((item) => (
            <li key={item.id} className="list-group-item d-flex justify-content-between">
              <span>{item.alias} · {item.city?.name_en}</span>
              <button type="button" className="btn btn-outline-danger btn-sm"
                onClick={() => run(() => api.delete(`/admin/city-aliases/${item.id}`), [cityAliases.reload])}>{t('delete')}</button>
            </li>))}</ul>
        </div></section>
      </div>
    </AdminLayout>
  )
}

export function AdminSearchLogsPage() {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const [zeroOnly, setZeroOnly] = useState(false)
  const { data, error, loading } = useLoad(
    async () => (await api.get('/admin/search-logs', {
      params: zeroOnly ? { zero_only: 1 } : {},
    })).data.data,
    [zeroOnly],
  )
  const logs = data?.logs?.data || []
  const summary = data?.summary
  const interpretedText = (log) => [
    ur && log.specialization_ur ? log.specialization_ur : log.specialization,
    ur && log.city_ur ? log.city_ur : log.city,
    ur && log.province_ur ? log.province_ur : log.province,
    log.name_query,
  ].filter(Boolean).join(' · ') || '-'

  return (
    <AdminLayout title={t('searchLogs')}>
      <p className="text-muted">{t('searchLogsText')}</p>
      <div className="d-flex gap-2 flex-wrap align-items-center mb-3">
        <button type="button" className={`btn btn-sm ${zeroOnly ? 'btn-teal' : 'btn-outline-teal'}`}
          aria-pressed={zeroOnly} onClick={() => setZeroOnly((value) => !value)}>
          {t('zeroResultsOnly')}
        </button>
        <Link className="btn btn-outline-teal btn-sm" to="/admin/catalog">{t('addAliases')}</Link>
        {summary && (
          <span className="text-muted">
            {t('searchLogsSummary', { total: summary.total, zero: summary.zero_results })}
          </span>
        )}
      </div>
      <FormAlert message={error} />
      {summary?.top_zero_queries?.length > 0 && (
        <div className="admin-card mb-3">
          <h3>{t('topZeroSearches')}</h3>
          <ul className="list-group">
            {summary.top_zero_queries.map((item) => (
              <li key={item.query} className="list-group-item d-flex justify-content-between">
                <span>{item.query}</span>
                <span className="badge status-rejected">{item.searches}</span>
              </li>
            ))}
          </ul>
        </div>
      )}
      {loading ? <p>{t('loading')}</p> : logs.length === 0 ? <p>{t('noData')}</p> : (
        <div className="table-responsive"><table className="table align-middle">
          <thead><tr>
            <th>{t('searchQuery')}</th><th>{t('interpretedSearch')}</th>
            <th>{t('results')}</th><th>{t('submitted')}</th>
          </tr></thead>
          <tbody>{logs.map((log) => (
            <tr key={log.id}>
              <td>{log.query}</td>
              <td>{interpretedText(log)}</td>
              <td>
                {log.results_count}
                {log.similar_results && (
                  <span className="badge status-pending ms-2">{t('similarBadge')}</span>
                )}
              </td>
              <td>{log.created_at ? new Date(log.created_at).toLocaleString() : '-'}</td>
            </tr>
          ))}</tbody>
        </table></div>
      )}
    </AdminLayout>
  )
}
