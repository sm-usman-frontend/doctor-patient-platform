import { useState } from 'react'
import { useTranslation } from 'react-i18next'

/**
 * Select kiye hue EasyPaisa/JazzCash ka account title aur number
 * saaf box mein, copy button ke sath.
 */
export default function PaymentAccountBox({ method }) {
  const { t } = useTranslation()
  const [copied, setCopied] = useState('')

  if (!method) return null
  if (!method.account_number) {
    return <div className="alert alert-warning" role="status">{t('paymentAccountSoon')}</div>
  }

  const copy = async (text, which) => {
    try {
      await navigator.clipboard.writeText(text)
      setCopied(which)
      window.setTimeout(() => setCopied(''), 2000)
    } catch {
      setCopied('')
    }
  }

  return (
    <div className="payment-account" role="status">
      <p className="mb-2"><strong>{method.name}</strong></p>
      <div className="payment-account-row">
        <span>{t('accountTitle')}: <strong>{method.account_title}</strong></span>
        <button type="button" className="btn btn-outline-teal btn-sm"
          onClick={() => copy(method.account_title, 'title')}>
          {copied === 'title' ? t('copied') : t('copy')}
        </button>
      </div>
      <div className="payment-account-row">
        <span>{t('accountNumber')}: <strong dir="ltr">{method.account_number}</strong></span>
        <button type="button" className="btn btn-outline-teal btn-sm"
          onClick={() => copy(method.account_number, 'number')}>
          {copied === 'number' ? t('copied') : t('copy')}
        </button>
      </div>
    </div>
  )
}
