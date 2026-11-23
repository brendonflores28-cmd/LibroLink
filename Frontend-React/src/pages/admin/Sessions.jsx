import { useEffect, useState } from 'react'
import { api, qs } from '../../lib/api'
import SessionList from '../../components/SessionList'
import ErrorBox from '../../components/ErrorBox'
import Pagination from '../../components/Pagination'

const EVENTS = ['login', 'logout', 'login_failed', 'register', 'register_failed', 'end_session']

/** Manager: session logs. Devices that are signed in, plus the history of sign-in events (moved here from the audit trail). */
export default function Sessions() {
  const [action, setAction] = useState('')
  const [page, setPage] = useState(1)
  const [logs, setLogs] = useState(null)
  const [error, setError] = useState(null)

  useEffect(() => {
    api('GET', '/activity-logs' + qs({ group: 'session', action, page, perPage: 15 })).then(setLogs).catch(setError)
  }, [action, page])

  return (
    <div>
      <h1>Session logs</h1>
      <p className="muted">Everyone who is signed in, and every sign-in event. End a session to sign that device out at once.</p>
      <SessionList all />
      <h2>Sign-in history</h2>
      <ErrorBox error={error} />
      <div className="toolbar">
        <select value={action} onChange={(e) => { setAction(e.target.value); setPage(1) }} aria-label="Action filter">
          <option value="">All actions</option>
          {EVENTS.map((a) => <option key={a} value={a}>{a}</option>)}
        </select>
      </div>
      <div className="table-wrap">
        <table className="table">
          <thead><tr><th>When</th><th>User</th><th>Action</th><th>IP</th></tr></thead>
          <tbody>
            {logs?.data.map((l) => (
              <tr key={l.id}>
                <td className="nowrap">{new Date(l.attributes.createdAt).toLocaleString()}</td>
                <td>{l.includes?.user?.name || '—'}</td>
                <td><code>{l.attributes.action}</code></td>
                <td>{l.attributes.ipAddress}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {logs?.data.length === 0 && <p className="empty">No sign-in events recorded.</p>}
      <Pagination meta={logs?.meta} onPage={setPage} />
    </div>
  )
}
