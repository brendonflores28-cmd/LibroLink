import { useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api } from '../lib/api'
import { useAuth } from '../lib/auth'
import PdfViewer from '../components/PdfViewer'
import ChatPanel from '../components/ChatPanel'
import CiteModal from '../components/CiteModal'
import ErrorBox from '../components/ErrorBox'

/** PDF viewer with the ask-PDF chat beside it. */
export default function Viewer() {
  const { id } = useParams()
  const { user } = useAuth()
  const [record, setRecord] = useState(null)
  const [error, setError] = useState(null)
  const [citing, setCiting] = useState(false)
  const [related, setRelated] = useState([])
  const viewer = useRef(null)

  useEffect(() => {
    setRecord(null)
    api('GET', `/records/${id}?include=author,keywords`).then((r) => setRecord(r.data)).catch(setError)
    api('GET', `/records/${id}/related`).then((r) => setRelated(r.data)).catch(() => setRelated([]))
  }, [id])

  if (error) return <ErrorBox error={error} />
  if (!record) return <p className="muted">Loading…</p>

  const a = record.attributes
  return (
    <div className="viewer-page">
      <section className="viewer-col">
        <header className="viewer-head">
          <div>
            <Link to={`/records/${id}`} className="btn-link small">← Record details</Link>
            <h1>{a.title}</h1>
          </div>
          <button className="btn" onClick={() => setCiting(true)}>Cite</button>
        </header>
        <details className="about-paper">
          <summary>About this paper and related records</summary>
          <div className="about-body">
            <p><strong>Author:</strong> {record.includes?.attributes?.name}</p>
            {a.summary && <p><strong>Summary:</strong> {a.summary}</p>}
            {(record.keywords || []).length > 0 && <div className="chips">{record.keywords.slice(0, 8).map((k) => <span className="chip" key={k}>{k}</span>)}</div>}
            {related.length > 0 && (
              <ul className="related-mini">
                {related.slice(0, 5).map((r) => <li key={r.id}><Link to={`/records/${r.id}`}>{r.attributes.title}</Link></li>)}
              </ul>
            )}
          </div>
        </details>
        <PdfViewer key={id} ref={viewer} recordId={id} viewerName={user.name} />
      </section>
      <ChatPanel key={`chat-${id}`} recordId={id} indexStatus={a.indexStatus} onPage={(p) => viewer.current?.goTo(p)} />
      {citing && <CiteModal record={record} onClose={() => setCiting(false)} />}
    </div>
  )
}
