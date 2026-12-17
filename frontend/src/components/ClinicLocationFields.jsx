import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import FormField from './FormField'
import { getCurrentPosition, roundCoordinate } from '../utils/geolocation'

/**
 * Clinic ki exact location (optional): "Meri mojooda location use karo"
 * button geolocation se lat/lng bhar deta hai, haath se bhi likh sakte
 * hain, aur saaf karne ka option bhi hai.
 * latitude/longitude string values hain ('' = khali), onChange(lat, lng).
 */
export default function ClinicLocationFields({
  idPrefix, latitude, longitude, onChange, errors = {},
}) {
  const { t } = useTranslation()
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [notice, setNotice] = useState('')

  const useMyLocation = async () => {
    setBusy(true); setMessage(''); setNotice('')
    try {
      const position = await getCurrentPosition()
      onChange(
        String(roundCoordinate(position.latitude)),
        String(roundCoordinate(position.longitude)),
      )
      setNotice(t('locationFilled'))
    } catch (error) {
      setMessage(error.code === 'denied' ? t('locationDenied')
        : error.code === 'unsupported' ? t('locationUnsupported') : t('locationError'))
    } finally {
      setBusy(false)
    }
  }

  const hasLocation = Boolean(String(latitude ?? '').trim() || String(longitude ?? '').trim())

  return (
    <fieldset className="clinic-location mb-3">
      <legend className="form-label fw-semibold">{t('clinicLocation')}</legend>
      <p className="text-muted">{t('clinicLocationText')}</p>
      {message && <div className="alert alert-warning" role="alert">{message}</div>}
      {notice && <div className="alert alert-success" role="status">{notice}</div>}
      <div className="d-flex flex-wrap gap-2 mb-3">
        <button type="button" className="btn btn-outline-teal" disabled={busy} onClick={useMyLocation}>
          <span aria-hidden="true">📍</span> {busy ? t('locating') : t('useMyLocation')}
        </button>
        {hasLocation && (
          <button
            type="button"
            className="btn btn-outline-danger"
            onClick={() => { onChange('', ''); setNotice(''); setMessage('') }}
          >
            {t('clearLocation')}
          </button>
        )}
      </div>
      <div className="row">
        <div className="col-sm-6">
          <FormField id={`${idPrefix}-latitude`} label={t('latitude')} error={errors.latitude}>
            <input
              id={`${idPrefix}-latitude`}
              className="form-control"
              inputMode="decimal"
              dir="ltr"
              placeholder="34.01510"
              value={latitude ?? ''}
              onChange={(event) => onChange(event.target.value, longitude ?? '')}
            />
          </FormField>
        </div>
        <div className="col-sm-6">
          <FormField id={`${idPrefix}-longitude`} label={t('longitude')} error={errors.longitude}>
            <input
              id={`${idPrefix}-longitude`}
              className="form-control"
              inputMode="decimal"
              dir="ltr"
              placeholder="71.52490"
              value={longitude ?? ''}
              onChange={(event) => onChange(latitude ?? '', event.target.value)}
            />
          </FormField>
        </div>
      </div>
    </fieldset>
  )
}
