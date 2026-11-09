import { Link } from 'react-router-dom'
import { FileText, Info, MessageCircle, Quote } from 'lucide-react'
import StatusBadge from './StatusBadge'

/** One search result: title, author line, summary, keywords, actions. */
export default function RecordCard({ record, onCite }) {
  const a = record.attributes
  const author = record.includes?.attributes?.name
  const readable = a.hasFullCopy && a.status !== 'H'
  const openTo = readable ? `/records/${record.id}/view` : `/records/${record.id}`

  return (
    <article className="result">
      <div className="result-main">
        <div className="result-head">
          <h3><Link to={openTo}>{a.title}</Link></h3>
        </div>
        <p className="result-meta">
          {author && <span className="authors">{author}</span>}
          {author && ' - '}
          MinSU Bongabong {new Date(a.createdAt).getFullYear()} <StatusBadge status={a.status} />
        </p>
        {a.summary && <p className="result-summary">{a.summary}</p>}
        <div className="result-foot">
          <div className="result-actions">
            {readable && <Link className="btn-link" to={`/records/${record.id}/view`}><MessageCircle size={15} /> Ask this PDF</Link>}
            <button className="btn-link" onClick={() => onCite(record)}><Quote size={15} /> Cite</button>
            <Link className="btn-link" to={`/records/${record.id}`}><Info size={15} /> Details</Link>
          </div>
          <div className="chips">
            {(record.keywords || []).slice(0, 4).map((k) => <span className="chip" key={k}>{k}</span>)}
          </div>
        </div>
      </div>
      <div className="result-side">
        {a.matchScore !== undefined && <span className="match">{Math.round(a.matchScore * 100)}% match</span>}
        {readable
          ? <Link className="pdf-link" to={openTo} title="Open the full copy"><FileText size={15} /> PDF <span>Full copy</span></Link>
          : <span className="pdf-none">{a.status === 'H' ? 'On hold' : 'Abstract only'}</span>}
      </div>
    </article>
  )
}
