export default function FormField({ id, label, error, children }) {
  return (
    <div className="mb-3 text-start">
      <label className="form-label fw-semibold" htmlFor={id}>{label}</label>
      {children}
      {error?.length > 0 && (
        <div className="invalid-feedback d-block" role="alert">{error[0]}</div>
      )}
    </div>
  )
}

export function FormAlert({ message }) {
  if (!message) return null
  return <div className="alert alert-danger" role="alert">{message}</div>
}
