import { forwardRef, useCallback, useEffect, useImperativeHandle, useRef, useState } from 'react'
import * as pdfjsLib from 'pdfjs-dist'
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url'
import { fetchBytes } from '../lib/api'
import ErrorBox from './ErrorBox'

pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl

/**
 * Full-copy viewer (FR-08): renders pages with PDF.js on a canvas, with no
 * download button and a watermark carrying the viewer's name. Parents can
 * call ref.goTo(page) to jump to a page cited by the assistant (FR-10).
 */
const PdfViewer = forwardRef(function PdfViewer({ recordId, viewerName }, ref) {
  const canvasRef = useRef(null)
  const stageRef = useRef(null)
  const [pdf, setPdf] = useState(null)
  const [page, setPage] = useState(1)
  const [scale, setScale] = useState(1.2)
  const [error, setError] = useState(null)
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

  if (error) return <ErrorBox error={error} />

  const stamp = `Viewed by ${viewerName} · MinSU · ${new Date().toLocaleDateString()}`

  return (
    <div className="viewer">
      <div className="viewer-bar">
        <button className="btn-ghost" disabled={!pdf || page <= 1} onClick={() => setPage(page - 1)} aria-label="Previous page">‹</button>
        <span>Page {page} of {pdf?.numPages ?? '…'}</span>
        <button className="btn-ghost" disabled={!pdf || page >= pdf.numPages} onClick={() => setPage(page + 1)} aria-label="Next page">›</button>
        <span className="sep" />
        <button className="btn-ghost" onClick={() => setScale((s) => Math.max(0.6, s - 0.2))} aria-label="Zoom out">−</button>
        <span>{Math.round(scale * 100)}%</span>
        <button className="btn-ghost" onClick={() => setScale((s) => Math.min(3, s + 0.2))} aria-label="Zoom in">+</button>
        <button className="btn-ghost" onClick={fitWidth} aria-label="Fit to width">Fit</button>
        <span className="sep" />
        <span className="muted">Download disabled</span>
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
    </div>
  )
})

export default PdfViewer
