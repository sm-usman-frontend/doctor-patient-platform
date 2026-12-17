import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../api/client'
import { DoctorCard } from './public/PublicPages'
import SearchBox from '../components/SearchBox'
import NearMeSearch from '../components/NearMeSearch'
import Seo from '../components/Seo'
import { siteUrl } from '../utils/siteUrl'

function localizedName(item, ur) {
  return ur && item.name_ur ? item.name_ur : item.name_en
}

/** Specialization ke naam se munasib icon (sirf sajawat, aria-hidden). */
function specializationIcon(name = '') {
  const n = name.toLowerCase()
  if (n.includes('cardio') || n.includes('heart')) return '♥'
  if (n.includes('derma') || n.includes('skin')) return '✋'
  if (n.includes('pediatric') || n.includes('child')) return '🧒'
  if (n.includes('gyne') || n.includes('obstetric')) return '🌸'
  if (n.includes('ent') || n.includes('ear')) return '👂'
  if (n.includes('dent')) return '🦷'
  if (n.includes('ophthal') || n.includes('eye')) return '👁'
  if (n.includes('ortho') || n.includes('bone')) return '🦴'
  if (n.includes('neuro') || n.includes('brain')) return '🧠'
  if (n.includes('psych')) return '💬'
  if (n.includes('gastro') || n.includes('stomach')) return '🩻'
  if (n.includes('pulmo') || n.includes('lung') || n.includes('chest')) return '🫁'
  if (n.includes('uro') || n.includes('kidney') || n.includes('nephro')) return '💧'
  if (n.includes('onco') || n.includes('cancer')) return '🎗'
  if (n.includes('radio')) return '📷'
  if (n.includes('physio')) return '🏃'
  if (n.includes('surg')) return '⚕'
  if (n.includes('endo') || n.includes('diabetes')) return '🩸'
  return '🩺'
}

/** Apni banayi hui medical SVG illustration, koi bahir ki tasveer nahi. */
function HeroIllustration() {
  return (
    <svg className="hero-illustration" viewBox="0 0 340 150" aria-hidden="true" focusable="false">
      <circle cx="70" cy="75" r="52" fill="rgba(255,255,255,.16)" />
      <circle cx="270" cy="75" r="52" fill="rgba(255,255,255,.16)" />
      <circle cx="170" cy="70" r="58" fill="rgba(255,255,255,.22)" />
      {/* Doctor */}
      <circle cx="170" cy="52" r="17" fill="#fff" />
      <path d="M138 118c4-24 16-34 32-34s28 10 32 34z" fill="#fff" />
      <path d="M163 92h14v8h8v12h-8v8h-14v-8h-8V100h8z" fill="#0e9aa7" />
      <path d="M150 84c0 14 8 22 20 22" fill="none" stroke="#12324a" strokeWidth="4" strokeLinecap="round" />
      <circle cx="172" cy="106" r="5" fill="#f4a261" />
      {/* Patient */}
      <circle cx="70" cy="58" r="13" fill="#ffe3c7" />
      <path d="M46 112c3-18 12-26 24-26s21 8 24 26z" fill="#f4a261" />
      {/* Dil / heartbeat */}
      <path d="M270 96c-16-12-24-20-24-30 0-8 6-13 13-13 5 0 9 3 11 7 2-4 6-7 11-7 7 0 13 5 13 13 0 10-8 18-24 30z" fill="#f4a261" />
      <path d="M238 118h18l5-10 8 18 5-8h22" fill="none" stroke="#fff" strokeWidth="4" strokeLinecap="round" strokeLinejoin="round" />
      <path d="M34 128h52M254 34h52" stroke="rgba(255,255,255,.55)" strokeWidth="4" strokeLinecap="round" />
    </svg>
  )
}

/** Scroll par section halka sa fade/slide ho, reduced motion par band. */
function Reveal({ children, className = '' }) {
  const ref = useRef(null)
  useEffect(() => {
    const node = ref.current
    if (!node) return undefined
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches
      || !('IntersectionObserver' in window)) {
      node.classList.add('in-view')
      return undefined
    }
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('in-view')
          observer.unobserve(entry.target)
        }
      })
    }, { threshold: 0.08 })
    observer.observe(node)
    return () => observer.disconnect()
  }, [])
  return <div ref={ref} className={`reveal ${className}`}>{children}</div>
}

