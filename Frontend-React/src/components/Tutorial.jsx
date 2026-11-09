import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { HOME_BY_ROLE, useAuth } from '../lib/auth'

const KEY = 'librolink_tutorial_done'
export const OPEN_TUTORIAL = 'librolink:tutorial'
export const DRAWER_EVENT = 'librolink:drawer'

function read() {
  try { return window.localStorage.getItem(KEY) } catch { return null }
}
function write() {
  try { window.localStorage.setItem(KEY, '1') } catch { /* private mode: the tour shows again next visit */ }
}

const ROLE_STEP = {
  user: { title: 'My Records', text: 'Add the details of your own study here.' },
  faculty: { title: 'My Publications', text: 'Add your own papers here. The librarian attaches the PDF.' },
  librarian: { title: 'Records', text: 'Add records and upload the PDF of each paper here.' },
  manager: { title: 'Users', text: 'Create accounts, set roles and question limits here. Audit Trail and Sessions are below.' },
}

/** Spotlight tour: highlights real buttons, one short instruction each. */
function buildSteps(role) {
  const steps = [
    { target: '[data-tour="nav-search"]', drawer: true, title: 'Smart Search', text: 'Start here. Find studies by meaning or by exact words.' },
    { route: '/search?q=swine', target: '.searchbox', title: 'Type a topic or a word', text: 'Try a title, a topic, or a name like "eswine". Each result shows a % match.' },
    { target: '.result .result-actions', title: 'Ask this PDF', text: '"Ask this PDF" opens the paper with an AI chat. "Cite" copies APA, MLA, ACM or IEEE. In the paper, Previous and Next sit at the bottom.' },
  ]
  if (ROLE_STEP[role]) steps.push({ target: '[data-tour="nav-role"]', drawer: true, ...ROLE_STEP[role] })
  steps.push(
    { target: '[data-tour="user-menu"]', title: 'Your account', text: 'Account, signed-in devices and Log out are here.' },
    { target: '[data-tour="help"]', scroll: true, title: 'Need this again?', text: 'Press Help to replay this tour. Privacy and Terms are next to it.' },
  )
  return steps
}

const isPhone = () => window.matchMedia('(max-width: 900px)').matches

function waitFor(selector, ms = 4000) {
  return new Promise((resolve) => {
    const t0 = Date.now()
    const tick = () => {
      const el = document.querySelector(selector)
      if (el && el.getBoundingClientRect().width > 0) return resolve(el)
      if (Date.now() - t0 > ms) return resolve(null)
      setTimeout(tick, 100)
    }
    tick()
  })
}

