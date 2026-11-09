import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api, MAX_PDF_MB, qs, upload } from '../lib/api'
import { useAuth } from '../lib/auth'
import { BookOpen, Lock, Pencil, Quote, Trash2 } from 'lucide-react'
import { ask, toast } from '../lib/notify'
import CiteModal from '../components/CiteModal'
import ErrorBox from '../components/ErrorBox'
import FieldError from '../components/FieldError'
import Modal from '../components/Modal'
import StatusBadge from '../components/StatusBadge'

/** Record details with actions that depend on the token abilities. */
export default function RecordDetail() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { can, canEditRecord, canDeleteRecord, canRequestHold } = useAuth()
  const [record, setRecord] = useState(null)
  const [related, setRelated] = useState([])
  const [error, setError] = useState(null)
  const [citing, setCiting] = useState(false)
  const [holding, setHolding] = useState(false)
  const [uploading, setUploading] = useState(false)
  const [progress, setProgress] = useState(0)
  const fileRef = useRef(null)

  const load = useCallback(() => {
    api('GET', `/records/${id}${qs({ include: 'author,keywords' })}`).then((r) => setRecord(r.data)).catch(setError)
  }, [id])

  useEffect(() => {
    setRecord(null)
    setError(null)
    load()
    api('GET', `/records/${id}/related`).then((r) => setRelated(r.data)).catch(() => setRelated([]))
  }, [id, load])

  async function remove() {
    if (!(await ask({ title: 'Delete this record?', text: 'The record and its PDF are removed. This cannot be undone.', confirmText: 'Delete record', danger: true }))) return
    try {
      await api('DELETE', `/records/${id}`)
      toast('Record deleted')
      navigate('/records')
    } catch (e) {
      setError(e)
    }
  }

  async function sendPdf(e) {
    e.preventDefault()
    const file = fileRef.current?.files?.[0]
    if (!file) return
    if (file.size > MAX_PDF_MB * 1024 * 1024) {
      const message = `The PDF is larger than ${MAX_PDF_MB} MB.`
      setError({ message, errors: [{ message }] })
      return
    }
    const form = new FormData()
    form.append('file', file)
    setUploading(true)
    setError(null)
    try {
      setProgress(0)
      await upload(`/records/${id}/file`, form, setProgress)
      toast('PDF uploaded and indexed')
      fileRef.current.value = ''
      load()
    } catch (err) {
      setError(err)
    } finally {
      setUploading(false)
    }
  }

  if (error && !record) return <ErrorBox error={error} />
  if (!record) return <p className="muted">Loading…</p>

  const a = record.attributes
  const author = record.includes?.attributes
  const readable = a.hasFullCopy && a.status !== 'H'

  return (
    <div className="record-page">
      <p><Link className="btn-link small" to="/records">← All records</Link></p>
      <header className="record-head">
        <h1>{a.title}</h1>
        <p className="muted">
          By {author ? <Link to={`/authors/${record.relationships.author.data.id}`}>{author.name}</Link> : 'unknown'} · added {new Date(a.createdAt).toLocaleDateString()} <StatusBadge status={a.status} />
        </p>
      </header>
      <ErrorBox error={error} />
      {a.status === 'H' && <p className="notice">This record is on hold. Only the abstract and citation are shown.</p>}

      <div className="record-actions">
        {readable && <Link className="btn" to={`/records/${id}/view`}><BookOpen size={17} /> Open PDF and ask</Link>}
        <button className="btn-ghost" onClick={() => setCiting(true)}><Quote size={16} /> Cite</button>
        {canEditRecord(record) && <Link className="btn-ghost" to={`/records/${id}/edit`}><Pencil size={16} /> Edit</Link>}
        {canRequestHold(record) && <button className="btn-ghost" onClick={() => setHolding(true)}><Lock size={16} /> Request access hold</button>}
        {canDeleteRecord(record) && <button className="btn-danger" onClick={remove}><Trash2 size={16} /> Delete</button>}
      </div>

      <div className="record-grid">
        <section>
          <h2>Abstract</h2>
          <p className="abstract">{a.abstract}</p>
          {a.summary && (<><h2>Summary</h2><p>{a.summary}</p></>)}
          {(record.keywords || []).length > 0 && (
            <>
              <h2>Keywords</h2>
              <div className="chips">
                {record.keywords.map((k) => <Link key={k} className="chip" to={`/search?keyword=${encodeURIComponent(k)}`}>{k}</Link>)}
              </div>
            </>
          )}
        </section>
        <aside>
          <section className="panel">
            <h2>Full copy</h2>
            <p className="muted small">{a.hasFullCopy ? `PDF stored · index: ${a.indexStatus}` : 'No PDF has been uploaded yet.'}</p>
            {can('record:upload-file') && (
              <form className="upload" onSubmit={sendPdf}>
                <input ref={fileRef} type="file" accept="application/pdf" aria-label="PDF file" required />
                {uploading && <progress className="upload-bar" max="100" value={progress} aria-label="Upload progress" />}
                <p className="muted small">PDF only, up to {MAX_PDF_MB} MB. Scanned pages are read with OCR, so large files can take a few minutes.</p>
                <button className="btn-small" disabled={uploading}>{uploading ? (progress < 100 ? `Uploading ${progress}%` : 'Reading the PDF…') : a.hasFullCopy ? 'Replace PDF' : 'Upload PDF'}</button>
              </form>
            )}
          </section>
          <section className="panel related" id="related">
            <h2>Related studies</h2>
            {related.length === 0 && <p className="muted small">No related studies found.</p>}
            <ul>
              {related.map((r) => (
                <li key={r.id}><Link to={`/records/${r.id}`}>{r.attributes.title}</Link></li>
              ))}
            </ul>
          </section>
        </aside>
      </div>

      {citing && <CiteModal record={record} onClose={() => setCiting(false)} />}
      {holding && <HoldModal recordId={id} onClose={() => setHolding(false)} onDone={() => { setHolding(false); toast('Hold request sent') }} />}
    </div>
  )
}

function HoldModal({ recordId, onClose, onDone }) {
  const [reason, setReason] = useState('')
  const [endsOn, setEndsOn] = useState('')
  const [error, setError] = useState(null)

  async function submit(e) {
    e.preventDefault()
    setError(null)
    try {
      await api('POST', `/records/${recordId}/holds`, { reason, endsOn })
      onDone()
    } catch (err) {
      setError(err)
    }
  }

  return (
    <Modal title="Request an access hold" subtitle="While approved, only the abstract and citation are shown." onClose={onClose}>
      <form className="form" onSubmit={submit} noValidate>
        {error && !Object.keys(error.fields || {}).length && <ErrorBox error={error} />}
        <label>Reason<textarea name="reason" rows={4} value={reason} onChange={(e) => setReason(e.target.value)} /><FieldError error={error} name="reason" /></label>
        <label>Hold until<input type="date" name="endsOn" value={endsOn} onChange={(e) => setEndsOn(e.target.value)} /><FieldError error={error} name="endsOn" /></label>
        <button className="btn">Send request</button>
      </form>
    </Modal>
  )
}
