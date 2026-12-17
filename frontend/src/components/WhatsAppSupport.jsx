import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../api/client'

function internationalPhone(phone) {
  const digits = String(phone || '').replace(/\D/g, '')
  if (digits.startsWith('92')) return digits
  if (digits.startsWith('0')) return `92${digits.slice(1)}`
  return digits
}

/**
 * Har page par WhatsApp support ka floating button.
 * Number aur hours /settings/support se aate hain; number na ho ya
 * request fail ho to button bilkul nahi dikhta (jhoota number nahi).
 * RTL mein inset-inline-end ki wajah se sahi side par rehta hai.
 */
export default function WhatsAppSupport() {
  const { t } = useTranslation()
  const [support, setSupport] = useState(null)

  useEffect(() => {
    let cancelled = false
    api.get('/settings/support')
      .then((response) => { if (!cancelled) setSupport(response.data.data) })
      .catch(() => { if (!cancelled) setSupport(null) })
    return () => { cancelled = true }
  }, [])

  const number = internationalPhone(support?.whatsapp_number)
  if (!number) return null
  const hours = support?.support_hours
  const label = hours
    ? `${t('whatsappSupport')} — ${t('supportHoursLabel', { hours })}`
    : t('whatsappSupport')

  return (
    <a
      className="whatsapp-support"
      href={`https://wa.me/${number}`}
      target="_blank"
      rel="noreferrer"
      title={label}
      aria-label={label}
    >
      <svg className="whatsapp-support-icon" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
        <path fill="currentColor" d="M16 3C9.4 3 4 8.3 4 14.9c0 2.6.8 5 2.4 7L4.6 29l7.3-1.9c1.3.7 2.7 1 4.1 1 6.6 0 12-5.3 12-11.9C28 8.3 22.6 3 16 3zm0 21.7c-1.3 0-2.6-.4-3.8-1l-.3-.2-2.8.7.8-2.7-.2-.3a9.7 9.7 0 0 1-1.5-5.3C8.2 10.6 11.7 7.2 16 7.2s7.8 3.4 7.8 7.7-3.5 9.8-7.8 9.8zm4.3-7.3c-.2-.1-1.4-.7-1.6-.8-.2-.1-.4-.1-.6.1-.2.3-.6.8-.8 1-.1.2-.3.2-.5.1a9.6 9.6 0 0 1-4.7-4.1c-.4-.6.3-.6 1-2 .1-.2 0-.4 0-.5l-.7-1.8c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3-.9.9-1.1 2.1-.2 3.9a16.4 16.4 0 0 0 6.2 5.5c2.3 1 2.8.8 3.7.6.6-.1 1.4-.6 1.6-1.1.2-.6.2-1 .1-1.1 0-.1-.2-.2-.4-.3z" />
      </svg>
      <span className="whatsapp-support-text">
        <strong>{t('whatsappSupport')}</strong>
        {hours && <small>{t('supportHoursLabel', { hours })}</small>}
      </span>
    </a>
  )
}
