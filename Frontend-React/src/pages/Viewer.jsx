import { useEffect, useRef, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { ArrowLeft, FileText, MessageCircle, Quote } from 'lucide-react'
import { api } from '../lib/api'
import { useAuth } from '../lib/auth'
import PdfViewer from '../components/PdfViewer'
import ChatPanel from '../components/ChatPanel'
import CiteModal from '../components/CiteModal'
import ErrorBox from '../components/ErrorBox'

/** PDF viewer with the ask-PDF chat beside it. */
export default function Viewer() {
  const { id } = useParams()
  const [query] = useSearchParams()
  const startPage = Math.max(1, Number(query.get('page')) || 1) // search results open the PDF at the matching page
  const { user } = useAuth()
  const [record, setRecord] = useState(null)
  const [error, setError] = useState(null)
  const [citing, setCiting] = useState(false)
  const [related, setRelated] = useState([])
  const [tab, setTab] = useState('pdf')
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
    <div className="viewer-page" data-tab={tab}>
      <div className="viewer-tabs" role="tablist" aria-label="Paper or questions">
        <button role="tab" aria-selected={tab === 'pdf'} className={tab === 'pdf' ? 'on' : ''} onClick={() => setTab('pdf')}><FileText size={16} /> Paper</button>
        <button role="tab" aria-selected={tab === 'ask'} className={tab === 'ask' ? 'on' : ''} onClick={() => setTab('ask')}><MessageCircle size={16} /> Ask the paper</button>
      </div>
      <section className="viewer-col">
        <header className="viewer-head">
          <div>
            <Link to={`/records/${id}`} className="btn-link small"><ArrowLeft size={14} /> Record details</Link>
            <h1>{a.title}</h1>
          </div>
          <button className="btn-ghost" onClick={() => setCiting(true)}><Quote size={16} /> Cite</button>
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
        <PdfViewer key={id} ref={viewer} recordId={id} canDownload={a.canDownload === true} startPage={startPage} viewerName={user.name} onAsk={() => setTab('ask')} />
      </section>
      <ChatPanel key={`chat-${id}`} recordId={id} indexStatus={a.indexStatus} onPage={(p) => { setTab('pdf'); setTimeout(() => viewer.current?.goTo(p), 0) }} />
      {citing && <CiteModal record={record} onClose={() => setCiting(false)} />}
    </div>
  )
}
