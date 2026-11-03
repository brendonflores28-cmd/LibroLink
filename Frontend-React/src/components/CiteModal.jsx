import { useEffect, useState } from 'react'
import { api } from '../lib/api'
import Modal from './Modal'
import ErrorBox from './ErrorBox'

const STYLES = [
  ['apa', 'APA (7th ed.)'],
  ['mla', 'MLA (9th ed.)'],
  ['acm', 'ACM'],
  ['ieee', 'IEEE'],
]

/** Citation Generator (FR-12, Figure 8). */
export default function CiteModal({ record, onClose }) {
  const [citations, setCitations] = useState(null)
  const [error, setError] = useState(null)
  const [copied, setCopied] = useState(null)
  const a = record.attributes

  useEffect(() => {
    api('GET', `/records/${record.id}/citations`).then((r) => setCitations(r.data)).catch(setError)
  }, [record.id])

  async function copy(key) {
    try {
      await navigator.clipboard.writeText(citations[key].text)
      setCopied(key)
      setTimeout(() => setCopied(null), 1600)
    } catch {
      setCopied(null)
    }
  }

  return (
    <Modal title="Cite this record" subtitle={a.title} onClose={onClose} wide>
      <ErrorBox error={error} />
      {!citations && !error && <p className="muted">Generating citations…</p>}
      {citations && (
        <div className="cite-list">
          {STYLES.map(([key, label]) => (
            <article className="cite-card" key={key}>
              <header>
                <h3>{label}</h3>
                <button className="btn-small" onClick={() => copy(key)}>{copied === key ? 'Copied' : 'Copy'}</button>
              </header>
              <p className="citation" dangerouslySetInnerHTML={{ __html: citations[key].html }} />
            </article>
          ))}
        </div>
      )}
    </Modal>
  )
}
