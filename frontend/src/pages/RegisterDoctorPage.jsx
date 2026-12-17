import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import api, { extractErrors } from '../api/client'
import { useAuth } from '../auth/AuthContext'
import FormField, { FormAlert } from '../components/FormField'
import CityTypeahead from '../components/CityTypeahead'
import SpecializationTypeahead from '../components/SpecializationTypeahead'
import PaymentAccountBox from '../components/PaymentAccountBox'
import ClinicLocationFields from '../components/ClinicLocationFields'
import { locationErrorKey } from '../utils/clinicLocation'
import {
  IMAGE_ACCEPT, VIDEO_ACCEPT, isImageFile, isVideoFile,
  browserCanShowImage, browserCanPlayVideo,
} from '../utils/media'
const DAY_KEYS = [
  { day: 1, key: 'dayMonday' }, { day: 2, key: 'dayTuesday' },
  { day: 3, key: 'dayWednesday' }, { day: 4, key: 'dayThursday' },
  { day: 5, key: 'dayFriday' }, { day: 6, key: 'daySaturday' },
  { day: 0, key: 'daySunday' },
]
const STEP_KEYS = ['stepAccount', 'stepProfile', 'stepClinic', 'stepPayment', 'stepSubmit']
const FIELD_STEP = {
  name: 0, email: 0, phone: 0, password: 0, password_confirmation: 0,
  profile_picture: 1, name_ur: 1, specialization_id: 1, custom_specialization: 1, specialization_name: 1, qualifications: 1,
  pmdc_number: 1, experience_years: 1, about: 1, about_ur: 1,
  clinic_name: 2, address: 2, province_id: 2, city_id: 2, city_name: 2, fee: 2,
  latitude: 2, longitude: 2,
  consultation_in_clinic: 2, consultation_online: 2, availability: 2,
  clinic_image: 2, clinic_video: 2,
  payment_method: 3, payment_screenshot: 3,
}

