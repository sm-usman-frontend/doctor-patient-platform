import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../api/client'
import FormField, { FormAlert } from '../components/FormField'

export default function ResetPasswordPage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const token = params.get('token') || ''
  const [form, setForm] = useState({
    email: params.get('email') || '', password: '', password_confirmation: '',
  })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [done, setDone] = useState(false)
  const [busy, setBusy] = useState(false)

  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  const onSubmit = async (event) => {
    event.preventDefault()
    setBusy(true)
    setErrors({})
    setMessage('')
    try {
      await api.post('/auth/reset-password', { ...form, token })
      setDone(true)
      setTimeout(() => navigate('/patient/login'), 1500)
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
        <h1>{t('resetPassword')}</h1>
        {!token || !form.email ? (
          <>
            <div className="alert alert-warning" role="alert">{t('invalidResetLink')}</div>
            <p className="auth-links"><Link to="/forgot-password">{t('forgotPassword')}</Link></p>
          </>
        ) : done ? (
          <div className="alert alert-success" role="status">{t('resetDone')}</div>
        ) : (
          <>
            <FormAlert message={message} />
            <form onSubmit={onSubmit} noValidate>
              <FormField id="email" label={t('email')} error={errors.email}>
                <input id="email" type="email" className="form-control" autoComplete="email"
                  value={form.email} onChange={update('email')} required />
              </FormField>
              <FormField id="password" label={t('password')} error={errors.password}>
                <input id="password" type="password" className="form-control" autoComplete="new-password"
                  value={form.password} onChange={update('password')} required />
              </FormField>
              <FormField id="password_confirmation" label={t('passwordConfirmation')} error={errors.password_confirmation}>
                <input id="password_confirmation" type="password" className="form-control" autoComplete="new-password"
                  value={form.password_confirmation} onChange={update('password_confirmation')} required />
              </FormField>
              <button type="submit" className="btn btn-teal w-100" disabled={busy}>
                {busy ? t('pleaseWait') : t('resetPassword')}
              </button>
            </form>
          </>
        )}
      </div>
    </main>
  )
}
