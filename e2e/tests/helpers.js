const { request, expect } = require('@playwright/test')

const API = process.env.API_URL || 'http://127.0.0.1:8000/api/v1'
const PASSWORD = 'password'
const USERS = {
  manager: 'manager@manager.com',
  librarian: 'librarian@test.com',
  faculty: 'faculty@test.com',
  student: 'student@test.com',
}
const tokens = {}

/** Personal access token for a role through the API (cached: the login endpoint allows only a few tries per minute). */
async function token(role) {
  if (!tokens[role]) {
    const ctx = await request.newContext()
    let res
    for (let attempt = 0; attempt < 6; attempt += 1) { // the login route allows 5 tries a minute: wait if we are throttled
      res = await ctx.post(`${API}/auth/login`, { data: { email: USERS[role], password: PASSWORD }, headers: { Accept: 'application/json' } })
      if (res.status() !== 429) break
      await new Promise((resolve) => setTimeout(resolve, 15_000))
    }
    expect(res.ok(), `login ${role}`).toBeTruthy()
    tokens[role] = (await res.json()).data.access_token
    await ctx.dispose()
  }
  return tokens[role]
}

/** Calls the API as a role (for setup and for checks the UI cannot do, like a forbidden PATCH). */
async function api(role, method, path, data) {
  const ctx = await request.newContext({ extraHTTPHeaders: { Authorization: `Bearer ${await token(role)}`, Accept: 'application/json' } })
  const res = await ctx[method](`${API}${path}`, data ? { data } : undefined)
  const body = await res.json().catch(() => null)
  await ctx.dispose()
  return { status: res.status(), body }
}

const APP = process.env.APP_URL || 'http://127.0.0.1:5173'
const states = {}

/**
 * Signs a role in the way the React app does (Laravel Sanctum SPA authentication: CSRF cookie, then login with
 * the X-XSRF-TOKEN header) and keeps the cookies. Cached: the login route allows only a few tries per minute.
 */
async function sessionState(browser, role) {
  if (!states[role]) {
    const context = await browser.newContext()
    await context.request.get(`${APP}/sanctum/csrf-cookie`)
    const xsrf = (await context.cookies()).find((c) => c.name === 'XSRF-TOKEN')
    expect(xsrf, 'the CSRF cookie is set').toBeTruthy()
    let res
    for (let attempt = 0; attempt < 6; attempt += 1) { // the login route allows 5 tries a minute: wait if we are throttled
      res = await context.request.post(`${APP}/api/v1/auth/login`, {
        data: { email: USERS[role], password: PASSWORD },
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(xsrf.value), Origin: APP, Referer: `${APP}/` },
      })
      if (res.status() !== 429) break
      await new Promise((resolve) => setTimeout(resolve, 15_000))
    }
    expect(res.ok(), `login ${role}`).toBeTruthy()
    expect((await res.json()).data.token_type).toBe('session')
    states[role] = await context.storageState()
    await context.close()
  }
  return states[role]
}

/** Opens a page already signed in as the role (with the session cookie, like a real visit). */
async function open(browser, role, path = '/') {
  const context = await browser.newContext({ storageState: await sessionState(browser, role) })
  await context.addInitScript(() => { try { localStorage.setItem('librolink_signed_in', '1'); localStorage.setItem('librolink_notice_seen', '1'); localStorage.setItem('librolink_tutorial_done', '1') } catch {} })
  const page = await context.newPage()
  const problems = []
  page.on('console', (m) => { if (m.type() === 'error') problems.push(`console: ${m.text()}`) })
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
  page.problems = problems
  await page.goto(path)
  return page
}

/** True when the page scrolls sideways. */
const overflows = (page) => page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1)

module.exports = { API, USERS, PASSWORD, token, api, open, overflows }
