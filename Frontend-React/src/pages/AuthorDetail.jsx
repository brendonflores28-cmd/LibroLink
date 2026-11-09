import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api } from '../lib/api'
import ErrorBox from '../components/ErrorBox'
import StatusBadge from '../components/StatusBadge'

export default function AuthorDetail() {
  const { id } = useParams()
  const [author, setAuthor] = useState(null)
  const [error, setError] = useState(null)

  useEffect(() => {
    api('GET', `/authors/${id}?include=records`).then((r) => setAuthor(r.data)).catch(setError)
  }, [id])

  if (error) return <ErrorBox error={error} />
  if (!author) return <p className="muted">Loading…</p>

  const records = author.includes || []
  return (
    <div className="narrow">
      <p><Link className="btn-link small" to="/authors">← All authors</Link></p>
      <h1>{author.attributes.name}</h1>
      <p className="muted">Member since {new Date(author.attributes.createdAt).toLocaleDateString()}</p>
      <h2>Records ({records.length})</h2>
      {records.length === 0 && <p className="empty">This author has no records yet.</p>}
      <ul className="latest">
        {records.map((r) => (
          <li key={r.id}><Link to={`/records/${r.id}`}>{r.attributes.title}</Link> <StatusBadge status={r.attributes.status} /></li>
        ))}
      </ul>
    </div>
  )
}
