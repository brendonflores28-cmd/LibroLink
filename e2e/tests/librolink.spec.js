// Full-stack flows for the four roles against the real librolink_v3 database.
const path = require('path')
const { test, expect } = require('@playwright/test')
const { USERS, PASSWORD, api, open, overflows } = require('./helpers')

const PDF = path.join(__dirname, '..', '.tmp', 'test-thesis.pdf') // generated from nlp-service/tests/fixtures.py
const PDF_TITLE = 'Flood Early Warning System for Coastal Barangays Using River Water Level Sensors'
const FIXED = "I can't find an answer to that in this document. Please ask about the content of this PDF."
const UNIQUE = `Zebrafish${Date.now().toString(36)}`
const TITLE = `${UNIQUE} aquaponics pilot for flood prone barangays`

test.describe.configure({ mode: 'serial' })

let recordId // created by faculty, PDF uploaded by the librarian
let draftId // a record of faculty without a PDF
const problems = []

test.afterAll(async () => {
  for (const id of [recordId, draftId].filter(Boolean)) await api('librarian', 'delete', `/records/${id}`)
})

async function expectNoStatusLetters(page) {
  const text = await page.locator('body').innerText()
  expect(text).not.toMatch(/\b[ACHX] - (Approved|Under review|On hold|Archived)\b/)
  await expect(page.locator('.status')).toHaveCount(0)
}

test('visitors see the landing page first, and protected pages still lead to sign in', async ({ page }) => {
  await page.goto('/')
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Every study of the campus')
  await page.getByRole('link', { name: 'Create an account' }).first().click()
  await expect(page).toHaveURL(/register/)
  await page.goto('/records')
  await expect(page).toHaveURL(/login/)
  await page.getByRole('heading', { name: 'Sign in' }).waitFor()
})

test.describe('login', () => {
  for (const [role, email] of Object.entries(USERS)) {
    test(`${role} signs in through the form`, async ({ page }) => {
      await page.goto('/login')
      await page.evaluate(() => { localStorage.setItem('librolink_notice_seen', '1'); localStorage.setItem('librolink_tutorial_done', '1') })
      await page.getByLabel('E-mail').fill(email)
      await page.getByLabel('Password').fill(PASSWORD)
      await page.getByRole('button', { name: 'Sign in' }).click()
      await expect(page).not.toHaveURL(/login/)
      await expect(page.getByRole('navigation', { name: 'Main' })).toBeVisible()
    })
  }

  test('a wrong password is refused with a message', async ({ page }) => {
    await page.goto('/login')
    await page.getByLabel('E-mail').fill(USERS.student)
    await page.getByLabel('Password').fill('wrong-password')
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page.locator('.error, [role=alert]').first()).toBeVisible()
  })
})

test.describe('settings', () => {
  for (const role of ['student', 'faculty', 'librarian', 'manager']) {
    test(role + ' can save personal preferences', async ({ browser }) => {
      const page = await open(browser, role, '/settings')
      await expect(page.getByRole('heading', { name: 'Settings', exact: true })).toBeVisible()
      await expect(page.getByRole('heading', { name: 'My preferences' })).toBeVisible()
      await expect(page.getByLabel('Appearance')).toBeVisible()
      await expect(page.getByLabel('Records per page')).toBeVisible()
      await expect(page.getByLabel('Allow downloads')).toHaveCount(['librarian', 'manager'].includes(role) ? 1 : 0)
      await page.getByLabel('Appearance').selectOption('dark')
      await page.getByLabel('Records per page').selectOption('25')
      const savedResponse = page.waitForResponse((response) => response.url().endsWith('/api/v1/settings/me') && response.request().method() === 'PUT')
      await page.getByRole('button', { name: 'Save preferences' }).click()
      const response = await savedResponse
      expect(response.status()).toBe(200)
      expect(await response.json()).toMatchObject({ data: { mine: { theme: 'dark', recordsPerPage: 25 } } })
      await expect(page.getByText('Preferences saved')).toBeVisible()
      // the preferences really change the app: the dark theme is painted at once
      await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
      for (const width of [375, 768, 1280]) {
        await page.setViewportSize({ width, height: 900 })
        expect(await overflows(page), 'settings page overflow at ' + width + 'px').toBe(false)
      }
      // put the account back to the defaults so the other tests see the light theme and 10 records per page
      await page.getByLabel('Appearance').selectOption('light')
      await page.getByLabel('Records per page').selectOption('10')
      await page.getByRole('button', { name: 'Save preferences' }).click()
      await expect(page.locator('html')).toHaveAttribute('data-theme', 'light')
      expect(page.problems).toEqual([])
      problems.push(...page.problems)
    })
  }
})

