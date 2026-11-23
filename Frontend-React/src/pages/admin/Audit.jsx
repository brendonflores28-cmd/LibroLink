import { useEffect, useState } from 'react'
import { api, qs, saveFile } from '../../lib/api'
import { toast } from '../../lib/notify'
import ErrorBox from '../../components/ErrorBox'
import Pagination from '../../components/Pagination'

const ACTIONS = ['login', 'logout', 'login_failed', 'register', 'search', 'view_record', 'create_record', 'update_record', 'delete_record', 'upload_pdf', 'view_full_copy', 'ask', 'cite', 'request_hold', 'review_hold', 'end_session']

/** Manager: audit trail (activity log) and usage report. */
export default function Audit() {
  const [action, setAction] = useState('')
  const [page, setPage] = useState(1)
  const [logs, setLogs] = useState(null)
  const [report, setReport] = useState(null)
  const [error, setError] = useState(null)

  useEffect(() => {
    api('GET', '/reports/usage?days=30').then((r) => setReport(r.data)).catch(setError)
  }, [])

  useEffect(() => {
    api('GET', '/activity-logs' + qs({ action, page, perPage: 15 })).then(setLogs).catch(setError)
  }, [action, page])

  return (
    <div>
      <div className="page-head">
        <h1>Audit trail</h1>
        <div className="row-actions no-print">
          <button type="button" className="btn-ghost" onClick={() => window.print()}>Print report</button>
          <button
            type="button"
            className="btn-ghost"
            onClick={() => saveFile('/activity-logs/export' + qs({ action }), `librolink-audit-trail-${new Date().toISOString().slice(0, 10)}.csv`)
              .then(() => toast('Audit trail exported'))
              .catch(setError)}
          >Export CSV</button>
        </div>
      </div>
      <ErrorBox error={error} />
      {report && (
        <div className="stats">
          <div><strong>{report.activeUsers}</strong><span>active users (30 days)</span></div>
          <div><strong>{report.actions?.search ?? 0}</strong><span>searches</span></div>
          <div><strong>{report.actions?.ask ?? 0}</strong><span>questions asked</span></div>
          <div><strong>{report.pendingHolds}</strong><span>pending holds</span></div>
        </div>
      )}
      <div className="toolbar">
        <select value={action} onChange={(e) => { setAction(e.target.value); setPage(1) }} aria-label="Action filter">
          <option value="">All actions</option>
          {ACTIONS.map((a) => <option key={a} value={a}>{a}</option>)}
        </select>
      </div>
      <div className="table-wrap">
        <table className="table">
          <thead><tr><th>When</th><th>User</th><th>Action</th><th>Subject</th><th>IP</th></tr></thead>
          <tbody>
            {logs?.data.map((l) => (
              <tr key={l.id}>
                <td className="nowrap">{new Date(l.attributes.createdAt).toLocaleString()}</td>
                <td>{l.includes?.user?.name || '—'}</td>
                <td><code>{l.attributes.action}</code></td>
                <td>{l.attributes.subjectType ? `${l.attributes.subjectType} #${l.attributes.subjectId}` : '—'}</td>
                <td>{l.attributes.ipAddress}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {logs?.data.length === 0 && <p className="empty">No activity recorded.</p>}
      <Pagination meta={logs?.meta} onPage={setPage} />
    </div>
  )
}
