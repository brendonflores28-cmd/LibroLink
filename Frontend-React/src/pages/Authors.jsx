import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, qs } from '../lib/api'
import ErrorBox from '../components/ErrorBox'
import Pagination from '../components/Pagination'

export default function Authors() {
  const [name, setName] = useState('')
  const [applied, setApplied] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState(null)
  const [error, setError] = useState(null)

  useEffect(() => {
    api('GET', '/authors' + qs({ name: applied ? `*${applied}*` : '', sort: 'name', page, perPage: 15 })).then(setResult).catch(setError)
  }, [applied, page])

  return (
    <div className="narrow">
      <h1>Authors</h1>
      <form className="toolbar" onSubmit={(e) => { e.preventDefault(); setPage(1); setApplied(name.trim()) }}>
        <input value={name} onChange={(e) => setName(e.target.value)} placeholder="Search an author" aria-label="Author name" />
        <button className="btn-ghost">Search</button>
      </form>
      <ErrorBox error={error} />
      <div className="table-wrap">
        <table className="table">
          <thead><tr><th>Name</th><th>E-mail</th><th>Joined</th></tr></thead>
          <tbody>
            {result?.data.map((a) => (
              <tr key={a.id}>
                <td><Link to={`/authors/${a.id}`}>{a.attributes.name}</Link></td>
                <td>{a.attributes.email}</td>
                <td>{new Date(a.attributes.createdAt).toLocaleDateString()}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {result?.data.length === 0 && <p className="empty">No authors found.</p>}
      <Pagination meta={result?.meta} onPage={setPage} />
    </div>
  )
}
