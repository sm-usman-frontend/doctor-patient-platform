import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../api/client'
import { DoctorCard } from './public/PublicPages'

function localizedName(item, ur) {
  return ur && item.name_ur ? item.name_ur : item.name_en
}

export default function HomePage() {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const navigate = useNavigate()
  const [query, setQuery] = useState('')
  const [home, setHome] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    api.get('/home')
      .then((response) => setHome(response.data.data))
      .catch((err) => setError(extractErrors(err, t('genericError')).message))
      .finally(() => setLoading(false))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const onSearch = (event) => {
    event.preventDefault()
    // Abhi simple naam/specialization/city search hai.
    // Smart English/Urdu/Roman Urdu search Phase 7 mein aayegi.
    navigate(query.trim() ? `/doctors?q=${encodeURIComponent(query.trim())}` : '/doctors')
  }

  const featured = home?.featured_doctors || []
  const specializations = home?.specializations || []
  const cities = home?.cities || []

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

      <section className="home-section">
        <div className="home-section-heading">
          <h2>{t('featuredDoctors')}</h2>
          <Link to="/doctors">{t('viewAllDoctors')}</Link>
        </div>
        {error && <div className="alert alert-danger" role="alert">{error}</div>}
        {loading ? <p role="status">{t('loading')}</p> : featured.length === 0 ? (
          <div className="admin-card text-center"><p className="mb-0">{t('noDoctorsYet')}</p></div>
        ) : (
          <div className="row g-3 text-start">
            {featured.map((doctor) => (
              <div key={doctor.id} className="col-md-6 col-xl-3">
                <DoctorCard doctor={doctor} />
              </div>
            ))}
          </div>
        )}
      </section>

      {specializations.length > 0 && (
        <section className="home-section">
          <h2>{t('specializations')}</h2>
          <div className="home-chip-grid">
            {specializations.map((item) => (
              <Link key={item.id} className="home-chip" to={`/doctors?specialization_id=${item.id}`}>
                <strong>{localizedName(item, ur)}</strong>
                <small>{t('doctorsCount', { count: item.doctors_count })}</small>
              </Link>
            ))}
          </div>
        </section>
      )}

      {cities.length > 0 && (
        <section className="home-section">
          <h2>{t('cities')}</h2>
          <div className="home-chip-grid">
            {cities.map((item) => (
              <Link key={item.id} className="home-chip" to={`/doctors?city_id=${item.id}`}>
                <strong>{localizedName(item, ur)}</strong>
                <small>{t('doctorsCount', { count: item.doctors_count })}</small>
              </Link>
            ))}
          </div>
        </section>
      )}

      <div className="row g-4 role-cards">
        <div className="col-md-6">
          <div className="role-card">
            <span className="role-icon" aria-hidden="true">🧑</span>
            <span className="role-title">{t('patientTitle')}</span>
            <span className="role-text">{t('patientText')}</span>
            <span className="role-actions">
              <Link className="btn btn-teal" to="/doctors">{t('browseDoctors')}</Link>
              <Link className="btn btn-outline-teal" to="/patient/register">{t('registerAsPatient')}</Link>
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
