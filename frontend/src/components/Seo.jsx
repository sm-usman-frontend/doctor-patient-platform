import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { siteUrl } from '../utils/siteUrl'

function setMeta(selector, attributes) {
  let element = document.head.querySelector(selector)
  if (!element) {
    element = document.createElement('meta')
    document.head.appendChild(element)
  }
  Object.entries(attributes).forEach(([name, value]) => element.setAttribute(name, value))
  element.dataset.seoManaged = 'true'
}

function setLink(rel, href, hreflang) {
  const selector = hreflang
    ? `link[rel="${rel}"][hreflang="${hreflang}"]`
    : `link[rel="${rel}"]:not([hreflang])`
  let element = document.head.querySelector(selector)
  if (!element) {
    element = document.createElement('link')
    element.rel = rel
    if (hreflang) element.hreflang = hreflang
    document.head.appendChild(element)
  }
  element.href = href
  element.dataset.seoManaged = 'true'
}

/**
 * Har public page ke title, description, canonical, hreflang,
 * Open Graph/Twitter tags aur JSON-LD ek hi jagah se set hotay hain.
 *
 * Sach ye hai ke React SPA mein ye tags JavaScript chalne ke baad
 * bante hain. Google aam taur par JS chala kar index kar leta hai,
 * lekin WhatsApp/Facebook share preview aur behtareen SEO ke liye
 * launch par prerender ya SSR lagana hoga (README Phase 9 dekhein).
 */
export default function Seo({
  title,
  description,
  path = '/',
  image,
  type = 'website',
  noindex = false,
  jsonLd,
}) {
  const { t, i18n } = useTranslation()
  const language = i18n.language === 'ur' ? 'ur' : 'en'
  const canonical = siteUrl(path)
  const imageUrl = image || siteUrl('/logo.svg')
  const fullTitle = title.includes(t('appName')) ? title : `${title} | ${t('appName')}`
  const jsonLdText = jsonLd ? JSON.stringify(jsonLd) : ''

  useEffect(() => {
    document.title = fullTitle
    document.documentElement.lang = language
    document.documentElement.dir = language === 'ur' ? 'rtl' : 'ltr'

    setMeta('meta[name="description"]', { name: 'description', content: description })
    setMeta('meta[name="robots"]', {
      name: 'robots',
      content: noindex ? 'noindex,nofollow' : 'index,follow',
    })
    setLink('canonical', canonical)
    setLink('alternate', `${canonical}?lang=en`, 'en')
    setLink('alternate', `${canonical}?lang=ur`, 'ur')
    setLink('alternate', canonical, 'x-default')

    setMeta('meta[property="og:title"]', { property: 'og:title', content: fullTitle })
    setMeta('meta[property="og:description"]', { property: 'og:description', content: description })
    setMeta('meta[property="og:type"]', { property: 'og:type', content: type })
    setMeta('meta[property="og:url"]', { property: 'og:url', content: canonical })
    setMeta('meta[property="og:image"]', { property: 'og:image', content: imageUrl })
    setMeta('meta[property="og:site_name"]', { property: 'og:site_name', content: t('appName') })
    setMeta('meta[property="og:locale"]', {
      property: 'og:locale',
      content: language === 'ur' ? 'ur_PK' : 'en_PK',
    })
    setMeta('meta[name="twitter:card"]', { name: 'twitter:card', content: 'summary_large_image' })
    setMeta('meta[name="twitter:title"]', { name: 'twitter:title', content: fullTitle })
    setMeta('meta[name="twitter:description"]', { name: 'twitter:description', content: description })
    setMeta('meta[name="twitter:image"]', { name: 'twitter:image', content: imageUrl })

    let script = document.head.querySelector('script[data-seo-jsonld="true"]')
    if (jsonLdText) {
      if (!script) {
        script = document.createElement('script')
        script.type = 'application/ld+json'
        script.dataset.seoJsonld = 'true'
        document.head.appendChild(script)
      }
      // JSON.stringify se bana text hai, user ka HTML nahi chalta.
      script.textContent = jsonLdText
    } else if (script) {
      script.remove()
    }
  }, [canonical, description, fullTitle, imageUrl, jsonLdText, language, noindex, t, type])

  return null
}
