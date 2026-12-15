import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../api/client'
import { dashboardPathFor, useAuth } from '../auth/AuthContext'
import FormField, { FormAlert } from '../components/FormField'

export default function RegisterDoctorPage() {
  const { t, i18n } = useTranslation()
  const { registerDoctor } = useAuth()
  const navigate = useNavigate()
  const [lookups, setLookups] = useState({ provinces: [], cities: [], specializations: [] })
  const [lookupsLoading, setLookupsLoading] = useState(true)
  const [form, setForm] = useState({
    name: '', email: '', phone: '', password: '', password_confirmation: '',
    specialization_id: '', qualifications: '', experience_years: '',
    address: '', province_id: '', city_id: '', about: '',
  })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    Promise.all([
      api.get('/provinces'),
      api.get('/cities'),
      api.get('/specializations'),
    ]).then(([provinces, cities, specializations]) => {
      setLookups({
        provinces: provinces.data.data,
        cities: cities.data.data,
        specializations: specializations.data.data,
      })
    }).catch(() => setMessage(t('genericError')))
      .finally(() => setLookupsLoading(false))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const cities = useMemo(() => {
    if (!form.province_id) return lookups.cities
    return lookups.cities.filter((city) => String(city.province_id) === String(form.province_id))
  }, [lookups.cities, form.province_id])

  const label = (item) => (i18n.language === 'ur' && item.name_ur ? item.name_ur : item.name_en)
  const update = (field) => (event) => {
    const value = event.target.value
    setForm((current) => ({
      ...current,
      [field]: value,
      // Province badle to purana city saaf kar do.
      ...(field === 'province_id' ? { city_id: '' } : {}),
    }))
  }

  const onSubmit = async (event) => {
    event.preventDefault()
    setBusy(true)
    setErrors({})
    setMessage('')
    try {
      const user = await registerDoctor({
        ...form,
        specialization_id: Number(form.specialization_id),
        experience_years: Number(form.experience_years),
        province_id: Number(form.province_id),
        city_id: Number(form.city_id),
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
      <div className="auth-card auth-card-wide">
        <h1>{t('doctorRegister')}</h1>
        <FormAlert message={message} />
        {lookupsLoading ? <p role="status">{t('loading')}</p> : (
          <form onSubmit={onSubmit} noValidate>
            <div className="row">
              <div className="col-md-6">
                <FormField id="name" label={t('name')} error={errors.name}>
                  <input id="name" className="form-control" autoComplete="name"
                    value={form.name} onChange={update('name')} required />
                </FormField>
              </div>
              <div className="col-md-6">
                <FormField id="email" label={t('email')} error={errors.email}>
                  <input id="email" type="email" className="form-control" autoComplete="email"
                    value={form.email} onChange={update('email')} required />
                </FormField>
              </div>
              <div className="col-md-6">
                <FormField id="phone" label={t('phone')} error={errors.phone}>
                  <input id="phone" type="tel" className="form-control" autoComplete="tel"
                    value={form.phone} onChange={update('phone')} required />
                </FormField>
              </div>
              <div className="col-md-6">
                <FormField id="specialization_id" label={t('specialization')} error={errors.specialization_id}>
                  <select id="specialization_id" className="form-select"
                    value={form.specialization_id} onChange={update('specialization_id')} required>
                    <option value="">{t('selectSpecialization')}</option>
                    {lookups.specializations.map((item) => (
                      <option key={item.id} value={item.id}>{label(item)}</option>
                    ))}
                  </select>
                </FormField>
              </div>
              <div className="col-md-6">
                <FormField id="qualifications" label={t('qualifications')} error={errors.qualifications}>
                  <input id="qualifications" className="form-control" placeholder="MBBS, FCPS"
                    value={form.qualifications} onChange={update('qualifications')} required />
                </FormField>
              </div>
              <div className="col-md-6">
                <FormField id="experience_years" label={t('experienceYears')} error={errors.experience_years}>
                  <input id="experience_years" type="number" min="0" max="70" className="form-control"
                    value={form.experience_years} onChange={update('experience_years')} required />
                </FormField>
              </div>
              <div className="col-md-6">
                <FormField id="province_id" label={t('province')} error={errors.province_id}>
                  <select id="province_id" className="form-select"
                    value={form.province_id} onChange={update('province_id')} required>
                    <option value="">{t('selectProvince')}</option>
                    {lookups.provinces.map((item) => (
                      <option key={item.id} value={item.id}>{label(item)}</option>
                    ))}
                  </select>
                </FormField>
              </div>
              <div className="col-md-6">
                <FormField id="city_id" label={t('city')} error={errors.city_id}>
                  <select id="city_id" className="form-select"
                    value={form.city_id} onChange={update('city_id')} required>
                    <option value="">{t('selectCity')}</option>
                    {cities.map((item) => (
                      <option key={item.id} value={item.id}>{label(item)}</option>
                    ))}
                  </select>
                </FormField>
              </div>
            </div>
            <FormField id="address" label={t('address')} error={errors.address}>
              <textarea id="address" className="form-control" rows="2"
                value={form.address} onChange={update('address')} required />
            </FormField>
            <FormField id="about" label={t('aboutDoctor')} error={errors.about}>
              <textarea id="about" className="form-control" rows="4" maxLength="1000"
                value={form.about} onChange={update('about')} required />
            </FormField>
            <div className="row">
              <div className="col-md-6">
                <FormField id="password" label={t('password')} error={errors.password}>
                  <input id="password" type="password" className="form-control" autoComplete="new-password"
                    value={form.password} onChange={update('password')} required />
                </FormField>
              </div>
              <div className="col-md-6">
                <FormField id="password_confirmation" label={t('passwordConfirmation')} error={errors.password_confirmation}>
                  <input id="password_confirmation" type="password" className="form-control" autoComplete="new-password"
                    value={form.password_confirmation} onChange={update('password_confirmation')} required />
                </FormField>
              </div>
            </div>
            <button type="submit" className="btn btn-teal w-100" disabled={busy}>
              {busy ? t('pleaseWait') : t('register')}
            </button>
          </form>
        )}
        <p className="auth-links">
          {t('haveAccount')} <Link to="/doctor/login">{t('login')}</Link>
        </p>
      </div>
    </main>
  )
}
