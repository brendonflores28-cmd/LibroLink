import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Search as SearchIcon } from 'lucide-react'
import { api, qs, STATUSES } from '../lib/api'
import { useAuth } from '../lib/auth'
import RecordCard from '../components/RecordCard'
import CiteModal from '../components/CiteModal'
import ErrorBox from '../components/ErrorBox'
import Pagination from '../components/Pagination'

const EXAMPLES = [
  'flood warning system for barangays',
  'online support system for students',
  'community empowerment program',
]

/** Smart search: results ranked by meaning (NLP service), keyword filter and popular keywords. */
export default function Search() {
  const { can } = useAuth()
  const staff = can('record:update')
  const [params, setParams] = useSearchParams()
  const [input, setInput] = useState(params.get('q') || '')
  const [keywords, setKeywords] = useState([])
  const [result, setResult] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(false)
  const [citing, setCiting] = useState(null)

  const q = params.get('q') || ''
  const keyword = params.get('keyword') || ''
  const status = params.get('status') || ''
  const page = Number(params.get('page') || 1)

  useEffect(() => {
    api('GET', '/keywords?limit=24').then((r) => setKeywords(r.data)).catch(() => {})
  }, [])

  useEffect(() => {
    setInput(q)
    setLoading(true)
    setError(null)
    const common = { keyword, status, include: 'keywords,author', page, perPage: 10 }
    const request = q
      ? api('GET', '/records/search' + qs({ ...common, q }))
      : api('GET', '/records' + qs({ ...common, sort: '-createdAt' }))
    request.then(setResult).catch(setError).finally(() => setLoading(false))
  }, [q, keyword, status, page])

  function update(changes) {
    const next = new URLSearchParams(params)
    Object.entries(changes).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if (!('page' in changes)) next.delete('page')
    setParams(next)
  }

  const total = result?.meta?.total ?? 0
  const mode = result?.meta?.searchMode

  return (
    <div className="search-page">
      {!q && (
        <div className="hero">
          <h1>Find, read and ask the research of MinSU Bongabong</h1>
          <p className="muted">Search by title, topic or research question; open any PDF and ask it questions.</p>
        </div>
      )}
      <form className="searchbar" onSubmit={(e) => { e.preventDefault(); update({ q: input.trim() }) }}>
        <div className="searchbox">
          <SearchIcon size={20} aria-hidden="true" />
          <input name="q" value={input} onChange={(e) => setInput(e.target.value)} placeholder="flood warning system for barangays" aria-label="Search a title, topic or research question" />
          <button className="btn">Smart Search</button>
        </div>
      </form>
      {!q && (
        <p className="examples">
          <span className="muted">Try:</span>
          {EXAMPLES.map((ex) => <button key={ex} type="button" className="chip chip-btn" onClick={() => update({ q: ex })}>{ex}</button>)}
        </p>
      )}

      <div className="search-body">
        <aside className="filters" aria-label="Filters">
          <h2>Filters</h2>
          {staff && (
            <label>Status
              <select value={status} onChange={(e) => update({ status: e.target.value })}>
                <option value="">All statuses</option>
                {Object.entries(STATUSES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </select>
            </label>
          )}
          <label>Keyword
            <input value={keyword} onChange={(e) => update({ keyword: e.target.value })} placeholder="e.g. flood" />
          </label>
          {keywords.length > 0 && (
            <>
              <h2>Popular keywords</h2>
              <div className="chips">
                {keywords.map((k) => (
                  <button key={k.word} type="button" className="chip chip-btn" onClick={() => update({ keyword: k.word })}>{k.word} <span className="muted">{k.records}</span></button>
                ))}
              </div>
            </>
          )}
          {(status || keyword) && <button className="btn-link" onClick={() => update({ status: '', keyword: '' })}>Clear filters</button>}
        </aside>

        <section className="results" aria-busy={loading}>
          <ErrorBox error={error} />
          {result && (
            <p className="results-count">
              {q
                ? `${total} related record${total === 1 ? '' : 's'} ${mode === 'keyword' ? 'matching your words' : 'ranked by meaning'}`
                : `${total} record${total === 1 ? '' : 's'}, newest first`}
            </p>
          )}
          {mode === 'keyword' && <p className="notice">Smart search is offline, so these results match your exact words.</p>}
          {result?.data.length === 0 && <div className="empty"><p>No records match this search.</p></div>}
          {result?.data.map((r) => <RecordCard key={r.id} record={r} onCite={setCiting} />)}
          <Pagination meta={result?.meta} onPage={(p) => update({ page: String(p) })} />
        </section>
      </div>
      {citing && <CiteModal record={citing} onClose={() => setCiting(null)} />}
    </div>
  )
}
