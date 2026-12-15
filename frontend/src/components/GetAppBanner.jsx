import { useTranslation } from 'react-i18next'
import { isNativeApp } from '../utils/native'

/**
 * Website par "Get the app" banner.
 * Store link frontend .env se aate hain:
 *   VITE_GOOGLE_PLAY_URL, VITE_APP_STORE_URL
 * Link khali hon to fake link nahi lagta, sirf "jald aa raha hai"
 * likha aata hai. Native app ke andar ye banner bilkul nahi dikhta.
 */
export default function GetAppBanner() {
  const { t } = useTranslation()

  if (isNativeApp()) return null

  const playUrl = (import.meta.env.VITE_GOOGLE_PLAY_URL || '').trim()
  const appStoreUrl = (import.meta.env.VITE_APP_STORE_URL || '').trim()
  const hasLinks = Boolean(playUrl || appStoreUrl)

  return (
    <section className="get-app-banner" aria-label={t('getAppTitle')}>
      <div className="get-app-inner">
        <img className="get-app-logo" src="/logo.svg" alt="" width="56" height="56" loading="lazy" />
        <div className="get-app-text">
          <h2>{t('getAppTitle')}</h2>
          <p>{hasLinks ? t('getAppText') : t('getAppComingSoon')}</p>
        </div>
        <div className="get-app-buttons">
          {playUrl ? (
            <a className="btn btn-navy" href={playUrl} target="_blank" rel="noreferrer">
              ▶ {t('getOnGooglePlay')}
            </a>
          ) : (
            <span className="btn btn-navy disabled" aria-disabled="true">
              ▶ {t('getOnGooglePlay')}
            </span>
          )}
          {appStoreUrl ? (
            <a className="btn btn-navy" href={appStoreUrl} target="_blank" rel="noreferrer">
              {t('downloadAppStore')}
            </a>
          ) : (
            <span className="btn btn-navy disabled" aria-disabled="true">
              {t('downloadAppStore')}
            </span>
          )}
        </div>
      </div>
    </section>
  )
}
