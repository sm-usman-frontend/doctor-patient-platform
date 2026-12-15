import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import en from './locales/en.json'
import ur from './locales/ur.json'

const queryLanguage = new URLSearchParams(window.location.search).get('lang')
const savedLanguage = ['en', 'ur'].includes(queryLanguage)
  ? queryLanguage
  : localStorage.getItem('language') || 'en'

i18n.use(initReactI18next).init({
  resources: {
    en: { translation: en },
    ur: { translation: ur },
  },
  lng: savedLanguage,
  fallbackLng: 'en',
  interpolation: { escapeValue: false },
})

export function applyLanguage(language) {
  const dir = language === 'ur' ? 'rtl' : 'ltr'
  document.documentElement.lang = language
  document.documentElement.dir = dir
  localStorage.setItem('language', language)
}

applyLanguage(savedLanguage)

export default i18n
