import { useEffect, useRef, useState } from 'react'
import { api } from '../lib/api'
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
  const endRef = useRef(null)

  useEffect(() => {
    api('GET', `/records/${recordId}/chat`)
      .then((r) => {
        setSessionId(r.data.sessionId)
        setMessages(r.data.messages.map((m) => m.attributes))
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
      setMessages((m) => [...m.slice(0, -1), r.data.message.attributes])
    } catch (e) {
      setError(e)
      setMessages((m) => m.slice(0, -1))
      setInput(q)
    } finally {
      setBusy(false)
    }
  }

  const ready = indexStatus === 'indexed'
  const left = questions ? Math.max(0, questions.limit - questions.usedToday) : null

  return (
    <aside className="chat">
      <header className="chat-head">
        <h2>Ask about this paper</h2>
        <p className="muted">Answers come only from this PDF. Check the cited pages.</p>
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
          </div>
        ))}
        <div ref={endRef} />
      </div>

      <ErrorBox error={error} />

      <form className="chat-input" onSubmit={(e) => { e.preventDefault(); ask(input) }}>
        <input
          value={input}
          onChange={(e) => setInput(e.target.value)}
          placeholder="Type your question…"
          disabled={!ready}
          maxLength={1000}
          aria-label="Your question"
        />
        <button className="btn" disabled={!ready || busy || !input.trim()}>Ask</button>
      </form>
      {left !== null && <p className="muted small">{left} of {questions.limit} questions left today</p>}
    </aside>
  )
}
