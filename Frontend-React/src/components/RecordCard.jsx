import { Link } from 'react-router-dom'
import { FileText, Info, MessageCircle, Quote } from 'lucide-react'
import StatusBadge from './StatusBadge'
import Highlight from './Highlight'

const WHERE = { title: 'Title', authors: 'Author', keywords: 'Keywords', abstract: 'Abstract', pdf: 'PDF text', meaning: 'Similar meaning' }

/** One search result: title, author line, why it matched (snippet, page, fields), keywords, actions. */
export default function RecordCard({ record, onCite }) {
  const a = record.attributes
  const author = record.includes?.attributes?.name
  const match = a.match
  const readable = a.hasFullCopy && a.status !== 'H'
  const openTo = readable ? `/records/${record.id}/view` : `/records/${record.id}`
  const year = a.pubYear || new Date(a.createdAt).getFullYear()
  const words = match?.highlights

  return (
    <article className="result" data-testid="result">
      <div className="result-main">
        <div className="result-head">
          <h3><Link to={openTo}><Highlight text={a.title} words={words} /></Link></h3>
        </div>
        <p className="result-meta">
          {author && <span className="authors"><Highlight text={author} words={words} /></span>}
          {author && ' - '}
          MinSU Bongabong {year} <StatusBadge status={a.status} />
        </p>
        {match?.snippet
          ? (
            <p className="result-snippet" data-testid="snippet">
              <Highlight text={match.snippet} words={words} />
              {match.page && readable && <Link className="page-chip" to={`/records/${record.id}/view?page=${match.page}`} title={`Open the PDF at page ${match.page}`}>p. {match.page}</Link>}
              {match.page && !readable && <span className="page-chip">p. {match.page}</span>}
            </p>
          )
          : a.summary && <p className="result-summary">{a.summary}</p>}
        {match?.matchedIn?.length > 0 && (
          <p className="matched-in muted small">Matched in: {match.matchedIn.map((m) => WHERE[m] || m).join(', ')}</p>
        )}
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
