import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { isNativeApp } from '../utils/native'

/**
 * Website par "Get the app" banner.
 *
 * Asal Play/App Store link abhi nahi hain, fake link nahi lagta.
 * Is ki jagah website PWA hai: enabled Install App button browser
 * ka install prompt kholta hai. Prompt na mile to browser menu se
 * Add to Home Screen ki hidayat dikhti hai. Native app ke andar
 * ye banner bilkul nahi dikhta.
 */
export default function GetAppBanner() {
  const { t } = useTranslation()
  const [installPrompt, setInstallPrompt] = useState(null)
  const [installed, setInstalled] = useState(
    () => typeof window !== 'undefined'
      && window.matchMedia('(display-mode: standalone)').matches,
  )
  const [showHelp, setShowHelp] = useState(false)

  useEffect(() => {
    const onPrompt = (event) => {
      event.preventDefault()
      setInstallPrompt(event)
    }
    const onInstalled = () => {
      setInstalled(true)
      setInstallPrompt(null)
    }
    window.addEventListener('beforeinstallprompt', onPrompt)
    window.addEventListener('appinstalled', onInstalled)
    return () => {
      window.removeEventListener('beforeinstallprompt', onPrompt)
      window.removeEventListener('appinstalled', onInstalled)
    }
  }, [])

  if (isNativeApp()) return null

  const playUrl = (import.meta.env.VITE_GOOGLE_PLAY_URL || '').trim()
  const appStoreUrl = (import.meta.env.VITE_APP_STORE_URL || '').trim()

  const install = async () => {
    if (installPrompt) {
      await installPrompt.prompt()
      const choice = await installPrompt.userChoice
      if (choice?.outcome === 'accepted') setInstalled(true)
      setInstallPrompt(null)
    } else {
      setShowHelp(true)
    }
  }

  return (
    <section className="get-app-banner" aria-label={t('getAppTitle')}>
      <div className="get-app-inner">
        <img className="get-app-logo" src="/logo.svg" alt="" width="56" height="56" loading="lazy" />
        <div className="get-app-text">
          <h2>{t('getAppTitle')}</h2>
          <p>{installed ? t('appInstalled') : t('installAppText')}</p>
          {showHelp && !installed && <p className="mt-1">{t('installInstructions')}</p>}
          {!playUrl && !appStoreUrl && <p className="mt-1"><small>{t('storeComingSoon')}</small></p>}
        </div>
        <div className="get-app-buttons">
          {!installed && (
            <button type="button" className="btn btn-navy" onClick={install}>
              ⬇ {t('installApp')}
            </button>
          )}
          {playUrl && (
            <a className="btn btn-navy" href={playUrl} target="_blank" rel="noreferrer">
              ▶ {t('getOnGooglePlay')}
            </a>
          )}
          {appStoreUrl && (
            <a className="btn btn-navy" href={appStoreUrl} target="_blank" rel="noreferrer">
              {t('downloadAppStore')}
            </a>
          )}
        </div>
      </div>
    </section>
  )
}
