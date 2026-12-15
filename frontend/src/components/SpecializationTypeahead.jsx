import { useEffect, useMemo, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'

/**
 * Specialization typeahead: doctor likhna shuru kare to milti julti
 * specializations suggestions mein aati hain. Jo naam woh likhe wohi
 * accept ho jata hai, "Other" select karne ki zaroorat nahi. Naam
 * list mein na ho to backend wohi naam bana leta hai.
 *
 * Props:
 *  id, options (specializations list), value (selected id ya ''),
 *  text (input mein dikhne wala naam), onSelect(spec|null, typedText)
 */
export default function SpecializationTypeahead({ id, options = [], value, text, onSelect }) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(-1)
  const wrapRef = useRef(null)

  useEffect(() => {
    const onDocClick = (event) => {
      if (wrapRef.current && !wrapRef.current.contains(event.target)) setOpen(false)
    }
    document.addEventListener('mousedown', onDocClick)
    return () => document.removeEventListener('mousedown', onDocClick)
  }, [])

  const label = (item) => (ur && item.name_ur ? item.name_ur : item.name_en)

  const suggestions = useMemo(() => {
    const term = (text || '').trim().toLowerCase()
    if (term.length < 1) return options.slice(0, 10)
    return options
      .filter((item) => [item.name_en, item.name_ur, item.name_roman]
        .filter(Boolean)
        .some((name) => name.toLowerCase().includes(term)))
      .slice(0, 10)
  }, [options, text])

  const onChange = (event) => {
    // Type karte hi purani selection khatam, likha naam hi chalega
    // jab tak suggestion select na ho.
    onSelect(null, event.target.value)
    setOpen(true)
    setActive(-1)
  }

  const choose = (item) => {
    onSelect(item, label(item))
    setOpen(false)
  }

  const onKeyDown = (event) => {
    if (!open || suggestions.length === 0) return
    if (event.key === 'ArrowDown') {
      event.preventDefault()
      setActive((current) => Math.min(current + 1, suggestions.length - 1))
    } else if (event.key === 'ArrowUp') {
      event.preventDefault()
      setActive((current) => Math.max(current - 1, 0))
    } else if (event.key === 'Enter' && active >= 0) {
      event.preventDefault()
      choose(suggestions[active])
    } else if (event.key === 'Escape') {
      setOpen(false)
    }
  }

  return (
    <div className="city-typeahead" ref={wrapRef}>
      <input
        id={id}
        className="form-control"
        value={text || ''}
        placeholder={t('specializationTypePlaceholder')}
        autoComplete="off"
        role="combobox"
        aria-expanded={open}
        aria-controls={`${id}-listbox`}
        onChange={onChange}
        onKeyDown={onKeyDown}
        onFocus={() => setOpen(true)}
        required
      />
      {open && suggestions.length > 0 && (
        <ul className="city-suggestions" id={`${id}-listbox`} role="listbox">
          {suggestions.map((item, index) => (
            <li key={item.id} role="option" aria-selected={index === active}
              className={index === active ? 'active' : ''}>
              <button type="button" onMouseDown={(event) => { event.preventDefault(); choose(item) }}>
                <span className="city-suggestion-main">
                  <strong>{label(item)}</strong>
                  {item.name_roman && item.name_roman !== item.name_en && (
                    <small>{item.name_roman}</small>
                  )}
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
      {!value && (text || '').trim().length >= 2 && (
        <small className="text-muted d-block mt-1">{t('specializationCustomHint')}</small>
      )}
    </div>
  )
}