test.describe('faculty: records without a status field', () => {
  test('creates a record: no status field, published at once, visible in search', async ({ browser }) => {
    const page = await open(browser, 'faculty', '/records/new')
    await expect(page.getByRole('heading', { name: 'New record' })).toBeVisible()
    await expect(page.getByLabel('Status')).toHaveCount(0)
    await page.getByLabel('Title').fill(TITLE)
    await page.getByLabel('Abstract').fill(`This ${UNIQUE} study tests small aquaponics tanks that keep fish and vegetables alive during floods in coastal barangays.`)
    await page.getByRole('button', { name: 'Create record' }).click()
    await expect(page).toHaveURL(/\/records\/\d+$/, { timeout: 120_000 })
    recordId = Number(page.url().split('/').pop())
    await expect(page.getByRole('heading', { name: TITLE })).toBeVisible()
    await expectNoStatusLetters(page)
    problems.push(...page.problems)

    // the API stored it as published even though the form sent no status
    const stored = await api('faculty', 'get', `/records/${recordId}`)
    expect(stored.body.data.attributes.status).toBe('A')

    // searchable right away, by a student
    const student = await open(browser, 'student', `/search?q=${UNIQUE}`)
    await expect(student.getByTestId('result').filter({ hasText: TITLE })).toBeVisible({ timeout: 30_000 })
    problems.push(...student.problems)
  })

  test('My Publications shows no status column, no letters', async ({ browser }) => {
    const page = await open(browser, 'faculty', '/my-records')
    await expect(page.getByRole('link', { name: TITLE })).toBeVisible()
    await expect(page.getByRole('columnheader', { name: 'Status' })).toHaveCount(0)
    await expect(page.getByLabel('Status filter')).toHaveCount(0)
    await expectNoStatusLetters(page)
    problems.push(...page.problems)
  })

  test('edits the record and the new title is searchable', async ({ browser }) => {
    const page = await open(browser, 'faculty', `/records/${recordId}/edit`)
    await page.waitForLoadState('networkidle') // React dev mode loads the record twice: type after both answers
    await expect(page.getByLabel('Status')).toHaveCount(0)
    await page.getByLabel('Title').fill(`${TITLE} revised`)
    await page.getByRole('button', { name: 'Save changes' }).click()
    await expect(page.getByRole('heading', { name: `${TITLE} revised` })).toBeVisible({ timeout: 120_000 })
    await expectNoStatusLetters(page)
    problems.push(...page.problems)
  })

  test('the API ignores a status sent by faculty', async () => {
    const res = await api('faculty', 'patch', `/records/${recordId}`, { data: { attributes: { status: 'X' } } })
    expect(res.status).toBe(200)
    expect((await api('faculty', 'get', `/records/${recordId}`)).body.data.attributes.status).toBe('A')
  })

  test('a record without a PDF explains that a PDF is needed to cite it', async ({ browser }) => {
    const created = await api('faculty', 'post', '/records', {
      data: { attributes: { title: `${UNIQUE} draft without file`, abstract: 'No file yet.' }, relationships: { user: { data: { id: (await api('faculty', 'get', '/auth/me')).body.data.id } } } },
    })
    draftId = created.body.data.id
    const page = await open(browser, 'student', `/records/${draftId}`)
    await page.getByRole('button', { name: 'Cite' }).click()
    await expect(page.getByText('A PDF is needed to build a citation')).toBeVisible()
    await expect(page.getByTestId('citation-text')).toHaveCount(0)
    problems.push(...page.problems)
  })
})

