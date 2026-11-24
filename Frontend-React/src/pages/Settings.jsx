import { useEffect, useState } from 'react'
import { Check, Globe, SlidersHorizontal } from 'lucide-react'
import { api } from '../lib/api'
import { useAuth } from '../lib/auth'
import { alertBox, ask, toast } from '../lib/notify'
import { applyPrefs } from '../lib/prefs'

const STAFF_ROLES = ['librarian', 'manager']

export default function Settings() {
  const { role } = useAuth()
  const canManageDownloads = STAFF_ROLES.includes(role)
  const [mine, setMine] = useState({})
  const [global, setGlobal] = useState({ allowDownload: true })
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [updatingGlobal, setUpdatingGlobal] = useState(false)
  const isManager = role === 'manager'
  const [limitText, setLimitText] = useState('')

  useEffect(() => {
    let active = true
    api('GET', '/settings')
      .then((response) => {
        if (!active) return
        setMine(response.data?.mine || {})
        setGlobal(response.data?.global || { allowDownload: true })
        setLimitText(String(response.data?.global?.dailyQuestionLimit ?? ''))
      })
      .catch((error) => {
        if (active) alertBox('Could not load settings', error.message)
      })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [])

  function updatePreference(key, value) {
    setMine((current) => ({ ...current, [key]: value }))
  }

  async function savePreferences(event) {
    event.preventDefault()
    setSaving(true)
    try {
      const response = await api('PUT', '/settings/me', mine)
      setMine(response.data?.mine || mine)
      applyPrefs(response.data?.mine || mine)
      toast('Preferences saved')
    } catch (error) {
      alertBox('Could not save preferences', error.message)
    } finally {
      setSaving(false)
    }
  }

  async function changeDownloads(event) {
    const allowDownload = event.target.checked
    const accepted = await ask({
      title: allowDownload ? 'Allow downloads across LibroLink?' : 'Disable downloads across LibroLink?',
      text: allowDownload
        ? 'Readers who can access a full copy will be able to download it.'
        : 'No one will be able to download full copies while this is disabled.',
      confirmText: allowDownload ? 'Allow downloads' : 'Disable downloads',
    })
    if (!accepted) return

    setUpdatingGlobal(true)
    try {
      const response = await api('PUT', '/settings/global', { allowDownload })
      setGlobal(response.data?.global || { allowDownload })
      toast(allowDownload ? 'Downloads are allowed' : 'Downloads are disabled')
    } catch (error) {
      alertBox('Could not update download settings', error.message)
    } finally {
      setUpdatingGlobal(false)
    }
  }

  async function saveLimit(event) {
    event.preventDefault()
    const dailyQuestionLimit = Number(limitText)
    if (!Number.isInteger(dailyQuestionLimit) || dailyQuestionLimit < 1 || dailyQuestionLimit > 1000) {
      alertBox('Check the limit', 'Enter a whole number from 1 to 1000.')
      return
    }
    setUpdatingGlobal(true)
    try {
      const response = await api('PUT', '/settings/global', { dailyQuestionLimit })
      setGlobal(response.data?.global || { ...global, dailyQuestionLimit })
      toast(`Each user may now ask ${dailyQuestionLimit} questions a day`)
    } catch (error) {
      alertBox('Could not save the limit', error.message)
    } finally {
      setUpdatingGlobal(false)
    }
  }

  return (
    <div className="settings-page narrow">
      <header className="page-head">
        <div>
          <p className="eyebrow">YOUR LIBROLINK</p>
          <h1>Settings</h1>
          <p className="muted">Choose how LibroLink works for you.</p>
        </div>
      </header>
      {loading ? <p className="muted" role="status">Loading settings…</p> : (
        <>
          <section className="panel settings-card" aria-labelledby="preferences-heading">
            <div className="settings-card-head">
              <span className="settings-icon"><SlidersHorizontal size={19} /></span>
              <div>
                <h2 id="preferences-heading">My preferences</h2>
                <p className="muted small">These preferences apply to your account only.</p>
              </div>
            </div>
            <form className="settings-form" onSubmit={savePreferences}>
              <label htmlFor="pref-theme">
                <span>Appearance</span>
                <select id="pref-theme" value={mine.theme || 'light'} onChange={(event) => updatePreference('theme', event.target.value)}>
                  <option value="light">Light</option>
                  <option value="dark">Dark</option>
                </select>
                <small className="muted">Choose your preferred reading theme.</small>
              </label>
              <label htmlFor="pref-records-per-page">
                <span>Records per page</span>
                <select id="pref-records-per-page" value={String(mine.recordsPerPage || 10)} onChange={(event) => updatePreference('recordsPerPage', Number(event.target.value))}>
                  <option value="10">10 records</option>
                  <option value="25">25 records</option>
                  <option value="50">50 records</option>
                </select>
                <small className="muted">Set how many records appear in a list.</small>
              </label>
              <button className="btn settings-save" disabled={saving}>
                <Check size={16} /> {saving ? 'Saving…' : 'Save preferences'}
              </button>
            </form>
          </section>

          {canManageDownloads && (
            <section className="panel settings-card" aria-labelledby="site-settings-heading">
              <div className="settings-card-head">
                <span className="settings-icon"><Globe size={19} /></span>
                <div>
                  <h2 id="site-settings-heading">Site settings</h2>
                  <p className="muted small">Manage download access for everyone.</p>
                </div>
              </div>
              <label className="settings-toggle">
                <span className="settings-toggle-copy">
                  <strong>Allow downloads</strong>
                  <small className="muted">Readers can download full copies they are allowed to view.</small>
                </span>
                <input
                  type="checkbox"
                  role="switch"
                  aria-label="Allow downloads"
                  checked={Boolean(global.allowDownload)}
                  disabled={updatingGlobal}
                  onChange={changeDownloads}
                />
              </label>
              {isManager && (
                <form className="settings-form" onSubmit={saveLimit}>
                  <label htmlFor="daily-limit">
                    <span>Ask PDF questions per user per day</span>
                    <input
                      id="daily-limit"
                      type="number"
                      min="1"
                      max="1000"
                      step="1"
                      inputMode="numeric"
                      value={limitText}
                      onChange={(event) => setLimitText(event.target.value)}
                    />
                    <small className="muted">The same limit for every user (1 to 1000). It protects the free AI quota.</small>
                  </label>
                  <button className="btn settings-save" disabled={updatingGlobal}>
                    <Check size={16} /> Save limit
                  </button>
                </form>
              )}
            </section>
          )}
        </>
      )}
    </div>
  )
}
