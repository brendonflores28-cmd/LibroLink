import { useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router-dom'
import {
  BookOpen, ClipboardList, FileText, Home, Library, Lock, LogOut, Menu, MessageSquare, Search, Settings, ShieldCheck, UserCog, UserRound, Users, X,
} from 'lucide-react'
import { useAuth } from '../lib/auth'
import { ROLE_LABELS } from '../lib/api'
import FooterLinks from './FooterLinks'
import Logo from './Logo'
import Tutorial, { DRAWER_EVENT } from './Tutorial'

function initials(name = '') {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('') || '?'
}

/** Sidebar links; each entry shows only for the abilities/roles that may use it. */
function links({ role, can }) {
  return [
    { to: '/', label: 'Home', icon: Home, end: true },
    { to: '/search', label: 'Smart Search', icon: Search, tour: 'nav-search' },
    { to: '/records', label: 'Records', icon: Library, tour: role === 'librarian' ? 'nav-role' : undefined },
    { to: '/authors', label: 'Authors', icon: Users },
    { to: '/chats', label: 'My Chats', icon: MessageSquare },
    { to: '/settings', label: 'Settings', icon: Settings },
    can('record:own:create') && { to: '/my-records', label: role === 'faculty' ? 'My Publications' : 'My Records', icon: FileText, tour: 'nav-role' },
    (can('hold:request') || can('hold:review')) && { to: '/holds', label: 'Access Holds', icon: Lock },
    role === 'manager' && { to: '/admin/users', label: 'Users', icon: UserCog, group: 'Manager', tour: 'nav-role' },
    role === 'manager' && { to: '/admin/audit', label: 'Audit Trail', icon: ClipboardList },
    role === 'manager' && { to: '/admin/sessions', label: 'Session Logs', icon: ShieldCheck },
  ].filter(Boolean)
}

export default function Layout() {
  const auth = useAuth()
  const { user, logout, role } = auth
  const [menuOpen, setMenuOpen] = useState(false)
  const [navOpen, setNavOpen] = useState(false)
  const location = useLocation()
  const items = links(auth)
  const inViewer = /\/records\/\d+\/view$/.test(location.pathname)

  useEffect(() => { setNavOpen(false); setMenuOpen(false) }, [location.pathname])
  // The tour opens and closes the phone menu so it can point at menu items.
  useEffect(() => {
    const onDrawer = (e) => setNavOpen(Boolean(e.detail?.open))
    window.addEventListener(DRAWER_EVENT, onDrawer)
    return () => window.removeEventListener(DRAWER_EVENT, onDrawer)
  }, [])

  return (
    <div className={`app${inViewer ? ' app-viewer' : ''}`}>
      <header className="topbar">
        <button className="icon-btn nav-toggle" aria-label={navOpen ? 'Close menu' : 'Open menu'} aria-expanded={navOpen} onClick={() => setNavOpen((o) => !o)}>
          {navOpen ? <X size={22} /> : <Menu size={22} />}
        </button>
        <Link to="/" className="brand" aria-label="LibroLink home"><Logo light size={34} /></Link>
        <nav className="mainnav" aria-label="Main">
          <NavLink to="/search"><Search size={16} /> Search</NavLink>
          <NavLink to="/records"><BookOpen size={16} /> Records</NavLink>
        </nav>
        <div className="usermenu">
          <button className="avatar" data-tour="user-menu" aria-haspopup="menu" aria-expanded={menuOpen} onClick={() => setMenuOpen((o) => !o)} title={user.name}>
            {initials(user.name)}
          </button>
          {menuOpen && (
            <div className="menu" role="menu">
              <div className="menu-head">
                <strong>{user.name}</strong>
                <span>{ROLE_LABELS[role] || role}</span>
              </div>
              <Link to="/account" role="menuitem"><UserRound size={16} /> My account</Link>
              <button role="menuitem" onClick={logout}><LogOut size={16} /> Log out</button>
            </div>
          )}
        </div>
      </header>
      <div className="shell">
        <aside className={`sidebar${navOpen ? ' open' : ''}`} aria-label="Sidebar">
          {items.map((l) => (
            <div key={l.to}>
              {l.group && <p className="side-group">{l.group}</p>}
              <NavLink to={l.to} end={l.end} data-tour={l.tour}><l.icon size={18} aria-hidden="true" /> {l.label}</NavLink>
            </div>
          ))}
        </aside>
        {navOpen && <button className="scrim" aria-label="Close menu" onClick={() => setNavOpen(false)} />}
        <main className="page">
          <Outlet />
        </main>
      </div>
      <Tutorial />
      {!inViewer && (
        <footer className="footer">
          <FooterLinks />
          <p>LibroLink · Mindoro State University – Bongabong Campus · ITC 311 project</p>
        </footer>
      )}
    </div>
  )
}
