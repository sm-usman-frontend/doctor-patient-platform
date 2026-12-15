import { useState } from 'react'
import { Routes, Route } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { applyLanguage } from './i18n'
import './App.css'

function Home() {
  const { t, i18n } = useTranslation()
  const [query, setQuery] = useState('')
  const [notice, setNotice] = useState('')
  const changeLanguage = (language) => { i18n.changeLanguage(language); applyLanguage(language) }
  const onSearch = (event) => { event.preventDefault(); setNotice(t('comingSoon')) }
  return (
    <div className="app-shell">
      <header className="topbar">
        <div className="brand"><span className="brand-mark" aria-hidden="true">+</span><span>{t('appName')}</span></div>
        <div className="language-toggle" role="group" aria-label="Language">
          <button type="button" className={i18n.language === 'en' ? 'active' : ''} onClick={() => changeLanguage('en')}>EN</button>
          <button type="button" className={i18n.language === 'ur' ? 'active' : ''} onClick={() => changeLanguage('ur')}>اردو</button>
        </div>
      </header>
      <main className="container hero">
        <h1>{t('appName')}</h1>
        <p className="tagline">{t('tagline')}</p>
        <form className="search-box" onSubmit={onSearch}>
          <input type="search" value={query} onChange={(e) => setQuery(e.target.value)} placeholder={t('searchPlaceholder')} aria-label={t('search')} />
          <button type="submit">{t('search')}</button>
        </form>
        {notice && <p className="notice" role="status">{notice}</p>}
        <div className="row g-4 role-cards">
          <div className="col-md-6">
            <button type="button" className="role-card" onClick={() => setNotice(t('comingSoon'))}>
              <span className="role-icon" aria-hidden="true">🧑</span>
              <span className="role-title">{t('patientTitle')}</span>
              <span className="role-text">{t('patientText')}</span>
            </button>
          </div>
          <div className="col-md-6">
            <button type="button" className="role-card" onClick={() => setNotice(t('comingSoon'))}>
              <span className="role-icon" aria-hidden="true">🩺</span>
              <span className="role-title">{t('doctorTitle')}</span>
              <span className="role-text">{t('doctorText')}</span>
            </button>
          </div>
        </div>
      </main>
    </div>
  )
}

export default function App() {
  return (<Routes><Route path="/" element={<Home />} /><Route path="*" element={<Home />} /></Routes>)
}
