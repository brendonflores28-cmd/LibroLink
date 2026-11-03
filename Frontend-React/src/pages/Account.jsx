import { useAuth } from '../lib/auth'
import { ROLE_LABELS } from '../lib/api'
import SessionList from '../components/SessionList'

export default function Account() {
  const { user, role, abilities } = useAuth()
  return (
    <div className="narrow">
      <h1>My account</h1>
      <section className="panel">
        <dl className="details">
          <div><dt>Name</dt><dd>{user.name}</dd></div>
          <div><dt>E-mail</dt><dd>{user.email}</dd></div>
          <div><dt>Role</dt><dd>{ROLE_LABELS[role]}</dd></div>
        </dl>
        <details>
          <summary>Token abilities ({abilities.length})</summary>
          <ul className="ability-list">{abilities.map((a) => <li key={a}><code>{a}</code></li>)}</ul>
          {abilities.length === 0 && <p className="muted small">Read-only access.</p>}
        </details>
      </section>
      <h2>My sessions</h2>
      <SessionList />
    </div>
  )
}