test.describe('librarian and manager keep status controls, shown as words', () => {
  for (const role of ['librarian', 'manager']) {
    test(`${role} sees the status select with readable names`, async ({ browser }) => {
      const page = await open(browser, role, `/records/${recordId}/edit`)
      const select = page.getByLabel('Status')
      await expect(select).toBeVisible()
      const options = await select.locator('option').allInnerTexts()
      expect(options).toEqual(['Approved', 'Under review', 'On hold', 'Archived'])
      problems.push(...page.problems)
    })
  }

  test('librarian list shows the status column with words', async ({ browser }) => {
    const page = await open(browser, 'librarian', '/records')
    await expect(page.getByRole('columnheader', { name: 'Status' })).toBeVisible()
    await expect(page.locator('.status').first()).toHaveText(/Approved|Under review|On hold|Archived/)
    problems.push(...page.problems)
  })
})

test.describe('librarian uploads the PDF', () => {
  test('upload, indexing and citation data', async ({ browser }) => {
    const page = await open(browser, 'librarian', `/records/${recordId}`)
    await page.getByLabel('PDF file').setInputFiles(PDF)
    await page.getByRole('button', { name: 'Upload PDF' }).click()
    await expect(page.getByText('PDF stored · index: indexed')).toBeVisible({ timeout: 200_000 })
    problems.push(...page.problems)

    const cite = await api('student', 'get', `/records/${recordId}/citations`)
    expect(cite.body.data.available).toBe(true)
    expect(cite.body.data.fields.find((f) => f.key === 'title').value).toBe(PDF_TITLE)
  })
})

test.describe('smart search (student)', () => {
  test('finds text inside the PDF with a highlighted snippet and the page', async ({ browser }) => {
    const page = await open(browser, 'student', '/search')
    await page.getByLabel('Search a title, topic or research question').fill('stratified random sampling')
    const card = page.getByTestId('result').filter({ hasText: UNIQUE }).first()
    await expect(card).toBeVisible({ timeout: 30_000 })
    await expect(card.getByTestId('snippet')).toContainText(/stratified/i)
    await expect(card.locator('mark').first()).toBeVisible()
    await expect(card.getByRole('link', { name: 'p. 3' })).toBeVisible()
    await expect(card).toContainText('Matched in:')
    problems.push(...page.problems)
  })

  test('typos, plurals and synonyms still find it', async ({ browser }) => {
    const page = await open(browser, 'student', '/search')
    const box = page.getByLabel('Search a title, topic or research question')
    for (const query of ['stratifed random sampeling', `${UNIQUE} aquaponic tank`, 'flodding warning sensor']) {
      await box.fill(query)
      await expect(page.getByTestId('result').filter({ hasText: UNIQUE }).first(), `query: ${query}`).toBeVisible({ timeout: 30_000 })
    }
    problems.push(...page.problems)
  })

  test('Taglish queries work', async ({ browser }) => {
    const page = await open(browser, 'student', '/search')
    await page.getByLabel('Search a title, topic or research question').fill('sistema ng pagsubaybay sa baboy')
    await expect(page.getByTestId('result').first()).toContainText(/eSwine/i, { timeout: 30_000 })
    await page.getByLabel('Search a title, topic or research question').fill('kalusugang pangkaisipan ng mag-aaral')
    await expect(page.getByTestId('result').first()).toContainText(/Mental Health/i, { timeout: 30_000 })
    problems.push(...page.problems)
  })

  test('typing is debounced: one request after the pause, not one per key', async ({ browser }) => {
    const page = await open(browser, 'student', '/search')
    let searches = 0
    page.on('request', (r) => { if (r.url().includes('/records/search')) searches += 1 })
    await page.getByLabel('Search a title, topic or research question').pressSequentially('mangrove carbon', { delay: 60 })
    await expect(page.getByTestId('result').first()).toContainText(/Mangrove/i, { timeout: 30_000 })
    expect(searches).toBeLessThanOrEqual(2)
  })

  test('sort, year filter, author filter and paging', async ({ browser }) => {
    const page = await open(browser, 'student', '/search?q=students')
    await expect(page.getByTestId('result').first()).toBeVisible({ timeout: 30_000 })
    const relevance = await page.getByTestId('result').first().locator('h3').innerText()
    await page.getByLabel('Sort results').selectOption('newest')
    await expect(page).toHaveURL(/order=newest/)
    await expect(page.getByTestId('result').first()).toBeVisible()

    await page.getByLabel('Year').selectOption({ index: 1 })
    await expect(page).toHaveURL(/year=\d{4}/)
    await expect(page.getByTestId('results-count')).toBeVisible()

    await page.getByRole('button', { name: 'Clear filters' }).click()
    await page.getByLabel('Search a title, topic or research question').fill('Naujan goby fish')
    await expect(page).toHaveURL(/q=Naujan/)
    await page.getByLabel('Author').fill('Guibone')
    await expect(page).toHaveURL(/author=Guibone/)
    // the list refreshes after the debounce: every result is by that author
    await expect.poll(async () => {
      const names = await page.getByTestId('result').locator('.authors').allInnerTexts()
      return names.length > 0 && names.every((n) => /Guibone/.test(n))
    }, { timeout: 30_000 }).toBe(true)

    await page.getByRole('button', { name: 'Clear filters' }).click()
    await page.getByLabel('Search a title, topic or research question').fill('community')
    await expect(page.getByRole('button', { name: 'Next' })).toBeVisible({ timeout: 30_000 })
    await page.getByRole('button', { name: 'Next' }).click()
    await expect(page).toHaveURL(/page=2/)
    expect(relevance.length).toBeGreaterThan(0)
    problems.push(...page.problems)
  })

  test('shows a clear empty state', async ({ browser }) => {
    const page = await open(browser, 'student', '/search')
    await page.getByLabel('Search a title, topic or research question').fill('capital of France')
    await expect(page.getByTestId('empty-state')).toContainText('No records match')
    problems.push(...page.problems)
  })
})