export default function RegisterDoctorPage() {
  const { t, i18n } = useTranslation()
  const { registerDoctor } = useAuth()
  const navigate = useNavigate()
  const [step, setStep] = useState(0)
  const [lookups, setLookups] = useState({ provinces: [], specializations: [] })
  const [payment, setPayment] = useState({ fee: 1000, methods: [] })
  const [lookupsLoading, setLookupsLoading] = useState(true)
  const [form, setForm] = useState({
    name: '', email: '', phone: '', password: '', password_confirmation: '',
    name_ur: '', specialization_id: '', specialization_name: '', qualifications: '', pmdc_number: '',
    experience_years: '', about: '', about_ur: '',
    clinic_name: '', address: '', province_id: '', city_id: '', city_name: '', fee: '',
    latitude: '', longitude: '',
    consultation_in_clinic: true, consultation_online: false,
    payment_method: '',
  })
  const [days, setDays] = useState(() => DAY_KEYS.map(({ day }) => ({
    day, enabled: false, slots: [{ start_time: '09:00', end_time: '17:00' }],
  })))
  const [files, setFiles] = useState({
    profile_picture: null, clinic_image: null, clinic_video: null, payment_screenshot: null,
  })
  const [previews, setPreviews] = useState({})
  const [fileKeys, setFileKeys] = useState({})
  const previewsRef = useRef({})
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)
  const [showSuccess, setShowSuccess] = useState(false)

  useEffect(() => {
    Promise.all([
      api.get('/provinces'),
      api.get('/specializations'), api.get('/settings/payment-methods'),
    ]).then(([provinces, specializations, paymentMethods]) => {
      setLookups({
        provinces: provinces.data.data,
        specializations: specializations.data.data,
      })
      setPayment(paymentMethods.data.data)
    }).catch(() => setMessage(t('genericError')))
      .finally(() => setLookupsLoading(false))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  useEffect(() => { previewsRef.current = previews }, [previews])
  useEffect(() => () => {
    Object.values(previewsRef.current).forEach((url) => URL.revokeObjectURL(url))
  }, [])


  const label = (item) => (i18n.language === 'ur' && item?.name_ur ? item.name_ur : item?.name_en)
  const selectedMethod = payment.methods.find((method) => method.key === form.payment_method)

  const update = (field) => (event) => {
    const value = event.target.type === 'checkbox' ? event.target.checked : event.target.value
    setForm((current) => ({ ...current, [field]: value }))
  }

  const setFieldError = (field, text) => {
    setErrors((current) => {
      const next = { ...current }
      if (text) next[field] = [text]
      else delete next[field]
      return next
    })
  }

  const checkImage = (file, maxMb) => {
    if (!isImageFile(file)) return t('errImageType')
    if (file.size > maxMb * 1024 * 1024) return t('errImageSize', { max: maxMb })
    return ''
  }

  const onFile = (field, maxMb) => (event) => {
    const file = event.target.files?.[0] || null
    if (previews[field]) URL.revokeObjectURL(previews[field])
    const url = file ? URL.createObjectURL(file) : ''
    setPreviews((current) => ({ ...current, [field]: url }))
    setFiles((current) => ({ ...current, [field]: file }))
    setFieldError(field, file ? checkImage(file, maxMb) : '')
  }

  const onVideo = (event) => {
    const file = event.target.files?.[0] || null
    if (previews.clinic_video) URL.revokeObjectURL(previews.clinic_video)
    const url = file ? URL.createObjectURL(file) : ''
    setPreviews((current) => ({ ...current, clinic_video: url }))
    setFiles((current) => ({ ...current, clinic_video: file }))
    if (!file) { setFieldError('clinic_video', ''); return }
    if (!isVideoFile(file)) { setFieldError('clinic_video', t('errVideoType')); return }
    if (file.size > 10 * 1024 * 1024) { setFieldError('clinic_video', t('errVideoSize')); return }
    // Browser mein duration check, server par bhi ffprobe se dobara hoga.
    const video = document.createElement('video')
    video.preload = 'metadata'
    video.onloadedmetadata = () => {
      setFieldError('clinic_video', video.duration > 15.1 ? t('errVideoDuration') : '')
    }
    // Browser duration na parh sakay to reject nahi, server check karega.
    video.onerror = () => setFieldError('clinic_video', '')
    video.src = url
  }

  const removeFile = (field) => {
    if (previews[field]) URL.revokeObjectURL(previews[field])
    setPreviews((current) => ({ ...current, [field]: '' }))
    setFiles((current) => ({ ...current, [field]: null }))
    setFileKeys((current) => ({ ...current, [field]: (current[field] || 0) + 1 }))
    setFieldError(field, '')
  }

  const updateDay = (day, patch) => {
    setDays((current) => current.map((item) => (item.day === day ? { ...item, ...patch } : item)))
  }
  const updateSlot = (day, index, field, value) => {
    setDays((current) => current.map((item) => {
      if (item.day !== day) return item
      const slots = item.slots.map((slot, i) => (i === index ? { ...slot, [field]: value } : slot))
      return { ...item, slots }
    }))
  }

  const validateStep = (which) => {
    const next = {}
    const required = (field) => {
      if (!String(form[field] ?? '').trim()) next[field] = [t('errRequired')]
    }
    if (which === 0) {
      required('name'); required('email'); required('phone')
      required('password'); required('password_confirmation')
      if (form.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) next.email = [t('errEmail')]
      const phone = form.phone.replace(/[\s\-()]+/g, '')
      if (form.phone && !/^(\+92|0)3\d{9}$/.test(phone)) next.phone = [t('errPhone')]
      if (form.password && form.password.length < 8) next.password = [t('errPasswordShort')]
      if (form.password && form.password_confirmation && form.password !== form.password_confirmation) {
        next.password_confirmation = [t('errPasswordMatch')]
      }
    }
    if (which === 1) {
      required('specialization_name')
      required('qualifications')
      required('experience_years'); required('about')
      if (form.about.length > 1000) next.about = [t('errAboutLong')]
      if (form.about_ur.length > 1000) next.about_ur = [t('errAboutLong')]
      if (files.profile_picture) {
        const problem = checkImage(files.profile_picture, 2)
        if (problem) next.profile_picture = [problem]
      }
    }
    if (which === 2) {
      required('address'); required('province_id'); required('city_name')
      const locationProblem = locationErrorKey(form.latitude, form.longitude)
      if (locationProblem) next.latitude = [t(locationProblem)]
      if (!form.consultation_in_clinic && !form.consultation_online) {
        next.consultation_in_clinic = [t('errConsultation')]
      }
      for (const item of days) {
        if (!item.enabled) continue
        const sorted = [...item.slots].sort((a, b) => a.start_time.localeCompare(b.start_time))
        for (let i = 0; i < sorted.length; i += 1) {
          if (!sorted[i].start_time || !sorted[i].end_time || sorted[i].end_time <= sorted[i].start_time) {
            next.availability = [t('errSlotTime')]
          } else if (i > 0 && sorted[i].start_time < sorted[i - 1].end_time) {
            next.availability = [t('errSlotOverlap')]
          }
        }
      }
      if (files.clinic_image) {
        const problem = checkImage(files.clinic_image, 5)
        if (problem) next.clinic_image = [problem]
      }
      if (errors.clinic_video) next.clinic_video = errors.clinic_video
    }
    if (which === 3) {
      if (files.payment_screenshot && !form.payment_method) {
        next.payment_method = [t('errPaymentMethod')]
      }
      if (files.payment_screenshot) {
        const problem = checkImage(files.payment_screenshot, 5)
        if (problem) next.payment_screenshot = [problem]
      }
    }
    setErrors(next)
    return Object.keys(next).length === 0
  }

  const goNext = () => {
    if (validateStep(step)) {
      setMessage('')
      setStep((current) => Math.min(current + 1, 4))
      window.scrollTo({ top: 0, behavior: 'smooth' })
    }
  }
  const goBack = () => setStep((current) => Math.max(current - 1, 0))

  const onSubmit = async (event) => {
    event.preventDefault()
    for (let which = 0; which < 4; which += 1) {
      if (!validateStep(which)) { setStep(which); return }
    }
    setBusy(true)
    setErrors({})
    setMessage('')
    try {
      const payload = new FormData()
      const fields = [
        'name', 'email', 'phone', 'password', 'password_confirmation', 'name_ur',
        'qualifications', 'pmdc_number', 'experience_years',
        'about', 'about_ur', 'clinic_name', 'address', 'province_id',
        'fee', 'payment_method',
      ]
      fields.forEach((field) => {
        if (form[field] !== '' && form[field] !== null) payload.append(field, form[field])
      })
      // Likha hua naam hi jata hai, suggestion select ki ho to id bhi.
      if (form.specialization_name.trim()) {
        payload.append('specialization_name', form.specialization_name.trim())
      }
      if (form.specialization_id) {
        payload.append('specialization_id', form.specialization_id)
      }
      if (form.city_id) payload.append('city_id', form.city_id)
      else if (form.city_name.trim()) payload.append('city_name', form.city_name.trim())
      // Clinic location optional hai: dono bhare hon tabhi bhejo.
      if (form.latitude.trim() && form.longitude.trim()) {
        payload.append('latitude', form.latitude.trim())
        payload.append('longitude', form.longitude.trim())
      }
      payload.append('consultation_in_clinic', form.consultation_in_clinic ? '1' : '0')
      payload.append('consultation_online', form.consultation_online ? '1' : '0')
      payload.append('preferred_locale', i18n.language === 'ur' ? 'ur' : 'en')
      const availability = days
        .filter((item) => item.enabled)
        .flatMap((item) => item.slots.map((slot) => ({
          day_of_week: item.day, start_time: slot.start_time, end_time: slot.end_time, is_active: true,
        })))
      payload.append('availability', JSON.stringify(availability))
      Object.entries(files).forEach(([field, file]) => {
        if (file) payload.append(field, file)
      })
      await registerDoctor(payload)
      setShowSuccess(true)
    } catch (error) {
      const extracted = extractErrors(error, t('genericError'))
      setErrors(extracted.fields)
      setMessage(extracted.message)
      const firstField = Object.keys(extracted.fields)[0]?.split('.')[0]
      if (firstField && FIELD_STEP[firstField] !== undefined) setStep(FIELD_STEP[firstField])
    } finally {
      setBusy(false)
    }
  }

  const fileInput = (field, labelText, accept, onChange) => {
    const showImage = previews[field] && accept.includes('image') && files[field]
      && browserCanShowImage(files[field].name)
    const showVideo = previews[field] && accept.includes('video') && files[field]
      && browserCanPlayVideo(files[field].name)
    return (
      <FormField id={field} label={labelText} error={errors[field]}>
        <input key={fileKeys[field] || 0} id={field} type="file" accept={accept}
          className="form-control" onChange={onChange} />
        {(showImage || showVideo) && (
          <span className="file-preview-wrap">
            {showImage && <img src={previews[field]} alt="" className="upload-preview" />}
            {showVideo && (
              // eslint-disable-next-line jsx-a11y/media-has-caption
              <video src={previews[field]} className="upload-preview" controls muted playsInline />
            )}
            <button type="button" className="file-remove-btn" onClick={() => removeFile(field)}
              aria-label={`${t('removeFile')}: ${labelText}`}>
              <span aria-hidden="true">✕</span> {t('removeFile')}
            </button>
          </span>
        )}
        {files[field] && (
          <small className="text-muted d-block mt-1">{files[field].name}</small>
        )}
        {files[field] && !showImage && !showVideo && (
          <span className="file-remove-row d-block">
            <button type="button" className="file-remove-btn" onClick={() => removeFile(field)}
              aria-label={`${t('removeFile')}: ${labelText}`}>
              <span aria-hidden="true">✕</span> {t('removeFile')}
            </button>
          </span>
        )}
      </FormField>
    )
  }

  const specializationName = form.specialization_name
  const cityName = form.city_name

  return (
    <main className="container auth-page">
      <div className="auth-card auth-card-wide">
        <h1>{t('doctorRegister')}</h1>
        <p className="text-muted">{t('stepOf', { current: step + 1, total: 5 })}</p>
        <div className="progress step-progress" role="progressbar"
          aria-valuenow={step + 1} aria-valuemin="1" aria-valuemax="5">
          <div className="progress-bar" style={{ width: `${((step + 1) / 5) * 100}%` }} />
        </div>
        <ol className="step-names">
          {STEP_KEYS.map((key, index) => (
            <li key={key} className={index === step ? 'active' : ''} aria-current={index === step ? 'step' : undefined}>
              {index + 1}. {t(key)}
            </li>
          ))}
        </ol>
        <FormAlert message={message} />
        {lookupsLoading ? <p role="status">{t('loading')}</p> : (
          <form onSubmit={onSubmit} noValidate>
            {step === 0 && (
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
                      placeholder="03001234567" value={form.phone} onChange={update('phone')} required />
                  </FormField>
                </div>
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
            )}

            {step === 1 && (
              <>
                {fileInput('profile_picture', t('profilePicture'), IMAGE_ACCEPT, onFile('profile_picture', 2))}
                <div className="row">
                  <div className="col-md-6">
                    <FormField id="name_ur" label={t('nameUr')} error={errors.name_ur}>
                      <input id="name_ur" className="form-control" value={form.name_ur} onChange={update('name_ur')} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField id="specialization_name" label={t('specialization')}
                      error={errors.specialization_name || errors.specialization_id}>
                      <SpecializationTypeahead
                        id="specialization_name"
                        options={lookups.specializations}
                        value={form.specialization_id}
                        text={form.specialization_name}
                        onSelect={(item, typed) => setForm((current) => ({
                          ...current,
                          specialization_id: item ? item.id : '',
                          specialization_name: typed,
                        }))}
                      />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField id="qualifications" label={t('qualifications')} error={errors.qualifications}>
                      <input id="qualifications" className="form-control" placeholder="MBBS, FCPS"
                        value={form.qualifications} onChange={update('qualifications')} required />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField id="pmdc_number" label={t('pmdcNumber')} error={errors.pmdc_number}>
                      <input id="pmdc_number" className="form-control"
                        value={form.pmdc_number} onChange={update('pmdc_number')} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField id="experience_years" label={t('experienceYears')} error={errors.experience_years}>
                      <input id="experience_years" type="number" min="0" max="70" className="form-control"
                        value={form.experience_years} onChange={update('experience_years')} required />
                    </FormField>
                  </div>
                </div>
                <FormField id="about" label={t('aboutDoctor')} error={errors.about}>
                  <textarea id="about" className="form-control" rows="4" maxLength="1000"
                    value={form.about} onChange={update('about')} required />
                </FormField>
                <FormField id="about_ur" label={t('aboutUr')} error={errors.about_ur}>
                  <textarea id="about_ur" className="form-control" rows="3" maxLength="1000"
                    value={form.about_ur} onChange={update('about_ur')} />
                </FormField>
              </>
            )}

            {step === 2 && (
              <>
                <div className="row">
                  <div className="col-md-6">
                    <FormField id="clinic_name" label={t('clinicName')} error={errors.clinic_name}>
                      <input id="clinic_name" className="form-control"
                        value={form.clinic_name} onChange={update('clinic_name')} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField id="fee" label={t('consultationFee')} error={errors.fee}>
                      <input id="fee" type="number" min="0" className="form-control"
                        value={form.fee} onChange={update('fee')} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField id="city_name" label={t('city')} error={errors.city_id || errors.city_name}>
                      <CityTypeahead
                        id="city_name"
                        value={form.city_id}
                        text={form.city_name}
                        onSelect={(city, typed) => setForm((current) => ({
                          ...current,
                          city_id: city ? city.id : '',
                          city_name: typed,
                          ...(city ? { province_id: String(city.province_id) } : {}),
                        }))}
                      />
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
                </div>
                <FormField id="address" label={t('address')} error={errors.address}>
                  <textarea id="address" className="form-control" rows="2"
                    value={form.address} onChange={update('address')} required />
                </FormField>
                <ClinicLocationFields
                  idPrefix="register"
                  latitude={form.latitude}
                  longitude={form.longitude}
                  errors={errors}
                  onChange={(latitude, longitude) => setForm(
                    (current) => ({ ...current, latitude, longitude }),
                  )}
                />
                <fieldset className="mb-3">
                  <legend className="form-label fw-semibold">{t('consultationOptions')}</legend>
                  <div className="form-check form-check-inline">
                    <input id="consultation_in_clinic" type="checkbox" className="form-check-input"
                      checked={form.consultation_in_clinic} onChange={update('consultation_in_clinic')} />
                    <label className="form-check-label" htmlFor="consultation_in_clinic">{t('inClinic')}</label>
                  </div>
                  <div className="form-check form-check-inline">
                    <input id="consultation_online" type="checkbox" className="form-check-input"
                      checked={form.consultation_online} onChange={update('consultation_online')} />
                    <label className="form-check-label" htmlFor="consultation_online">{t('online')}</label>
                  </div>
                  {errors.consultation_in_clinic && (
                    <div className="invalid-feedback d-block" role="alert">{errors.consultation_in_clinic[0]}</div>
                  )}
                </fieldset>
                <fieldset className="mb-3">
                  <legend className="form-label fw-semibold">{t('availability')}</legend>
                  {errors.availability && (
                    <div className="invalid-feedback d-block mb-2" role="alert">{errors.availability[0]}</div>
                  )}
                  {days.map((item) => {
                    const dayKey = DAY_KEYS.find((entry) => entry.day === item.day).key
                    return (
                      <div key={item.day} className="availability-day">
                        <div className="form-check">
                          <input id={`day-${item.day}`} type="checkbox" className="form-check-input"
                            checked={item.enabled}
                            onChange={(event) => updateDay(item.day, { enabled: event.target.checked })} />
                          <label className="form-check-label fw-semibold" htmlFor={`day-${item.day}`}>{t(dayKey)}</label>
                        </div>
                        {item.enabled && (
                          <div className="availability-slots">
                            {item.slots.map((slot, index) => (
                              <div key={index} className="availability-slot">
                                <input type="time" className="form-control" aria-label={`${t(dayKey)} start`}
                                  value={slot.start_time}
                                  onChange={(event) => updateSlot(item.day, index, 'start_time', event.target.value)} />
                                <span aria-hidden="true">–</span>
                                <input type="time" className="form-control" aria-label={`${t(dayKey)} end`}
                                  value={slot.end_time}
                                  onChange={(event) => updateSlot(item.day, index, 'end_time', event.target.value)} />
                                {item.slots.length > 1 && (
                                  <button type="button" className="btn btn-outline-danger btn-sm"
                                    onClick={() => updateDay(item.day, {
                                      slots: item.slots.filter((_, i) => i !== index),
                                    })}>
                                    {t('removeSlot')}
                                  </button>
                                )}
                              </div>
                            ))}
                            <button type="button" className="btn btn-outline-teal btn-sm"
                              onClick={() => updateDay(item.day, {
                                slots: [...item.slots, { start_time: '17:00', end_time: '21:00' }],
                              })}>
                              {t('addSlot')}
                            </button>
                          </div>
                        )}
                      </div>
                    )
                  })}
                </fieldset>
                {fileInput('clinic_image', t('clinicImage'), IMAGE_ACCEPT, onFile('clinic_image', 5))}
                {fileInput('clinic_video', t('clinicVideo'), VIDEO_ACCEPT, onVideo)}
              </>
            )}

            {step === 3 && (
              <>
                <div className="alert alert-info" role="status">
                  <strong>{t('registrationFee', { fee: payment.fee })}</strong>
                  <div>{t('paymentNote')}</div>
                </div>
                <FormField id="payment_method" label={t('selectPaymentMethod')} error={errors.payment_method}>
                  <select id="payment_method" className="form-select"
                    value={form.payment_method} onChange={update('payment_method')}>
                    <option value="">{t('selectPaymentMethod')}</option>
                    {payment.methods.map((method) => (
                      <option key={method.key} value={method.key}>{method.name}</option>
                    ))}
                  </select>
                </FormField>
                <PaymentAccountBox method={selectedMethod} />
                {fileInput('payment_screenshot', t('paymentScreenshot'), IMAGE_ACCEPT, onFile('payment_screenshot', 5))}
              </>
            )}

            {step === 4 && (
              <div>
                <h2 className="h5 fw-bold">{t('reviewTitle')}</h2>
                <dl className="row review-list">
                  <dt className="col-sm-4">{t('name')}</dt><dd className="col-sm-8">{form.name}</dd>
                  <dt className="col-sm-4">{t('email')}</dt><dd className="col-sm-8">{form.email}</dd>
                  <dt className="col-sm-4">{t('phone')}</dt><dd className="col-sm-8">{form.phone}</dd>
                  <dt className="col-sm-4">{t('specialization')}</dt><dd className="col-sm-8">{specializationName}</dd>
                  <dt className="col-sm-4">{t('city')}</dt><dd className="col-sm-8">{cityName}</dd>
                  <dt className="col-sm-4">{t('registrationFee', { fee: payment.fee })}</dt>
                  <dd className="col-sm-8">
                    {selectedMethod ? selectedMethod.name : '—'} ·{' '}
                    {files.payment_screenshot ? t('screenshotUploaded') : t('noScreenshot')}
                  </dd>
                </dl>
              </div>
            )}

            <div className="step-buttons">
              {step > 0 && (
                <button type="button" className="btn btn-outline-teal" onClick={goBack} disabled={busy}>
                  {t('back')}
                </button>
              )}
              {step < 4 ? (
                <button type="button" className="btn btn-teal" onClick={goNext}>
                  {t('next')}
                </button>
              ) : (
                <button type="submit" className="btn btn-teal" disabled={busy}>
                  {busy ? t('pleaseWait') : t('submitRegistration')}
                </button>
              )}
            </div>
          </form>
        )}
        <p className="auth-links">
          {t('haveAccount')} <Link to="/doctor/login">{t('login')}</Link>
        </p>
      </div>

      {showSuccess && (
        <div className="success-overlay" role="dialog" aria-modal="true" aria-labelledby="success-title">
          <div className="success-modal">
            <div className="success-icon" aria-hidden="true">✓</div>
            <h2 id="success-title">{t('successTitle')}</h2>
            <p>{t('successText')}</p>
            <button type="button" className="btn btn-teal w-100" onClick={() => navigate('/', { replace: true })}>
              {t('backToHome')}
            </button>
          </div>
        </div>
      )}
    </main>
  )
}
