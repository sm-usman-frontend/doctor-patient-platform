import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'

export default function HomePage() {
  const { t } = useTranslation()
  const [query, setQuery] = useState('')
  const [notice, setNotice] = useState('')

  const onSearch = (event) => {
    event.preventDefault()
    setNotice(t('searchComingSoon'))
  }

  return (
    <main className="container hero">
      <h1>{t('appName')}</h1>
      <p className="tagline">{t('tagline')}</p>
      <form className="search-box" onSubmit={onSearch}>
        <input
          type="search"
          value={query}
          onChange={(e) => setQuery(e.target.value)}
          placeholder={t('searchPlaceholder')}
          aria-label={t('search')}
        />
        <button type="submit">{t('search')}</button>
      </form>
      {notice && <p className="notice" role="status">{notice}</p>}
      <div className="row g-4 role-cards">
        <div className="col-md-6">
          <div className="role-card">
            <span className="role-icon" aria-hidden="true">🧑</span>
            <span className="role-title">{t('patientTitle')}</span>
            <span className="role-text">{t('patientText')}</span>
            <span className="role-actions">
              <Link className="btn btn-teal" to="/patient/register">{t('registerAsPatient')}</Link>
              <Link className="btn btn-outline-teal" to="/patient/login">{t('loginAsPatient')}</Link>
            </span>
          </div>
        </div>
        <div className="col-md-6">
          <div className="role-card">
            <span className="role-icon" aria-hidden="true">🩺</span>
            <span className="role-title">{t('doctorTitle')}</span>
            <span className="role-text">{t('doctorText')}</span>
            <span className="role-actions">
              <Link className="btn btn-teal" to="/doctor/register">{t('registerAsDoctor')}</Link>
              <Link className="btn btn-outline-teal" to="/doctor/login">{t('loginAsDoctor')}</Link>
            </span>
          </div>
        </div>
      </div>
    </main>
  )
}