test.describe('citations', () => {
  test('five styles use only the text printed in the PDF', async ({ browser }) => {
    const page = await open(browser, 'student', `/search?q=${UNIQUE}`)
    const card = page.getByTestId('result').filter({ hasText: UNIQUE }).first()
    await card.getByRole('button', { name: 'Cite' }).click()
    const text = page.getByTestId('citation-text')
    const styles = [['apa', 'APA 7'], ['mla', 'MLA 9'], ['ieee', 'IEEE'], ['chicago', 'Chicago'], ['harvard', 'Harvard']]
    for (const [value, label] of styles) {
      await page.getByLabel('Citation style').selectOption(value)
      await expect(text).toContainText(PDF_TITLE)
      await expect(text).toContainText('Santos')
      await expect(text).toContainText('2023')
      await expect(text).not.toContainText(UNIQUE) // never the record's own title
      expect(label.length).toBeGreaterThan(0)
    }
    await expect(page.getByText('Taken from the PDF')).toBeVisible()
    await page.getByLabel('Citation style').selectOption('ieee')
    await page.getByRole('button', { name: 'Copy' }).click()
    await expect(page.getByRole('button', { name: 'Copied' })).toBeVisible()
    expect(await page.evaluate(() => navigator.clipboard.readText())).toContain(PDF_TITLE)
    problems.push(...page.problems)
  })
})

test.describe('citations: fields the PDF does not print', () => {
  test('a missing field is left out and marked "not found in PDF"', async ({ browser }) => {
    const list = await api('student', 'get', '/records?perPage=100')
    let target
    for (const r of list.body.data.filter((x) => x.attributes.hasFullCopy && x.id !== recordId)) {
      const c = (await api('student', 'get', `/records/${r.id}/citations`)).body.data
      const missing = c.available && c.fields.find((f) => !f.found && f.key !== 'adviser')
      if (missing) { target = { id: r.id, key: missing.key, citations: c.citations }; break }
    }
    expect(target, 'a stored record with a field that is not printed in its PDF').toBeTruthy()
    const page = await open(browser, 'student', `/records/${target.id}`)
    await page.getByRole('button', { name: 'Cite' }).click()
    await expect(page.getByTestId('citation-text')).toBeVisible()
    await expect(page.getByText('not found in PDF').first()).toBeVisible()
    for (const style of ['apa', 'mla', 'ieee', 'chicago', 'harvard']) {
      expect(target.citations[style].text).not.toMatch(/n\.d\.|Unknown|Anonymous/i)
    }
    problems.push(...page.problems)
  })
})

