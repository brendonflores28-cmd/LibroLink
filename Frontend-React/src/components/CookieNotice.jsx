import { useState } from 'react'
import { Link } from 'react-router-dom'

const KEY = 'librolink_notice_seen'

function seen() {
  try { return window.localStorage.getItem(KEY) === '1' } catch { return false }
}

/** Plain-language notice: LibroLink sets no cookies, only essential browser storage. */
export default function CookieNotice() {
  const [hidden, setHidden] = useState(seen)
  if (hidden) return null

  function accept() {
    try { window.localStorage.setItem(KEY, '1') } catch { /* shown again next visit */ }
    setHidden(true)
  }

  return (
    <aside className="cookie" role="region" aria-label="Privacy notice">
      <p>
        LibroLink sets <strong>no tracking cookies</strong> and has no ads or analytics. It only keeps your sign-in and small preferences in this browser so the site works.{' '}
        <Link to="/cookies">Details</Link> · <Link to="/privacy">Privacy Policy</Link>
      </p>
      <button type="button" className="btn-small" onClick={accept}>Got it</button>
    </aside>
  )
}
