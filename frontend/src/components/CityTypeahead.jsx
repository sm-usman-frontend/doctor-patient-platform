import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../api/client'

/**
 * Poore Pakistan ka city typeahead.
 *
 * Shehar type karte hi milte julte naam province/district ke sath
 * aate hain. Suggestion select karne par province khud set ho jata
 * hai. Shehar list mein na ho to likha hua naam hi custom city ban
 * jata hai (allowCustom), registration rukti nahi.
 *
 * Props:
 *  value       selected city id ('' agar custom ya khali)
 *  text        input mein dikhne wala naam
 *  provinceId  filter ke liye (optional)
 *  onSelect    (city|null, typedText) => void
 *  allowCustom custom naam allow hai ya nahi
 *  placeholder, id
 */
export default function CityTypeahead({
  id, value, text, provinceId, onSelect, allowCustom = true, placeholder,
}) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const [suggestions, setSuggestions] = useState([])
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(-1)
  const timer = useRef(null)
  const wrapRef = useRef(null)

  useEffect(() => () => window.clearTimeout(timer.current), [])

  useEffect(() => {
    const onDocClick = (event) => {
      if (wrapRef.current && !wrapRef.current.contains(event.target)) setOpen(false)
    }
    document.addEventListener('mousedown', onDocClick)
    return () => document.removeEventListener('mousedown', onDocClick)
  }, [])

  const fetchSuggestions = (term) => {
    window.clearTimeout(timer.current)
    if (term.trim().length < 2) {
      setSuggestions([])
      setOpen(false)
      return
    }
    timer.current = window.setTimeout(async () => {
      try {
        const params = { q: term.trim(), limit: 12 }
        const response = await api.get('/cities/suggestions', { params })
        setSuggestions(response.data.data || [])
        setOpen(true)
        setActive(-1)
      } catch {
        setSuggestions([])
      }
    }, 250)
  }

  const onChange = (event) => {
    const typed = event.target.value
    // Type karte hi purani selection khatam, naam custom samjha jayega
    // jab tak suggestion select na ho.
    onSelect(null, typed)
    fetchSuggestions(typed)
  }

  const choose = (city) => {
    onSelect(city, ur && city.name_ur ? city.name_ur : city.name_en)
    setOpen(false)
    setSuggestions([])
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
        placeholder={placeholder || t('cityTypePlaceholder')}
        autoComplete="off"
        role="combobox"
        aria-expanded={open}
        aria-controls={`${id}-listbox`}
        onChange={onChange}
        onKeyDown={onKeyDown}
        onFocus={() => { if (suggestions.length) setOpen(true) }}
      />
      {open && (
        <ul className="city-suggestions" id={`${id}-listbox`} role="listbox">
          {suggestions.map((city, index) => (
            <li key={city.id} role="option" aria-selected={index === active}
              className={index === active ? 'active' : ''}>
              <button type="button" onMouseDown={(event) => { event.preventDefault(); choose(city) }}>
                <span className="city-suggestion-main">
                  <strong>{ur && city.name_ur ? city.name_ur : city.name_en}</strong>
                  <small>
                    {[city.district, ur && city.province_name_ur ? city.province_name_ur : city.province_name]
                      .filter(Boolean).join(' · ')}
                  </small>
                </span>
              </button>
            </li>
          ))}
          {suggestions.length === 0 && (
            <li className="city-suggestion-empty">
              {allowCustom ? t('cityNotInList') : t('noCityFound')}
            </li>
          )}
        </ul>
      )}
      {allowCustom && !value && text?.trim().length >= 2 && (
        <small className="text-muted d-block mt-1">{t('cityCustomHint')}</small>
      )}
      {provinceId ? null : null}
    </div>
  )
}