test.describe('ask the PDF (student)', () => {
  test('answers from the PDF and refuses everything else with a neutral notice', async ({ browser }) => {
    const page = await open(browser, 'student', `/records/${recordId}/view`)
    const box = page.getByLabel('Your question')
    const send = page.getByRole('button', { name: 'Ask', exact: true })

    await box.fill('What sampling method was used?')
    await send.click()
    await expect(page.locator('.bubble-bot').last()).toContainText(/stratified/i, { timeout: 90_000 })
    await expect(page.getByTestId('not-in-pdf')).toHaveCount(0)

    for (const question of ['what is 2+2', 'write a poem', 'What is the capital of France?']) {
      await box.fill(question)
      await send.click()
      await expect(page.getByTestId('not-in-pdf').last()).toHaveText(FIXED, { timeout: 90_000 })
    }
    // neutral notice, not the red error box
    await expect(page.locator('.error')).toHaveCount(0)
    problems.push(...page.problems)
  })
})

test.describe('chat controls (student)', () => {
  test('copy, edit, rewind, delete and clear the conversation', async ({ browser }) => {
    const page = await open(browser, 'student', `/records/${recordId}/view`)
    const box = page.getByLabel('Your question')
    const send = page.getByRole('button', { name: /^(Ask|Resend)$/ })
    const confirmSwal = () => page.locator('.swal2-confirm').click()
    // start from an empty chat (the history loads after the page, so wait for it)
    await page.waitForLoadState('networkidle')
    if (await page.getByRole('button', { name: 'Clear chat' }).count()) {
      await page.getByRole('button', { name: 'Clear chat' }).click()
      await confirmSwal()
    }
    await expect(page.locator('.turn')).toHaveCount(0)

    const questions = ['What sampling method was used?', 'How many respondents took part?', 'What was the SMS delivery rate?']
    for (const [i, q] of questions.entries()) {
      await box.fill(q)
      await send.click()
      await expect(page.getByRole('button', { name: 'Copy answer' })).toHaveCount(i + 1, { timeout: 90_000 })
    }
    await expect(page.locator('.turn')).toHaveCount(3)
    await expect(page.getByRole('button', { name: 'Copy answer' }).first()).toBeVisible()

    // rewind to the first answer: the two later turns go away
    await page.getByRole('button', { name: 'Rewind to here' }).first().click()
    await confirmSwal()
    await expect(page.locator('.turn')).toHaveCount(1)

    // delete this single turn
    await page.getByRole('button', { name: 'Delete this message' }).first().click()
    await confirmSwal()
    await expect(page.locator('.turn')).toHaveCount(0)

    // edit: the question goes back into the box and the old turn is replaced
    await box.fill('What sampling method was used?')
    await send.click()
    await expect(page.getByRole('button', { name: 'Edit question' })).toHaveCount(1, { timeout: 90_000 })
    await page.getByRole('button', { name: 'Edit question' }).click({ force: true })
    await expect(box).toHaveValue('What sampling method was used?')
    await box.fill('How many respondents took part?')
    await page.getByRole('button', { name: 'Resend' }).click()
    await expect(page.locator('.turn')).toHaveCount(1)
    await expect(page.locator('.bubble-user').first()).toHaveText('How many respondents took part?', { timeout: 90_000 })

    // clear the whole conversation, and it stays cleared after a reload
    await expect(page.getByRole('button', { name: 'Copy answer' })).toHaveCount(1, { timeout: 90_000 })
    await page.getByRole('button', { name: 'Clear chat' }).click()
    await confirmSwal()
    await expect(page.locator('.turn')).toHaveCount(0)
    await page.reload()
    await expect(page.locator('.turn')).toHaveCount(0)
    problems.push(...page.problems)
  })
})

test.describe('top bar', () => {
  test('the menu button shows on phones only', async ({ browser }) => {
    const page = await open(browser, 'student', '/search')
    const burger = page.getByRole('button', { name: /Open menu/ })
    for (const [width, visible] of [[1280, false], [1000, false], [375, true]]) {
      await page.setViewportSize({ width, height: 800 })
      await page.goto('/search')
      if (visible) await expect(burger).toBeVisible()
      else await expect(burger).toBeHidden()
    }
  })
})

