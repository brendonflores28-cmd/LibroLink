// Axios client for the LibroLink Laravel API (v1). The Bearer token lives in localStorage.
import axios from 'axios'

const BASE_URL = import.meta.env.VITE_API_URL || 'http://127.0.0.1:8000/api/v1'
const TOKEN_KEY = 'librolink_token'

export const tokenStore = {
  get: () => { try { return localStorage.getItem(TOKEN_KEY) } catch { return null } },
  set: (t) => { try { localStorage.setItem(TOKEN_KEY, t) } catch { /* private mode */ } },
  clear: () => { try { localStorage.removeItem(TOKEN_KEY) } catch { /* private mode */ } },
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

const http = axios.create({ baseURL: BASE_URL, headers: { Accept: 'application/json' } })

http.interceptors.request.use((config) => {
  const token = tokenStore.get()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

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

export async function api(method, path, body, config = {}) {
  try {
    const res = await http.request({ method, url: path, data: body, ...config })
    return res.data
  } catch (err) {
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

/** Binary download used by the PDF viewer (sends the token, so the PDF is never public). */
export async function fetchBytes(path) {
  const res = await api('GET', path, undefined, { responseType: 'arraybuffer', headers: { Accept: 'application/pdf' } })
  return new Uint8Array(res)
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
