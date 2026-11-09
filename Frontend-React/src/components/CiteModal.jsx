import { useEffect, useState } from 'react'
import { toast } from '../lib/notify'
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
      try {
        await navigator.clipboard.writeText(citations[key].text)
      } catch {
        // Older browsers, or no clipboard permission: copy through a temporary text box.
        const box = document.createElement('textarea')
        box.value = citations[key].text
        box.style.position = 'fixed'
        box.style.opacity = '0'
        document.body.appendChild(box)
        box.select()
        const ok = document.execCommand('copy')
        box.remove()
        if (!ok) throw new Error('copy failed')
      }
      setCopied(key)
      toast(`${key.toUpperCase()} citation copied`)
      setTimeout(() => setCopied(null), 1600)
    } catch {
      setCopied(null)
      toast('Could not copy. Select the text and copy it manually.', 'error')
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