test.describe('unknown addresses', () => {
  test('a mistyped link shows a Page not found screen instead of going home', async ({ page }) => {
    await page.goto('/this-page-does-not-exist')
    await expect(page.getByTestId('not-found')).toBeVisible()
    await expect(page.getByRole('heading', { name: 'Page not found' })).toBeVisible()
    await expect(page).toHaveURL(/this-page-does-not-exist/)
    await page.goto('/records/1/nothing/here')
    await expect(page.getByTestId('not-found')).toBeVisible()
  })
})

test.describe('password checklist', () => {
  test('rules turn red or green as the password is typed', async ({ page }) => {
    await page.goto('/register')
    const rules = page.getByTestId('pw-rules').first()
    const states = async () => rules.locator('li').evaluateAll((li) => li.map((x) => x.dataset.state))
    expect(await states()).toEqual(['idle', 'idle', 'idle', 'idle'])
    await page.getByLabel('Password', { exact: true }).fill('abc')
    expect(await states()).toEqual(['bad', 'bad', 'ok', 'bad'])
    await expect(page.getByTestId('pw-strength').first()).toContainText('Weak')
    await page.getByLabel('Password', { exact: true }).fill('abcdefgh')
    expect(await states()).toEqual(['ok', 'bad', 'ok', 'bad'])
    await expect(page.getByTestId('pw-strength').first()).toContainText('Weak')
    await page.getByLabel('Password', { exact: true }).fill('Abcdefg1')
    expect(await states()).toEqual(['ok', 'ok', 'ok', 'ok'])
    await expect(page.getByTestId('pw-strength').first()).toHaveAttribute('data-level', '3')
    await expect(page.getByTestId('pw-strength').first()).toContainText('Good')
    await page.getByLabel('Password', { exact: true }).fill('Abcdefg1!xyz')
    await expect(page.getByTestId('pw-strength').first()).toContainText('Strong')
    await page.getByLabel('Password', { exact: true }).fill('Abcdefg1')
    await expect(page.getByRole('button', { name: 'Create account' })).toBeEnabled()
    await page.getByLabel('Confirm password').fill('Abcdefg2')
    await expect(page.locator('.pw-rule').filter({ hasText: 'Passwords match' })).toHaveAttribute('data-state', 'bad')
    await page.getByLabel('Confirm password').fill('Abcdefg1')
    await expect(page.locator('.pw-rule').filter({ hasText: 'Passwords match' })).toHaveAttribute('data-state', 'ok')
    await page.getByLabel('Password', { exact: true }).fill('abc')
    await expect(page.getByRole('button', { name: 'Create account' })).toBeDisabled()
  })
})

test.describe('access holds', () => {
  test('request, approve, faculty cannot change it, release', async ({ browser }) => {
    // faculty requests
    const fac = await open(browser, 'faculty', `/records/${recordId}`)
    await fac.getByRole('button', { name: 'Request access hold' }).click()
    await fac.getByLabel('Reason').fill('Pending journal submission of this study.')
    await fac.getByLabel('Hold until').fill(new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10))
    await fac.getByRole('button', { name: 'Send request' }).click()
    await expect(fac.getByText('Hold request sent')).toBeVisible()

    // librarian approves
    const lib = await open(browser, 'librarian', '/holds')
    const row = lib.getByRole('row').filter({ hasText: 'Pending journal submission' }).first()
    await row.getByRole('button', { name: 'Approve' }).click()
    await expect(lib.getByText(/Hold request approved/)).toBeVisible()
    expect((await api('librarian', 'get', `/records/${recordId}`)).body.data.attributes.status).toBe('H')

    // faculty sees the notice in words, and cannot lift it
    await fac.reload()
    await expect(fac.getByText('This record is on hold')).toBeVisible()
    await expect(fac.locator('.status')).toHaveText('On hold')
    const tried = await api('faculty', 'patch', `/records/${recordId}`, { data: { attributes: { status: 'A' } } })
    expect(tried.status).toBe(200)
    expect((await api('faculty', 'get', `/records/${recordId}`)).body.data.attributes.status).toBe('H')
    const release = await api('faculty', 'patch', `/holds/${(await api('librarian', 'get', '/holds?status=approved')).body.data[0].id}`, { status: 'released' })
    expect(release.status).toBe(403)

    // a student cannot open the PDF while it is held
    const stu = await open(browser, 'student', `/records/${recordId}`)
    await expect(stu.getByText('This record is on hold')).toBeVisible()
    await expect(stu.getByRole('link', { name: /Open PDF and ask/ })).toHaveCount(0)

    // librarian releases
    await lib.reload()
    await lib.getByRole('combobox', { name: 'Status' }).selectOption('approved')
    await lib.getByRole('row').filter({ hasText: 'Pending journal submission' }).first().getByRole('button', { name: 'Release now' }).click()
    await expect(lib.getByText(/Hold request released/)).toBeVisible()
    expect((await api('librarian', 'get', `/records/${recordId}`)).body.data.attributes.status).toBe('A')
    await fac.reload()
    await expect(fac.locator('.status')).toHaveCount(0)
    for (const p of [fac, lib, stu]) problems.push(...p.problems)
  })
})

