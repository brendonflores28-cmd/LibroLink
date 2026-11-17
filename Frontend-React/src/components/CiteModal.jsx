import { useEffect, useState } from 'react'
import { toast } from '../lib/notify'
import { api } from '../lib/api'
import Modal from './Modal'
import ErrorBox from './ErrorBox'

const STYLES = [
  ['apa', 'APA 7'],
  ['mla', 'MLA 9'],
  ['ieee', 'IEEE'],
  ['chicago', 'Chicago'],
  ['harvard', 'Harvard'],
]

/**
 * Citation generator. The text comes only from what is printed in the PDF (title page);
 * the style list only changes the format. Fields missing from the PDF say "not found in PDF".
 */
export default function CiteModal({ record, onClose }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [style, setStyle] = useState('apa')
  const [copied, setCopied] = useState(false)
  const a = record.attributes

  useEffect(() => {
    api('GET', `/records/${record.id}/citations`).then((r) => setData(r.data)).catch(setError)
  }, [record.id])

  async function copy() {
    const text = data.citations[style].text
    try {
      try {
        await navigator.clipboard.writeText(text)
      } catch {
        // Older browsers, or no clipboard permission: copy through a temporary text box.
        const box = document.createElement('textarea')
        box.value = text
        box.style.position = 'fixed'
        box.style.opacity = '0'
        document.body.appendChild(box)
        box.select()
        const ok = document.execCommand('copy')
        box.remove()
        if (!ok) throw new Error('copy failed')
      }
      setCopied(true)
      toast('Citation copied')
      setTimeout(() => setCopied(false), 1600)
    } catch {
      setCopied(false)
      toast('Could not copy. Select the text and copy it manually.', 'error')
    }
  }

  const citation = data?.available ? data.citations[style] : null

  return (
    <Modal title="Cite this record" subtitle={a.title} onClose={onClose} wide>
      <ErrorBox error={error} />
      {!data && !error && <p className="muted">Reading the citation details from the PDF…</p>}
      {data && !data.available && <p className="notice" role="status">{data.message}</p>}
      {citation && (
        <div className="cite-list">
          <div className="cite-bar">
            <label>Style
              <select value={style} onChange={(e) => setStyle(e.target.value)} aria-label="Citation style">
                {STYLES.map(([key, label]) => <option key={key} value={key}>{label}</option>)}
              </select>
            </label>
            <button className="btn-small" onClick={copy}>{copied ? 'Copied' : 'Copy'}</button>
          </div>
          <article className="cite-card">
            <p className="citation" data-testid="citation-text" dangerouslySetInnerHTML={{ __html: citation.html }} />
          </article>
          <h3 className="cite-fields-title">Taken from the PDF</h3>
          <ul className="cite-fields">
            {data.fields.map((f) => (
              <li key={f.key} className={f.found ? '' : 'missing'}>
                <strong>{f.label}:</strong>{' '}
                {f.found
                  ? <>{Array.isArray(f.value) ? f.value.join('; ') : f.value} <span className="muted small">(p. {f.page})</span></>
                  : <em>not found in PDF</em>}
              </li>
            ))}
          </ul>
        </div>
      )}
    </Modal>
  )
}
