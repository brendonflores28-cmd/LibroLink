import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { FileText, Library, Lock, Search, UserCog, Users } from 'lucide-react'
import { api, qs, ROLE_LABELS } from '../lib/api'
import { useAuth } from '../lib/auth'
import StatusBadge from '../components/StatusBadge'

/** Landing page: quick search, role shortcuts and the newest records. */
export default function Home() {
  const { user, role, can } = useAuth()
  const navigate = useNavigate()
  const [q, setQ] = useState('')
  const [latest, setLatest] = useState([])

  useEffect(() => {
    api('GET', '/records' + qs({ sort: '-createdAt', perPage: 5, include: 'author', status: 'A' })).then((r) => setLatest(r.data)).catch(() => {})
  }, [])

  return (
    <div className="home">
      <div className="hero">
        <h1>Welcome, {user.name}</h1>
        <p className="muted">Signed in as {ROLE_LABELS[role]}. Find, read and ask the research of MinSU Bongabong.</p>
      </div>
      <form className="searchbar" onSubmit={(e) => { e.preventDefault(); navigate(`/search?q=${encodeURIComponent(q.trim())}`) }}>
        <div className="searchbox">
          <Search size={20} aria-hidden="true" />
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search a title, topic or research question" aria-label="Search" />
          <button className="btn">Smart Search</button>
        </div>
      </form>
      <div className="tiles">
        <Link className="tile" to="/records"><Library size={22} /><strong>Records</strong><span>Browse, filter and sort every record.</span></Link>
        <Link className="tile" to="/authors"><Users size={22} /><strong>Authors</strong><span>See who wrote what.</span></Link>
        {can('record:own:create') && <Link className="tile" to="/my-records"><FileText size={22} /><strong>{role === 'faculty' ? 'My Publications' : 'My Records'}</strong><span>Create and edit your own.</span></Link>}
        {can('hold:request') && <Link className="tile" to="/holds"><Lock size={22} /><strong>Access Holds</strong><span>Request or review holds.</span></Link>}
        {role === 'manager' && <Link className="tile" to="/admin/users"><UserCog size={22} /><strong>Manage</strong><span>Users, audit trail, sessions.</span></Link>}
      </div>
      <h2>Newest approved records</h2>
      <ul className="latest">
        {latest.map((r) => (
          <li key={r.id}><Link to={`/records/${r.id}`}>{r.attributes.title}</Link> <StatusBadge status={r.attributes.status} /> <span className="muted small">{r.includes?.attributes?.name}</span></li>
        ))}
      </ul>
    </div>
  )
}
