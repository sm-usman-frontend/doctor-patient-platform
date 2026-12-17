import { useEffect, useState } from 'react'
import { Link, NavLink, Navigate, Route, Routes, useLocation, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { applyLanguage } from './i18n'
import { dashboardPathFor, useAuth } from './auth/AuthContext'
import HomePage from './pages/HomePage'
import LoginPage from './pages/LoginPage'
import RegisterPatientPage from './pages/RegisterPatientPage'
import RegisterDoctorPage from './pages/RegisterDoctorPage'
import RoleChooserPage from './pages/RoleChooserPage'
import ForgotPasswordPage from './pages/ForgotPasswordPage'
import ResetPasswordPage from './pages/ResetPasswordPage'
import DashboardPage from './pages/DashboardPage'
import {
  DoctorsListingPage, PublicDoctorProfilePage, PatientDashboardPage,
} from './pages/public/PublicPages'
import {
  AdminAppointmentsPage, AdminCatalogPage, AdminDashboardPage, AdminDoctorDetailPage, AdminDoctorsPage,
  AdminLoginPage, AdminNotificationsPage, AdminPaymentsPage, AdminReviewsPage,
  AdminSearchLogsPage,
  AdminSettingsPage, AdminUsersPage,
} from './pages/admin/AdminPages'
import {
  DoctorAppointmentsPage, DoctorAvailabilityPage, DoctorDashboardPage, DoctorMediaPage, DoctorMessagesPage,
  DoctorPasswordPage, DoctorProfilePage, DoctorResubscriptionPage, DoctorReviewsPage,
} from './pages/doctor/DoctorPages'
import Seo from './components/Seo'
import GetAppBanner from './components/GetAppBanner'
import { initNative, isNativeApp } from './utils/native'
import { MedicalDisclaimerPage, PrivacyPolicyPage, RefundPolicyPage, TermsPage } from './pages/legal/LegalPages'
import WhatsAppSupport from './components/WhatsAppSupport'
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
  const location = useLocation()
    const [menuOpen, setMenuOpen] = useState(false)

  const changeLanguage = (language) => {
    i18n.changeLanguage(language)
    applyLanguage(language)
    const params = new URLSearchParams(location.search)
    params.set('lang', language)
    navigate(`${location.pathname}?${params.toString()}`, { replace: true })
  }

  const onLogout = async () => {
    await logout()
    navigate('/', { replace: true })
  }

  return (
    <header className="topbar">
      <Link className="brand text-decoration-none" to="/">
        <img className="brand-logo" src="/logo.svg" alt="" width="38" height="38" />
        <span>{t('appName')}</span>
      </Link>
      <div className="topbar-actions">
        <nav className={`topbar-nav${menuOpen ? ' open' : ''}`} aria-label="Main" onClick={() => setMenuOpen(false)}>
          <NavLink to="/" end>{t('home')}</NavLink>
          <NavLink to="/doctors">{t('browseDoctors')}</NavLink>
          {user ? (
            <>
              <NavLink to={dashboardPathFor(user)}>{t('dashboard')}</NavLink>
              <button type="button" className="btn btn-outline-teal btn-sm" onClick={onLogout}>
                {t('logout')}
              </button>
            </>
          ) : (
            <>
              <NavLink to="/login">{t('login')}</NavLink>
              <NavLink to="/register">{t('register')}</NavLink>
            </>
          )}
        </nav>
        <div className="language-toggle" role="group" aria-label="Language">
          <button type="button" className={i18n.language === 'en' ? 'active' : ''}
            onClick={() => changeLanguage('en')}>EN</button>
          <button type="button" className={i18n.language === 'ur' ? 'active' : ''}
            onClick={() => changeLanguage('ur')}>اردو</button>
        </div>
        <button type="button" className="menu-toggle" aria-expanded={menuOpen}
          aria-label={menuOpen ? t('closeMenu') : t('menu')}
          onClick={() => setMenuOpen((open) => !open)}>
          {menuOpen ? '✕' : '☰'}
        </button>
      </div>
    </header>
  )
}

