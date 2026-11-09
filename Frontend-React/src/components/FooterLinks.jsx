import { Link } from 'react-router-dom'
import { OPEN_TUTORIAL } from './Tutorial'

export default function FooterLinks() {
  return (
    <nav className="footer-links" aria-label="Legal and help">
      <Link to="/privacy">Privacy Policy</Link>
      <Link to="/terms">Terms of Use</Link>
      <Link to="/cookies">Cookies &amp; Storage</Link>
      <button type="button" className="linklike" onClick={() => window.dispatchEvent(new Event(OPEN_TUTORIAL))}>Help</button>
    </nav>
  )
}
