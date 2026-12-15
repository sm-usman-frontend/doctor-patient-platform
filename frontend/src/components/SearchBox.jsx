import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../api/client'

/**
 * Smart search box: likhte hi specialization, city aur doctor naam
 * ke suggestions aate hain (English/Urdu/Roman Urdu teeno par).
 * Keyboard up/down/enter chalta hai, click par search ho jati hai.
 *
 * variant "hero" home page ke bare search box ke liye hai,
 * "filter" listing page ke filter panel ke liye.
 */
export default function SearchBox({
  value, onValueChange, onSearch, placeholder, variant = 'hero', id = 'smart-search',
}) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const [suggestions, setSuggestions] = useState([])
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(-1)
  const timer = useRef(null)
  const requestId = useRef(0)

  // Debounce: likhna rukne ke 300ms baad suggestions mango.
  useEffect(() => {
    const query = value.trim()
    if (query.length < 2) {
      return undefined
    }
    timer.current = setTimeout(async () => {
      const current = ++requestId.current
      try {
        const response = await api.get('/search/suggestions', { params: { q: query } })
        if (current !== requestId.current) return
        setSuggestions(response.data.data || [])
        setActive(-1)
        setOpen(true)
      } catch {
        if (current === requestId.current) {
          setSuggestions([])
          setOpen(false)
        }
      }
    }, 300)
    return () => clearTimeout(timer.current)
  }, [value])

  const choose = (item) => {
    setOpen(false)
    setSuggestions([])
    setActive(-1)
    onValueChange(item.query)
    onSearch(item.query)
  }

  const submit = (event) => {
    event.preventDefault()
    if (open && active >= 0 && suggestions[active]) {
      choose(suggestions[active])
      return
    }
    setOpen(false)
    onSearch(value.trim())
  }

  const onKeyDown = (event) => {
    if (!open || suggestions.length === 0) return
    if (event.key === 'ArrowDown') {
      event.preventDefault()
      setActive((current) => (current + 1) % suggestions.length)
    } else if (event.key === 'ArrowUp') {
      event.preventDefault()
      setActive((current) => (current <= 0 ? suggestions.length - 1 : current - 1))
    } else if (event.key === 'Escape') {
      setOpen(false)
      setActive(-1)
    }
  }

  const typeLabel = (type) => t(
    type === 'specialization' ? 'suggestionSpecialization'
      : type === 'city' ? 'suggestionCity' : 'suggestionDoctor',
  )

  const list = open && value.trim().length >= 2 && suggestions.length > 0 && (
    <ul className="search-suggestions" role="listbox" id={`${id}-listbox`}>
      {suggestions.map((item, index) => (
        <li key={`${item.type}-${item.id}`} role="option" id={`${id}-option-${index}`}
          aria-selected={index === active}
          className={index === active ? 'active' : ''}
          onMouseDown={(event) => { event.preventDefault(); choose(item) }}
          onMouseEnter={() => setActive(index)}>
          <span className="search-suggestion-main">
            <strong>{ur && item.label_ur ? item.label_ur : item.label}</strong>
            {(ur ? item.subtitle_ur || item.subtitle : item.subtitle) && (
              <small>{ur ? item.subtitle_ur || item.subtitle : item.subtitle}</small>
            )}
          </span>
          <span className="badge suggestion-type-badge">{typeLabel(item.type)}</span>
        </li>
      ))}
    </ul>
  )

  const input = (
    <input
      id={id}
      type="search"
      className={variant === 'filter' ? 'form-control' : undefined}
      value={value}
      onChange={(event) => onValueChange(event.target.value)}
      onKeyDown={onKeyDown}
      onFocus={() => { if (suggestions.length > 0) setOpen(true) }}
      onBlur={() => setTimeout(() => setOpen(false), 120)}
      placeholder={placeholder}
      aria-label={t('search')}
      role="combobox"
      aria-expanded={open && value.trim().length >= 2 && suggestions.length > 0}
      aria-controls={`${id}-listbox`}
      aria-activedescendant={active >= 0 ? `${id}-option-${active}` : undefined}
      autoComplete="off"
    />
  )

  if (variant === 'filter') {
    return (
      <div className="search-box-wrap">
        {input}
        {list}
      </div>
    )
  }

  return (
    <form className="search-box-wrap" onSubmit={submit}>
      <div className="search-box">
        {input}
        <button type="submit">{t('search')}</button>
      </div>
      {list}
    </form>
  )
}
