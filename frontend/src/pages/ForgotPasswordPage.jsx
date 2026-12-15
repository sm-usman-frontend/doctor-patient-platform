import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../api/client'
import FormField, { FormAlert } from '../components/FormField'

export default function ForgotPasswordPage() {
  const { t } = useTranslation()
  const [email, setEmail] = useState('')
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [sent, setSent] = useState(false)
  const [busy, setBusy] = useState(false)

  const onSubmit = async (event) => {
    event.preventDefault()
    setBusy(true)
    setErrors({})
    setMessage('')
    try {
      await api.post('/auth/forgot-password', { email })
      setSent(true)
    } catch (error) {
      const extracted = extractErrors(error, t('genericError'))
      setErrors(extracted.fields)
      setMessage(extracted.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="container auth-page">
      <div className="auth-card">
        <h1>{t('forgotPassword')}</h1>
        <p>{t('forgotText')}</p>
        <FormAlert message={message} />
        {sent ? (
          <div className="alert alert-success" role="status">{t('forgotSent')}</div>
        ) : (
          <form onSubmit={onSubmit} noValidate>
            <FormField id="email" label={t('email')} error={errors.email}>
              <input id="email" type="email" className="form-control" autoComplete="email"
                value={email} onChange={(e) => setEmail(e.target.value)} required />
            </FormField>
            <button type="submit" className="btn btn-teal w-100" disabled={busy}>
              {busy ? t('pleaseWait') : t('sendResetLink')}
            </button>
          </form>
        )}
        <p className="auth-links"><Link to="/patient/login">{t('backToLogin')}</Link></p>
      </div>
    </main>
  )
}
