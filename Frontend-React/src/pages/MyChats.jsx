import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, qs } from '../lib/api'
import ErrorBox from '../components/ErrorBox'
import Pagination from '../components/Pagination'

/** Conversations the user had with papers. */
export default function MyChats() {
  const [page, setPage] = useState(1)
  const [result, setResult] = useState(null)
  const [error, setError] = useState(null)

  useEffect(() => {
    api('GET', '/chats' + qs({ page, perPage: 10 })).then((r) => setResult(r.data)).catch(setError)
  }, [page])

  return (
    <div className="narrow">
      <h1>My chats</h1>
      <p className="muted">Questions you asked about papers.</p>
      <ErrorBox error={error} />
      {result?.items.length === 0 && <p className="empty">No chats yet. Open a paper's PDF and ask a question.</p>}
      <ul className="chat-list">
        {result?.items.map((s) => (
          <li key={s.sessionId}>
            <Link to={`/records/${s.record?.id}/view`}>
              <strong>{s.record?.title}</strong>
              <span className="last-q">{s.lastQuestion}</span>
              <span className="muted small">{s.messages} message{s.messages === 1 ? '' : 's'} · {new Date(s.updatedAt).toLocaleString()}</span>
            </Link>
          </li>
        ))}
      </ul>
      <Pagination meta={result?.meta} onPage={setPage} />
    </div>
  )
}
