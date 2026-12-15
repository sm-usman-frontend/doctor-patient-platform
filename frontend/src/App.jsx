import { Link, Navigate, Route, Routes, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { applyLanguage } from './i18n'
import { dashboardPathFor, useAuth } from './auth/AuthContext'
import HomePage from './pages/HomePage'
import LoginPage from './pages/LoginPage'
import RegisterPatientPage from './pages/RegisterPatientPage'
import RegisterDoctorPage from './pages/RegisterDoctorPage'
import ForgotPasswordPage from './pages/ForgotPasswordPage'
import ResetPasswordPage from './pages/ResetPasswordPage'
import DashboardPage from './pages/DashboardPage'
import {
  DoctorsListingPage, PublicDoctorProfilePage, PatientDashboardPage,
} from './pages/public/PublicPages'
import {
  AdminCatalogPage, AdminDashboardPage, AdminDoctorDetailPage, AdminDoctorsPage,
  AdminLoginPage, AdminNotificationsPage, AdminPaymentsPage, AdminReviewsPage,
  AdminSearchLogsPage,
  AdminSettingsPage, AdminUsersPage,
} from './pages/admin/AdminPages'
import {
  DoctorAvailabilityPage, DoctorDashboardPage, DoctorMediaPage, DoctorMessagesPage,
  DoctorPasswordPage, DoctorProfilePage, DoctorResubscriptionPage, DoctorReviewsPage,
} from './pages/doctor/DoctorPages'
import './App.css'

function ProtectedRoute({ role, children }) {
  const { t } = useTranslation()
  const { user, loading } = useAuth()

  if (loading) {
    return <main className="container auth-page"><p role="status">{t('loading')}</p></main>
  }
  if (!user) {
    return <Navigate to={role === 'admin' ? '/admin/login' : role === 'doctor' ? '/doctor/login' : '/patient/login'} replace />
  }
  // Ghalat role wala user apne dashboard par jaye.
  if (role && user.role !== role) {
    return <Navigate to={dashboardPathFor(user)} replace />
  }
  return children
}

function Header() {
  const { t, i18n } = useTranslation()
  const { user, logout } = useAuth()
  const navigate = useNavigate()

  const changeLanguage = (language) => {
    i18n.changeLanguage(language)
    applyLanguage(language)
  }

  const onLogout = async () => {
    await logout()
    navigate('/', { replace: true })
  }

  return (
    <header className="topbar">
      <Link className="brand text-decoration-none" to="/">
        <span className="brand-mark" aria-hidden="true">+</span>
        <span>{t('appName')}</span>
      </Link>
      <nav className="topbar-nav">
        <Link to="/">{t('home')}</Link>
        <Link to="/doctors">{t('browseDoctors')}</Link>
        {user ? (
          <>
            <Link to={dashboardPathFor(user)}>{t('dashboard')}</Link>
            <button type="button" className="btn btn-outline-teal btn-sm" onClick={onLogout}>
              {t('logout')}
            </button>
          </>
        ) : (
          <>
            <Link to="/patient/login">{t('login')}</Link>
            <Link to="/patient/register">{t('register')}</Link>
          </>
        )}
        <div className="language-toggle" role="group" aria-label="Language">
          <button type="button" className={i18n.language === 'en' ? 'active' : ''}
            onClick={() => changeLanguage('en')}>EN</button>
          <button type="button" className={i18n.language === 'ur' ? 'active' : ''}
            onClick={() => changeLanguage('ur')}>اردو</button>
        </div>
      </nav>
    </header>
  )
}

export default function App() {
  return (
    <div className="app-shell">
      <Header />
      <Routes>
        <Route path="/" element={<HomePage />} />
        <Route path="/doctors" element={<DoctorsListingPage />} />
        <Route path="/doctors/:slug" element={<PublicDoctorProfilePage />} />
        <Route path="/patient/register" element={<RegisterPatientPage />} />
        <Route path="/patient/login" element={<LoginPage role="user" />} />
        <Route path="/doctor/register" element={<RegisterDoctorPage />} />
        <Route path="/doctor/login" element={<LoginPage role="doctor" />} />
        <Route path="/login" element={<Navigate to="/patient/login" replace />} />
        <Route path="/forgot-password" element={<ForgotPasswordPage />} />
        <Route path="/reset-password" element={<ResetPasswordPage />} />
        <Route path="/patient/dashboard" element={(
          <ProtectedRoute role="user"><PatientDashboardPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/dashboard" element={(
          <ProtectedRoute role="doctor"><DoctorDashboardPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/profile" element={(
          <ProtectedRoute role="doctor"><PublicDoctorProfilePage /></ProtectedRoute>
        )} />
        <Route path="/doctor/availability" element={(
          <ProtectedRoute role="doctor"><DoctorAvailabilityPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/media" element={(
          <ProtectedRoute role="doctor"><DoctorMediaPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/reviews" element={(
          <ProtectedRoute role="doctor"><DoctorReviewsPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/messages" element={(
          <ProtectedRoute role="doctor"><DoctorMessagesPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/resubscription" element={(
          <ProtectedRoute role="doctor"><DoctorResubscriptionPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/password" element={(
          <ProtectedRoute role="doctor"><DoctorPasswordPage /></ProtectedRoute>
        )} />
        <Route path="/dashboard" element={(
          <ProtectedRoute><DashboardPage /></ProtectedRoute>
        )} />
        <Route path="/admin/login" element={<AdminLoginPage />} />
        <Route path="/admin" element={<ProtectedRoute role="admin"><AdminDashboardPage /></ProtectedRoute>} />
        <Route path="/admin/doctors" element={<ProtectedRoute role="admin"><AdminDoctorsPage /></ProtectedRoute>} />
        <Route path="/admin/doctors/:id" element={<ProtectedRoute role="admin"><AdminDoctorDetailPage /></ProtectedRoute>} />
        <Route path="/admin/payments" element={<ProtectedRoute role="admin"><AdminPaymentsPage /></ProtectedRoute>} />
        <Route path="/admin/users" element={<ProtectedRoute role="admin"><AdminUsersPage /></ProtectedRoute>} />
        <Route path="/admin/reviews" element={<ProtectedRoute role="admin"><AdminReviewsPage /></ProtectedRoute>} />
        <Route path="/admin/notifications" element={<ProtectedRoute role="admin"><AdminNotificationsPage /></ProtectedRoute>} />
        <Route path="/admin/search-logs" element={<ProtectedRoute role="admin"><AdminSearchLogsPage /></ProtectedRoute>} />
        <Route path="/admin/catalog" element={<ProtectedRoute role="admin"><AdminCatalogPage /></ProtectedRoute>} />
        <Route path="/admin/settings" element={<ProtectedRoute role="admin"><AdminSettingsPage /></ProtectedRoute>} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </div>
  )
}
