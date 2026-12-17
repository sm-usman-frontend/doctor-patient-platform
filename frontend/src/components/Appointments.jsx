import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../api/client'
import { FormAlert } from './FormField'
import {
  formatAppointmentDate, formatPreferredTime, localizedText, normalizeList,
} from '../utils/appointments'

function useLoad(loader) {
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
  }, [])
  useEffect(() => {
    let cancelled = false
    loader()
      .then((result) => { if (!cancelled) { setData(result); setError('') } })
      .catch((err) => { if (!cancelled) setError(extractErrors(err, 'Error').message) })
      .finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  return { data, error, loading, reload }
}

const STATUS_KEYS = {
  pending: 'statusPending',
  accepted: 'statusAccepted',
  rejected: 'statusRejected',
  cancelled: 'statusCancelled',
  completed: 'statusCompleted',
}

export function AppointmentStatusBadge({ status }) {
  const { t } = useTranslation()
  const key = STATUS_KEYS[status]
  return (
    <span className={`badge appointment-status appointment-status-${status || 'pending'}`}>
      {key ? t(key) : status}
    </span>
  )
}

function AppointmentMeta({ appointment }) {
  const { t, i18n } = useTranslation()
  return (
    <p className="mb-1">
      <strong>{formatAppointmentDate(appointment.appointment_date, i18n.language)}</strong>
      {' · '}<span dir="ltr">{formatPreferredTime(appointment.preferred_time)}</span>
      {' · '}{appointment.consultation_type === 'online' ? t('online') : t('inClinic')}
    </p>
  )
}

function AppointmentDetails({ appointment, showPatient = false, showDoctor = false }) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const doctor = appointment.doctor
  const patient = appointment.patient
  const doctorName = doctor ? (ur && doctor.name_ur ? doctor.name_ur : doctor.name) : ''
  const patientPhone = appointment.patient_phone || patient?.phone
  return (
    <>
      <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
        {showDoctor && doctor && (
          doctor.slug
            ? <Link to={`/doctors/${doctor.slug}`}><strong>{doctorName}</strong></Link>
            : <strong>{doctorName}</strong>
        )}
        {showPatient && <strong>{patient?.name || '-'}</strong>}
        <AppointmentStatusBadge status={appointment.status} />
      </div>
      {showDoctor && doctor && (doctor.specialization || doctor.city) && (
        <p className="text-muted mb-1">
          {[localizedText(doctor.specialization, ur), localizedText(doctor.city, ur)]
            .filter(Boolean).join(' · ')}
        </p>
      )}
      <AppointmentMeta appointment={appointment} />
      {showPatient && patientPhone && (
        <p className="mb-1">
          {t('phone')}: <a href={`tel:${patientPhone}`}><span dir="ltr">{patientPhone}</span></a>
        </p>
      )}
      {appointment.note && (
        <p className="mb-1"><strong>{t('noteLabel')}:</strong> {appointment.note}</p>
      )}
      {appointment.status_reason && (
        <p className="mb-1"><strong>{t('statusReasonLabel')}:</strong> {appointment.status_reason}</p>
      )}
      {appointment.created_at && (
        <p className="text-muted mb-0">
          <small>{t('requestedOn', { date: formatAppointmentDate(appointment.created_at, i18n.language) })}</small>
        </p>
      )}
    </>
  )
}

