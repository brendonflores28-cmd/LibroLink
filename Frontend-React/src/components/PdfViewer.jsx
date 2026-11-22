import { forwardRef, useCallback, useEffect, useImperativeHandle, useRef, useState } from 'react'
import * as pdfjsLib from 'pdfjs-dist'
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url'
import { ChevronLeft, ChevronRight, Download, Maximize2, MessageCircle, ZoomIn, ZoomOut } from 'lucide-react'
import { fetchBytes } from '../lib/api'
import { toast } from '../lib/notify'
import ErrorBox from './ErrorBox'

pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl

/**
 * Full-copy viewer (FR-08): renders pages with PDF.js on a canvas and a
 * watermark carrying the viewer's name. Parents can
 * call ref.goTo(page) to jump to a page cited by the assistant (FR-10).
 */
const PdfViewer = forwardRef(function PdfViewer({ recordId, canDownload = false, viewerName, onAsk, startPage = 1 }, ref) {
  const canvasRef = useRef(null)
  const stageRef = useRef(null)
  const [pdf, setPdf] = useState(null)
  const [page, setPage] = useState(startPage)
  const [jump, setJump] = useState(String(startPage))
  const [scale, setScale] = useState(1.2)
  const [error, setError] = useState(null)
  const [downloading, setDownloading] = useState(false)
  const renderTask = useRef(null)

  useImperativeHandle(ref, () => ({
    goTo: (n) => setPage((current) => (pdf ? Math.min(Math.max(1, n), pdf.numPages) : current)),
  }), [pdf])

  useEffect(() => {
    let cancelled = false
    let doc = null
    setError(null)
    fetchBytes(`/records/${recordId}/file`)
      .then((bytes) => pdfjsLib.getDocument({ data: bytes }).promise)
      .then((loaded) => {
        doc = loaded
        if (!cancelled) setPdf(loaded)
      })
      .catch((e) => !cancelled && setError(e))
    return () => {
      cancelled = true
      doc?.destroy()
    }
  }, [recordId])

  /** Scale that makes the first page fill the available width (phones get a smaller page). */
  const fitWidth = useCallback(() => {
    if (!pdf || !stageRef.current) return
    pdf.getPage(1).then((p) => {
      const width = stageRef.current.clientWidth - 24
      const fit = width / p.getViewport({ scale: 1 }).width
      setScale(Math.min(2, Math.max(0.4, Math.round(fit * 10) / 10)))
    })
  }, [pdf])

  useEffect(() => { fitWidth() }, [fitWidth])

  useEffect(() => {
    if (!pdf || !canvasRef.current) return
    let cancelled = false
    pdf.getPage(page).then((p) => {
      if (cancelled) return
      const viewport = p.getViewport({ scale })
      const canvas = canvasRef.current
      const ratio = window.devicePixelRatio || 1
      canvas.width = Math.floor(viewport.width * ratio)
      canvas.height = Math.floor(viewport.height * ratio)
      canvas.style.width = `${Math.floor(viewport.width)}px`
      canvas.style.height = `${Math.floor(viewport.height)}px`
      renderTask.current?.cancel()
      renderTask.current = p.render({
        canvasContext: canvas.getContext('2d'),
        viewport,
        transform: ratio !== 1 ? [ratio, 0, 0, ratio, 0, 0] : null,
      })
      renderTask.current.promise.catch(() => {})
    })
    return () => { cancelled = true }
  }, [pdf, page, scale])

  // After turning a page, start reading from the top of the new page.
  useEffect(() => { stageRef.current?.scrollTo({ top: 0 }) }, [page])
  useEffect(() => { setJump(String(page)) }, [page])

  // Arrow keys, Page Up/Down turn pages (not while typing in a field).
  useEffect(() => {
    function onKey(e) {
      if (/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName)) return
      if (e.key === 'ArrowRight' || e.key === 'PageDown') { e.preventDefault(); next() }
      if (e.key === 'ArrowLeft' || e.key === 'PageUp') { e.preventDefault(); prev() }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  })

  const total = pdf?.numPages ?? 0
  const prev = () => setPage((p) => Math.max(1, p - 1))
  const next = () => setPage((p) => (total ? Math.min(total, p + 1) : p))
  const go = (e) => {
    e.preventDefault()
    const n = parseInt(jump, 10)
    if (n >= 1 && n <= total) setPage(n)
    else setJump(String(page))
  }

  async function download() {
    setDownloading(true)
    try {
      const bytes = await fetchBytes('/records/' + recordId + '/download')
      const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }))
      const link = document.createElement('a')
      link.href = url
      link.download = 'record-' + recordId + '.pdf'
      document.body.appendChild(link)
      link.click()
      link.remove()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (err) {
      toast(err.message || 'Download failed', 'error')
    } finally {
      setDownloading(false)
    }
  }

  if (error) return <ErrorBox error={error} />

  const stamp = `Viewed by ${viewerName} · MinSU · ${new Date().toLocaleDateString()}`

  return (
    <div className="viewer">
      <div className="viewer-bar">
        <span>Page <strong>{page}</strong> of {pdf?.numPages ?? '…'}</span>
        <span className="sep" />
        <button className="btn-ghost" onClick={() => setScale((s) => Math.max(0.4, s - 0.2))} aria-label="Zoom out"><ZoomOut size={16} /></button>
        <span>{Math.round(scale * 100)}%</span>
        <button className="btn-ghost" onClick={() => setScale((s) => Math.min(3, s + 0.2))} aria-label="Zoom in"><ZoomIn size={16} /></button>
        <button className="btn-ghost" onClick={fitWidth} aria-label="Fit to width"><Maximize2 size={15} /> Fit</button>
        <span className="sep" />
        {canDownload && <button className="btn-ghost viewer-download" onClick={download} disabled={downloading}><Download size={15} /> {downloading ? 'Downloading…' : 'Download'}</button>}
      </div>
      <div className="viewer-stage" ref={stageRef} onContextMenu={(e) => e.preventDefault()}>
        {!pdf && <p className="muted pad">Loading the full copy…</p>}
        <div className="page-wrap">
          <canvas ref={canvasRef} />
          {pdf && (
            <div className="watermark" aria-hidden="true">
              {Array.from({ length: 6 }, (_, i) => <span key={i}>{stamp}</span>)}
            </div>
          )}
        </div>
      </div>
      <nav className="viewer-nav" aria-label="Page navigation">
        <button className="btn-ghost" disabled={!pdf || page <= 1} onClick={prev}><ChevronLeft size={18} /><span className="t">Previous</span></button>
        <form className="jump" onSubmit={go}>
          <label className="sr-only" htmlFor="jump">Go to page</label>
          <input id="jump" inputMode="numeric" value={jump} onChange={(e) => setJump(e.target.value.replace(/\D/g, ''))} onFocus={(e) => e.target.select()} />
          <span>/ {total || '…'}</span>
        </form>
        <button className="btn" disabled={!pdf || page >= total} onClick={next}><span className="t">Next</span><ChevronRight size={18} /></button>
        {onAsk && <button className="btn-ghost ask-btn" onClick={onAsk}><MessageCircle size={18} /><span className="t">Ask</span></button>}
      </nav>
    </div>
  )
})

export default PdfViewer
