import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { toast } from '../lib/notify'
import { api, qs } from '../lib/api'
import { useAuth } from '../lib/auth'
import ErrorBox from '../components/ErrorBox'
import Pagination from '../components/Pagination'

const LABEL = { pending: 'Waiting for review', approved: 'Approved', rejected: 'Rejected', released: 'Released' }

/** Access holds: reviewers (librarian, manager) approve them; authors see their own requests. */
export default function Holds() {
  const { can } = useAuth()
  const reviewer = can('hold:review')
  const [status, setStatus] = useState(reviewer ? 'pending' : '')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState(null)
  const [error, setError] = useState(null)

  const latest = useRef(0)
  const load = useCallback(() => {
    const mine = ++latest.current
    api('GET', '/holds' + qs({ status, page })).then((r) => { if (mine === latest.current) setResult(r) }).catch(setError)
  }, [status, page])
  useEffect(load, [load])

  async function review(id, next) {
    setError(null)
    try {
      await api('PATCH', `/holds/${id}`, { status: next })
      toast(`Hold request ${next}`)
      load()
    } catch (e) {
      setError(e)
    }
  }

  return (
    <div className="narrow">
      <h1>Access holds</h1>
      <p className="muted">While a hold is approved, the record has status H and only its abstract and citation are shown. Request a hold from the record page.</p>
      <div className="toolbar">
        <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} aria-label="Status">
          <option value="">All holds</option>
          {Object.entries(LABEL).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
      </div>
      <ErrorBox error={error} />
      {result?.data.length === 0 && <p className="empty">No holds here.</p>}
      <div className="table-wrap">
        <table className="table">
          <thead><tr><th>Record</th><th>Requested by</th><th>Reason</th><th>Until</th><th>Status</th>{reviewer && <th><span className="sr-only">Actions</span></th>}</tr></thead>
          <tbody>
            {result?.data.map((h) => (
              <tr key={h.id}>
                <td><Link to={`/records/${h.relationships.record.data.id}`}>{h.includes.record?.title}</Link></td>
                <td>{h.includes.requestedBy?.attributes?.name}</td>
                <td>{h.attributes.reason}</td>
                <td>{h.attributes.endsOn}</td>
                <td>{LABEL[h.attributes.status]}</td>
                {reviewer && (
                  <td className="row-actions">
                    {h.attributes.status === 'pending' && (
                      <>
                        <button className="btn-small" onClick={() => review(h.id, 'approved')}>Approve</button>
                        <button className="btn-small btn-danger" onClick={() => review(h.id, 'rejected')}>Reject</button>
                      </>
                    )}
                    {h.attributes.status === 'approved' && <button className="btn-small" onClick={() => review(h.id, 'released')}>Release now</button>}
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <Pagination meta={result?.meta} onPage={setPage} />
    </div>
  )
}