/** Wajah likhne ka inline form (modal ke baghair, mobile par asan). */
function ReasonForm({ id, label, confirmLabel, required, busy, onConfirm, onCancel }) {
  const { t } = useTranslation()
  const [reason, setReason] = useState('')
  const [error, setError] = useState('')
  const submit = (event) => {
    event.preventDefault()
    if (required && !reason.trim()) {
      setError(t('reasonRequired'))
      return
    }
    onConfirm(reason.trim())
  }
  return (
    <form className="appointment-reason-form" onSubmit={submit} noValidate>
      <label className="form-label fw-semibold" htmlFor={id}>{label}</label>
      <textarea
        id={id}
        className="form-control"
        rows="2"
        maxLength="500"
        value={reason}
        placeholder={t('reasonPlaceholder')}
        aria-label={label}
        onChange={(event) => { setReason(event.target.value); setError('') }}
      />
      {error && <div className="invalid-feedback d-block" role="alert">{error}</div>}
      <div className="d-flex flex-wrap gap-2 mt-2">
        <button type="submit" className="btn btn-danger btn-sm" disabled={busy}>
          {busy ? t('pleaseWait') : confirmLabel}
        </button>
        <button type="button" className="btn btn-outline-teal btn-sm" disabled={busy} onClick={onCancel}>
          {t('back')}
        </button>
      </div>
    </form>
  )
}

/** Patient dashboard: meri appointments + cancel (wajah optional). */
export function PatientAppointmentsSection() {
  const { t } = useTranslation()
  const appointments = useLoad(async () => normalizeList((await api.get('/patient/appointments', { params: { per_page: 100 } })).data.data))
  const [cancellingId, setCancellingId] = useState(null)
  const [busyId, setBusyId] = useState(null)
  const [message, setMessage] = useState('')

  const cancel = async (id, reason) => {
    setBusyId(id); setMessage('')
    try {
      await api.post(`/patient/appointments/${id}/cancel`, { reason: reason || null })
      setCancellingId(null)
      await appointments.reload()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusyId(null)
    }
  }

  const list = appointments.data || []
  return (
    <section className="admin-card">
      <h2 className="admin-title">{t('myAppointments')}</h2>
      <p className="text-muted">{t('patientAppointmentsText')}</p>
      <FormAlert message={message || appointments.error} />
      {appointments.loading ? <p role="status">{t('loading')}</p>
        : list.length === 0 ? <p className="mb-0">{t('noPatientAppointments')}</p>
          : list.map((appointment) => (
            <article key={appointment.id} className="appointment-item">
              <AppointmentDetails appointment={appointment} showDoctor />
              {(appointment.status === 'pending' || appointment.status === 'accepted') && (
                cancellingId === appointment.id ? (
                  <ReasonForm
                    id={`cancel-reason-${appointment.id}`}
                    label={t('reasonOptional')}
                    confirmLabel={t('confirmCancel')}
                    required={false}
                    busy={busyId === appointment.id}
                    onConfirm={(reason) => cancel(appointment.id, reason)}
                    onCancel={() => setCancellingId(null)}
                  />
                ) : (
                  <button
                    type="button"
                    className="btn btn-outline-danger btn-sm mt-2"
                    onClick={() => setCancellingId(appointment.id)}
                  >
                    {t('cancelAppointment')}
                  </button>
                )
              )}
            </article>
          ))}
    </section>
  )
}

