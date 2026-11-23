import { useCallback, useEffect, useState } from 'react'
import { api, qs } from '../lib/api'
import { ask, toast } from '../lib/notify'
import ErrorBox from './ErrorBox'
import Pagination from './Pagination'

const when = (d) => (d ? new Date(d).toLocaleString() : '—')

/** Session management table, used on My account and on the librarian's Sessions page. */
export default function SessionList({ all = false }) {
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState(null)
  const [error, setError] = useState(null)

  const load = useCallback(() => {
    api('GET', '/sessions' + qs({ status, page, perPage: 15 })).then(setResult).catch(setError)
  }, [status, page])

  useEffect(() => { load() }, [load])

  async function end(s) {
    const who = all ? ` for ${s.includes?.user?.name}` : ''
    if (!(await ask({ title: `End this session${who}?`, text: 'That device is signed out at once.', confirmText: 'End session', danger: true }))) return
    try {
      await api('DELETE', `/sessions/${s.id}`)
      toast('Session ended')
      load()
    } catch (err) { setError(err) }
  }

  async function endOthers() {
    try {
      const r = await api('DELETE', '/sessions/others')
      toast(r.message || 'Signed out of other devices')
      load()
    } catch (err) { setError(err) }
  }

  return (
    <div>
      <div className="toolbar">
        <select value={status} onChange={(e) => { setPage(1); setStatus(e.target.value) }} aria-label="Session filter">
          <option value="">All sessions</option>
          <option value="active">Signed in</option>
          <option value="ended">Signed out or expired</option>
        </select>
        {!all && <button className="btn-ghost" onClick={endOthers}>Sign out of other devices</button>}
      </div>
      <ErrorBox error={error} />
      <div className="table-wrap">
        <table className="table">
          <thead>
            <tr>
              {all && <th>User</th>}
              <th>Device</th><th>IP address</th><th>Signed in</th><th>Last active</th><th>Status</th><th />
            </tr>
          </thead>
          <tbody>
            {result?.data.map((s) => {
              const x = s.attributes
              return (
                <tr key={s.id}>
                  {all && <td>{s.includes?.user?.name}<br /><span className="muted small">{s.includes?.user?.role}</span></td>}
                  <td>{x.device}{x.current && <span className="chip">this device</span>}</td>
                  <td>{x.ipAddress || '—'}</td>
                  <td>{when(x.startedAt)}</td>
                  <td>{when(x.lastSeenAt)}</td>
                  <td>{x.active ? 'Active' : x.endedAt ? `Ended (${x.endReason})` : 'Expired'}</td>
                  <td>{x.active && !x.current && <button className="btn-link" onClick={() => end(s)}>End session</button>}</td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>
      {result?.data.length === 0 && <p className="muted">No sessions to show.</p>}
      <Pagination meta={result?.meta} onPage={setPage} />
    </div>
  )
}
