// Axios client for the LibroLink Laravel API (v1). Sign-in uses Laravel Sanctum SPA authentication:
// a cookie session (HttpOnly, so scripts cannot read it) plus the XSRF-TOKEN cookie sent back as X-XSRF-TOKEN.
import axios from 'axios'

// Same origin as the page: in development Vite forwards /api and /sanctum to Laravel, in production one web server serves both.
const BASE_URL = import.meta.env.VITE_API_URL || '/api/v1'
const HINT_KEY = 'librolink_signed_in'

/** Only a hint that this browser has a session (no secret): it avoids a pointless 401 call to /auth/me for visitors. */
export const sessionHint = {
  get: () => { try { return localStorage.getItem(HINT_KEY) === '1' } catch { return false } },
  set: () => { try { localStorage.setItem(HINT_KEY, '1') } catch { /* private mode */ } },
  clear: () => { try { localStorage.removeItem(HINT_KEY) } catch { /* private mode */ } },
}

/** Error thrown for every failed request. errors = [{ status, message, source }] */
export class ApiError extends Error {
  constructor(status, errors) {
    super(errors?.[0]?.message || `Request failed (${status})`)
    this.status = status
    this.errors = errors || []
  }

  /** { title: 'The title field is required.' } for 422 responses; source "data.attributes.title" -> "title". */
  get fields() {
    const out = {}
    for (const e of this.errors) {
      if (!e.source) continue
      const key = String(e.source).split('.').pop()
      out[key] = out[key] ? `${out[key]} ${e.message}` : e.message
    }
    return out
  }
}

const http = axios.create({
  baseURL: BASE_URL,
  withCredentials: true, // send the session cookie
  withXSRFToken: true, // send the XSRF-TOKEN cookie as the X-XSRF-TOKEN header
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
})

/** Asks Laravel for the CSRF cookie. Call it before login and register (Sanctum SPA authentication). */
export const csrfCookie = () => axios.get(new URL('/sanctum/csrf-cookie', new URL(BASE_URL, window.location.href)).href, { withCredentials: true })

let onUnauthorized = () => {}
export const setUnauthorizedHandler = (fn) => { onUnauthorized = fn }

/** Turns an axios failure (JSON or blob body) into an ApiError. */
async function toApiError(err, path) {
  if (!err.response) {
    return new ApiError(0, [{ message: 'Cannot reach the server. Start the backend with "php artisan serve".' }])
  }
  let data = err.response.data
  if (data instanceof ArrayBuffer) {
    try { data = JSON.parse(new TextDecoder().decode(data)) } catch { data = null }
  }
  if (err.response.status === 401 && !path.startsWith('/auth/login')) onUnauthorized()
  const errors = data?.errors || [{ status: err.response.status, message: data?.message || err.response.statusText, source: '' }]
  return new ApiError(err.response.status, errors)
}

export async function api(method, path, body, config = {}, retried = false) {
  try {
    const res = await http.request({ method, url: path, data: body, ...config })
    return res.data
  } catch (err) {
    // 419 = the CSRF token expired: get a fresh cookie and try once more
    if (err.response?.status === 419 && !retried) {
      await csrfCookie()
      return api(method, path, body, config, true)
    }
    throw await toApiError(err, path)
  }
}

/** multipart/form-data upload (PDF). */
export const MAX_PDF_MB = 50

/** Multipart upload with progress (0-100) reported to onProgress. Long timeout: OCR can take minutes. */
export const upload = (path, formData, onProgress) => api('POST', path, formData, {
  timeout: 10 * 60 * 1000,
  onUploadProgress: (e) => e.total && onProgress?.(Math.round((e.loaded / e.total) * 100)),
})

/** Binary download used by the PDF viewer (sends the session cookie, so the PDF is never public). */
export async function fetchBytes(path) {
  const res = await api('GET', path, undefined, { responseType: 'arraybuffer', headers: { Accept: 'application/pdf' } })
  return new Uint8Array(res)
}

/** Saves a file from the API (for example the audit trail as CSV) through the browser's download. */
export async function saveFile(path, filename, accept = 'text/csv') {
  const res = await api('GET', path, undefined, { responseType: 'arraybuffer', headers: { Accept: accept } })
  const url = URL.createObjectURL(new Blob([res], { type: accept }))
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

/** { a: 1, b: '' } -> "?a=1" (empty values dropped). */
export function qs(params) {
  const s = new URLSearchParams(
    Object.entries(params).filter(([, v]) => v !== '' && v !== undefined && v !== null)
  ).toString()
  return s ? `?${s}` : ''
}

/** JSON:API-style body expected by the record form requests. */
export function recordBody({ title, abstract, status, authorId }) {
  const data = { attributes: { title, abstract } }
  if (status) data.attributes.status = status // librarians and managers only; the server ignores it for others
  if (authorId) data.relationships = { user: { data: { id: Number(authorId) } } }
  return { data }
}

export const STATUSES = {
  A: 'Approved',
  C: 'Under review',
  H: 'On hold',
  X: 'Archived',
}

export const ROLE_LABELS = { manager: 'Manager', librarian: 'Librarian', faculty: 'Faculty', user: 'Student' }
