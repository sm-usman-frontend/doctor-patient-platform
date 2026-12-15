import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'

/**
 * Login/Register se pehle chooser screen:
 * Patient ya Doctor, do bare card. Header ka Login aur
 * Create account seedha patient par nahi jata.
 */
export default function RoleChooserPage({ mode }) {
  const { t } = useTranslation()
  const isLogin = mode === 'login'

  return (
    <main className="container auth-page">
      <div className="auth-card auth-card-wide text-center">
        <h1>{isLogin ? t('loginChooserTitle') : t('registerChooserTitle')}</h1>
        <p className="text-muted">{isLogin ? t('loginChooserText') : t('registerChooserText')}</p>
        <div className="row g-3 mt-2">
          <div className="col-md-6">
            <Link className="role-chooser-card" to={isLogin ? '/patient/login' : '/patient/register'}>
              <span className="role-chooser-icon" aria-hidden="true">🧑</span>
              <strong>{isLogin ? t('loginAsPatient') : t('registerAsPatient')}</strong>
              <small>{t('patientCardText')}</small>
            </Link>
          </div>
          <div className="col-md-6">
            <Link className="role-chooser-card" to={isLogin ? '/doctor/login' : '/doctor/register'}>
              <span className="role-chooser-icon" aria-hidden="true">🩺</span>
              <strong>{isLogin ? t('loginAsDoctor') : t('registerAsDoctor')}</strong>
              <small>{t('doctorCardText')}</small>
            </Link>
          </div>
        </div>
        <p className="auth-links mt-4">
          {isLogin ? (
            <>{t('noAccount')} <Link to="/register">{t('register')}</Link></>
          ) : (
            <>{t('haveAccount')} <Link to="/login">{t('login')}</Link></>
          )}
        </p>
      </div>
    </main>
  )
}
