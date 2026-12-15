import { Capacitor } from '@capacitor/core'
import { App } from '@capacitor/app'
import { Browser } from '@capacitor/browser'
import { SplashScreen } from '@capacitor/splash-screen'
import { StatusBar, Style } from '@capacitor/status-bar'

/**
 * Native app (Capacitor) ki pehchan aur setup.
 * Website par ye sab khamoshi se skip ho jata hai, web par koi asar nahi.
 */
export const isNativeApp = () => Capacitor.isNativePlatform()
export const nativePlatform = () => Capacitor.getPlatform() // 'android' | 'ios' | 'web'

let initialized = false

export async function initNative() {
  if (initialized || !isNativeApp()) return
  initialized = true

  // Status bar brand teal rang mein, safed text ke sath.
  try {
    await StatusBar.setStyle({ style: Style.Dark })
    await StatusBar.setBackgroundColor({ color: '#0e9aa7' })
  } catch {
    // Kuch devices par status bar plugin jawab nahi deta, app phir bhi chale.
  }

  // Native splash band karo. Web wali splash app mein nahi dikhti
  // (App.jsx mein check hai) taake dohari splash na aye.
  try {
    await SplashScreen.hide()
  } catch {
    // Splash pehle hi band ho to koi masla nahi.
  }

  // Android back button: history ho to peeche jao,
  // pehle page par ho to tasdeeq ke baad app band karo.
  App.addListener('backButton', ({ canGoBack }) => {
    if (canGoBack) {
      window.history.back()
      return
    }
    const urdu = document.documentElement.lang === 'ur'
    const message = urdu ? 'کیا آپ ایپ بند کرنا چاہتے ہیں؟' : 'Do you want to close the app?'
    if (window.confirm(message)) {
      App.exitApp()
    }
  })

  // Bahir ke link (WhatsApp, doosri websites) app ke andar phansne ke
  // bajaye system browser / asal app mein khulein. tel: link phone
  // dialer kholta hai, woh WebView khud sambhal leta hai.
  document.addEventListener('click', (event) => {
    const anchor = event.target.closest?.('a[href]')
    if (!anchor) return
    const href = anchor.getAttribute('href') || ''
    if (/^https?:\/\//i.test(href)) {
      let url
      try {
        url = new URL(href)
      } catch {
        return
      }
      const isWhatsApp = /(^|\.)wa\.me$/i.test(url.hostname)
        || /(^|\.)whatsapp\.com$/i.test(url.hostname)
      if (isWhatsApp || anchor.target === '_blank') {
        event.preventDefault()
        Browser.open({ url: href }).catch(() => {
          window.location.href = href
        })
      }
    }
  })
}
