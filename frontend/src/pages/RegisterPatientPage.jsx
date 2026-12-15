import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { dashboardPathFor, useAuth } from '../auth/AuthContext'
import { extractErrors } from '../api/client'
import FormField, { FormAlert } from '../components/FormField'

export default function RegisterPatientPage() {
  const { t, i18n } = useTranslation()
  const { registerPatient } = useAuth()
  const navigate = useNavigate()
  const [form, setForm] = useState({
    name: '', email: '', phone: '', password: '', password_confirmation: '',
  })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)

  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  const onSubmit = async (event) => {
    event.preventDefault()
    setBusy(true)
    setErrors({})
    setMessage('')
    try {
      const user = await registerPatient({
        ...form,
        phone: form.phone || null,
        preferred_locale: i18n.language === 'ur' ? 'ur' : 'en',
      })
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
        <h1>{t('patientRegister')}</h1>
        <FormAlert message={message} />
        <form onSubmit={onSubmit} noValidate>
          <FormField id="name" label={t('name')} error={errors.name}>
            <input id="name" className="form-control" autoComplete="name"
              value={form.name} onChange={update('name')} required />
          </FormField>
          <FormField id="email" label={t('email')} error={errors.email}>
            <input id="email" type="email" className="form-control" autoComplete="email"
              value={form.email} onChange={update('email')} required />
          </FormField>
          <FormField id="phone" label={t('phoneOptional')} error={errors.phone}>
            <input id="phone" type="tel" className="form-control" autoComplete="tel"
              value={form.phone} onChange={update('phone')} />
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
            {busy ? t('pleaseWait') : t('register')}
          </button>
        </form>
        <p className="auth-links">
          {t('haveAccount')} <Link to="/patient/login">{t('login')}</Link>
        </p>
      </div>
    </main>
  )
}
