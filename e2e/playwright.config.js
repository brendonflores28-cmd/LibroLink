// End-to-end tests against the REAL running stack (MySQL librolink_v3, Laravel :8000, NLP :8001, React :5173).
// Start it first (START-LIBROLINK.bat), then:  npm install  &&  npx playwright test
const fs = require('fs')
const os = require('os')
const path = require('path')
const { defineConfig } = require('@playwright/test')

// Use the Chromium that is already installed for Playwright, whatever its revision.
function localChromium() {
  const root = path.join(os.homedir(), 'AppData', 'Local', 'ms-playwright')
  if (!fs.existsSync(root)) return undefined
  const dir = fs.readdirSync(root).filter((d) => d.startsWith('chromium-')).sort().pop()
  const exe = dir && path.join(root, dir, 'chrome-win64', 'chrome.exe')
  return exe && fs.existsSync(exe) ? exe : undefined
}

module.exports = defineConfig({
  testDir: './tests',
  timeout: 240_000,
  expect: { timeout: 20_000 },
  // a click or fill that cannot happen fails fast instead of waiting for the whole test timeout
  workers: 1,
  fullyParallel: false,
  reporter: [['list']],
  use: {
    baseURL: process.env.APP_URL || 'http://127.0.0.1:5173',
    headless: true,
    actionTimeout: 15_000,
    navigationTimeout: 30_000,
    launchOptions: { executablePath: process.env.PW_CHROMIUM || localChromium() },
    permissions: ['clipboard-read', 'clipboard-write'],
    trace: 'retain-on-failure',
  },
})