const CURRENT_YEAR = new Date().getFullYear()

function Footer() {
  const { t } = useTranslation()
  return (
    <footer className="site-footer">
      <div className="footer-grid">
        <div>
          <Link className="brand text-decoration-none" to="/">
            <img className="brand-logo" src="/logo.svg" alt="" width="38" height="38" />
            <span>{t('appName')}</span>
          </Link>
          <p className="mt-3">{t('footerAbout')}</p>
        </div>
        <div>
          <h3>{t('footerLinks')}</h3>
          <ul className="footer-links">
            <li><Link to="/">{t('home')}</Link></li>
            <li><Link to="/doctors">{t('browseDoctors')}</Link></li>
            <li><Link to="/patient/register">{t('registerAsPatient')}</Link></li>
            <li><Link to="/patient/login">{t('loginAsPatient')}</Link></li>
            <li><Link to="/privacy-policy">{t('privacyPolicy')}</Link></li>
            <li><Link to="/terms">{t('termsOfService')}</Link></li>
            <li><Link to="/medical-disclaimer">{t('medicalDisclaimerTitle')}</Link></li>
            <li><Link to="/refund-policy">{t('refundPolicy')}</Link></li>
          </ul>
        </div>
        <div>
          <h3>{t('doctorTitle')}</h3>
          <ul className="footer-links">
            <li><Link to="/doctor/register">{t('registerAsDoctor')}</Link></li>
            <li><Link to="/doctor/login">{t('loginAsDoctor')}</Link></li>
            <li><Link to="/admin/login">{t('adminLogin')}</Link></li>
          </ul>
        </div>
      </div>
      <p className="footer-disclaimer">{t('medicalDisclaimer')}</p>
      <div className="footer-bottom">
        <span>© {CURRENT_YEAR} {t('appName')}</span>
        <span>{t('allRightsReserved')}</span>
      </div>
    </footer>
  )
}

/**
 * Animated splash: sirf session ki pehli dafa, 10 second rukta hai.
 * Skip ya role button se foran band ho jata hai, warna 10 second
 * baad khud aage chala jata hai.
 * Reduced motion walon ke liye splash bilkul nahi aata.
 */
