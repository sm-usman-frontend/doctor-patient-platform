import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { extractErrors } from '../api/client'
import { useAuth } from '../auth/AuthContext'
import FormField, { FormAlert } from './FormField'

/** Patient/doctor apna account password confirm karke delete kar sakta hai. */
export default function DeleteAccountCard() {
  const { t } = useTranslation()
  const { deleteAccount } = useAuth()
  const navigate = useNavigate()
  const [password, setPassword] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')

  const submit = async (event) => {
    event.preventDefault()
    if (!confirmed || !window.confirm(t('confirmDeleteAccount'))) return
    setBusy(true); setMessage('')
    try {
      await deleteAccount(password)
      navigate('/', { replace: true })
    } catch (err) {
      setMessage(extractErrors(err, t('genericError')).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="admin-card border border-danger">
      <h2 className="admin-title text-danger">{t('deleteAccount')}</h2>
      <p>{t('deleteAccountWarning')}</p>
      <FormAlert message={message} />
      <form onSubmit={submit} noValidate>
        <FormField id="delete-account-password" label={t('currentPassword')}>
          <input id="delete-account-password" type="password" className="form-control"
            autoComplete="current-password" value={password} required
            onChange={(event) => setPassword(event.target.value)} />
        </FormField>
        <div className="form-check mb-3">
          <input id="delete-account-confirm" type="checkbox" className="form-check-input"
            checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} />
          <label className="form-check-label" htmlFor="delete-account-confirm">
            {t('deleteAccountConfirm')}
          </label>
        </div>
        <button type="submit" className="btn btn-outline-danger" disabled={busy || !confirmed || !password}>
          {busy ? t('pleaseWait') : t('deleteAccount')}
        </button>
      </form>
    </section>
  )
}
