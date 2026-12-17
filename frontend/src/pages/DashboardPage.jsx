import { useTranslation } from 'react-i18next'
import { useAuth } from '../auth/AuthContext'
import { PatientAppointmentsSection, NotificationsSection } from '../components/Appointments'

export default function DashboardPage() {
  const { t } = useTranslation()
  const { user } = useAuth()
  if (!user) return null

  const isDoctor = user.role === 'doctor'
  const isPatient = user.role === 'user'
  const doctorStatus = user.doctor?.status
  const title = user.role === 'admin'
    ? t('adminDashboard')
    : isDoctor ? t('doctorDashboard') : t('patientDashboard')
  const roleLabel = user.role === 'admin'
    ? t('roleAdmin') : isDoctor ? t('roleDoctor') : t('roleUser')
  const statusLabel = doctorStatus === 'pending'
    ? t('statusPending')
    : doctorStatus === 'approved' ? t('statusApproved')
      : doctorStatus === 'rejected' ? t('statusRejected') : t('statusActive')

  const summary = (
    <>
      <h1>{title}</h1>
      <p className="fs-5">{t('welcome')}, {user.name}</p>
      {isDoctor && doctorStatus === 'pending' ? (
        <div className="alert alert-warning" role="status">
          <strong>{t('underReview')}</strong>
          <p className="mb-0 mt-2">{t('underReviewText')}</p>
        </div>
      ) : !isPatient && (
        <p>{t('dashboardPlaceholder')}</p>
      )}
      <dl className="row dashboard-details">
        <dt className="col-sm-4">{t('accountEmail')}</dt>
        <dd className="col-sm-8">{user.email}</dd>
        <dt className="col-sm-4">{t('role')}</dt>
        <dd className="col-sm-8">{roleLabel}</dd>
        <dt className="col-sm-4">{t('status')}</dt>
        <dd className="col-sm-8">{statusLabel}</dd>
      </dl>
    </>
  )

  if (!isPatient) {
    return (
      <main className="container auth-page">
        <div className="auth-card auth-card-wide">{summary}</div>
      </main>
    )
  }

  return (
    <main className="container public-page">
      <section className="admin-card">{summary}</section>
      <PatientAppointmentsSection />
      <NotificationsSection />
    </main>
  )
}
