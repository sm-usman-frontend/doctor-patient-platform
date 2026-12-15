import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { dashboardPathFor, useAuth } from '../auth/AuthContext'
import { extractErrors } from '../api/client'
import FormField, { FormAlert } from '../components/FormField'

export default function LoginPage({ role }) {
  const { t } = useTranslation()
  const { login } = useAuth()
  const navigate = useNavigate()
  const [form, setForm] = useState({ email: '', password: '' })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)

  const isDoctor = role === 'doctor'
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  const onSubmit = async (event) => {
    event.preventDefault()
    setBusy(true)
    setErrors({})
    setMessage('')
    try {
      const user = await login(form.email, form.password)
      navigate(dashboardPathFor(user), { replace: true })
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
        <h1>{isDoctor ? t('doctorLogin') : t('patientLogin')}</h1>
        <FormAlert message={message} />
        <form onSubmit={onSubmit} noValidate>
          <FormField id="email" label={t('email')} error={errors.email}>
            <input id="email" type="email" className="form-control" autoComplete="email"
              value={form.email} onChange={update('email')} required />
          </FormField>
          <FormField id="password" label={t('password')} error={errors.password}>
            <input id="password" type="password" className="form-control" autoComplete="current-password"
              value={form.password} onChange={update('password')} required />
          </FormField>
          <button type="submit" className="btn btn-teal w-100" disabled={busy}>
            {busy ? t('pleaseWait') : t('login')}
          </button>
        </form>
        <p className="auth-links">
          <Link to="/forgot-password">{t('forgotPassword')}</Link>
        </p>
        <p className="auth-links">
          {t('noAccount')}{' '}
          <Link to={isDoctor ? '/doctor/register' : '/patient/register'}>{t('register')}</Link>
        </p>
      </div>
    </main>
  )
}