function HowCard({ title, steps }) {
  return (
    <div className="how-card">
      <h3>{title}</h3>
      {steps.map((step, index) => (
        <div className="how-step" key={step.title}>
          <span className="step-number" aria-hidden="true">{index + 1}</span>
          <div>
            <strong>{step.title}</strong>
            <p>{step.text}</p>
          </div>
        </div>
      ))}
    </div>
  )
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

  const onSearch = (text) => {
    // Smart search: English, Urdu aur Roman Urdu ek hi box mein,
    // masalan "Dil ka doctor in Peshawar" ya "دل کا ڈاکٹر پشاور".
    navigate(text ? `/doctors?q=${encodeURIComponent(text)}` : '/doctors')
  }

  const featured = home?.featured_doctors || []
  const specializations = home?.specializations || []
  const cities = home?.cities || []
  const popular = [t('popularDil'), t('popularBachon'), t('popularSkin')]

  return (
    <main className="hero">
      <Seo
        title={t('seoHomeTitle')}
        description={t('seoHomeDescription')}
        path="/"
        jsonLd={{
          '@context': 'https://schema.org',
          '@type': 'WebSite',
          name: t('appName'),
          url: siteUrl('/'),
          inLanguage: ['en-PK', 'ur-PK'],
          potentialAction: {
            '@type': 'SearchAction',
            target: `${siteUrl('/doctors')}?q={search_term_string}`,
            'query-input': 'required name=search_term_string',
          },
        }}
      />
      <section className="hero-band">
        <div className="container">
          <HeroIllustration />
          <h1>{t('heroTitle')}</h1>
          <p className="hero-text">{t('heroText')}</p>
          <SearchBox
            id="home-search"
            value={query}
            onValueChange={setQuery}
            onSearch={onSearch}
            placeholder={t('searchPlaceholder')}
          />
          <div className="popular-searches">
            <span>{t('popularSearchesLabel')}:</span>
            {popular.map((term) => (
              <button key={term} type="button" onClick={() => onSearch(term)}>{term}</button>
            ))}
          </div>
          <NearMeSearch variant="hero" initialQuery={query} />
        </div>
      </section>

      <div className="container home-body">
        <Reveal>
          <section className="home-section">
            <div className="home-section-heading">
              <div>
                <h2>{t('featuredDoctors')}</h2>
                <p className="section-text">{t('featuredDoctorsText')}</p>
              </div>
              <Link to="/doctors">{t('viewAllDoctors')}</Link>
            </div>
            {error && <div className="alert alert-danger" role="alert">{error}</div>}
            {loading ? (
              <div className="row g-3" aria-hidden="true">
                {[1, 2, 3, 4].map((item) => (
                  <div key={item} className="col-md-6 col-xl-3">
                    <div className="doctor-card skeleton-card">
                      <div className="skeleton skeleton-photo" />
                      <div className="doctor-card-body flex-grow-1">
                        <div className="skeleton skeleton-line w-75" />
                        <div className="skeleton skeleton-line w-50" />
                        <div className="skeleton skeleton-line w-25" />
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            ) : featured.length === 0 ? (
              <div className="admin-card empty-state">
                <div className="empty-icon" aria-hidden="true">🩺</div>
                <strong>{t('noDoctorsYet')}</strong>
                <p>{t('emptyDoctorsHint')}</p>
              </div>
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
        </Reveal>

        <Reveal>
          <section className="home-section">
            <h2>{t('specializations')}</h2>
              <p className="section-text">{t('specializationsText')}</p>
              {specializations.length === 0 ? (
                <div className="admin-card empty-state">
                  <div className="empty-icon" aria-hidden="true">🩺</div>
                  <p>{t('noSpecializationsYet')}</p>
                </div>
              ) : (
              <div className="home-chip-grid">
                {specializations.map((item) => (
                  <Link key={item.id} className="home-chip" to={`/doctors/specialization/${item.slug}`}>
                    <span className="chip-icon" aria-hidden="true">
                      {specializationIcon(item.name_en)}
                    </span>
                    <span>
                      <strong>{localizedName(item, ur)}</strong>
                      <small>{t('doctorsCount', { count: item.doctors_count })}</small>
                    </span>
                  </Link>
                ))}
              </div>
              )}
          </section>
        </Reveal>

        <Reveal>
          <section className="home-section">
            <h2>{t('cities')}</h2>
              <p className="section-text">{t('citiesText')}</p>
              {cities.length === 0 ? (
                <div className="admin-card empty-state">
                  <div className="empty-icon" aria-hidden="true">📍</div>
                  <p>{t('noCitiesYet')}</p>
                </div>
              ) : (
              <div className="home-chip-grid">
                {cities.map((item) => (
                  <Link key={item.id} className="home-chip" to={`/doctors/city/${item.slug}`}>
                    <span className="chip-icon" aria-hidden="true">📍</span>
                    <span>
                      <strong>{localizedName(item, ur)}</strong>
                      <small>{t('doctorsCount', { count: item.doctors_count })}</small>
                    </span>
                  </Link>
                ))}
              </div>
              )}
          </section>
        </Reveal>

        <Reveal>
          <section className="home-section">
            <h2>{t('howItWorks')}</h2>
            <p className="section-text">{t('tagline')}</p>
            <div className="how-grid">
              <HowCard
                title={t('howPatientTitle')}
                steps={[1, 2, 3].map((n) => ({
                  title: t(`howPatient${n}Title`), text: t(`howPatient${n}Text`),
                }))}
              />
              <HowCard
                title={t('howDoctorTitle')}
                steps={[1, 2, 3].map((n) => ({
                  title: t(`howDoctor${n}Title`), text: t(`howDoctor${n}Text`),
                }))}
              />
            </div>
          </section>
        </Reveal>

        <Reveal>
          <section className="join-band">
            <div>
              <h2>{t('joinAsDoctorTitle')}</h2>
              <p>{t('joinAsDoctorText')}</p>
            </div>
            <Link className="btn btn-accent" to="/doctor/register">{t('registerAsDoctor')}</Link>
          </section>
        </Reveal>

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
      </div>
    </main>
  )
}