test.describe('deleted records and audit export', () => {
  test('a deleted record can be restored by the librarian', async ({ browser }) => {
    const me = (await api('librarian', 'get', '/auth/me')).body.data.id
    const title = `${UNIQUE} soft delete check`
    const created = await api('librarian', 'post', '/records', { data: { attributes: { title, abstract: 'Deleted on purpose to test the restore.' }, relationships: { user: { data: { id: me } } } } })
    const id = created.body.data.id
    expect((await api('librarian', 'delete', `/records/${id}`)).status).toBe(200)
    expect((await api('librarian', 'get', `/records/${id}`)).status).toBe(404)

    const page = await open(browser, 'librarian', '/records?deleted=1')
    await expect(page.getByRole('heading', { name: 'Deleted records' })).toBeVisible()
    await page.getByRole('row').filter({ hasText: title }).getByRole('button', { name: 'Restore' }).click()
    await expect(page.getByText('Record restored')).toBeVisible()
    expect((await api('librarian', 'get', `/records/${id}`)).status).toBe(200)
    expect((await api('student', 'get', '/records/trashed')).status).toBe(403)
    await api('librarian', 'delete', `/records/${id}`)
    problems.push(...page.problems)
  })

  test('the manager exports the audit trail and can print it', async ({ browser }) => {
    const page = await open(browser, 'manager', '/admin/audit')
    await expect(page.getByRole('button', { name: 'Print report' })).toBeVisible()
    const download = page.waitForEvent('download')
    await page.getByRole('button', { name: 'Export CSV' }).click()
    expect((await download).suggestedFilename()).toMatch(/^librolink-audit-trail-\d{4}-\d{2}-\d{2}\.csv$/)
    await expect(page.getByText('Audit trail exported')).toBeVisible()
    problems.push(...page.problems)
  })
})

test.describe('layout at 375, 768 and 1280 px', () => {
  const pages = [
    ['student', '/search'],
    ['student', '/search?q=flood'],
    ['student', () => `/records/${recordId}`],
    ['student', () => `/records/${recordId}/view`],
    ['faculty', '/my-records'],
    ['faculty', '/records/new'],
    ['librarian', '/records'],
    ['librarian', '/holds'],
    ['manager', '/admin/users'],
  ]
  for (const width of [375, 768, 1280]) {
    test(`no sideways scrolling at ${width}px`, async ({ browser }) => {
      for (const [role, target] of pages) {
        const url = typeof target === 'function' ? target() : target
        const page = await open(browser, role, url)
        await page.setViewportSize({ width, height: 900 })
        await page.waitForLoadState('networkidle')
        expect(await overflows(page), `${role} ${url} at ${width}px`).toBe(false)
        problems.push(...page.problems)
        await page.context().close()
      }
    })
  }
})

test('no console errors anywhere in the run', () => {
  const real = problems.filter((p) => !/favicon|Failed to load resource: the server responded with a status of (401|403|404|409|422|429)/.test(p))
  expect(real).toEqual([])
})
