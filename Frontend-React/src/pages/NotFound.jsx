import { useEffect } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useAuth } from '../lib/auth'
import FooterLinks from '../components/FooterLinks'
import Logo from '../components/Logo'

/** Shown for any address that is not a page of LibroLink (the server answers these with HTTP 404 too). */
export default function NotFound() {
  const { user } = useAuth()
  const { pathname } = useLocation()
  const home = user ? '/' : '/login'

  useEffect(() => { document.title = 'Page not found - LibroLink' }, [])

  return (
    <div className="legal-wrap">
      <header className="legal-top">
        <Link to={home} aria-label="LibroLink home"><Logo size={34} tag={false} /></Link>
      </header>
      <main className="legal not-found" data-testid="not-found">
        <p className="not-found-code" aria-hidden="true">404</p>
        <h1>Page not found</h1>
        <p className="muted">There is no page at <code>{pathname}</code>. Check the address for typing mistakes, or go back to LibroLink.</p>
        <p><Link className="btn" to={home}>{user ? 'Go to LibroLink' : 'Go to sign in'}</Link></p>
      </main>
      <footer className="footer">
        <FooterLinks />
        <p>LibroLink · Mindoro State University – Bongabong Campus</p>
      </footer>
    </div>
  )
}
