import { useEffect, useRef, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Search as SearchIcon } from 'lucide-react'
import { api, qs, STATUSES } from '../lib/api'
import { useAuth } from '../lib/auth'
import { recordsPerPage } from '../lib/prefs'
import RecordCard from '../components/RecordCard'
import CiteModal from '../components/CiteModal'
import ErrorBox from '../components/ErrorBox'
import Pagination from '../components/Pagination'

const EXAMPLES = [
  'flood warning system for barangays',
  'sistema ng pagsubaybay sa baboy',
  'teacher training needs',
]
const DEBOUNCE_MS = 350

/** Smart search: keywords + meaning, typos, plurals, synonyms and Taglish; shows why each result matched. */
export default function Search() {
  const { can } = useAuth()
  const staff = can('record:update')
  const [params, setParams] = useSearchParams()
  const [input, setInput] = useState(params.get('q') || '')
  const [authorInput, setAuthorInput] = useState(params.get('author') || '')
  const [keywords, setKeywords] = useState([])
  const [result, setResult] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(false)
  const [citing, setCiting] = useState(null)
  const latest = useRef(0)

  const q = params.get('q') || ''
  const keyword = params.get('keyword') || ''
  const status = params.get('status') || ''
  const year = params.get('year') || ''
  const author = params.get('author') || ''
  const order = params.get('order') || 'relevance'
  const page = Number(params.get('page') || 1)

  useEffect(() => {
    api('GET', '/keywords?limit=24').then((r) => setKeywords(r.data)).catch(() => {})
  }, [])

  function update(changes, replace = false) {
    const next = new URLSearchParams(params)
    Object.entries(changes).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if (!('page' in changes)) next.delete('page')
    setParams(next, { replace })
  }

  // Debounce typing: the URL (and so the search) follows the box 350 ms after the last key.
  useEffect(() => {
    const text = input.trim()
    if (text === q || (text.length === 1)) return
    const t = setTimeout(() => update({ q: text }, true), DEBOUNCE_MS)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [input])

  useEffect(() => {
    const text = authorInput.trim()
    if (text === author) return
    const t = setTimeout(() => update({ author: text }, true), DEBOUNCE_MS)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [authorInput])

  useEffect(() => {
    const mine = ++latest.current
    setLoading(true)
    setError(null)
    const common = { keyword, status, year, include: 'keywords,author', page, perPage: recordsPerPage(), author: author ? `*${author}*` : '' }
    const request = q
      ? api('GET', '/records/search' + qs({ ...common, q, order }))
      : api('GET', '/records' + qs({ ...common, sort: order === 'newest' || !q ? '-createdAt' : '' }))
    request
      .then((r) => { if (mine === latest.current) setResult(r) })
      .catch((e) => { if (mine === latest.current) setError(e) })
      .finally(() => { if (mine === latest.current) setLoading(false) })
  }, [q, keyword, status, year, author, order, page])

  const total = result?.meta?.total ?? 0
  const mode = result?.meta?.searchMode
  const years = result?.meta?.facets?.years || []
  const filtered = status || keyword || year || author

  return (
    <div className="search-page">
      {!q && (
        <div className="hero">
          <h1>Find, read and ask the research of MinSU Bongabong</h1>
          <p className="muted">Search by title, topic, author or research question, in English or Taglish. Open any PDF and ask it questions.</p>
        </div>
      )}
      <form className="searchbar" role="search" onSubmit={(e) => { e.preventDefault(); update({ q: input.trim() }) }}>
        <div className="searchbox">
          <SearchIcon size={20} aria-hidden="true" />
          <input name="q" value={input} onChange={(e) => setInput(e.target.value)} placeholder="flood warning system for barangays" aria-label="Search a title, topic or research question" autoComplete="off" />
          <button className="btn">Smart Search</button>
        </div>
      </form>
      {!q && (
        <p className="examples">
          <span className="muted">Try:</span>
          {EXAMPLES.map((ex) => <button key={ex} type="button" className="chip chip-btn" onClick={() => { setInput(ex); update({ q: ex }) }}>{ex}</button>)}
        </p>
      )}

      <div className="search-body">
        <aside className="filters" aria-label="Filters">
          <h2>Sort and filter</h2>
          {q && (
            <label>Sort by
              <select value={order} onChange={(e) => update({ order: e.target.value === 'relevance' ? '' : e.target.value })} aria-label="Sort results">
                <option value="relevance">Relevance</option>
                <option value="newest">Newest first</option>
              </select>
            </label>
          )}
          <label>Year
            <select value={year} onChange={(e) => update({ year: e.target.value })} aria-label="Year">
              <option value="">All years</option>
              {(years.length ? years : (year ? [{ year: Number(year), count: 0 }] : [])).map((y) => <option key={y.year} value={y.year}>{y.year}{y.count ? ` (${y.count})` : ''}</option>)}
            </select>
          </label>
          <label>Author
            <input value={authorInput} onChange={(e) => setAuthorInput(e.target.value)} placeholder="e.g. Guibone" aria-label="Author" autoComplete="off" />
          </label>
          {staff && (
            <label>Status
              <select value={status} onChange={(e) => update({ status: e.target.value })}>
                <option value="">All statuses</option>
                {Object.entries(STATUSES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </select>
            </label>
          )}
          <label>Keyword
            <input value={keyword} onChange={(e) => update({ keyword: e.target.value }, true)} placeholder="e.g. flood" />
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
          {filtered && <button className="btn-link" onClick={() => { setAuthorInput(''); update({ status: '', keyword: '', year: '', author: '' }) }}>Clear filters</button>}
        </aside>

        <section className="results" aria-busy={loading} aria-live="polite">
          <ErrorBox error={error} />
          {result && (
            <p className="results-count" data-testid="results-count">
              {q
                ? `${total} record${total === 1 ? '' : 's'} for “${q}”${mode === 'keyword' ? ' matching your words' : ''}`
                : `${total} record${total === 1 ? '' : 's'}, newest first`}
            </p>
          )}
          {mode === 'keyword' && <p className="notice">Smart search is offline, so these results match your exact words.</p>}
          {result?.data.length === 0 && !loading && (
            <div className="empty" data-testid="empty-state">
              <p><strong>{q ? `No records match “${q}”.` : 'No records match these filters.'}</strong></p>
              <p className="muted">Check the spelling, try fewer or different words, or search in English or Taglish.{filtered ? ' You can also clear the filters.' : ''}</p>
            </div>
          )}
          {result?.data.map((r) => <RecordCard key={r.id} record={r} onCite={setCiting} />)}
          <Pagination meta={result?.meta} onPage={(p) => update({ page: String(p) })} />
        </section>
      </div>
      {citing && <CiteModal record={citing} onClose={() => setCiting(null)} />}
    </div>
  )
}
