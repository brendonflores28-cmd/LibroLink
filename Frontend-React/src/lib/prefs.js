// The user's own preferences from the Settings page (theme, records per page).
// They come from GET /settings after login, and a copy in localStorage lets the theme apply before the page loads.
const KEY = 'librolink_prefs'
const DEFAULTS = { theme: 'light', recordsPerPage: 10 }
const PAGE_SIZES = [10, 25, 50]

let current = { ...DEFAULTS }

function read() {
  try { return JSON.parse(localStorage.getItem(KEY) || '{}') } catch { return {} }
}

function clean(raw = {}) {
  return {
    theme: raw.theme === 'dark' ? 'dark' : 'light',
    recordsPerPage: PAGE_SIZES.includes(Number(raw.recordsPerPage)) ? Number(raw.recordsPerPage) : DEFAULTS.recordsPerPage,
  }
}

/** Uses the preferences (from the server, or the saved copy at start-up) and paints the theme. */
export function applyPrefs(raw) {
  current = clean(raw)
  document.documentElement.dataset.theme = current.theme
  try { localStorage.setItem(KEY, JSON.stringify(current)) } catch { /* private window: the theme still applies for this visit */ }
}

/** Back to the defaults (used on sign-out, so the next person does not see someone else's theme). */
export function resetPrefs() {
  current = { ...DEFAULTS }
  document.documentElement.dataset.theme = DEFAULTS.theme
  try { localStorage.removeItem(KEY) } catch { /* ignore */ }
}

export function recordsPerPage() {
  return current.recordsPerPage
}

// Start-up: show the theme the browser last used while the profile is still loading.
applyPrefs(read())
