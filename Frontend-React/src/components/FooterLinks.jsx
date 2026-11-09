import { Link } from 'react-router-dom'
import { useAuth } from '../lib/auth'
import { OPEN_TUTORIAL } from './Tutorial'

export default function FooterLinks() {
  const { user } = useAuth()
  return (
    <nav className="footer-links" aria-label="Legal and help">
      <Link to="/privacy">Privacy Policy</Link>
      <Link to="/terms">Terms of Use</Link>
      <Link to="/cookies">Cookies &amp; Storage</Link>
      {user && <button type="button" className="linklike" data-tour="help" onClick={() => window.dispatchEvent(new Event(OPEN_TUTORIAL))}>Help</button>}
    </nav>
  )
}
