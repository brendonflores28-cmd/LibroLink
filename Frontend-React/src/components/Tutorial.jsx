import { useCallback, useEffect, useState } from 'react'
import { useAuth } from '../lib/auth'
import Modal from './Modal'

const KEY = 'librolink_tutorial_done'
export const OPEN_TUTORIAL = 'librolink:tutorial'

function read() {
  try { return window.localStorage.getItem(KEY) } catch { return null }
}
function write() {
  try { window.localStorage.setItem(KEY, '1') } catch { /* private mode: it just shows again */ }
}

const COMMON = [
  {
    title: 'Welcome to LibroLink',
    body: 'LibroLink is the research hub of Mindoro State University – Bongabong Campus. It keeps theses, capstone projects and faculty publications in one place so you can find, read and cite them.',
  },
  {
    title: 'Find studies with Smart Search',
    body: 'Type a topic in your own words, for example "QR code monitoring for farms". Results are ranked by meaning, not only by exact words. You can also filter by keyword or browse by author.',
  },
  {
    title: 'Read, then cite',
    body: 'Open a record to see its abstract, keywords and related studies. Press "Open PDF and ask" to read the full paper, and "Cite" to copy a ready-made APA, MLA, ACM or IEEE citation.',
  },
  {
    title: 'Ask questions about a paper',
    body: 'In the viewer, ask things like "What method was used?" or "Who were the respondents?". Answers come only from that paper and show the page numbers. The AI can make mistakes, so always check the cited page. You can ask 20 questions a day.',
  },
]

const BY_ROLE = {
  user: { title: 'For students', body: 'Use "My Records" to add your own study. Your chats are private to you and listed under "My Chats".' },
  faculty: { title: 'For faculty', body: 'Use "My Publications" to add your papers. You can request an access hold on your own record if it must be restricted. The librarian uploads or replaces the PDF.' },
  librarian: { title: 'For the librarian', body: 'You can add and edit any record, upload or replace PDFs (PDF files only, up to 50 MB), and review access hold requests.' },
  manager: { title: 'For the manager', body: 'Under Users you manage accounts and roles. The Audit Trail shows who did what, and Sessions lets you end a sign-in if something looks wrong.' },
}

const LAST = {
  title: 'Your privacy and holds',
  body: 'Some records are on hold: only the abstract and citation are shown. LibroLink uses no tracking cookies and never sells data. Read the Privacy Policy in the footer, and press "Help" there any time to see this tour again.',
}

export default function Tutorial() {
  const { role } = useAuth()
  const [open, setOpen] = useState(() => !read())
  const [step, setStep] = useState(0)

  const reopen = useCallback(() => { setStep(0); setOpen(true) }, [])
  useEffect(() => {
    window.addEventListener(OPEN_TUTORIAL, reopen)
    return () => window.removeEventListener(OPEN_TUTORIAL, reopen)
  }, [reopen])

  if (!open) return null
  const steps = [...COMMON, ...(BY_ROLE[role] ? [BY_ROLE[role]] : []), LAST]
  const last = step === steps.length - 1
  const current = steps[step]

  function close() {
    write()
    setOpen(false)
  }

  return (
    <Modal title={current.title} subtitle={`Quick tour · step ${step + 1} of ${steps.length}`} onClose={close}>
      <p className="tour-body">{current.body}</p>
      <div className="tour-dots" aria-hidden="true">
        {steps.map((_, i) => <span key={i} className={i === step ? 'on' : ''} />)}
      </div>
      <div className="tour-actions">
        <button type="button" className="btn-ghost" onClick={close}>Skip</button>
        <span className="spacer" />
        {step > 0 && <button type="button" className="btn-ghost" onClick={() => setStep(step - 1)}>Back</button>}
        {last
          ? <button type="button" className="btn" onClick={close}>Start using LibroLink</button>
          : <button type="button" className="btn" onClick={() => setStep(step + 1)}>Next</button>}
      </div>
    </Modal>
  )
}
