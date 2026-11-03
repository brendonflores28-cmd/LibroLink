import { useEffect, useState } from 'react'
import { useNavigate, useParams, Link } from 'react-router-dom'
import { api, qs, recordBody, STATUSES } from '../lib/api'
import { useAuth } from '../lib/auth'
import ErrorBox from '../components/ErrorBox'
import FieldError from '../components/FieldError'

/** Create (/records/new) or edit (/records/:id/edit) a record. 422 and 403 errors appear per field. */
export default function RecordForm() {
  const { id } = useParams()
  const editing = !!id
  const navigate = useNavigate()
  const { user, can, canEditRecord } = useAuth()
  const canAssign = can('record:create') || can('record:update')
  const [form, setForm] = useState({ title: '', abstract: '', status: 'C', authorId: canAssign ? '' : String(user.id) })
  const [authorQuery, setAuthorQuery] = useState('')
  const [authors, setAuthors] = useState([])
  const [loading, setLoading] = useState(editing)
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  useEffect(() => {
    if (!editing) return
    api('GET', `/records/${id}?include=author`).then((r) => {
      const a = r.data.attributes
      setForm({ title: a.title, abstract: a.abstract || '', status: a.status, authorId: String(r.data.relationships.author.data.id) })
      setAuthorQuery(r.data.includes?.attributes?.name || '')
      if (!canEditRecord(r.data)) setError({ message: 'You are not allowed to edit this record.', errors: [{ message: 'You are not allowed to edit this record.' }] })
    }).catch(setError).finally(() => setLoading(false))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id])

  useEffect(() => {
    if (!canAssign || authorQuery.length < 2) return
    const t = setTimeout(() => {
      api('GET', '/authors' + qs({ name: `*${authorQuery}*`, perPage: 8 })).then((r) => setAuthors(r.data)).catch(() => {})
    }, 250)
    return () => clearTimeout(t)
  }, [authorQuery, canAssign])

  async function submit(e) {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const body = recordBody({ ...form, authorId: canAssign ? form.authorId : '' })
      const payload = editing ? body : recordBody({ ...form, authorId: form.authorId || user.id })
      const res = editing ? await api('PATCH', `/records/${id}`, payload) : await api('POST', '/records', payload)
      navigate(`/records/${res.data.id}`)
    } catch (err) {
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  if (loading) return <p className="muted">Loading…</p>

  return (
    <div className="narrow">
      <h1>{editing ? 'Edit record' : 'New record'}</h1>
      <form className="form panel" onSubmit={submit} noValidate>
        {error && !Object.keys(error.fields || {}).length && <ErrorBox error={error} />}
        <label>Title
          <input name="title" value={form.title} onChange={set('title')} />
          <FieldError error={error} name="title" />
        </label>
        <label>Abstract
          <textarea name="abstract" rows={8} value={form.abstract} onChange={set('abstract')} />
          <FieldError error={error} name="abstract" />
        </label>
        <label>Status
          <select name="status" value={form.status} onChange={set('status')}>
            {Object.entries(STATUSES).map(([k, v]) => <option key={k} value={k}>{k} - {v}</option>)}
          </select>
          <FieldError error={error} name="status" />
        </label>
        {canAssign ? (
          <label>Author
            <input name="authorSearch" list="author-options" value={authorQuery} placeholder="Type a name to search"
              onChange={(e) => {
                setAuthorQuery(e.target.value)
                const hit = authors.find((a) => a.attributes.name === e.target.value)
                if (hit) setForm({ ...form, authorId: String(hit.id) })
              }} />
            <datalist id="author-options">{authors.map((a) => <option key={a.id} value={a.attributes.name} />)}</datalist>
            <span className="muted small">Author id: {form.authorId || 'none chosen'}</span>
            <FieldError error={error} name="id" />
          </label>
        ) : (
          <p className="muted small">You are the author of this record.</p>
        )}
        <div className="form-row">
          <button className="btn" disabled={busy}>{busy ? 'Saving…' : editing ? 'Save changes' : 'Create record'}</button>
          <Link className="btn-ghost" to={editing ? `/records/${id}` : '/records'}>Cancel</Link>
        </div>
      </form>
    </div>
  )
}