export default function Tutorial() {
  const { role } = useAuth()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const [i, setI] = useState(0)
  const [rect, setRect] = useState(null)
  const [pos, setPos] = useState(null)
  const cardRef = useRef(null)
  const targetRef = useRef(null)
  const stepRef = useRef(0)
  stepRef.current = i
  const steps = useRef(buildSteps(role)).current

  // First visit: start shortly after the page has rendered.
  useEffect(() => {
    if (read()) return undefined
    const t = setTimeout(() => setOpen(true), 900)
    return () => clearTimeout(t)
  }, [])

  const reopen = useCallback(() => { setI(0); setOpen(true) }, [])
  useEffect(() => {
    window.addEventListener(OPEN_TUTORIAL, reopen)
    return () => window.removeEventListener(OPEN_TUTORIAL, reopen)
  }, [reopen])

  const finish = useCallback(() => {
    write()
    setOpen(false)
    setRect(null)
    window.dispatchEvent(new CustomEvent(DRAWER_EVENT, { detail: { open: false } }))
    navigate(HOME_BY_ROLE[role] || '/')
  }, [navigate, role])

  // Go to a step: open the right page, wait for the real element, scroll to it.
  useEffect(() => {
    if (!open) return undefined
    let cancelled = false
    const step = steps[i]
    ;(async () => {
      if (step.route) {
        navigate(step.route)
        for (let n = 0; n < 30 && window.location.pathname + window.location.search !== step.route; n += 1) {
          await new Promise((r) => setTimeout(r, 100))
        }
        await new Promise((r) => setTimeout(r, 250))
      }
      window.dispatchEvent(new CustomEvent(DRAWER_EVENT, { detail: { open: Boolean(step.drawer && isPhone()) } }))
      const el = await waitFor(step.target)
      if (cancelled) return
      if (!el) { // element is not available (for example no results): skip the step
        if (i < steps.length - 1) setI(i + 1); else finish()
        return
      }
      targetRef.current = el
      el.scrollIntoView({ block: isPhone() ? 'start' : 'center', behavior: 'auto' })
      measure()
    })()
    return () => { cancelled = true }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, i])

  function measure() {
    let el = targetRef.current
    if (el && !document.contains(el)) el = document.querySelector(steps[stepRef.current].target)
    if (!el) return
    targetRef.current = el
    const r = el.getBoundingClientRect()
    setRect({ top: r.top, left: r.left, width: r.width, height: r.height })
  }

  // Keep the spotlight on the element while the page scrolls, resizes or animates.
  useEffect(() => {
    if (!open) return undefined
    const id = setInterval(measure, 120)
    window.addEventListener('resize', measure)
    window.addEventListener('scroll', measure, true)
    return () => { clearInterval(id); window.removeEventListener('resize', measure); window.removeEventListener('scroll', measure, true) }
  }, [open])

  useEffect(() => {
    if (!open) return undefined
    const onKey = (e) => {
      if (e.key === 'Escape') finish()
      if (e.key === 'ArrowRight') setI((n) => Math.min(n + 1, steps.length - 1))
      if (e.key === 'ArrowLeft') setI((n) => Math.max(n - 1, 0))
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [open, finish, steps.length])

  // Place the explanation card next to the highlighted element.
  useLayoutEffect(() => {
    if (!open || !rect || !cardRef.current) return
    const card = cardRef.current.getBoundingClientRect()
    const vw = window.innerWidth
    const vh = window.innerHeight
    if (vw <= 700) { setPos({ top: null, left: null, sheet: rect.top > vh * 0.5 ? 'top' : 'bottom' }); return }
    let top
    let left
    if (rect.left + rect.width < 300 && vw > 900) { // sidebar item: show to its right
      left = rect.left + rect.width + 16
      top = rect.top
    } else {
      top = rect.top + rect.height + 16
      if (top + card.height > vh - 12) top = rect.top - card.height - 16
      left = rect.left
    }
    left = Math.max(12, Math.min(left, vw - card.width - 12))
    top = Math.max(12, Math.min(top, vh - card.height - 12))
    setPos({ top, left })
  }, [open, rect, i])

  if (!open) return null
  const step = steps[i]
  const last = i === steps.length - 1
  const pad = 6

  return (
    <div className="tour" role="dialog" aria-modal="true" aria-label="Quick tour">
      <div className="tour-shield" onClick={finish} />
      {rect && (
        <div
          className="tour-hole"
          style={{ top: rect.top - pad, left: rect.left - pad, width: rect.width + pad * 2, height: rect.height + pad * 2 }}
        />
      )}
      <div
        ref={cardRef}
        className={`tour-card${rect && pos ? '' : ' tour-hidden'}${pos?.sheet === 'top' ? ' tour-top' : ''}`}
        style={!pos || pos.top === null ? undefined : { top: pos.top, left: pos.left }}
      >
        <p className="tour-step">Step {i + 1} of {steps.length}</p>
        <h2>{step.title}</h2>
        <p>{step.text}</p>
        <div className="tour-actions">
          <button type="button" className="btn-link small" onClick={finish}>Skip tour</button>
          <span className="spacer" />
          {i > 0 && <button type="button" className="btn-ghost btn-small" onClick={() => setI(i - 1)}>Back</button>}
          <button type="button" className="btn btn-small" onClick={() => (last ? finish() : setI(i + 1))}>{last ? 'Done' : 'Next'}</button>
        </div>
      </div>
    </div>
  )
}