/** Doctor dashboard: requests list + Accept/Reject/Complete/Cancel. */
export function DoctorAppointmentsSection() {
  const { t } = useTranslation()
  const appointments = useLoad(async () => normalizeList((await api.get('/doctor/appointments', { params: { per_page: 100 } })).data.data))
  // actionForm: { id, action: 'reject' | 'cancel' }
  const [actionForm, setActionForm] = useState(null)
  const [busyId, setBusyId] = useState(null)
  const [message, setMessage] = useState('')

  const act = async (id, action, reason) => {
    setBusyId(id); setMessage('')
    try {
      await api.post(`/doctor/appointments/${id}/${action}`,
        reason !== undefined ? { reason } : undefined)
      setActionForm(null)
      await appointments.reload()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusyId(null)
    }
  }

  const list = appointments.data || []
  return (
    <section className="admin-card">
      <h2 className="admin-title">{t('appointments')}</h2>
      <p className="text-muted">{t('doctorAppointmentsText')}</p>
      <FormAlert message={message || appointments.error} />
      {appointments.loading ? <p role="status">{t('loading')}</p>
        : list.length === 0 ? <p className="mb-0">{t('noDoctorAppointments')}</p>
          : list.map((appointment) => (
            <article key={appointment.id} className="appointment-item">
              <AppointmentDetails appointment={appointment} showPatient />
              {appointment.status === 'pending' && actionForm?.id !== appointment.id && (
                <div className="d-flex flex-wrap gap-2 mt-2">
                  <button type="button" className="btn btn-teal btn-sm"
                    disabled={busyId === appointment.id}
                    onClick={() => act(appointment.id, 'accept')}>
                    {busyId === appointment.id ? t('pleaseWait') : t('accept')}
                  </button>
                  <button type="button" className="btn btn-outline-danger btn-sm"
                    disabled={busyId === appointment.id}
                    onClick={() => setActionForm({ id: appointment.id, action: 'reject' })}>
                    {t('rejectAppointment')}
                  </button>
                </div>
              )}
              {appointment.status === 'accepted' && actionForm?.id !== appointment.id && (
                <div className="d-flex flex-wrap gap-2 mt-2">
                  <button type="button" className="btn btn-teal btn-sm"
                    disabled={busyId === appointment.id}
                    onClick={() => act(appointment.id, 'complete')}>
                    {busyId === appointment.id ? t('pleaseWait') : t('completeAppointment')}
                  </button>
                  <button type="button" className="btn btn-outline-danger btn-sm"
                    disabled={busyId === appointment.id}
                    onClick={() => setActionForm({ id: appointment.id, action: 'cancel' })}>
                    {t('cancelAppointment')}
                  </button>
                </div>
              )}
              {actionForm?.id === appointment.id && (
                <ReasonForm
                  id={`doctor-reason-${appointment.id}`}
                  label={t('reasonLabel')}
                  confirmLabel={actionForm.action === 'reject' ? t('confirmReject') : t('confirmCancel')}
                  required
                  busy={busyId === appointment.id}
                  onConfirm={(reason) => act(appointment.id, actionForm.action, reason)}
                  onCancel={() => setActionForm(null)}
                />
              )}
            </article>
          ))}
    </section>
  )
}

/** Notifications list + unread count + mark all read (patient/doctor). */
export function NotificationsSection() {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const notifications = useLoad(async () => (await api.get('/notifications')).data.data)
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')

  const markAllRead = async () => {
    setBusy(true); setMessage('')
    try {
      await api.post('/notifications/read-all')
      await notifications.reload()
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusy(false)
    }
  }

  const list = notifications.data?.notifications || []
  const unreadCount = notifications.data?.unread_count ?? list.filter((item) => !item.is_read).length
  return (
    <section className="admin-card">
      <div className="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h2 className="admin-title mb-0">{t('notifications')}</h2>
        {unreadCount > 0 && (
          <span className="badge appointment-status-pending">{t('unreadCount', { count: unreadCount })}</span>
        )}
        {unreadCount > 0 && (
          <button type="button" className="btn btn-outline-teal btn-sm ms-auto"
            disabled={busy} onClick={markAllRead}>
            {busy ? t('pleaseWait') : t('markAllRead')}
          </button>
        )}
      </div>
      <FormAlert message={message || notifications.error} />
      {notifications.loading ? <p role="status">{t('loading')}</p>
        : list.length === 0 ? <p className="mb-0">{t('noNotifications')}</p>
          : list.map((item) => {
            const title = ur && item.title_ur ? item.title_ur : item.title_en
            const body = ur && item.body_ur ? item.body_ur : item.body_en
            return (
              <article
                key={item.id}
                className={`notification-item${item.is_read ? '' : ' notification-unread'}`}
              >
                {title && <p className="mb-1"><strong>{title}</strong></p>}
                {body && <p className="mb-1">{body}</p>}
                <small className="text-muted">
                  {formatAppointmentDate(item.created_at, i18n.language)}
                  {' · '}{item.is_read ? t('read') : t('unread')}
                </small>
              </article>
            )
          })}
    </section>
  )
}
