import { useState } from 'react'
import { Link, NavLink, Outlet } from 'react-router-dom'
import { useAuth } from '../lib/auth'
import { ROLE_LABELS } from '../lib/api'
import FooterLinks from './FooterLinks'

function initials(name = '') {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('') || '?'
}

/** Sidebar links; each entry shows only for the abilities/roles that may use it. */
function links({ role, can }) {
  return [
    { to: '/', label: 'Home', end: true },
    { to: '/search', label: 'Smart Search' },
    { to: '/records', label: 'Records' },
    { to: '/authors', label: 'Authors' },
    { to: '/chats', label: 'My Chats' },
    can('record:own:create') && { to: '/my-records', label: role === 'faculty' ? 'My Publications' : 'My Records' },
    (can('hold:request') || can('hold:review')) && { to: '/holds', label: 'Access Holds' },
    role === 'manager' && { to: '/admin/users', label: 'Users', group: 'Manager' },
    role === 'manager' && { to: '/admin/audit', label: 'Audit Trail' },
    role === 'manager' && { to: '/admin/sessions', label: 'Sessions' },
  ].filter(Boolean)
}

export default function Layout() {
  const auth = useAuth()
  const { user, logout, role } = auth
  const [menuOpen, setMenuOpen] = useState(false)
  const [navOpen, setNavOpen] = useState(false)
  const items = links(auth)

  return (
    <div className="app">
      <header className="topbar">
        <button className="icon-btn nav-toggle" aria-label="Toggle menu" aria-expanded={navOpen} onClick={() => setNavOpen((o) => !o)}>☰</button>
        <Link to="/" className="brand">
          <span className="brand-name">LibroLink</span>
          <span className="brand-tag">Research Knowledge Hub</span>
        </Link>
        <nav className="mainnav" aria-label="Main">
          <NavLink to="/search">Search</NavLink>
          <NavLink to="/records">Records</NavLink>
        </nav>
        <div className="usermenu">
          <button className="avatar" aria-haspopup="menu" aria-expanded={menuOpen} onClick={() => setMenuOpen((o) => !o)} title={user.name}>
            {initials(user.name)}
          </button>
          {menuOpen && (
            <div className="menu" role="menu" onClick={() => setMenuOpen(false)}>
              <div className="menu-head">
                <strong>{user.name}</strong>
                <span>{ROLE_LABELS[role] || role}</span>
              </div>
              <Link to="/account" role="menuitem">My account</Link>
              <button role="menuitem" onClick={logout}>Log out</button>
            </div>
          )}
        </div>
      </header>
      <div className="shell">
        <aside className={`sidebar${navOpen ? ' open' : ''}`} aria-label="Sidebar" onClick={() => setNavOpen(false)}>
          {items.map((l) => (
            <div key={l.to}>
              {l.group && <p className="side-group">{l.group}</p>}
              <NavLink to={l.to} end={l.end}>{l.label}</NavLink>
            </div>
          ))}
        </aside>
        <main className="page">
          <Outlet />
        </main>
      </div>
      <footer className="footer">
        <FooterLinks />
        <p>LibroLink · Mindoro State University – Bongabong Campus · ITC 311 project</p>
      </footer>
    </div>
  )
}