const SPLASH_SECONDS = 10
function Splash() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [visible, setVisible] = useState(() => {
    if (typeof window === 'undefined') return false
    // Native app mein apni splash hoti hai, web wali dobara na aye.
    if (isNativeApp()) return false
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return false
    return !sessionStorage.getItem('splashSeen')
  })
  const [leaving, setLeaving] = useState(false)
  const [secondsLeft, setSecondsLeft] = useState(SPLASH_SECONDS)

  const dismiss = (path) => {
    sessionStorage.setItem('splashSeen', '1')
    setLeaving(true)
    window.setTimeout(() => {
      setVisible(false)
      if (path) navigate(path)
    }, 300)
  }

  useEffect(() => {
    if (!visible) return undefined
    const timer = window.setTimeout(() => dismiss(), SPLASH_SECONDS * 1000)
    const countdown = window.setInterval(() => {
      setSecondsLeft((value) => Math.max(0, value - 1))
    }, 1000)
    return () => {
      window.clearTimeout(timer)
      window.clearInterval(countdown)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [visible])

  if (!visible) return null
  const appName = t('appName')
  const isUrdu = /[\u0600-\u06FF]/.test(appName)
  return (
    <div className={`splash${leaving ? ' leaving' : ''}`} role="dialog" aria-label={appName}>
      <span className="splash-orb splash-orb-1" aria-hidden="true" />
      <span className="splash-orb splash-orb-2" aria-hidden="true" />
      <span className="splash-orb splash-orb-3" aria-hidden="true" />
      <div className="splash-inner">
        <div className="splash-logo-wrap">
          <img className="splash-logo" src="/logo.svg" alt="" width="120" height="120" />
        </div>
        <svg className="splash-ecg" viewBox="0 0 300 48" aria-hidden="true">
          <polyline points="0,24 70,24 88,24 100,8 114,40 126,24 170,24 182,14 194,34 204,24 300,24" />
        </svg>
        <h1 className="splash-title" aria-label={appName}>
          {isUrdu ? appName : appName.split('').map((letter, index) => (
            <span key={index} aria-hidden="true" style={{ animationDelay: `${index * 0.045}s` }}>
              {letter === ' ' ? '\u00A0' : letter}
            </span>
          ))}
        </h1>
        <p>{t('splashText')}</p>
        <div className="splash-actions">
          <button type="button" className="btn btn-accent" onClick={() => dismiss('/doctors')}>
            {t('patientTitle')}
          </button>
          <button type="button" className="btn btn-outline-light" onClick={() => dismiss('/doctor/login')}>
            {t('doctorTitle')}
          </button>
        </div>
        <button type="button" className="splash-skip" onClick={() => dismiss()}>
          {t('skip')}
        </button>
        <div className="splash-progress" aria-hidden="true">
          <span style={{ animationDuration: `${SPLASH_SECONDS}s` }} />
        </div>
        <p className="splash-wait" aria-live="polite">
          {t('splashWait', { seconds: secondsLeft })}
        </p>
      </div>
    </div>
  )
}

function PrivateSeo() {
  const { t } = useTranslation()
  const { pathname } = useLocation()
  const privatePath = /^(\/admin|\/patient\/(dashboard|login|register)|\/doctor\/(dashboard|appointments|profile|availability|media|reviews|messages|resubscription|password|login|register)|\/dashboard|\/forgot-password|\/reset-password)/.test(pathname)
  if (!privatePath) return null
  return <Seo title={t('appName')} description={t('footerAbout')} path={pathname} noindex />
}

export default function App() {
  // Native app setup (status bar, back button, bahir ke link).
  // Website par ye khamoshi se skip ho jata hai.
  useEffect(() => { initNative() }, [])

  return (
    <div className="app-shell">
      <Splash />
      <PrivateSeo />
      <Header />
      <Routes>
        <Route path="/" element={<HomePage />} />
        <Route path="/doctors" element={<DoctorsListingPage />} />
        <Route path="/doctors/city/:slug" element={<DoctorsListingPage landingType="city" />} />
        <Route path="/doctors/specialization/:slug" element={<DoctorsListingPage landingType="specialization" />} />
        <Route path="/doctors/:slug" element={<PublicDoctorProfilePage />} />
        <Route path="/privacy-policy" element={<PrivacyPolicyPage />} />
        <Route path="/terms" element={<TermsPage />} />
        <Route path="/medical-disclaimer" element={<MedicalDisclaimerPage />} />
        <Route path="/refund-policy" element={<RefundPolicyPage />} />
        <Route path="/patient/register" element={<RegisterPatientPage />} />
        <Route path="/patient/login" element={<LoginPage role="user" />} />
        <Route path="/doctor/register" element={<RegisterDoctorPage />} />
        <Route path="/doctor/login" element={<LoginPage role="doctor" />} />
        <Route path="/login" element={<RoleChooserPage mode="login" />} />
        <Route path="/register" element={<RoleChooserPage mode="register" />} />
        <Route path="/forgot-password" element={<ForgotPasswordPage />} />
        <Route path="/reset-password" element={<ResetPasswordPage />} />
        <Route path="/patient/dashboard" element={(
          <ProtectedRoute role="user"><PatientDashboardPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/dashboard" element={(
          <ProtectedRoute role="doctor"><DoctorDashboardPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/appointments" element={(
          <ProtectedRoute role="doctor"><DoctorAppointmentsPage /></ProtectedRoute>
        )} />
        <Route path="/doctor/profile" element={(
          <ProtectedRoute role="doctor"><DoctorProfilePage /></ProtectedRoute>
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
        <Route path="/admin/appointments" element={<ProtectedRoute role="admin"><AdminAppointmentsPage /></ProtectedRoute>} />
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
      <GetAppBanner />
      <Footer />
      <WhatsAppSupport />
    </div>
  )
}
