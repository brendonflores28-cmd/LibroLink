import { useEffect, useRef, useState } from 'react'
import { Check, Copy, Pencil, RotateCcw, Trash2 } from 'lucide-react'
import { api } from '../lib/api'
import { ask as confirmBox, toast } from '../lib/notify'
import { useAuth } from '../lib/auth'
import ErrorBox from './ErrorBox'

const SUGGESTIONS = ['Summarize this study', 'What method was used?', 'Main findings', 'Who were the respondents?']

/** "Ask about this paper" (FR-09, FR-10, Figure 7). */
export default function ChatPanel({ recordId, onPage, indexStatus }) {
  const { questions, setQuestions } = useAuth()
  const [messages, setMessages] = useState([])
  const [sessionId, setSessionId] = useState(null)
  const [input, setInput] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [editing, setEditing] = useState(null)
  const [copiedId, setCopiedId] = useState(null)
  const endRef = useRef(null)

  useEffect(() => {
    api('GET', `/records/${recordId}/chat`)
      .then((r) => {
        setSessionId(r.data.sessionId)
        setMessages(r.data.messages.map((m) => ({ id: m.id, ...m.attributes })))
      })
      .catch(() => {})
  }, [recordId])

  useEffect(() => { endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' }) }, [messages, busy])

  async function ask(question) {
    const q = question.trim()
    if (!q || busy) return
    setBusy(true)
    setError(null)
    setInput('')
    setMessages((m) => [...m, { question: q, pending: true }])
    try {
      const r = await api('POST', `/records/${recordId}/ask`, { question: q, sessionId })
      setSessionId(r.data.sessionId)
      setQuestions(r.data.questions)
      setMessages((m) => [...m.slice(0, -1), { id: r.data.message.id, ...r.data.message.attributes }])
    } catch (e) {
      setError(e)
      setMessages((m) => m.slice(0, -1))
      setInput(q)
    } finally {
      setBusy(false)
    }
  }

  async function copy(m) {
    const text = m.answer
    try {
      try {
        await navigator.clipboard.writeText(text)
      } catch {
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
      setCopiedId(m.id)
      setTimeout(() => setCopiedId(null), 1500)
    } catch {
      toast('Could not copy. Select the text and copy it manually.', 'error')
    }
  }

  async function remove(m, mode, after) {
    setError(null)
    try {
      await api('DELETE', `/records/${recordId}/chat/messages/${m.id}?mode=${mode}`)
      after()
    } catch (e) {
      setError(e)
    }
  }

  // Delete this question and answer only.
  const deleteTurn = async (m) => {
    if (!(await confirmBox({ title: 'Delete this message?', text: 'The question and its answer will be removed.', confirmText: 'Delete', danger: true }))) return
    remove(m, 'only', () => setMessages((all) => all.filter((x) => x.id !== m.id)))
  }
  // Rewind to here: keep this answer, remove everything after it.
  const rewind = async (m) => {
    if (!(await confirmBox({ title: 'Rewind to here?', text: 'Every message after this answer will be removed.', confirmText: 'Rewind', danger: true }))) return
    remove(m, 'after', () => setMessages((all) => all.slice(0, all.findIndex((x) => x.id === m.id) + 1)))
  }

  function startEdit(m) {
    setEditing(m)
    setInput(m.question)
  }

  async function submit(text) {
    if (editing) {
      const target = editing
      const q = text.trim()
      if (!q || busy) return
      setEditing(null)
      try {
        await api('DELETE', `/records/${recordId}/chat/messages/${target.id}?mode=from`)
      } catch (e) {
        setError(e)
        return
      }
      setMessages((all) => all.slice(0, all.findIndex((x) => x.id === target.id)))
      return ask(q)
    }
    return ask(text)
  }

  async function clearAll() {
    if (!messages.length) return
    if (!(await confirmBox({ title: 'Delete this whole conversation?', text: 'This cannot be undone.', confirmText: 'Delete conversation', danger: true }))) return
    try {
      await api('DELETE', `/records/${recordId}/chat`)
      setMessages([])
      setSessionId(null)
      setEditing(null)
      setInput('')
    } catch (e) {
      setError(e)
    }
  }

  // "basic" = indexed inside Laravel while the NLP service was offline; the assistant still answers from the PDF
  const ready = indexStatus === 'indexed' || indexStatus === 'basic'
  const left = questions ? Math.max(0, questions.limit - questions.usedToday) : null

  return (
    <aside className="chat">
      <header className="chat-head">
        <h2>Ask about this paper</h2>
        <p className="muted">Answers come only from this PDF. Check the cited pages.</p>
        {messages.length > 0 && <button type="button" className="btn-link chat-clear" onClick={clearAll} disabled={busy}><Trash2 size={14} /> Clear chat</button>}
      </header>

      {!ready && <p className="notice">This paper is still being processed. The assistant will be ready in a few minutes.</p>}

      <div className="chips suggestions">
        {SUGGESTIONS.map((s) => (
          <button key={s} className="chip chip-btn" disabled={!ready || busy} onClick={() => ask(s)}>{s}</button>
        ))}
      </div>

      <div className="chat-log" aria-live="polite">
        {messages.map((m, i) => (
          <div key={i} className="turn">
            <p className="bubble bubble-user">{m.question}</p>
            {m.id && !m.pending && (
              <div className="msg-actions msg-actions-user">
                <button type="button" className="msg-btn" onClick={() => startEdit(m)} title="Edit this question and ask again" aria-label="Edit question"><Pencil size={14} /></button>
              </div>
            )}
            {m.pending
              ? <p className="bubble bubble-bot muted">Reading the paper…</p>
              : (
                <div className="bubble bubble-bot">
                  {m.found === false
                    ? <p className="answer notice-inline" role="status" data-testid="not-in-pdf">{m.answer}</p>
                    : <p className="answer">{m.answer}</p>}
                  {m.sources?.length > 0 && (
                    <div className="pages">
                      {[...new Set(m.sources.map((s) => s.page))].sort((a, b) => a - b).map((p) => (
                        <button key={p} className="page-chip" onClick={() => onPage(p)} title={`Go to page ${p}`}>p. {p}</button>
                      ))}
                    </div>
                  )}
                </div>
              )}
            {m.id && !m.pending && (
              <div className="msg-actions">
                <button type="button" className="msg-btn" onClick={() => copy(m)} title="Copy answer" aria-label="Copy answer">{copiedId === m.id ? <Check size={14} /> : <Copy size={14} />}</button>
                <button type="button" className="msg-btn" onClick={() => rewind(m)} title="Rewind to here: remove everything after this answer" aria-label="Rewind to here" disabled={i === messages.length - 1}><RotateCcw size={14} /></button>
                <button type="button" className="msg-btn" onClick={() => deleteTurn(m)} title="Delete this question and answer" aria-label="Delete this message"><Trash2 size={14} /></button>
              </div>
            )}
          </div>
        ))}
        <div ref={endRef} />
      </div>

      <ErrorBox error={error} />

      {editing && <p className="notice small" data-testid="editing-note">Editing your question. Sending it removes the old answer and everything after it. <button type="button" className="btn-link" onClick={() => { setEditing(null); setInput('') }}>Cancel</button></p>}
      <form className="chat-input" onSubmit={(e) => { e.preventDefault(); submit(input) }}>
        <input
          value={input}
          onChange={(e) => setInput(e.target.value)}
          placeholder="Type your question…"
          disabled={!ready}
          maxLength={1000}
          aria-label="Your question"
        />
        <button className="btn" disabled={!ready || busy || !input.trim()}>{editing ? 'Resend' : 'Ask'}</button>
      </form>
      {left !== null && <p className="muted small">{left} of {questions.limit} questions left today</p>}
    </aside>
  )
}
