import { useCallback, useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, qs, STATUSES } from '../lib/api'
import { ask, toast } from '../lib/notify'
import { useAuth } from '../lib/auth'
import { recordsPerPage } from '../lib/prefs'
import ErrorBox from './ErrorBox'
import Pagination from './Pagination'
import StatusBadge from './StatusBadge'

const SORTS = [
  ['-createdAt', 'Newest first'],
  ['createdAt', 'Oldest first'],
  ['title', 'Title A-Z'],
  ['-title', 'Title Z-A'],
  ['status', 'Status'],
  ['-updatedAt', 'Recently updated'],
]

/**
 * Paginated record list with filters (status, title), sort and include=author.
 * Edit and delete buttons show only when the token abilities allow them.
 */
export default function RecordTable({ endpoint = '/records', title = 'Records', showNew = true }) {
  const { can, canEditRecord, canDeleteRecord } = useAuth()
  const staff = can('record:update') // statuses are for librarians and managers
  const [params, setParams] = useSearchParams()
  const [titleInput, setTitleInput] = useState(params.get('title') || '')
  const [result, setResult] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(false)

  const status = params.get('status') || ''
  const sort = params.get('sort') || '-createdAt'
  const page = Number(params.get('page') || 1)
  const titleFilter = params.get('title') || ''

  // Librarians and managers can look at the deleted records and restore them (soft delete)
  const canRestore = endpoint === '/records' && can('record:delete')
  const showDeleted = canRestore && params.get('deleted') === '1'

  const load = useCallback(() => {
    setLoading(true)
    const query = showDeleted
      ? qs({ page, perPage: recordsPerPage() })
      : qs({
        status, sort, page, perPage: recordsPerPage(), include: 'author',
        title: titleFilter ? `*${titleFilter}*` : '',
      })
    api('GET', (showDeleted ? '/records/trashed' : endpoint) + query).then((r) => { setResult(r); setError(null) }).catch(setError).finally(() => setLoading(false))
  }, [endpoint, status, sort, page, titleFilter, showDeleted])

  useEffect(load, [load])

  function update(changes) {
    const next = new URLSearchParams(params)
    Object.entries(changes).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if (!('page' in changes)) next.delete('page')
    setParams(next)
  }

  async function restore(record) {
    try {
      await api('POST', `/records/${record.id}/restore`)
      toast('Record restored')
      load()
    } catch (e) {
      setError(e)
    }
  }

  async function remove(record) {
    if (!(await ask({ title: 'Delete this record?', text: record.attributes.title, confirmText: 'Delete record', danger: true }))) return
    try {
      await api('DELETE', `/records/${record.id}`)
      toast('Record deleted')
      load()
    } catch (e) {
      setError(e)
    }
  }

  return (
    <div>
      <div className="page-head">
        <h1>{showDeleted ? 'Deleted records' : title}</h1>
        {canRestore && (
          <button type="button" className="btn-ghost" onClick={() => update({ deleted: showDeleted ? '' : '1' })}>
            {showDeleted ? 'Back to records' : 'Deleted records'}
          </button>
        )}
        {!showDeleted && showNew && (can('record:create') || can('record:own:create')) && <Link className="btn" to="/records/new">New record</Link>}
      </div>
      {!showDeleted && <form className="toolbar" onSubmit={(e) => { e.preventDefault(); update({ title: titleInput.trim() }) }}>
        <input value={titleInput} onChange={(e) => setTitleInput(e.target.value)} placeholder="Filter by title" aria-label="Filter by title" />
        {staff && (
          <select value={status} onChange={(e) => update({ status: e.target.value })} aria-label="Status filter">
            <option value="">All statuses</option>
            {Object.entries(STATUSES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </select>
        )}
        <select value={sort} onChange={(e) => update({ sort: e.target.value })} aria-label="Sort">
          {SORTS.filter(([k]) => staff || k !== 'status').map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
        <button className="btn-ghost">Apply</button>
        {(status || titleFilter) && <button type="button" className="btn-link" onClick={() => { setTitleInput(''); setParams({}) }}>Clear</button>}
      </form>}
      <ErrorBox error={error} />
      <div className="table-wrap" aria-busy={loading}>
        <table className="table">
          <thead><tr><th>Title</th><th>Author</th>{staff && <th>Status</th>}<th>Added</th><th><span className="sr-only">Actions</span></th></tr></thead>
          <tbody>
            {result?.data.map((r) => (
              <tr key={r.id}>
                <td><Link to={`/records/${r.id}`}>{r.attributes.title}</Link></td>
                <td>{r.includes?.attributes?.name ? <Link to={`/authors/${r.relationships.author.data.id}`}>{r.includes.attributes.name}</Link> : '—'}</td>
                {staff && <td><StatusBadge status={r.attributes.status} /></td>}
                <td className="nowrap">{new Date(r.attributes.createdAt).toLocaleDateString()}</td>
                <td className="row-actions">
                  {showDeleted
                    ? <button className="btn-small" onClick={() => restore(r)}>Restore</button>
                    : (
                      <>
                        {canEditRecord(r) && <Link className="btn-small btn-ghost" to={`/records/${r.id}/edit`}>Edit</Link>}
                        {canDeleteRecord(r) && <button className="btn-small btn-danger" onClick={() => remove(r)}>Delete</button>}
                      </>
                    )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {result?.data.length === 0 && <p className="empty">No records match these filters.</p>}
      <Pagination meta={result?.meta} onPage={(p) => update({ page: String(p) })} />
    </div>
  )
}
